<?php if(!defined('PROJECT_PATH')){http_response_code(404);exit;} ?>
<form method="post" class="project-data-form"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $operation ?>"><input type="hidden" name="request_key" value="<?= htmlspecialchars($state['review']['key']) ?>">
<label class="project-data-check"><input type="checkbox" name="confirmed" value="1" required> Entendi que os dados atuais dos módulos serão substituídos ou apagados.</label>
<label class="project-data-check"><input type="checkbox" name="finance_ack" value="1" required> Conferi os valores financeiros. A operação não movimenta dinheiro real.</label>
<label class="project-data-check"><input type="checkbox" name="backup_ack" value="1" required> Fiz o backup ou decidi continuar sem salvar os dados atuais.</label>
<label>Digite <?= $operation==='reset'?'REINICIAR PROJETO':'RESTAURAR BACKUP' ?><input class="c-input" name="phrase" required autocomplete="off"></label>
<label>Senha atual do admin<input class="c-input" type="password" name="password" autocomplete="current-password" required></label>
<button class="c-btn-secondary"><?= $button ?></button></form>
