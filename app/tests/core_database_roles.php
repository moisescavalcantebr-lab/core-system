<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$source=dirname(__DIR__,2);require __DIR__.'/database_config.php';require $source.'/app/bootstrap/autoload.php';require $source.'/app/helpers/environment.php';require $source.'/app/helpers/base_manifest.php';
$adminConfig=coreTestConfig($source)['db'];$server=CoreDatabaseRoles::connect($adminConfig);
$tag=bin2hex(random_bytes(6));$core='test_core_roles_'.$tag;$fixture=$source.'/tmp/core-roles-'.$tag;
define('ROOT_PATH',$fixture);define('APP_PATH',$source.'/app');define('BASES_PATH',$source.'/bases');define('PROJECTS_PATH',$fixture.'/projects');define('STORAGE_PATH',$fixture.'/storage');
$databases=[];$accountNames=[];$checks=0;$newConfig=null;
function roleCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
function roleDenied(Closure $call,string $message):void{try{$call();}catch(PDOException $e){roleCheck(in_array((int)($e->errorInfo[1]??0),[1044,1142,1143,1227],true),$message);return;}throw new RuntimeException($message);}
try{
    mkdir($fixture.'/env',0755,true);mkdir(PROJECTS_PATH,0755,true);mkdir(STORAGE_PATH,0755,true);
    $server->exec('CREATE DATABASE `'.$core.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$adminConfig['name']=$core;$pdo=CoreDatabaseRoles::connect($adminConfig);
    $pdo->exec((string)file_get_contents($source.'/app/database/schema.sql'));(new CoreSchemaMigration($pdo,$source))->migrate(true);
    $config=['app'=>['environment'=>'local'],'app_url'=>'https://localhost:8443','db'=>$adminConfig,'project_db'=>['host'=>$adminConfig['host'],'charset'=>'utf8mb4'],'api_key'=>'fixture-key'];
    file_put_contents($fixture.'/env/env.production.php','<?php return '.var_export($config,true).';');
    $pdo->prepare("INSERT INTO core_users(name,email,password,role,status) VALUES('Fixture','role@example.invalid',?,'SUPER_ADMIN',1)")->execute([password_hash('fixture-password',PASSWORD_DEFAULT)]);$actor=(int)$pdo->lastInsertId();
    $base=(int)$pdo->query('SELECT id FROM bases ORDER BY id LIMIT 1')->fetchColumn();$plan=(int)$pdo->query('SELECT id FROM plans ORDER BY id LIMIT 1')->fetchColumn();
    $manager=new ProjectDatabaseService($server,$config['project_db']);$projects=[];
    foreach(['one','two']as$label){
        $slug='role-'.$label.'-'.$tag;$name=ProjectProvisioner::projectDatabaseName($slug);$databases[]=$name;$manager->createDatabase($name);$db=$manager->createAccount($name);$accountNames[]=$db['user'];
        ProjectDatabaseService::connect($db)->exec((string)file_get_contents($source.'/bases/base/app/database/schema.sql'));
        mkdir(PROJECTS_PATH.'/'.$slug.'/app/config',0755,true);ProjectDatabaseService::writeConfig(PROJECTS_PATH.'/'.$slug,$db);
        $pdo->prepare("INSERT INTO projects(name,slug,owner_name,owner_email,base_id,plan_id,path,status,billing_status) VALUES(?,?,?,?,?,?,?,'active','active')")->execute(['Fixture',$slug,'Fixture','owner@example.invalid',$base,$plan,'/projects/'.$slug]);$id=(int)$pdo->lastInsertId();
        ProjectInstaller::syncFromDatabase($pdo,$id);$projects[$label]=['id'=>$id,'slug'=>$slug,'db'=>$db];
    }
    $report=(new CoreRoleSetup($pdo,$config,$fixture,$source))->apply($actor);roleCheck($report['roles_separated'],'Papéis não separados.');
    $newConfig=require $fixture.'/env/env.production.php';$accountNames[]=$newConfig['db']['user'];$provisioner=CoreDatabaseRoles::privateConfig($newConfig['project_provisioner']['credentials_file']);$accountNames[]=$provisioner['user'];
    $runtime=CoreDatabaseRoles::connect($newConfig['db']);$runtime->query('SELECT 1 FROM core_users LIMIT 0');roleCheck(true,'Runtime não lê Core.');
    roleDenied(fn()=>$runtime->exec('CREATE TABLE runtime_forbidden(id INT)'),'Runtime criou tabela.');
    roleDenied(fn()=>$runtime->query('SELECT 1 FROM `'.$projects['one']['db']['name'].'`.project_users LIMIT 0'),'Runtime acessou banco de projeto diretamente.');
    roleDenied(fn()=>$runtime->exec('CREATE USER '.$runtime->quote('role_forbidden_'.$tag)."@'%'"),'Runtime criou usuário MySQL.');
    $adminRole=CoreDatabaseRoles::connect($provisioner);
    roleDenied(fn()=>$adminRole->query('SELECT 1 FROM core_users LIMIT 0'),'Provisionador acessou usuários do Core.');
    roleDenied(fn()=>$adminRole->exec('CREATE TABLE forbidden_admin_table(id INT)'),'Provisionador alterou schema do Core.');
    $bridges=[];
    foreach($projects as$label=>$project){$db=CoreDatabaseRoles::bridgeConfig($newConfig,PROJECTS_PATH.'/'.$project['slug']);$accountNames[]=$db['user'];$bridges[$label]=$db;}
    roleCheck($bridges['one']['user']!==$bridges['two']['user'],'Integrações compartilharam conta.');
    $bridge=CoreDatabaseRoles::connect($bridges['one']);
    roleDenied(fn()=>$bridge->query('SELECT 1 FROM core_users LIMIT 0'),'Integração acessou usuários do Core.');
    roleDenied(fn()=>$bridge->query('SELECT 1 FROM `'.$projects['two']['db']['name'].'`.project_users LIMIT 0'),'Integração acessou usuários de outro projeto.');
    roleDenied(fn()=>$bridge->exec('CREATE TABLE forbidden_bridge_table(id INT)'),'Integração criou tabela no Core.');
    $bridgeManager=ProjectDatabaseService::fromConfig($newConfig);
    $bridgePath=PROJECTS_PATH.'/'.$projects['one']['slug'];
    roleCheck($bridgeManager->installBridge($bridgePath,$core,$projects['one']['db']['name'])===null,'Integração existente não foi preservada.');
    $foreignRejected=false;
    try{$bridgeManager->installBridge($bridgePath,$core,$projects['two']['db']['name']);}catch(RuntimeException $e){$foreignRejected=true;}
    roleCheck($foreignRejected,'Credencial copiada de outro projeto foi aceita.');
    require_once $source.'/app/services/projects/templates/project_local_tokens.php';
    $token=bin2hex(random_bytes(32));$project=$projects['one'];
    $runtime->prepare('INSERT INTO project_access_tokens(project_id,email,token,expires_at,used) VALUES(?,?,?,NOW()+INTERVAL 1 HOUR,0)')->execute([$project['id'],'owner@example.invalid',$token]);
    $baseSlug=$runtime->query('SELECT slug FROM bases WHERE id='.$base)->fetchColumn();
    (new ProjectLocalAccessTokens($bridge,$project['id'],$project['slug'],$project['db']['name'],$baseSlug))->setPassword($token,'fixture-password');
    roleCheck((int)$runtime->query('SELECT used FROM project_access_tokens WHERE project_id='.$project['id'])->fetchColumn()===1,'Integração não consumiu token.');
    roleCheck((int)ProjectDatabaseService::connect($project['db'])->query('SELECT COUNT(*) FROM project_users')->fetchColumn()===1,'Integração não gravou senha.');
    $slug='role-new-'.$tag;$databases[]=ProjectProvisioner::projectDatabaseName($slug);
    $created=ProjectProvisioner::createFreeProject($runtime,['name'=>'Novo restrito','slug'=>$slug,'owner_name'=>'Fixture','owner_email'=>'new@example.invalid','base_id'=>$base]);
    $createdDb=ProjectDatabaseConfig::load(PROJECTS_PATH.'/'.$slug.'/app/config/database.php',PROJECTS_PATH);$accountNames[]=$createdDb['user'];
    $createdBridge=CoreDatabaseRoles::bridgeConfig($newConfig,PROJECTS_PATH.'/'.$slug);$accountNames[]=$createdBridge['user'];
    roleCheck($created['project_id']>0&&ProjectDatabaseService::isolated($createdDb),'Criação falhou com runtime restrito.');
    roleCheck((new CoreRoleSetup($pdo,$newConfig,$fixture,$source))->apply($actor)['roles_separated'],'Separação não foi idempotente.');
    ProjectDatabaseService::fromConfig($newConfig)->remove($createdDb['name'],$createdDb,$createdBridge);
    $removed=$server->prepare('SELECT COUNT(*) FROM mysql.user WHERE User IN (?,?)');$removed->execute([$createdDb['user'],$createdBridge['user']]);
    roleCheck((int)$removed->fetchColumn()===0,'Remoção pelo provisionador deixou contas do projeto/integração.');
    if(function_exists('posix_seteuid')&&posix_geteuid()===0){
        $gid=posix_getegid();$www=posix_getpwnam('www-data');posix_setegid($www['gid']);posix_seteuid($www['uid']);
        try{clearstatcache();$mh=@fopen($newConfig['database_roles']['maintenance_file'],'rb');$ph=@fopen($newConfig['project_provisioner']['credentials_file'],'rb');$maintenanceReadable=is_resource($mh);$provisionerReadable=is_resource($ph);if(is_resource($mh))fclose($mh);if(is_resource($ph))fclose($ph);}
        finally{posix_seteuid(0);posix_setegid($gid);}
        roleCheck(!$maintenanceReadable&&$provisionerReadable,'Usuário web acessa manutenção ou não lê provisionador.');
    }
    echo "PASS: {$checks} verificações de runtime DML, administração separada, integrações exclusivas, token/senha atômicos, novo projeto e arquivos privados. Recursos descartáveis.\n";
}finally{
    foreach(glob(PROJECTS_PATH.'/*/app/config/core_bridge.php')?:[]as$file){try{$d=CoreDatabaseRoles::privateConfig($file);$accountNames[]=$d['user'];}catch(Throwable $e){}}
    if(is_file($fixture.'/env/env.production.php')){try{$last=require $fixture.'/env/env.production.php';if(($last['db']['name']??'')===$core&&str_starts_with($last['db']['user']??'','mpw_cr_'))$accountNames[]=$last['db']['user'];}catch(Throwable $e){}}
    foreach(array_unique($accountNames)as$user)if(preg_match('/^mpw_(?:p|b|cr|cp)_[a-f0-9]{16,20}$/D',$user))$server->exec('DROP USER IF EXISTS '.$server->quote($user)."@'%'");
    $server->exec('DROP USER IF EXISTS '.$server->quote('role_forbidden_'.$tag)."@'%'");
    foreach($databases as$name)if(str_ends_with($name,$tag)&&preg_match('/^project_[a-z0-9_]+$/D',$name))$server->exec('DROP DATABASE IF EXISTS `'.$name.'`');
    $server->exec('DROP DATABASE IF EXISTS `'.$core.'`');
    if(is_dir($fixture)){$remove=static function(string $dir)use(&$remove):void{foreach(scandir($dir)?:[]as$name){if($name==='.'||$name==='..')continue;$path=$dir.'/'.$name;if(is_dir($path)&&!is_link($path))$remove($path);else unlink($path);}rmdir($dir);};$remove($fixture);}
}
