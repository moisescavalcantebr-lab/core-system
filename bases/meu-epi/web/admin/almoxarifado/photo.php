<?php
declare(strict_types=1);require __DIR__.'/_init.php';
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit;}
try{$kind=is_string($_GET['kind']??null)?$_GET['kind']:'';$bytes=$epi->photo((int)$epiUser['id'],$kind,epiId($_GET['id']??null));}catch(DomainException){http_response_code(404);exit('Foto indisponível.');}
header('Content-Type: image/jpeg');header('Content-Length: '.strlen($bytes));header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'");echo $bytes;
