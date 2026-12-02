<?php
declare(strict_types=1);

final class MailHtmlRenderer
{
    public const FRAME_SANDBOX='allow-popups allow-popups-to-escape-sandbox';
    public const CONTENT_POLICY="default-src 'none'; style-src 'unsafe-inline'; img-src 'none'; script-src 'none'; connect-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'";
    public static function render(string $html): string
    {
        if(strlen($html)>1024*1024)throw new DomainException('A mensagem é grande demais para a visualização HTML. Use o texto.');
        $config=HTMLPurifier_Config::createDefault();$config->set('Core.Encoding','UTF-8');$config->set('Cache.DefinitionImpl',null);
        $config->set('HTML.Allowed','p,br,strong,b,em,i,u,ul,ol,li,blockquote,pre,code,div,span,a[href|title],table,thead,tbody,tr,th[colspan|rowspan],td[colspan|rowspan],h1,h2,h3,h4,hr');
        $config->set('URI.AllowedSchemes',['http'=>true,'https'=>true]);$config->set('URI.DisableExternalResources',true);$config->set('URI.DisableResources',true);
        $clean=(new HTMLPurifier($config))->purify($html);
        $document=new DOMDocument('1.0','UTF-8');
        $previous=libxml_use_internal_errors(true);
        try{
            $document->loadHTML('<?xml encoding="UTF-8"><!doctype html><html><body>'.$clean.'</body></html>',LIBXML_NONET);
            foreach($document->getElementsByTagName('a')as$link){
                $url=self::webUrl($link->getAttribute('href'));
                if($url===null){$link->removeAttribute('href');continue;}
                $link->setAttribute('href',$url);$link->setAttribute('target','_blank');$link->setAttribute('rel','noopener noreferrer');$link->setAttribute('referrerpolicy','no-referrer');
            }
            $body=$document->getElementsByTagName('body')->item(0);$result='';
            foreach($body?->childNodes??[]as$child)$result.=$document->saveHTML($child);
            return $result;
        }finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
    }
    private static function webUrl(string $url): ?string
    {
        $url=trim($url);if(str_starts_with($url,'//'))$url='https:'.$url;
        if(preg_match('/[\x00-\x20\x7f]/',$url))return null;
        $parts=parse_url($url);
        if(!$parts||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||empty($parts['host']))return null;
        return $url;
    }
    public static function text(string $text): string
    {
        if(strlen($text)>1024*1024)throw new DomainException('A mensagem é grande demais.');
        $escape=static fn(string$s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $pieces=preg_split('~((?<![\pL\pN_])(?:https?://|www\.)[^\s<>"\x27\x00-\x1f]+)~iu',$text,-1,PREG_SPLIT_DELIM_CAPTURE);
        if($pieces===false)return $escape($text);
        $result='';foreach($pieces as$i=>$piece){
            if($i%2===0){$result.=$escape($piece);continue;}
            $candidate=rtrim($piece,'.,;:!?');$tail=substr($piece,strlen($candidate));
            while(str_ends_with($candidate,')')&&substr_count($candidate,')')>substr_count($candidate,'(')){$candidate=substr($candidate,0,-1);$tail=')'.$tail;}
            $url=self::webUrl(str_starts_with(strtolower($candidate),'www.')?'https://'.$candidate:$candidate);
            $result.=$url===null?$escape($piece):'<a href="'.$escape($url).'" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">'.$escape($candidate).'</a>'.$escape($tail);
        }return $result;
    }
    public static function document(string $html): string
    {
        return '<!doctype html><html lang="pt-br"><head><meta charset="utf-8"><meta name="referrer" content="no-referrer"><meta http-equiv="Content-Security-Policy" content="'.htmlspecialchars(self::CONTENT_POLICY,ENT_QUOTES,'UTF-8').'"><style>body{font:15px/1.6 Arial,sans-serif;color:#111827;background:#fff;padding:16px;overflow-wrap:anywhere}table{max-width:100%;border-collapse:collapse}td,th{padding:5px;border:1px solid #ddd}pre{white-space:pre-wrap}a{color:#1d4ed8}</style></head><body>'.self::render($html).'</body></html>';
    }
    public static function parts(array $payload): array
    {
        $result=['text'=>'','html'=>'','attachments'=>[]];$count=0;
        $visit=function(array $part,int $depth=0)use(&$visit,&$result,&$count):void{
            if($depth>20||++$count>200)throw new DomainException('Estrutura da mensagem excede o limite.');
            $name=(string)($part['filename']??'');$type=strtolower((string)($part['mimeType']??''));
            if($name!==''){$result['attachments'][]=$part;return;}
            if(in_array($type,['text/plain','text/html'],true)&&isset($part['body']['data'])){
                $bytes=self::decode((string)$part['body']['data'],1024*1024);$field=$type==='text/plain'?'text':'html';
                $charset='UTF-8';foreach($part['headers']??[]as$header){if(strtolower((string)($header['name']??''))==='content-type'&&preg_match('/charset\s*=\s*["\']?([a-zA-Z0-9_-]+)/i',(string)($header['value']??''),$match)){foreach(mb_list_encodings()as$encoding){if(strcasecmp($match[1],$encoding)===0){$charset=$encoding;break;}}}}
                $bytes=mb_convert_encoding($bytes,'UTF-8',$charset);if(strlen($result[$field])+strlen($bytes)>1024*1024)throw new DomainException('Conteúdo da mensagem excede o limite.');$result[$field].=$bytes;
            }
            foreach($part['parts']??[]as$child){if(is_array($child))$visit($child,$depth+1);}
        };$visit($payload);return $result;
    }
    public static function decode(string $value,int $limit): string
    {
        if(strlen($value)>(int)ceil($limit*4/3)+8||!preg_match('/^[a-zA-Z0-9_=-]*$/D',$value))throw new DomainException('Conteúdo inválido ou acima do limite.');
        $decoded=base64_decode(strtr($value,'-_','+/'),true);if($decoded===false||strlen($decoded)>$limit)throw new DomainException('Conteúdo inválido ou acima do limite.');return $decoded;
    }
}
