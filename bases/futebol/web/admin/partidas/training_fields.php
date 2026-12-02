<?php
if (!defined('PROJECT_PATH') || !isset($trainingMatch)) return;
require_once __DIR__.'/lineup_field.php';
$trainingSetup=matchLineupFieldSetupForMatch($pdo,$trainingMatch);
$trainingQuery=$pdo->prepare("SELECT l.*,COALESCE(NULLIF(p.nickname,''),p.name) player_name,pp.code position_code,COALESCE(p.avatar,u.avatar) avatar
    FROM match_lineup l JOIN players p ON p.id=l.player_id LEFT JOIN player_positions pp ON pp.id=p.position_id LEFT JOIN project_users u ON u.id=p.user_id WHERE l.match_id=? ORDER BY l.id");
$trainingQuery->execute([(int)$trainingMatch['id']]);
$trainingTeams=['team_1'=>['name'=>$trainingMatch['participant_a'],'field'=>[],'bank'=>[]],'team_2'=>['name'=>$trainingMatch['participant_b'],'field'=>[],'bank'=>[]]];
foreach($trainingQuery->fetchAll(PDO::FETCH_ASSOC)as$trainingMember){
    $trainingKey=$trainingMember['lineup_team']??'';if(!isset($trainingTeams[$trainingKey]))continue;
    if($trainingMember['status']==='starter'){
        $trainingSlot=$trainingSetup['slots'][$trainingMember['slot_group']][(int)$trainingMember['slot_index']]??null;
        if($trainingSlot){$trainingMember['x']=$trainingSlot['x'];$trainingMember['y']=$trainingSlot['y'];$trainingTeams[$trainingKey]['field'][]=$trainingMember;}
    }else $trainingTeams[$trainingKey]['bank'][]=$trainingMember;
}
?>
<section class="prepared-lineup training-formation-grid" aria-label="Times e bancos do treino">
<?php foreach($trainingTeams as$trainingKey=>$trainingSide): ?>
    <article class="c-card training-team-panel" data-training-team="<?= $trainingKey ?>" data-team-name="<?= htmlspecialchars($trainingSide['name']) ?>">
        <h3><?= htmlspecialchars($trainingSide['name']) ?> <small><?= count($trainingSide['field']) ?> em campo</small></h3>
        <?php renderMatchLineupField($trainingSetup['slots'],$trainingSide['field'],!empty($trainingEditable),!empty($liveLineup)); ?>
        <section class="training-team-bank" aria-label="Banco de <?= htmlspecialchars($trainingSide['name']) ?>"><header><strong>Banco</strong><span><?= count($trainingSide['bank']) ?></span></header>
            <?php if(!$trainingSide['bank']): ?><p class="prepared-lineup-empty">Nenhum reserva escalado.</p><?php endif; ?>
            <div class="training-bank-grid"><?php foreach($trainingSide['bank'] as$trainingMember): ?>
            <<?= !empty($liveLineup)?'button type="button"':'div' ?> class="training-bank-player" <?php if(!empty($liveLineup)): ?>data-field-player="<?= (int)$trainingMember['player_id'] ?>" data-player-name="<?= htmlspecialchars($trainingMember['player_name']) ?>"<?php endif; ?>><?= matchLineupAvatar($trainingMember['avatar']??null,$trainingMember['player_name'],'training-bank-avatar') ?><strong><?= htmlspecialchars($trainingMember['player_name']) ?></strong><small><?= htmlspecialchars(matchLineupPositionDisplay($trainingMember['position_code'])) ?></small></<?= !empty($liveLineup)?'button':'div' ?>><?php endforeach; ?></div>
            <?php if(!empty($liveLineup)&&friendlyCardsEnabled($trainingMatch)):$trainingSideColumn=$trainingKey==='team_1'?'a':'b'; ?><div class="friendly-team-card-totals" aria-label="Cartões de <?= htmlspecialchars($trainingSide['name']) ?>"><?php foreach(['yellow'=>'Amarelos','red'=>'Vermelhos']as$color=>$label):$trainingColumn=$color.'_cards_'.$trainingSideColumn; ?><div><i aria-hidden="true"></i><small><?= $label ?></small><b data-live-total="<?= $trainingColumn ?>"><?= (int)($trainingMatch[$trainingColumn]??0) ?></b></div><?php endforeach; ?></div><?php endif; ?>
        </section>
    </article>
<?php endforeach; ?>
</section>
<style>
.training-formation-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;min-width:0}
.training-formation-grid .training-team-panel{display:grid;grid-template-columns:minmax(0,1fr) 110px;grid-template-rows:auto minmax(0,1fr);gap:10px 12px;min-width:0;align-items:start}
.training-team-panel>h3{grid-column:1/-1;display:flex;justify-content:space-between;gap:10px;margin:0;font-size:15px;overflow-wrap:anywhere}
.training-team-panel>h3 small{font-size:11px;white-space:nowrap;color:var(--text-secondary,#94a3b8)}
.training-team-panel>.c-lineup-field{grid-column:1;grid-row:2;margin:0 auto;width:min(100%,300px)}
.training-team-bank{grid-column:2;grid-row:2;min-width:0}
.training-team-bank>header{display:flex;justify-content:space-between;font-size:12px;margin:0 0 10px}
.training-bank-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 4px}
.training-bank-player{display:grid;justify-items:center;gap:3px;min-width:0;text-align:center}
.training-bank-avatar{width:28px;height:28px;border-radius:50%;display:grid;place-items:center;object-fit:cover;background:linear-gradient(145deg,#edfff3,#9fd9b8);color:#174a32;font-size:10px;font-weight:700}
.training-bank-player strong{font-size:10px;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.training-bank-player small{font-size:9px;color:var(--text-secondary,#94a3b8)}
.training-roster{margin-top:16px;padding:16px;border:1px solid var(--border-color,#334155);border-radius:10px;min-width:0}
.training-roster h2{font-size:16px;margin:0 0 12px}.training-roster .lineup-row-options label{display:grid;gap:6px;font-size:12px}
.training-roster [hidden]{display:none!important}
.free-live-page.training-live-page{max-width:1200px}.training-live-page:not(.is-field-mode){max-width:800px}
#friendlyLiveField[hidden]{display:none!important}
@media(max-width:1000px){.training-formation-grid .training-team-panel{grid-template-columns:minmax(0,1fr);grid-template-rows:auto auto auto}.training-team-panel>.c-lineup-field{grid-row:2;grid-column:1}.training-team-bank{grid-column:1;grid-row:3}.training-bank-grid{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media(max-width:600px){.training-formation-grid{grid-template-columns:minmax(0,1fr)}.training-roster{padding:12px}.training-formation-grid .training-team-panel{padding:14px}}
</style>
