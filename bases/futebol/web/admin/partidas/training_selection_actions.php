<?php if (!defined('PROJECT_PATH') || !$agendaCanEdit) return;
$currentTeam=$player['lineup_team']??'team_1';
$trainingLabels=['team_1'=>$match['participant_a'],'team_2'=>$match['participant_b']]; ?>
<details class="lineup-field-choice"><summary>Colocar no campo</summary>
<form action="<?= PROJECT_URL ?>/admin/partidas/lineup_store.php?id=<?= $id ?>" method="post" class="lineup-selection-field">
    <?= csrf_field(); ?><input type="hidden" name="player_id" value="<?= (int)$player['id'] ?>"><input type="hidden" name="selection" value="starter">
    <label>Time<select name="lineup_team" class="c-lineup-position-select"><?php foreach($trainingLabels as$key=>$label): ?><option value="<?= $key ?>" <?= $key===$currentTeam?'selected':'' ?>><?= htmlspecialchars($label) ?></option><?php endforeach; ?></select></label>
    <label>Posição<select name="override_position_id" class="c-lineup-position-select"><option value="">Posição do jogador</option><?php foreach($groupedPositions as$label=>$positions): ?><optgroup label="<?= htmlspecialchars($label) ?>"><?php foreach($positions as$position): ?><option value="<?= (int)$position['id'] ?>"><?= htmlspecialchars($position['code'].' · '.$position['name']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></label>
    <button class="c-btn-secondary">Confirmar no campo</button>
</form></details>
<details class="lineup-field-choice"><summary>Colocar no banco</summary>
<form action="<?= PROJECT_URL ?>/admin/partidas/lineup_store.php?id=<?= $id ?>" method="post" class="lineup-selection-field">
    <?= csrf_field(); ?><input type="hidden" name="player_id" value="<?= (int)$player['id'] ?>"><input type="hidden" name="selection" value="reserve">
    <label>Time<select name="lineup_team" class="c-lineup-position-select"><?php foreach($trainingLabels as$key=>$label): ?><option value="<?= $key ?>" <?= $key===$currentTeam?'selected':'' ?>><?= htmlspecialchars($label) ?></option><?php endforeach; ?></select></label>
    <button class="c-btn-secondary">Confirmar no banco</button>
</form></details>
<?php if(!empty($player['lineup_id'])): ?><form method="post" action="<?= PROJECT_URL ?>/admin/partidas/lineup_remove.php?id=<?= (int)$player['lineup_id'] ?>"><?= csrf_field(); ?><button class="c-btn-secondary">Retirar da convocação</button></form><?php endif; ?>
<?php if(!empty($agendaFlow)): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/partidas/availability.php?id=<?= $id ?>">Atualizar resposta</a><?php elseif(($player['presence_status']??'')!=='declined'): ?><form method="post" action="<?= PROJECT_URL ?>/admin/partidas/lineup_presence.php?id=<?= $id ?>"><?= csrf_field(); ?><input type="hidden" name="player_id" value="<?= (int)$player['id'] ?>"><input type="hidden" name="presence" value="declined"><button class="c-btn-secondary">Não vai</button></form><?php endif; ?>
