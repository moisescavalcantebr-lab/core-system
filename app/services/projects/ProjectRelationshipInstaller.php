<?php
declare(strict_types=1);
final class ProjectRelationshipInstaller{
 public static function install(PDO $pdo,string $projectPath):void{
  $root=dirname(__DIR__,3);$source=$root.'/modules/relacionamento';
  if(!is_dir($projectPath)||is_link($projectPath)||!is_file($projectPath.'/project.json'))throw new RuntimeException('Projeto invalido.');
  foreach(['project_users','landing_page_pages','landing_page_leads']as$table){$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);if(!$q->fetchColumn())throw new RuntimeException('Usuarios e Landing Pages sao necessarios.');}
  $manifest=json_decode((string)file_get_contents($source.'/module.json'),true,512,JSON_THROW_ON_ERROR);
  $pdo->exec((string)file_get_contents($source.'/database/schema.sql'));self::copy($source,$projectPath.'/modules/relacionamento');
  foreach($manifest['copy']as$copy)self::copy($source.'/'.$copy['from'],$projectPath.'/'.$copy['to']);
  foreach(['landing_page.php','landing_page-lead.php']as$file){self::copy($root.'/modules/landing_page/web/'.$file,$projectPath.'/web/'.$file);self::copy($root.'/modules/landing_page/web/'.$file,$projectPath.'/modules/landing_page/web/'.$file);}
  if(is_file($projectPath.'/modules/funil_afiliados/module.json'))self::copy($root.'/modules/funil_afiliados/src/funil.php',$projectPath.'/modules/funil_afiliados/src/funil.php');
  self::copy($source.'/web/admin/login_action.php',$projectPath.'/web/admin/login_action.php');
 }
 private static function copy(string $from,string $to):void{
  if(is_link($from)||is_link($to))throw new RuntimeException('Link inesperado.');
  if(is_dir($from)){if(!is_dir($to)&&!mkdir($to,0755,true))throw new RuntimeException('Falha ao criar pasta.');foreach(new DirectoryIterator($from)as$item)if(!$item->isDot()&&$item->getFilename()!=='_notes')self::copy($item->getPathname(),$to.'/'.$item->getFilename());}
  else{$temporary=$to.'.install-'.bin2hex(random_bytes(6)).'.tmp';try{$hash=hash_file('sha256',$from);if(!copy($from,$temporary)||hash_file('sha256',$temporary)!==$hash)throw new RuntimeException('Copia incompleta.');chmod($temporary,0644);if(!rename($temporary,$to))throw new RuntimeException('Falha ao substituir arquivo.');}finally{if(is_file($temporary))unlink($temporary);}}
 }
}
