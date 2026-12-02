<?php if(!defined('PROJECT_PATH')){http_response_code(404);exit;} ?>
<style>
.match-hide-x{position:absolute;top:13px;right:13px;z-index:8;display:flex;align-items:center;gap:4px;font-size:10px;color:#e2fbea;background:#073329df;padding:4px 6px;border-radius:10px;cursor:pointer}.match-hide-x input{margin:0;width:12px;height:12px}.c-lineup-field:has([data-match-hide-x]:checked) .c-lineup-token form{display:none!important}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-field { height: var(--team-pitch-height, 400px); width: calc(var(--team-pitch-height, 400px) * .75); max-width: 100%; min-height: 0; margin: 0 auto; align-self: center; container-type: inline-size; border: 1px solid #8bc49d99; border-radius: 9px; background-color: #18643d; background-image: radial-gradient(ellipse at 50% 25%, #75c77528, transparent 72%), repeating-linear-gradient(0deg, #ffffff09 0 12.5%, #00000008 12.5% 25%); background-size: auto; box-shadow: inset 0 0 26px #062b3044, 0 5px 18px #0002; }
:is(.match-preparation-page,.start-lineup-page) .c-lineup-field::after { content: ''; position: absolute; inset: 9px; border: 1px solid #e8ffedb8; border-radius: 2px; pointer-events: none; }
:is(.match-preparation-page,.start-lineup-page) .c-lineup-field--futsal { background-color: #315f78; }
:is(.match-preparation-page,.start-lineup-page) .c-lineup-field--beach { background-color: #ad925f; }
:is(.match-preparation-page,.start-lineup-page) .c-lineup-field--society { background-color: #1b724a; }
:is(.match-preparation-page,.start-lineup-page) .c-field-line { left: 9px; right: 9px; background: #e8ffedb8; }
:is(.match-preparation-page,.start-lineup-page) .c-field-circle { width: 24%; height: auto; aspect-ratio: 1; border-color: #e8ffedb8; }
:is(.match-preparation-page,.start-lineup-page) .c-field-spot { width: 4px; height: 4px; background: #effff2; }
:is(.match-preparation-page,.start-lineup-page) .c-field-box { left: 27%; width: 46%; height: 16%; border-color: #e8ffedb8; }
:is(.match-preparation-page,.start-lineup-page) .c-field-box-top, :is(.match-preparation-page,.start-lineup-page) .c-field-goal-top { top: 9px; }
:is(.match-preparation-page,.start-lineup-page) .c-field-box-bottom, :is(.match-preparation-page,.start-lineup-page) .c-field-goal-bottom { bottom: 9px; }
:is(.match-preparation-page,.start-lineup-page) .c-field-goal { height: 2.5%; border-color: #f4fff8d9; background: repeating-linear-gradient(90deg, transparent 0 4px, #fff4 4px 5px); }
.c-lineup-small-box { position: absolute; left: 38%; width: 24%; height: 6%; border: 1px solid #e8ffedb8; pointer-events: none; }
.c-lineup-small-box--top { top: 9px; border-top: 0; }
.c-lineup-small-box--bottom { bottom: 9px; border-bottom: 0; }
.c-lineup-penalty-arc { position: absolute; left: 50%; width: 24%; height: 12%; border: 1px solid #e8ffed8f; border-radius: 50%; transform: translateX(-50%); pointer-events: none; }
.c-lineup-penalty-arc--top { top: calc(16% - 9px); clip-path: inset(50% 0 0); }
.c-lineup-penalty-arc--bottom { bottom: calc(16% - 9px); clip-path: inset(0 0 50%); }
:is(.match-preparation-page,.start-lineup-page) .c-lineup-token { width: clamp(46px, 19cqw, 76px); transform: translate(-50%, -50%); gap: 1px; }
:is(.match-preparation-page,.start-lineup-page) .c-lineup-token-avatar, :is(.match-preparation-page,.start-lineup-page) .c-team-available-player .c-team-avatar-initial { width: var(--team-avatar-size); height: var(--team-avatar-size); max-width: none; border: 2px solid #e1ffea; color: #174a32; background: linear-gradient(145deg, #edfff3, #9fd9b8); box-shadow: 0 2px 7px #001b2670; font-size: 12px !important; margin: 0; }
:is(.match-preparation-page,.start-lineup-page) .c-lineup-token strong { width: 100%; max-width: 100%; margin-top: 2px; padding: 2px 4px; background: #082b23d9; border-radius: 4px; font-size: clamp(9px, 3cqw, 12px); line-height: 1.1; }
:is(.match-preparation-page,.start-lineup-page) .c-lineup-token > small { position: absolute; top: calc(var(--team-avatar-size) - 8px); left: calc(50% + var(--team-avatar-size) / 2 - 4px); transform: translateX(-50%); padding: 1px 3px; margin: 0; border: 1px solid #a9e4ba88; background: #082b23f2; border-radius: 3px; color: #ddf9e5; font-size: 8px; line-height: 1.1; opacity: 1; }
:is(.match-preparation-page,.start-lineup-page) .c-lineup-position-slot { width: var(--team-avatar-size); height: var(--team-avatar-size); font-size: 10px; color: #e5ffedaa; border-color: #e5ffed66; background: #09362633; box-shadow: none; }
:is(.match-preparation-page,.start-lineup-page) .c-lineup-token:focus-within form { opacity: 1; }
:is(.match-preparation-page,.start-lineup-page) .c-team-toggle-x { top: 13px; right: 13px; border-radius: 12px; background: #073329d9; padding: 4px 6px; }

:is(.match-preparation-page,.start-lineup-page){--team-avatar-size:38px}:is(.match-preparation-page,.start-lineup-page) .c-lineup-field{width:min(100%,340px);height:auto;aspect-ratio:3/4;flex:none;overflow:hidden}
.match-preparation-details{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}.match-preparation-details span,.match-preparation-details strong{display:block;overflow-wrap:anywhere}.match-preparation-details span{font-size:11px;color:var(--text-secondary,#94a3b8);margin-bottom:5px}.match-preparation-details strong{font-size:13px}
:is(.match-preparation-page,.start-lineup-page) .agenda-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}:is(.match-preparation-page,.start-lineup-page) .agenda-actions form{margin:0}:is(.match-preparation-page,.start-lineup-page) .agenda-actions p{font-size:12px;flex-basis:100%;color:var(--text-secondary,#94a3b8)}
:is(.match-preparation-page,.start-lineup-page) .c-match-lineup-grid{grid-template-columns:minmax(250px,.65fr) minmax(0,1fr);align-items:start}:is(.match-preparation-page,.start-lineup-page) .c-lineup-field-panel{grid-column:1;grid-row:1;justify-content:center}:is(.match-preparation-page,.start-lineup-page) .c-lineup-roster-panel{grid-column:2;grid-row:1}
:is(.match-preparation-page,.start-lineup-page).lineup-readonly form[action*="lineup_"]{display:none}:is(.match-preparation-page,.start-lineup-page).is-unprepared .c-lineup-roster-panel{display:none}:is(.match-preparation-page,.start-lineup-page).is-unprepared .c-match-lineup-grid{grid-template-columns:minmax(0,1fr)}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-token-avatar{box-sizing:border-box}:is(.match-preparation-page,.start-lineup-page) .c-lineup-token small{width:auto;max-width:none}:is(.match-preparation-page,.start-lineup-page) .c-lineup-token{z-index:2}:is(.match-preparation-page,.start-lineup-page) .c-lineup-field::after{z-index:0}:is(.match-preparation-page,.start-lineup-page) .c-lineup-token:focus-within form{opacity:1}
@media(max-width:800px){.match-preparation-details{grid-template-columns:repeat(2,minmax(0,1fr))}:is(.match-preparation-page,.start-lineup-page) .c-match-lineup-grid{grid-template-columns:minmax(0,1fr)}:is(.match-preparation-page,.start-lineup-page) .c-lineup-field-panel,:is(.match-preparation-page,.start-lineup-page) .c-lineup-roster-panel{grid-column:1;grid-row:auto}:is(.match-preparation-page,.start-lineup-page) .c-lineup-field-panel{grid-row:1}:is(.match-preparation-page,.start-lineup-page) .c-lineup-field{max-width:340px}:is(.match-preparation-page,.start-lineup-page) .c-lineup-token form{opacity:1}}

:is(.match-preparation-page,.start-lineup-page) .c-lineup-presence-grid{grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr))}:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-card{grid-template-columns:minmax(0,1fr);gap:10px}:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-actions{justify-content:flex-start}

:is(.match-preparation-page,.start-lineup-page) .c-page-header{margin-bottom:12px}
:is(.match-preparation-page,.start-lineup-page) .agenda-lineup-controls{padding:12px;margin-bottom:12px}
:is(.match-preparation-page,.start-lineup-page) .match-preparation-details{margin-bottom:10px;gap:8px}
:is(.match-preparation-page,.start-lineup-page) .c-match-lineup-grid{grid-template-columns:minmax(230px,.6fr) minmax(0,1fr);gap:16px}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-field{width:min(100%,calc(clamp(300px,100dvh - 230px,480px)*.75));max-width:360px}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-roster-panel{padding:10px;min-width:0}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-panel-heading{gap:6px;margin-bottom:8px;flex-wrap:wrap}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-panel-heading h3{margin:0;font-size:14px}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-card-note{margin:4px 0;font-size:11px}
.lineup-group-tabs{display:flex;flex-wrap:wrap;gap:5px;margin:10px 0}
.lineup-group-tabs[hidden],:is(.match-preparation-page,.start-lineup-page) [data-lineup-group][hidden]{display:none}
.lineup-group-tabs button{border:1px solid var(--border-color,#334155);border-radius:7px;background:transparent;color:var(--text-secondary,#94a3b8);padding:7px 9px;min-height:36px;font:inherit;font-size:12px;cursor:pointer}
.lineup-group-tabs button[aria-selected=true]{background:rgba(16,185,129,.1);color:var(--text-primary,#e2e8f0);border-color:rgba(52,211,153,.5);font-weight:600}
.lineup-group-tabs span{font-size:10px;padding:2px 4px;border-radius:4px;background:rgba(148,163,184,.12)}
:is(.match-preparation-page,.start-lineup-page).has-lineup-tabs .c-lineup-player-section{margin:0;padding:0;border:0;max-height:clamp(270px,calc(100dvh - 320px),470px);overflow:auto;scrollbar-gutter:stable}
:is(.match-preparation-page,.start-lineup-page).has-lineup-tabs .c-lineup-player-section h4{display:none}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-presence-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:5px}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-card{padding:6px;gap:4px;border-radius:6px}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-main{grid-template-columns:28px minmax(0,1fr) auto;gap:5px}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-avatar{width:28px;height:28px;box-sizing:border-box}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-main strong{font-size:11px}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-actions{gap:4px;flex-wrap:wrap}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-actions .c-btn-secondary{min-height:28px;padding:4px 6px}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-scale-form{grid-template-columns:minmax(0,1fr) auto;min-width:0;flex:1}
:is(.match-preparation-page,.start-lineup-page) .c-lineup-position-select{min-width:0;min-height:28px}
@media(max-width:1000px){:is(.match-preparation-page,.start-lineup-page) .c-lineup-presence-grid{grid-template-columns:1fr}:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-card{grid-template-columns:minmax(0,1fr) auto}:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-section--available .c-lineup-player-card{grid-template-columns:1fr}:is(.match-preparation-page,.start-lineup-page) .c-lineup-presence-badge{display:none}}
@media(max-width:800px){:is(.match-preparation-page,.start-lineup-page) .c-match-lineup-grid{grid-template-columns:1fr}:is(.match-preparation-page,.start-lineup-page) .c-lineup-field{width:min(100%,246px)}:is(.match-preparation-page,.start-lineup-page) .c-lineup-token-avatar{width:30px;height:30px}:is(.match-preparation-page,.start-lineup-page) .c-lineup-field{--team-avatar-size:30px}:is(.match-preparation-page,.start-lineup-page) .c-lineup-token strong{font-size:9px}:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-actions .c-btn-secondary,:is(.match-preparation-page,.start-lineup-page) .c-lineup-position-select{min-height:36px}:is(.match-preparation-page,.start-lineup-page) .lineup-group-tabs button{min-height:42px}:is(.match-preparation-page,.start-lineup-page).has-lineup-tabs .c-lineup-player-section{max-height:420px}:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-main{grid-template-columns:28px minmax(0,1fr)}:is(.match-preparation-page,.start-lineup-page) .c-lineup-player-card{gap:6px}:is(.match-preparation-page,.start-lineup-page) .c-lineup-mini-summary{gap:4px}}
.lineup-mobile-field-toggle{display:none}
@media(max-width:800px){:is(.match-preparation-page,.start-lineup-page).has-lineup-tabs:not(.is-field-visible) .c-lineup-field-panel{display:none}:is(.match-preparation-page,.start-lineup-page) .lineup-mobile-field-toggle:not([hidden]){display:inline-flex;align-items:center;min-height:40px;margin-bottom:4px}:is(.match-preparation-page,.start-lineup-page) .lineup-group-tabs{margin-top:5px}}

.start-lineup-page .c-card{border-radius:10px;margin:0}
.start-lineup-page .c-page-header>div:last-child{display:flex;gap:8px;flex-wrap:wrap}
.start-lineup-page.is-training-lineup .c-match-lineup-internal-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.start-lineup-page.is-training-lineup .c-match-lineup-internal-grid>.c-card{padding:16px;min-width:0}
.start-lineup-page.is-training-lineup .c-match-lineup-internal-grid>.c-card h3{margin:0 0 12px;font-size:15px}
.start-lineup-page.is-training-lineup .c-lineup-field{max-width:300px}
.start-lineup-page.is-training-lineup .c-lineup-inline-info{grid-column:1/-1}
.start-lineup-page.is-training-lineup .c-lineup-info-list{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px}
.start-lineup-page.is-training-lineup .c-lineup-info-list div{min-width:0;border:1px solid var(--border-color);border-radius:7px;padding:10px}
.start-lineup-page.is-training-lineup .c-lineup-info-list span,.start-lineup-page.is-training-lineup .c-lineup-info-list strong{display:block;overflow-wrap:anywhere;font-size:12px}
.start-lineup-page.is-training-lineup .c-lineup-info-list span{color:var(--text-secondary);font-size:11px;margin-bottom:5px}
.start-lineup-page.is-training-lineup .c-lineup-history-button{display:inline-flex;align-items:center;min-height:38px;margin-top:12px;border-radius:7px}
@media(max-width:700px){.start-lineup-page.is-training-lineup .c-match-lineup-internal-grid{grid-template-columns:1fr}.start-lineup-page.is-training-lineup .c-lineup-info-list{grid-template-columns:repeat(2,minmax(0,1fr))}}

/* Compact roster and match summary. */
.match-preparation-page .agenda-lineup-controls{border-radius:12px;border-top:2px solid #38bdf8;background:linear-gradient(120deg,#38bdf809,transparent 70%),var(--card-bg,#0f172a);padding:14px}
.match-preparation-page .match-preparation-details{gap:10px;margin-bottom:12px}
.match-preparation-page .match-preparation-details>div{border:1px solid var(--border-color,#334155);border-radius:8px;padding:10px 12px;min-width:0;background:#0f172a55}
.match-preparation-page .match-preparation-details>div:last-child{border-color:#34d39955;background:#34d39908}
.match-preparation-page .match-preparation-details>div:last-child strong{color:#86efac}
.match-preparation-page .agenda-actions{border-top:1px solid var(--border-color,#334155);padding-top:12px}
.match-preparation-page .agenda-actions .c-btn-secondary{min-height:36px;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;border-radius:7px}
.match-preparation-page .agenda-actions button[value=confirm]{border-color:#34d39977;background:#34d39912;color:#a7f3d0}
.match-preparation-page .c-lineup-roster-panel{border-radius:10px;background:var(--card-bg,#0f172a)}
@media(min-width:1101px){.match-preparation-page .c-match-lineup-grid{grid-template-columns:minmax(240px,.46fr) minmax(0,1fr)}.match-preparation-page .c-lineup-presence-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:7px}.match-preparation-page .c-lineup-player-card{padding:8px;gap:7px}}
@media(min-width:801px) and (max-width:1100px){.match-preparation-page .c-lineup-presence-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.match-preparation-page .c-lineup-player-card{grid-template-columns:minmax(0,1fr)}}
@media(max-width:600px){.match-preparation-page .agenda-lineup-controls{padding:10px}.match-preparation-page .match-preparation-details{gap:7px}.match-preparation-page .match-preparation-details>div{padding:9px}.match-preparation-page .agenda-actions>form{flex:1 1 140px}.match-preparation-page .agenda-actions button,.match-preparation-page .agenda-actions>a{width:100%;min-height:40px}}
/* Compact player rows; actions expand inline so the roster never clips a menu. */
:is(.match-preparation-page,.start-lineup-page) .c-lineup-presence-grid:has(>.lineup-player-row){display:grid;grid-template-columns:minmax(0,1fr);gap:0}
.lineup-player-row{min-width:0;border-bottom:1px solid var(--border-color,#334155)}
.lineup-player-row:last-child{border-bottom:0}
.lineup-row-summary{display:flex;align-items:center;gap:10px;padding:10px 4px;min-height:52px;box-sizing:border-box;list-style:none}
summary.lineup-row-summary{cursor:pointer}
.lineup-row-summary::-webkit-details-marker,.lineup-field-choice>summary::-webkit-details-marker{display:none}
.lineup-row-summary>.c-lineup-avatar{flex:0 0 28px}
.lineup-row-identity{flex:1;min-width:0;display:flex;align-items:center;gap:12px}
.lineup-row-identity strong{font-size:12px;overflow-wrap:anywhere}
.lineup-row-identity small{font-size:11px;color:var(--text-secondary,#94a3b8);flex-shrink:0}
.lineup-row-trigger{flex-shrink:0;display:inline-flex;gap:8px;align-items:center;justify-content:center;min-height:34px;padding:0 10px;border:1px solid var(--border-color,#334155);border-radius:7px;font-size:12px;color:var(--text-secondary,#94a3b8)}
.lineup-player-row[open]>.lineup-row-summary .lineup-row-trigger{border-color:#34d39977;color:var(--text-primary,#e2e8f0);background:#34d3990d}
.lineup-row-options{display:grid;gap:8px;padding:0 4px 12px 42px;max-width:460px;box-sizing:border-box}
.lineup-row-options form{margin:0;min-width:0}
.lineup-row-options .c-btn-secondary,.lineup-field-choice>summary{display:flex;align-items:center;min-height:38px;width:100%;padding:9px 12px;box-sizing:border-box;border:1px solid var(--border-color,#334155);border-radius:7px;background:transparent;color:var(--text-primary,#e2e8f0);font-size:12px;line-height:1.4;white-space:normal;text-align:left;cursor:pointer}
.lineup-row-options button:disabled{opacity:.5;cursor:not-allowed}
.lineup-field-choice>summary{list-style:none}
.lineup-field-choice>summary:after{content:'›';margin-left:auto;font-size:16px}
.lineup-field-choice[open]>summary:after{content:'⌄'}
.lineup-row-options .lineup-selection-field{display:grid;gap:8px;grid-template-columns:minmax(0,1fr);padding:10px 0 2px}
.lineup-selection-field select{min-width:0;max-width:100%;min-height:38px;box-sizing:border-box}
.lineup-row-summary:focus-visible,.lineup-field-choice>summary:focus-visible{outline:2px solid #34d399;outline-offset:2px;border-radius:7px}
@media(max-width:800px){.lineup-row-trigger,.lineup-row-options .c-btn-secondary,.lineup-field-choice>summary,.lineup-selection-field select{min-height:42px}.lineup-row-identity{display:grid;gap:3px}.lineup-row-options{padding-left:4px}.lineup-row-summary{padding:10px 4px}}
</style>
<script>
(function(){
 const root=document.querySelector(':is(.match-preparation-page,.start-lineup-page)');
 const nav=root?.querySelector('[data-lineup-tabs]');if(!nav)return;
 const tabs=[...nav.querySelectorAll('[data-lineup-tab]')];if(!tabs.length)return;
 const groups=[...root.querySelectorAll('[data-lineup-group]')];
 const key='football-lineup-group-'+nav.dataset.lineupTabs;
 function select(value,focus=false){
  root.querySelectorAll('.lineup-player-row[open]').forEach(row=>row.open=false);
  if(!tabs.some(t=>t.dataset.lineupTab===value))value=tabs[0].dataset.lineupTab;
  tabs.forEach(t=>{const active=t.dataset.lineupTab===value;t.setAttribute('aria-selected',String(active));t.tabIndex=active?0:-1;if(active&&focus)t.focus();});
  groups.forEach(g=>{g.hidden=g.dataset.lineupGroup!==value;g.setAttribute('role','tabpanel');g.setAttribute('aria-labelledby','lineup-tab-'+g.dataset.lineupGroup);g.tabIndex=0;});
  try{sessionStorage.setItem(key,value)}catch{}
 }
 root.querySelectorAll('details.lineup-player-row').forEach(row=>row.addEventListener('toggle',()=>{
  if(row.open)root.querySelectorAll('.lineup-player-row[open]').forEach(other=>{if(other!==row)other.open=false});
  else row.querySelectorAll('details[open]').forEach(choice=>choice.open=false);
 }));
 root.addEventListener('keydown',event=>{if(event.key==='Escape'){const row=event.target.closest('.lineup-player-row[open]');if(row){row.open=false;row.querySelector('.lineup-row-summary').focus();event.preventDefault();}}});
 let saved;try{saved=sessionStorage.getItem(key)}catch{}
 select(saved);root.classList.add('has-lineup-tabs');nav.hidden=false;
 const fieldToggle=root.querySelector('[data-lineup-field-toggle]');
 if(fieldToggle){fieldToggle.hidden=false;fieldToggle.addEventListener('click',()=>{const show=root.classList.toggle('is-field-visible');fieldToggle.setAttribute('aria-expanded',String(show));fieldToggle.textContent=show?'Ocultar campo':'Ver campo';});}

 tabs.forEach((tab,i)=>{tab.addEventListener('click',()=>select(tab.dataset.lineupTab));tab.addEventListener('keydown',e=>{let next;if(e.key==='ArrowRight')next=(i+1)%tabs.length;else if(e.key==='ArrowLeft')next=(i+tabs.length-1)%tabs.length;else if(e.key==='Home')next=0;else if(e.key==='End')next=tabs.length-1;else return;e.preventDefault();select(tabs[next].dataset.lineupTab,true);});});
})();
</script>
