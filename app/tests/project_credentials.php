<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
if(PHP_SAPI!=='cli')exit(1);
$source=dirname(__DIR__,2);require $source.'/app/bootstrap/autoload.php';require $source.'/app/helpers/environment.php';require $source.'/app/helpers/base_manifest.php';
$config=coreTestConfig($source);$adminDb=$config['db'];
$server=new PDO('mysql:host='.$adminDb['host'].';charset=utf8mb4',$adminDb['user'],$adminDb['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$tag=bin2hex(random_bytes(6));$coreName='test_project_credentials_'.$tag;$fixture=$source.'/tmp/project-credentials-'.$tag;
define('ROOT_PATH',$fixture);define('APP_PATH',$source.'/app');define('BASES_PATH',$source.'/bases');define('PROJECTS_PATH',$fixture.'/projects');define('STORAGE_PATH',$fixture.'/storage');
$users=[];$databases=[];$checks=0;$legacyUser=null;
function credentialCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
function credentialDenied(Closure $call,string $message):void{try{$call();}catch(PDOException $e){credentialCheck(in_array((int)($e->errorInfo[1]??0),[1044,1142,1143],true),$message);return;}throw new RuntimeException($message);}
try{
    mkdir($fixture.'/env',0700,true);mkdir(PROJECTS_PATH,0700,true);mkdir(STORAGE_PATH,0700,true);
    $server->exec('CREATE DATABASE `'.$coreName.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo=new PDO('mysql:host='.$adminDb['host'].';dbname='.$coreName.';charset=utf8mb4',$adminDb['user'],$adminDb['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec((string)file_get_contents($source.'/app/database/schema.sql'));(new CoreSchemaMigration($pdo,$source))->migrate(true);
    $testConfig=$config;$testConfig['app']['environment']='local';$testConfig['db']['name']=$coreName;unset($testConfig['project_db']['admin_user']);unset($testConfig['project_provisioner']);
    $testConfig['database_roles']['enabled']=false;
    file_put_contents($fixture.'/env/env.production.php','<?php return '.var_export($testConfig,true).';');chmod($fixture.'/env/env.production.php',0600);
    $base=(int)$pdo->query("SELECT id FROM bases WHERE slug='base' LIMIT 1")->fetchColumn();
    if(!$base){$pdo->exec("INSERT INTO bases(name,slug,status) VALUES('Fixture','base',1)");$base=(int)$pdo->lastInsertId();}
    $created=[];
    foreach(['one','two']as$label){
        $slug='cred-'.$label.'-'.$tag;$database=ProjectProvisioner::projectDatabaseName($slug);$databases[]=$database;
        $result=ProjectProvisioner::createFreeProject($pdo,['name'=>'Projeto semelhante','slug'=>$slug,'owner_name'=>'Proprietário '.$label,'owner_email'=>$label.'@example.invalid','base_id'=>$base]);
        $db=ProjectDatabaseConfig::load(PROJECTS_PATH.'/'.$slug.'/app/config/database.php',PROJECTS_PATH);$users[]=$db['user'];
        $metadata=json_decode((string)file_get_contents(PROJECTS_PATH.'/'.$slug.'/project.json'),true,32,JSON_THROW_ON_ERROR);
        $created[$label]=['id'=>$result['project_id'],'db'=>$db,'metadata'=>$metadata,'slug'=>$slug];
        credentialCheck(ProjectDatabaseService::isolated($db),'Conta do projeto não ficou exclusiva.');
        ProjectDatabaseService::connect($db)->query('SELECT 1 FROM project_users LIMIT 0');credentialCheck(true,'Acesso ao próprio banco falhou.');
    }
    $a=$created['one'];$b=$created['two'];
    credentialCheck($a['db']['user']!==$b['db']['user']&&$a['db']['pass']!==$b['db']['pass'],'Projetos compartilharam credenciais.');
    credentialCheck($a['metadata']['core_api_key']!==$b['metadata']['core_api_key'],'Projetos compartilharam chave API.');
    $client=ProjectDatabaseService::connect($a['db']);
    credentialDenied(fn()=>$client->query('SELECT 1 FROM `'.$b['db']['name'].'`.project_users LIMIT 0'),'Projeto A acessou B.');
    credentialDenied(fn()=>$client->query('SELECT 1 FROM `'.$coreName.'`.core_users LIMIT 0'),'Projeto acessou Core.');
    $lookalike=preg_replace('/^project_/','projectX',$a['db']['name']);$databases[]=$lookalike;
    $server->exec('CREATE DATABASE `'.$lookalike.'`');$server->exec('CREATE TABLE `'.$lookalike.'`.project_users(id INT)');
    credentialDenied(fn()=>$client->query('SELECT 1 FROM `'.$lookalike.'`.project_users LIMIT 0'),'Wildcard no GRANT permitiu banco semelhante.');
    $api=new ProjectApiCredentials($pdo);
    credentialCheck($api->authorize($a['id'],$a['metadata']['core_api_key']),'Chave própria foi recusada.');
    credentialCheck(!$api->authorize($b['id'],$a['metadata']['core_api_key']),'Chave de A autorizou B.');
    credentialCheck(!$api->authorize($a['id'],(string)$config['api_key'],(string)$config['api_key']),'Chave global autorizou projeto migrado.');
    $custom=$a['metadata'];$custom['custom_fixture']='keep';file_put_contents(PROJECTS_PATH.'/'.$a['slug'].'/project.json',json_encode($custom,JSON_THROW_ON_ERROR));
    ProjectInstaller::syncFromDatabase($pdo,$a['id']);
    $again=json_decode((string)file_get_contents(PROJECTS_PATH.'/'.$a['slug'].'/project.json'),true);
    credentialCheck($again['core_api_key']===$a['metadata']['core_api_key'],'Sincronização rotacionou chave implicitamente.');
    credentialCheck(($again['custom_fixture']??null)==='keep','Sincronização removeu metadados personalizados.');
    $manager=new ProjectDatabaseService($server,$testConfig['project_db']);
    credentialCheck(!$manager->migrate(PROJECTS_PATH.'/'.$a['slug'],PROJECTS_PATH,$a['db']['name']),'Migração não foi idempotente.');
    $legacyConfig=['host'=>$adminDb['host'],'name'=>$a['db']['name'],'user'=>$adminDb['user'],'pass'=>$adminDb['pass'],'charset'=>'utf8mb4'];
    ProjectDatabaseService::writeConfig(PROJECTS_PATH.'/'.$a['slug'],$legacyConfig);
    $rowCount=(int)$server->query('SELECT COUNT(*) FROM `'.$a['db']['name'].'`.project_users')->fetchColumn();
    credentialCheck($manager->migrate(PROJECTS_PATH.'/'.$a['slug'],PROJECTS_PATH,$a['db']['name']),'Conta legada não migrou.');
    $migrated=ProjectDatabaseConfig::load(PROJECTS_PATH.'/'.$a['slug'].'/app/config/database.php',PROJECTS_PATH);$users[]=$migrated['user'];
    credentialCheck(ProjectDatabaseService::isolated($migrated)&&(int)ProjectDatabaseService::connect($migrated)->query('SELECT COUNT(*) FROM project_users')->fetchColumn()===$rowCount,'Migração alterou dados ou não isolou conta.');
    credentialDenied(fn()=>ProjectDatabaseService::connect($migrated)->query('SELECT 1 FROM `'.$b['db']['name'].'`.project_users LIMIT 0'),'Conta migrada acessou outro projeto.');
    $api->revoke($a['id']);credentialCheck(!$api->authorize($a['id'],$a['metadata']['core_api_key']),'Revogação não funcionou.');
    $refused=false;try{ProjectInstaller::syncFromDatabase($pdo,$a['id']);}catch(RuntimeException $e){$refused=true;}
    credentialCheck($refused&&!$api->authorize($a['id'],$a['metadata']['core_api_key']),'Sincronização reativou chave revogada.');
    $before=(string)file_get_contents(PROJECTS_PATH.'/'.$b['slug'].'/app/config/database.php');
    $badPath=PROJECTS_PATH.'/bad-'.$tag;mkdir($badPath.'/app/config',0700,true);
    $emptyDb='project_empty_'.$tag;$databases[]=$emptyDb;$manager->createDatabase($emptyDb);
    $old=['host'=>$adminDb['host'],'name'=>$emptyDb,'user'=>$adminDb['user'],'pass'=>$adminDb['pass'],'charset'=>'utf8mb4'];
    ProjectDatabaseService::writeConfig($badPath,$old);$oldHash=hash_file('sha256',$badPath.'/app/config/database.php');
    $accountsBefore=(int)$server->query("SELECT COUNT(*) FROM mysql.user WHERE User LIKE 'mpw\\_p\\_%'")->fetchColumn();
    $failed=false;try{$manager->migrate($badPath,PROJECTS_PATH,$emptyDb);}catch(Throwable $e){$failed=true;}
    credentialCheck($failed&&$oldHash===hash_file('sha256',$badPath.'/app/config/database.php'),'Falha de migração alterou configuração anterior.');
    credentialCheck((int)$server->query("SELECT COUNT(*) FROM mysql.user WHERE User LIKE 'mpw\\_p\\_%'")->fetchColumn()===$accountsBefore,'Falha deixou conta recém-criada.');
    credentialCheck((string)file_get_contents(PROJECTS_PATH.'/'.$b['slug'].'/app/config/database.php')===$before,'Falha afetou outro projeto.');
    $legacyUser='mpw_legacy_'.$tag;$legacyPass=bin2hex(random_bytes(32));
    $server->exec('CREATE USER '.$server->quote($legacyUser)."@'%' IDENTIFIED BY ".$server->quote($legacyPass));
    $partial=(bool)$server->query('SELECT @@partial_revokes')->fetchColumn();
    foreach([$a['db']['name'],$b['db']['name']]as$name)$server->exec('GRANT ALL PRIVILEGES ON `'.($partial?$name:str_replace('_','\\_',$name)).'`.* TO '.$server->quote($legacyUser)."@'%'");
    $retireConfig=$testConfig;$retireConfig['project_db']['user']=$legacyUser;$retireConfig['project_db']['pass']=$legacyPass;
    $retirement=new LegacyProjectAccount($pdo,$retireConfig,$fixture);
    credentialCheck(!$retirement->inspect()['safe_to_lock'],'Pasta não catalogada foi ignorada na aposentadoria.');
    unlink($badPath.'/app/config/database.php');rmdir($badPath.'/app/config');rmdir($badPath.'/app');rmdir($badPath);
    $pdo->prepare('UPDATE core_project_api_credentials SET revoked=0 WHERE project_id=?')->execute([$a['id']]);
    $roles=[];foreach(['SUPER_ADMIN','ADMIN']as$role){$pdo->prepare('INSERT INTO core_users(name,email,password,role,status) VALUES(?,?,?,?,1)')->execute([$role,strtolower($role).'@fixture.invalid',password_hash('fixture-password',PASSWORD_DEFAULT),$role]);$roles[$role]=(int)$pdo->lastInsertId();}
    $blocked=false;try{$retirement->retire($roles['ADMIN']);}catch(DomainException $e){$blocked=$e->getCode()===403;}
    credentialCheck($blocked,'ADMIN bloqueou conta administrativa.');
    $legacyConnection=new PDO('mysql:host='.$adminDb['host'].';charset=utf8mb4',$legacyUser,$legacyPass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    credentialCheck(in_array('legacy_connections_active',$retirement->inspect()['blockers'],true),'Conexão legada ativa foi ignorada.');$legacyConnection=null;
    credentialCheck($retirement->inspect()['safe_to_lock'],'Conta legada sem consumidores foi bloqueada no plano.');
    $pdo->exec('RENAME TABLE project_logs TO fixture_legacy_logs_unavailable');
    try{
        $failed=false;try{$retirement->retire($roles['SUPER_ADMIN']);}catch(RuntimeException $e){$failed=true;}
        credentialCheck($failed&&$retirement->inspect()['locked_accounts']===0,'Falha na auditoria não desfez o bloqueio da conta de teste.');
    }finally{$pdo->exec('RENAME TABLE fixture_legacy_logs_unavailable TO project_logs');}
    $locked=$retirement->retire($roles['SUPER_ADMIN']);credentialCheck($locked['already_locked'],'Conta de teste não ficou bloqueada.');
    $denied=false;try{new PDO('mysql:host='.$adminDb['host'].';charset=utf8mb4',$legacyUser,$legacyPass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}catch(PDOException $e){$denied=(int)($e->errorInfo[1]??0)===3118;}
    credentialCheck($denied,'Conta bloqueada ainda abriu conexão.');
    credentialCheck($retirement->retire($roles['SUPER_ADMIN'])['already_locked'],'Aposentadoria repetida não foi idempotente.');
    ProjectDatabaseService::connect($migrated)->query('SELECT 1 FROM project_users LIMIT 0');credentialCheck(true,'Bloqueio do legado afetou conta migrada.');
    $manager->remove($b['db']['name'],$b['db']);
    credentialCheck(!$manager->exists($b['db']['name']),'Remoção não usou provisionador.');
    $stmt=$server->prepare('SELECT COUNT(*) FROM mysql.user WHERE User=?');$stmt->execute([$b['db']['user']]);credentialCheck((int)$stmt->fetchColumn()===0,'Remoção deixou conta exclusiva.');
    echo "PASS: {$checks} verificações de criação real, bancos/contas exclusivos, escopo API, revogação, migração, falhas e remoção. Recursos descartáveis.\n";
}finally{
    if(is_string($legacyUser)&&preg_match('/^mpw_legacy_[a-f0-9]{12}$/D',$legacyUser))$server->exec('DROP USER IF EXISTS '.$server->quote($legacyUser)."@'%'");
    foreach($users as$user)if(preg_match('/^mpw_p_[a-f0-9]{20}$/D',$user))$server->exec('DROP USER IF EXISTS '.$server->quote($user)."@'%'");
    foreach($databases as$name)if(preg_match('/^(?:project_|projectX)[a-z0-9_]+$/D',$name)&&str_ends_with($name,$tag))$server->exec('DROP DATABASE IF EXISTS `'.$name.'`');
    $server->exec('DROP DATABASE IF EXISTS `'.$coreName.'`');
    if(is_dir($fixture)){$remove=static function(string $dir)use(&$remove):void{foreach(scandir($dir)?:[]as$name){if($name==='.'||$name==='..')continue;$file=$dir.'/'.$name;if(is_dir($file)&&!is_link($file))$remove($file);else unlink($file);}rmdir($dir);};$remove($fixture);}
}
