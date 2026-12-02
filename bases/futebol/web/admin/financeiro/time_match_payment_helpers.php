<?php
declare(strict_types=1);
require_once __DIR__.'/time_match_cancellation_helpers.php';

function financeTeamMatchContribution(PDO $pdo,int $id): ?array
{
    if(!$pdo->query("SHOW TABLES LIKE 'finance_team_match_contributions'")->fetchColumn())return null;
    $q=$pdo->prepare('SELECT * FROM finance_team_match_contributions WHERE match_id=?');$q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function financeTeamMatchContributionInput(PDO $pdo,array $input): ?array
{
    if(!array_key_exists('contribution_mode',$input))return null;
    if(!in_array($input['contribution_mode'],['none','fixed'],true))throw new DomainException('Selecione se a partida terá contribuição.');
    $amount=$input['contribution_mode']==='fixed'?financeTeamCents((string)($input['contribution_amount']??'')):0;
    if($input['contribution_mode']==='fixed'&&$amount<=0)throw new DomainException('Informe o valor por jogador.');
    $key=financeSetting($pdo,'pix_key');$holder=financeSetting($pdo,'pix_receiver_name');
    if($amount>0&&($key===''||$holder===''))throw new DomainException('Configure a chave Pix e o titular no Financeiro do time antes de cobrar pela partida.');
    return ['amount'=>financeTeamDecimal($amount),'pix_key'=>$amount?$key:'','pix_holder'=>$amount?$holder:''];
}
/** The agenda/match row is already held. No ledger entry is created by setting a fee. */
function financeTeamMatchContributionSave(PDO $pdo,int $matchId,array $input,int $actor): void
{
    if(!$pdo->inTransaction())throw new LogicException('Configuração exige transação.');
    $q=$pdo->prepare("SELECT id FROM project_users WHERE id=? AND role='ADMIN' AND status='active'");$q->execute([$actor]);if(!$q->fetchColumn())throw new DomainException('Acesso negado.');
    $q=$pdo->prepare("SELECT m.*,c.status competition_status,NOW() server_now FROM matches m JOIN competitions c ON c.id=m.competition_id WHERE m.id=? AND m.status='scheduled' AND c.status='active' FOR UPDATE");$q->execute([$matchId]);$match=$q->fetch(PDO::FETCH_ASSOC);if(!$match)throw new DomainException('Configure a contribuição enquanto a partida estiver agendada.');
    $previous=financeTeamMatchContribution($pdo,$matchId);
    if($previous&&array_intersect_key($previous,$input)===$input)return;
    $q=$pdo->prepare("SELECT 1 FROM finance_team_activity_links WHERE match_id=? AND target_kind IN ('charge','entry') LIMIT 1");$q->execute([$matchId]);
    if($q->fetchColumn())throw new DomainException('Esta partida já possui cobranças ou recebimentos. Os valores e o Pix devem ser preservados; revise pelo Financeiro.');
    $pdo->prepare('INSERT INTO finance_team_match_contributions(match_id,amount,pix_key,pix_holder,updated_by_user_id) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount),pix_key=VALUES(pix_key),pix_holder=VALUES(pix_holder),updated_by_user_id=VALUES(updated_by_user_id)')->execute([$matchId,$input['amount'],$input['pix_key'],$input['pix_holder'],$actor]);
    if(financeTeamCents($input['amount'])>0&&$pdo->query("SHOW TABLES LIKE 'match_availability_responses'")->fetchColumn()){$q=$pdo->prepare("SELECT r.player_id FROM match_availability_responses r JOIN players p ON p.id=r.player_id WHERE r.match_id=? AND r.status='confirmed' AND p.status='active'");$q->execute([$matchId]);foreach($q->fetchAll(PDO::FETCH_COLUMN)as$playerId)financeTeamMatchEnsureCharge($pdo,$match,(int)$playerId,$actor);}
}
/** Repeated confirmations reuse the obligation; waived/canceled obligations are never recreated. */
function financeTeamMatchEnsureCharge(PDO $pdo,array $match,int $playerId,int $actor): int
{
    if(!$pdo->inTransaction())throw new LogicException('Cobrança exige transação.');
    $configuration=financeTeamMatchContribution($pdo,(int)$match['id']);if(!$configuration||financeTeamCents($configuration['amount'])===0)return 0;
    $q=$pdo->prepare("SELECT c.id FROM finance_team_charges c JOIN finance_team_activity_links l ON l.target_kind='charge' AND l.target_id=c.id WHERE l.match_id=? AND c.beneficiary_player_id=? ORDER BY c.status='open' DESC,c.id LIMIT 1");$q->execute([$match['id'],$playerId]);if($id=(int)$q->fetchColumn())return $id;
    $payment=financeTeamMatchPlayerPayment($pdo,(int)$match['id'],$playerId);if($payment['blocked']&&!$payment['charge_id'])return 0;
    $existing=financeTeamMatchGuard($pdo,(int)$match['id'],$playerId);if($existing)return (int)$existing[0];
    $party=financeTeamParty($pdo,['team_party_kind'=>'player','team_player_id'=>$playerId]);
    $q=$pdo->query("SELECT id FROM finance_categories WHERE status='active' AND type IN ('income','both') AND name IN ('Contribuição para partida','Contribuicao para partida') ORDER BY id LIMIT 1");$category=(int)$q->fetchColumn();
    if(!$category)throw new DomainException('Ative a categoria Contribuição para partida no Financeiro.');
    $label=financeTeamMatchLabel($match);$date=substr($match['match_date']?:$match['server_now'],0,10);
    $id=financeTeamChargeWrite($pdo,$party,mb_substr('Partida: '.$label,0,150),financeTeamCents($configuration['amount']),$category,$date,$actor,hash('sha256','match-contribution:'.$match['id'].':'.$playerId));
    financeTeamActivitySave($pdo,'charge',$id,['match_id'=>(int)$match['id'],'match_label'=>$label,'receipt_whatsapp'=>'']);return $id;
}
function financeTeamPlayerCharge(PDO $pdo,int $matchId,int $chargeId,int $playerId,int $actor): array
{
    if(!function_exists('footballPlanIsFree')||footballPlanIsFree())throw new DomainException('Acesso do jogador indisponível.');
    $q=$pdo->prepare("SELECT p.id FROM players p JOIN project_users u ON u.id=p.user_id WHERE p.id=? AND p.user_id=? AND p.status='active' AND u.status='active' AND u.role IN ('PLAYER','FINANCE') AND u.must_change_password=0 AND (SELECT COUNT(*) FROM players p2 WHERE p2.user_id=u.id)=1 FOR UPDATE");$q->execute([$playerId,$actor]);if(!$q->fetchColumn())throw new DomainException('Acesso indisponível.');
    $q=$pdo->prepare("SELECT c.id FROM finance_team_charges c JOIN finance_team_activity_links l ON l.target_kind='charge' AND l.target_id=c.id JOIN matches m ON m.id=l.match_id WHERE c.id=? AND c.beneficiary_player_id=? AND l.match_id=? AND c.status='open' AND m.status<>'canceled' FOR UPDATE");$q->execute([$chargeId,$playerId,$matchId]);if(!$q->fetchColumn())throw new DomainException('Cobrança indisponível para este jogador.');
    return financeTeamChargeSnapshot($pdo,$chargeId);
}
function financeTeamPlayerPaymentConfirmed(PDO $pdo,int $chargeId,int $playerId):bool{
 $q=$pdo->prepare("SELECT 1 FROM finance_team_charge_history h JOIN finance_team_charges c ON c.id=h.charge_id WHERE h.charge_id=? AND c.beneficiary_player_id=? AND h.action='player_payment_confirmed' LIMIT 1");$q->execute([$chargeId,$playerId]);return (bool)$q->fetchColumn();
}
function financeTeamPlayerPaymentConfirm(PDO $pdo,array $charge,int $playerId,int $actor):void{
 if(!$pdo->inTransaction())throw new LogicException('Confirmação exige transação.');
 if(!financeTeamPlayerPaymentConfirmed($pdo,(int)$charge['id'],$playerId))financeTeamChargeAudit($pdo,(int)$charge['id'],'player_payment_confirmed',$actor,$charge,null,'Opção confirmada pelo jogador. Pendências acompanhadas no Meu financeiro.');
}
function financeTeamPlayerUseMatchCredit(PDO $pdo,int $matchId,int $chargeId,int $playerId,int $actor,array $input): int
{
    if(($input['confirm_credit']??'')!=='1')throw new DomainException('Confirme o valor de crédito que deseja usar.');
    financeTeamTransaction($pdo);
    try{
        $charge=financeTeamPlayerCharge($pdo,$matchId,$chargeId,$playerId,$actor);
        $amount=financeTeamCents((string)($input['amount']??''));$key=(string)($input['request_key']??'');
        if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Reabra o formulário antes de pagar.');
        $q=$pdo->prepare('SELECT id FROM finance_team_credit_movements WHERE request_key=?');$q->execute([$key]);$existing=$q->fetchColumn();
        if($amount===0){if(financeTeamCents($charge['remaining_amount'])===0)throw new DomainException('Esta partida já está quitada.');if($existing)throw new DomainException('Envio já utilizado.');financeTeamPlayerPaymentConfirm($pdo,$charge,$playerId,$actor);$pdo->commit();return 0;}
        if(!$existing&&$amount!==min(max(0,financeTeamCreditBalance($pdo,$playerId)),financeTeamCents($charge['remaining_amount'])))throw new DomainException('O saldo ou a pendência mudou. Reabra a partida para confirmar o valor atualizado.');
        $id=financeTeamCreditRecord($pdo,['kind'=>'use','credit_player_id'=>$playerId,'charge_id'=>$chargeId,'amount'=>(string)($input['amount']??''),'paid_at'=>date('Y-m-d'),'request_key'=>(string)($input['request_key']??''),'description'=>'Crédito utilizado pelo jogador na partida #'.$matchId],$actor,null,[],true);
        financeTeamPlayerPaymentConfirm($pdo,$charge,$playerId,$actor);$pdo->commit();return $id;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function financeTeamPlayerMatchProof(PDO $pdo,int $matchId,int $chargeId,int $playerId,int $actor,array $input,string $receipt): int
{
    $amount=financeTeamCents((string)($input['amount']??''));if($amount<=0||!preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|webp|pdf)$/D',$receipt))throw new DomainException('Informe o valor depositado e anexe um comprovante válido.');
    $note='Jogador informa depósito de '.financeMoney($amount/100).' para a partida #'.$matchId.'.';
    financeTeamTransaction($pdo);
    try{
        $charge=financeTeamPlayerCharge($pdo,$matchId,$chargeId,$playerId,$actor);
        if(financeTeamCents($charge['remaining_amount'])===0)throw new DomainException('Esta cobrança já está quitada. Para adicionar crédito, use Meu Financeiro.');
        $key=(string)($input['request_key']??'');if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Reabra o formulário antes de enviar.');
        $fp=hash('sha256',json_encode([$chargeId,$actor,$note]));
        $pdo->prepare('INSERT INTO finance_team_payment_proofs(charge_id,receipt_path,note,actor_user_id,request_key,fingerprint) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')->execute([$chargeId,$receipt,$note,$actor,$key,$fp]);
        $id=(int)$pdo->lastInsertId();$q=$pdo->prepare('SELECT fingerprint FROM finance_team_payment_proofs WHERE id=?');$q->execute([$id]);if(!hash_equals((string)$q->fetchColumn(),$fp))throw new DomainException('Envio já utilizado.');
        $q=$pdo->prepare("SELECT 1 FROM finance_team_charge_history WHERE charge_id=? AND action='proof_received' AND reason=?");$q->execute([$chargeId,'Comprovante #'.$id]);if(!$q->fetchColumn())financeTeamChargeAudit($pdo,$chargeId,'proof_received',$actor,$charge,null,'Comprovante #'.$id);
        $pdo->commit();financeTeamProofCleanup($pdo,$receipt);return $id;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();financeTeamProofCleanup($pdo,$receipt);throw $e;}
}
/** One bank receipt becomes credit, then settles only the current remainder; excess stays available. */
function financeTeamMatchDeposit(PDO $pdo,int $chargeId,array $input,int $actor,?string $receipt=null): int
{
    $amount=financeTeamCents((string)($input['amount']??''));$date=(string)($input['paid_at']??'');$key=(string)($input['request_key']??'');$account=(int)($input['account_id']??0);$proofId=(int)($input['proof_id']??0);$method=trim((string)($input['payment_method']??''))?:'pix';
    if(!isset(financePaymentMethodOptions()[$method]))throw new DomainException('Forma de pagamento inválida.');
    if($amount<=0||!financeTeamDate($date)||!preg_match('/^[a-f0-9]{64}$/D',$key)||($input['account_checked']??'')!=='1')throw new DomainException('Informe o valor, a data e confirme que identificou o depósito na conta.');
    $payer=financeTeamParty($pdo,$input);$fp=hash('sha256',json_encode([$chargeId,$actor,$amount,$date,$account,$proofId,$payer,$method]));
    financeTeamTransaction($pdo);
    try{
        $q=$pdo->prepare("SELECT id FROM project_users WHERE id=? AND role IN ('ADMIN','FINANCE') AND status='active'");$q->execute([$actor]);if(!$q->fetchColumn())throw new DomainException('Acesso negado.');
        $q=$pdo->prepare('SELECT entry_id,fingerprint FROM finance_team_match_deposits WHERE request_key=?');$q->execute([$key]);$old=$q->fetch(PDO::FETCH_ASSOC);
        if($old){if(!hash_equals($old['fingerprint'],$fp))throw new DomainException('Envio já utilizado.');$pdo->commit();return (int)$old['entry_id'];}
        $q=$pdo->prepare('SELECT id FROM finance_team_charges WHERE id=? FOR UPDATE');$q->execute([$chargeId]);$before=financeTeamChargeSnapshot($pdo,$chargeId);
        $context=financeTeamActivity($pdo,'charge',$chargeId);
        $canceledMatch=financeTeamChargeInReview($pdo,$chargeId);
        if(empty($context['match_id'])||($before['status']!=='open'&&!$canceledMatch))throw new DomainException('Selecione uma cobrança ativa vinculada à partida.');
        if($proofId){$q=$pdo->prepare("SELECT id FROM finance_team_payment_proofs WHERE id=? AND charge_id=? AND status='waiting' FOR UPDATE");$q->execute([$proofId,$chargeId]);if(!$q->fetchColumn())throw new DomainException('Comprovante indisponível ou já analisado.');}
        $playerId=(int)$before['beneficiary_player_id'];$owner=financeTeamParty($pdo,['team_party_kind'=>'player','team_player_id'=>$playerId]);
        financeTeamAccountValid($pdo,$account);financeTeamAccountDate($pdo,$account,$date);
        $pdo->prepare("INSERT INTO finance_entries(category_id,type,title,description,amount,party_type,party_module,party_id,party_name,paid_at,status,source,payment_method,receipt_path,created_by_user_id,updated_by_user_id) VALUES(?,'income',?,?,?,?,?,?,?,?,'paid','team_credit_deposit',?,?,?,?)")->execute([financeTeamCreditCategoryId($pdo),mb_substr('Depósito para partida #'.$context['match_id'],0,150),'Depósito de '.$owner['party_name'].'; cobrança #'.$chargeId,financeTeamDecimal($amount),$payer['party_type'],$payer['party_module'],$payer['party_id'],$payer['party_name'],$date,$method,$receipt,$actor,$actor]);
        $entry=(int)$pdo->lastInsertId();financeTeamAudit($pdo,$entry,'created',$actor,null,null,$account);
        $pdo->prepare("INSERT INTO finance_team_credit_movements(player_id,player_name,kind,amount,entry_id,movement_date,actor_user_id,request_key,fingerprint) VALUES(?,?,'deposit',?,?,?,?,?,?)")->execute([$playerId,$owner['party_name'],financeTeamDecimal($amount),$entry,$date,$actor,hash('sha256','match-deposit:'.$key),$fp]);
        $deposit=(int)$pdo->lastInsertId();financeTeamCreditAudit($pdo,$deposit,'created',$actor,'Depósito conferido para a partida #'.$context['match_id']);
        $applied=$canceledMatch?0:min($amount,financeTeamCents($before['remaining_amount']));$use=null;
        if($applied>0)$use=financeTeamCreditRecord($pdo,['kind'=>'use','credit_player_id'=>$playerId,'charge_id'=>$chargeId,'amount'=>financeTeamDecimal($applied),'paid_at'=>$date,'request_key'=>hash('sha256','match-deposit-use:'.$key),'description'=>'Aplicação do depósito #'.$entry.' na partida #'.$context['match_id']],$actor,null,[],true);
        $pdo->prepare('INSERT INTO finance_team_match_deposits(entry_id,charge_id,deposit_movement_id,use_movement_id,applied_amount,request_key,fingerprint) VALUES(?,?,?,?,?,?,?)')->execute([$entry,$chargeId,$deposit,$use,financeTeamDecimal($applied),$key,$fp]);
        if($proofId){$pdo->prepare("UPDATE finance_team_payment_proofs SET status='confirmed',entry_id=?,reviewed_by_user_id=?,reviewed_at=NOW() WHERE id=?")->execute([$entry,$actor,$proofId]);financeTeamChargeAudit($pdo,$chargeId,'proof_confirmed',$actor,$before,$entry,'Comprovante #'.$proofId.' conferido na conta');}
        financeTeamChargeAudit($pdo,$chargeId,'payment_recorded',$actor,$before,$entry,'Depósito: '.financeTeamDecimal($amount).' · Aplicado: '.financeTeamDecimal($applied).' · Crédito excedente: '.financeTeamDecimal($amount-$applied));
        $pdo->commit();return $entry;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
