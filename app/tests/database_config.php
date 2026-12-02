<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/services/system/CoreDatabaseRoles.php';
/** Explicit administrative fixture configuration; never loaded by HTTP bootstrap. */
function coreTestConfig(string $root): array
{
    if(PHP_SAPI!=='cli')throw new DomainException('Configuração de teste disponível somente por CLI.');
    $config=require $root.'/env/env.production.php';
    $config['db']=CoreDatabaseRoles::maintenance($config);
    return $config;
}
