<?php
declare(strict_types=1);
if(!defined('PROJECT_PATH')||!defined('PROJECT_URL'))return null;
global $pdo;
if(!$pdo instanceof PDO)return null;
require_once PROJECT_PATH.'/web/admin/almoxarifado/service.php';
try{
    $summary=(new EpiService($pdo))->dashboardSummary((int)($_SESSION['project_user_id']??0));
}catch(DomainException){return null;}
catch(PDOException){
    error_log('EPI dashboard: indicadores indisponíveis.');
    return ['type'=>'panel','module'=>'almoxarifado','group'=>'almoxarifado','group_label'=>'EPIs','order'=>35,'size'=>'wide','html'=>'<section class="c-card"><h3>Gestão de EPIs</h3><p>Indicadores temporariamente indisponíveis. Tente novamente em alguns instantes.</p></section>'];
}
$escape=static fn(mixed $value):string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$url=PROJECT_URL.'/admin/almoxarifado';
$metrics=['awaiting_review'=>'Aguardando análise','in_progress'=>'Em atendimento','ready'=>'Prontos para retirada','delivered_month'=>'Entregues no mês'];
$details=['awaiting_review'=>'Solicitados e em análise','in_progress'=>'Aprovados e em preparação','ready'=>'Aguardando o funcionário','delivered_month'=>'Entregas em '.$summary['month']];
ob_start(); ?>
<section class="c-card epi-dashboard">
    <header><div><span class="epi-dashboard-eyebrow">GESTÃO DE EPIs</span><h3>Visão geral dos EPIs</h3><p>Os indicadores contabilizam itens de EPI. Atualizados ao abrir a página.</p></div><div class="epi-dashboard-actions"><a class="c-btn-secondary" href="<?= $escape($url) ?>/index.php">Catálogo</a><a class="c-btn-secondary" href="<?= $escape($url) ?>/requests.php">Ver solicitações</a></div></header>
    <div class="epi-dashboard-metrics"><?php foreach($metrics as$key=>$label): ?><div class="epi-dashboard-metric epi-dashboard-<?= $key ?>"><span><?= $escape($label) ?></span><strong><?= $summary['counts'][$key] ?></strong><small><?= $escape($details[$key]) ?></small></div><?php endforeach; ?></div>
    <div class="epi-dashboard-pending"><h4>Pendências mais antigas</h4><p>Até cinco itens ainda não concluídos. Horários de Brasília.</p>
    <?php if(!$summary['oldest']): ?><p>Nenhum item pendente no momento.</p><?php else: ?><ul><?php foreach($summary['oldest']as$item): ?><li><div><a href="<?= $escape($url) ?>/<?= $item['order_id']?'order.php?id='.(int)$item['order_id']:'request.php?id='.(int)$item['id'] ?>">#<?= (int)$item['id'] ?> · <?= $escape($item['product_name']) ?></a><span><?= $escape($item['employee_name']) ?></span></div><div><span class="epi-dashboard-status"><?= $escape(EpiService::STATES[$item['status']]??$item['status']) ?></span><small><?= $escape((new DateTimeImmutable($item['created_at'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i')) ?></small></div></li><?php endforeach; ?></ul><?php endif; ?>
    </div>
</section>
<style>
.epi-dashboard{grid-column:1/-1;min-width:0;padding:20px!important}.epi-dashboard header{display:flex;align-items:flex-start;justify-content:space-between;gap:16px}.epi-dashboard h3{font-size:18px;margin:5px 0 8px}.epi-dashboard h4{font-size:14px;margin:0 0 6px}.epi-dashboard p,.epi-dashboard small{font-size:12px;color:var(--text-secondary);line-height:1.5}.epi-dashboard p{margin:0}.epi-dashboard-eyebrow{font-size:10px;letter-spacing:.1em;color:var(--primary-color,#3b82f6);font-weight:700}.epi-dashboard-actions{display:flex;flex-wrap:wrap;gap:8px}.epi-dashboard-actions a{padding:9px 12px;font-size:12px;text-decoration:none}.epi-dashboard-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-top:20px}.epi-dashboard-metric{display:grid;gap:8px;min-width:0;border:1px solid var(--border-color);border-top:3px solid var(--primary-color,#3b82f6);border-radius:9px;padding:16px;background:var(--bg-main)}.epi-dashboard-metric>span{font-size:12px}.epi-dashboard-metric strong{font-size:28px;line-height:1.2}.epi-dashboard-awaiting_review{border-top-color:#f59e0b}.epi-dashboard-ready{border-top-color:#22c55e}.epi-dashboard-delivered_month{border-top-color:#8b5cf6}.epi-dashboard-pending{margin-top:22px}.epi-dashboard-pending ul{list-style:none;padding:0;margin:12px 0 0}.epi-dashboard-pending li{display:flex;justify-content:space-between;gap:16px;padding:12px 0;border-top:1px solid var(--border-color);font-size:13px}.epi-dashboard-pending li>div{display:grid;gap:5px;min-width:0;overflow-wrap:anywhere}.epi-dashboard-pending li>div:last-child{text-align:right;flex-shrink:0}.epi-dashboard-pending li a{color:var(--primary-color,#3b82f6);text-decoration:none}.epi-dashboard-pending li a:hover{text-decoration:underline}.epi-dashboard-status{font-size:12px}.epi-dashboard a:focus-visible{outline:2px solid var(--primary-color,#3b82f6);outline-offset:3px}@media(max-width:800px){.epi-dashboard-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:520px){.epi-dashboard header{flex-direction:column}.epi-dashboard-pending li{flex-direction:column;gap:8px}.epi-dashboard-pending li>div:last-child{text-align:left}.epi-dashboard{padding:16px!important}}
</style>
<?php
return ['type'=>'panel','module'=>'almoxarifado','group'=>'almoxarifado','group_label'=>'EPIs','order'=>35,'size'=>'wide','html'=>(string)ob_get_clean()];
