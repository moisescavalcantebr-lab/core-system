<?php
declare(strict_types=1);
function financeTeamPlayerIdentity(PDO $pdo,int $player,int $actor):void{
 if(!function_exists('footballPlanIsFree')||footballPlanIsFree())throw new DomainException('Financeiro do jogador indisponível.');
 $q=$pdo->prepare("SELECT p.id FROM players p JOIN project_users u ON u.id=p.user_id WHERE p.id=? AND p.user_id=? AND p.status='active' AND u.status='active' AND u.role IN ('PLAYER','FINANCE') AND u.must_change_password=0 AND (SELECT COUNT(*) FROM players p2 WHERE p2.user_id=u.id)=1 FOR UPDATE");$q->execute([$player,$actor]);if(!$q->fetchColumn())throw new DomainException('Acesso indisponível.');
}
function financeTeamPlayerPayPending(PDO $pdo,int $chargeId,int $player,int $actor,array $input):int{
 if(($input['confirm_credit']??'')!=='1')throw new DomainException('Confirme o uso do crédito.');
 financeTeamTransaction($pdo);
 try{
  financeTeamPlayerIdentity($pdo,$player,$actor);
  $q=$pdo->prepare("SELECT id FROM finance_team_charges WHERE id=? AND beneficiary_player_id=? AND status='open' FOR UPDATE");$q->execute([$chargeId,$player]);if(!$q->fetchColumn())throw new DomainException('Pendência indisponível para este jogador.');
  $q=$pdo->prepare("SELECT 1 FROM finance_team_activity_links l JOIN matches m ON m.id=l.match_id WHERE l.target_kind='charge' AND l.target_id=? AND m.status='canceled' LIMIT 1");$q->execute([$chargeId]);if($q->fetchColumn())throw new DomainException('A partida foi cancelada. Solicite ao admin a revisão desta cobrança.');
  $charge=financeTeamChargeSnapshot($pdo,$chargeId);$amount=financeTeamCents((string)($input['amount']??''));if($amount<=0)throw new DomainException('Adicione créditos antes de pagar a pendência.');
  $key=(string)($input['request_key']??'');if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Reabra o financeiro antes de pagar.');
  $q=$pdo->prepare('SELECT id FROM finance_team_credit_movements WHERE request_key=?');$q->execute([$key]);$old=$q->fetchColumn();
  if(!$old&&$amount!==min(max(0,financeTeamCreditBalance($pdo,$player)),financeTeamCents($charge['remaining_amount'])))throw new DomainException('Seu crédito ou a pendência mudou. Atualize o financeiro para confirmar o valor correto.');
  $id=financeTeamCreditRecord($pdo,['kind'=>'use','credit_player_id'=>$player,'charge_id'=>$chargeId,'amount'=>financeTeamDecimal($amount),'paid_at'=>date('Y-m-d'),'request_key'=>$key,'description'=>'Pagamento da pendência #'.$chargeId.' pelo jogador'],$actor,null,[],true);
  financeTeamPlayerPaymentConfirm($pdo,$charge,$player,$actor);$pdo->commit();return $id;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function financeTeamPlayerRequestCredit(PDO $pdo,int $actor,array $input,array $file):int{
 $amount=financeTeamCents((string)($input['amount']??''));$key=(string)($input['request_key']??'');if($amount<=0||!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Informe o valor e reabra o formulário antes de enviar.');
 $extension=strtolower(pathinfo((string)($file['name']??''),PATHINFO_EXTENSION));$types=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf'];
 if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||empty($file['tmp_name'])||!is_uploaded_file($file['tmp_name']))throw new DomainException('Envie o comprovante do depósito.');
 if(filesize($file['tmp_name'])>2*1024*1024||!isset($types[$extension])||(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])!==$types[$extension])throw new DomainException('Comprovante inválido. Use JPG, PNG, WebP ou PDF de até 2 MB.');
 $digest=hash_file('sha256',$file['tmp_name']);$fingerprint=hash('sha256',json_encode([$actor,$amount,$digest]));$receipt=null;$kept=false;
 try{
  $receipt=financeReceiptUpload($file,'wallet_request');if(!$receipt)throw new DomainException('Envie o comprovante.');
  financeTeamTransaction($pdo);$q=$pdo->prepare('SELECT id FROM players WHERE user_id=? ORDER BY id LIMIT 2');$q->execute([$actor]);$players=$q->fetchAll(PDO::FETCH_COLUMN);if(count($players)!==1)throw new DomainException('Acesso precisa estar vinculado a um único jogador.');financeTeamPlayerIdentity($pdo,(int)$players[0],$actor);
  $q=$pdo->prepare('SELECT request_id,fingerprint FROM finance_team_credit_request_keys WHERE request_key=?');$q->execute([$key]);$old=$q->fetch(PDO::FETCH_ASSOC);
  if($old){if(!hash_equals($old['fingerprint'],$fingerprint))throw new DomainException('Este envio já foi utilizado. Reabra o formulário.');$pdo->commit();return (int)$old['request_id'];}
  $q=$pdo->prepare("SELECT k.request_id,r.amount FROM finance_team_credit_request_keys k JOIN finance_wallet_requests r ON r.id=k.request_id WHERE k.user_id=? AND k.receipt_hash=? AND r.status IN ('pending','approved') ORDER BY k.created_at DESC LIMIT 1");$q->execute([$actor,$digest]);$same=$q->fetch(PDO::FETCH_ASSOC);
  if($same){if(financeTeamCents($same['amount'])!==$amount)throw new DomainException('Este comprovante já foi enviado com outro valor. Consulte o admin.');$pdo->prepare('INSERT INTO finance_team_credit_request_keys(request_key,user_id,request_id,receipt_hash,fingerprint) VALUES(?,?,?,?,?)')->execute([$key,$actor,$same['request_id'],$digest,$fingerprint]);$pdo->commit();return (int)$same['request_id'];}
  $pdo->prepare("INSERT INTO finance_wallet_requests(user_id,amount,receipt_path,status) VALUES(?,?,?,'pending')")->execute([$actor,financeTeamDecimal($amount),$receipt]);$id=(int)$pdo->lastInsertId();
  $pdo->prepare('INSERT INTO finance_team_credit_request_keys(request_key,user_id,request_id,receipt_hash,fingerprint) VALUES(?,?,?,?,?)')->execute([$key,$actor,$id,$digest,$fingerprint]);$pdo->commit();$kept=true;return $id;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 finally{if($receipt&&!$kept){$path=STORAGE_PATH.'/uploads/finance_receipts/'.basename($receipt);if(is_file($path))unlink($path);}}
}
