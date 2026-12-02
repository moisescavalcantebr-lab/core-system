<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Presentation only: preserve each route's bootstrap, authorization, data loading and save handlers.
$root=dirname(__DIR__);$check=in_array('--check',$argv,true);$projects=in_array('--projects',$argv,true);
$targets=[];
foreach(glob($root.'/bases/*',GLOB_ONLYDIR)?:[] as$target)if(is_file($target.'/base.json'))$targets[]=$target;
if($projects)foreach(glob($root.'/projects/*',GLOB_ONLYDIR)?:[]as$target)if(is_file($target.'/project.json'))$targets[]=$target;
$changes=0;
foreach($targets as$target){
    $real=realpath($target);if(!$real||!str_starts_with($real,realpath($root).DIRECTORY_SEPARATOR))throw new RuntimeException('Destino fora do workspace.');
    foreach(['profile','settings']as$page){
        $file=$target.'/web/admin/'.$page.'/index.php';if(!is_file($file))continue;
        $source=(string)file_get_contents($file);
        if(!preg_match('~ob_start\(\);\s*\?>~',$source,$start,PREG_OFFSET_CAPTURE)||!preg_match('~<\?php\s*\$content\s*=\s*ob_get_clean\(\);~',$source,$end,PREG_OFFSET_CAPTURE))throw new RuntimeException('Estrutura inesperada: '.$file);
        $offset=$start[0][1]+strlen($start[0][0]);
        $body=(string)file_get_contents($root.'/app/services/projects/templates/system/'.$page.'-body.php');
        $updated=substr($source,0,$offset)."\n".$body."\n".substr($source,$end[0][1]);
        systemPageWrite($file,$source,$updated,$check,$changes);
    }
    foreach(['index','checkout']as$page){
        $file=$target.'/web/admin/upgrade/'.$page.'.php';if(!is_file($file))continue;
        $source=(string)file_get_contents($file);
        $updated=preg_replace('~<style>.*?</style>\s*~s','',$source);
        $updated=str_replace(['class="c-page c-upgrade-page"','class="c-page"','class="c-card upgrade-checkout"'],['class="c-page c-upgrade-page c-system-page"','class="c-page c-system-page"','class="c-form c-card upgrade-checkout"'],$updated);
        systemPageWrite($file,$source,$updated,$check,$changes);
    }
    $file=$target.'/app/views/layout_admin.php';if(!is_file($file))continue;
    $source=(string)file_get_contents($file);
    $updated=str_replace('/assets/css/core_admin.css"','/assets/css/core_admin.css?v=<?= (int) filemtime(PUBLIC_PATH . \'/assets/css/core_admin.css\') ?>"',$source);
    systemPageWrite($file,$source,$updated,$check,$changes);
}
echo count($targets).' destinos; '.$changes.' arquivo(s) '.($check?'pendente(s)':'atualizado(s)').'.'.PHP_EOL;
exit($check&&$changes?1:0);
function systemPageWrite(string$file,string$before,string$after,bool$check,int&$changes):void{
    if($before===$after)return;
    if(str_ends_with($file,'/profile/index.php')||str_ends_with($file,'/settings/index.php')){
        preg_match_all('~\bname\s*=\s*["\x27]([^"\x27]+)["\x27]~',$before,$oldFields);preg_match_all('~\bname\s*=\s*["\x27]([^"\x27]+)["\x27]~',$after,$newFields);
        $old=array_unique($oldFields[1]);$new=array_unique($newFields[1]);sort($old);sort($new);
        if($old!==$new)throw new RuntimeException('Campos personalizados exigem revisão: '.$file);
    }
    if(!$check){$tmp=tempnam(dirname($file),'.system-page-');if($tmp===false)throw new RuntimeException('Falha ao preparar arquivo.');try{if(file_put_contents($tmp,$after)!==strlen($after)||!chmod($tmp,0644)||!rename($tmp,$file))throw new RuntimeException('Falha ao atualizar página.');}finally{if(is_file($tmp))unlink($tmp);}}
    $changes++;echo ($check?'Pendente: ':'Atualizado: ').$file.PHP_EOL;
}
