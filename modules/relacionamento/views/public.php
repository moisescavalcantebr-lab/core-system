<?php
header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
$heading=['signup'=>'Receba novidades','confirm'=>'Confirme sua inscrição','unsubscribe'=>'Cancelar inscrição'][$action];
$request=$action==='signup'&&$message===''?relationshipRequest($pdo,0):null;
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $heading ?></title><link rel="stylesheet" href="<?= PROJECT_URL ?>/assets/relacionamento/style.css"><script src="<?= PROJECT_URL ?>/assets/relacionamento/actions.js" defer></script></head><body class="relationship-public"><main class="relationship"><p class="relationship-label">Laboratório · prévia local</p><h1><?= $heading ?></h1>
<?php if($message): ?><p role="status"><?= relationshipEscape($message) ?></p><?php elseif($error): ?><p role="alert"><?= relationshipEscape($error) ?></p><?php endif; ?>
<?php if($message===''): ?>
<?php if($action==='signup'&&$request): ?><p>Escolha receber conteúdos e recomendações por e-mail. Confirme sua inscrição antes de entrar na sequência. Neste ambiente, mensagens ficam apenas em prévia local.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="relationship_form" value="<?= $request['token'] ?>"><div class="relationship-trap" aria-hidden="true"><label>Site<input name="website" tabindex="-1" autocomplete="off"></label></div>
<label>Nome<input class="c-input" name="name" maxlength="140" autocomplete="name"></label><label>E-mail<input class="c-input" name="email" type="email" maxlength="180" autocomplete="email" required></label>
<label class="relationship-check"><input type="checkbox" name="relationship_consent" value="1" required><span><?= relationshipEscape($request['text']) ?></span></label><button class="c-btn-primary">Solicitar inscrição</button></form>
<?php elseif($action==='signup'): ?><p>As inscrições estão pausadas. Tente novamente mais tarde.</p>
<?php else: ?><p><?= $action==='confirm'?'Pressione o botão para confirmar que deseja receber as mensagens.':'Pressione o botão para cancelar sua inscrição e as mensagens pendentes.' ?></p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="token" value="" data-relationship-token><button class="c-btn-primary" data-relationship-submit disabled><?= $action==='confirm'?'Confirmar inscrição':'Cancelar inscrição' ?></button><p data-relationship-missing>Abra esta página pelo link completo recebido.</p></form><?php endif; ?><?php endif; ?>
<p><a href="<?= PROJECT_URL ?>/relationship-signup.php">Página de inscrição</a></p></main></body></html>
