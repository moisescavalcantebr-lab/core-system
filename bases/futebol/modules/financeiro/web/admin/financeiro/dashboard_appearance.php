<?php
if (!defined('PROJECT_PATH')) exit;
?>
<style id="football-finance-dashboard-appearance">
.football-finance-dashboard{border:0;background:transparent;padding:0;min-width:0}
.football-finance-dashboard>.dash-module-head{display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap;margin:0 0 20px;padding:0}
.football-finance-dashboard .finance-dashboard-eyebrow{display:block;font-size:11px;color:#7dd3fc;text-transform:uppercase;letter-spacing:.06em}
.football-finance-dashboard>.dash-module-head h2{font-size:24px;margin:5px 0;overflow-wrap:anywhere}
.football-finance-dashboard>.dash-module-head p,.football-finance-dashboard .dash-chart-card p{font-size:12px;color:var(--text-secondary,#94a3b8);line-height:1.6;margin:8px 0 14px}
.football-finance-dashboard .c-btn-secondary{display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;min-height:40px;border-radius:8px;font-size:12px}
.football-finance-dashboard .dash-finance-layout{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;border:0;background:transparent;padding:0;min-width:0}
.football-finance-dashboard .dash-metric-card,.football-finance-dashboard .dash-pair-card,.football-finance-dashboard .dash-chart-card{border:1px solid var(--border-color,#334155);border-radius:12px;padding:18px;background:var(--card-bg,#0f172a);min-width:0}
.football-finance-dashboard .dash-metric-card--primary{grid-column:1/-1;border-top:2px solid #38bdf8;position:relative;overflow:hidden}
.football-finance-dashboard .dash-metric-card--primary>span{font-size:11px;color:var(--text-secondary,#94a3b8)}
.football-finance-dashboard .dash-metric-card--primary>strong{font-size:30px;line-height:1.35;margin:8px 0;overflow-wrap:anywhere}
.football-finance-dashboard .dash-metric-card--primary>small{position:relative;z-index:1;font-size:11px;color:var(--text-secondary,#94a3b8)}
.football-finance-dashboard .dash-metric-card--primary>.dash-sparkline{width:100%;max-width:210px;height:45px;margin-top:12px}
.football-finance-dashboard .dash-pair-card{grid-column:1/-1;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.football-finance-dashboard .dash-pair-card>div{min-width:0;padding:12px;border:1px solid var(--border-color,#334155);border-radius:8px}
.football-finance-dashboard .dash-pair-card span{font-size:11px;color:var(--text-secondary,#94a3b8)}
.football-finance-dashboard .dash-pair-card strong{font-size:24px;line-height:1.4;margin-top:8px;overflow-wrap:anywhere}
.football-finance-dashboard .dash-chart-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.football-finance-dashboard .dash-chart-card h4{font-size:15px;margin:0 0 12px;overflow-wrap:anywhere}
.football-finance-dashboard .dash-chart-tabs{display:flex;gap:6px;flex-wrap:wrap}
.football-finance-dashboard .dash-chart-tabs button{min-width:36px;min-height:36px;padding:6px 10px;border-radius:7px;font-size:11px;cursor:pointer}
.football-finance-dashboard .dash-upgrade-box{display:grid;gap:10px;border:0;background:transparent;padding:10px 0 0;min-width:0}
.football-finance-dashboard .dash-upgrade-box strong{font-size:12px;color:#7dd3fc}
.football-finance-dashboard .dash-upgrade-box p{margin:0}
.football-finance-dashboard .dash-upgrade-box .c-btn-secondary{justify-self:start}
.football-finance-dashboard .dash-pie-wrap{min-width:0;gap:16px;flex-wrap:wrap}
.football-finance-dashboard .dash-pie-legend{min-width:0}
.football-finance-dashboard .dash-pie-legend-row span,.football-finance-dashboard .dash-rank-row>span{overflow-wrap:anywhere}
.start-finance-summary~.football-finance-dashboard .dash-finance-layout{gap:16px}
.start-finance-summary~.football-finance-dashboard .dash-pair-card,.start-finance-summary~.football-finance-dashboard .dash-chart-card{padding:18px;border-radius:12px}
@media(max-width:700px){
 .football-finance-dashboard .dash-finance-layout{grid-template-columns:minmax(0,1fr)}
 .football-finance-dashboard .dash-metric-card,.football-finance-dashboard .dash-pair-card,.football-finance-dashboard .dash-chart-card,.start-finance-summary~.football-finance-dashboard .dash-pair-card,.start-finance-summary~.football-finance-dashboard .dash-chart-card{padding:14px}
 .football-finance-dashboard .dash-pair-card{gap:8px}
 .football-finance-dashboard .dash-pair-card>div{padding:10px}
 .football-finance-dashboard .dash-pair-card strong{font-size:20px}
}
</style>
