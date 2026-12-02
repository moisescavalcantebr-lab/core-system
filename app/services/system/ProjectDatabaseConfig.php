<?php
declare(strict_types=1);

/** Reads the generated literal configuration without executing project PHP code. */
final class ProjectDatabaseConfig
{
    public static function load(string $file, string $projectsRoot): array
    {
        $root=realpath($projectsRoot);$real=realpath($file);
        if (!$root || !$real || !str_starts_with($real,$root.DIRECTORY_SEPARATOR)
            || !str_ends_with(str_replace('\\','/',$real),'/app/config/database.php')) throw new RuntimeException('Configuração do projeto indisponível.');
        $logical=str_replace(['\\','/'],DIRECTORY_SEPARATOR,$file);
        if (is_link($projectsRoot) || !str_starts_with($logical,$root.DIRECTORY_SEPARATOR)) throw new RuntimeException('Caminho de configuração inválido.');
        $relative=substr($logical,strlen($root)+1);
        if (!preg_match('~^[a-zA-Z0-9_-]+[/\\\\]app[/\\\\]config[/\\\\]database\.php$~D',$relative)) throw new RuntimeException('Configuração fora do projeto.');
        $cursor=$root;
        foreach (preg_split('~[/\\\\]~',$relative) as $part) {
            $cursor.=DIRECTORY_SEPARATOR.$part;
            if (is_link($cursor)) throw new RuntimeException('Link não permitido na configuração.');
        }
        if (is_link($file) || filesize($real)>16384) throw new RuntimeException('Configuração do projeto inválida.');
        $source=file_get_contents($real);
        if ($source===false) throw new RuntimeException('Configuração do projeto indisponível.');
        return self::parse($source);
    }

    public static function parse(#[SensitiveParameter] string $source): array
    {
        $tokens=[];
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0],[T_OPEN_TAG,T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)) continue;
            $tokens[]=$token;
        }
        $i=0;
        $expect=static function(string $text)use(&$i,$tokens):void{
            $token=$tokens[$i++]??null;
            if ((is_array($token)?$token[1]:$token)!==$text) throw new RuntimeException('Configuração deve conter somente um array literal.');
        };
        if (is_array($tokens[0]??null) && $tokens[0][0]===T_DECLARE) {
            foreach (['declare','(','strict_types','=','1',')',';'] as $text) $expect($text);
        }
        $expect('return');
        $arraySyntax=is_array($tokens[$i]??null) && $tokens[$i][0]===T_ARRAY;
        if($arraySyntax){$expect('array');$expect('(');}else $expect('[');
        $end=$arraySyntax?')':']';$values=[];
        $literal=static function()use(&$i,$tokens):string{
            $token=$tokens[$i++]??null;
            if (!is_array($token) || $token[0]!==T_CONSTANT_ENCAPSED_STRING) throw new RuntimeException('Configuração deve usar valores literais.');
            $text=$token[1];$quote=$text[0];$value=substr($text,1,-1);
            if ($quote==='"') {
                // Generated double-quoted values may contain escapes, never interpolation.
                $escapes=['n'=>"\n",'r'=>"\r",'t'=>"\t",'v'=>"\v",'e'=>chr(27),'f'=>"\f",'\\'=>'\\','$'=>'$','"'=>'"'];
                $decoded='';
                for($p=0;$p<strlen($value);$p++) {
                    if($value[$p]==='\\' && isset($value[$p+1])) {
                        $next=$value[$p+1];
                        if(isset($escapes[$next])){$decoded.=$escapes[$next];$p++;continue;}
                        if(ctype_digit($next)||in_array($next,['x','u'],true))throw new RuntimeException('Escape exige revisão na configuração.');
                    }
                    $decoded.=$value[$p];
                }
                return $decoded;
            }
            $out='';
            for($p=0;$p<strlen($value);$p++) {
                if ($value[$p]==='\\' && isset($value[$p+1]) && in_array($value[$p+1],['\\',"'"],true)) $p++;
                $out.=$value[$p];
            }
            return $out;
        };
        while (($tokens[$i]??null)!==$end) {
            $key=$literal();$expect('=>');$value=$literal();
            if (!in_array($key,['host','name','user','pass','charset'],true) || array_key_exists($key,$values)) throw new RuntimeException('Campos inesperados na configuração.');
            $values[$key]=$value;
            if (($tokens[$i]??null)===$end) break;
            $expect(',');
        }
        $expect($end);$expect(';');
        if ($i!==count($tokens)) throw new RuntimeException('Código extra não permitido na configuração.');
        foreach (['host','name','user','pass'] as $key) if (!array_key_exists($key,$values)) throw new RuntimeException('Configuração incompleta.');
        if (!preg_match('/^[a-zA-Z0-9_]+$/D',$values['name']) || !preg_match('/^[a-zA-Z0-9_.:\[\]-]+$/D',$values['host'])
            || !preg_match('/^[a-zA-Z0-9_]+$/D',$values['charset']??'utf8mb4')) throw new RuntimeException('Configuração inválida.');
        return $values;
    }
}
