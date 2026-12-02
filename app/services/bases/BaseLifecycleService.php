<?php
declare(strict_types=1);

final class BaseLifecycleService
{
    public function __construct(private PDO $db,private string $basesRoot,private bool $production,private string $serverName=''){}
    private static function lockName(PDO $db,int $id):string{return 'base-life:'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn().':'.$id),0,40);}
    private function lock(int $id):string{$name=self::lockName($this->db,$id);$q=$this->db->prepare('SELECT GET_LOCK(?,5)');$q->execute([$name]);if((int)$q->fetchColumn()!==1)throw new DomainException('A base está em atualização. Aguarde e tente novamente.');return $name;}
    public static function uid(array $base):string{$uid=$base['base_uid']??'';return is_string($uid)&&preg_match('/^[a-f0-9]{32}$/D',$uid)?$uid:md5('core-base:'.$base['slug']);}
    private function actor(int $id,bool $super=false):void{
        $q=$this->db->prepare('SELECT role,status FROM core_users WHERE id=? FOR UPDATE');$q->execute([$id]);$u=$q->fetch(PDO::FETCH_ASSOC);
        if(!$u||(int)$u['status']!==1||!in_array($u['role'],$super?['SUPER_ADMIN']:['ADMIN','SUPER_ADMIN'],true))throw new DomainException('Acesso restrito para esta operação.');
    }
    private function base(int $id):array{$q=$this->db->prepare('SELECT * FROM bases WHERE id=? FOR UPDATE');$q->execute([$id]);$b=$q->fetch(PDO::FETCH_ASSOC);if(!$b||$b['slug']==='base')throw new DomainException('Base indisponível para esta operação.');return $b;}
    private function registry(array $base):array{
        $uid=self::uid($base);$q=$this->db->prepare('SELECT * FROM core_base_publications WHERE base_uid=? OR slug=? FOR UPDATE');$q->execute([$uid,$base['slug']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>1||($rows&&$rows[0]['base_uid']!==$uid))throw new DomainException('Identidade da base em conflito.');
        if(!$rows){$state=($base['publication_status']??'never')==='published'?'published':'never';$this->db->prepare('INSERT INTO core_base_publications(base_uid,slug,state,changed_at) VALUES(?,?,?,UTC_TIMESTAMP())')->execute([$uid,$base['slug'],$state]);$q->execute([$uid,$base['slug']]);return $q->fetch(PDO::FETCH_ASSOC);}return $rows[0];
    }
    public function dependencies(int $id):array{
        $counts=[];foreach(['projects'=>['projects','base_id'],'clones'=>['bases','cloned_from_id']]as$key=>[$table,$column]){$q=$this->db->prepare('SELECT COUNT(*) FROM `'.$table.'` WHERE `'.$column.'`=?');$q->execute([$id]);$counts[$key]=(int)$q->fetchColumn();}
        $q=$this->db->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='bases' AND REFERENCED_TABLE_SCHEMA=DATABASE()");$extra=[];
        foreach($q->fetchAll(PDO::FETCH_NUM)as[$table,$column]){if(in_array($table,['projects','bases','plan_bases','base_plan_prices','base_module_prices'],true))continue;if(!preg_match('/^[a-zA-Z0-9_]+$/D',$table)||!preg_match('/^[a-zA-Z0-9_]+$/D',$column))throw new DomainException('Dependência inválida.');$s=$this->db->prepare('SELECT COUNT(*) FROM `'.$table.'` WHERE `'.$column.'`=?');$s->execute([$id]);if($n=(int)$s->fetchColumn())$extra[$table.'.'.$column]=$n;}
        $counts['other']=$extra;return $counts;
    }
    private function requireEmpty(int $id):void{$d=$this->dependencies($id);if($d['projects']||$d['clones']||$d['other'])throw new DomainException('Resolva primeiro os projetos, bases derivadas e demais vínculos. Projetos inativos também impedem a exclusão.');}
    private function event(array $base,int $actor,string $action,array $details=[]):void{$this->db->prepare('INSERT INTO core_base_lifecycle_events(base_uid,actor_user_id,action,details_json,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())')->execute([self::uid($base),$actor,$action,json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);}
    private function saveRegistry(array $base,int $actor,string $state,?string $reference=null,?string $server=null,int $requested=0):void{
        $this->db->prepare('UPDATE core_base_publications SET state=?,server_name=?,reference_code=?,changed_by_user_id=?,changed_at=UTC_TIMESTAMP(),removal_requested=? WHERE base_uid=?')->execute([$state,$server??$this->serverName,$reference,$actor,$requested,self::uid($base)]);
    }
    public function change(int $actor,int $id,string $action,array $input=[]):void{
        $lock=$this->lock($id);$this->db->beginTransaction();try{
            $this->actor($actor,$this->production||$action==='confirm_unpublished');$b=$this->base($id);$r=$this->registry($b);$uid=self::uid($b);
            if(in_array($action,['withdraw','request_delete','confirm_unpublished'],true)&&($input['confirm_slug']??null)!==$b['slug'])throw new DomainException('Digite o identificador da base para confirmar.');
            if(!$this->production){
                if(in_array($action,['testing','ready'],true)){$this->db->prepare('UPDATE bases SET preparation_status=?,is_protected=? WHERE id=?')->execute([$action,$action==='ready'?1:0,$id]);}
                elseif($action==='publish'){
                    if(($b['preparation_status']??'testing')!=='ready')throw new DomainException('Marque a base como Pronta antes de registrar sua publicação.');
                    if(!is_file($this->basesRoot.'/'.$b['slug'].'/app/database/schema.sql'))throw new DomainException('Schema da base não encontrado.');
                    $this->db->prepare("UPDATE bases SET publication_status='published',base_stage='published',is_protected=1 WHERE id=?")->execute([$id]);$this->saveRegistry($b,$actor,'published');
                }elseif($action==='confirm_unpublished'){
                    $this->requireEmpty($id);$server=trim((string)($input['server_name']??''));$reference=$input['reference_code']??'';
                    if(($input['confirmed']??'')!=='1'||$server===''||mb_strlen($server)>200||preg_match('/[\x00-\x1f]/',$server)||!is_string($reference)||!preg_match('/^[a-f0-9]{32}\.[a-f0-9]{32}$/D',$reference)||!str_starts_with($reference,$uid.'.'))throw new DomainException('Informe o servidor, o comprovante desta base e a confirmação da retirada.');
                    if(($b['publication_status']??'never')!=='published')throw new DomainException('Esta base não tem publicação pendente de confirmação.');
                    $this->db->prepare("UPDATE bases SET publication_status='unpublished',base_stage='archived',is_protected=0 WHERE id=?")->execute([$id]);$this->saveRegistry($b,$actor,'unpublished',$reference,$server);
                }else throw new DomainException('Operação disponível apenas no servidor.');
            }else{
                $state=$b['server_status']??'published';
                if($action==='discontinue'){
                    if($state!=='published')throw new DomainException('A base não está publicada.');
                    $this->db->prepare("UPDATE bases SET server_status='discontinued',base_stage='archived',status=0,showcase_status=0,is_protected=1 WHERE id=?")->execute([$id]);$this->saveRegistry($b,$actor,'discontinued');
                }elseif($action==='reactivate'){
                    if(!in_array($state,['discontinued','unpublished'],true))throw new DomainException('A base não está descontinuada ou despublicada.');
                    if(!is_file($this->basesRoot.'/'.$b['slug'].'/base.json'))throw new DomainException('Restaure os arquivos desta base antes de reativar.');
                    $this->db->prepare("UPDATE bases SET server_status='published',publication_status='published',base_stage='published',status=1,is_protected=1 WHERE id=?")->execute([$id]);$this->saveRegistry($b,$actor,'published');
                }elseif($action==='withdraw'){
                    $this->requireEmpty($id);if(!in_array($state,['published','discontinued'],true))throw new DomainException('A base já está despublicada.');
                    $reference=$uid.'.'.bin2hex(random_bytes(16));$this->db->prepare("UPDATE bases SET server_status='unpublished',publication_status='unpublished',base_stage='archived',status=0,showcase_status=0,is_protected=1 WHERE id=?")->execute([$id]);$this->saveRegistry($b,$actor,'unpublished',$reference);
                }elseif($action==='request_delete'){
                    $this->requireEmpty($id);if($state!=='unpublished'||$r['state']!=='unpublished')throw new DomainException('Despublique a base antes de solicitar sua exclusão.');
                    $this->saveRegistry($b,$actor,'unpublished',$r['reference_code'],null,1);
                }else throw new DomainException('Preparação e confirmação local não alteram a publicação no servidor.');
            }
            $this->event($b,$actor,$action,['server'=>$input['server_name']??$this->serverName,'reference'=>$input['reference_code']??null]);$this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}finally{$this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }
    public function remove(int $actor,int $id,bool $worker=false):string{
        if($this->production&&(!$worker||PHP_SAPI!=='cli'||(function_exists('posix_geteuid')&&posix_geteuid()!==0)))throw new DomainException('A retirada de arquivos no servidor exige manutenção autorizada.');
        $lock=$this->lock($id);$moved=false;$source='';$destination='';$mode=0755;$this->db->beginTransaction();try{
            $this->actor($actor,true);$b=$this->base($id);$r=$this->registry($b);$this->requireEmpty($id);
            if($this->production){if($b['server_status']!=='unpublished'||$r['state']!=='unpublished'||!(int)$r['removal_requested'])throw new DomainException('Exclusão não solicitada para esta base.');}
            elseif(($b['publication_status']??'never')==='published'||($b['publication_status']==='unpublished'&&(!$r['reference_code']||!$r['server_name'])))throw new DomainException('Confirme primeiro a retirada no servidor.');
            $root=realpath($this->basesRoot);if(!$root||is_link($this->basesRoot)||!preg_match('/^[a-z0-9][a-z0-9-]*$/D',$b['slug']))throw new DomainException('Diretório de bases inválido.');
            $source=$root.'/'.$b['slug'];$destination=$root.'/.retired-'.self::uid($b).'-'.bin2hex(random_bytes(6));
            if(is_dir($source)){
                if(is_link($source)||realpath($source)!==$source||file_exists($destination))throw new DomainException('Caminho da base inválido.');
                $manifestFile=$source.'/base.json';if(is_link($manifestFile))throw new DomainException('Manifesto simbólico não permitido.');$manifest=json_decode((string)file_get_contents($manifestFile),true,512,JSON_THROW_ON_ERROR);
                if(($manifest['slug']??null)!==$b['slug']||self::uid($manifest)!==self::uid($b))throw new DomainException('Identidade dos arquivos não corresponde à base.');
                $mode=fileperms($source)&0777;if(!rename($source,$destination))throw new DomainException('Não foi possível arquivar os arquivos. A base foi preservada.');$moved=true;
            }
            $snapshot=['base'=>$b,'settings'=>[]];foreach(['plan_bases','base_plan_prices','base_module_prices']as$table){$q=$this->db->prepare('SELECT * FROM `'.$table.'` WHERE base_id=?');$q->execute([$id]);$snapshot['settings'][$table]=$q->fetchAll(PDO::FETCH_ASSOC);$this->db->prepare('DELETE FROM `'.$table.'` WHERE base_id=?')->execute([$id]);}
            $encoded=json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            if($moved){if(file_put_contents($destination.'/.retirement.json',$encoded,LOCK_EX)===false)throw new DomainException('Não foi possível registrar a recuperação.');chmod($destination.'/.retirement.json',0600);chmod($destination,0700);}
            $reference=$r['reference_code']?:self::uid($b).'.'.bin2hex(random_bytes(16));$this->saveRegistry($b,$actor,'removed',$reference,$r['server_name']?:$this->serverName);
            $this->db->prepare('UPDATE core_base_publications SET backup_path=?,backup_json=? WHERE base_uid=?')->execute([$moved?basename($destination):null,$encoded,self::uid($b)]);
            $this->db->prepare('DELETE FROM bases WHERE id=?')->execute([$id]);$this->event($b,$actor,'removed',['reference'=>$reference,'recovery'=>$moved?basename($destination):null]);$this->db->commit();return $reference;
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($moved&&is_dir($destination)&&!file_exists($source)){chmod($destination,$mode);rename($destination,$source);}throw $e;}finally{$this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }
    public static function acceptsRelease(PDO $db,array $manifest,bool $checkPreparation=true):bool{
        if($checkPreparation&&isset($manifest['preparation_status'])&&$manifest['preparation_status']!=='ready')return false;
        if($checkPreparation&&isset($manifest['publication_status'])&&$manifest['publication_status']!=='published')return false;
        if(!$db->query("SHOW TABLES LIKE 'core_base_publications'")->fetchColumn())return true;
        $q=$db->prepare('SELECT base_uid,state,removal_requested FROM core_base_publications WHERE base_uid=? OR slug=?');$q->execute([self::uid($manifest),$manifest['slug']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>1)return false;
        return !$rows||($rows[0]['base_uid']===self::uid($manifest)&&in_array($rows[0]['state'],['never','published'],true)&&!(int)$rows[0]['removal_requested']);
    }
    public static function assertUpdatesAllowed(PDO $db,int $baseId):void{
        $lock=$db->prepare('SELECT GET_LOCK(?,5)');$lock->execute([self::lockName($db,$baseId)]);if((int)$lock->fetchColumn()!==1)throw new DomainException('A base está em manutenção.');
        $q=$db->prepare('SELECT * FROM bases WHERE id=?');$q->execute([$baseId]);$base=$q->fetch(PDO::FETCH_ASSOC);
        if(!$base||in_array($base['server_status']??'published',['discontinued','unpublished'],true))throw new DomainException('Atualizações bloqueadas: a base está descontinuada ou despublicada.');
        if(!self::acceptsRelease($db,['slug'=>$base['slug'],'base_uid'=>self::uid($base)],false))throw new DomainException('Atualizações bloqueadas pelo registro de retirada desta base.');
    }
}
