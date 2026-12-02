<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/services/projects/ProjectSystemInstaller.php';
$root=dirname(__DIR__);$check=in_array('--check',$argv,true);$targets=[];
foreach(glob($root.'/bases/*',GLOB_ONLYDIR)?:[]as$path)if(is_file($path.'/base.json'))$targets[]=$path;
if(in_array('--projects',$argv,true))foreach(glob($root.'/projects/*',GLOB_ONLYDIR)?:[]as$path)if(is_file($path.'/project.json'))$targets[]=$path;
$count=0;foreach($targets as$path){$changes=ProjectSystemInstaller::sync($path,$check);$count+=count($changes);echo basename(dirname($path)).'/'.basename($path).': '.count($changes).' arquivo(s)'.PHP_EOL;}
echo count($targets).' destinos; '.$count.' arquivo(s) '.($check?'pendente(s)':'atualizado(s)').PHP_EOL;exit($check&&$count?1:0);
