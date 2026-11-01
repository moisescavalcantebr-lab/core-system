<?php
declare(strict_types=1);

final class ProjectBlogInstaller
{
    public static function install(PDO $pdo,string $projectPath): void
    {
        $source=dirname(__DIR__,3).'/modules/blog';
        if(!is_dir($projectPath) || is_link($projectPath) || !is_file($projectPath.'/project.json')) throw new RuntimeException('Projeto invalido.');
        if(!is_file($source.'/models/model_blog.json') || !is_file($source.'/upstream.json')) throw new RuntimeException('Prepare os assets do Page Blog antes de instalar.');
        $manifest=json_decode((string)file_get_contents($source.'/module.json'),true,512,JSON_THROW_ON_ERROR);
        $pdo->exec((string)file_get_contents($source.'/database/schema.sql'));
        self::copy($source,$projectPath.'/modules/blog');
        foreach($manifest['copy'] as $mapping) self::copy($source.'/'.$mapping['from'],$projectPath.'/'.$mapping['to']);
        $private=$projectPath.'/storage/blog';
        if(!is_dir($private) && !mkdir($private,0750,true)) throw new RuntimeException('Pasta privada indisponivel.');
        if(is_link($private) || is_link($private.'/.htaccess')) throw new RuntimeException('Link inesperado no armazenamento.');
        file_put_contents($private.'/.htaccess',"Require all denied\n");
        $images=$private.'/images';
        if(is_link($images)) throw new RuntimeException('Link inesperado nas imagens.');
        if(!is_dir($images) && !mkdir($images,0750,true)) throw new RuntimeException('Pasta de imagens indisponivel.');
        // CLI preparation runs as root in Docker; uploads run as the Apache worker.
        if(PHP_SAPI==='cli' && function_exists('posix_geteuid') && posix_geteuid()===0) {
            $worker=posix_getpwnam('www-data');
            if(!$worker) throw new RuntimeException('Usuario PHP do laboratorio nao encontrado.');
            foreach([$private,$images,$private.'/.htaccess'] as $item) {
                if(!chown($item,$worker['uid']) || !chgrp($item,$worker['gid'])) throw new RuntimeException('Falha ao preparar permissao do armazenamento.');
            }
        }
        chmod($private,0750); chmod($images,0750); chmod($private.'/.htaccess',0640);
    }
    private static function copy(string $from,string $to): void
    {
        if(is_link($from) || is_link($to)) throw new RuntimeException('Links nao sao permitidos na instalacao.');
        if(is_dir($from)) {
            if(!is_dir($to) && !mkdir($to,0755,true)) throw new RuntimeException('Falha ao criar pasta.');
            foreach(new DirectoryIterator($from) as $item) if(!$item->isDot() && $item->getFilename()!=='_notes') self::copy($item->getPathname(),$to.'/'.$item->getFilename());
        } elseif(!copy($from,$to)) throw new RuntimeException('Falha ao copiar arquivo do Blog.');
    }
}
