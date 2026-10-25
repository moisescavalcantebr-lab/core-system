<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__);$slug=$argv[1]??'';
if(!preg_match('/^[a-z0-9][a-z0-9-]*$/D',$slug)){fwrite(STDERR,"Informe o slug do projeto.\n");exit(1);}
$projectPath=$root.'/projects/'.$slug;$config=$projectPath.'/app/config/database.php';$helper=$projectPath.'/web/admin/partidas/lineup_helpers.php';
if(!is_file($config)||!is_file($helper)){fwrite(STDERR,"Projeto ou modulo Partidas indisponivel.\n");exit(1);}
require_once $helper;
$watch=in_array('--watch',$argv,true);$lock=fopen(sys_get_temp_dir().'/football-agenda-'.$slug.'.lock','c');
if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){fwrite(STDERR,"Agenda ja possui um processador ativo.\n");exit(0);}
$initialized=false;
do{
    try{
        $db=require $config;$pdo=new PDO('mysql:host='.$db['host'].';dbname='.$db['name'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        if(!$initialized){matchLineupEnsureSchema($pdo,false);$initialized=true;}
        $count=matchAgendaProcessTimeouts($pdo);if(!$watch||$count)echo date('c').' Agenda: '.$count." partida(s) enviadas para revisao.\n";
    }catch(Throwable $e){error_log('Agenda '.$slug.': falha ao verificar prazos.');if(!$watch)exit(1);}
    if($watch)sleep(60);
}while($watch);
