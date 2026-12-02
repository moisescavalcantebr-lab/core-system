<?php
declare(strict_types=1);
function financeTeamRefundKind(PDO $pdo,int $categoryId):?string{
 if($categoryId<=0)return null;$q=$pdo->prepare('SELECT template_key FROM finance_categories WHERE id=?');$q->execute([$categoryId]);
 return ['team_refund_credit'=>'credit','team_refund_payment'=>'payment'][$q->fetchColumn()]??null;
}
function financeTeamRefundCategoryId(PDO $pdo,string $kind):int{
 $q=$pdo->prepare("SELECT id FROM finance_categories WHERE template_key=? AND type='expense' AND status='active' ORDER BY id LIMIT 1");$q->execute(['team_refund_'.$kind]);$id=(int)$q->fetchColumn();
 if(!$id)throw new DomainException('Categoria de devolucao indisponivel. Confira as categorias do time.');return $id;
}
function financeTeamPaymentRefunded(PDO $pdo,int $id):int{
 $q=$pdo->prepare("SELECT COALESCE(SUM(r.amount),0) FROM finance_team_payment_refunds r JOIN finance_entries e ON e.id=r.refund_entry_id WHERE r.original_entry_id=? AND e.status='paid'");$q->execute([$id]);return financeTeamSignedCents((string)$q->fetchColumn());
}
function financeTeamRefundablePayments(PDO $pdo):array{
 return $pdo->query("SELECT e.id,e.title,e.party_id,e.party_name,e.paid_at,e.amount-COALESCE((SELECT SUM(r.amount) FROM finance_team_payment_refunds r JOIN finance_entries x ON x.id=r.refund_entry_id WHERE r.original_entry_id=e.id AND x.status='paid'),0) AS remaining FROM finance_entries e WHERE e.type='income' AND e.status='paid' AND e.party_module='jogadores' AND e.source IN ('manual','installment','recurring','team_payment') AND EXISTS(SELECT 1 FROM finance_team_history h WHERE h.entry_id=e.id) AND NOT EXISTS(SELECT 1 FROM finance_team_credit_movements v WHERE v.entry_id=e.id AND v.kind='deposit' AND v.status='active') HAVING remaining>0 ORDER BY e.id DESC")->fetchAll(PDO::FETCH_ASSOC);
}
/** Optional refund attachment uses the same 2 MB limit as received credits. */
function financeTeamRefundReceipt(array $file):?string{
 $error=$file['error']??UPLOAD_ERR_NO_FILE;if($error===UPLOAD_ERR_NO_FILE)return null;
 if(in_array($error,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true))throw new DomainException('Comprovante deve ter ate 2 MB.');
 if($error!==UPLOAD_ERR_OK||empty($file['tmp_name'])||!is_uploaded_file($file['tmp_name']))throw new DomainException('Nao foi possivel receber o comprovante.');
 if(filesize($file['tmp_name'])>2*1024*1024)throw new DomainException('Comprovante deve ter ate 2 MB.');
 $extension=strtolower(pathinfo((string)($file['name']??''),PATHINFO_EXTENSION));$types=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf'];
 if(!isset($types[$extension])||(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])!==$types[$extension])throw new DomainException('Comprovante invalido. Use JPG, PNG, WebP ou PDF.');
 return financeReceiptUpload($file,'team_refund');
}
function financeTeamRefundRecord(PDO $pdo,array $input,int $actor,array $file=[]):int{
 financeTeamValidate($input);
 if($actor<=0||($input['type']??'')!=='expense'||($input['status']??'')!=='paid'||($input['team_party_kind']??'')!=='player')throw new DomainException('Devolucao exige saida paga para um jogador cadastrado.');
 $kind=financeTeamRefundKind($pdo,(int)($input['category_id']??0));if(!$kind)throw new DomainException('Selecione o tipo de devolucao.');
 $categoryId=financeTeamRefundCategoryId($pdo,$kind);if($categoryId!==(int)$input['category_id'])throw new DomainException('Categoria de devolucao invalida.');
 $reason=financeTeamReason((string)($input['refund_reason']??''));$party=financeTeamParty($pdo,$input);
 $amount=financeTeamCents((string)$input['amount']);$date=(string)$input['paid_at'];$account=(int)($input['account_id']??0);$method=(string)($input['payment_method']??'');
 if($method!==''&&!array_key_exists($method,financePaymentMethodOptions()))throw new DomainException('Forma de pagamento invalida para devolucao.');
 $key=(string)($input['request_key']??'');if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Reabra o formulario antes de devolver.');
 $description=trim((string)($input['description']??''));if(mb_strlen($description)>1000)throw new DomainException('Descricao deve ter ate 1000 caracteres.');
 $originalId=(int)($input['refund_original_id']??0);$fingerprint=hash('sha256',json_encode([$actor,$kind,$party,$amount,$date,$account,$method,$reason,$input['title'],$description,$originalId],JSON_THROW_ON_ERROR));
 if($kind==='credit'){
  $movement=financeTeamCreditRecord($pdo,['kind'=>'refund','credit_player_id'=>$party['party_id'],'amount'=>financeTeamDecimal($amount),'paid_at'=>$date,'account_id'=>$account,'payment_method'=>$method,'reason'=>$reason,'title'=>$input['title'],'description'=>$description,'request_key'=>hash('sha256','refund-credit:'.$key)],$actor,null,$file);
  $q=$pdo->prepare('SELECT entry_id FROM finance_team_credit_movements WHERE id=?');$q->execute([$movement]);return (int)$q->fetchColumn();
 }
 $receipt=null;financeTeamTransaction($pdo);
 try{
  $q=$pdo->prepare('SELECT * FROM finance_team_payment_refunds WHERE request_key=?');$q->execute([$key]);$old=$q->fetch(PDO::FETCH_ASSOC);
  if($old){if(!hash_equals($old['fingerprint'],$fingerprint))throw new DomainException('Este envio ja foi utilizado.');$pdo->commit();return (int)$old['refund_entry_id'];}
  $q=$pdo->prepare('SELECT * FROM finance_entries WHERE id=? FOR UPDATE');$q->execute([$originalId]);$original=$q->fetch(PDO::FETCH_ASSOC);
  if(!$original||$original['type']!=='income'||$original['status']!=='paid'||$original['party_module']!=='jogadores'||(int)$original['party_id']!==(int)$party['party_id']||!in_array($original['source'],['manual','installment','recurring','team_payment'],true)||!financeTeamTracked($pdo,$originalId))throw new DomainException('Selecione um pagamento recebido desse jogador, sem ser deposito de credito.');
  $q=$pdo->prepare("SELECT 1 FROM finance_team_credit_movements WHERE entry_id=? AND kind='deposit' AND status='active'");$q->execute([$originalId]);if($q->fetchColumn())throw new DomainException('Este valor já está no crédito do jogador. Use o fluxo de saque para devolver por Pix.');
  $refunded=financeTeamPaymentRefunded($pdo,$originalId);
  if($amount>financeTeamCents($original['amount'])-$refunded)throw new DomainException('Valor ultrapassa o saldo disponivel para devolver desse pagamento.');
  if($date<$original['paid_at'])throw new DomainException('Devolucao nao pode ser anterior ao recebimento.');
  financeTeamAccountValid($pdo,$account);financeTeamAccountDate($pdo,$account,$date);
  if(financeTeamAccountBalance($pdo,$account)<$amount)throw new DomainException('Saldo insuficiente no caixa selecionado.');
  $receipt=financeTeamRefundReceipt($file);
  $pdo->prepare("INSERT INTO finance_entries(category_id,type,title,description,amount,party_type,party_module,party_id,party_name,paid_at,status,source,payment_method,receipt_path,created_by_user_id,updated_by_user_id) VALUES(?,'expense',?,?,?,?,?,?,?,?,'paid','team_payment_refund',?,?,?,?)")->execute([$categoryId,$input['title'],$description?:null,financeTeamDecimal($amount),$party['party_type'],$party['party_module'],$party['party_id'],$original['party_name'],$date,$method?:null,$receipt,$actor,$actor]);$id=(int)$pdo->lastInsertId();
  $pdo->prepare('INSERT INTO finance_team_payment_refunds(original_entry_id,refund_entry_id,amount,reason,actor_user_id,request_key,fingerprint) VALUES(?,?,?,?,?,?,?)')->execute([$originalId,$id,financeTeamDecimal($amount),$reason,$actor,$key,$fingerprint]);
  financeTeamAudit($pdo,$id,'created',$actor,null,$reason,$account);
  $original['_refunded_amount']=financeTeamDecimal($refunded);financeTeamAudit($pdo,$originalId,'refunded',$actor,$original,$reason,financeTeamEntryAccount($pdo,$originalId));
  $pdo->commit();return $id;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($receipt!==null){$path=STORAGE_PATH.'/uploads/finance_receipts/'.basename($receipt);if(is_file($path))unlink($path);}throw $e;}
}
