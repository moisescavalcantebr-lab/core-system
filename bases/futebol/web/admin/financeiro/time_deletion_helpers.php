<?php
declare(strict_types=1);

function financeTeamDeletionIssue(string $message,string $path,int $player=0):array{return ['message'=>$message,'path'=>$path,'player_id'=>$player];}
function financeTeamDeletionMoney(int $cents):string{return 'R$ '.number_format($cents/100,2,',','.');}
/** Collect both current activity links and the old confirmation/payment model. */
function financeTeamDeletionContext(PDO $pdo,int $matchId):array{
 $legacy=financeTeamLegacyMatchConfirmations($pdo);$q=$pdo->prepare('SELECT * FROM finance_team_activity_links WHERE match_id=? ORDER BY target_kind,target_id');$q->execute([$matchId]);$links=$q->fetchAll(PDO::FETCH_ASSOC);
 $chargeWhere="EXISTS(SELECT 1 FROM finance_team_activity_links l WHERE l.target_kind='charge' AND l.target_id=c.id AND l.match_id=".$matchId.") OR EXISTS(SELECT 1 FROM finance_team_charge_batch_items bi JOIN finance_team_activity_links l ON l.target_kind='batch' AND l.target_id=bi.batch_id WHERE bi.charge_id=c.id AND l.match_id=".$matchId.')';
 if($legacy)$chargeWhere.=" OR EXISTS(SELECT 1 FROM finance_team_charge_payments cp JOIN match_confirmations mc ON mc.finance_entry_id=cp.entry_id WHERE cp.charge_id=c.id AND mc.match_id=".$matchId.')';
 $received=financeTeamChargeReceivedSql();$charges=$pdo->query("SELECT c.*,$received received_amount FROM finance_team_charges c WHERE $chargeWhere ORDER BY c.id")->fetchAll(PDO::FETCH_ASSOC);
 $in=$charges?implode(',',array_map('intval',array_column($charges,'id'))):'0';
 $entryWhere="EXISTS(SELECT 1 FROM finance_team_activity_links l WHERE l.target_kind='entry' AND l.target_id=e.id AND l.match_id=".$matchId.") OR EXISTS(SELECT 1 FROM finance_team_charge_payments cp WHERE cp.entry_id=e.id AND cp.charge_id IN ($in)) OR EXISTS(SELECT 1 FROM finance_team_match_deposits d WHERE d.entry_id=e.id AND d.charge_id IN ($in))";
 if($legacy)$entryWhere.=" OR EXISTS(SELECT 1 FROM match_confirmations mc WHERE mc.finance_entry_id=e.id AND mc.match_id=".$matchId.')';
 $entries=$pdo->query("SELECT e.*,(SELECT v.id FROM finance_team_credit_movements v WHERE v.entry_id=e.id AND v.kind='deposit' AND v.status='active' LIMIT 1) active_credit_id FROM finance_entries e WHERE $entryWhere ORDER BY e.id")->fetchAll(PDO::FETCH_ASSOC);
 $proofs=$pdo->query("SELECT p.*,c.beneficiary_player_id,c.beneficiary_name FROM finance_team_payment_proofs p JOIN finance_team_charges c ON c.id=p.charge_id WHERE p.charge_id IN ($in) AND p.status='waiting' ORDER BY p.id")->fetchAll(PDO::FETCH_ASSOC);
 $uses=$pdo->query("SELECT * FROM finance_team_credit_movements WHERE charge_id IN ($in) AND kind='use' AND status='active' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
 $broken=[];
 if($legacy){$q=$pdo->prepare('SELECT DISTINCT mc.finance_entry_id FROM match_confirmations mc LEFT JOIN finance_entries e ON e.id=mc.finance_entry_id WHERE mc.match_id=? AND mc.finance_entry_id IS NOT NULL AND e.id IS NULL');$q->execute([$matchId]);$broken=$q->fetchAll(PDO::FETCH_COLUMN);}
 return compact('links','charges','entries','proofs','uses','broken');
}
/** Only unresolved finances block sporting deletion; paid performed games stay valid. */
function financeTeamDeletionMatchBlockers(PDO $pdo,array $match):array{
 $id=(int)$match['id'];$context=financeTeamDeletionContext($pdo,$id);$issues=[];$canceled=$match['status']==='canceled';
 $review='/admin/financeiro/time_partidas_canceladas.php?match_id='.$id;
 foreach($context['broken']as$entry)$issues[]=financeTeamDeletionIssue('Vínculo antigo com lançamento #'.$entry.' não encontrado. Confira os pagamentos desta partida.','/admin/partidas/availability.php?id='.$id);
 foreach($context['charges']as$c){$remaining=max(0,financeTeamCents($c['total_amount'])-financeTeamCents($c['received_amount']));
  if($c['status']==='open'&&($canceled||$remaining>0))$issues[]=financeTeamDeletionIssue(($canceled?'Regularização pendente':'pagamentos pendentes').' — cobrança #'.$c['id'].' de '.$c['beneficiary_name'].($remaining>0?': '.financeTeamDeletionMoney($remaining):' já paga; falta encerrar a cobrança'),$canceled?$review:'/admin/financeiro/time_cobrancas.php?charge_id='.$c['id'],(int)$c['beneficiary_player_id']);
 }
 foreach($context['proofs']as$p)$issues[]=financeTeamDeletionIssue('Comprovante #'.$p['id'].' de '.$p['beneficiary_name'].' aguardando análise — cobrança #'.$p['charge_id'],'/admin/financeiro/time_cobrancas.php?charge_id='.$p['charge_id'],(int)$p['beneficiary_player_id']);
 if($canceled)foreach($context['uses']as$use)$issues[]=financeTeamDeletionIssue('Crédito utilizado #'.$use['id'].' de '.$use['player_name'].': devolver '.financeTeamDeletionMoney(financeTeamCents($use['amount'])),$review,(int)$use['player_id']);
 foreach($context['entries']as$e){
  $player=$e['party_module']==='jogadores'?(int)$e['party_id']:0;
  if($e['status']==='pending')$issues[]=financeTeamDeletionIssue('lançamento financeiro pendente #'.$e['id'].' — '.$e['party_name'].': '.financeTeamDeletionMoney(financeTeamCents($e['amount'])),'/admin/financeiro/time_elenco.php?entry_id='.$e['id'],$player);
  if($canceled&&$e['type']==='income'&&$e['status']==='paid'&&!$e['active_credit_id']){$amount=max(0,financeTeamCents($e['amount'])-financeTeamPaymentRefunded($pdo,(int)$e['id']));if($amount>0)$issues[]=financeTeamDeletionIssue('Recebimento #'.$e['id'].' de '.$e['party_name'].': regularizar '.financeTeamDeletionMoney($amount).($player?' no crédito':' com o pagador'),$player?$review:'/admin/financeiro/time_elenco.php?entry_id='.$e['id'],$player);}
 }
 return $issues;
}
/** Player closure additionally requires the player's own credit and requests to be cleared. */
function financeTeamDeletionPlayerBlockers(PDO $pdo,int $player):array{
 $issues=[];$received=financeTeamChargeReceivedSql();$review=financeTeamChargeReviewSql($pdo);
 $q=$pdo->prepare("SELECT c.*,$received received_amount,($review) under_review FROM finance_team_charges c WHERE c.beneficiary_player_id=? AND c.status='open' ORDER BY c.id");$q->execute([$player]);
 foreach($q->fetchAll(PDO::FETCH_ASSOC)as$c){$amount=max(0,financeTeamCents($c['total_amount'])-financeTeamCents($c['received_amount']));if($amount>0||$c['under_review'])$issues[]=financeTeamDeletionIssue(($c['under_review']?'Partida cancelada aguardando regularização financeira':'pagamentos pendentes').' — cobrança #'.$c['id'].': '.financeTeamDeletionMoney($amount),'/admin/financeiro/time_cobrancas.php?charge_id='.$c['id'],$player);}
 $gross=financeTeamCreditGrossBalance($pdo,$player);if($gross!==0)$issues[]=financeTeamDeletionIssue('saldo de crédito a regularizar: '.financeTeamDeletionMoney($gross),'/admin/financeiro/time_creditos.php',$player);
 $q=$pdo->prepare("SELECT id,amount,status FROM finance_team_withdrawals WHERE player_id=? AND status IN ('pending','approved') ORDER BY id");$q->execute([$player]);foreach($q->fetchAll(PDO::FETCH_ASSOC)as$w)$issues[]=financeTeamDeletionIssue('saque em andamento #'.$w['id'].': '.financeTeamDeletionMoney(financeTeamCents($w['amount'])),'/admin/financeiro/time_saques.php?id='.$w['id'],$player);
 $q=$pdo->prepare("SELECT id,amount FROM finance_entries WHERE party_module='jogadores' AND party_id=? AND status='pending' ORDER BY id");$q->execute([$player]);foreach($q->fetchAll(PDO::FETCH_ASSOC)as$e)$issues[]=financeTeamDeletionIssue('lançamento financeiro pendente #'.$e['id'].': '.financeTeamDeletionMoney(financeTeamCents($e['amount'])),'/admin/financeiro/time_elenco.php?entry_id='.$e['id'],$player);
 $q=$pdo->prepare("SELECT p.id,p.charge_id FROM finance_team_payment_proofs p JOIN finance_team_charges c ON c.id=p.charge_id WHERE c.beneficiary_player_id=? AND p.status='waiting' ORDER BY p.id");$q->execute([$player]);foreach($q->fetchAll(PDO::FETCH_ASSOC)as$p)$issues[]=financeTeamDeletionIssue('comprovante de pagamento aguardando análise #'.$p['id'].' — cobrança #'.$p['charge_id'],'/admin/financeiro/time_cobrancas.php?charge_id='.$p['charge_id'],$player);
 $q=$pdo->prepare("SELECT r.id,r.amount FROM finance_wallet_requests r JOIN players p ON p.user_id=r.user_id WHERE p.id=? AND r.status='pending' ORDER BY r.id");$q->execute([$player]);foreach($q->fetchAll(PDO::FETCH_ASSOC)as$d)$issues[]=financeTeamDeletionIssue('depósito aguardando análise #'.$d['id'].': '.financeTeamDeletionMoney(financeTeamCents($d['amount'])),'/admin/financeiro/wallet_requests.php',$player);
 // A manually canceled charge can still have applied credit or an unreturned legacy receipt.
 if($pdo->query("SHOW TABLES LIKE 'matches'")->fetchColumn()){
  $q=$pdo->prepare("SELECT DISTINCT m.* FROM matches m JOIN finance_team_activity_links l ON l.match_id=m.id AND l.target_kind='charge' JOIN finance_team_charges c ON c.id=l.target_id WHERE m.status='canceled' AND c.beneficiary_player_id=?");$q->execute([$player]);foreach($q->fetchAll(PDO::FETCH_ASSOC)as$m)foreach(financeTeamDeletionMatchBlockers($pdo,$m)as$issue)if($issue['player_id']===$player)$issues[]=$issue;
 }
 return array_values(array_reduce($issues,static function($out,$issue){$out[$issue['message']]=$issue;return $out;},[]));
}
/** Must share the transaction and mutex of the sporting deletion. */
function financeTeamArchiveMatchOrigin(PDO $pdo,array $match,int $actor):void{
 if(!$pdo->inTransaction()||$actor<=0)throw new LogicException('Arquivamento exige transação e administrador.');
 $issues=financeTeamDeletionMatchBlockers($pdo,$match);if($issues)throw new DomainException('Exclusão bloqueada: '.$issues[0]['message']);
 $context=financeTeamDeletionContext($pdo,(int)$match['id']);$targets=[];
 foreach($context['links']as$l)$targets[$l['target_kind'].':'.$l['target_id']]=[$l['target_kind'],(int)$l['target_id']];
 foreach($context['charges']as$c)$targets['charge:'.$c['id']]=['charge',(int)$c['id']];
 foreach($context['entries']as$e)$targets['entry:'.$e['id']]=['entry',(int)$e['id']];
 $name=null;if(!empty($match['competition_id'])){$q=$pdo->prepare('SELECT name FROM competitions WHERE id=?');$q->execute([$match['competition_id']]);$name=$q->fetchColumn()?:null;}
 $label=financeTeamMatchLabel($match);$now=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d H:i:s');
 foreach($targets as[$kind,$target]){
  $q=$pdo->prepare('SELECT * FROM finance_team_activity_links WHERE target_kind=? AND target_id=? FOR UPDATE');$q->execute([$kind,$target]);$link=$q->fetch(PDO::FETCH_ASSOC);
  if($link&&!empty($link['match_id'])&&(int)$link['match_id']!==(int)$match['id'])throw new DomainException('Referência financeira compartilhada com outra partida; confira o registro #'.$target.'.');
  $saved=trim((string)($link['match_label']??''))?:$label;
  $pdo->prepare('INSERT INTO finance_team_activity_archives(target_kind,target_id,original_match_id,original_competition_id,match_label,competition_name,match_status,deleted_by_user_id,deleted_at) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE original_match_id=VALUES(original_match_id)')->execute([$kind,$target,$match['id'],$match['competition_id']??null,$saved,$name,$match['status'],$actor,$now]);
  $pdo->prepare("INSERT INTO finance_team_activity_links(target_kind,target_id,match_id,match_label) VALUES(?,?,NULL,?) ON DUPLICATE KEY UPDATE match_id=NULL,match_label=VALUES(match_label)")->execute([$kind,$target,$saved]);
 }
}
