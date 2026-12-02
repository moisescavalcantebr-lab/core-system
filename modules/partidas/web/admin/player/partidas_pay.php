<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/access.php';
$player=playerAreaRequire($pdo);
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Método inválido.');}
csrf_verify();
require __DIR__.'/../financeiro/helpers.php';
if(!financeTeamEnabled()){http_response_code(404);exit('Financeiro indisponível.');}
$id=(int)($_GET['id']??0);$chargeId=(int)($_POST['charge_id']??0);$actor=(int)projectUser()['id'];$receipt=null;
try{
    if(($_POST['action']??'')==='credit'){
        $movement=financeTeamPlayerUseMatchCredit($pdo,$id,$chargeId,(int)$player['id'],$actor,$_POST);
        flash('success',$movement?'Crédito aplicado à partida. Seu saldo e a pendência foram atualizados.':'O valor continua pendente. Nenhum crédito foi descontado.');
    }elseif(($_POST['action']??'')==='proof'){
        $receipt=financeTeamProofUpload($_FILES['receipt']??[]);if(!$receipt)throw new DomainException('Anexe o comprovante do depósito.');
        financeTeamPlayerMatchProof($pdo,$id,$chargeId,(int)$player['id'],$actor,$_POST,$receipt);
        flash('success','Comprovante enviado. Aguarde a conferência do depósito pelo admin.');
    }else throw new DomainException('Ação inválida.');
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($receipt)financeTeamProofCleanup($pdo,$receipt);flash('error',$e instanceof DomainException?$e->getMessage():'Não foi possível concluir. Confira o histórico antes de repetir.');}
if(($_POST['return_to']??'')==='financeiro')redirect(PROJECT_URL.'/admin/player/financeiro.php#cobranca-'.$chargeId);
redirect(PROJECT_URL.'/admin/player/partidas_show.php?id='.$id);
