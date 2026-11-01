<?php
declare(strict_types=1);

function funilAdmin(): bool {
    global $project;
    $user=projectUser();
    return $user && $user['role']==='ADMIN' && $user['status']==='active' && (int)($user['must_change_password']??0)===0
        && (int)($project['id']??0)>0 && ($_SESSION['project_login_context']??null)===(int)$project['id'];
}
function funilEligible(bool $preview=false): bool {
    if($preview || funilAdmin() || ($_SERVER['HTTP_DNT']??'')==='1' || ($_SERVER['HTTP_SEC_GPC']??'')==='1')return false;
    $purpose=($_SERVER['HTTP_SEC_PURPOSE']??'').' '.($_SERVER['HTTP_PURPOSE']??'');
    if(stripos($purpose,'prefetch')!==false)return false;
    $ua=(string)($_SERVER['HTTP_USER_AGENT']??'');
    return $ua!=='' && !preg_match('/bot|spider|crawl|preview|slurp|wget|curl|python|headless|scanner/i',$ua);
}
function &funilState(): array {
    global $project;
    $key=(string)($project['id']??basename(PROJECT_PATH));
    if(!isset($_SESSION['affiliate_funnel'][$key]))$_SESSION['affiliate_funnel'][$key]=['nonce'=>bin2hex(random_bytes(32)),'journey'=>bin2hex(random_bytes(16)),'contexts'=>[]];
    return $_SESSION['affiliate_funnel'][$key];
}
function funilBinding(): string {global $project;$state=&funilState();return hash('sha256',(string)($project['id']??'').':'.$state['nonce']);}
function funilLabels(array $input,array $defaults=[]): array {
    $out=[];
    foreach(['source','campaign','medium','content']as$field){
        $key='utm_'.$field;$value=$input[$key]??($field==='source'?($input['cs_source']??null):($field==='campaign'?($input['cs_campaign']??null):null));
        if($value===null)$value=$defaults[$field]??'';
        $out[$field]=is_string($value)&&preg_match('/^[a-zA-Z0-9_. -]{0,80}$/D',$value)?strtolower(trim($value)):'';
    }
    return $out;
}
function funilContext(array $input=[],array $defaults=[]): array {
    $state=&funilState();$existing=($state['label_expires']??0)>time()?($state['labels']??[]):[];
    $explicit=(bool)array_intersect(array_keys($input),['utm_source','utm_campaign','utm_medium','utm_content','cs_source','cs_campaign']);
    // A newly identified entry must not inherit campaign/channel from a different entry.
    $labels=funilLabels($input,$defaults?:($explicit?[]:$existing));
    $state['labels']=$labels;$state['label_expires']=time()+1800;
    return $labels+['journey_key'=>$state['journey'],'article_id'=>null,'link_id'=>null];
}
function funilToken(array $context,int $landingId=0): string {
    $state=&funilState();
    foreach($state['contexts']as$key=>$entry)if($entry['expires']<time())unset($state['contexts'][$key]);
    while(count($state['contexts'])>=50)array_shift($state['contexts']);
    $token=bin2hex(random_bytes(16));$state['contexts'][$token]=['context'=>$context,'landing_id'=>$landingId,'expires'=>time()+1800];return $token;
}
function funilResolve(mixed $token,int $landingId): ?array {
    if(!is_string($token)||!preg_match('/^[a-f0-9]{32}$/D',$token))return null;
    $state=&funilState();$entry=$state['contexts'][$token]??null;
    return $entry && $entry['expires']>=time() && $entry['landing_id']===$landingId?$entry['context']:null;
}
function funilFindLink(PDO $pdo,string $key): ?array {
    if(!preg_match('/^[a-f0-9]{32}$/D',$key))return null;
    $q=$pdo->prepare("SELECT l.*,o.destination_url,o.status AS offer_status FROM affiliate_links l JOIN affiliate_offers o ON o.id=l.offer_id WHERE l.public_key=? AND l.status='active' AND o.status='active'");$q->execute([$key]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function funilLandingLink(PDO $pdo,int $pageId,?int $preferred=null): ?array {
    $q=$pdo->prepare("SELECT l.*,o.destination_url,o.status AS offer_status FROM affiliate_links l JOIN affiliate_offers o ON o.id=l.offer_id WHERE l.landing_page_id=? AND l.status='active' AND o.status='active' ORDER BY (l.id=?) DESC,l.id LIMIT 1");$q->execute([$pageId,$preferred??0]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function funilEvent(PDO $pdo,string $type,array $context,?int $landing=null,?int $link=null,?int $lead=null): void {
    if(!in_array($type,['article_view','landing_view','offer_click','lead_capture'],true))throw new InvalidArgumentException('Evento invalido.');
    $labels=funilLabels([],$context);
    $key=hash('sha256',json_encode([$context['journey_key'],$type,$context['article_id']??null,$landing,$link,$lead,intdiv(time(),1800),$labels],JSON_THROW_ON_ERROR));
    $q=$pdo->prepare('INSERT INTO affiliate_events(event_key,event_type,journey_key,link_id,article_id,landing_page_id,lead_id,source,campaign,medium,content,occurred_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id=id');
    $q->execute([$key,$type,$context['journey_key'],$link,$context['article_id']??null,$landing,$lead,$labels['source'],$labels['campaign'],$labels['medium'],$labels['content']]);
}
function funilArticleStart(PDO $pdo,array $post,bool $preview): array {
    $context=funilContext($_GET);$context['article_id']=(int)$post['id'];
    if(funilEligible($preview) && ($_SERVER['REQUEST_METHOD']??'GET')==='GET')funilEvent($pdo,'article_view',$context);
    return $context;
}
function funilBlogCta(array $context,array $landing): string {
    return PROJECT_URL.'/landing_page.php?slug='.rawurlencode($landing['slug']).'&ft='.funilToken($context,(int)$landing['id']);
}
function funilLandingStart(PDO $pdo,array $page,bool $preview): array {
    if(isset($_GET['preview'])&&!funilAdmin()){http_response_code(404);exit('Pagina nao encontrada.');}
    header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');
    $context=funilResolve($_GET['ft']??null,(int)$page['id'])??funilContext($_GET);
    $link=funilLandingLink($pdo,(int)$page['id'],isset($context['link_id'])?(int)$context['link_id']:null);
    $context['link_id']=$link?(int)$link['id']:null;
    $eligible=funilEligible($preview);
    if($eligible && ($_SERVER['REQUEST_METHOD']??'GET')==='GET')funilEvent($pdo,'landing_view',$context,(int)$page['id'],$context['link_id']);
    $state=&funilState();$window=intdiv(time(),1800);
    if(($state['form_window']??null)!==$window){$state['form_window']=$window;$state['forms']=0;}
    if(($state['forms']??0)>=60){http_response_code(429);exit('Muitas paginas abertas. Aguarde um pouco e tente novamente.');}
    $state['forms']=($state['forms']??0)+1;
    $token=bin2hex(random_bytes(16));$labels=$eligible?funilLabels([],$context):funilLabels([]);
    $q=$pdo->prepare('INSERT INTO affiliate_capture_forms(token,session_binding,landing_page_id,link_id,article_id,journey_key,source,campaign,medium,content,eligible,after_capture,created_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 HOUR))');
    $q->execute([$token,funilBinding(),$page['id'],$context['link_id'],$eligible?($context['article_id']??null):null,$context['journey_key'],$labels['source'],$labels['campaign'],$labels['medium'],$labels['content'],$eligible?1:0,$link?(int)$link['after_capture']:0]);
    return ['form_token'=>$token,'link'=>$link,'out_url'=>$link?PROJECT_URL.'/affiliate-out.php?k='.$link['public_key'].'&ft='.funilToken($context,(int)$page['id']):''];
}
function funilCapture(PDO $pdo,array $page,array $input): array {
    $token=$input['funnel_form']??'';
    if(!is_string($token)||!preg_match('/^[a-f0-9]{32}$/D',$token) || !is_string($input['website']??'') || ($input['website']??'')!=='')throw new InvalidArgumentException('Formulario invalido. Reabra a pagina.');
    foreach(['name','email','phone']as$field)if(isset($input[$field])&&!is_string($input[$field]))throw new InvalidArgumentException('Contato invalido.');
    $values=landingPageLeadValues($page,$input);
    if(!$values)throw new InvalidArgumentException('Confira os dados de contato.');
    $message=$input['message']??'';
    if(!is_string($message)||mb_strlen($message)>5000)throw new InvalidArgumentException('Mensagem invalida.');
    $relationshipPath=PROJECT_PATH.'/modules/relacionamento/src/relacionamento.php';if(is_file($relationshipPath))require_once $relationshipPath;
    $payload=[$values,trim($message)];if(function_exists('relationshipChoice')&&(isset($input['relationship_form'])||isset($input['relationship_consent'])))$payload[]=relationshipChoice($input);
    $state=&funilState();$hash=hash_hmac('sha256',json_encode($payload,JSON_THROW_ON_ERROR),$state['nonce']);
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare("SELECT id FROM landing_page_pages WHERE id=? AND status='published' FOR UPDATE");$q->execute([$page['id']]);
        if(!$q->fetchColumn())throw new OutOfBoundsException('Pagina nao publicada.');
        $q=$pdo->prepare('SELECT * FROM affiliate_capture_forms WHERE token=? AND session_binding=? FOR UPDATE');$q->execute([$token,funilBinding()]);$form=$q->fetch(PDO::FETCH_ASSOC);
        if(!$form||(int)$form['landing_page_id']!==(int)$page['id']||$form['expires_at']<gmdate('Y-m-d H:i:s'))throw new InvalidArgumentException('Formulario expirado. Reabra a pagina.');
        if($form['lead_id']){
            if(!hash_equals($form['submitted_hash'],$hash))throw new DomainException('Este formulario ja foi enviado com outros dados.');
        }else{
            $q=$pdo->prepare('INSERT INTO landing_page_leads(page_id,name,phone,email,message,ip_address,user_agent) VALUES(?,?,?,?,?,NULL,NULL)');
            $q->execute([$page['id'],$values['name'],$values['phone'],$values['email']!==''?$values['email']:null,trim($message)]);$form['lead_id']=(int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE affiliate_capture_forms SET lead_id=?,submitted_hash=? WHERE token=?')->execute([$form['lead_id'],$hash,$token]);
            if(function_exists('relationshipAcceptTx')&&(isset($input['relationship_form'])||isset($input['relationship_consent'])))relationshipAcceptTx($pdo,(int)$page['id'],$values,$input,(int)$form['lead_id'],relationshipBase());
            if((int)$form['eligible']===1&&funilEligible())funilEvent($pdo,'lead_capture',$form,(int)$page['id'],$form['link_id']?(int)$form['link_id']:null,(int)$form['lead_id']);
        }
        $pdo->commit();return $form;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function funilAfterCapture(PDO $pdo,array $page,array $form): string {
    if((int)$form['after_capture']===1&&$form['link_id']){
        $link=funilLandingLink($pdo,(int)$page['id'],(int)$form['link_id']);
        if($link&&(int)$link['id']===(int)$form['link_id'])return PROJECT_URL.'/affiliate-out.php?k='.$link['public_key'].'&ft='.funilToken($form,(int)$page['id']);
    }
    if(!$form['link_id']){
        if(($page['action_type']??'')==='redirect'){$destination=landingPageExternalUrl((string)($page['destination_url']??''));if($destination!=='')return $destination;}
        if(($page['action_type']??'')==='whatsapp'){$phone=preg_replace('/\D+/','',(string)($page['whatsapp']??''));if($phone!=='')return 'https://wa.me/'.$phone;}
    }
    return PROJECT_URL.'/landing_page.php?slug='.rawurlencode($page['slug']).'&lead=success&ft='.funilToken($form,(int)$page['id']);
}

function funilLinkPayload(PDO $pdo,array $input): array {
    $offer=affiliateId($input['offer_id']??null);$landing=affiliateId($input['landing_page_id']??null);
    $status=affiliateText($input,'status',10,true);if(!in_array($status,['active','paused'],true))throw new InvalidArgumentException('Status invalido.');
    $labels=[];foreach(['source','campaign','medium','content']as$field){$value=affiliateText($input,$field,80);if(!preg_match('/^[a-zA-Z0-9_. -]{0,80}$/D',$value))throw new InvalidArgumentException('Use identificacoes sem acentos, links ou dados de contato nos campos de origem.');$labels[$field]=strtolower($value);}
    $after=$input['after_capture']??'0';if(!in_array($after,['0','1'],true)||($after==='1'&&!$landing))throw new InvalidArgumentException('Abrir oferta apos cadastro exige uma landing vinculada.');
    return ['name'=>affiliateText($input,'name',160,true),'offer_id'=>$offer,'landing_page_id'=>$landing?:null]+$labels+
        ['cta_text'=>affiliateText($input,'cta_text',80,true),'after_capture'=>(int)$after,'status'=>$status];
}
function funilSaveLink(PDO $pdo,int $id,array $input,array $actor): int {
    $payload=funilLinkPayload($pdo,$input);$revision=affiliateId($input['revision']??null);
    $key=affiliateText($input,'create_key',32,$id===0);$reason=affiliateText($input,'change_reason',500,$id>0)?:'Cadastro de link';
    if(!$id&&!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Reabra o formulario.');
    $pdo->beginTransaction();$old=null;
    try{
        if($id){$q=$pdo->prepare('SELECT * FROM affiliate_links WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch(PDO::FETCH_ASSOC);if(!$old)throw new OutOfBoundsException('Link nao encontrado.');if((int)$old['revision']!==$revision)throw new DomainException('Link alterado em outra aba. Reabra o formulario.');}
        $offer=affiliateFind($pdo,'offer',$payload['offer_id'],true);
        if(!$offer||($payload['status']==='active'&&$offer['status']!=='active'))throw new InvalidArgumentException('Escolha uma oferta ativa deste projeto.');
        if($payload['landing_page_id']){
            $q=$pdo->prepare('SELECT id,status FROM landing_page_pages WHERE id=? FOR UPDATE');$q->execute([$payload['landing_page_id']]);$page=$q->fetch(PDO::FETCH_ASSOC);
            if(!$page||($payload['status']==='active'&&$page['status']!=='published'))throw new InvalidArgumentException('Escolha uma landing publicada deste projeto.');
            if($payload['status']==='active'){$q=$pdo->prepare("SELECT COUNT(*) FROM affiliate_links WHERE landing_page_id=? AND status='active' AND offer_id<>? AND id<>?");$q->execute([$payload['landing_page_id'],$payload['offer_id'],$id]);if($q->fetchColumn())throw new InvalidArgumentException('Esta landing ja usa outra oferta. Use outra landing ou pause os links anteriores.');}
        }
        if(!$id){$q=$pdo->prepare('SELECT * FROM affiliate_links WHERE create_key=?');$q->execute([$key]);$existing=$q->fetch(PDO::FETCH_ASSOC);if($existing){if(!affiliateSamePayload($existing,$payload))throw new DomainException('Formulario ja utilizado com outros dados.');$pdo->commit();return (int)$existing['id'];}}
        if($id){$q=$pdo->prepare('UPDATE affiliate_links SET '.implode(',',array_map(static fn($k)=>$k.'=?',array_keys($payload))).',revision=revision+1 WHERE id=?');$q->execute([...array_values($payload),$id]);}
        else{$data=['create_key'=>$key,'public_key'=>bin2hex(random_bytes(16))]+$payload;$q=$pdo->prepare('INSERT INTO affiliate_links('.implode(',',array_keys($data)).') VALUES('.implode(',',array_fill(0,count($data),'?')).')');$q->execute(array_values($data));$id=(int)$pdo->lastInsertId();}
        $q=$pdo->prepare('SELECT * FROM affiliate_links WHERE id=?');$q->execute([$id]);$after=$q->fetch(PDO::FETCH_ASSOC);
        $pdo->prepare('INSERT INTO affiliate_link_audit(link_id,actor_user_id,actor_name,reason,before_json,after_json,created_at)VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())')->execute([$id,$actor['id'],$actor['name'],$reason,$old?json_encode($old,JSON_THROW_ON_ERROR):null,json_encode($after,JSON_THROW_ON_ERROR)]);
        $pdo->commit();return $id;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000'){
        if(!$id){$q=$pdo->prepare('SELECT * FROM affiliate_links WHERE create_key=?');$q->execute([$key]);$row=$q->fetch(PDO::FETCH_ASSOC);if($row&&affiliateSamePayload($row,$payload))return (int)$row['id'];}
        throw new InvalidArgumentException('Link ja cadastrado ou referencia invalida.');}throw $e;}
}
function funilReport(PDO $pdo,string $from,string $to): array {
    $zone=new DateTimeZone('America/Sao_Paulo');$utc=new DateTimeZone('UTC');
    $start=(new DateTimeImmutable($from.' 00:00:00',$zone))->setTimezone($utc)->format('Y-m-d H:i:s');
    $end=(new DateTimeImmutable($to.' 00:00:00',$zone))->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
    $q=$pdo->prepare("SELECT source,campaign,medium,content,SUM(event_type='article_view') AS articles,SUM(event_type='landing_view') AS landings,SUM(event_type='offer_click') AS clicks,SUM(event_type='lead_capture') AS leads FROM affiliate_events WHERE occurred_at>=? AND occurred_at<? GROUP BY source,campaign,medium,content ORDER BY landings DESC,clicks DESC,leads DESC");$q->execute([$start,$end]);$sources=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$pdo->prepare("SELECT e.lead_id,e.source,e.campaign,e.occurred_at,l.name AS link_name FROM affiliate_events e LEFT JOIN affiliate_links l ON l.id=e.link_id WHERE e.event_type='lead_capture' AND e.occurred_at>=? AND e.occurred_at<? ORDER BY e.id DESC LIMIT 30");$q->execute([$start,$end]);
    return ['sources'=>$sources,'leads'=>$q->fetchAll(PDO::FETCH_ASSOC)];
}
