<?php
declare(strict_types=1);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
requireProjectAdmin();
if (!lotStartActive($project) || (projectUser()['status'] ?? '') !== 'active') {
    http_response_code(403);
    exit('Acesso negado.');
}
require __DIR__ . '/helpers.php';
require APP_PATH . '/lotofacil-lab/dashboard_data.php';
require APP_PATH . '/lotofacil-lab/ticket_orders.php';

$url = PROJECT_URL . '/admin/financeiro/ordens_cartelas.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    projectUploadVerify($url);
    $path = null;
    try {
        if (($_POST['acao'] ?? '') === 'preco') {
            $value = is_string($_POST['valor'] ?? null) ? $_POST['valor'] : '';
            setSetting('lot_lab_ticket_price_cents', (string) lotOrderPrice($value), 'lotofacil');
            flash('success', 'Valor padrão da cartela salvo.');
            redirect($url);
        }
        $order = filter_var($_POST['ordem'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$order) throw new DomainException('Selecione uma ordem válida.');
        $pdo->beginTransaction();
        if (($_POST['acao'] ?? '') === 'cancelar') {
            $update = $pdo->prepare("UPDATE lot_lab_ticket_orders SET status='canceled' WHERE id=? AND status='pending'");
            $update->execute([$order]);
            if (!$update->rowCount()) throw new DomainException('Só é possível cancelar uma ordem pendente.');
            $message = 'Ordem cancelada. A reserva foi liberada.';
        } elseif (($_POST['acao'] ?? '') === 'confirmar') {
            lotOrderConfirm($pdo, $order, (int) projectUser()['id'], static function () use (&$path): string {
                $file = $_FILES['comprovante'] ?? [];
                $temporary = $file['tmp_name'] ?? '';
                $extension = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
                $types = ['pdf'=>'application/pdf','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp'];
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($temporary)
                    || ($file['size'] ?? 0) > projectUploadMaxBytes(5 * 1024 * 1024)
                    || !isset($types[$extension]) || (new finfo(FILEINFO_MIME_TYPE))->file($temporary) !== $types[$extension]) {
                    throw new DomainException('Anexe um comprovante PDF, JPG, PNG ou WebP de até 5 MB.');
                }
                $path = financeReceiptUpload($file, 'ordem_cartela');
                if ($path === null) throw new DomainException('Não foi possível anexar o comprovante.');
                return $path;
            });
            $message = 'Ordem confirmada. Saldo debitado e cartela adicionada ao concurso.';
        } else {
            throw new DomainException('Ação inválida.');
        }
        $pdo->commit();
        flash('success', $message);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($path !== null) {
            $file = STORAGE_PATH . '/uploads/finance_receipts/' . basename($path);
            if (is_file($file)) unlink($file);
        }
        flash('error', $exception instanceof DomainException ? $exception->getMessage() : 'Não foi possível concluir a ordem.');
    }
    redirect($url);
}

$orders = $pdo->query("SELECT o.*, d.contest_number,p.name,g.numbers,b.draw_cutoff_utc FROM lot_lab_ticket_orders o
    JOIN lot_group_draws d ON d.id=o.draw_id JOIN participants p ON p.id=o.member_id
    JOIN lot_lab_virtual_games g ON g.id=o.virtual_game_id JOIN lot_lab_virtual_batches b ON b.target_contest=g.target_contest
    ORDER BY (o.status='pending') DESC,o.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$defaultPrice = (int) getSetting('lot_lab_ticket_price_cents', 0);
$title = 'Ordens de cartelas';
ob_start();
?>
<div class="c-page">
    <header class="c-page-header"><h1>Ordens de cartelas</h1>
        <a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/index.php">Voltar ao Financeiro</a></header>
    <div class="c-page-content">
        <?php flash_show(); ?>
        <section class="c-card">
            <h2>Valor padrão da cartela</h2>
            <form method="post">
                <?= csrf_field() ?><input type="hidden" name="acao" value="preco">
                <label>Valor (R$) <input class="c-input" name="valor" inputmode="decimal" required
                    value="<?= $defaultPrice > 0 ? lotDashEscape(number_format($defaultPrice / 100, 2, ',', '')) : '' ?>"></label>
                <button class="c-btn-secondary" type="submit">Salvar valor padrão</button>
            </form>
            <p>Concursos que já têm ordem conservam o valor da primeira ordem.</p>
        </section>
        <?php if (!$orders): ?><p class="c-card">Nenhuma ordem registrada.</p><?php endif; ?>
        <?php foreach ($orders as $order): ?>
            <section class="c-card">
                <h2>Ordem #<?= (int) $order['id'] ?> · Concurso <?= (int) $order['contest_number'] ?></h2>
                <p><?= lotDashEscape($order['name']) ?> · <?= lotDashEscape(lotOrderMoney((int) $order['amount_cents'])) ?> ·
                    <?= ['pending'=>'Aguardando comprovante','confirmed'=>'Confirmada','canceled'=>'Cancelada'][$order['status']] ?></p>
                <?php if ($order['quota_number'] !== null): ?><p>Grupo <?= (int) $order['group_number'] ?> · Cota <?= (int) $order['quota_number'] ?></p><?php endif; ?>
                <p><?= lotDashEscape($order['numbers']) ?></p>
                <?php if ($order['status'] === 'pending'): ?>
                    <form method="post" enctype="multipart/form-data">
                        <?= csrf_field() ?><input type="hidden" name="ordem" value="<?= (int) $order['id'] ?>">
                        <label>Comprovante <input class="c-input" type="file" name="comprovante" accept=".pdf,.jpg,.jpeg,.png,.webp" required></label>
                        <button class="c-btn-secondary" name="acao" value="confirmar">Confirmar e debitar</button>
                        <button class="c-btn-secondary" name="acao" value="cancelar" formnovalidate>Cancelar ordem</button>
                    </form>
                <?php elseif ($order['status'] === 'confirmed'): ?>
                    <a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/grupos-lotofacil/ticket_receipt.php?id=<?= (int) $order['draw_id'] ?>&amp;game=<?= (int) $order['group_game_id'] ?>&amp;view=1">Ver comprovante</a>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
</div>
<?php
$content = ob_get_clean();
require APP_PATH . '/views/layout_admin.php';
