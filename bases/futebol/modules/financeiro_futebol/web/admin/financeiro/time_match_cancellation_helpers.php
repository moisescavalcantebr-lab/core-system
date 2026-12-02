<?php
declare(strict_types=1);
/** Canceled match obligations are under review, never ordinary collectible debt. */
function financeTeamChargeReviewSql(PDO $pdo,string $alias='c'):string{
 if(!preg_match('/^[a-z]+$/D',$alias))throw new LogicException('Alias inválido.');
 if(!$pdo->query("SHOW TABLES LIKE 'matches'")->fetchColumn())return '0';
 $sql="EXISTS(SELECT 1 FROM finance_team_activity_links cl JOIN matches cm ON cm.id=cl.match_id WHERE cl.target_kind='charge' AND cl.target_id=$alias.id AND cm.status='canceled')";
 if(financeTeamLegacyMatchConfirmations($pdo))$sql="($sql OR EXISTS(SELECT 1 FROM finance_team_charge_payments cp JOIN match_confirmations mc ON mc.finance_entry_id=cp.entry_id JOIN matches cm ON cm.id=mc.match_id WHERE cp.charge_id=$alias.id AND cm.status='canceled'))";
 return $sql;
}
function financeTeamLegacyMatchConfirmations(PDO $pdo):bool{
 return (bool)$pdo->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='match_confirmations' AND COLUMN_NAME='finance_entry_id'")->fetchColumn();
}
function financeTeamChargeInReview(PDO $pdo,int $id):bool{
 $review=financeTeamChargeReviewSql($pdo);$q=$pdo->prepare("SELECT 1 FROM finance_team_charges c WHERE c.id=? AND ($review)");$q->execute([$id]);return (bool)$q->fetchColumn();
}
function financeTeamMatchCancellationPreview(PDO $pdo,int $id):array{
 $q=$pdo->prepare('SELECT * FROM matches WHERE id=?');$q->execute([$id]);$match=$q->fetch(PDO::FETCH_ASSOC);if(!$match||$match['status']!=='canceled')throw new DomainException('Selecione uma partida cancelada.');
 $legacy=financeTeamLegacyMatchConfirmations($pdo);
 $chargeWhere="EXISTS(SELECT 1 FROM finance_team_activity_links l WHERE l.target_kind='charge' AND l.target_id=c.id AND l.match_id=".(int)$id.')';
 if($legacy)$chargeWhere.=" OR EXISTS(SELECT 1 FROM finance_team_charge_payments cp JOIN match_confirmations mc ON mc.finance_entry_id=cp.entry_id WHERE cp.charge_id=c.id AND mc.match_id=".(int)$id.')';
 $received=financeTeamChargeReceivedSql();$charges=$pdo->query("SELECT c.*,$received received_amount FROM finance_team_charges c WHERE $chargeWhere ORDER BY c.id")->fetchAll(PDO::FETCH_ASSOC);
 $ids=array_column($charges,'id');$in=$ids?implode(',',array_map('intval',$ids)):'0';
 $uses=$pdo->query("SELECT * FROM finance_team_credit_movements WHERE charge_id IN ($in) AND kind='use' AND status='active' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
 $entryWhere="EXISTS(SELECT 1 FROM finance_team_activity_links l WHERE l.target_kind='entry' AND l.target_id=e.id AND l.match_id=".(int)$id.") OR EXISTS(SELECT 1 FROM finance_team_charge_payments cp WHERE cp.entry_id=e.id AND cp.charge_id IN ($in))";
 if($legacy)$entryWhere.=" OR EXISTS(SELECT 1 FROM match_confirmations mc WHERE mc.finance_entry_id=e.id AND mc.match_id=".(int)$id.')';
 $entries=$pdo->query("SELECT e.*,(SELECT m.id FROM finance_team_credit_movements m WHERE m.entry_id=e.id LIMIT 1) credit_id FROM finance_entries e WHERE ($entryWhere) AND e.type='income' AND e.status IN ('pending','paid') ORDER BY e.id")->fetchAll(PDO::FETCH_ASSOC);
 $proofs=$pdo->query("SELECT id,charge_id,status FROM finance_team_payment_proofs WHERE charge_id IN ($in) AND status='waiting' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
 $credit=0;$remaining=0;$actions=0;$issues=[];
 foreach($uses as$use){$credit+=financeTeamCents($use['amount']);$actions++;}
 foreach($charges as$charge)if($charge['status']==='open'){$remaining+=max(0,financeTeamCents($charge['total_amount'])-financeTeamCents($charge['received_amount']));$actions++;}
 foreach($entries as&$entry){$entry['return_amount']=0;
  if($entry['party_module']!=='jogadores'||!(int)$entry['party_id']){if(!$entry['credit_id'])$issues[]='Recebimento #'.$entry['id'].' com pagador externo: regularize a devolução antes de concluir.';continue;}
  if($entry['status']==='pending'){$actions++;continue;}
  if(!$entry['credit_id']){$entry['return_amount']=max(0,financeTeamCents($entry['amount'])-financeTeamPaymentRefunded($pdo,(int)$entry['id']));if($entry['return_amount']>0){$credit+=$entry['return_amount'];$actions++;}}
 }unset($entry);
 $hash=hash('sha256',json_encode([$match['id'],$match['live_revision']??0,$charges,$uses,$entries,$proofs],JSON_THROW_ON_ERROR));
 return compact('match','charges','uses','entries','proofs','credit','remaining','actions','issues','hash');
}
/** Return existing credit and cancel obligations atomically. Never add cash. */
function financeTeamMatchCancellationSettle(PDO $pdo,int $id,int $actor,string $expected):void{
 financeTeamTransaction($pdo);
 try{
  $q=$pdo->prepare("SELECT id FROM project_users WHERE id=? AND role IN ('ADMIN','FINANCE') AND status='active'");$q->execute([$actor]);if(!$q->fetchColumn())throw new DomainException('Acesso negado.');
  $q=$pdo->prepare('SELECT id FROM matches WHERE id=? FOR UPDATE');$q->execute([$id]);
  $p=financeTeamMatchCancellationPreview($pdo,$id);
  if(!$p['actions']&&!$p['issues']){$pdo->commit();return;}
  if(!hash_equals($p['hash'],$expected))throw new DomainException('Os valores mudaram. Reabra a conferência antes de confirmar.');
  if($p['issues'])throw new DomainException(implode(' ',$p['issues']));
  $reason='Regularização da partida cancelada #'.$id;
  foreach($p['uses']as$use){
   $pdo->prepare("UPDATE finance_team_credit_movements SET status='canceled' WHERE id=? AND status='active'")->execute([$use['id']]);financeTeamCreditAudit($pdo,(int)$use['id'],'canceled',$actor,$reason.'; devolvido ao crédito disponível');
  }
  foreach($p['entries']as$entry){
   if($entry['party_module']!=='jogadores')continue;
   if($entry['status']==='pending'){$pdo->prepare("UPDATE finance_entries SET status='canceled',updated_by_user_id=? WHERE id=?")->execute([$actor,$entry['id']]);financeTeamAudit($pdo,(int)$entry['id'],'canceled',$actor,$entry,$reason);}
   elseif($entry['return_amount']>0){
    financeTeamParty($pdo,['team_party_kind'=>'player','team_player_id'=>$entry['party_id']]);
    $key=hash('sha256','match-canceled-entry:'.$entry['id']);
    $pdo->prepare("INSERT INTO finance_team_credit_movements(player_id,player_name,kind,amount,entry_id,movement_date,actor_user_id,request_key,fingerprint) VALUES(?,?,'deposit',?,?,?,?,?,?)")->execute([$entry['party_id'],$entry['party_name'],financeTeamDecimal($entry['return_amount']),$entry['id'],(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d'),$actor,$key,hash('sha256',$key.':'.$entry['return_amount'])]);
    financeTeamCreditAudit($pdo,(int)$pdo->lastInsertId(),'created',$actor,$reason.'; pagamento anterior convertido em crédito, sem nova entrada de caixa');
    financeTeamAudit($pdo,(int)$entry['id'],'credited',$actor,$entry,$reason.'; valor disponível no crédito do jogador',financeTeamEntryAccount($pdo,(int)$entry['id']));
   }
  }
  foreach($p['charges']as$charge){
   $pdo->prepare("UPDATE finance_team_charges SET status='canceled' WHERE id=?")->execute([$charge['id']]);
   financeTeamChargeAudit($pdo,(int)$charge['id'],'match_regularized',$actor,$charge,null,$reason);
  }
  $pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
