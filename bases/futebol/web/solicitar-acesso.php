<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap/project_bootstrap.php';require_once __DIR__.'/admin/jogadores/access_request_helpers.php';
header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
$method=$_SERVER['REQUEST_METHOD']??'GET';if(!in_array($method,['GET','POST'],true)){http_response_code(405);exit('Método inválido.');}
$token=is_string($_GET['t']??null)?$_GET['t']:'';$target=matchPresenceTarget($pdo,$token);$player=$target?playerAccessRequestPlayer($pdo,$target):null;$message='';$error='';$showForm=false;$account=null;$accountUsable=false;$pending=null;$old=['name'=>'','username'=>''];$formKey=hash('sha256',PROJECT_URL.'|'.$token);
if(!$player){http_response_code(404);$message='Este link não está disponível. Peça ao administrador uma lista atualizada.';}
elseif(!playerAccessFeatureEnabled()){$message='O acesso dos jogadores não está liberado no momento. Fale com o administrador do time.';}
else{
 $account=playerAccessRequestAccount($pdo,$player);
 if($account){$accountUsable=$account['status']==='active'&&in_array($account['role'],['PLAYER','FINANCE'],true)&&(int)$player['user_id']===(int)$account['id'];$message=$account['status']!=='active'?'Este cadastro já possui uma conta. Para tratar esse acesso, fale diretamente com o administrador do time; não crie outra conta.':($accountUsable?'Este cadastro já possui uma conta. Entre para confirmar presença. Se esqueceu a senha, fale com o administrador ou use a recuperação de senha.':'Este cadastro já está relacionado a uma conta. Peça ao administrador para conferir o vínculo; não crie outra conta.');}
 elseif(!playerAccessRequestInstalled($pdo)){$message='Peça ao administrador para preparar as solicitações de acesso.';}
 else{
  if($method==='POST'){
   csrf_verify();foreach(['name','username']as$field)if(is_string($_POST[$field]??null))$old[$field]=mb_substr($_POST[$field],0,100);
   try{$nonce=$_SESSION['player_access_form'][$formKey]??null;$posted=is_string($_POST['submission_key']??null)?$_POST['submission_key']:'';if(!$nonce||($nonce['expires']??0)<time()||!hash_equals($nonce['key'],$posted))throw new DomainException('O formulário expirou. Confira os dados e envie novamente.');playerAccessRequestSubmit($pdo,$_POST,$posted,$token);header('Location: '.PROJECT_URL.'/solicitar-acesso.php?t='.rawurlencode($token));exit;}
   catch(Throwable $e){http_response_code(422);$error=$e instanceof DomainException?$e->getMessage():'Não foi possível enviar agora. Tente novamente ou fale com o administrador.';}
  }
  $pending=playerAccessRequestPending($pdo,(int)$player['id']);
  if($pending){$message='Sua solicitação está aguardando a conferência do administrador. O acesso só será liberado após a aprovação. Depois, use Confirmar presença na lista do WhatsApp.';unset($_SESSION['player_access_form'][$formKey]);}
  else{$showForm=true;if(empty($_SESSION['player_access_form'][$formKey])||$_SESSION['player_access_form'][$formKey]['expires']<time())$_SESSION['player_access_form'][$formKey]=['key'=>bin2hex(random_bytes(32)),'expires'=>time()+1800];}
 }
}
$esc=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');$title='Solicitar acesso';ob_start(); ?>
<main class="c-auth-layout"><section class="c-auth-card access-request"><h1 class="c-auth-title">Solicitar acesso</h1>
<?php if($message): ?><p class="access-note" role="status"><?= $esc($message) ?></p><?php endif; ?><?php if($error): ?><p class="access-note" role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if($showForm): ?><p class="c-auth-subtitle">Preencha seus dados. O administrador confere sua identidade e vincula o acesso ao cadastro que já existe no elenco.</p>
<form method="post" action="<?= PROJECT_URL ?>/solicitar-acesso.php?t=<?= rawurlencode($token) ?>" class="c-auth-form"><?= csrf_field() ?><input type="hidden" name="submission_key" value="<?= $esc($_SESSION['player_access_form'][$formKey]['key']) ?>">
<div class="c-auth-input"><label for="access-name">Nome</label><input id="access-name" name="name" autocomplete="name" maxlength="100" required value="<?= $esc($old['name']) ?>"></div>
<div class="c-auth-input"><label for="access-username">Usuário</label><input id="access-username" name="username" autocomplete="username" minlength="3" maxlength="30" pattern="[a-z0-9._-]{3,30}" required value="<?= $esc($old['username']) ?>"></div>
<div class="c-auth-input"><label for="access-password">Senha</label><input id="access-password" name="password" type="password" autocomplete="new-password" minlength="6" maxlength="72" required></div>
<button class="c-auth-btn" type="submit">Enviar solicitação</button></form><p class="access-note">O envio não confirma presença nem libera acesso automaticamente.</p><?php endif; ?>
<?php if($accountUsable): ?><div class="c-auth-link"><a href="<?= PROJECT_URL ?>/presenca.php?t=<?= rawurlencode($token) ?>">Já tenho acesso: entrar</a></div><div class="c-auth-link"><a href="<?= PROJECT_URL ?>/admin/forgot-password.php">Recuperar senha</a></div><?php endif; ?>
</section></main><style>.access-request{overflow-wrap:anywhere}.access-note{line-height:1.6;margin:16px 0;color:var(--text-secondary)}.access-request label{display:block;text-align:left;margin-bottom:6px;font-size:.9rem}.access-request input{min-width:0}.access-request .c-auth-btn{min-height:48px}</style>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_auth.php';
