<?php if(!defined('PROJECT_PATH')){http_response_code(404);exit;} ?>
<style>
.match-preparation-page .c-lineup-field { height: var(--team-pitch-height, 400px); width: calc(var(--team-pitch-height, 400px) * .75); max-width: 100%; min-height: 0; margin: 0 auto; align-self: center; container-type: inline-size; border: 1px solid #8bc49d99; border-radius: 9px; background-color: #18643d; background-image: radial-gradient(ellipse at 50% 25%, #75c77528, transparent 72%), repeating-linear-gradient(0deg, #ffffff09 0 12.5%, #00000008 12.5% 25%); background-size: auto; box-shadow: inset 0 0 26px #062b3044, 0 5px 18px #0002; }
.match-preparation-page .c-lineup-field::after { content: ''; position: absolute; inset: 9px; border: 1px solid #e8ffedb8; border-radius: 2px; pointer-events: none; }
.match-preparation-page .c-lineup-field--futsal { background-color: #315f78; }
.match-preparation-page .c-lineup-field--beach { background-color: #ad925f; }
.match-preparation-page .c-lineup-field--society { background-color: #1b724a; }
.match-preparation-page .c-field-line { left: 9px; right: 9px; background: #e8ffedb8; }
.match-preparation-page .c-field-circle { width: 24%; height: auto; aspect-ratio: 1; border-color: #e8ffedb8; }
.match-preparation-page .c-field-spot { width: 4px; height: 4px; background: #effff2; }
.match-preparation-page .c-field-box { left: 27%; width: 46%; height: 16%; border-color: #e8ffedb8; }
.match-preparation-page .c-field-box-top, .match-preparation-page .c-field-goal-top { top: 9px; }
.match-preparation-page .c-field-box-bottom, .match-preparation-page .c-field-goal-bottom { bottom: 9px; }
.match-preparation-page .c-field-goal { height: 2.5%; border-color: #f4fff8d9; background: repeating-linear-gradient(90deg, transparent 0 4px, #fff4 4px 5px); }
.c-lineup-small-box { position: absolute; left: 38%; width: 24%; height: 6%; border: 1px solid #e8ffedb8; pointer-events: none; }
.c-lineup-small-box--top { top: 9px; border-top: 0; }
.c-lineup-small-box--bottom { bottom: 9px; border-bottom: 0; }
.c-lineup-penalty-arc { position: absolute; left: 50%; width: 24%; height: 12%; border: 1px solid #e8ffed8f; border-radius: 50%; transform: translateX(-50%); pointer-events: none; }
.c-lineup-penalty-arc--top { top: calc(16% - 9px); clip-path: inset(50% 0 0); }
.c-lineup-penalty-arc--bottom { bottom: calc(16% - 9px); clip-path: inset(0 0 50%); }
.match-preparation-page .c-lineup-token { width: clamp(46px, 19cqw, 76px); transform: translate(-50%, -50%); gap: 1px; }
.match-preparation-page .c-lineup-token-avatar, .match-preparation-page .c-team-available-player .c-team-avatar-initial { width: var(--team-avatar-size); height: var(--team-avatar-size); max-width: none; border: 2px solid #e1ffea; color: #174a32; background: linear-gradient(145deg, #edfff3, #9fd9b8); box-shadow: 0 2px 7px #001b2670; font-size: 12px !important; margin: 0; }
.match-preparation-page .c-lineup-token strong { width: 100%; max-width: 100%; margin-top: 2px; padding: 2px 4px; background: #082b23d9; border-radius: 4px; font-size: clamp(9px, 3cqw, 12px); line-height: 1.1; }
.match-preparation-page .c-lineup-token > small { position: absolute; top: calc(var(--team-avatar-size) - 8px); left: calc(50% + var(--team-avatar-size) / 2 - 4px); transform: translateX(-50%); padding: 1px 3px; margin: 0; border: 1px solid #a9e4ba88; background: #082b23f2; border-radius: 3px; color: #ddf9e5; font-size: 8px; line-height: 1.1; opacity: 1; }
.match-preparation-page .c-lineup-position-slot { width: var(--team-avatar-size); height: var(--team-avatar-size); font-size: 10px; color: #e5ffedaa; border-color: #e5ffed66; background: #09362633; box-shadow: none; }
.match-preparation-page .c-lineup-token:focus-within form { opacity: 1; }
.match-preparation-page .c-team-toggle-x { top: 13px; right: 13px; border-radius: 12px; background: #073329d9; padding: 4px 6px; }

.match-preparation-page{--team-avatar-size:38px}.match-preparation-page .c-lineup-field{width:min(100%,340px);height:auto;aspect-ratio:3/4;flex:none;overflow:hidden}
.match-preparation-details{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}.match-preparation-details span,.match-preparation-details strong{display:block;overflow-wrap:anywhere}.match-preparation-details span{font-size:11px;color:var(--text-secondary,#94a3b8);margin-bottom:5px}.match-preparation-details strong{font-size:13px}
.match-preparation-page .agenda-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.match-preparation-page .agenda-actions form{margin:0}.match-preparation-page .agenda-actions p{font-size:12px;flex-basis:100%;color:var(--text-secondary,#94a3b8)}
.match-preparation-page .c-match-lineup-grid{grid-template-columns:minmax(250px,.65fr) minmax(0,1fr);align-items:start}.match-preparation-page .c-lineup-field-panel{grid-column:1;grid-row:1;justify-content:center}.match-preparation-page .c-lineup-roster-panel{grid-column:2;grid-row:1}
.match-preparation-page.lineup-readonly form[action*="lineup_"]{display:none}.match-preparation-page.is-unprepared .c-lineup-roster-panel{display:none}.match-preparation-page.is-unprepared .c-match-lineup-grid{grid-template-columns:minmax(0,1fr)}
.match-preparation-page .c-lineup-token-avatar{box-sizing:border-box}.match-preparation-page .c-lineup-token small{width:auto;max-width:none}.match-preparation-page .c-lineup-token{z-index:2}.match-preparation-page .c-lineup-field::after{z-index:0}.match-preparation-page .c-lineup-token:focus-within form{opacity:1}
@media(max-width:800px){.match-preparation-details{grid-template-columns:repeat(2,minmax(0,1fr))}.match-preparation-page .c-match-lineup-grid{grid-template-columns:minmax(0,1fr)}.match-preparation-page .c-lineup-field-panel,.match-preparation-page .c-lineup-roster-panel{grid-column:1;grid-row:auto}.match-preparation-page .c-lineup-field-panel{grid-row:1}.match-preparation-page .c-lineup-field{max-width:340px}.match-preparation-page .c-lineup-token form{opacity:1}}

.match-preparation-page .c-lineup-presence-grid{grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr))}.match-preparation-page .c-lineup-player-card{grid-template-columns:minmax(0,1fr);gap:10px}.match-preparation-page .c-lineup-player-actions{justify-content:flex-start}
</style>
