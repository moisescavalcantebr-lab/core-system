<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$consoleRoot = dirname(__DIR__, 2);
foreach (['ROOT_PATH'=>$consoleRoot,'APP_PATH'=>$consoleRoot.'/app','PUBLIC_PATH'=>$consoleRoot.'/web','BASES_PATH'=>$consoleRoot.'/bases','PROJECTS_PATH'=>$consoleRoot.'/projects','STORAGE_PATH'=>$consoleRoot.'/storage'] as $name=>$value) if (!defined($name)) define($name,$value);
require_once __DIR__ . '/autoload.php';
require_once APP_PATH . '/helpers/environment.php';
$config = require $consoleRoot . '/env/env.production.php';
$db = $config['db'];
if(($coreConsoleRole??'runtime')==='maintenance')$db=CoreDatabaseRoles::maintenance($config);
$pdo = new PDO('mysql:host=' . $db['host'] . ';dbname=' . $db['name'] . ';charset=' . ($db['charset'] ?? 'utf8mb4'), $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
