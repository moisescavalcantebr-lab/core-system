<?php if(!defined('PROJECT_PATH'))return;
$trainingGroups=$matchPlayerGroups;
?>
<div class="training-preparation-layout">
<div class="training-preparation-fields" id="trainingPreparationFields"><?php $trainingMatch=$match;$trainingEditable=$agendaCanEdit;require __DIR__.'/training_fields.php'; ?></div>
<section class="training-roster c-card c-lineup-roster-panel">
    <div class="c-lineup-panel-heading"><div class="training-roster-intro"><div class="training-roster-title"><h3>Elenco do treino</h3><nav class="training-team-buttons" aria-label="Time do elenco"><button type="button" class="c-btn-secondary" data-training-team-choice="team_1" aria-pressed="true"><?= htmlspecialchars($match['participant_a']) ?></button><button type="button" class="c-btn-secondary" data-training-team-choice="team_2" aria-pressed="false"><?= htmlspecialchars($match['participant_b']) ?></button></nav></div><p class="c-lineup-card-note">Selecione os titulares e o banco de cada time para esta partida.</p></div><div class="c-lineup-mini-summary"><span><?= count($trainingGroups['starter']['players']) ?> campo</span><span><?= count($trainingGroups['reserve']['players']) ?> / <?= $reserveLimit*2 ?> no banco</span><span><?= count($trainingGroups['declined']['players']) ?> fora</span></div></div>
    <div class="training-roster-tools"><button type="button" class="c-btn-secondary training-fields-toggle" aria-expanded="false" aria-controls="trainingPreparationFields" hidden>Ver campos</button></div>
    <nav class="lineup-group-tabs" aria-label="Elenco por situação"><?php foreach($trainingGroups as$key=>$group): ?><button type="button" data-training-tab="<?= $key ?>" aria-pressed="<?= $key==='starter'?'true':'false' ?>"><?= htmlspecialchars($group['title']) ?> <span><?= count($group['players']) ?></span></button><?php endforeach; ?></nav>
    <?php foreach($trainingGroups as$key=>$group): ?><section data-training-group="<?= $key ?>" <?= $key!=='starter'?'hidden':'' ?>>
        <?php foreach($group['players'] as$player): ?><div data-training-member-team="<?= htmlspecialchars($player['lineup_team']??'') ?>"><?php require __DIR__.'/lineup_player_row.php'; ?></div><?php endforeach; ?>
        <p class="c-lineup-card-note training-group-empty" <?= $group['players']?'hidden':'' ?>>Nenhum jogador neste grupo.</p>
    </section><?php endforeach; ?>
</section></div>
<style>
.match-preparation-page .training-preparation-layout{display:grid;grid-template-columns:minmax(0,736px) minmax(280px,1fr);gap:20px;align-items:start}
.match-preparation-page .training-preparation-layout .training-formation-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.match-preparation-page .training-preparation-layout .training-team-panel{display:flex;flex-direction:column;gap:10px;padding:0;border:0;background:none;box-shadow:none;min-width:0}
.match-preparation-page .training-preparation-layout .training-team-panel>h3{font-size:13px;width:100%}
.match-preparation-page .training-preparation-layout .training-team-panel>.c-lineup-field{width:min(100%,calc(clamp(300px,100dvh - 230px,480px)*.75));max-width:360px;aspect-ratio:3/4;height:auto;--team-avatar-size:38px}
.match-preparation-page .training-preparation-layout .training-team-bank{display:none}
.match-preparation-page .training-preparation-layout .training-roster{grid-column:2;grid-row:1;margin:0;padding:10px}
.training-roster-tools{display:flex;align-items:end;gap:10px;margin:10px 0}.training-roster-tools label{display:grid;gap:5px;font-size:11px;min-width:0;max-width:240px;flex:1}.training-roster-tools select{min-width:0;width:100%;min-height:34px;box-sizing:border-box}.training-roster [data-training-member-team]{border-bottom:1px solid var(--border-color,#334155)}.training-roster [data-training-member-team]:last-of-type{border-bottom:0}.training-roster .lineup-player-row{border:0}
.training-roster [data-training-tab][aria-pressed=true]{border-color:#34d39977;background:#34d39912;color:#a7f3d0}
.training-team-buttons{display:flex;gap:8px;flex-wrap:wrap;min-width:0}.training-team-buttons button{min-width:80px;overflow-wrap:anywhere;white-space:normal}.training-team-buttons button[aria-pressed=true]{border-color:#34d39977;background:#34d39912;color:#a7f3d0}
.training-roster-intro{flex:1 1 240px;min-width:0}.training-roster-title{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}.training-roster-title .training-team-buttons{gap:6px}.training-roster-title .training-team-buttons button{min-width:56px;min-height:24px;padding:3px 8px;font-size:10px;line-height:1.2}.training-roster-intro .c-lineup-card-note{margin:5px 0 0}.training-roster-tools{margin:0;display:none}
@media(max-width:800px){.training-roster-tools{display:flex;margin:0 0 8px}}
.training-roster [data-training-group]{max-height:clamp(270px,calc(100dvh - 320px),470px);overflow:auto;scrollbar-gutter:stable}
.training-fields-toggle:not([hidden]){display:none}
@media(max-width:1100px){.match-preparation-page .training-preparation-layout{grid-template-columns:minmax(0,1fr)}.match-preparation-page .training-preparation-layout .training-roster{grid-column:1;grid-row:2}}
@media(max-width:800px){.training-fields-toggle:not([hidden]){display:inline-flex}.training-preparation-fields{display:none}.training-preparation-layout.is-fields-visible .training-preparation-fields{display:block}.match-preparation-page .training-preparation-layout .training-roster{grid-row:1}.training-preparation-layout.is-fields-visible .training-roster{grid-row:2!important}.match-preparation-page .training-preparation-layout .training-formation-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:520px){.match-preparation-page .training-preparation-layout .training-formation-grid{grid-template-columns:minmax(0,1fr)}}
</style>
<script>
(()=>{const root=document.querySelector('.training-roster');if(!root)return;const rows=[...root.querySelectorAll('details.lineup-player-row')];
let team='team_1';const teamButtons=[...root.querySelectorAll('[data-training-team-choice]')],counts={};
function filter(){rows.forEach(row=>row.open=false);root.querySelectorAll('[data-training-group]').forEach(group=>{let count=0;group.querySelectorAll('[data-training-member-team]').forEach(member=>{const assigned=['starter','reserve'].includes(group.dataset.trainingGroup);const visible=assigned?member.dataset.trainingMemberTeam===team:group.dataset.trainingGroup!=='available'||!member.dataset.trainingMemberTeam;member.hidden=!visible;if(visible)count++;if(!assigned)member.querySelectorAll('select[name=lineup_team]').forEach(select=>select.value=team);});counts[group.dataset.trainingGroup]=count;group.querySelector('.training-group-empty').hidden=count>0;root.querySelector('[data-training-tab='+group.dataset.trainingGroup+'] span').textContent=count;});const summary=root.querySelectorAll('.c-lineup-mini-summary span');summary[0].textContent=counts.starter+' campo';summary[1].textContent=counts.reserve+' / '+<?= (int)$reserveLimit ?>+' no banco';teamButtons.forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.trainingTeamChoice===team)));}
teamButtons.forEach(button=>button.addEventListener('click',()=>{team=button.dataset.trainingTeamChoice;filter();}));filter();
const toggle=root.querySelector('.training-fields-toggle'),layout=root.closest('.training-preparation-layout');toggle.hidden=false;toggle.addEventListener('click',()=>{const show=layout.classList.toggle('is-fields-visible');toggle.setAttribute('aria-expanded',String(show));toggle.textContent=show?'Ocultar campos':'Ver campos';});
root.querySelectorAll('[data-training-tab]').forEach(tab=>tab.addEventListener('click',()=>{rows.forEach(row=>row.open=false);root.querySelectorAll('[data-training-tab]').forEach(button=>button.setAttribute('aria-pressed',String(button===tab)));root.querySelectorAll('[data-training-group]').forEach(group=>group.hidden=group.dataset.trainingGroup!==tab.dataset.trainingTab);}));
rows.forEach(row=>row.addEventListener('toggle',()=>{if(row.open)rows.forEach(other=>{if(other!==row)other.open=false});else row.querySelectorAll('details[open]').forEach(child=>child.open=false);}));
root.addEventListener('keydown',event=>{if(event.key==='Escape'){const row=event.target.closest('.lineup-player-row[open]');if(row){row.open=false;row.querySelector('summary').focus();event.preventDefault();}}});})();
</script>
