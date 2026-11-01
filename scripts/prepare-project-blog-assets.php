<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404); exit;}
$root=dirname(__DIR__); $target=$root.'/modules/blog';
$files=['storage/paginas/models/model_blog.json'=>'models/model_blog.json'];
foreach(['blog_header','blog_content','blog_image','blog_text','blog_quote','blog_cta'] as $type) {
    $files['storage/paginas/blocks/'.$type.'.php']='blocks/'.$type.'.php';
    $files['web/assets/css/blocks/'.$type.'.css']='web/assets/blog/'.$type.'.css';
}
$provenance=[];
foreach($files as $from=>$to) {
    if(!is_file($root.'/'.$from)) throw new RuntimeException('Fonte ausente: '.$from);
    $destination=$target.'/'.$to;
    if(!is_dir(dirname($destination))) mkdir(dirname($destination),0755,true);
    if(!copy($root.'/'.$from,$destination)) throw new RuntimeException('Falha ao copiar: '.$to);
    $provenance[$to]=['source'=>$from,'sha256'=>hash_file('sha256',$destination)];
}
file_put_contents($target.'/upstream.json',json_encode($provenance,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
echo "PASS: modelo, seis blocos e estilos reaproveitados do Page Blog do Core.\n";
