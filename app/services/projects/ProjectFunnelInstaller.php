<?php
declare(strict_types=1);

final class ProjectFunnelInstaller
{
    public static function install(PDO $pdo,string $projectPath): void
    {
        $root=dirname(__DIR__,3);$source=$root.'/modules/funil_afiliados';
        if(!is_dir($projectPath)||is_link($projectPath)||!is_file($projectPath.'/project.json'))throw new RuntimeException('Projeto invalido.');
        foreach(['affiliate_offers','landing_page_pages','landing_page_leads']as$table){$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);if(!$q->fetchColumn())throw new RuntimeException('Instale Afiliados e Landing Pages primeiro.');}
        $manifest=json_decode((string)file_get_contents($source.'/module.json'),true,512,JSON_THROW_ON_ERROR);
        $pdo->exec((string)file_get_contents($source.'/database/schema.sql'));
        self::copy($source,$projectPath.'/modules/funil_afiliados');
        foreach($manifest['copy']as$copy)self::copy($source.'/'.$copy['from'],$projectPath.'/'.$copy['to']);
        // Install only the optional hooks. Published bases and real content are untouched.
        foreach(['landing_page.php','landing_page-lead.php']as$file){
            self::copy($root.'/modules/landing_page/web/'.$file,$projectPath.'/modules/landing_page/web/'.$file);
            self::copy($root.'/modules/landing_page/web/'.$file,$projectPath.'/web/'.$file);
        }
        self::copy($root.'/modules/afiliados/web/admin/afiliados/helpers.php',$projectPath.'/modules/afiliados/web/admin/afiliados/helpers.php');
        self::copy($root.'/modules/afiliados/web/admin/afiliados/helpers.php',$projectPath.'/web/admin/afiliados/helpers.php');
        if(is_file($projectPath.'/modules/blog/module.json')){
            self::copy($root.'/modules/blog/src/blog.php',$projectPath.'/modules/blog/src/blog.php');
            self::copy($root.'/modules/blog/web/blog-post.php',$projectPath.'/modules/blog/web/blog-post.php');
            self::copy($root.'/modules/blog/web/blog-post.php',$projectPath.'/web/blog-post.php');
        }
    }
    private static function copy(string $from,string $to): void
    {
        if(is_link($from)||is_link($to))throw new RuntimeException('Link inesperado.');
        if(is_dir($from)){if(!is_dir($to)&&!mkdir($to,0755,true))throw new RuntimeException('Falha ao criar pasta.');foreach(new DirectoryIterator($from)as$item)if(!$item->isDot()&&$item->getFilename()!=='_notes')self::copy($item->getPathname(),$to.'/'.$item->getFilename());}
        else{
            // Verify a complete temporary file before replacing the active file.
            $temporary=$to.'.install-'.bin2hex(random_bytes(6)).'.tmp';
            try{
                $hash=hash_file('sha256',$from);
                if(!copy($from,$temporary)||hash_file('sha256',$temporary)!==$hash)throw new RuntimeException('Copia incompleta da integracao.');
                chmod($temporary,0644);
                if(!rename($temporary,$to))throw new RuntimeException('Falha ao substituir arquivo da integracao.');
            }finally{if(is_file($temporary))unlink($temporary);}
        }
    }
}
