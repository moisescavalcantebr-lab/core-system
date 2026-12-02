<?php
if(!isset($rosterPlan,$confirmationDigest)){http_response_code(404);exit;}
$title='Confirmar ajuste do time';ob_start();
?>
<div class="c-page"><div class="c-page-header"><h1 class="c-page-title">Confirmar ajuste do time</h1></div><div class="c-page-content"><section class="c-card">
<p><?= count($rosterPlan['removed']) ?> jogador(es) voltarão aos Disponíveis com a nova configuração:</p>
<ul><?php foreach($rosterPlan['removed']as$member): ?><li><?= htmlspecialchars($member['team'].' · '.$member['role'].' · '.$member['name']) ?></li><?php endforeach; ?></ul>
<p>As posições mantidas continuam ocupadas. No banco, permanecem os primeiros adicionados até o novo limite. As escalações de partidas já salvas e o financeiro permanecem preservados.</p>
<form method="POST" action="<?= PROJECT_URL ?>/admin/meu_time/save.php">
<?= csrf_field() ?>
<?php
$allowed=['name','short_name','starters_count','reserves_count','custom_slots','city','venue','responsible_name','time_1_name','time_2_name','friendly_cards_enabled'];
foreach($allowed as$key){$value=$_POST[$key]??null;if(is_array($value)&&$key==='custom_slots'){foreach($value as$code=>$selected)if(is_scalar($selected))echo '<input type="hidden" name="'.htmlspecialchars('custom_slots['.$code.']').'" value="'.htmlspecialchars((string)$selected).'">';}elseif(is_scalar($value))echo '<input type="hidden" name="'.htmlspecialchars($key).'" value="'.htmlspecialchars((string)$value).'">';}
?>
<input type="hidden" name="roster_adjustment_confirmation" value="<?= htmlspecialchars($confirmationDigest) ?>">
<div style="display:flex;flex-wrap:wrap;gap:10px"><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/meu_time/config.php">Voltar às configurações</a><button type="submit" class="c-btn-secondary">Confirmar e salvar</button></div>
</form></section></div></div>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php'; ?>
