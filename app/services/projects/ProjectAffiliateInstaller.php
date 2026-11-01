<?php
declare(strict_types=1);

final class ProjectAffiliateInstaller
{
    public static function install(PDO $pdo,string $projectPath): void
    {
        $source=dirname(__DIR__,3).'/modules/afiliados';
        if(!is_dir($projectPath) || is_link($projectPath) || !is_file($projectPath.'/project.json')) throw new RuntimeException('Projeto invalido.');
        $manifest=json_decode((string)file_get_contents($source.'/module.json'),true,512,JSON_THROW_ON_ERROR);
        $pdo->exec((string)file_get_contents($source.'/database/schema.sql'));
        self::copy($source,$projectPath.'/modules/afiliados');
        foreach($manifest['copy'] as $mapping) self::copy($source.'/'.$mapping['from'],$projectPath.'/'.$mapping['to']);
    }
    private static function copy(string $from,string $to): void
    {
        if(is_link($from) || is_link($to)) throw new RuntimeException('Link inesperado na instalacao.');
        if(is_dir($from)) {
            if(!is_dir($to) && !mkdir($to,0755,true)) throw new RuntimeException('Nao foi possivel criar pasta.');
            foreach(new DirectoryIterator($from) as $item) if(!$item->isDot() && $item->getFilename()!=='_notes') self::copy($item->getPathname(),$to.'/'.$item->getFilename());
        } elseif(!copy($from,$to)) throw new RuntimeException('Falha ao copiar arquivo de Afiliados.');
    }
}
