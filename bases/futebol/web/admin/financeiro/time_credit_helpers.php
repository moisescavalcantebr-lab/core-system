<?php
declare(strict_types=1);
require_once __DIR__.'/time_match_cancellation_helpers.php';
function financeTeamCreditCategoryId(PDO $pdo):int{
 $q=$pdo->query("SELECT id FROM finance_categories WHERE template_key='team_credit_deposit' AND type='income' AND status='active' ORDER BY id LIMIT 1");$id=(int)$q->fetchColumn();
 if(!$id)throw new DomainException('Categoria de creditos indisponivel. Confira as categorias do time.');return $id;
}
function financeTeamIsCreditCategory(PDO $pdo,int $id):bool{
 if($id<=0)return false;$q=$pdo->prepare('SELECT template_key FROM finance_categories WHERE id=?');$q->execute([$id]);return $q->fetchColumn()==='team_credit_deposit';
}
/** System migration: classify only proven, uncategorized deposits. Never replay money. */
function financeTeamCategorizeCreditDeposits(PDO $pdo):int{
 $categoryId=financeTeamCreditCategoryId($pdo);$count=0;financeTeamTransaction($pdo);
 try{
  $entries=$pdo->query("SELECT e.* FROM finance_entries e JOIN finance_team_credit_movements m ON m.entry_id=e.id WHERE e.category_id IS NULL AND e.type='income' AND e.source='team_credit_deposit' AND m.kind='deposit' AND m.amount=e.amount AND ((e.status='paid' AND m.status='active') OR (e.status='canceled' AND m.status='canceled')) AND EXISTS(SELECT 1 FROM finance_team_history h WHERE h.entry_id=e.id) ORDER BY e.id FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);
  foreach($entries as $before){
   $id=(int)$before['id'];$pdo->prepare('UPDATE finance_entries SET category_id=?,updated_at=updated_at WHERE id=? AND category_id IS NULL')->execute([$categoryId,$id]);
   $q=$pdo->prepare('SELECT * FROM finance_entries WHERE id=?');$q->execute([$id]);$after=$q->fetch(PDO::FETCH_ASSOC);
   foreach(['_tags'=>financeTeamEntryTagSnapshot($pdo,$id),'_account_id'=>financeTeamEntryAccount($pdo,$id),'_refunded_amount'=>financeTeamDecimal(financeTeamPaymentRefunded($pdo,$id))] as $key=>$value){$before[$key]=$value;$after[$key]=$value;}
   $pdo->prepare("INSERT INTO finance_team_history(entry_id,action,actor_user_id,reason,before_json,after_json) VALUES(?,'categorized',0,?,?,?)")->execute([$id,'Classificacao automatica de deposito de credito identificado, sem alterar valores ou saldos.',json_encode($before,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);$count++;
  }
  $pdo->commit();return $count;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function financeTeamCreditGrossBalance(PDO $pdo,int $player):int{$s=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN m.kind='deposit' THEN m.amount ELSE -m.amount END),0) FROM finance_team_credit_movements m LEFT JOIN finance_entries e ON e.id=m.entry_id WHERE m.player_id=? AND m.status='active' AND (m.entry_id IS NULL OR e.status='paid')");$s->execute([$player]);return financeTeamSignedCents((string)$s->fetchColumn())+financeTeamCreditTransferBalance($pdo,$player);}
function financeTeamCreditHeld(PDO $pdo,int $player):int{
 $q=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM finance_team_withdrawals WHERE player_id=? AND status IN ('pending','approved')");$q->execute([$player]);return financeTeamSignedCents((string)$q->fetchColumn());
}
function financeTeamCreditBalance(PDO $pdo,int $player):int{return financeTeamCreditGrossBalance($pdo,$player)-financeTeamCreditHeld($pdo,$player);}
function financeTeamCashSummary(PDO $pdo):array{
 $cash=0;foreach(financeTeamAccounts($pdo) as $account)$cash+=financeTeamAccountBalance($pdo,(int)$account['id']);
 $reserved=financeTeamSignedCents((string)$pdo->query("SELECT COALESCE(SUM(CASE WHEN m.kind='deposit' THEN m.amount ELSE -m.amount END),0) FROM finance_team_credit_movements m LEFT JOIN finance_entries e ON e.id=m.entry_id WHERE m.status='active' AND (m.entry_id IS NULL OR e.status='paid')")->fetchColumn());
 return ['cash'=>$cash,'reserved'=>$reserved,'free'=>$cash-$reserved];
}
function financeTeamChargeReceivedSql(string $alias='c'):string{if(!preg_match('/^[a-z]+$/D',$alias))throw new LogicException();return "(COALESCE((SELECT SUM(e.amount) FROM finance_team_charge_payments p JOIN finance_entries e ON e.id=p.entry_id WHERE p.charge_id=$alias.id AND e.status='paid'),0)+COALESCE((SELECT SUM(w.amount) FROM finance_team_credit_movements w WHERE w.charge_id=$alias.id AND w.kind='use' AND w.status='active'),0))";}
function financeTeamCreditAudit(PDO $pdo,int $id,string $action,int $actor,?string $reason=null):void{$s=$pdo->prepare('SELECT * FROM finance_team_credit_movements WHERE id=?');$s->execute([$id]);$row=$s->fetch(PDO::FETCH_ASSOC);$pdo->prepare('INSERT INTO finance_team_credit_history(movement_id,action,actor_user_id,reason,snapshot_json) VALUES(?,?,?,?,?)')->execute([$id,$action,$actor,$reason,json_encode($row,JSON_THROW_ON_ERROR)]);}
function financeTeamCreditRecord(PDO $pdo,array $input,int $actor,?array $request=null,array $receiptFile=[],bool $joinTransaction=false):int{
 $kind=(string)($input['kind']??'');if(!in_array($kind,['deposit','refund','use'],true)||$actor<=0)throw new DomainException('Operacao invalida.');
 $owner=financeTeamParty($pdo,['team_party_kind'=>'player','team_player_id'=>$input['credit_player_id']??null]);$player=(int)$owner['party_id'];$amount=financeTeamCents((string)($input['amount']??''));if($amount<=0)throw new DomainException('Valor invalido.');$date=(string)($input['paid_at']??'');if(!financeTeamDate($date))throw new DomainException('Data invalida.');
 $method=(string)($input['payment_method']??'');if($method!==''&&!array_key_exists($method,financePaymentMethodOptions()))throw new DomainException('Forma de pagamento invalida.');$payer=$kind!=='deposit'||($input['payer_is_owner']??'')==='1'?$owner:financeTeamParty($pdo,$input);$chargeId=$kind==='use'?(int)($input['charge_id']??0):null;$accountId=(int)($input['account_id']??0);$key=(string)($input['request_key']??'');if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Reabra o formulario.');$description=trim((string)($input['description']??''));if(mb_strlen($description)>1000)throw new DomainException('Observacao deve ter ate 1000 caracteres.');$reason=$kind==='refund'?financeTeamReason((string)($input['reason']??'')):null;$refundTitle=$kind==='refund'?trim((string)($input['title']??'Devolucao de credito')):'';if($kind==='refund'&&($refundTitle===''||mb_strlen($refundTitle)>150))throw new DomainException('Informe a finalidade com ate 150 caracteres.');$fp=hash('sha256',json_encode([$kind,$owner,$payer,$amount,$date,$chargeId,$accountId,$actor,$method,$description,...($kind==='refund'?[$reason,$refundTitle]:[])]));
 $ownsTransaction=!$joinTransaction;if($joinTransaction&&(!$pdo->inTransaction()||$kind!=='use'))throw new LogicException('Uso de credito exige transacao externa.');
 $uploadedReceipt=null;if($ownsTransaction)financeTeamTransaction($pdo);
 try{
  $s=$pdo->prepare('SELECT id,fingerprint FROM finance_team_credit_movements WHERE request_key=?');$s->execute([$key]);$old=$s->fetch(PDO::FETCH_ASSOC);if($old){if(!hash_equals($old['fingerprint'],$fp))throw new DomainException('Envio ja utilizado.');if($ownsTransaction)$pdo->commit();return (int)$old['id'];}
  financeTeamParty($pdo,['team_party_kind'=>'player','team_player_id'=>$player]);
  if($request){$s=$pdo->prepare('SELECT status FROM finance_wallet_requests WHERE id=? FOR UPDATE');$s->execute([$request['id']]);if($s->fetchColumn()!=='pending')throw new DomainException('Solicitacao ja revisada.');}
  if($kind==='use'&&financeTeamChargeInReview($pdo,(int)($input['charge_id']??0)))throw new DomainException('Partida cancelada. Regularize a cobrança no financeiro.');
  if($kind!=='deposit'&&financeTeamCreditBalance($pdo,$player)<$amount)throw new DomainException('Credito insuficiente para esta operacao.');
  if($kind==='deposit' && $request===null){
   if(in_array($receiptFile['error']??null,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true))throw new DomainException('Comprovante deve ter ate 2 MB.');
   if(($receiptFile['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || empty($receiptFile['tmp_name']) || !is_uploaded_file($receiptFile['tmp_name']))throw new DomainException('Anexe o comprovante do recebimento para adicionar credito.');
   if(filesize($receiptFile['tmp_name'])>2*1024*1024)throw new DomainException('Comprovante deve ter ate 2 MB.');
   $extension=strtolower(pathinfo((string)($receiptFile['name']??''),PATHINFO_EXTENSION));
   $allowed=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf'];
   $mime=(new finfo(FILEINFO_MIME_TYPE))->file($receiptFile['tmp_name']);
   if(!isset($allowed[$extension])||$mime!==$allowed[$extension])throw new DomainException('Comprovante invalido. Use JPG, PNG, WebP ou PDF.');
   $uploadedReceipt=financeReceiptUpload($receiptFile,'team_credit');
   if(!$uploadedReceipt)throw new RuntimeException('Nao foi possivel salvar o comprovante.');
  }
  if($kind==='refund'){financeTeamAccountValid($pdo,$accountId);financeTeamAccountDate($pdo,$accountId,$date);if(financeTeamAccountBalance($pdo,$accountId)<$amount)throw new DomainException('Saldo insuficiente no caixa selecionado.');$uploadedReceipt=financeTeamRefundReceipt($receiptFile);}
  $entryId=null;$before=null;
  if($kind==='use'){$s=$pdo->prepare('SELECT id FROM finance_team_charges WHERE id=? FOR UPDATE');$s->execute([$chargeId]);$before=financeTeamChargeSnapshot($pdo,(int)$chargeId);if($before['status']!=='open'||$amount>financeTeamCents($before['remaining_amount']))throw new DomainException('Valor maior que a cobranca em aberto.');}
  else{$pdo->prepare("INSERT INTO finance_entries(category_id,type,title,description,amount,party_type,party_module,party_id,party_name,paid_at,status,source,payment_method,receipt_path,created_by_user_id,updated_by_user_id) VALUES(?,?,?,?,?,?,?,?,?,?,'paid',?,?,?,?,?)")->execute([$kind==='refund'?financeTeamRefundCategoryId($pdo,'credit'):financeTeamCreditCategoryId($pdo),$kind==='deposit'?'income':'expense',$kind==='deposit'?'Credito antecipado':$refundTitle,'Credito de '.$owner['party_name'].($description!==''?' · '.$description:''),financeTeamDecimal($amount),$payer['party_type'],$payer['party_module'],$payer['party_id'],$payer['party_name'],$date,$kind==='deposit'?'team_credit_deposit':'team_credit_refund',$method?:null,$uploadedReceipt??$request['receipt_path']??null,$actor,$actor]);$entryId=(int)$pdo->lastInsertId();financeTeamAudit($pdo,$entryId,'created',$actor,null,$reason,$accountId);}
  $pdo->prepare('INSERT INTO finance_team_credit_movements(player_id,player_name,kind,amount,entry_id,charge_id,movement_date,actor_user_id,request_key,fingerprint) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$player,$owner['party_name'],$kind,financeTeamDecimal($amount),$entryId,$chargeId,$date,$actor,$key,$fp]);$id=(int)$pdo->lastInsertId();financeTeamCreditAudit($pdo,$id,'created',$actor,$reason??($description?:null));
  if($before)financeTeamChargeAudit($pdo,(int)$chargeId,'credit_applied',$actor,$before);
  if($request)$pdo->prepare("UPDATE finance_wallet_requests SET status='approved',reviewed_by_user_id=?,reviewed_at=NOW(),notes=COALESCE(?,notes) WHERE id=?")->execute([$actor,$description!==''?$description:null,$request['id']]);
  if($ownsTransaction)$pdo->commit();return $id;
 }catch(Throwable $e){if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();if($uploadedReceipt!==null){$file=STORAGE_PATH.'/uploads/finance_receipts/'.basename($uploadedReceipt);if(is_file($file))unlink($file);}throw $e;}
}
function financeTeamCreditCancelUse(PDO $pdo,int $id,string $reason,int $actor):void{if($actor<=0)throw new DomainException('Responsavel invalido.');$reason=financeTeamReason($reason);financeTeamTransaction($pdo);try{$s=$pdo->prepare('SELECT * FROM finance_team_credit_movements WHERE id=?');$s->execute([$id]);$row=$s->fetch(PDO::FETCH_ASSOC);if(!$row||$row['kind']!=='use')throw new DomainException('Quitacao nao encontrada.');if($row['status']==='active'){$before=financeTeamChargeSnapshot($pdo,(int)$row['charge_id']);$pdo->prepare("UPDATE finance_team_credit_movements SET status='canceled' WHERE id=?")->execute([$id]);financeTeamCreditAudit($pdo,$id,'canceled',$actor,$reason);financeTeamChargeAudit($pdo,(int)$row['charge_id'],'credit_canceled',$actor,$before,null,$reason);}$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}}

/** Immediate payment from a player's existing credit, without another cash entry. */
function financeTeamCreditCheckout(PDO $pdo,array $input,int $actor):int{
 if($actor<=0||($input['type']??'')!=='income'||($input['team_party_kind']??'')!=='player')throw new DomainException('Credito so pode pagar o time por um jogador cadastrado.');
 if(($input['status']??'')!=='paid')throw new DomainException('O pagamento com credito deve ser confirmado como pago.');
 $party=financeTeamParty($pdo,$input);
 $amount=financeTeamCents((string)($input['amount']??''));if($amount<=0)throw new DomainException('Informe um valor positivo.');
 $title=trim((string)($input['title']??''));if($title===''||mb_strlen($title)>150)throw new DomainException('Informe a finalidade com ate 150 caracteres.');
 $date=(string)($input['paid_at']??'');if(!financeTeamDate($date))throw new DomainException('Informe a data do pagamento.');
 $key=(string)($input['request_key']??'');if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Reabra o formulario antes de pagar com credito.');
 $categoryId=null;
 if(!empty($input['category_id'])){
  $query=$pdo->prepare('SELECT id,type,status,form_model FROM finance_categories WHERE id=?');$query->execute([(int)$input['category_id']]);$category=$query->fetch(PDO::FETCH_ASSOC);
  financeTeamValidateCategoryDirection($category,'income');
  if(financeAdvancedCategoriesEnabled()&&financeNormalizeFormModel((string)$category['form_model'])!=='simple')throw new DomainException('Use credito em um pagamento simples, sem parcelas ou recorrencia.');
  $categoryId=(int)$category['id'];
 }
 financeTeamTransaction($pdo);
 try{
  $chargeId=financeTeamChargeWrite($pdo,$party,$title,$amount,$categoryId,$date,$actor,hash('sha256','entry-credit-charge:'.$key));
  financeTeamCreditRecord($pdo,['kind'=>'use','credit_player_id'=>$party['party_id'],'amount'=>financeTeamDecimal($amount),'paid_at'=>$date,'charge_id'=>$chargeId,'request_key'=>hash('sha256','entry-credit-use:'.$key),'description'=>(string)($input['description']??'')],$actor,null,[],true);
  $pdo->commit();return $chargeId;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
