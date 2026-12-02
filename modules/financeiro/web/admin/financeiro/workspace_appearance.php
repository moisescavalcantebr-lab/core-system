<?php
// The shared navigation marks team-finance pages, including addon detail routes.
// Keep these rules scoped: personal finance and player-facing pages use their own layout.
if (!defined('PROJECT_PATH')) exit;
?>
<style id="finance-workspace-appearance">
.c-page:has(>.finance-section-nav[data-team-finance]){min-width:0}
.c-page:has(>.finance-section-nav[data-team-finance]) [hidden]{display:none!important}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-section-nav{gap:8px;margin-bottom:24px;padding-bottom:16px;border-bottom:1px solid var(--border-color,#334155)}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-section-nav a{display:inline-flex;align-items:center;justify-content:center;min-height:38px;padding:9px 12px;border-radius:7px;line-height:1.4;background:var(--bg-card,#0f172a);font-size:12px}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-section-nav a[aria-current=page]{border-color:#38bdf8;background:#38bdf812;color:var(--text-primary,#e2e8f0)}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-section-nav a:hover{border-color:#38bdf8;color:var(--text-primary,#e2e8f0)}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-page-header{gap:16px;align-items:center;flex-wrap:wrap;margin-bottom:24px}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-page-title{font-size:22px;line-height:1.35;margin:0;overflow-wrap:anywhere}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-page-subtitle{margin:8px 0 0;font-size:12px;line-height:1.6}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-page-header>div{min-width:0}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-page-actions,
.c-page:has(>.finance-section-nav[data-team-finance]) .credit-header-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-page-content{display:grid;gap:16px;min-width:0}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-page-content>*{min-width:0}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-card,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-summary-card,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-recent-card{border-radius:10px;padding:20px;min-width:0;box-sizing:border-box;transform:none}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-page-content>.c-card{margin:0}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-card h2,
.c-page:has(>.finance-section-nav[data-team-finance]) .c-card h3,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-summary-card h3,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-recent-card h3{font-size:16px;line-height:1.5;margin:0 0 10px;overflow-wrap:anywhere}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-card p{font-size:12px;line-height:1.6;overflow-wrap:anywhere}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-btn-secondary{display:inline-flex;align-items:center;justify-content:center;min-height:38px;max-width:100%;padding:9px 12px;border-radius:7px;box-sizing:border-box;font-size:12px;line-height:1.4;text-align:center;white-space:normal;overflow-wrap:anywhere}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-btn-secondary:focus-visible,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-section-nav a:focus-visible{outline:2px solid #38bdf8;outline-offset:3px}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-input{width:100%;max-width:100%;min-width:0;min-height:42px;border-radius:7px;box-sizing:border-box;font-size:13px}
.c-page:has(>.finance-section-nav[data-team-finance]) textarea.c-input{min-height:100px;resize:vertical}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-form-group{min-width:0}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-form-group label{font-size:12px;line-height:1.5}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-form-grid{gap:16px}
.c-page:has(>.finance-section-nav[data-team-finance]) .football-form-embedded{padding:0}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-table-wrapper{max-width:100%;min-width:0;overflow-x:auto;border-radius:8px}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-table th{font-size:11px;line-height:1.5;padding:12px 10px}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-table td{font-size:12px;line-height:1.5;padding:12px 10px}
.c-page:has(>.finance-section-nav[data-team-finance]) .c-badge{border-radius:12px;padding:4px 8px;font-size:11px;line-height:1.4}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-summary-grid,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-overview-grid{gap:16px}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-summary-card.c-card--info{border-top:2px solid #38bdf8}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-summary-main>div>strong{font-size:28px;line-height:1.3;margin:6px 0 0}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-summary-item,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-summary-alert,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-recent-item{border-radius:8px;padding:12px;min-width:0;overflow-wrap:anywhere}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-entry-mobile-item{border-radius:8px;overflow:hidden}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-summary-main+.c-muted{margin:14px 0 0;font-size:12px;line-height:1.6}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-recent-head{align-items:center;flex-wrap:wrap}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-recent-head h3{margin:0 0 4px}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-recent-item strong{font-size:13px;line-height:1.5}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-filter-panel,
.c-page:has(>.finance-section-nav[data-team-finance]) .team-group-players{border-radius:10px}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-filter-card{border-radius:10px;padding:20px}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-category-form-grid,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-category-form-grid.has-parent{grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr));gap:16px}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-category-template-card,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-category-group,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-category-parent-row,
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-category-empty{border-radius:8px;min-width:0}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-category-group-body{min-width:0}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-player-filter{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px 12px;align-items:end}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-player-filter>label{grid-column:1/-1;font-size:12px}
.c-page:has(>.finance-section-nav[data-team-finance]) .finance-player-filter>button{min-height:42px}
@media(max-width:700px){
 .c-page:has(>.finance-section-nav[data-team-finance]) .finance-section-nav{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-bottom:20px;padding-bottom:16px}
 .c-page:has(>.finance-section-nav[data-team-finance]) .finance-section-nav a{min-height:42px;padding:9px 8px;font-size:11px;text-align:center}
 .c-page:has(>.finance-section-nav[data-team-finance]) .c-page-header{align-items:flex-start;gap:12px;margin-bottom:20px}
 .c-page:has(>.finance-section-nav[data-team-finance]) .c-page-title{font-size:20px}
 .c-page:has(>.finance-section-nav[data-team-finance]) .c-page-actions{width:100%}
 .c-page:has(>.finance-section-nav[data-team-finance]) .c-card,
 .c-page:has(>.finance-section-nav[data-team-finance]) .finance-summary-card,
 .c-page:has(>.finance-section-nav[data-team-finance]) .finance-recent-card{padding:16px}
 .c-page:has(>.finance-section-nav[data-team-finance]) .finance-filter-card{padding:0 16px 16px}
 .c-page:has(>.finance-section-nav[data-team-finance]) .football-form-embedded{padding:0}
 .c-page:has(>.finance-section-nav[data-team-finance]) .c-btn-secondary{min-height:42px}
 .c-page:has(>.finance-section-nav[data-team-finance]) .finance-summary-items{grid-template-columns:minmax(0,1fr)}
 .c-page:has(>.finance-section-nav[data-team-finance]) .finance-summary-alert{flex-wrap:wrap}
 .c-page:has(>.finance-section-nav[data-team-finance]) .finance-recent-item{gap:8px}
}
@media(prefers-reduced-motion:reduce){.c-page:has(>.finance-section-nav[data-team-finance]) .c-card{transition:none}}
</style>
