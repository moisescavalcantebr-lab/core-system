<?php
declare(strict_types=1);
/** Installs shared System routes; never opens a project database or modifies project metadata. */
final class ProjectSystemInstaller
{
 public static function sync(string $target,bool $check=false):array{
  $root=dirname(__DIR__,3);$real=realpath($target);$workspace=realpath($root);
  if(!$real||!str_starts_with($real,$workspace.DIRECTORY_SEPARATOR)||is_link($target))throw new RuntimeException('Destino de Sistema inválido.');
  $changes=[];$write=static function(string $relative,string $content)use($real,$check,&$changes):void{
   $file=$real.'/'.$relative;if(is_link($file))throw new RuntimeException('Destino simbólico não permitido.');
   $parent=dirname($file);$probe=$parent;while(!is_dir($probe))$probe=dirname($probe);
   $resolved=realpath($probe);if(!$resolved||($resolved!==$real&&!str_starts_with($resolved,$real.DIRECTORY_SEPARATOR)))throw new RuntimeException('Destino fora do projeto.');
   if(is_file($file)&&file_get_contents($file)===$content)return;$changes[]=$relative;if($check)return;
   if(!is_dir($parent)&&!mkdir($parent,0755,true)&&!is_dir($parent))throw new RuntimeException('Falha ao preparar Sistema.');
   $tmp=tempnam($parent,'.system-');try{if(file_put_contents($tmp,$content)!==strlen($content)||!chmod($tmp,0644)||!rename($tmp,$file))throw new RuntimeException('Falha ao instalar Sistema.');}finally{if(is_file($tmp))unlink($tmp);}
  };
  foreach(['project_data_registry.php','project_data_manager.php','project_data_gate.php','project_navigation_links.php']as$file)$write('app/helpers/'.$file,(string)file_get_contents(__DIR__.'/system/'.$file));
  foreach(['index.php','confirmation.php']as$file)$write('web/admin/backup/'.$file,(string)file_get_contents(__DIR__.'/system/backup/'.$file));
  $file=$real.'/app/bootstrap/project_bootstrap.php';$s=(string)file_get_contents($file);
  $s=preg_replace("~^require_once APP_PATH \\. '/helpers/(?:football|project)_data_gate\\.php';\\R?~m",'',$s);
  $s=preg_replace('~^(?:football|project)DataSessionGeneration\(\$pdo\);\R?~m','',$s);
  $marker="define('PROJECT_URL', '/projects/' . basename(PROJECT_PATH) . '/web');";
  if(substr_count($s,$marker)!==1)throw new RuntimeException('Bootstrap com URL personalizada exige revisão: '.$real);
  $s=str_replace($marker,$marker."\nrequire_once APP_PATH . '/helpers/project_data_gate.php';",$s);
  $marker="require_once APP_PATH . '/helpers/settings.php';";
  if(substr_count($s,$marker)!==1)throw new RuntimeException('Bootstrap com helpers personalizados exige revisão: '.$real);
  $s=str_replace($marker,"projectDataSessionGeneration(\$pdo);\n".$marker,$s);$write('app/bootstrap/project_bootstrap.php',$s);
  $file=$real.'/app/views/partials/sidebar_admin.php';$s=(string)file_get_contents($file);
  if(!str_contains($s,'/admin/backup/index.php')){
   $needle='            <a href="<?= PROJECT_URL ?>/admin/settings/index.php"';
   if(substr_count($s,$needle)!==1)throw new RuntimeException('Sidebar personalizada exige revisão: '.$real);
   $s=str_replace($needle,'            <a href="<?= PROJECT_URL ?>/admin/backup/index.php" class="c-sidebar-link <?= sidebarIsActive(\'/admin/backup\') ?>"><?= sidebarIcon(\'settings\') ?> Backup do projeto</a>'."\n\n".$needle,$s);
  }$write('app/views/partials/sidebar_admin.php',$s);
  $file=$real.'/web/admin/settings/index.php';if(is_file($file)){$s=(string)file_get_contents($file);$s=preg_replace('~<\?php if\(is_file\(PROJECT_PATH\.\'/web/admin/meu_time/data.php\'\)\): \?><a.*?</a><\?php endif; \?>~s','',$s);$write('web/admin/settings/index.php',$s);}
  // Retain bookmarks without retaining a second implementation inside a module.
  if(is_dir($real.'/web/admin/meu_time'))foreach(self::legacyFiles()as$file=>$s)$write('web/admin/meu_time/'.$file,$s);
  if(is_file($real.'/app/helpers/football_data_gate.php'))$write('app/helpers/football_data_gate.php',"<?php\nrequire_once __DIR__.'/project_data_gate.php';\nfunction footballDataGatePath():string{return projectDataGatePath();}\nfunction footballDataSessionGeneration(PDO \$pdo):void{projectDataSessionGeneration(\$pdo);}\n");
  return $changes;
 }
 public static function legacyFiles():array{return [
  'data.php'=>"<?php\ndeclare(strict_types=1);\nrequire __DIR__.'/../../../app/bootstrap/project_bootstrap.php';requireProjectAdmin();header('Location: '.PROJECT_URL.'/admin/backup/index.php',true,307);exit;\n",
  'data_helpers.php'=>"<?php\nrequire_once APP_PATH.'/helpers/project_data_manager.php';\n",
  'data_confirmation.php'=>"<?php\nrequire __DIR__.'/../backup/confirmation.php';\n"
 ];}
}
