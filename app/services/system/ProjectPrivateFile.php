<?php
declare(strict_types=1);

/** Atomic generated-file replacement without cutting off the existing PHP reader. */
final class ProjectPrivateFile
{
    public static function replace(string $file,#[SensitiveParameter] string $contents): void
    {
        if(is_link($file)||!is_dir(dirname($file)))throw new RuntimeException('Destino privado inválido.');
        $old=is_file($file)?stat($file):false;
        // CLI-created instances must remain readable by the web process. These paths
        // are denied by Apache; stronger OS isolation requires a configured shared group.
        $mode=$old&&!($old['mode']&0004)?0640:0644;
        $temp=tempnam(dirname($file),'.core-private-');
        if($temp===false)throw new RuntimeException('Arquivo privado temporário indisponível.');
        try{
            if(file_put_contents($temp,$contents)!==strlen($contents))throw new RuntimeException('Gravação privada incompleta.');
            if($old&&$mode===0640){
                if(fileowner($temp)!==$old['uid'])@chown($temp,$old['uid']);
                if(filegroup($temp)!==$old['gid'])@chgrp($temp,$old['gid']);
                clearstatcache(true,$temp);
                if(fileowner($temp)!==$old['uid']||filegroup($temp)!==$old['gid'])throw new RuntimeException('Não foi possível preservar o leitor do arquivo privado.');
            }
            if(!chmod($temp,$mode)||!rename($temp,$file))throw new RuntimeException('Substituição privada não concluída.');
        }finally{if(is_file($temp))unlink($temp);}
    }
}
