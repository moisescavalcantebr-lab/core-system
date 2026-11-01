<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap/project_bootstrap.php';require PROJECT_PATH.'/modules/funil_afiliados/src/funil.php';
header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit;}
$key=is_string($_GET['k']??null)?$_GET['k']:'';$link=funilFindLink($pdo,$key);
if(!$link){http_response_code(404);exit('Link indisponivel.');}
$context=funilContext($_GET,$link);$context['link_id']=(int)$link['id'];
if($link['landing_page_id']){
    $q=$pdo->prepare("SELECT id,slug FROM landing_page_pages WHERE id=? AND status='published'");$q->execute([$link['landing_page_id']]);$page=$q->fetch(PDO::FETCH_ASSOC);
    if(!$page){http_response_code(404);exit('Pagina indisponivel.');}
    header('Location: '.PROJECT_URL.'/landing_page.php?slug='.rawurlencode($page['slug']).'&ft='.funilToken($context,(int)$page['id']),true,302);exit;
}
header('Location: '.PROJECT_URL.'/affiliate-out.php?k='.$key.'&ft='.funilToken($context,0),true,302);
