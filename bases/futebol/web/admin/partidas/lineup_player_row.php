<?php
if (!defined('PROJECT_PATH')) return;
$lineupStatus = (string)($player['lineup_status'] ?? '');
$presence = (string)($player['presence_status'] ?? 'pending');
$needsPresence=($confirmedOnly??false)&&empty($player['lineup_id'])&&($player['availability_status']??($availabilityResponses[$player['id']]??''))!=='confirmed';
$rowAction = $lineupStatus === '' ? 'Escalar' : 'Ações';
?>
<?php if ($agendaCanEdit): ?>
<details class="lineup-player-row" name="lineup-player-actions" data-lineup-player="<?= (int)$player['id'] ?>">
    <summary class="lineup-row-summary">
<?php else: ?>
<article class="lineup-player-row" data-lineup-player="<?= (int)$player['id'] ?>">
    <div class="lineup-row-summary">
<?php endif; ?>
        <?= matchLineupAvatar($player['avatar'] ?? null, $player['name'], 'c-lineup-avatar') ?>
        <div class="lineup-row-identity"><strong><?= htmlspecialchars($player['name']) ?></strong><small><?= htmlspecialchars(matchLineupPositionDisplay($player['position_code'] ?? null)) ?><?php if(matchAgendaTraining($match)&&in_array($player['lineup_team']??'',['team_1','team_2'],true)): ?> · <?= htmlspecialchars($match[$player['lineup_team']==='team_1'?'participant_a':'participant_b']) ?><?php endif; ?></small><?php if(isset($confirmedOnly)): ?><small>Resposta: <?= matchAvailabilityLabel($availabilityResponses[$player['id']]??null) ?></small><?php endif; ?></div>
        <?php if ($agendaCanEdit): ?><span class="lineup-row-trigger"><?= $rowAction ?> <span aria-hidden="true">▾</span></span><?php endif; ?>
<?php if ($agendaCanEdit): ?>
    </summary>
    <div class="lineup-row-options"><?php if($needsPresence): ?><p>Registre Vai para disponibilizar este jogador ou altere o filtro para todo o elenco.</p><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/partidas/availability.php?id=<?= $id ?>">Atualizar resposta</a><?php else: require __DIR__.'/lineup_selection_actions.php'; endif; ?></div>
</details>
<?php else: ?>
    </div>
</article>
<?php endif; ?>
