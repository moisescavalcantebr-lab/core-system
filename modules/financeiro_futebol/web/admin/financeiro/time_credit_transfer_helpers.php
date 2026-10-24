<?php
declare(strict_types=1);
function financeTeamCreditTransferBalance(PDO $pdo,int $player):int{
 $q=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN to_player_id=? THEN amount ELSE -amount END),0) FROM finance_team_credit_transfers WHERE status='active' AND (from_player_id=? OR to_player_id=?)");$q->execute([$player,$player,$player]);return financeTeamSignedCents((string)$q->fetchColumn());
}
function financeTeamCreditTransferSnapshot(PDO $pdo,array $transfer):array{
 return [...$transfer,'from_balance'=>financeTeamDecimal(financeTeamCreditBalance($pdo,(int)$transfer['from_player_id'])),'to_balance'=>financeTeamDecimal(financeTeamCreditBalance($pdo,(int)$transfer['to_player_id']))];
}
function financeTeamCreditTransferAudit(PDO $pdo,int $id,string $action,int $actor,string $reason,array $before,array $after):void{
 if(!$pdo->inTransaction()||$actor<=0)throw new LogicException('Historico de transferencia exige transacao e responsavel.');
 $pdo->prepare('INSERT INTO finance_team_credit_transfer_history(transfer_id,action,actor_user_id,reason,before_json,after_json) VALUES(?,?,?,?,?,?)')->execute([$id,$action,$actor,$reason,json_encode($before,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
}
function financeTeamCreditTransfer(PDO $pdo,array $input,int $actor):int{
 if($actor<=0)throw new DomainException('Responsavel invalido.');$action=(string)($input['action']??'transfer');$reason=financeTeamReason((string)($input['reason']??''));
 financeTeamTransaction($pdo);
 try{
  if($action==='transfer'){
   $from=filter_var($input['from_player_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$to=filter_var($input['to_player_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   if(!$from||!$to||$from===$to)throw new DomainException('Escolha dois jogadores diferentes.');
   $amount=financeTeamCents((string)($input['amount']??''));if($amount<=0)throw new DomainException('Informe um valor positivo.');
   $date=(string)($input['movement_date']??'');if(!financeTeamDate($date))throw new DomainException('Informe uma data valida.');
   $key=(string)($input['request_key']??'');if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Reabra o formulario antes de transferir.');
   $fingerprint=hash('sha256',json_encode([$actor,$from,$to,$amount,$date,$reason],JSON_THROW_ON_ERROR));
   $q=$pdo->prepare('SELECT id,fingerprint FROM finance_team_credit_transfers WHERE request_key=?');$q->execute([$key]);$old=$q->fetch(PDO::FETCH_ASSOC);
   if($old){if(!hash_equals($old['fingerprint'],$fingerprint))throw new DomainException('Este envio ja foi utilizado.');$pdo->commit();return (int)$old['id'];}
   $source=financeTeamParty($pdo,['team_party_kind'=>'player','team_player_id'=>$from]);$destination=financeTeamParty($pdo,['team_party_kind'=>'player','team_player_id'=>$to]);
   if(financeTeamCreditBalance($pdo,$from)<$amount)throw new DomainException('Credito insuficiente no jogador de origem.');
   $row=['from_player_id'=>$from,'to_player_id'=>$to,'from_player_name'=>$source['party_name'],'to_player_name'=>$destination['party_name'],'amount'=>financeTeamDecimal($amount),'movement_date'=>$date,'status'=>'active'];
   $before=financeTeamCreditTransferSnapshot($pdo,[...$row,'status'=>null]);
   $pdo->prepare('INSERT INTO finance_team_credit_transfers(from_player_id,to_player_id,from_player_name,to_player_name,amount,movement_date,reason,actor_user_id,request_key,fingerprint) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$from,$to,$source['party_name'],$destination['party_name'],financeTeamDecimal($amount),$date,$reason,$actor,$key,$fingerprint]);$id=(int)$pdo->lastInsertId();
   financeTeamCreditTransferAudit($pdo,$id,'created',$actor,$reason,$before,financeTeamCreditTransferSnapshot($pdo,$row));
  }elseif($action==='cancel'){
   $id=(int)($input['id']??0);$q=$pdo->prepare('SELECT * FROM finance_team_credit_transfers WHERE id=? FOR UPDATE');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
   if(!$row)throw new DomainException('Transferencia nao encontrada.');
   if($row['status']==='canceled'){$pdo->commit();return $id;}
   if(financeTeamCreditBalance($pdo,(int)$row['to_player_id'])<financeTeamCents($row['amount']))throw new DomainException('O destino ja utilizou o credito. Regularize o saldo antes de cancelar.');
   $before=financeTeamCreditTransferSnapshot($pdo,$row);
   $pdo->prepare("UPDATE finance_team_credit_transfers SET status='canceled' WHERE id=?")->execute([$id]);
   financeTeamCreditTransferAudit($pdo,$id,'canceled',$actor,$reason,$before,financeTeamCreditTransferSnapshot($pdo,[...$row,'status'=>'canceled']));
  }else throw new DomainException('Acao invalida.');
  $pdo->commit();return $id;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
