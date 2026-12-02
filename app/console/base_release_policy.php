<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
try{
    $options=getopt('',['manifest:','environment-root:']);$file=$options['manifest']??'';$environment=$options['environment-root']??'/var/www/html';
    if(!is_string($file)||!is_file($file)||is_link($file)||filesize($file)>65536)throw new RuntimeException();
    $m=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    if(!preg_match('/^[a-z0-9][a-z0-9-]*$/D',$m['slug']??'')||(isset($m['base_uid'])&&!preg_match('/^[a-f0-9]{32}$/D',$m['base_uid'])))throw new RuntimeException();
    if($m['slug']==='base'){echo "ALLOW matrix\n";exit;}
    require dirname(__DIR__).'/services/bases/BaseLifecycleService.php';$c=require $environment.'/env/env.production.php';$d=$c['db'];
    $pdo=new PDO('mysql:host='.$d['host'].';dbname='.$d['name'].';charset=utf8mb4',$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    if(!BaseLifecycleService::acceptsRelease($pdo,$m)){echo 'SKIP '.$m['slug'].": base em teste, descontinuada ou retirada.\n";exit(3);}
    echo 'ALLOW '.$m['slug'].PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"Não foi possível validar a política de publicação da base. Nada deve ser substituído.\n");exit(1);}
