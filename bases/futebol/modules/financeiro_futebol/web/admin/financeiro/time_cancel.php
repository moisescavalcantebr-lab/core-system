<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
require __DIR__.'/helpers.php';
requireProjectRole(['ADMIN','FINANCE']);
if(!financeTeamEnabled()){http_response_code(404);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}
csrf_verify();financeTeamEnsureSchema($pdo);
$id=(int)($_POST['id']??0);$reason=trim((string)($_POST['reason']??''));
if($id<=0||$reason===''||mb_strlen($reason)>500){http_response_code(422);exit('Informe o motivo do cancelamento, com ate 500 caracteres.');}
$linked=$pdo->prepare('SELECT charge_id FROM finance_team_charge_payments WHERE entry_id=?');$linked->execute([$id]);$chargeId=(int)$linked->fetchColumn();
financeTeamTransaction($pdo);
try{
    // Match the lock order used when receiving: charge first, then ledger entry.
    $chargeBefore=null;
    if($chargeId){$lock=$pdo->prepare('SELECT id FROM finance_team_charges WHERE id=? FOR UPDATE');$lock->execute([$chargeId]);$chargeBefore=financeTeamChargeSnapshot($pdo,$chargeId);}
    $stmt=$pdo->prepare('SELECT * FROM finance_entries WHERE id=? FOR UPDATE');$stmt->execute([$id]);$entry=$stmt->fetch(PDO::FETCH_ASSOC);
    if(!$entry||!financeTeamTracked($pdo,$id))throw new DomainException('Lancamento nao pertence ao historico do time.');
    $matchDeposit=$pdo->prepare("SELECT 1 FROM finance_team_match_deposits d JOIN finance_team_credit_movements u ON u.id=d.use_movement_id WHERE d.entry_id=? AND u.status='active'");$matchDeposit->execute([$id]);
    if($matchDeposit->fetchColumn())throw new DomainException('Este depósito quitou uma partida. Cancele sua aplicação de crédito na cobrança antes de cancelar o depósito.');
    if($entry['source']==='team_credit_withdrawal')throw new DomainException('Saque pago exige conferencia administrativa; nao pode ser cancelado como lancamento comum.');
    if($entry['source']==='team_payment'&&!$chargeId)throw new DomainException('Reabra o recebimento antes de cancelar.');
    if(in_array($entry['source'],['balance_deposit','balance_usage','wallet_payment'],true))throw new DomainException('Credito antecipado exige conciliacao do saldo antes do cancelamento.');
    if($entry['status']==='canceled'){$pdo->rollBack();redirect(PROJECT_URL.'/admin/financeiro/time_elenco.php?entry_id='.$id);exit;}
    $actor=(int)projectUser()['id'];
    if(financeTeamPaymentRefunded($pdo,$id)>0)throw new DomainException('Este pagamento tem devolucoes ativas. Corrija as devolucoes antes de cancelar o recebimento.');
    $refundLink=$pdo->prepare('SELECT original_entry_id FROM finance_team_payment_refunds WHERE refund_entry_id=?');$refundLink->execute([$id]);$refundOriginal=(int)$refundLink->fetchColumn();$refundOriginalBefore=null;
    if($refundOriginal){$q=$pdo->prepare('SELECT * FROM finance_entries WHERE id=? FOR UPDATE');$q->execute([$refundOriginal]);$refundOriginalBefore=$q->fetch(PDO::FETCH_ASSOC);$refundOriginalBefore['_refunded_amount']=financeTeamDecimal(financeTeamPaymentRefunded($pdo,$refundOriginal));}

    $credit=$pdo->prepare('SELECT * FROM finance_team_credit_movements WHERE entry_id=?');$credit->execute([$id]);$credit=$credit->fetch(PDO::FETCH_ASSOC);
    if($credit&&$credit['status']==='active'){
        if($credit['kind']==='deposit'&&financeTeamCreditBalance($pdo,(int)$credit['player_id'])<financeTeamCents($credit['amount']))throw new DomainException('Credito ja utilizado. Cancele a quitacao ou regularize antes.');
        $pdo->prepare("UPDATE finance_team_credit_movements SET status='canceled' WHERE id=?")->execute([$credit['id']]);financeTeamCreditAudit($pdo,(int)$credit['id'],'canceled',$actor,$reason);
    }
    $pdo->prepare("UPDATE finance_entries SET status='canceled',updated_by_user_id=? WHERE id=?")->execute([$actor,$id]);
    financeTeamAudit($pdo,$id,'canceled',$actor,$entry,$reason);
    if($chargeBefore)financeTeamChargeAudit($pdo,$chargeId,'payment_canceled',$actor,$chargeBefore,$id,$reason);
    if($refundOriginalBefore)financeTeamAudit($pdo,$refundOriginal,'refund_canceled',$actor,$refundOriginalBefore,$reason,financeTeamEntryAccount($pdo,$refundOriginal));
    $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();http_response_code($e instanceof DomainException?422:500);exit($e instanceof DomainException?$e->getMessage():'Nao foi possivel cancelar.');}
redirect(PROJECT_URL.'/admin/financeiro/time_elenco.php?entry_id='.$id);
