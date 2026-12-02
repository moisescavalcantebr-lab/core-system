<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli-server' || !getenv('CORE_AGENTS_TEST_DB')) exit(1);
$testConfig = json_decode(getenv('CORE_AGENTS_TEST_DB'), true, 16, JSON_THROW_ON_ERROR);
$source = getenv('CORE_AGENTS_TEST_SOURCE');
define('ROOT_PATH', $source); define('APP_PATH', $source.'/app'); define('PUBLIC_PATH', $source.'/web');
define('STORAGE_PATH', getenv('CORE_AGENTS_TEST_ROOT').'/storage'); define('BASES_PATH',$source.'/bases'); define('PROJECTS_PATH',$source.'/projects');
require APP_PATH.'/bootstrap/autoload.php';
foreach (['csrf','flash','http','ui_helper','url_helper','environment','mail_center'] as $helper) require_once APP_PATH.'/helpers/'.$helper.'.php';
$pdo = new PDO($testConfig['dsn'], $testConfig['user'], $testConfig['pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if(str_starts_with($_SERVER['REQUEST_URI']??'','/web/admin/projects/'))$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
$config = ['app'=>['environment'=>'local'],'app_url'=>'http://localhost'];
$theme = 'dark'; $coreSettings = ['app_name'=>'Core','app_logo'=>'','app_favicon'=>'','theme'=>'dark'];
$_SESSION = ['_csrf'=>str_repeat('a',64),'core_authenticated_at'=>time()];
if (isset($_SERVER['HTTP_X_TEST_ACTOR'])) $_SESSION['core_user']=['id'=>(int)$_SERVER['HTTP_X_TEST_ACTOR']];
$_SERVER['REQUEST_URI'] ??= '/web/admin/agents/index.php';
