<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/helpers.php';affiliateRequireAdmin();
try {[$from,$to]=affiliatePeriod($_GET);} catch(InvalidArgumentException $e) {http_response_code(422);exit(affiliateEscape($e->getMessage()));}
$summary=affiliateSummary($pdo,$from,$to);
$offerCount=(int)$pdo->query('SELECT COUNT(*) FROM affiliate_offers')->fetchColumn();
$title='Afiliados';ob_start(); ?>
<link rel="stylesheet" href="<?= PROJECT_URL ?>/assets/afiliados/admin.css">
<div class="c-page-header"><div><span class="affiliate-eyebrow">Sua operação</span><h1>Afiliados</h1><p>Ofertas e acompanhamento manual das suas comissões.</p></div><a class="c-btn-primary" href="<?= PROJECT_URL ?>/admin/afiliados/edit.php?type=commission">Registrar comissão</a></div>
<?php affiliateTabs('summary');flash_show(); ?>
<div class="c-card"><?php affiliatePeriodForm($from,$to); ?><p class="affiliate-muted">Posição atual das comissões pela data de origem e dos custos pela data do gasto, dentro do período escolhido.</p></div>
<?php if(!$offerCount): ?><section class="c-card affiliate-empty"><h2>Comece pela primeira oferta</h2><p>Cadastre o programa, seu link de indicação e a moeda da comissão. Depois registre os resultados informados pelo parceiro.</p><a class="c-btn-primary" href="<?= PROJECT_URL ?>/admin/afiliados/edit.php?type=offer">Cadastrar oferta</a></section><?php endif; ?>
<?php if(!$summary): ?><section class="c-card"><h2>Sem resultados neste período</h2><p>As comissões e os custos registrados aparecerão aqui, separados por moeda.</p></section><?php endif; ?>
<?php foreach($summary as $item): ?><section class="c-card affiliate-currency"><div class="affiliate-currency-heading"><h2><?= $item['currency'] ?></h2><span>Valores registrados manualmente</span></div>
<div class="affiliate-metrics"><?php foreach(['pending'=>'Pendentes','approved'=>'Aprovadas','paid'=>'Recebidas','refunded'=>'Estornadas'] as $key=>$label): ?><div><span><?= $label ?></span><strong><?= affiliateMoney($item[$key],$item['currency']) ?></strong></div><?php endforeach; ?></div>
<div class="affiliate-totals"><div><span>Custos ativos</span><strong><?= affiliateMoney($item['cost'],$item['currency']) ?></strong></div><div><span>Resultado parcial após custos</span><strong <?= str_starts_with($item['after_costs'],'-')?'class="affiliate-negative"':'' ?>><?= affiliateMoney($item['after_costs'],$item['currency']) ?></strong><small>Aprovadas + recebidas − custos ativos</small></div></div>
</section><?php endforeach; ?>
<?php if($summary): ?><p class="affiliate-muted">Pendentes ficam fora do resultado. Estornadas já estão excluídas das aprovadas e recebidas. Este resumo não representa fluxo de caixa por data de pagamento.</p><?php endif; ?>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
