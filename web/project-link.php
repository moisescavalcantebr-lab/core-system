<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/services/projects/system/project_navigation_links.php';
header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit('Método inválido.');}
$kind=is_string($_GET['kind']??null)?$_GET['kind']:'';$code=is_string($_GET['code']??null)?$_GET['code']:'';
$destination=projectNavigationDestination(dirname(__DIR__),$kind,$code);
if(!$destination){http_response_code(404);header('Content-Type: text/plain; charset=utf-8');exit('Link não disponível. Peça uma lista atualizada ao administrador.');}
header('Location: '.$destination,true,302);exit;
