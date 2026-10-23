<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);
require $root.'/app/services/projects/templates/project_local_tokens.php';
$fixture=$root.'/_deploy/access-env-'.bin2hex(random_bytes(5));
define('PROJECT_PATH',$fixture.'/projects/access-check-test');
define('APP_PATH',PROJECT_PATH.'/app');
mkdir($fixture.'/env',0700,true);mkdir(APP_PATH.'/config',0700,true);
file_put_contents(PROJECT_PATH.'/base.json','{"slug":"base"}');
file_put_contents(APP_PATH.'/config/database.php',"<?php return ['host'=>'different-host'];");
try{
 foreach([
  [['app'=>['environment'=>'production']],'localhost:8443',false],
  [['app'=>['environment'=>'production']],'meuprojetoweb.com',false],
  [[],'localhost.attacker.invalid',false],
  [[],'meuprojetoweb.com',false],
  [[],'',false],
  [[],'localhost:8443',true],
  [['app'=>['environment'=>'local']],'localhost:8443',true],
 ] as [$config,$host,$mustRefuseDb]){
  file_put_contents($fixture.'/env/env.production.php','<?php return '.var_export($config,true).';');
  $_SERVER['HTTP_HOST']=$host;putenv('CORE_ENV');
  try{$result=projectLocalTokenBridge([]);if($mustRefuseDb||$result!==null)throw new LogicException('Ambiente classificado incorretamente.');}
  catch(RuntimeException $e){if(!$mustRefuseDb)throw $e;}
 }
 echo "PASS: producao e hosts externos nao usam ponte local; configuracao local invalida falha fechada.\n";
}finally{
 unlink($fixture.'/env/env.production.php');unlink(APP_PATH.'/config/database.php');unlink(PROJECT_PATH.'/base.json');
 rmdir(APP_PATH.'/config');rmdir(APP_PATH);rmdir(PROJECT_PATH);rmdir($fixture.'/projects');rmdir($fixture.'/env');rmdir($fixture);
}
