<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);require $root.'/app/services/projects/system/project_data_manager.php';require $root.'/app/services/projects/ProjectInstaller.php';require $root.'/app/services/projects/ProjectSystemInstaller.php';
$db=(coreTestConfig($root))['db'];$server=new PDO('mysql:host='.$db['host'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$suffix=bin2hex(random_bytes(4));$names=[];$temp=sys_get_temp_dir().'/system-data-'.$suffix;mkdir($temp,0700,true);$master=random_bytes(32);
function systemCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$pdoFor=static function(string $name)use($db):PDO{return new PDO('mysql:host='.$db['host'].';dbname='.$name.';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);};
try{
 $coreName='test_system_core_'.$suffix;$names[]=$coreName;$server->exec("CREATE DATABASE `$coreName`");$core=$pdoFor($coreName);$core->exec("CREATE TABLE bases(id INT PRIMARY KEY,slug VARCHAR(80));CREATE TABLE projects(id INT PRIMARY KEY,slug VARCHAR(80),path VARCHAR(150),owner_email VARCHAR(150),status VARCHAR(20),base_id INT);CREATE TABLE project_wallet_movements(id INT PRIMARY KEY,amount DECIMAL(12,2));INSERT INTO project_wallet_movements VALUES(1,321.45)");ProjectDataManager::installCoreSchema($core);
 $cases=[
 'base'=>null,
 'cripto'=>["INSERT INTO crypto_wallets(name,slug,type) VALUES('Carteira teste','carteira-teste','base')",'crypto_wallets',"slug='carteira-teste'"],
 'financeiro'=>["INSERT INTO finance_categories(name) VALUES('Categoria teste')",'finance_categories',"name='Categoria teste'"],
 'marketing'=>["INSERT INTO landing_page_pages(title,slug,headline) VALUES('Teste','teste','Teste')",'landing_page_pages',"slug='teste'"],
 'meu-trabalho'=>["INSERT INTO holerite_receipts(owner_user_id,employer,employee_name,reference_month,net_amount) VALUES(1,'Empresa teste','Admin','2026-11-01',432.15)",'holerite_receipts',"employer='Empresa teste'"],
 'tips-survivor'=>["INSERT INTO tips_competitions(name,slug,winner_user_id) VALUES('Teste','teste',1)",'tips_competitions',"slug='teste'"]
 ];$id=0;$previousBytes=null;
 foreach($cases as$base=>$case){$id++;$slug='sys-'.$base.'-'.$suffix;$name=$base==='base'?'legacy_system_'.$suffix:'project_'.str_replace('-','_',$slug);$names[]=$name;$server->exec("CREATE DATABASE `$name`");$p=$pdoFor($name);$p->exec((string)file_get_contents($root.'/bases/'.$base.'/app/database/schema.sql'));ProjectInstaller::installModuleSchemas($p,$root.'/bases/'.$base);
  $core->prepare('INSERT INTO bases VALUES(?,?)')->execute([$id,$base]);$core->prepare("INSERT INTO projects VALUES(?,?,?,'owner@example.test','active',?)")->execute([$id,$slug,'/projects/'.$slug,$id]);
  $p->prepare("INSERT INTO project_users(id,name,email,username,password,role,status) VALUES(1,'Admin','owner@example.test','admin',?,'ADMIN','active')")->execute([password_hash('system-test-pass',PASSWORD_DEFAULT)]);
  $p->exec("UPDATE project_settings SET setting_value='Identidade teste' WHERE setting_key='site_name'");if($case)$p->exec($case[0]);if($base==='meu-trabalho'){$pdf="%PDF-1.7\x00\xff\x80binary-test";$p->prepare("INSERT INTO holerite_attachments(receipt_id,original_name,pdf) VALUES(?,'teste.pdf',?)")->execute([(int)$p->lastInsertId(),$pdf]);}
  $service=new ProjectDataManager($p,$core,$id,$slug,$master,$temp.'/'.$base.'.lock',$root.'/bases/'.$base.'/modules',$name);$service->prepare();$service->authorize(1,'system-test-pass');$wrong=new ProjectDataManager($p,$core,$id,$slug,$master,$temp.'/wrong.lock',$root.'/bases/'.$base.'/modules','wrong_database');try{$wrong->authorize(1);throw new RuntimeException('Banco errado aceito');}catch(DomainException $e){systemCheck(str_contains($e->getMessage(),'banco'),'Validação de banco incorreta');}$admin=$p->query('SELECT * FROM project_users')->fetchAll(PDO::FETCH_ASSOC);$settings=$p->query("SELECT * FROM project_settings WHERE setting_key='site_name'")->fetchAll(PDO::FETCH_ASSOC);$snapshot=$service->snapshot();$bytes=$service->export();$incoming=$service->decode($bytes);
  if($previousBytes){try{$service->decode($previousBytes);throw new RuntimeException('Backup de outra base aceito');}catch(DomainException){}}$previousBytes=$bytes;
  $service->apply('reset',$service->digest($snapshot),bin2hex(random_bytes(32)));if($case)systemCheck((int)$p->query('SELECT COUNT(*) FROM '.$case[1].' WHERE '.$case[2])->fetchColumn()===0,'Reset não removeu dado de '.$base);
  systemCheck($p->query('SELECT * FROM project_users')->fetchAll(PDO::FETCH_ASSOC)===$admin,'Admin alterado em '.$base);systemCheck($p->query("SELECT * FROM project_settings WHERE setting_key='site_name'")->fetchAll(PDO::FETCH_ASSOC)===$settings,'Identidade alterada em '.$base);
  $service->apply('restore',$service->digest($service->snapshot()),bin2hex(random_bytes(32)),$incoming);$restored=$service->snapshot()['tables'];$expected=$snapshot['tables'];foreach(['project_settings','finance_settings']as$table){foreach($restored[$table]??[]as$i=>$row)unset($restored[$table][$i]['id']);foreach($expected[$table]??[]as$i=>$row)unset($expected[$table][$i]['id']);}systemCheck($restored===$expected,'Restauração diferente em '.$base);if($base==='meu-trabalho')systemCheck($p->query('SELECT pdf FROM holerite_attachments')->fetchColumn()===$pdf,'Anexo binário alterado');
  $p->exec('CREATE TABLE unknown_module_data(id INT PRIMARY KEY)');try{$service->snapshot();throw new RuntimeException('Tabela desconhecida aceita');}catch(DomainException $e){systemCheck(str_contains($e->getMessage(),'unknown_module_data'),'Bloqueio sem orientação');}$p->exec('DROP TABLE unknown_module_data');
  echo $base.': backup/reset/restore PASS'.PHP_EOL;
 }
 systemCheck($core->query('SELECT amount FROM project_wallet_movements WHERE id=1')->fetchColumn()==='321.45','Carteira Core alterada');
 // Distribution is repeatable; dry-run must leave every file and bootstrap untouched.
 foreach(array_merge(glob($root.'/bases/*',GLOB_ONLYDIR),glob($root.'/projects/*',GLOB_ONLYDIR))as$target)if(is_file($target.'/base.json')||is_file($target.'/project.json'))systemCheck(ProjectSystemInstaller::sync($target,true)===[],'Sistema desatualizado em '.basename($target));
 echo 'project_system_data_test=PASS (6 bases, cross-base isolation, unknown-module guard, identity/Core preservation, idempotent distribution)'.PHP_EOL;
}finally{foreach($names as$name)$server->exec('DROP DATABASE IF EXISTS `'.$name.'`');foreach(glob($temp.'/*')?:[]as$file)unlink($file);rmdir($temp);}
