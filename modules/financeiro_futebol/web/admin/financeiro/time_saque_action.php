<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/helpers.php';requireProjectAuth();
if(financeTeamEnabled()&&projectUserRole()==='PLAYER'){
    if(!is_file(__DIR__.'/../player/access.php')){http_response_code(403);exit('Área do jogador indisponível.');}
    require_once __DIR__.'/../player/access.php';playerAreaRequire($pdo);
}

if(!financeTeamEnabled()){http_response_code(404);exit;}if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}
csrf_verify();financeEnsureEntryMetaSchema($pdo);
try{$id=financeTeamWithdrawalAction($pdo,$_POST,projectUser(),$_FILES['receipt']??[]);}catch(Throwable $e){http_response_code($e instanceof DomainException?422:500);exit($e instanceof DomainException?htmlspecialchars($e->getMessage()):'Operacao nao concluida. Confira a solicitacao antes de repetir.');}
redirect(PROJECT_URL.'/admin/financeiro/time_saques.php?id='.$id);
