<?php
declare(strict_types=1);
function projectDataGatePath():string{
 $dir=dirname(PROJECT_PATH,2).'/storage/private/project_data';if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Controle de manutenção indisponível.');$legacy=dirname(PROJECT_PATH,2).'/storage/private/football_data/project-'.hash('sha256',PROJECT_PATH).'.lock';return is_file($legacy)?$legacy:$dir.'/project-'.hash('sha256',PROJECT_PATH).'.lock';
}
function projectDataRequestGate():void{
 $file=realpath((string)($_SERVER['SCRIPT_FILENAME']??''));$handler=realpath(PROJECT_PATH.'/web/admin/backup/index.php');
 if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&$file&&$handler&&$file===$handler)return;
 $gate=fopen(projectDataGatePath(),'c+b');if(!$gate||!flock($gate,LOCK_SH|LOCK_NB)){http_response_code(503);header('Retry-After: 5');exit('O projeto está em manutenção de dados. Aguarde alguns segundos e atualize.');}
 register_shutdown_function(static function()use($gate){flock($gate,LOCK_UN);fclose($gate);});
}
/** Revoke sessions from the previous data cycle, including old administrative tabs. */
function projectDataSessionGeneration(PDO $pdo):void{
 $generation=0;$legacy=false;foreach(['project_data_audit','football_data_audit']as$table)if($pdo->query("SHOW TABLES LIKE '$table'")->fetchColumn()){$generation=max($generation,(int)$pdo->query("SELECT COALESCE(MAX(id),0) FROM `$table`")->fetchColumn());if($table==='football_data_audit')$legacy=true;}
 $key=hash('sha256',PROJECT_PATH);$previous=$_SESSION['project_data_generation'][$key]??($legacy?($_SESSION['football_data_generation']??null):null);
 if(!empty($_SESSION['project_user_id'])&&$generation>0&&$previous!==$generation){unset($_SESSION['project_user_id'],$_SESSION['_csrf']);$_SESSION['project_data_generation'][$key]=$generation;header('Location: '.PROJECT_URL.'/admin/login.php');exit('O ciclo de dados foi atualizado. Entre novamente.');}
 $_SESSION['project_data_generation'][$key]=$generation;

}
projectDataRequestGate();
