<?php
declare(strict_types=1);
function financeTeamWithdrawalAdmin(array $user):bool{return in_array($user['role']??'',['ADMIN','FINANCE'],true);}
function financeTeamWithdrawalPlayer(PDO $pdo,array $user):int{
 $q=$pdo->prepare('SELECT id FROM players WHERE user_id=? ORDER BY id LIMIT 2');$q->execute([(int)$user['id']]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
 if(count($ids)!==1)throw new DomainException('Seu acesso precisa estar vinculado a um unico jogador.');return (int)$ids[0];
}
function financeTeamWithdrawalVisible(PDO $pdo,array $user,array $request):bool{return financeTeamWithdrawalAdmin($user)||financeTeamWithdrawalPlayer($pdo,$user)===(int)$request['player_id'];}
function financeTeamWithdrawalLabel(string $status):string{return ['pending'=>'Em analise','approved'=>'Aprovado · aguardando pagamento','paid'=>'Pago','rejected'=>'Recusado','canceled'=>'Cancelado'][$status]??$status;}
function financeTeamWithdrawalCategory(PDO $pdo):int{
 $id=(int)$pdo->query("SELECT id FROM finance_categories WHERE template_key='team_credit_withdrawal' AND status='active' AND type='expense' ORDER BY id LIMIT 1")->fetchColumn();if(!$id)throw new DomainException('Categoria de saque indisponivel.');return $id;
}
function financeTeamIsWithdrawalCategory(PDO $pdo,int $id):bool{$q=$pdo->prepare('SELECT template_key FROM finance_categories WHERE id=?');$q->execute([$id]);return $q->fetchColumn()==='team_credit_withdrawal';}
function financeTeamWithdrawalAudit(PDO $pdo,int $id,string $action,int $actor,string $reason):void{
 if(!$pdo->inTransaction())throw new LogicException('Transacao obrigatoria.');$q=$pdo->prepare('SELECT * FROM finance_team_withdrawals WHERE id=?');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
 $row['available_credit']=financeTeamCreditBalance($pdo,(int)$row['player_id']);$row['held_credit']=financeTeamCreditHeld($pdo,(int)$row['player_id']);
 $pdo->prepare('INSERT INTO finance_team_withdrawal_history(withdrawal_id,action,actor_user_id,reason,snapshot_json) VALUES(?,?,?,?,?)')->execute([$id,$action,$actor,$reason,json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
}
/** Stored behind Apache access denial and served only through the authorized receipt route. */
function financeTeamWithdrawalReceipt(array $file):string{
 $error=$file['error']??UPLOAD_ERR_NO_FILE;
 if(in_array($error,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true))throw new DomainException('Comprovante deve ter ate 2 MB.');
 if($error!==UPLOAD_ERR_OK||empty($file['tmp_name'])||!is_uploaded_file($file['tmp_name']))throw new DomainException('Anexe o comprovante do Pix para confirmar o pagamento.');
 if(filesize($file['tmp_name'])>2*1024*1024)throw new DomainException('Comprovante deve ter ate 2 MB.');
 $extension=strtolower(pathinfo((string)($file['name']??''),PATHINFO_EXTENSION));$types=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf'];
 if(!isset($types[$extension])||(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])!==$types[$extension])throw new DomainException('Comprovante invalido. Use JPG, PNG, WebP ou PDF.');
 $dir=STORAGE_PATH.'/private/finance_withdrawals';if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Pasta privada indisponivel.');
 if(file_put_contents($dir.'/.htaccess',"Require all denied\n")===false)throw new RuntimeException('Protecao do comprovante indisponivel.');
 $name=bin2hex(random_bytes(16)).'.'.$extension;if(!move_uploaded_file($file['tmp_name'],$dir.'/'.$name))throw new RuntimeException('Falha ao guardar comprovante.');return $name;
}
function financeTeamWithdrawalDebt(PDO $pdo,int $player):int{return financeTeamCents(financeTeamOutstanding($pdo,$player));}
function financeTeamWithdrawalRequireClear(PDO $pdo,int $player):void{
 if(financeTeamWithdrawalDebt($pdo,$player)>0)throw new DomainException('Saque bloqueado: quite as pendências do jogador antes de solicitar, aprovar ou pagar um saque.');
}
function financeTeamWithdrawalAction(PDO $pdo,array $input,array $user,array $file=[]):int{
 $actor=(int)($user['id']??0);if($actor<=0||($user['status']??'')!=='active')throw new DomainException('Acesso negado.');$admin=financeTeamWithdrawalAdmin($user);$action=(string)($input['action']??'request');
 $receipt=null;financeTeamTransaction($pdo);
 try{
  if($action==='request'){
   $player=$admin?(int)($input['player_id']??0):financeTeamWithdrawalPlayer($pdo,$user);$party=financeTeamParty($pdo,['team_party_kind'=>'player','team_player_id'=>$player]);
   $amount=financeTeamCents((string)($input['amount']??''));if($amount<=0)throw new DomainException('Informe um valor positivo.');
   $pix=trim((string)($input['pix_key']??''));$holder=trim((string)($input['pix_holder']??''));if($pix===''||mb_strlen($pix)>255||$holder===''||mb_strlen($holder)>150)throw new DomainException('Informe a chave Pix e o nome do titular.');
   $reason=financeTeamReason((string)($input['reason']??''));$key=(string)($input['request_key']??'');if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Reabra o formulario.');
   $fp=hash('sha256',json_encode([$actor,$player,$amount,$pix,$holder,$reason],JSON_THROW_ON_ERROR));$q=$pdo->prepare('SELECT id,fingerprint FROM finance_team_withdrawals WHERE request_key=?');$q->execute([$key]);$old=$q->fetch(PDO::FETCH_ASSOC);if($old){if(!hash_equals($old['fingerprint'],$fp))throw new DomainException('Envio ja utilizado.');$pdo->commit();return (int)$old['id'];}
   financeTeamWithdrawalRequireClear($pdo,$player);
   if(financeTeamCreditBalance($pdo,$player)<$amount)throw new DomainException('Credito disponivel insuficiente para solicitar o saque.');
   $pdo->prepare('INSERT INTO finance_team_withdrawals(player_id,player_name,amount,pix_key,pix_holder,reason,requested_by_user_id,requested_via,request_key,fingerprint) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$player,$party['party_name'],financeTeamDecimal($amount),$pix,$holder,$reason,$actor,$admin?'admin':'player',$key,$fp]);$id=(int)$pdo->lastInsertId();financeTeamWithdrawalAudit($pdo,$id,'requested',$actor,$reason);
  }else{
   $id=(int)($input['id']??0);$q=$pdo->prepare('SELECT * FROM finance_team_withdrawals WHERE id=? FOR UPDATE');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
   if(!$row||!financeTeamWithdrawalVisible($pdo,$user,$row))throw new DomainException('Solicitacao nao encontrada.');
   if(!$admin&&($action!=='cancel'||$row['status']!=='pending'))throw new DomainException('Somente a administracao pode analisar ou pagar saques.');
   if($action==='pay'){
    if($row['status']==='paid'){$pdo->commit();return $id;}
    financeTeamWithdrawalRequireClear($pdo,(int)$row['player_id']);
    if($row['status']!=='approved')throw new DomainException('Aprove a solicitacao antes de registrar o pagamento.');
    $amount=financeTeamCents($row['amount']);$date=(string)($input['paid_at']??'');if(!financeTeamDate($date))throw new DomainException('Informe a data efetiva do Pix.');
    $account=(int)($input['account_id']??0);financeTeamAccountValid($pdo,$account);financeTeamAccountDate($pdo,$account,$date);
    if(financeTeamAccountBalance($pdo,$account)<$amount)throw new DomainException('Saldo insuficiente no caixa.');
    if(financeTeamCreditGrossBalance($pdo,(int)$row['player_id'])<financeTeamCreditHeld($pdo,(int)$row['player_id']))throw new DomainException('Saldo reservado inconsistente. Confira o jogador antes de pagar.');
    $category=financeTeamWithdrawalCategory($pdo);$receipt=financeTeamWithdrawalReceipt($file);$reason='Pagamento de saque por Pix: '.$row['reason'];
    $pdo->prepare("INSERT INTO finance_entries(category_id,type,title,description,amount,party_type,party_module,party_id,party_name,paid_at,status,source,payment_method,created_by_user_id,updated_by_user_id) VALUES(?,'expense','Saque de credito',?,?, 'member','jogadores',?, ?,?,'paid','team_credit_withdrawal','pix',?,?)")->execute([$category,'Solicitacao de saque #'.$id,$row['amount'],$row['player_id'],$row['player_name'],$date,$actor,$actor]);$entryId=(int)$pdo->lastInsertId();financeTeamAudit($pdo,$entryId,'created',$actor,null,mb_substr($reason,0,500),$account);
    $pdo->prepare("INSERT INTO finance_team_credit_movements(player_id,player_name,kind,amount,entry_id,movement_date,actor_user_id,request_key,fingerprint) VALUES(?,?,'refund',?,?,?,?,?,?)")->execute([$row['player_id'],$row['player_name'],$row['amount'],$entryId,$date,$actor,hash('sha256','withdrawal:'.$id),hash('sha256','withdrawal:'.$id.':'.$amount)]);$movement=(int)$pdo->lastInsertId();financeTeamCreditAudit($pdo,$movement,'created',$actor,mb_substr($reason,0,500));
    $pdo->prepare("UPDATE finance_team_withdrawals SET status='paid',paid_by_user_id=?,paid_date=?,receipt_path=?,entry_id=?,credit_movement_id=? WHERE id=?")->execute([$actor,$date,$receipt,$entryId,$movement,$id]);financeTeamWithdrawalAudit($pdo,$id,'paid',$actor,mb_substr($reason,0,500));
   }elseif(in_array($action,['approve','reject','cancel'],true)){
    $reason=financeTeamReason((string)($input['reason']??''));$target=['approve'=>'approved','reject'=>'rejected','cancel'=>'canceled'][$action];
    if($action==='approve')financeTeamWithdrawalRequireClear($pdo,(int)$row['player_id']);
    if($row['status']===$target){$pdo->commit();return $id;}
    if(!in_array($row['status'],['pending','approved'],true))throw new DomainException('Solicitacao encerrada. Saque pago exige conferencia administrativa; nao pode ser cancelado como registro comum.');
    $pdo->prepare('UPDATE finance_team_withdrawals SET status=?,reviewed_by_user_id=? WHERE id=?')->execute([$target,$actor,$id]);financeTeamWithdrawalAudit($pdo,$id,$target,$actor,$reason);
   }else throw new DomainException('Acao invalida.');
  }
  $pdo->commit();return $id;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($receipt!==null&&is_file(STORAGE_PATH.'/private/finance_withdrawals/'.$receipt))unlink(STORAGE_PATH.'/private/finance_withdrawals/'.$receipt);throw $e;}
}
