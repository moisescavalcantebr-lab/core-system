<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);$config=coreTestConfig($root);require $root.'/app/helpers/environment.php';
if(!coreIsLaboratory()||!in_array($config['db']['host'],['db','localhost','127.0.0.1'],true))throw new RuntimeException('Somente laboratorio local.');
$files=['modules/funil_afiliados/module.json','modules/funil_afiliados/database/schema.sql','modules/funil_afiliados/src/funil.php','modules/funil_afiliados/web/affiliate-link.php','modules/funil_afiliados/web/affiliate-out.php','modules/funil_afiliados/web/admin/afiliados/links.php','modules/funil_afiliados/web/admin/afiliados/funnel.php','modules/funil_afiliados/web/assets/funil/admin.css','modules/funil_afiliados/web/assets/funil/admin.js','modules/funil_afiliados/README.md','app/services/projects/ProjectFunnelInstaller.php','app/console/install_personal_funnel.php','modules/landing_page/web/landing_page.php','modules/landing_page/web/landing_page-lead.php','modules/blog/src/blog.php','modules/blog/web/blog-post.php','modules/afiliados/web/admin/afiliados/helpers.php','scripts/tests/project_funnel_test.php'];
$report=['checked_at_utc'=>gmdate('c'),'files'=>[],'tables'=>[]];
foreach($files as$file){$path=$root.'/'.$file;$bytes=file_get_contents($path);if($bytes===false||$bytes===''||str_contains($bytes,"\0")||!mb_check_encoding($bytes,'UTF-8')||str_starts_with($bytes,"\xEF\xBB\xBF"))throw new RuntimeException('Arquivo invalido: '.$file);if(str_ends_with($file,'.php'))token_get_all($bytes,TOKEN_PARSE);if(str_ends_with($file,'.json'))json_decode($bytes,true,512,JSON_THROW_ON_ERROR);$report['files'][$file]=['bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];}
$manifest=json_decode(file_get_contents($root.'/modules/funil_afiliados/module.json'),true,512,JSON_THROW_ON_ERROR);
if($manifest['name']!=='funil_afiliados'||$manifest['kind']!=='addon')throw new RuntimeException('Manifesto divergente.');
foreach($manifest['copy']as$copy)if(str_contains($copy['from'],'..')||str_contains($copy['to'],'..')||!file_exists($root.'/modules/funil_afiliados/'.$copy['from']))throw new RuntimeException('Copia incompleta no manifesto.');
$d=$config['db'];$core=new PDO('mysql:host='.$d['host'].';dbname='.$d['name'].';charset=utf8mb4',$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$q=$core->query("SELECT id,slug,path FROM projects WHERE slug='laboratorio-afiliados'");$project=$q->fetch(PDO::FETCH_ASSOC);if(!$project||$project['path']!=='/projects/laboratorio-afiliados')throw new RuntimeException('Projeto pessoal divergente.');
$path=$root.$project['path'];$d=require $path.'/app/config/database.php';if($d['name']!=='project_laboratorio_afiliados')throw new RuntimeException('Banco do piloto divergente.');
$p=new PDO('mysql:host='.$d['host'].';dbname='.$d['name'].';charset=utf8mb4',$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
foreach($p->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)as$table){if(!preg_match('/^[a-zA-Z0-9_]+$/D',$table))throw new RuntimeException('Tabela invalida.');$checks=$p->query('CHECK TABLE `'.$table.'` QUICK')->fetchAll(PDO::FETCH_ASSOC);$ok=false;foreach($checks as$check){if($check['Msg_type']==='error')throw new RuntimeException('Erro no CHECK TABLE: '.$table);if($check['Msg_type']==='status'&&$check['Msg_text']==='OK')$ok=true;}if(!$ok)throw new RuntimeException('CHECK TABLE sem confirmacao: '.$table);$report['tables'][$table]='OK';}
$report['funnel_installed']=is_file($path.'/modules/funil_afiliados/module.json');
$report['runtime_files_checked']=0;
if($report['funnel_installed']){
    $verify=function(string $source,string $target)use(&$verify,&$report):void{
        if(is_link($source)||is_link($target))throw new RuntimeException('Link inesperado na verificacao.');
        if(is_dir($source)){foreach(new DirectoryIterator($source)as$item)if(!$item->isDot()&&$item->getFilename()!=='_notes')$verify($item->getPathname(),$target.'/'.$item->getFilename());}
        else{if(!is_file($target)||hash_file('sha256',$source)!==hash_file('sha256',$target))throw new RuntimeException('Copia instalada divergente: '.$target);$report['runtime_files_checked']++;}
    };
    $verify($root.'/modules/funil_afiliados',$path.'/modules/funil_afiliados');
    foreach($manifest['copy']as$copy)$verify($root.'/modules/funil_afiliados/'.$copy['from'],$path.'/'.$copy['to']);
    foreach(['landing_page.php','landing_page-lead.php']as$file){$verify($root.'/modules/landing_page/web/'.$file,$path.'/web/'.$file);$verify($root.'/modules/landing_page/web/'.$file,$path.'/modules/landing_page/web/'.$file);}
    $verify($root.'/modules/afiliados/web/admin/afiliados/helpers.php',$path.'/web/admin/afiliados/helpers.php');
    $verify($root.'/modules/afiliados/web/admin/afiliados/helpers.php',$path.'/modules/afiliados/web/admin/afiliados/helpers.php');
    if(is_file($path.'/modules/blog/module.json')){$verify($root.'/modules/blog/src/blog.php',$path.'/modules/blog/src/blog.php');$verify($root.'/modules/blog/web/blog-post.php',$path.'/web/blog-post.php');$verify($root.'/modules/blog/web/blog-post.php',$path.'/modules/blog/web/blog-post.php');}
}
$folder=$root.'/_deploy';if(!is_dir($folder))mkdir($folder,0700,true);file_put_contents($folder.'/funnel-recovery-check.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
echo 'PASS: '.count($files).' arquivos integros, UTF-8 sem truncamento aparente; PHP/JSON validos e manifesto completo.'.PHP_EOL;
echo 'PASS: '.count($report['tables']).' tabelas do projeto pessoal verificadas com CHECK TABLE QUICK.'.PHP_EOL;
echo 'FUNNEL_INSTALLED: '.($report['funnel_installed']?'yes':'no').PHP_EOL;
if($report['funnel_installed'])echo 'PASS: '.$report['runtime_files_checked'].' copias instaladas conferidas por SHA-256.'.PHP_EOL;
