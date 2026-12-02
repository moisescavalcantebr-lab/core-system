<?php if (!defined('PROJECT_PATH')) return; ?>
<details class="c-team-available-player" data-player-id="<?= (int)$player['id'] ?>">
                                                <summary title="<?= htmlspecialchars($player['name'].' - '.teamPositionDisplay($player['position_code'] ?? null)) ?>" aria-label="Escalar <?= htmlspecialchars($player['name']) ?>">
                                                    <?= teamAvatarHtml($player['avatar'] ?? null, $player['name'], 'c-team-avatar-initial') ?>
                                                    <strong class="c-team-available-name"><?= htmlspecialchars($player['name']) ?></strong>
                                                    <span class="c-team-available-position"><?= htmlspecialchars(teamPositionDisplay($player['position_code'] ?? null)) ?></span>
                                                </summary>
                                                <div class="c-team-available-menu">
                                                    <strong><?= htmlspecialchars($player['name']) ?></strong>
                                                    <small>Principal: <?= htmlspecialchars($player['position_name'] ?? 'Sem posicao') ?></small>
                                                    <form action="<?= PROJECT_URL ?>/admin/meu_time/roster_store.php" method="POST" data-assignment-form>
                                                        <?= csrf_field(); ?>
                                                        <input type="hidden" name="player_id" value="<?= (int)$player['id'] ?>">
                                                        <input type="hidden" name="roster_role" value="player">
                                                        <label>Time
                                                            <select name="team_key" class="c-input" data-assignment-team>
                                                                <?php foreach ($formationKeys as $targetKey): ?>
                                                                    <option value="<?= $targetKey ?>" <?= ($benchKey ?? null) === $targetKey ? 'selected' : '' ?> title="Adicionar ao <?= htmlspecialchars(teamFormationName($team, $targetKey)) ?>"><?= htmlspecialchars(teamFormationName($team, $targetKey)) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </label>
                                                        <label>Posição na formação
                                                            <select name="field_slot" class="c-input" required data-assignment-slot>
                                                                <option value="">Selecione uma posicao</option>
                                                                <?php $suggestedSlots = teamCandidateSlots($player, $fieldLimits, $teamType, $team['custom_slots_json'] ?? null); ?>
                                                                <?php foreach ($formationKeys as $targetKey): ?>
                                                                    <optgroup label="<?= htmlspecialchars(teamFormationName($team, $targetKey)) ?>" data-team="<?= $targetKey ?>">
                                                                        <?php foreach ($assignmentSlots as $slotKey => $assignmentSlot): ?>
                                                                            <?php if (isset($resolved['teams'][$targetKey]['occupied'][$slotKey])) continue; ?>
                                                                            <option value="<?= $slotKey ?>" data-suggested="<?= in_array([$assignmentSlot['group'], $assignmentSlot['index']], $suggestedSlots, true) && !teamIsReservePosition($player) ? '1' : '0' ?>"><?= htmlspecialchars($assignmentSlot['label']) ?></option>
                                                                        <?php endforeach; ?>
                                                                    </optgroup>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </label>
                                                        <label class="c-team-update-primary"><input type="checkbox" name="update_primary_position" value="1"> Atualizar também a posição principal</label>
                                                        <button type="submit" class="c-btn-secondary" data-assignment-submit>Escalar</button>
                                                    </form>
<?php foreach ($formationKeys as $bankTarget): if (($benchKey ?? null) === $bankTarget) continue;
    $otherReserves = array_filter($resolved['teams'][$bankTarget]['reserves'], static fn($member) => (int)$member['player_id'] !== (int)$player['id']);
    $bankFull = count($otherReserves) >= $reservesCount;
?>
<form action="<?= PROJECT_URL ?>/admin/meu_time/bench_store.php" method="POST" class="c-team-bench-action">
    <?= csrf_field(); ?><input type="hidden" name="player_id" value="<?= (int)$player['id'] ?>"><input type="hidden" name="team_key" value="<?= $bankTarget ?>">
    <button class="c-btn-secondary"<?= $bankFull ? ' disabled' : '' ?>><?= count($formationKeys) === 1 ? 'Definir como reserva' : 'Reserva · '.htmlspecialchars(teamFormationName($team,$bankTarget)) ?></button>
</form>
<?php endforeach; ?>
<?php if (!empty($benchKey)): ?>
<form action="<?= PROJECT_URL ?>/admin/meu_time/bench_store.php" method="POST" class="c-team-bench-action">
    <?= csrf_field(); ?><input type="hidden" name="action" value="remove"><input type="hidden" name="player_id" value="<?= (int)$player['id'] ?>"><input type="hidden" name="team_key" value="<?= $benchKey ?>">
    <button class="c-btn-secondary">Retirar do banco</button>
</form>
<?php endif; ?>
                                                </div>
                                            </details>
