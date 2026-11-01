<?php
declare(strict_types=1);
require_once __DIR__.'/ProjectBlogInstaller.php';
require_once __DIR__.'/ProjectAffiliateInstaller.php';
require_once __DIR__.'/ProjectFunnelInstaller.php';
require_once __DIR__.'/ProjectRelationshipInstaller.php';
final class ProjectAffiliatePilotInstaller {
    public static function install(PDO $pdo,string $path):void {
        $root=dirname(__DIR__,3);$path=rtrim($path,'/');
        if(is_link($path)||realpath(dirname($path))!==realpath($root.'/projects')||!is_file($path.'/project.json'))throw new RuntimeException('Projeto fora do destino permitido.');
        $authPath=$path.'/app/helpers/project_auth.php';$loginPath=$path.'/web/admin/login.php';
        $auth=(string)file_get_contents($authPath);$template=(string)file_get_contents(__DIR__.'/templates/affiliate_project_auth.php');
        $original=(string)file_get_contents($root.'/bases/marketing/app/helpers/project_auth.php');
        $normalize=static fn(string $text):string=>str_replace("\r\n","\n",$text);
        if($normalize($auth)!==$normalize($original)&&$normalize($auth)!==$normalize($template))throw new RuntimeException('Autenticacao personalizada exige revisao antes de atualizar.');
        $login=(string)file_get_contents($loginPath);
        $old="if (!empty(\$_SESSION['project_user_id'])) {";$new='if (projectUser() !== null) {';
        if(substr_count($login,$old)===1)$login=str_replace($old,$new,$login);
        elseif(substr_count($login,$new)!==1)throw new RuntimeException('Login personalizado exige revisao.');
        token_get_all($login,TOKEN_PARSE);token_get_all($template,TOKEN_PARSE);
        ProjectBlogInstaller::install($pdo,$path);ProjectAffiliateInstaller::install($pdo,$path);
        ProjectFunnelInstaller::install($pdo,$path);ProjectRelationshipInstaller::install($pdo,$path);
        self::write($authPath,$template);self::write($loginPath,$login);
    }
    private static function write(string $path,string $content):void {
        if(is_link($path))throw new RuntimeException('Link inesperado.');$temporary=$path.'.pilot-'.bin2hex(random_bytes(6)).'.tmp';
        try{if(file_put_contents($temporary,$content)!==strlen($content)||hash_file('sha256',$temporary)!==hash('sha256',$content))throw new RuntimeException('Gravacao incompleta.');chmod($temporary,0644);if(!rename($temporary,$path))throw new RuntimeException('Falha ao substituir arquivo.');}
        finally{if(is_file($temporary))unlink($temporary);}
    }
}
