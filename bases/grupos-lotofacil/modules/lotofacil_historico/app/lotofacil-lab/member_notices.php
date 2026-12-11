<?php
declare(strict_types=1);

$noticeUserId = (int) (projectUser()['id'] ?? 0);
if (!$noticeUserId) {
    return;
}
$memberQuotaOrders = [];
if ($pdo->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
    AND TABLE_NAME='lot_lab_ticket_orders' AND COLUMN_NAME='quota_number'")->fetchColumn()) {
    $memberQuotaQuery = $pdo->prepare("SELECT o.draw_id,o.group_number,o.quota_number,o.amount_cents,o.status,
        d.contest_number,d.status AS draw_status,
        (b.draw_cutoff_utc <= UTC_TIMESTAMP() OR r.contest_number IS NOT NULL) AS closed
        FROM lot_lab_ticket_orders o JOIN lot_group_draws d ON d.id=o.draw_id
        JOIN lot_lab_virtual_games g ON g.id=o.virtual_game_id
        JOIN lot_lab_virtual_batches b ON b.target_contest=g.target_contest
        LEFT JOIN lot_official_results r ON r.contest_number=d.contest_number
        WHERE o.user_id=? AND o.quota_number IS NOT NULL AND o.status IN ('pending','confirmed')
        ORDER BY d.contest_number DESC,o.quota_number LIMIT 50");
    $memberQuotaQuery->execute([$noticeUserId]);
    $memberQuotaOrders = $memberQuotaQuery->fetchAll(PDO::FETCH_ASSOC);
}
$balanceNotices = [];
if ($pdo->query("SHOW TABLES LIKE 'lot_lab_balance_notices'")->fetchColumn()) {
    $balanceNoticeQuery = $pdo->prepare("SELECT d.contest_number,n.needed_cents FROM lot_lab_balance_notices n
        JOIN lot_group_draws d ON d.id=n.draw_id
        WHERE n.user_id=? AND d.status IN ('draft','prepared')
        AND NOT EXISTS (SELECT 1 FROM lot_official_results r WHERE r.contest_number=d.contest_number)
        ORDER BY d.contest_number DESC LIMIT 5");
    $balanceNoticeQuery->execute([$noticeUserId]);
    $balanceNotices = $balanceNoticeQuery->fetchAll(PDO::FETCH_ASSOC);
}
?>
<?php if ($memberQuotaOrders): ?>
<section class="c-card">
    <h2>Minhas cotas</h2>
    <?php foreach ($memberQuotaOrders as $quotaOrder):
        $isConfirmed = $quotaOrder['status'] === 'confirmed';
        $canViewGroup = $isConfirmed && in_array($quotaOrder['draw_status'], ['published', 'checked'], true);
        ?>
        <p>
            <strong>Concurso <?= (int) $quotaOrder['contest_number'] ?></strong> · Grupo <?= (int) $quotaOrder['group_number'] ?>
            · Cota <?= (int) $quotaOrder['quota_number'] ?>
            · <span class="c-badge"><?= $isConfirmed ? 'Confirmada' : 'Pendente' ?></span>
            <br>
            <?php if ($isConfirmed): ?>
                R$ <?= number_format((int) $quotaOrder['amount_cents'] / 100, 2, ',', '.') ?> debitados.
                <?php if ($canViewGroup): ?>
                    <a class="lot-receipt-link" href="?id=<?= (int) $quotaOrder['draw_id'] ?>">Ver meu grupo</a>
                <?php else: ?>Aguardando publicação do grupo.<?php endif; ?>
            <?php elseif ($quotaOrder['closed']): ?>
                Prazo de confirmação encerrado.
            <?php else: ?>
                Aguardando comprovante · R$ <?= number_format((int) $quotaOrder['amount_cents'] / 100, 2, ',', '.') ?> reservados.
            <?php endif; ?>
        </p>
    <?php endforeach; ?>
</section>
<?php endif; ?>
<?php if ($balanceNotices): ?>
<section class="c-card">
    <h2>Avisos de saldo</h2>
    <?php foreach ($balanceNotices as $notice): ?>
        <p>Concurso <?= (int) $notice['contest_number'] ?> · Faltaram R$ <?= number_format((int) $notice['needed_cents'] / 100, 2, ',', '.') ?> para vincular sua cartela.</p>
    <?php endforeach; ?>
</section>
<?php endif; ?>
