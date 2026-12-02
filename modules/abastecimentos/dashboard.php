<?php
declare(strict_types=1);
global $pdo;
$user = function_exists('projectUser') ? projectUser() : null;
if (!$pdo instanceof PDO || !$user || ($user['role'] ?? '') !== 'ADMIN' || ($user['status'] ?? '') !== 'active') return [];
require_once PROJECT_PATH.'/web/admin/abastecimentos/helpers.php';
fuelEnsureSchema($pdo);
$data = fuelAnalytics(fuelRecords($pdo,(int)$user['id']),fuelToday());
ob_start();
?>
<section class="dash-module fuel-panel"><div class="dash-module-head"><h3>Abastecimentos</h3><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/abastecimentos/index.php">Registrar abastecimento</a></div><div class="fuel-metrics"><?php foreach (['Gasto neste mês'=>fuelMoney($data['month']),'Total gasto'=>fuelMoney($data['total']),'Último consumo'=>fuelConsumption($data['last']),'Consumo médio'=>fuelConsumption($data['average'])] as $label=>$value): ?><div><span><?= $label ?></span><strong><?= $value ?></strong></div><?php endforeach; ?></div></section>
<style>
.fuel-panel { grid-column:1/-1; width:100%; min-width:0; box-sizing:border-box; }
.fuel-panel .dash-module-head h3 { font-size:17px; }
@media(max-width:760px) {
    .fuel-panel .dash-module-head { flex-wrap:wrap; align-items:center; }
    .fuel-panel .dash-module-head a { min-height:44px; display:inline-flex; align-items:center; justify-content:center; box-sizing:border-box; max-width:100%; white-space:normal; text-align:center; }
}
</style>
<?php require PROJECT_PATH.'/web/admin/abastecimentos/ui.php'; return ['type'=>'panel','module'=>'abastecimentos','group'=>'abastecimentos','group_label'=>'Abastecimentos','order'=>58,'size'=>'wide','html'=>ob_get_clean()];
