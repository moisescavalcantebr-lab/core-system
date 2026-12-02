<?php
declare(strict_types=1);
if(!isset($sharedMatch,$token,$pdo)||!defined('PROJECT_PATH')){http_response_code(404);exit;}
$method=$_SERVER['REQUEST_METHOD']??'GET';$entryUrl=PROJECT_URL.'/presenca.php?t='.rawurlencode($token);$error='';$selected=null;$selectedTarget=null;$playerToken='';$requestUrl='';
$entryEnabled=function_exists('footballPlanIsFree')&&!footballPlanIsFree()&&$sharedMatch['status']==='scheduled'&&$sharedMatch['competition_status']==='active';
if(!$entryEnabled){http_response_code(410);$message='A confirmação desta partida não está disponível. Fale com o administrador.';}
elseif($method==='GET'&&($_GET['action']??'')==='search'){
 header('Content-Type: application/json; charset=utf-8');$term=is_string($_GET['q']??null)?trim($_GET['q']):'';$results=[];
 if(mb_strlen($term)>=2&&mb_strlen($term)<=80){
  $pattern='%'.str_replace(['=','%','_'],['==','=%','=_'],$term).'%';
  $q=$pdo->prepare("SELECT id,name,nickname FROM players WHERE status='active' AND (name LIKE ? ESCAPE '=' OR nickname LIKE ? ESCAPE '=') ORDER BY name,id LIMIT 8");$q->execute([$pattern,$pattern]);
  foreach($q->fetchAll(PDO::FETCH_ASSOC)as$row)$results[]=['id'=>(int)$row['id'],'name'=>$row['name'],'nickname'=>$row['nickname']?:''];
 }
 echo json_encode(['players'=>$results],JSON_THROW_ON_ERROR);exit;
}else{
 $user=projectUser();
 if($user&&$user['status']==='active'&&in_array($user['role'],['PLAYER','FINANCE'],true)){
  $q=$pdo->prepare('SELECT id,user_id,name,created_at FROM players WHERE user_id=? AND status=\'active\'');$q->execute([$user['id']]);$own=$q->fetchAll(PDO::FETCH_ASSOC);
  $unique=$pdo->prepare('SELECT COUNT(*) FROM players WHERE user_id=?');$unique->execute([$user['id']]);
  if(count($own)===1&&(int)$unique->fetchColumn()===1){$ownToken=matchPresenceToken($pdo,(int)$sharedMatch['id'],$own[0],matchPresenceKey($pdo));header('Location: '.PROJECT_URL.'/presenca.php?t='.rawurlencode($ownToken));exit;}
 }
 if($method==='POST'){
  csrf_verify();$action=is_string($_POST['action']??null)?$_POST['action']:'';$id=filter_var($_POST['player_id']??null,FILTER_VALIDATE_INT);
  $q=$pdo->prepare("SELECT id,user_id,name,nickname,created_at FROM players WHERE id=? AND status='active'");$q->execute([$id?:0]);$selected=$q->fetch(PDO::FETCH_ASSOC)?:null;
  if(!$selected||!in_array($action,['select','login'],true)){http_response_code(422);$error='Selecione seu nome na busca novamente.';$selected=null;}
  else{
   $playerToken=matchPresenceToken($pdo,(int)$sharedMatch['id'],$selected,matchPresenceKey($pdo));$selectedTarget=matchPresenceTarget($pdo,$playerToken);
   if(!matchPresenceAccountAvailable($pdo,$selectedTarget)){
    if(is_file(PROJECT_PATH.'/web/solicitar-acesso.php'))$requestUrl=PROJECT_URL.'/solicitar-acesso.php?t='.rawurlencode($playerToken);
   }elseif($action==='login'){
    $attemptKey=hash('sha256',PROJECT_URL);$attempts=$_SESSION['presence_login_attempts'][$attemptKey]??['count'=>0,'until'=>0];if($attempts['until']<time())$attempts=['count'=>0,'until'=>time()+300];
    if($attempts['count']>=8){http_response_code(429);$error='Muitas tentativas. Aguarde alguns minutos e tente novamente.';}
    else{
     $password=is_string($_POST['password']??null)?$_POST['password']:'';$q=$pdo->prepare("SELECT id,password,must_change_password FROM project_users WHERE id=? AND status='active' AND role IN ('PLAYER','FINANCE')");$q->execute([$selected['user_id']]);$account=$q->fetch(PDO::FETCH_ASSOC);
     if(!$account||strlen($password)>4096||!password_verify($password,$account['password'])){http_response_code(422);$error='Senha inválida. Confira se selecionou seu nome.';$attempts['count']++;$_SESSION['presence_login_attempts'][$attemptKey]=$attempts;}
     else{unset($_SESSION['presence_login_attempts'][$attemptKey]);session_regenerate_id(true);$_SESSION['project_user_id']=(int)$account['id'];matchPresenceRemember($playerToken);header('Location: '.PROJECT_URL.((int)$account['must_change_password']===1?'/admin/change-password.php':'/presenca.php?t='.rawurlencode($playerToken)));exit;}
    }
   }
  }
 }
}
$esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$title='Confirmar presença';ob_start(); ?>
<main class="c-auth-layout"><section class="c-auth-card presence-entry"><h1 class="c-auth-title">Confirmar presença</h1>
<p class="entry-match"><?= $esc($sharedMatch['participant_a'].' × '.($sharedMatch['participant_b']?:'Adversário')) ?></p><p class="c-auth-subtitle"><?= empty($sharedMatch['match_date'])?'Data e hora a definir':$esc(date('d/m/Y · H:i',strtotime($sharedMatch['match_date']))) ?><br><?= $esc($sharedMatch['venue']?:'Local a definir') ?></p>
<?php if(!$entryEnabled): ?><p role="status"><?= $esc($message) ?></p>
<?php else: ?>
<?php if($error): ?><p role="alert" class="entry-error"><?= $esc($error) ?></p><?php endif; ?>
<?php if($selected): ?>
<p class="entry-selected"><?= $esc($selected['name']) ?><?php if($selected['nickname']): ?><br><small><?= $esc($selected['nickname']) ?></small><?php endif; ?></p>
<?php if($requestUrl): ?><p>Você ainda não tem acesso ativo. Solicite acesso para o administrador conferir.</p><a class="c-auth-btn entry-link" href="<?= $esc($requestUrl) ?>">Solicitar acesso</a>
<?php elseif(!matchPresenceAccountAvailable($pdo,$selectedTarget)): ?><p>Para conferir seu acesso, fale com o administrador do time.</p>
<?php else: ?><form class="c-auth-form" method="post" action="<?= $esc($entryUrl) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="login"><input type="hidden" name="player_id" value="<?= (int)$selected['id'] ?>"><input type="hidden" name="username" autocomplete="username" value="<?= $esc($selected['name']) ?>"><div class="c-auth-input"><label for="presence-password">Senha</label><input id="presence-password" name="password" type="password" autocomplete="current-password" required maxlength="4096" autofocus></div><button class="c-auth-btn">Entrar</button></form><?php endif; ?>
<div class="c-auth-link"><a href="<?= $esc($entryUrl) ?>">Escolher outro nome</a></div>
<?php else: ?>
<form class="c-auth-form" method="post" action="<?= $esc($entryUrl) ?>" id="presence-player-form"><?= csrf_field() ?><input type="hidden" name="action" value="select"><div class="c-auth-input"><label for="presence-player-search">Jogador</label><input id="presence-player-search" type="search" placeholder="Digite seu nome ou apelido" autocomplete="off" minlength="2" maxlength="80" aria-describedby="presence-search-status"></div><p id="presence-search-status" role="status" aria-live="polite">Digite pelo menos duas letras e selecione seu nome.</p><div id="presence-player-results" aria-label="Jogadores encontrados"></div><noscript>Ative o JavaScript para buscar seu nome ou peça ao administrador para registrar sua resposta.</noscript></form>
<?php endif; endif; ?>
</section></main>
<style>.presence-entry{overflow-wrap:anywhere}.presence-entry label{display:block;text-align:left;margin-bottom:6px}.presence-entry input{min-width:0;box-sizing:border-box;width:100%;min-height:44px}.entry-match,.entry-selected{font-weight:600;line-height:1.5;margin:16px 0}.entry-selected small{font-weight:400}.presence-entry p{line-height:1.5}.presence-entry .entry-error{color:#fda4af}.entry-link{display:flex;align-items:center;justify-content:center;text-decoration:none;min-height:44px;box-sizing:border-box}.presence-entry #presence-search-status{font-size:.85rem;color:var(--text-secondary)}#presence-player-results{display:grid;gap:8px}#presence-player-results button{min-height:48px;padding:10px;text-align:left;border:1px solid var(--border-color);border-radius:8px;background:var(--bg-card);color:var(--text-primary);cursor:pointer;white-space:normal;overflow-wrap:anywhere}#presence-player-results button:focus-visible{outline:2px solid #3b82f6;outline-offset:2px}</style>
<script>
(()=>{const input=document.getElementById('presence-player-search');if(!input)return;const results=document.getElementById('presence-player-results'),status=document.getElementById('presence-search-status');let timer,controller;
input.addEventListener('input',()=>{clearTimeout(timer);controller?.abort();results.replaceChildren();const term=input.value.trim();if(term.length<2){status.textContent='Digite pelo menos duas letras e selecione seu nome.';return;}status.textContent='Buscando…';timer=setTimeout(async()=>{controller=new AbortController();try{const url=new URL(document.getElementById('presence-player-form').getAttribute('action'),window.location.href);url.searchParams.set('action','search');url.searchParams.set('q',term);const response=await fetch(url,{signal:controller.signal,credentials:'same-origin',cache:'no-store'});if(!response.ok)throw Error();const data=await response.json();if(input.value.trim()!==term)return;results.replaceChildren();for(const player of data.players){const button=document.createElement('button');button.type='submit';button.name='player_id';button.value=player.id;button.textContent=player.name+(player.nickname?' · '+player.nickname:'');results.append(button);}status.textContent=data.players.length?'Selecione seu nome.':'Nenhum jogador encontrado. Confira o nome ou fale com o administrador.';}catch(error){if(error.name!=='AbortError')status.textContent='Não foi possível buscar. Tente novamente.';}},250);});document.getElementById('presence-player-form').addEventListener('submit',event=>{if(!event.submitter?.name)event.preventDefault();});})();
</script>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_auth.php';
