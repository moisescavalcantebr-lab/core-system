<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
require_once __DIR__.'/helpers.php';
$owner = fuelOwner();
fuelEnsureSchema($pdo);
$title = 'Abastecimentos';
$url = PROJECT_URL.'/admin/abastecimentos/index.php';
$error = '';
$entry = [];
$id = 0;
$token = bin2hex(random_bytes(16));
try {
    $id = isset($_GET['id']) ? fuelInteger($_GET['id'], 1) : 0;
    if ($id) {
        foreach (fuelRecords($pdo,$owner) as $row) if ((int)$row['id'] === $id) $entry = $row;
        if (!$entry) { http_response_code(404); exit('Abastecimento não encontrado.'); }
    }
} catch (InvalidArgumentException $e) { http_response_code(400); exit('Identificador inválido.'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['_csrf'] ?? null)) { http_response_code(403); exit('Requisição inválida.'); }
    csrf_verify();
    try {
        $operation = fuelText($_POST['operation'] ?? '');
        $revision = fuelInteger($_POST['revision'] ?? '0');
        if ($operation === 'save') {
            $token = fuelText($_POST['request_key'] ?? '');
            fuelSave($pdo,$owner,$id,$_POST,$revision,$token);
            flash('success','Abastecimento salvo.');
        } elseif ($operation === 'delete' && !$id) {
            fuelDelete($pdo,$owner,fuelInteger($_POST['id'] ?? '',1),$revision);
            flash('success','Abastecimento excluído.');
        } else { throw new InvalidArgumentException('Operação inválida.'); }
        redirect($url);
    } catch (Throwable $e) {
        $error = $e instanceof InvalidArgumentException ? $e->getMessage() : 'Não foi possível salvar. Atualize a página e tente novamente.';
        if (($_POST['operation'] ?? '') === 'save') {
            foreach (['filled_on','odometer','liters','amount','full_tank','revision'] as $field) $entry[$field] = is_scalar($_POST[$field] ?? null) ? $_POST[$field] : '';
            $entry['full_tank'] = isset($_POST['full_tank']) ? $entry['full_tank'] : '0';
        }
    }
}
$data = fuelAnalytics(fuelRecords($pdo,$owner),fuelToday());
ob_start();
?>
<div class="c-page fuel-page">
<div class="c-page-header"><h1 class="c-page-title">Abastecimentos</h1><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/dashboard.php">Dashboard</a></div>
<div class="c-page-content">
<?php flash_show(); ?>
<?php if ($error): ?><p class="fuel-error" role="alert"><?= fuelEscape($error) ?></p><?php endif; ?>
<div class="fuel-metrics">
<?php foreach (['Gasto neste mês'=>fuelMoney($data['month']),'Total gasto'=>fuelMoney($data['total']),'Último consumo'=>fuelConsumption($data['last']),'Consumo médio'=>fuelConsumption($data['average'])] as $label=>$value): ?>
<div><span><?= $label ?></span><strong><?= $value ?></strong></div>
<?php endforeach; ?>
</div>
<section class="fuel-section"><h2><?= $id ? 'Editar abastecimento' : 'Registrar abastecimento' ?></h2>
<form method="post" class="fuel-form">
<?= csrf_field() ?><input type="hidden" name="operation" value="save"><input type="hidden" name="revision" value="<?= (int)($entry['revision'] ?? 0) ?>"><input type="hidden" name="request_key" value="<?= fuelEscape($token) ?>">
<label>Data<input class="c-input" type="date" name="filled_on" required max="<?= fuelToday() ?>" value="<?= fuelEscape($entry['filled_on'] ?? fuelToday()) ?>"></label>
<label>Km do painel<input class="c-input" name="odometer" inputmode="numeric" pattern="[0-9]{1,9}" maxlength="9" placeholder="Ex.: 45500" required value="<?= fuelEscape($entry['odometer'] ?? '') ?>"></label>
<label>Litros<input class="c-input" name="liters" inputmode="decimal" placeholder="Ex.: 40,5" required value="<?= fuelEscape(isset($entry['liters']) ? (str_contains((string)$entry['liters'],',') ? $entry['liters'] : str_replace('.',',',(string)$entry['liters'])) : '') ?>"></label>
<label>Valor gasto (R$)<input class="c-input" name="amount" inputmode="decimal" placeholder="Ex.: 240,00" required value="<?= fuelEscape(isset($entry['amount']) ? (str_contains((string)$entry['amount'],',') ? $entry['amount'] : str_replace('.',',',(string)$entry['amount'])) : '') ?>"></label>
<label class="fuel-check"><input type="checkbox" name="full_tank" value="1" <?= (string)($entry['full_tank'] ?? '1') === '1' ? 'checked' : '' ?>> Completou o tanque</label>
<div class="fuel-actions"><button class="c-btn-secondary" type="submit"><?= $id ? 'Salvar alteração' : 'Salvar abastecimento' ?></button><?php if ($id): ?><a class="c-btn-secondary" href="<?= fuelEscape($url) ?>">Cancelar</a><?php endif; ?></div>
</form>
<p class="fuel-muted">Use sempre o mesmo veículo. O primeiro tanque cheio é o ponto de partida. Abastecimentos parciais entram no cálculo no próximo tanque cheio.</p>
</section>
<section class="fuel-section"><h2>Histórico <span class="fuel-muted">(<?= count($data['rows']) ?>)</span></h2>
<?php if (!$data['rows']): ?><p class="fuel-muted">Registre seu primeiro abastecimento para começar. Os gastos aparecem desde o primeiro lançamento.</p><?php else: ?>
<div class="fuel-scroll"><table class="c-table"><thead><tr><th>Data</th><th>Km do painel</th><th>Litros</th><th>Valor gasto</th><th>Tanque</th><th>Consumo</th><th>Ações</th></tr></thead><tbody>
<?php foreach (array_reverse($data['rows']) as $row): ?>
<tr><td><?= (new DateTimeImmutable($row['filled_on']))->format('d/m/Y') ?></td><td><?= number_format((int)$row['odometer'],0,',','.') ?></td><td><?= number_format((float)$row['liters'],3,',','.') ?> L</td><td><strong><?= fuelMoney(fuelUnits($row['amount'],2)) ?></strong></td><td><?= (int)$row['full_tank'] ? 'Cheio' : 'Parcial' ?></td><td><?= fuelConsumption($row['consumption']) ?><small class="fuel-muted"><?= $row['consumption'] === null ? fuelEscape($row['consumption_note']) : number_format($row['distance'],0,',','.').' km no intervalo' ?></small></td><td><div class="fuel-actions"><a class="c-btn-secondary" href="<?= fuelEscape($url.'?id='.$row['id']) ?>" aria-label="Editar abastecimento de <?= fuelEscape($row['filled_on']) ?>">Editar</a><form method="post" action="<?= fuelEscape($url) ?>" data-fuel-delete><?= csrf_field() ?><input type="hidden" name="operation" value="delete"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="revision" value="<?= (int)$row['revision'] ?>"><button class="c-btn-secondary" aria-label="Excluir abastecimento de <?= fuelEscape($row['filled_on']) ?>">Excluir</button></form></div></td></tr>
<?php endforeach; ?>
</tbody><tfoot><tr><th colspan="3">Total gasto</th><th><?= fuelMoney($data['total']) ?></th><td colspan="3"></td></tr></tfoot></table></div>
<?php endif; ?>
</section></div></div>
<script>document.querySelectorAll('[data-fuel-delete]').forEach(form => form.addEventListener('submit', event => { if (!confirm('Excluir este abastecimento? O consumo será recalculado.')) event.preventDefault(); }));</script>
<?php require __DIR__.'/ui.php'; $content = ob_get_clean(); require APP_PATH.'/views/layout_admin.php'; ?>
