<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap/project_bootstrap.php';require PROJECT_PATH.'/modules/funil_afiliados/src/funil.php';require PROJECT_PATH.'/modules/afiliados/src/afiliados.php';
header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit;}
$key=is_string($_GET['k']??null)?$_GET['k']:'';$link=funilFindLink($pdo,$key);
if(!$link){http_response_code(404);exit('Link indisponivel.');}
if($link['landing_page_id']){
    $q=$pdo->prepare("SELECT id FROM landing_page_pages WHERE id=? AND status='published'");$q->execute([$link['landing_page_id']]);
    if(!$q->fetchColumn()){http_response_code(404);exit('Pagina indisponivel.');}
}
$context=funilResolve($_GET['ft']??null,(int)$link['landing_page_id']);
if(!$context || (isset($context['link_id'])&&(int)$context['link_id']!==(int)$link['id']))$context=funilContext($_GET);
try{$target=affiliateUrl($link['destination_url']);}catch(InvalidArgumentException $e){http_response_code(404);exit('Destino indisponivel.');}
if(funilEligible())funilEvent($pdo,'offer_click',$context,$link['landing_page_id']?(int)$link['landing_page_id']:null,(int)$link['id']);
header('Location: '.$target,true,302);
