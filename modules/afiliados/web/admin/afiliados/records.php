<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/helpers.php';affiliateRequireAdmin();
$type=$_GET['type']??'';
if(!is_string($type) || !in_array($type,['commission','cost'],true)) {http_response_code(404);exit('Pagina nao encontrada.');}
try {[$from,$to]=affiliatePeriod($_GET);}catch(InvalidArgumentException $e){http_response_code(422);exit(affiliateEscape($e->getMessage()));}
$table=affiliateTypes()[$type];$q=$pdo->prepare('SELECT r.*,o.name AS offer_name FROM '.$table.' r LEFT JOIN affiliate_offers o ON o.id=r.offer_id WHERE r.occurred_on BETWEEN ? AND ? ORDER BY r.occurred_on DESC,r.id DESC LIMIT 200');$q->execute([$from,$to]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
$title=$type==='commission'?'Comissões':'Custos';ob_start(); ?>
<link rel="stylesheet" href="<?= PROJECT_URL ?>/assets/afiliados/admin.css">
<div class="c-page-header"><div><h1><?= $title ?></h1><p><?= $type==='commission'?'Resultados informados pelo parceiro, com referência e histórico.':'Gastos da sua operação, separados por moeda.' ?></p></div><a class="c-btn-primary" href="<?= PROJECT_URL ?>/admin/afiliados/edit.php?type=<?= $type ?>"><?= $type==='commission'?'Registrar comissão':'Registrar custo' ?></a></div>
<?php affiliateTabs($type);flash_show(); ?>
<div class="c-card"><?php affiliatePeriodForm($from,$to,$type); ?></div>
<div class="c-card"><?php if(!$rows): ?><h2>Nenhum registro neste período</h2><?php else: ?><p class="affiliate-muted">Até 200 registros mais recentes do período.</p><div class="affiliate-table"><table class="c-table"><thead><tr><th>Data</th><th><?= $type==='commission'?'Referência / oferta':'Descrição / oferta' ?></th><th>Valor</th><th>Status</th><th>Ação</th></tr></thead><tbody><?php foreach($rows as $row): ?><tr><td><?= $row['occurred_on'] ?></td><td><strong><?= affiliateEscape($row[$type==='commission'?'external_reference':'description']) ?></strong><br><small><?= affiliateEscape($row['offer_name']?:'Sem oferta vinculada') ?></small></td><td class="affiliate-money"><?= affiliateMoney($row['amount'],$row['currency']) ?></td><td><?= affiliateStatuses($type)[$row['status']] ?></td><td><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/afiliados/edit.php?type=<?= $type ?>&id=<?= (int)$row['id'] ?>">Editar / histórico</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
