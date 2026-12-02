<?php
if (!defined('PROJECT_PATH') || !$agendaCanEdit) return;
if (matchAgendaTraining($match)) { require __DIR__.'/training_selection_actions.php'; return; }
$onField = ($player['lineup_status'] ?? '') === 'starter';
$onBench = ($player['lineup_status'] ?? '') === 'reserve';
$benchFull = count($reservePlayers) >= $reserveLimit;
?>
<?php if (!$onField): ?>
<details class="lineup-field-choice">
<summary>Colocar no campo</summary>
<form action="<?= PROJECT_URL ?>/admin/partidas/lineup_store.php?id=<?= $id ?>" method="POST" class="c-lineup-scale-form lineup-selection-field">
    <?= csrf_field(); ?>
    <input type="hidden" name="player_id" value="<?= (int)$player['id'] ?>">
    <input type="hidden" name="selection" value="starter">
    <select name="override_position_id" class="c-lineup-position-select" aria-label="Posição de <?= htmlspecialchars($player['name']) ?> nesta partida">
        <option value="">Posição do jogador</option>
        <?php foreach ($groupedPositions as $groupLabel => $groupPositions): ?>
            <optgroup label="<?= htmlspecialchars($groupLabel) ?>">
                <?php foreach ($groupPositions as $position): ?>
                    <option value="<?= (int)$position['id'] ?>"><?= htmlspecialchars($position['code'].' - '.$position['name']) ?></option>
                <?php endforeach; ?>
            </optgroup>
        <?php endforeach; ?>
    </select>
    <button class="c-btn-secondary">Confirmar no campo</button>
</form>
</details>
<?php endif; ?>
<?php if (!$onBench): ?>
<form action="<?= PROJECT_URL ?>/admin/partidas/lineup_store.php?id=<?= $id ?>" method="POST">
    <?= csrf_field(); ?>
    <input type="hidden" name="player_id" value="<?= (int)$player['id'] ?>">
    <input type="hidden" name="selection" value="reserve">
    <button class="c-btn-secondary"<?= $benchFull ? ' disabled title="Banco completo. Retire um reserva ou ajuste o limite em Configurar Time."' : '' ?>>Colocar no banco</button>
</form>
<?php endif; ?>
<?php if (!empty($player['lineup_id'])): ?>
<form action="<?= PROJECT_URL ?>/admin/partidas/lineup_remove.php?id=<?= (int)$player['lineup_id'] ?>" method="POST">
    <?= csrf_field(); ?><button class="c-btn-secondary">Retirar da convocação</button>
</form>
<?php endif; ?>
<?php if(!empty($agendaFlow)): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/partidas/availability.php?id=<?= $id ?>">Atualizar resposta</a><?php elseif(($player['presence_status']??'')!=='declined'): ?>
<form action="<?= PROJECT_URL ?>/admin/partidas/lineup_presence.php?id=<?= $id ?>" method="POST">
    <?= csrf_field(); ?>
    <input type="hidden" name="player_id" value="<?= (int)$player['id'] ?>">
    <input type="hidden" name="presence" value="declined">
    <button class="c-btn-secondary">Não vai</button>
</form>
<?php endif; ?>
