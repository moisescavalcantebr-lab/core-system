<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap/project_bootstrap.php';require_once __DIR__.'/admin/partidas/presence_links.php';
header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
$token=is_string($_GET['t']??null)?$_GET['t']:'';$target=matchPresenceTarget($pdo,$token);$message='';$heading='Confirmação de presença';$matchInfo=null;$notice='';$error='';$accessRequestUrl='';
if(!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','POST'],true)){http_response_code(405);exit('Método inválido.');}
if(!$target&&($sharedMatch=matchPresenceSharedTarget($pdo,$token))){require __DIR__.'/admin/partidas/presence_entry.php';exit;}
if(!$target){http_response_code(404);$message='Este link não está disponível. Peça ao administrador uma lista atualizada.';}
elseif(!function_exists('footballPlanIsFree')||footballPlanIsFree()){$message='O acesso do jogador não está disponível neste plano. Fale com o administrador do time.';}
elseif(!matchPresenceAccountAvailable($pdo,$target)){
 $message='Você ainda não tem acesso ativo para responder. Solicite acesso e aguarde a aprovação do administrador.';
 if($target['status']==='active'&&is_file(__DIR__.'/solicitar-acesso.php'))$accessRequestUrl=PROJECT_URL.'/solicitar-acesso.php?t='.rawurlencode($token);
}
else{
 $user=projectUser();
 if(!$user||$user['status']!=='active'){unset($_SESSION['project_user_id']);matchPresenceRemember($token);header('Location: '.PROJECT_URL.'/admin/login.php');exit;}
 if((int)$user['id']!==(int)$target['user_id']){http_response_code(403);$message='Este link pertence a outro jogador. Abra o link do seu nome. Se estiver na conta de outra pessoa, saia dela e entre com a sua conta.';}
 elseif((int)$user['must_change_password']===1){matchPresenceRemember($token);header('Location: '.PROJECT_URL.'/admin/change-password.php');exit;}
 else{
  matchPresenceForget();require_once __DIR__.'/admin/partidas/availability_helpers.php';$noticeKey=hash('sha256',PROJECT_URL);$saved=$_SESSION['match_presence_notice'][$noticeKey]??null;
  if($saved&&($saved['token']??'')===$token){$notice=(string)$saved['message'];unset($_SESSION['match_presence_notice'][$noticeKey]);}
  if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
   csrf_verify();
   try{matchAvailabilityWrite($pdo,(int)$target['match_id'],(int)$target['id'],(string)($_POST['status']??''),(int)$user['id'],'player');$_SESSION['match_presence_notice'][$noticeKey]=['token'=>$token,'message'=>'Sua resposta foi registrada.'];header('Location: '.PROJECT_URL.'/presenca.php?t='.rawurlencode($token));exit;}
   catch(DomainException $e){http_response_code(422);$error=$e->getMessage();}
  }
  $matchInfo=matchAvailabilityMatch($pdo,(int)$target['match_id']);$settings=matchAvailabilitySettings($pdo,(int)$target['match_id']);$response=matchAvailabilityResponse($pdo,(int)$target['match_id'],(int)$target['id']);$linked=matchAvailabilityFinancialLinked($pdo,(int)$target['match_id'],(int)$target['id']);$canAnswer=matchAvailabilityOpen($matchInfo,$settings)&&!$linked;
 }
}
$esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$title=$heading;ob_start(); ?>
<main class="c-auth-layout"><section class="c-auth-card presence-quick"><h1 class="c-auth-title"><?= $esc($heading) ?></h1>
<?php if($matchInfo): ?>
<p class="presence-teams"><?= $esc($matchInfo['participant_a'].' × '.($matchInfo['participant_b']?:'Adversário')) ?></p><p class="c-auth-subtitle"><?= !empty($matchInfo['match_date'])?$esc(date('d/m/Y · H:i',strtotime($matchInfo['match_date']))):'Data e hora a definir' ?><br><?= $esc($matchInfo['venue']?:'Local a definir') ?></p>
<?php if($notice): ?><p class="presence-notice" role="status"><?= $esc($notice) ?></p><?php endif; ?><?php if($error): ?><p class="presence-notice" role="alert"><?= $esc($error) ?></p><?php endif; ?>
<p class="presence-answer">Sua resposta: <strong><?= $esc(matchAvailabilityLabel($response['status']??null)) ?></strong></p>
<?php if($canAnswer): ?><form method="post" action="<?= PROJECT_URL ?>/presenca.php?t=<?= rawurlencode($token) ?>" class="c-auth-form presence-buttons"><?= csrf_field() ?><button class="c-auth-btn" name="status" value="confirmed">Vou</button><button class="c-auth-btn presence-no" name="status" value="declined">Não vou</button></form>
<?php elseif($linked): ?><p class="presence-note">Para alterar sua resposta, fale com o administrador.</p><?php else: ?><p class="presence-note"><?= $matchInfo['status']==='canceled'?'Esta partida foi cancelada.':'As confirmações estão encerradas ou ainda não foram abertas pelo administrador.' ?></p><?php endif; ?>
<p class="presence-note">Você pode fechar esta página após responder.</p>
<?php else: ?><p class="presence-note" role="status"><?= $esc($message) ?></p><?php if($accessRequestUrl): ?><div class="presence-access"><a class="c-auth-btn" href="<?= $esc($accessRequestUrl) ?>">Solicitar acesso</a></div><?php endif; ?><?php if(!empty($_SESSION['project_user_id'])): ?><div class="c-auth-link"><a href="<?= $esc(projectDashboardUrl()) ?>">Voltar à minha área</a></div><?php else: ?><div class="c-auth-link"><a href="<?= PROJECT_URL ?>/admin/login.php">Já tenho acesso: entrar</a></div><?php endif; ?><?php endif; ?>
</section></main>
<style>.presence-quick{overflow-wrap:anywhere}.presence-access{margin-top:20px}.presence-access .c-auth-btn{display:flex;justify-content:center;align-items:center;min-height:44px;text-decoration:none;box-sizing:border-box}.presence-teams{font-weight:600;line-height:1.5;margin:16px 0 8px}.presence-answer{margin:20px 0}.presence-buttons{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.presence-buttons .c-auth-btn{min-width:0;min-height:48px;white-space:normal}.presence-buttons .presence-no{background:var(--bg-card);color:var(--text-primary);border:1px solid var(--border-color)}.presence-note,.presence-notice{line-height:1.6;margin:16px 0 0}.presence-note{color:var(--text-secondary);font-size:.9rem}.presence-notice{padding:10px;border:1px solid var(--border-color);border-radius:8px}</style>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_auth.php';
