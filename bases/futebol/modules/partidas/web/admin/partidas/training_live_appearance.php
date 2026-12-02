<?php if(!defined('PROJECT_PATH')||empty($trainingLive))return; ?>
<style>
/* The training uses the full width for its two teams; events stay in a selection bar. */
.training-live-page .friendly-live-layout{display:block;margin-top:16px}
.training-live-page.is-field-mode .free-live-card{padding:14px 18px;border-radius:14px}
.training-live-page .free-live-caption{margin:0 0 8px;font-size:10px}
.training-live-page .free-live-team h1{min-height:22px;font-size:16px}
.training-live-page.is-field-mode .free-live-team input{font-size:48px;padding:2px 0;line-height:1.1}
.training-live-page .free-live-goals{grid-template-columns:repeat(2,44px);gap:8px}
.training-live-page.is-field-mode .free-live-goals button{min-height:32px;font-size:22px;border-radius:9px}
.training-live-page .free-live-save{margin-top:10px;min-height:16px;font-size:11px}
.training-live-page .free-live-game-meta{margin-top:8px;font-size:11px}
.training-live-page .training-formation-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;padding:0;border:0;background:none;box-shadow:none}
.training-live-page .training-formation-grid .training-team-panel{display:grid;grid-template-columns:minmax(0,1fr);grid-template-rows:auto auto auto;align-content:start;gap:14px;padding:16px}
.training-live-page .training-team-panel>h3{grid-column:1;grid-row:1;margin:0}
.training-live-page .friendly-live-layout .training-team-panel>.c-lineup-field{grid-column:1;grid-row:2;width:min(100%,360px);max-width:360px;margin:0 auto}
.training-live-page .training-team-bank{grid-column:1;grid-row:3;width:100%;margin:0}
.training-live-page .training-bank-grid{grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}
.training-live-page .training-team-bank .training-bank-player{border:0;padding:6px 2px}
.training-live-page .training-bank-avatar{width:36px;height:36px;font-size:12px}
.training-live-page .friendly-live-layout .training-team-bank .friendly-team-card-totals{grid-template-columns:repeat(2,minmax(0,1fr));margin-top:12px}
.training-live-page .friendly-live-actions{display:block;border:0;padding:0;background:none;margin-top:14px}
.training-live-page.is-field-mode,.training-live-page.has-player-selection.is-field-mode{padding-bottom:0}
.training-live-page.is-field-mode .friendly-player-action{display:grid;grid-template-columns:minmax(140px,1fr) minmax(220px,auto) 32px;gap:8px 14px;align-items:center;position:static;transform:none;width:100%;max-height:none;overflow:visible;box-sizing:border-box;margin-top:14px;padding:14px 16px;border:1px solid var(--border-color,#334155);border-radius:12px;background:var(--bg-card,#0f172a);box-shadow:none}
.training-live-page.has-player-selection .friendly-player-action{border-color:#34d39966}
.training-live-page .friendly-player-action h2,.training-live-page .friendly-player-action>p:not(#friendlySelectedPlayer){display:none}
.training-live-page .friendly-player-action #friendlySelectedPlayer{grid-column:1;grid-row:1;margin:0;min-height:0;font-size:14px;overflow-wrap:anywhere}
.training-live-page .friendly-player-action .friendly-event-buttons{grid-column:2;grid-row:1;display:flex;gap:8px;flex-wrap:wrap}
.training-live-page .friendly-event-buttons button{padding:10px 14px;min-height:42px;flex:1}
.training-live-page.has-player-selection #friendlyPlayerDismiss{display:block;grid-column:3;grid-row:1;position:static;width:32px;height:32px;padding:0;border:0;background:transparent;color:var(--text-primary,#e2e8f0);font-size:24px;cursor:pointer}
.training-live-page #friendlyPlayerMessage,.training-live-page #friendlyPlayerReload{grid-column:1/-1;margin:0;font-size:11px}
.training-live-page #friendlyPlayerMessage:empty{display:none}
.training-live-page .friendly-last-event{display:grid;grid-template-columns:auto minmax(0,1fr);align-items:center;gap:10px 20px;padding:12px 16px;border:1px solid var(--border-color,#334155);border-radius:10px;background:var(--bg-card,#0f172a)}
.training-live-page .friendly-last-event h3{font-size:12px;margin:0}
.training-live-page .friendly-last-event ul{margin:0;min-width:0}
.training-live-page .friendly-last-event li{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;border:0;padding:0}
.training-live-page .friendly-last-event p{margin:0;font-size:12px}
.training-live-page .friendly-last-event .c-btn-secondary{min-height:34px}
.training-live-page .free-live-close{margin-top:18px;padding:16px 0;gap:10px}
@media(min-width:1101px){
 .training-live-page .training-formation-grid .training-team-panel{grid-template-columns:minmax(0,1fr) 120px;grid-template-rows:auto auto}
 .training-live-page .training-formation-grid .training-team-panel>h3{grid-column:1}
 .training-live-page .training-formation-grid .training-team-panel .training-team-bank{grid-column:2;grid-row:2;width:100%;align-self:start}
 .training-live-page .training-formation-grid .training-team-panel[data-training-team=team_2]{grid-template-columns:120px minmax(0,1fr)}
 .training-live-page .training-formation-grid .training-team-panel[data-training-team=team_2]>h3,.training-live-page .training-formation-grid .training-team-panel[data-training-team=team_2]>.c-lineup-field{grid-column:2}
 .training-live-page .training-formation-grid .training-team-panel[data-training-team=team_2] .training-team-bank{grid-column:1}
 .training-live-page .training-bank-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
 .training-live-page .friendly-live-layout .training-team-bank .friendly-team-card-totals{grid-template-columns:minmax(0,1fr)}
}
@media(max-width:760px){
 .training-live-page .training-formation-grid{grid-template-columns:minmax(0,1fr);gap:14px}
 .training-live-page.is-field-mode .friendly-player-action{grid-template-columns:minmax(0,1fr) 32px;position:static;width:100%;padding:12px;gap:10px;max-height:none}
 .training-live-page .friendly-player-action .friendly-event-buttons{grid-column:1/-1;grid-row:2;flex-wrap:nowrap;gap:6px}
 .training-live-page .friendly-event-buttons button{padding:8px 6px;font-size:11px;min-height:44px}
 .training-live-page.has-player-selection #friendlyPlayerDismiss{grid-column:2;grid-row:1}
 .training-live-page .friendly-last-event{grid-template-columns:minmax(0,1fr);gap:8px;padding:12px}
 .training-live-page .training-team-panel{padding:14px}
 .training-live-page .training-bank-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
}
</style>
<script>
(()=>{const root=document.querySelector('.training-live-page');if(!root)return;
document.addEventListener('keydown',event=>{if(event.key==='Escape'&&root.classList.contains('has-player-selection')){const selected=root.querySelector('[data-field-player][aria-pressed=true]');root.querySelector('#friendlyPlayerDismiss').click();selected?.focus();}});
})();
</script>
