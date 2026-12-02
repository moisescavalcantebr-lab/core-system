<?php if (!defined('PROJECT_PATH')) return;
$benchMembers=$resolved['teams'][$formationKey]['reserves']; ?>
<section class="c-team-bench" data-bench-key="<?= $formationKey ?>" aria-label="Banco de <?= htmlspecialchars(teamFormationName($team,$formationKey)) ?>">
    <header><h4>Banco</h4><span><?= count($benchMembers) ?>/<?= $reservesCount ?></span></header>
    <div class="c-team-bench-grid">
        <?php foreach ($benchMembers as $member):
            $player=array_merge($member,['id'=>(int)$member['player_id'],'name'=>$member['player_name']]);
            $benchKey=$formationKey;
            require __DIR__.'/player_options.php';
        endforeach; $benchKey=null; ?>
    </div>
</section>
