<?php
declare(strict_types=1);

function financeTeamMatchCategory(PDO $pdo,int $id):bool
{
 $q=$pdo->prepare('SELECT name FROM finance_categories WHERE id=?');$q->execute([$id]);
 return in_array(mb_strtolower(trim((string)$q->fetchColumn())),['contribuição para partida','contribuicao para partida'],true);
}
function financeTeamMatchChoices(PDO $pdo):array
{
 $q=$pdo->query("SHOW TABLES LIKE 'matches'");if(!$q->fetchColumn())return [];
 return $pdo->query("SELECT id,participant_a,participant_b,match_date,venue FROM matches WHERE status IN ('scheduled','live','review','finished') ORDER BY status='scheduled' DESC,match_date IS NULL,match_date DESC,id DESC")->fetchAll(PDO::FETCH_ASSOC);
}
function financeTeamMatchLabel(array $match):string
{
 return mb_substr($match['participant_a'].' x '.($match['participant_b']?:'Adversario').' · '.($match['match_date']?:'Data a definir'),0,500);
}
function financeTeamMatchInput(PDO $pdo,array $input):array
{
 $phone=trim((string)($input['receipt_whatsapp']??''));$digits=preg_replace('/\D/','',$phone);
 if($phone!==''&&(strlen($digits)<10||strlen($digits)>15))throw new DomainException('Informe um WhatsApp valido com DDD e, se necessario, codigo do pais.');
 $id=filter_var($input['match_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $required=financeTeamMatchCategory($pdo,(int)($input['category_id']??0));
 if(!$required){if(!empty($input['match_id']))throw new DomainException('Vincule a partida pela categoria Contribuicao para partida.');return ['match_id'=>null,'match_label'=>null,'receipt_whatsapp'=>$phone];}
 if(!$id)throw new DomainException('Selecione a partida para esta contribuicao.');
 $q=$pdo->query("SHOW TABLES LIKE 'matches'");if(!$q->fetchColumn())throw new DomainException('Partidas nao disponiveis neste projeto.');
 $q=$pdo->prepare("SELECT id,participant_a,participant_b,match_date FROM matches WHERE id=? AND status IN ('scheduled','live','review','finished')".($pdo->inTransaction()?' FOR UPDATE':''));$q->execute([$id]);$m=$q->fetch(PDO::FETCH_ASSOC);
 if(!$m)throw new DomainException('Selecione uma partida deste projeto.');
 return ['match_id'=>(int)$id,'match_label'=>financeTeamMatchLabel($m),'receipt_whatsapp'=>$phone];
}
function financeTeamActivity(PDO $pdo,string $kind,int $id):array
{
 $q=$pdo->prepare('SELECT * FROM finance_team_activity_links WHERE target_kind=? AND target_id=?');$q->execute([$kind,$id]);$result=$q->fetch(PDO::FETCH_ASSOC)?:[];
 if(!$result&&$kind==='entry'&&$pdo->query("SHOW TABLES LIKE 'finance_team_match_deposits'")->fetchColumn()){
  $q=$pdo->prepare("SELECT l.* FROM finance_team_match_deposits d JOIN finance_team_activity_links l ON l.target_kind='charge' AND l.target_id=d.charge_id WHERE d.entry_id=?");$q->execute([$id]);$result=$q->fetch(PDO::FETCH_ASSOC)?:[];
 }
 if($result&&empty($result['match_id'])&&$pdo->query("SHOW TABLES LIKE 'finance_team_activity_archives'")->fetchColumn()){
  $q=$pdo->prepare('SELECT original_match_id,original_competition_id,competition_name,match_status,deleted_at FROM finance_team_activity_archives WHERE target_kind=? AND target_id=? ORDER BY deleted_at DESC LIMIT 1');$q->execute([$result['target_kind'],$result['target_id']]);if($archive=$q->fetch(PDO::FETCH_ASSOC))$result['archived_origin']=$archive;
 }
 return $result;
}
function financeTeamActivitySave(PDO $pdo,string $kind,int $id,array $context):void
{
 if(!$pdo->inTransaction())throw new LogicException('Vinculo exige transacao.');
 $before=financeTeamActivity($pdo,$kind,$id);
 if($before){foreach(['match_id','match_label','receipt_whatsapp'] as $key)if((string)($before[$key]??'')!==(string)($context[$key]??''))throw new DomainException('O contexto deste envio mudou. Reabra o formulario.');return;}
 if(empty($context['match_id'])&&empty($context['receipt_whatsapp']))return;
 $pdo->prepare('INSERT INTO finance_team_activity_links(target_kind,target_id,match_id,match_label,receipt_whatsapp) VALUES(?,?,?,?,?)')->execute([$kind,$id,$context['match_id'],$context['match_label'],$context['receipt_whatsapp']]);
}
/** Project financial mutex must already be held; never silently create a second obligation. */
function financeTeamMatchGuard(PDO $pdo,int $matchId,int $playerId,int $exceptCharge=0,int $exceptEntry=0):array
{
 $q=$pdo->prepare("SELECT c.id FROM finance_team_charges c JOIN finance_team_activity_links l ON l.target_kind='charge' AND l.target_id=c.id WHERE l.match_id=? AND c.beneficiary_player_id=? AND c.status<>'canceled' AND c.id<>? ORDER BY c.id");$q->execute([$matchId,$playerId,$exceptCharge]);$charges=$q->fetchAll(PDO::FETCH_COLUMN);
 $q=$pdo->prepare("SELECT e.id FROM finance_entries e JOIN finance_team_activity_links l ON l.target_kind='entry' AND l.target_id=e.id WHERE l.match_id=? AND e.party_module='jogadores' AND e.party_id=? AND e.status<>'canceled' AND e.id<>? AND NOT EXISTS(SELECT 1 FROM finance_team_charge_payments p WHERE p.entry_id=e.id)");$q->execute([$matchId,$playerId,$exceptEntry]);
 if($entry=(int)$q->fetchColumn())throw new DomainException('Ja existe lancamento #'.$entry.' deste jogador para a partida. Confira o historico.');
 return $charges;
}
function financeTeamMatchAttachEntries(PDO $pdo,array $ids,array $input,int $actor):void
{
 if(!financeTeamMatchCategory($pdo,(int)($input['category_id']??0))&&empty($input['match_id']))return;
 $context=financeTeamMatchInput($pdo,$input);
 if(count($ids)!==1)throw new DomainException('Contribuicao para partida usa um lancamento simples.');
 $id=(int)$ids[0];$q=$pdo->prepare('SELECT * FROM finance_entries WHERE id=?');$q->execute([$id]);$entry=$q->fetch(PDO::FETCH_ASSOC);
 if($entry['type']!=='income'||$entry['party_module']!=='jogadores')throw new DomainException('Selecione uma entrada e identifique o jogador da contribuicao.');
 $charges=financeTeamMatchGuard($pdo,(int)$context['match_id'],(int)$entry['party_id'],0,$id);
 if(count($charges)>1)throw new DomainException('Existem varias cobrancas para esta partida. Abra a cobranca correta para receber.');
 if($charges){
  $chargeId=(int)$charges[0];$charge=financeTeamChargeSnapshot($pdo,$chargeId);
  if($entry['status']!=='paid')throw new DomainException('Ja existe cobranca #'.$chargeId.' para este jogador. Acompanhe o pendente nela.');
  if(financeTeamCents($entry['amount'])>financeTeamCents($charge['remaining_amount']))throw new DomainException('O valor ultrapassa o restante da cobranca #'.$chargeId.'.');
  $key=(string)($input['request_key']??'');if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Reabra o formulario de recebimento.');
  $pdo->prepare('INSERT INTO finance_team_charge_payments(charge_id,entry_id,request_key,request_fingerprint) VALUES(?,?,?,?)')->execute([$chargeId,$id,$key,hash('sha256',json_encode([$id,$chargeId,$actor]))]);
  $pdo->prepare("UPDATE finance_entries SET source='team_payment' WHERE id=?")->execute([$id]);
  financeTeamChargeAudit($pdo,$chargeId,'payment_recorded',$actor,$charge,$id);
 }
 financeTeamActivitySave($pdo,'entry',$id,$context);
}
function financeTeamProofReceive(PDO $pdo,int $chargeId,array $input,int $actor,?string $receipt):int
{
 $note=trim((string)($input['proof_note']??''));if($note===''||mb_strlen($note)>500)throw new DomainException('Informe de onde veio o comprovante, com ate 500 caracteres.');
 $key=(string)($input['request_key']??'');if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Reabra o formulario do comprovante.');
 $fingerprint=hash('sha256',json_encode([$chargeId,$note,$actor]));
 financeTeamTransaction($pdo);
 try{
  $charge=financeTeamChargeSnapshot($pdo,$chargeId);if($charge['status']!=='open'||financeTeamCents($charge['remaining_amount'])===0)throw new DomainException('Cobranca cancelada ou ja quitada.');
  $pdo->prepare('INSERT INTO finance_team_payment_proofs(charge_id,receipt_path,note,actor_user_id,request_key,fingerprint) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')->execute([$chargeId,$receipt,$note,$actor,$key,$fingerprint]);
  $id=(int)$pdo->lastInsertId();$q=$pdo->prepare('SELECT fingerprint FROM finance_team_payment_proofs WHERE id=?');$q->execute([$id]);if(!hash_equals((string)$q->fetchColumn(),$fingerprint))throw new DomainException('Este envio ja foi utilizado.');
  $q=$pdo->prepare("SELECT 1 FROM finance_team_charge_history WHERE charge_id=? AND action='proof_received' AND reason=?");$q->execute([$chargeId,'Comprovante #'.$id]);
  if(!$q->fetchColumn())financeTeamChargeAudit($pdo,$chargeId,'proof_received',$actor,$charge,null,'Comprovante #'.$id);
  $pdo->commit();financeTeamProofCleanup($pdo,$receipt);return $id;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();financeTeamProofCleanup($pdo,$receipt);throw $e;}
}
function financeTeamProofReject(PDO $pdo,int $chargeId,int $proofId,string $reason,int $actor):void
{
 $reason=financeTeamReason($reason);financeTeamTransaction($pdo);
 try{
  $charge=financeTeamChargeSnapshot($pdo,$chargeId);$q=$pdo->prepare('SELECT * FROM finance_team_payment_proofs WHERE id=? AND charge_id=? FOR UPDATE');$q->execute([$proofId,$chargeId]);$proof=$q->fetch(PDO::FETCH_ASSOC);
  if(!$proof)throw new DomainException('Comprovante nao encontrado.');
  if($proof['status']==='rejected'&&$proof['reason']===$reason){$pdo->commit();return;}
  if($proof['status']!=='waiting')throw new DomainException('Este comprovante ja foi analisado.');
  $pdo->prepare("UPDATE finance_team_payment_proofs SET status='rejected',reason=?,reviewed_by_user_id=?,reviewed_at=NOW() WHERE id=?")->execute([$reason,$actor,$proofId]);
  financeTeamChargeAudit($pdo,$chargeId,'proof_rejected',$actor,$charge,null,'Comprovante #'.$proofId.': '.$reason);$pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function financeTeamProofUpload(array $file):?string{
 $error=$file['error']??UPLOAD_ERR_NO_FILE;if($error===UPLOAD_ERR_NO_FILE)return null;
 if(in_array($error,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true))throw new DomainException('Comprovante deve ter ate 2 MB.');
 if($error!==UPLOAD_ERR_OK||empty($file['tmp_name'])||!is_uploaded_file($file['tmp_name']))throw new DomainException('Nao foi possivel receber o anexo do comprovante.');
 if(filesize($file['tmp_name'])>2*1024*1024)throw new DomainException('Comprovante deve ter ate 2 MB.');
 $extension=strtolower(pathinfo((string)($file['name']??''),PATHINFO_EXTENSION));$types=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf'];
 if(!isset($types[$extension])||(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])!==$types[$extension])throw new DomainException('Comprovante invalido. Use JPG, PNG, WebP ou PDF.');
 $dir=STORAGE_PATH.'/private/finance_payment_proofs';if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Pasta privada indisponivel.');
 if(file_put_contents($dir.'/.htaccess',"Require all denied\n")===false)throw new RuntimeException('Protecao do comprovante indisponivel.');
 $name=bin2hex(random_bytes(16)).'.'.$extension;if(!move_uploaded_file($file['tmp_name'],$dir.'/'.$name))throw new RuntimeException('Falha ao guardar comprovante.');return $name;
}

function financeTeamMatchValidateCorrection(PDO $pdo,array $entry,array $input,array $party):void
{
 $context=financeTeamActivity($pdo,'entry',(int)$entry['id']);if(empty($context['match_id']))return;
 if(!financeTeamMatchCategory($pdo,(int)($input['category_id']??0))||($input['type']??'')!=='income'||($party['party_module']??'')!=='jogadores'||(int)$party['party_id']!==(int)$entry['party_id'])throw new DomainException('Mantenha categoria e jogador da partida vinculada. Para corrigir o vinculo, cancele com motivo e registre novamente.');
 if(financeTeamMatchGuard($pdo,(int)$context['match_id'],(int)$entry['party_id'],0,(int)$entry['id']))throw new DomainException('Ja existe cobranca para a partida. Confira o recebimento no fluxo da cobranca.');
}
function financeTeamProofLabel(PDO $pdo,int $chargeId):string
{
 $q=$pdo->prepare("SELECT status FROM finance_team_payment_proofs WHERE charge_id=? ORDER BY status='waiting' DESC,id DESC LIMIT 1");$q->execute([$chargeId]);
 return ['waiting'=>'Aguardando conferencia','rejected'=>'Comprovante recusado'][$q->fetchColumn()]??'';
}

function financeTeamProofCleanup(PDO $pdo,?string $file):void
{
 if(!$file||!preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|webp|pdf)$/D',$file))return;
 try{$q=$pdo->prepare('SELECT 1 FROM finance_team_payment_proofs WHERE receipt_path=? LIMIT 1');$q->execute([$file]);if($q->fetchColumn())return;}catch(Throwable){return;}
 $path=STORAGE_PATH.'/private/finance_payment_proofs/'.$file;if(is_file($path))unlink($path);
}

/** Keep the saved description for audit, but use the current schedule in outgoing text. */
function financeTeamActivityMessageLabel(PDO $pdo,array $context):?string
{
 if(empty($context['match_id']))return $context['match_label']??null;
 $q=$pdo->prepare('SELECT participant_a,participant_b,match_date FROM matches WHERE id=?');$q->execute([(int)$context['match_id']]);$match=$q->fetch(PDO::FETCH_ASSOC);
 return $match?financeTeamMatchLabel($match):($context['match_label']??null);
}
