<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/access.php';$player=playerAreaRequire($pdo);
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}
csrf_verify();require __DIR__.'/../financeiro/helpers.php';if(!financeTeamEnabled()){http_response_code(404);exit;}financeEnsureEntryMetaSchema($pdo);$chargeId=(int)($_POST['charge_id']??0);
try{financeTeamPlayerPayPending($pdo,$chargeId,(int)$player['id'],(int)projectUser()['id'],$_POST);flash('success','Crédito aplicado. Seu saldo e a pendência foram atualizados.');}
catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error',$e instanceof DomainException?$e->getMessage():'Não foi possível concluir. Confira seu histórico antes de repetir.');}
redirect(PROJECT_URL.'/admin/player/financeiro.php#cobranca-'.$chargeId);
