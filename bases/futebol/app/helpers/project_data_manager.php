<?php
declare(strict_types=1);
require_once __DIR__.'/project_data_registry.php';
/** Database-only, authenticated backups. Never executes SQL supplied by an upload. */
final class ProjectDataManager
{
 const MAGIC="PROJETO-DADOS-1:";
 const MAX=16777216;
 private ProjectDataRegistry $registry;
 private array $identity=[];private $lease=null;
 public function __construct(private PDO $db,private PDO $core,private int $projectId,private string $slug,private string $master,private string $gate,private string $moduleRoot,private ?string $databaseName=null){if(strlen($master)!==32)throw new RuntimeException('Chave de backup indisponível.');$this->registry=new ProjectDataRegistry($moduleRoot);}
 public static function coreSchema(PDO $core):void{
  $core->query('SELECT id,owner_email FROM project_data_owners LIMIT 0');
  $core->query('SELECT project_id,owner_id,admin_user_id FROM project_data_bindings LIMIT 0');
 }
 public static function installCoreSchema(PDO $core):void{
  $core->exec("CREATE TABLE IF NOT EXISTS project_data_owners(id CHAR(32) PRIMARY KEY,owner_email VARCHAR(150) NOT NULL UNIQUE,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;CREATE TABLE IF NOT EXISTS project_data_bindings(project_id INT UNSIGNED PRIMARY KEY,owner_id CHAR(32) NOT NULL,admin_user_id INT NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX(owner_id)) ENGINE=InnoDB");
  if($core->query("SHOW TABLES LIKE 'football_data_owners'")->fetchColumn())$core->exec('INSERT IGNORE INTO project_data_owners(id,owner_email,created_at) SELECT id,owner_email,created_at FROM football_data_owners');
  if($core->query("SHOW TABLES LIKE 'football_data_bindings'")->fetchColumn())$core->exec('INSERT IGNORE INTO project_data_bindings(project_id,owner_id,admin_user_id,created_at) SELECT project_id,owner_id,admin_user_id,created_at FROM football_data_bindings');
 }
 public function prepare():void{
  $this->db->exec("CREATE TABLE IF NOT EXISTS project_data_audit(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,action VARCHAR(20) NOT NULL,actor_user_id INT NOT NULL,owner_id CHAR(32) NOT NULL,request_key CHAR(64) NOT NULL UNIQUE,digest CHAR(64) NOT NULL,summary_json MEDIUMTEXT NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
  if($this->db->query("SHOW TABLES LIKE 'football_data_audit'")->fetchColumn())$this->db->exec('INSERT IGNORE INTO project_data_audit(id,action,actor_user_id,owner_id,request_key,digest,summary_json,created_at) SELECT id,action,actor_user_id,owner_id,request_key,digest,summary_json,created_at FROM football_data_audit');
 }

 public function authorize(int $actor,?string $password=null):array{
  $q=$this->db->prepare("SELECT * FROM project_users WHERE id=? AND role='ADMIN' AND status='active' AND must_change_password=0");$q->execute([$actor]);$admin=$q->fetch(PDO::FETCH_ASSOC);
  if(!$admin||($password!==null&&!password_verify($password,$admin['password'])))throw new DomainException('Acesso negado. Confira a senha atual do administrador responsável.');
  $q=$this->core->prepare("SELECT p.id,p.slug,p.path,p.owner_email,b.slug AS base_slug FROM projects p JOIN bases b ON b.id=p.base_id WHERE p.id=? AND p.slug=? AND p.path=? AND p.status='active'");$q->execute([$this->projectId,$this->slug,'/projects/'.$this->slug]);$project=$q->fetch(PDO::FETCH_ASSOC);
  if(!$project||strcasecmp($admin['email'],$project['owner_email'])!==0)throw new DomainException('Somente o administrador responsável registrado no Core pode gerenciar estes dados.');
  $expected=$this->databaseName??('project_'.substr(str_replace('-','_',$this->slug),0,48));if(!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D',$expected)||$this->db->query('SELECT DATABASE()')->fetchColumn()!==$expected)throw new DomainException('O banco não corresponde ao projeto registrado no Core.');
  $this->core->beginTransaction();try{
   $q=$this->core->prepare('SELECT b.*,o.owner_email FROM project_data_bindings b JOIN project_data_owners o ON o.id=b.owner_id WHERE b.project_id=? FOR UPDATE');$q->execute([$this->projectId]);$binding=$q->fetch(PDO::FETCH_ASSOC);
   if($binding){if((int)$binding['admin_user_id']!==$actor||strcasecmp($binding['owner_email'],$project['owner_email'])!==0)throw new DomainException('O responsável mudou. Confira o vínculo de backup no Core antes de continuar.');$owner=$binding['owner_id'];}
   else{
    $owner=bin2hex(random_bytes(16));$this->core->prepare('INSERT INTO project_data_owners(id,owner_email) VALUES(?,?) ON DUPLICATE KEY UPDATE owner_email=VALUES(owner_email)')->execute([$owner,$project['owner_email']]);
    $q=$this->core->prepare('SELECT id FROM project_data_owners WHERE owner_email=?');$q->execute([$project['owner_email']]);$owner=(string)$q->fetchColumn();
    $this->core->prepare('INSERT INTO project_data_bindings(project_id,owner_id,admin_user_id) VALUES(?,?,?)')->execute([$this->projectId,$owner,$actor]);
   }
   $this->core->commit();
  }catch(Throwable $e){if($this->core->inTransaction())$this->core->rollBack();throw $e;}
  return $this->identity=['actor'=>$actor,'owner'=>$owner,'project'=>$this->projectId,'base'=>$project['base_slug']];
 }
 private function filter(string $table):string{return $this->registry->filter($this->db,$table);}
 public function base():string{return (string)($this->identity['base']??'');}
 public function modules():array{return $this->registry->modules();}
 public function mayReset():bool{return $this->registry->mayReset();}
 private function tables():array{
  $all=$this->db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);$unknown=array_values(array_filter($all,fn($t)=>!in_array($t,$this->registry->tables(),true)&&!$this->registry->protected($t)));
  if($unknown)throw new DomainException('Existem tabelas de módulos ainda não compatíveis com este reinício: '.implode(', ',$unknown).'.');
  $tables=array_values(array_intersect($this->registry->tables(),$all));
  $q=$this->db->query("SELECT TABLE_NAME,REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL");$edges=$q->fetchAll(PDO::FETCH_NUM);$order=[];
  while($tables){$moved=false;foreach($tables as$i=>$table){$ready=true;foreach($edges as[$child,$parent])if($child===$table&&$parent!==$table&&in_array($parent,$tables,true)){$ready=false;break;}if($ready){$order[]=$table;unset($tables[$i]);$moved=true;}}if(!$moved)throw new DomainException('Estrutura de módulos com dependência circular não suportada.');}
  return $order;
 }
 public function snapshot():array{
  $tables=[];$schema=[];$total=0;
  foreach($this->tables()as$table){
   $columns=$this->db->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);$schema[$table]=array_map(static fn($c)=>[$c['Field'],$c['Type'],$c['Null'],$c['Extra']],$columns);
   $rows=$this->db->query("SELECT * FROM `$table` WHERE ".$this->filter($table)." ORDER BY ".implode(',',array_map(static fn($c)=>'`'.$c['Field'].'`',array_filter($columns,static fn($c)=>$c['Key']==='PRI')?:[$columns[0]])))->fetchAll(PDO::FETCH_ASSOC);
   foreach($columns as$column)if(preg_match('/blob|binary|^bit\b/i',$column['Type']))foreach($rows as&$row)if($row[$column['Field']]!==null)$row[$column['Field']]=['__project_binary_v1'=>base64_encode((string)$row[$column['Field']])];unset($row);
   $total+=count($rows);if($total>50000)throw new DomainException('Este volume precisa de backup assistido. Nenhum dado foi alterado.');$tables[$table]=$rows;
  }
  $admins=array_map('intval',$this->db->query("SELECT id FROM project_users WHERE role='ADMIN' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
  return ['format'=>1,'base'=>($this->identity['base']??''),'modules'=>$this->registry->descriptor(),'source_project'=>$this->projectId,'source_slug'=>$this->slug,'schema'=>$schema,'admin_ids'=>$admins,'tables'=>$tables];
 }
 public function digest(array $data):string{return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
 public function summary(array $snapshot):array{$counts=[];foreach($snapshot['tables']as$t=>$rows)$counts[$t]=count($rows);$money=$this->registry->summaries($snapshot);return ['counts'=>$counts,'money'=>$money,'labels'=>$this->registry->summaryLabels()];}
 private function exclusive():void{
  if(!$this->identity)throw new DomainException('Confirme o responsável antes de continuar.');$this->lease=fopen($this->gate,'c+b');if(!$this->lease||!flock($this->lease,LOCK_EX|LOCK_NB)){if(is_resource($this->lease))fclose($this->lease);$this->lease=null;throw new DomainException('Há outra solicitação usando o projeto. Aguarde alguns segundos e tente novamente.');}
 }
 private function release():void{if(is_resource($this->lease)){flock($this->lease,LOCK_UN);fclose($this->lease);}$this->lease=null;}
 public function export():string{
  $this->exclusive();try{$this->db->beginTransaction();$data=$this->snapshot();$data['owner']=$this->identity['owner'];$data['created_at']=gmdate('c');$json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if(strlen($json)>self::MAX)throw new DomainException('Backup maior que o limite desta ferramenta.');$nonce=random_bytes(12);$key=hash_hmac('sha256',$data['owner'],$this->master,true);$tag='';$cipher=openssl_encrypt(gzencode($json,6),'aes-256-gcm',$key,OPENSSL_RAW_DATA,$nonce,$tag,self::MAGIC.$data['owner']);if($cipher===false)throw new RuntimeException('Falha ao proteger o backup.');$this->db->commit();return self::MAGIC.$data['owner'].$nonce.$tag.$cipher;}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}finally{$this->release();}
 }
 public function decode(string $bytes):array{
  if(!$this->identity||strlen($bytes)>self::MAX||!str_starts_with($bytes,self::MAGIC))throw new DomainException('Backup inválido. Use um arquivo gerado pelo sistema.');$offset=strlen(self::MAGIC);$owner=substr($bytes,$offset,32);if(!hash_equals($this->identity['owner'],$owner))throw new DomainException('Este backup pertence a outro responsável.');
  $nonce=substr($bytes,$offset+32,12);$tag=substr($bytes,$offset+44,16);$cipher=substr($bytes,$offset+60);if(strlen($nonce)!==12||strlen($tag)!==16)throw new DomainException('Backup incompleto.');
  $compressed=openssl_decrypt($cipher,'aes-256-gcm',hash_hmac('sha256',$owner,$this->master,true),OPENSSL_RAW_DATA,$nonce,$tag,self::MAGIC.$owner);if($compressed===false)throw new DomainException('Backup alterado ou não reconhecido por este Core.');
  $json=@gzdecode($compressed,self::MAX);if($json===false)throw new DomainException('Backup inválido ou maior que o limite.');$data=json_decode($json,true,64,JSON_THROW_ON_ERROR);
  if(($data['format']??null)!==1||($data['base']??'')!==($this->identity['base']??null)||($data['owner']??'')!==$owner||!is_array($data['tables']??null)||!is_array($data['schema']??null)||!is_array($data['admin_ids']??null))throw new DomainException('Formato de backup não compatível.');
  $current=$this->snapshot();if(($data['modules']??null)!==$current['modules']||$data['schema']!==$current['schema']||array_keys($data['tables'])!==array_keys($current['tables']))throw new DomainException('Os módulos ou a estrutura do banco são diferentes. Alinhe as versões antes de restaurar.');
  $total=0;foreach($data['tables']as$t=>$rows){if(!is_array($rows))throw new DomainException('Dados de backup inválidos.');$cols=array_column($data['schema'][$t],0);foreach($rows as$row){if(!is_array($row)||array_keys($row)!==$cols)throw new DomainException('Colunas de backup inválidas.');if($t==='project_users'&&($row['role']??'')==='ADMIN')throw new DomainException('O backup não pode substituir a administração.');$total++;}}if($total>50000)throw new DomainException('Backup excede o limite de registros.');return $data;
 }
 private function clear(array $tables):void{
  if($this->db->query("SHOW TABLES LIKE 'password_resets'")->fetchColumn())$this->db->exec("DELETE FROM password_resets WHERE user_id NOT IN (SELECT id FROM project_users WHERE role='ADMIN')");
  foreach(array_reverse(array_keys($tables))as$t)$this->db->exec("DELETE FROM `$t` WHERE ".$this->filter($t));
 }
 private function seed():void{$this->registry->seed($this->db);}
 private function importRows(array $data):void{
  $map=[];$max=(int)$this->db->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='project_users'")->fetchColumn();foreach($data['tables']['project_users']as$row)$max=max($max,(int)$row['id']);
  $protected=array_map('intval',$this->db->query("SELECT id FROM project_users WHERE role='ADMIN'")->fetchAll(PDO::FETCH_COLUMN));
  foreach($data['admin_ids']as$id)$map[(int)$id]=((int)$data['source_project']===$this->projectId&&in_array((int)$id,$protected,true))?(int)$id:$this->identity['actor'];foreach($data['tables']['project_users']as$row)$map[(int)$row['id']]=++$max;
  foreach($data['tables']as$table=>$rows)foreach($rows as$row){
   foreach($data['schema'][$table]as[$column,$type])if($row[$column]!==null&&preg_match('/blob|binary|^bit\b/i',$type)){if(!is_array($row[$column])||array_keys($row[$column])!==['__project_binary_v1']||!is_string($row[$column]['__project_binary_v1'])||($decoded=base64_decode($row[$column]['__project_binary_v1'],true))===false)throw new DomainException('Dado binário inválido no backup.');$row[$column]=$decoded;}
   if(in_array($table,['project_settings','finance_settings'],true))unset($row['id']);
   if($table==='project_users'){$row['id']=$map[(int)$row['id']];$row['last_login_at']=null;}
   foreach($row as$col=>&$value){if($value===null)continue;if($col==='user_id'||str_ends_with($col,'_user_id')||in_array($col,['reviewed_by','created_by','updated_by','actor_id'],true)){if(in_array($table,['players','participants'],true)&&$col==='user_id'&&in_array((int)$value,$data['admin_ids'],true))$value=null;elseif(isset($map[(int)$value]))$value=$map[(int)$value];}}unset($value);
   if($table==='project_users'&&$row['role']==='ADMIN')throw new DomainException('Administração não pode ser importada.');
   if($table==='project_settings'&&!$this->registry->settingAllowed($row))throw new DomainException('Configuração administrativa não pode ser importada.');
   if($table==='finance_settings'&&$row['setting_key']==='finance_mode')throw new DomainException('Configuração protegida.');
   $cols=array_keys($row);$sql="INSERT INTO `$table` (`".implode('`,`',$cols).'`) VALUES('.implode(',',array_fill(0,count($row),'?')).')';$this->db->prepare($sql)->execute(array_values($row));
  }
  if(isset($data['tables']['player_registration_invitations']))$this->db->exec("UPDATE player_registration_invitations SET revoked_at=COALESCE(revoked_at,NOW()) WHERE used_at IS NULL");
 }
 public function apply(string $action,string $expected,string $requestKey,?array $restore=null):bool{
  if(!in_array($action,['reset','restore'],true)||!preg_match('/^[a-f0-9]{64}$/D',$requestKey))throw new DomainException('Reabra a revisão.');
  if(!$this->mayReset())throw new DomainException('Um módulo instalado ainda não permite substituir seus dados.');
  $this->exclusive();$profile='player_profile_'.substr(hash('sha256',(string)$this->db->query('SELECT DATABASE()')->fetchColumn()),0,40);$locked=false;
  try{
   $q=$this->db->prepare('SELECT GET_LOCK(?,3)');$q->execute([$profile]);if((int)$q->fetchColumn()!==1)throw new DomainException('Há um cadastro sendo atualizado. Tente novamente.');$locked=true;
   $this->db->beginTransaction();foreach(['match_agenda_mutex','finance_team_mutex']as$t)if($this->db->query("SHOW TABLES LIKE '$t'")->fetchColumn())$this->db->query("SELECT id FROM `$t` WHERE id=1 FOR UPDATE")->fetchColumn();
   $q=$this->db->prepare('SELECT action FROM project_data_audit WHERE request_key=?');$q->execute([$requestKey]);if($old=$q->fetchColumn()){if($old!==$action)throw new DomainException('Confirmação já utilizada.');$this->db->commit();return false;}
   $current=$this->snapshot();if(!hash_equals($this->digest($current),$expected))throw new DomainException('Os dados mudaram. Reabra a revisão antes de continuar.');
   if($action==='restore'){if(!$restore||($restore['owner']??'')!==$this->identity['owner']||($restore['base']??'')!==$this->identity['base']||($restore['modules']??null)!==$current['modules']||$restore['schema']!==$current['schema']||array_keys($restore['tables']??[])!==array_keys($current['tables']))throw new DomainException('Restauração não autorizada.');}
   $summary=$this->summary($current);$this->clear($current['tables']);if($action==='reset')$this->seed();else $this->importRows($restore);
   $this->db->prepare('INSERT INTO project_data_audit(action,actor_user_id,owner_id,request_key,digest,summary_json) VALUES(?,?,?,?,?,?)')->execute([$action,$this->identity['actor'],$this->identity['owner'],$requestKey,$expected,json_encode($summary,JSON_THROW_ON_ERROR)]);
   $this->db->commit();return true;
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}finally{if($locked){$q=$this->db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$profile]);}$this->release();}
 }
}

function projectDataService(PDO $pdo,array $project):ProjectDataManager{
 require_once APP_PATH.'/helpers/core_bridge.php';$core=projectCorePdo();if(!$core)throw new DomainException('Core indisponível para conferir o responsável.');ProjectDataManager::coreSchema($core);
 $root=dirname(PROJECT_PATH,2);$dir=$root.'/storage/private/project_data';if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Proteção do backup indisponível.');
 if(file_put_contents($dir.'/.htaccess',"Require all denied\n")===false)throw new RuntimeException('Proteção dos arquivos indisponível.');
 $file=$dir.'/master.key';if(is_link($file))throw new RuntimeException('Chave inválida.');
 if(!is_file($file)){$legacy=$root.'/storage/private/football_data/master.key';$bytes=is_file($legacy)&&!is_link($legacy)?(string)file_get_contents($legacy):random_bytes(32);if(strlen($bytes)!==32)throw new RuntimeException('Chave anterior inválida.');$mask=umask(0077);$handle=@fopen($file,'x+b');if($handle){fwrite($handle,$bytes);fflush($handle);fclose($handle);}umask($mask);}
 $registry=new ProjectDataRegistry(PROJECT_PATH.'/modules');
 foreach($registry->schemas()as$schema){preg_match_all('/CREATE TABLE IF NOT EXISTS [\s\S]*?;/',(string)file_get_contents($schema),$definitions);foreach($definitions[0]as$sql)$pdo->exec($sql);}
 $databaseConfig=require APP_PATH.'/config/database.php';
 $service=new ProjectDataManager($pdo,$core,(int)($project['id']??0),basename(PROJECT_PATH),(string)file_get_contents($file),projectDataGatePath(),PROJECT_PATH.'/modules',(string)($databaseConfig['name']??''));$service->prepare();return $service;
}
