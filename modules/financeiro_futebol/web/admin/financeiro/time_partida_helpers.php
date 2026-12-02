<?php
declare(strict_types=1);

function financeTeamMatchPlayerPayment(PDO $pdo,int $matchId,int $playerId): array
{
    $result=['charge_id'=>0,'total'=>0,'credit_used'=>0,'deposit_paid'=>0,'canceled'=>false,'paid'=>0,'due'=>0,'waiting'=>false,'blocked'=>false,'label'=>'Sem cobrança definida para esta partida.','receipt_whatsapp'=>''];
    if(!$pdo->query("SHOW TABLES LIKE 'finance_team_activity_links'")->fetchColumn())return $result;
    $received=financeTeamChargeReceivedSql();
    $q=$pdo->prepare("SELECT c.*,l.receipt_whatsapp,$received received_amount,EXISTS(SELECT 1 FROM finance_team_payment_proofs p WHERE p.charge_id=c.id AND p.status='waiting') waiting FROM finance_team_charges c JOIN finance_team_activity_links l ON l.target_kind='charge' AND l.target_id=c.id WHERE l.match_id=? AND c.beneficiary_player_id=? AND c.status='open' ORDER BY c.id");
    $q->execute([$matchId,$playerId]);
    foreach($q->fetchAll(PDO::FETCH_ASSOC)as$c){
        $result['charge_id']=$result['charge_id']?:(int)$c['id'];$result['blocked']=true;
        $total=financeTeamCents((string)$c['total_amount']);$paid=financeTeamCents((string)$c['received_amount']);
        $q2=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM finance_team_credit_movements WHERE charge_id=? AND kind='use' AND status='active'");$q2->execute([$c['id']]);$credit=financeTeamCents((string)$q2->fetchColumn());
        if($pdo->query("SHOW TABLES LIKE 'finance_team_match_deposits'")->fetchColumn()){$q2=$pdo->prepare("SELECT COALESCE(SUM(u.amount),0) FROM finance_team_match_deposits d JOIN finance_team_credit_movements u ON u.id=d.use_movement_id JOIN finance_entries e ON e.id=d.entry_id WHERE d.charge_id=? AND u.status='active' AND e.status='paid'");$q2->execute([$c['id']]);$credit-=financeTeamCents((string)$q2->fetchColumn());}
        $result['credit_used']+=max(0,$credit);$result['deposit_paid']+=max(0,$paid-max(0,$credit));
        $result['total']+=$total;$result['paid']+=$paid;$result['due']+=max(0,$total-$paid);
        $result['waiting']=$result['waiting']||($total>$paid&&(bool)$c['waiting']);
        if($c['receipt_whatsapp'])$result['receipt_whatsapp']=$c['receipt_whatsapp'];
    }
    if($result['charge_id']){
        $result['label']=$result['due']===0?'Pago':($result['waiting']?'Aguardando conferência':($result['paid']>0?'Pagamento parcial':'Pagamento pendente'));
        return $result;
    }
    $q=$pdo->prepare("SELECT c.id FROM finance_team_charges c JOIN finance_team_activity_links l ON l.target_kind='charge' AND l.target_id=c.id WHERE l.match_id=? AND c.beneficiary_player_id=? AND c.status='canceled' LIMIT 1");$q->execute([$matchId,$playerId]);
    if($q->fetchColumn()){$result['canceled']=true;$result['blocked']=true;$result['label']='Cobrança cancelada / contribuição dispensada';return $result;}
    if($pdo->query("SHOW TABLES LIKE 'finance_team_match_contributions'")->fetchColumn()){$config=financeTeamMatchContribution($pdo,$matchId);if($config&&financeTeamCents($config['amount'])===0)$result['label']='Partida sem contribuição';}
    $q=$pdo->prepare("SELECT e.status,e.amount FROM finance_entries e JOIN finance_team_activity_links l ON l.target_kind='entry' AND l.target_id=e.id WHERE l.match_id=? AND e.party_module='jogadores' AND e.party_id=? AND e.status<>'canceled' AND NOT EXISTS(SELECT 1 FROM finance_team_charge_payments p WHERE p.entry_id=e.id)");
    $q->execute([$matchId,$playerId]);$entries=$q->fetchAll(PDO::FETCH_ASSOC);
    if($entries){
        $result['blocked']=true;$result['label']='Recebimento direto registrado';
        foreach($entries as$e){if($e['status']==='paid')$result['paid']+=financeTeamCents((string)$e['amount']);else {$result['label']='Lançamento pendente: conferir histórico';$result['waiting']=true;}}
    }
    return $result;
}
function financeTeamMatchPendingRows(PDO $pdo,int $matchId): array
{
    $responses=[];
    if($pdo->query("SHOW TABLES LIKE 'match_availability_responses'")->fetchColumn()){
        $q=$pdo->prepare('SELECT player_id,status FROM match_availability_responses WHERE match_id=?');$q->execute([$matchId]);$responses=$q->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    // Include inactive players if a financial obligation already belongs to this match.
    $q=$pdo->prepare("SELECT DISTINCT p.id,p.name,p.status FROM players p LEFT JOIN finance_team_charges c ON c.beneficiary_player_id=p.id LEFT JOIN finance_team_activity_links l ON l.target_kind='charge' AND l.target_id=c.id AND l.match_id=? WHERE p.status='active' OR l.target_id IS NOT NULL ORDER BY p.name,p.id");$q->execute([$matchId]);$rows=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC)as$p){$p['response']=$responses[$p['id']]??'pending';$rows[]=$p+financeTeamMatchPlayerPayment($pdo,$matchId,(int)$p['id']);}
    return $rows;
}
