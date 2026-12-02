<?php
declare(strict_types=1);
$coreClassMap = require dirname(__DIR__) . '/config/classmap.php';
spl_autoload_register(static function (string $class) use ($coreClassMap): void {
    if (isset($coreClassMap[$class])) require_once dirname(__DIR__) . '/' . $coreClassMap[$class];
});
