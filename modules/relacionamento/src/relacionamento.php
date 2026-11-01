<?php
declare(strict_types=1);

function relationshipEscape(mixed $value):string{return htmlspecialchars(is_scalar($value)?(string)$value:'',ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function relationshipAdmin():array{global$project;$user=projectUser();header('Cache-Control: no-store');if(!$user||$user['role']!=='ADMIN'||$user['status']!=='active'||(int)($user['must_change_password']??0)!==0||($_SESSION['project_login_context']??null)!==(int)($project['id']??0)||(int)($project['id']??0)<=0){http_response_code(403);exit('Entre no projeto para acessar Relacionamento.');}return$user;}
function relationshipText(array $data,string $key,int $max,bool $required=false):string{$value=$data[$key]??'';if(!is_string($value))throw new InvalidArgumentException('Campo invalido.');$value=trim($value);if(($required&&$value==='')||mb_strlen($value)>$max)throw new InvalidArgumentException('Confira os campos e seus limites de tamanho.');return$value;}
function relationshipSettings(PDO $pdo):array{return$pdo->query('SELECT * FROM relationship_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC);}
function relationshipBinding():string{global$project;$key=(string)($project['id']??basename(PROJECT_PATH));if(empty($_SESSION['relationship_nonce'][$key]))$_SESSION['relationship_nonce'][$key]=bin2hex(random_bytes(32));return hash('sha256',$key.':'.$_SESSION['relationship_nonce'][$key]);}
function relationshipChoice(array $input):array{$flag=$input['relationship_consent']??'0';if(!in_array($flag,['0','1'],true))throw new InvalidArgumentException('Escolha de inscricao invalida.');$token=relationshipText($input,'relationship_form',64);if($token!==''&&!preg_match('/^[a-f0-9]{32}$/D',$token))throw new InvalidArgumentException('Formulario de inscricao invalido.');if($flag==='1'&&$token==='')throw new InvalidArgumentException('Reabra o formulario para se inscrever.');return[$token,$flag];}
function relationshipRequest(PDO $pdo,int $pageId):?array{$settings=relationshipSettings($pdo);if(!(int)$settings['enabled'])return null;$key=relationshipBinding().':'.$pageId;$state=&$_SESSION['relationship_form_limits'];if(!is_array($state))$state=[];$window=intdiv(time(),1800);if(($state[$key]['window']??null)!==$window)$state[$key]=['window'=>$window,'count'=>0];if($state[$key]['count']>=30)return null;$state[$key]['count']++;$token=bin2hex(random_bytes(16));$pdo->prepare('INSERT INTO relationship_requests(token_hash,session_binding,page_id,consent_text,consent_version,created_at,expires_at)VALUES(?,?,?,?,?,UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 HOUR))')->execute([hash('sha256',$token),relationshipBinding(),$pageId,$settings['consent_text'],hash('sha256',$settings['consent_text'])]);return['token'=>$token,'text'=>$settings['consent_text']];}
function relationshipOptin(PDO $pdo,array $page):void{
    if(function_exists('landingPageLeadFields')&&landingPageLeadFields($page)['email']==='hidden')return;
    $request=relationshipRequest($pdo,(int)$page['id']);if(!$request)return;
    echo '<input type="hidden" name="relationship_form" value="'.$request['token'].'"><label class="relationship-optin" style="display:flex;gap:10px;align-items:flex-start"><input style="width:auto;margin-top:4px" type="checkbox" name="relationship_consent" value="1"><span>'.relationshipEscape($request['text']).'</span></label><small>Ambiente de teste: mensagens ficam em prévia local e não são enviadas.</small>';
}
function relationshipUrl(string $base,string $route,string $token):string{if(!preg_match('#^https?://[^\s/]+(?:/[^\s]*)?$#D',$base))throw new RuntimeException('URL publica invalida.');return rtrim($base,'/').'/'.$route.'#'.$token;}
function relationshipToken(PDO $pdo,array $contact,string $purpose):string{$raw=bin2hex(random_bytes(32));$pdo->prepare('INSERT INTO relationship_tokens(token_hash,contact_id,generation,purpose,expires_at,created_at)VALUES(?,?,?,?,?,UTC_TIMESTAMP())')->execute([hash('sha256',$raw),$contact['id'],$contact['generation'],$purpose,$purpose==='confirm'?gmdate('Y-m-d H:i:s',time()+172800):null]);return$raw;}
function relationshipConsentEvent(PDO $pdo,array $contact,string $action,string $actor,string $reason=''):void{$pdo->prepare('INSERT INTO relationship_consent_events(contact_id,generation,action,actor,reason,consent_version,created_at)VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())')->execute([$contact['id'],$contact['generation'],$action,$actor,$reason,$contact['consent_version']]);}
function relationshipQueue(PDO $pdo,array $contact,string $kind,?int $step,string $subject,string $body,string $when):void{$dedupe=hash('sha256',$contact['id'].':'.$contact['generation'].':'.$kind.':'.($step??0));$pdo->prepare('INSERT INTO relationship_outbox(dedupe_key,contact_id,generation,kind,step_id,subject,body,scheduled_at,created_at,updated_at)VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id=id')->execute([$dedupe,$contact['id'],$contact['generation'],$kind,$step,$subject,$body,$when]);}
function relationshipCancel(PDO $pdo,int $contact):void{$pdo->prepare("UPDATE relationship_outbox SET status='cancelled',updated_at=UTC_TIMESTAMP() WHERE contact_id=? AND status IN('queued','previewed')")->execute([$contact]);}
function relationshipRequestRow(PDO $pdo,array $input,int $pageId):?array{[$raw,$choice]=relationshipChoice($input);if($raw==='')return null;$q=$pdo->prepare('SELECT * FROM relationship_requests WHERE token_hash=? AND session_binding=? FOR UPDATE');$q->execute([hash('sha256',$raw),relationshipBinding()]);$request=$q->fetch(PDO::FETCH_ASSOC);if(!$request||(int)$request['page_id']!==$pageId||$request['expires_at']<gmdate('Y-m-d H:i:s'))throw new InvalidArgumentException('Formulario expirado. Reabra a pagina.');return$request;}
function relationshipAcceptTx(PDO $pdo,int $pageId,array $values,array $input,?int $leadId,string $base):?int{
    [$raw,$choice]=relationshipChoice($input);$request=relationshipRequestRow($pdo,$input,$pageId);if(!$request)return null;
    $email=strtolower(trim((string)($values['email']??'')));$name=trim((string)($values['name']??''));
    if($choice==='1'&&(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>180))throw new InvalidArgumentException('Informe e-mail valido para a inscricao opcional.');
    $hash=hash_hmac('sha256',json_encode([$email,$name,$choice,$values['phone']??'',is_string($input['message']??null)?trim($input['message']):''],JSON_THROW_ON_ERROR),relationshipBinding());
    if($request['used_at']){if(!hash_equals($request['submitted_hash'],$hash))throw new DomainException('Formulario ja utilizado com outros dados.');return$request['contact_id']?(int)$request['contact_id']:null;}
    $contactId=null;
    if($choice==='1'){
        if(!(int)relationshipSettings($pdo)['enabled'])throw new InvalidArgumentException('Inscricoes pausadas. Reabra a pagina.');
        $q=$pdo->prepare('SELECT * FROM relationship_contacts WHERE email=? FOR UPDATE');$q->execute([$email]);$contact=$q->fetch(PDO::FETCH_ASSOC);
        $fresh=!$contact||($contact['status']==='unsubscribed')||($contact['status']==='pending'&&$contact['consent_at']<gmdate('Y-m-d H:i:s',time()-86400));
        if($fresh){
            if($contact){relationshipCancel($pdo,(int)$contact['id']);$pdo->prepare("UPDATE relationship_contacts SET name=?,status='pending',generation=generation+1,consent_text=?,consent_version=?,consent_at=UTC_TIMESTAMP(),confirmed_at=NULL,source_page_id=?,updated_at=UTC_TIMESTAMP() WHERE id=?")->execute([$name,$request['consent_text'],$request['consent_version'],$pageId?:null,$contact['id']]);$contactId=(int)$contact['id'];}
            else{$pdo->prepare('INSERT INTO relationship_contacts(email,name,consent_text,consent_version,consent_at,source_page_id,created_at,updated_at)VALUES(?,?,?,?,UTC_TIMESTAMP(),?,UTC_TIMESTAMP(),UTC_TIMESTAMP())')->execute([$email,$name,$request['consent_text'],$request['consent_version'],$pageId?:null]);$contactId=(int)$pdo->lastInsertId();}
            $q=$pdo->prepare('SELECT * FROM relationship_contacts WHERE id=?');$q->execute([$contactId]);$contact=$q->fetch(PDO::FETCH_ASSOC);
            relationshipConsentEvent($pdo,$contact,'requested','visitor');
            $confirm=relationshipUrl($base,'relationship-confirm.php',relationshipToken($pdo,$contact,'confirm'));
            $unsubscribe=relationshipUrl($base,'relationship-unsubscribe.php',relationshipToken($pdo,$contact,'unsubscribe'));
            relationshipQueue($pdo,$contact,'confirm',null,'Confirme sua inscrição',"Para confirmar sua inscrição, abra o link e pressione Confirmar inscrição:\n".$confirm."\n\nSe não solicitou, ignore esta mensagem.\nCancelar inscrição: ".$unsubscribe,gmdate('Y-m-d H:i:s'));
        }else$contactId=(int)$contact['id'];
    }
    $pdo->prepare('UPDATE relationship_requests SET used_at=UTC_TIMESTAMP(),submitted_hash=?,contact_id=?,lead_id=? WHERE token_hash=?')->execute([$hash,$contactId,$leadId,$request['token_hash']]);return$contactId;
}
function relationshipConfirm(PDO $pdo,string $raw,string $base):void{
    if(!preg_match('/^[a-f0-9]{64}$/D',$raw))throw new InvalidArgumentException('Link invalido.');
    $q=$pdo->prepare("SELECT * FROM relationship_tokens WHERE token_hash=? AND purpose='confirm'");$q->execute([hash('sha256',$raw)]);$token=$q->fetch(PDO::FETCH_ASSOC);if(!$token)throw new InvalidArgumentException('Link invalido.');
    $pdo->beginTransaction();try{
        $q=$pdo->prepare('SELECT * FROM relationship_contacts WHERE id=? FOR UPDATE');$q->execute([$token['contact_id']]);$contact=$q->fetch(PDO::FETCH_ASSOC);
        $q=$pdo->prepare('SELECT * FROM relationship_tokens WHERE token_hash=? FOR UPDATE');$q->execute([$token['token_hash']]);$token=$q->fetch(PDO::FETCH_ASSOC);
        if(!$contact||(int)$contact['generation']!==(int)$token['generation']||$token['expires_at']<gmdate('Y-m-d H:i:s')||!in_array($contact['status'],['pending','active'],true))throw new InvalidArgumentException('Link expirado ou inscricao nao disponivel.');
        if($contact['status']==='active'&&$token['used_at']){$pdo->commit();return;}
        if(!(int)relationshipSettings($pdo)['enabled'])throw new InvalidArgumentException('Inscricoes pausadas.');
        $pdo->prepare("UPDATE relationship_contacts SET status='active',confirmed_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE id=?")->execute([$contact['id']]);
        $pdo->prepare('UPDATE relationship_tokens SET used_at=UTC_TIMESTAMP() WHERE token_hash=?')->execute([$token['token_hash']]);relationshipCancel($pdo,(int)$contact['id']);relationshipConsentEvent($pdo,$contact,'confirmed','subscriber');
        $unsub=relationshipUrl($base,'relationship-unsubscribe.php',relationshipToken($pdo,$contact,'unsubscribe'));
        foreach($pdo->query('SELECT * FROM relationship_steps WHERE enabled=1 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)as$step){$body=str_replace('{nome}',$contact['name']?:'olá',$step['body'])."\n\nCancelar inscrição: ".$unsub;relationshipQueue($pdo,$contact,'sequence',(int)$step['id'],$step['subject'],$body,gmdate('Y-m-d H:i:s',time()+((int)$step['delay_hours']*3600)));}
        $pdo->commit();
    }catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();throw$e;}
}
function relationshipRevoke(PDO $pdo,string $raw):void{
    if(!preg_match('/^[a-f0-9]{64}$/D',$raw))throw new InvalidArgumentException('Link invalido.');$q=$pdo->prepare("SELECT contact_id FROM relationship_tokens WHERE token_hash=? AND purpose='unsubscribe'");$q->execute([hash('sha256',$raw)]);$id=(int)$q->fetchColumn();if(!$id)throw new InvalidArgumentException('Link invalido.');
    $pdo->beginTransaction();try{$q=$pdo->prepare('SELECT * FROM relationship_contacts WHERE id=? FOR UPDATE');$q->execute([$id]);$c=$q->fetch(PDO::FETCH_ASSOC);if($c['status']!=='unsubscribed'&&$c['status']!=='suppressed'){$pdo->prepare("UPDATE relationship_contacts SET status='unsubscribed',unsubscribed_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);relationshipConsentEvent($pdo,$c,'revoked','subscriber');}relationshipCancel($pdo,$id);$pdo->prepare('UPDATE relationship_tokens SET used_at=COALESCE(used_at,UTC_TIMESTAMP()) WHERE token_hash=?')->execute([hash('sha256',$raw)]);$pdo->commit();}catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();throw$e;}
}
interface RelationshipSender{public function send(array $message,string $idempotencyKey):array;}
final class RelationshipPreviewSender implements RelationshipSender{public function send(array $message,string $idempotencyKey):array{return['status'=>'previewed','provider_id'=>null];}}
function relationshipProcessQueue(PDO $pdo,RelationshipSender $sender,int $limit=20):array{
    $limit=max(1,min($limit,50));$counts=['previewed'=>0,'accepted'=>0,'unknown'=>0,'failed'=>0,'cancelled'=>0];
    $pdo->exec("UPDATE relationship_outbox SET status='unknown',error_code='interrupted_attempt',updated_at=UTC_TIMESTAMP() WHERE status='sending' AND lease_until<UTC_TIMESTAMP()");
    for($i=0;$i<$limit;$i++){
        $candidate=$pdo->query("SELECT id,contact_id FROM relationship_outbox WHERE status='queued' AND scheduled_at<=UTC_TIMESTAMP() ORDER BY scheduled_at,id LIMIT 1")->fetch(PDO::FETCH_ASSOC);if(!$candidate)break;
        $pdo->beginTransaction();try{
            $q=$pdo->prepare('SELECT * FROM relationship_contacts WHERE id=? FOR UPDATE');$q->execute([$candidate['contact_id']]);$contact=$q->fetch(PDO::FETCH_ASSOC);
            $q=$pdo->prepare('SELECT * FROM relationship_outbox WHERE id=? FOR UPDATE');$q->execute([$candidate['id']]);$job=$q->fetch(PDO::FETCH_ASSOC);if($job['status']!=='queued'){$pdo->commit();continue;}
            $valid=$contact&&(int)$contact['generation']===(int)$job['generation']&&(int)relationshipSettings($pdo)['enabled']===1&&$contact['status']===($job['kind']==='confirm'?'pending':'active');
            if(!$valid){$pdo->prepare("UPDATE relationship_outbox SET status='cancelled',updated_at=UTC_TIMESTAMP() WHERE id=?")->execute([$job['id']]);$pdo->commit();$counts['cancelled']++;continue;}
            if($sender instanceof RelationshipPreviewSender){$pdo->prepare("UPDATE relationship_outbox SET status='previewed',updated_at=UTC_TIMESTAMP() WHERE id=?")->execute([$job['id']]);$pdo->commit();$counts['previewed']++;continue;}
            $pdo->prepare("UPDATE relationship_outbox SET status='sending',lease_until=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 5 MINUTE),updated_at=UTC_TIMESTAMP() WHERE id=?")->execute([$job['id']]);$pdo->commit();
            // A committed claim prevents duplicate retry after a crash. Recheck consent under lock before handoff.
            $pdo->beginTransaction();$q=$pdo->prepare('SELECT * FROM relationship_contacts WHERE id=? FOR UPDATE');$q->execute([$contact['id']]);$latest=$q->fetch(PDO::FETCH_ASSOC);
            $q=$pdo->prepare('SELECT * FROM relationship_outbox WHERE id=? FOR UPDATE');$q->execute([$job['id']]);$claimed=$q->fetch(PDO::FETCH_ASSOC);
            if($claimed['status']!=='sending'||$latest['status']!==($job['kind']==='confirm'?'pending':'active')||(int)$latest['generation']!==(int)$job['generation']||!(int)relationshipSettings($pdo)['enabled']){$result=['status'=>'cancelled','provider_id'=>null];}
            else{try{$result=$sender->send(['email'=>$contact['email'],'subject'=>$job['subject'],'body'=>$job['body']],$job['dedupe_key']);}catch(Throwable$e){$result=['status'=>'unknown','provider_id'=>null];}}
            $status=in_array($result['status']??'',array_keys($counts),true)?$result['status']:'unknown';$provider=is_string($result['provider_id']??null)?mb_substr($result['provider_id'],0,180):null;
            $pdo->prepare('UPDATE relationship_outbox SET status=?,provider_id=?,lease_until=NULL,updated_at=UTC_TIMESTAMP() WHERE id=?')->execute([$status,$provider,$job['id']]);$pdo->commit();$counts[$status]++;
        }catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();throw$e;}
    }return$counts;
}

function relationshipBase():string{
 $config=require dirname(PROJECT_PATH,2).'/env/env.production.php';$root=rtrim((string)($config['app_url']??''),'/');$parts=parse_url($root);
 if(!$parts||!in_array($parts['scheme']??'',['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment']))throw new RuntimeException('Configure a URL publica confiavel do Core.');
 return$root.PROJECT_URL;
}
function relationshipSignup(PDO $pdo,array $input,string $base):void{
 if(relationshipText($input,'website',1000)!=='')throw new InvalidArgumentException('Formulario invalido.');
 if(relationshipChoice($input)[1]!=='1')throw new InvalidArgumentException('Marque a autorizacao para solicitar a inscricao.');
 $values=['email'=>relationshipText($input,'email',180,true),'name'=>relationshipText($input,'name',140)];
 $pdo->beginTransaction();try{relationshipAcceptTx($pdo,0,$values,$input,null,$base);$pdo->commit();}catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();throw$e;}
}
function relationshipCaptureLead(PDO $pdo,array $page,array $input):int{
 $values=landingPageLeadValues($page,$input);if(!$values)throw new InvalidArgumentException('Confira os dados de contato.');
 $message=relationshipText($input,'message',5000);
 $pdo->beginTransaction();try{
  $q=$pdo->prepare("SELECT id FROM landing_page_pages WHERE id=? AND status='published' FOR UPDATE");$q->execute([$page['id']]);if(!$q->fetchColumn())throw new InvalidArgumentException('Pagina indisponivel.');
  $request=relationshipRequestRow($pdo,$input,(int)$page['id']);if(!$request)throw new InvalidArgumentException('Reabra o formulario.');
  relationshipAcceptTx($pdo,(int)$page['id'],$values,$input,$request['lead_id']?(int)$request['lead_id']:null,relationshipBase());
  if($request['used_at']){$pdo->commit();return(int)$request['lead_id'];}
  $pdo->prepare('INSERT INTO landing_page_leads(page_id,name,phone,email,message,ip_address,user_agent)VALUES(?,?,?,?,?,NULL,NULL)')->execute([$page['id'],$values['name'],$values['phone'],$values['email']?:null,$message]);$id=(int)$pdo->lastInsertId();
  $pdo->prepare('UPDATE relationship_requests SET lead_id=? WHERE token_hash=?')->execute([$id,$request['token_hash']]);$pdo->commit();return$id;
 }catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();throw$e;}
}
function relationshipSaveSettings(PDO $pdo,array $input):void{
 $flag=relationshipText($input,'enabled',1,true);if(!in_array($flag,['0','1'],true))throw new InvalidArgumentException('Estado invalido.');
 $revision=filter_var($input['revision']??null,FILTER_VALIDATE_INT);$text=relationshipText($input,'consent_text',1000,true);
 $q=$pdo->prepare('UPDATE relationship_settings SET enabled=?,consent_text=?,revision=revision+1 WHERE id=1 AND revision=?');$q->execute([$flag,$text,$revision]);if(!$q->rowCount())throw new DomainException('Configuracao alterada em outra aba. Reabra a pagina.');
}
function relationshipSaveStep(PDO $pdo,array $input):void{
 $id=filter_var($input['id']??null,FILTER_VALIDATE_INT);$delay=filter_var($input['delay_hours']??null,FILTER_VALIDATE_INT);$revision=filter_var($input['revision']??null,FILTER_VALIDATE_INT);$flag=relationshipText($input,'enabled',1,true);
 $subject=relationshipText($input,'subject',180,true);$body=relationshipText($input,'body',20000,true);
 if(!in_array($id,[1,2,3],true)||$delay===false||$delay<0||$delay>720||!in_array($flag,['0','1'],true)||str_contains($subject,"\r")||str_contains($subject,"\n"))throw new InvalidArgumentException('Confira a mensagem e o intervalo de 0 a 720 horas.');
 $q=$pdo->prepare('UPDATE relationship_steps SET delay_hours=?,subject=?,body=?,enabled=?,revision=revision+1 WHERE id=? AND revision=?');$q->execute([$delay,$subject,$body,$flag,$id,$revision]);if(!$q->rowCount())throw new DomainException('Mensagem alterada em outra aba. Reabra a pagina.');
}
function relationshipSuppress(PDO $pdo,int $id,string $reason,array $actor):void{
 if($id<=0||trim($reason)===''||mb_strlen($reason)>500)throw new InvalidArgumentException('Informe contato e motivo.');
 $pdo->beginTransaction();try{$q=$pdo->prepare('SELECT * FROM relationship_contacts WHERE id=? FOR UPDATE');$q->execute([$id]);$c=$q->fetch(PDO::FETCH_ASSOC);if(!$c)throw new OutOfBoundsException('Contato nao encontrado.');
 if($c['status']!=='suppressed'){$pdo->prepare("UPDATE relationship_contacts SET status='suppressed',updated_at=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);relationshipConsentEvent($pdo,$c,'suppressed',mb_substr($actor['name'],0,120),$reason);}relationshipCancel($pdo,$id);$pdo->commit();
 }catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();throw$e;}
}

function relationshipRetention(PDO $pdo,bool $apply=false):array{
 $counts=[];foreach(['relationship_requests','affiliate_capture_forms']as$table){$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);if(!$q->fetchColumn())continue;
 $where='expires_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 2 DAY)';$counts[$table]=(int)$pdo->query('SELECT COUNT(*) FROM '.$table.' WHERE '.$where)->fetchColumn();if($apply)$pdo->exec('DELETE FROM '.$table.' WHERE '.$where);}
 return$counts;
}
