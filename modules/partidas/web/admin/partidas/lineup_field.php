<?php
declare(strict_types=1);

if (!function_exists('renderMatchLineupField')) {
    function renderMatchLineupField(array $slots, array $fieldPlayers, bool $editable=true, bool $interactive=false, int $selfPlayerId=0): void
    {
        ?>
        <div class="c-lineup-field">
            <?php if($editable): ?><label class="match-hide-x"><input type="checkbox" data-match-hide-x> Ocultar x</label><?php endif; ?>
            <span class="c-field-line c-field-mid"></span>
            <span class="c-field-circle c-field-circle-center"></span>
            <span class="c-field-spot c-field-spot-center"></span>
            <span class="c-field-spot c-field-spot-top"></span>
            <span class="c-field-spot c-field-spot-bottom"></span>
            <span class="c-field-box c-field-box-top"></span>
            <span class="c-field-box c-field-box-bottom"></span>
            <span class="c-field-goal c-field-goal-top"></span>
            <span class="c-field-goal c-field-goal-bottom"></span>
            <span class="c-lineup-small-box c-lineup-small-box--top" aria-hidden="true"></span><span class="c-lineup-small-box c-lineup-small-box--bottom" aria-hidden="true"></span><span class="c-lineup-penalty-arc c-lineup-penalty-arc--top" aria-hidden="true"></span><span class="c-lineup-penalty-arc c-lineup-penalty-arc--bottom" aria-hidden="true"></span>
            <?php foreach ($slots as $positionKey => $positionSlots): ?>
                <?php foreach ($positionSlots as $slotIndex => $slot): ?>
                    <?php $occupied=false;foreach($fieldPlayers as $member)if(($member['slot_group']??'')===$positionKey&&(int)($member['slot_index']??-1)===(int)$slotIndex){$occupied=true;break;}if($occupied)continue; ?>
                    <span class="c-lineup-position-slot" style="left:<?= (int)$slot['x'] ?>%;top:<?= (int)$slot['y'] ?>%;">
                        <?= htmlspecialchars(matchLineupFieldPosition($slots, ['slot_group'=>$positionKey, 'slot_index'=>$slotIndex])) ?>
                    </span>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <?php foreach ($fieldPlayers as $player): ?>
                <div class="c-lineup-token<?= $selfPlayerId>0&&(int)$player['player_id']===$selfPlayerId?' is-self':'' ?>" <?php if($interactive): ?>role="button" tabindex="0" aria-label="Selecionar <?= htmlspecialchars($player['player_name']) ?>" data-field-player="<?= (int)$player['player_id'] ?>" data-player-name="<?= htmlspecialchars($player['player_name']) ?>"<?php endif; ?> style="left:<?= (int)$player['x'] ?>%;top:<?= (int)$player['y'] ?>%;">
                    <?= matchLineupAvatar($player['avatar'] ?? null, $player['player_name'], 'c-lineup-token-avatar') ?>
                    <strong><?= htmlspecialchars($player['player_name']) ?></strong>
                    <small><?= htmlspecialchars(matchLineupFieldPosition($slots, $player)) ?></small>
                    <?php if($selfPlayerId>0&&(int)$player['player_id']===$selfPlayerId): ?><span class="player-lineup-self">Você</span><?php endif; ?>
                    <?php if($editable): ?><form action="<?= PROJECT_URL ?>/admin/partidas/lineup_remove.php?id=<?= (int)$player['id'] ?>" method="POST">
                        <?= csrf_field(); ?>
                        <button title="Remover do campo">x</button>
                    </form><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }
}

