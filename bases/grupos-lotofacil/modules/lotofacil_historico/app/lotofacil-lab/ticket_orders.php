<?php
declare(strict_types=1);

function lotOrderMoney(int $cents): string
{
    return 'R$ ' . number_format($cents / 100, 2, ',', '.');
}

function lotOrderProtectEntry(PDO $pdo, int $entryId): void
{
    if (!$entryId || !$pdo->query("SHOW TABLES LIKE 'lot_lab_ticket_orders'")->fetchColumn()) return;
    $query = $pdo->prepare('SELECT id FROM lot_lab_ticket_orders WHERE debit_entry_id=? OR purchase_entry_id=? LIMIT 1');
    $query->execute([$entryId, $entryId]);
    if ($query->fetchColumn()) {
        http_response_code(422);
        exit('Este lançamento foi confirmado em Ordens de cartelas e faz parte do histórico da operação.');
    }
}

function lotOrderPrice(string $value): int
{
    if (!preg_match('/^([0-9]{1,6})(?:[,.]([0-9]{1,2}))?$/D', trim($value), $parts)) {
        throw new DomainException('Informe o valor da cartela em reais.');
    }
    $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    if (!$cents) {
        throw new DomainException('O valor da cartela deve ser positivo.');
    }
    return $cents;
}

function lotOrderBalance(PDO $pdo, int $userId, int $exclude = 0): int
{
    $query = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN type='income' AND source='balance_deposit' THEN amount
        WHEN type='expense' AND source='balance_usage' THEN -amount ELSE 0 END),0) * 100
        FROM finance_entries WHERE party_type='user' AND party_id=? AND status='paid'");
    $query->execute([$userId]);
    $approved = (int) $query->fetchColumn();
    $query = $pdo->prepare("SELECT COALESCE(SUM(o.amount_cents),0) FROM lot_lab_ticket_orders o
        JOIN lot_lab_virtual_games g ON g.id=o.virtual_game_id
        JOIN lot_lab_virtual_batches b ON b.target_contest=g.target_contest
        WHERE o.user_id=? AND o.status='pending' AND o.id<>? AND b.draw_cutoff_utc>UTC_TIMESTAMP()");
    $query->execute([$userId, $exclude]);
    return $approved - (int) $query->fetchColumn();
}

function lotOrderContest(PDO $pdo, int $gameId): array
{
    $query = $pdo->prepare("SELECT d.id draw_id, d.status, d.contest_number, d.participation_mode, g.numbers,
        (b.draw_cutoff_utc>UTC_TIMESTAMP()) AS open_cutoff FROM lot_lab_virtual_games g
        JOIN lot_lab_virtual_batches b ON b.target_contest=g.target_contest
        JOIN lot_group_draws d ON d.contest_number=g.target_contest
        WHERE g.id=? FOR UPDATE OF d, g");
    $query->execute([$gameId]);
    $draw = $query->fetch(PDO::FETCH_ASSOC);
    if (!$draw || !in_array($draw['status'], ['draft','prepared'], true) || !$draw['open_cutoff']) {
        throw new DomainException('Crie o concurso em Concursos e use uma cartela em rascunho antes do horário de corte.');
    }
    $result = $pdo->prepare('SELECT contest_number FROM lot_official_results WHERE contest_number=? FOR SHARE');
    $result->execute([$draw['contest_number']]);
    if ($result->fetchColumn()) {
        throw new DomainException('O resultado oficial deste concurso já foi registrado.');
    }
    return $draw;
}

function lotOrderDraftCanDelete(array $ticket): bool
{
    return (bool) $ticket['open_cutoff'] && $ticket['official_result'] === null
        && ($ticket['draw_id'] === null || in_array($ticket['status'], ['draft', 'prepared'], true))
        && $ticket['order_id'] === null;
}

function lotOrderReviewTicket(PDO $pdo, int $gameId, bool $lock = false): array|false
{
    $query = $pdo->prepare("SELECT g.id,g.target_contest,g.numbers,g.metrics,d.id draw_id,d.status,d.participation_mode,
        (b.draw_cutoff_utc>UTC_TIMESTAMP()) AS open_cutoff,r.contest_number AS official_result,
        o.id order_id,o.status order_status,o.group_number,o.quota_number
        FROM lot_lab_virtual_games g JOIN lot_lab_virtual_batches b ON b.target_contest=g.target_contest
        LEFT JOIN lot_group_draws d ON d.contest_number=g.target_contest
        LEFT JOIN lot_official_results r ON r.contest_number=g.target_contest
        LEFT JOIN lot_lab_ticket_orders o ON o.id=(SELECT x.id FROM lot_lab_ticket_orders x
            WHERE x.virtual_game_id=g.id ORDER BY (x.status='canceled'),x.id DESC LIMIT 1)
        WHERE g.id=?" . ($lock ? ' FOR UPDATE OF g' : ''));
    $query->execute([$gameId]);
    return $query->fetch(PDO::FETCH_ASSOC);
}

function lotOrderDeleteDraft(PDO $pdo, int $gameId): void
{
    $ticket = lotOrderReviewTicket($pdo, $gameId, true);
    if (!$ticket || !lotOrderDraftCanDelete($ticket)) {
        throw new DomainException('Só é possível excluir um rascunho antes do corte e sem histórico de ordem.');
    }
    $delete = $pdo->prepare('DELETE FROM lot_lab_virtual_games WHERE id=?');
    $delete->execute([$gameId]);
}

function lotOrderNextQuota(PDO $pdo, int $drawId): ?int
{
    $query = $pdo->prepare('SELECT active_quota_number FROM lot_lab_ticket_orders WHERE draw_id=? AND active_quota_number IS NOT NULL');
    $query->execute([$drawId]);
    $free = array_diff(range(1, 50), $query->fetchAll(PDO::FETCH_COLUMN));
    return $free ? reset($free) : null;
}

function lotOrderContestPrice(PDO $pdo, int $drawId): ?int
{
    $query = $pdo->prepare('SELECT amount_cents FROM lot_lab_ticket_orders WHERE draw_id=? ORDER BY id LIMIT 1');
    $query->execute([$drawId]);
    $stored = $query->fetchColumn();
    if ($stored !== false) {
        return (int) $stored;
    }
    $configured = (int) getSetting('lot_lab_ticket_price_cents', 0);
    return $configured > 0 ? $configured : null;
}

function lotOrderMember(PDO $pdo, int $userId): array
{
    $query = $pdo->prepare("SELECT p.id,p.name FROM project_users u JOIN participants p ON p.user_id=u.id
        WHERE u.id=? AND u.role='CLIENT' AND u.status='active' AND p.status='active' FOR UPDATE OF u");
    $query->execute([$userId]);
    $member = $query->fetch(PDO::FETCH_ASSOC);
    if (!$member) {
        throw new DomainException('Selecione um membro ativo com acesso ao projeto.');
    }
    return $member;
}

function lotOrderLink(PDO $pdo, int $gameId, int $userId): int
{
    $draw = lotOrderContest($pdo, $gameId);
    $member = lotOrderMember($pdo, $userId);
    $drawId = (int) $draw['draw_id'];
    $quotas = $draw['participation_mode'] === 'quotas';
    $query = $pdo->prepare('SELECT id FROM lot_lab_ticket_orders WHERE active_game_id=? OR (draw_id=? AND active_user_id=?)');
    $query->execute([$gameId, $drawId, $userId]);
    $existing = $query->fetchColumn();
    $query = $pdo->prepare('SELECT id FROM lot_group_games WHERE draw_id=? AND (numbers=? OR (quota_number IS NULL AND user_id=?))');
    $query->execute([$drawId, $draw['numbers'], $userId]);
    if ($existing || $query->fetchColumn()) {
        throw new DomainException('A cartela ou o membro já tem vínculo neste concurso.');
    }
    $cents = lotOrderContestPrice($pdo, $drawId);
    if ($cents === null) {
        throw new DomainException('Defina o valor padrão em Financeiro → Ordens de cartelas antes de vincular.');
    }
    $balance = lotOrderBalance($pdo, $userId);
    if ($balance < $cents) {
        $needed = $cents - max(0, $balance);
        $pdo->prepare('INSERT INTO lot_lab_balance_notices (draw_id,user_id,needed_cents) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE needed_cents=?')->execute([$drawId, $userId, $needed, $needed]);
        return $needed;
    }
    $slot = null;
    if ($quotas) {
        $slot = lotOrderNextQuota($pdo, $drawId);
        if ($slot === null) throw new DomainException('As 50 cotas do concurso já estão ocupadas.');
        $group = intdiv($slot - 1, 10) + 1;
    } else {
        $query = $pdo->prepare("SELECT COUNT(*) FROM participants p JOIN project_users u ON u.id=p.user_id
            WHERE p.id<? AND p.status='active' AND u.status='active' AND u.role='CLIENT'");
        $query->execute([$member['id']]);
        $group = intdiv((int) $query->fetchColumn(), 10) + 1;
    }
    if ($group > 5) {
        throw new DomainException('O concurso admite até cinco grupos de dez membros.');
    }
    $pdo->prepare('INSERT INTO lot_lab_ticket_orders (draw_id,virtual_game_id,member_id,user_id,group_number,quota_number,amount_cents)
        VALUES (?,?,?,?,?,?,?)')->execute([$drawId, $gameId, $member['id'], $userId, $group, $slot, $cents]);
    $pdo->prepare('DELETE FROM lot_lab_balance_notices WHERE draw_id=? AND user_id=?')->execute([$drawId, $userId]);
    return 0;
}

function lotOrderConfirm(PDO $pdo, int $orderId, int $adminId, callable $saveReceipt): void
{
    $query = $pdo->prepare('SELECT virtual_game_id FROM lot_lab_ticket_orders WHERE id=? FOR UPDATE');
    $query->execute([$orderId]);
    $gameId = (int) $query->fetchColumn();
    $draw = lotOrderContest($pdo, $gameId);
    $query = $pdo->prepare('SELECT * FROM lot_lab_ticket_orders WHERE id=? FOR UPDATE');
    $query->execute([$orderId]);
    $order = $query->fetch(PDO::FETCH_ASSOC);
    if ($order['status'] !== 'pending') {
        throw new DomainException('Esta ordem já foi concluída ou cancelada.');
    }
    $member = lotOrderMember($pdo, (int) $order['user_id']);
    $cents = (int) $order['amount_cents'];
    if (lotOrderBalance($pdo, (int) $order['user_id'], $orderId) < $cents) {
        throw new DomainException('Saldo insuficiente na confirmação. A ordem continua pendente.');
    }

    $receipt = $saveReceipt();
    $amount = sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    $description = 'Concurso ' . $draw['contest_number'] . ' · ordem #' . $orderId;
    $entry = $pdo->prepare("INSERT INTO finance_entries
        (type,title,description,amount,party_type,party_id,party_name,paid_at,status,source,receipt_path,created_by_user_id)
        VALUES ('expense',?,?,?,?,?,?,CURRENT_DATE,'paid',?,?,?)");
    $entry->execute(['Uso de saldo para cartela', $description, $amount, 'user', $order['user_id'], $member['name'], 'balance_usage', null, $adminId]);
    $debit = (int) $pdo->lastInsertId();
    $entry->execute(['Compra de cartela', $description, $amount, 'other', null, null, 'manual', $receipt, $adminId]);
    $purchase = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO lot_group_games (draw_id,member_id,user_id,display_name,group_number,quota_number,numbers)
        VALUES (?,?,?,?,?,?,?)')->execute([$draw['draw_id'], $member['id'], $order['user_id'], $member['name'], $order['group_number'], $order['quota_number'], $draw['numbers']]);
    $realGame = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO lot_ticket_purchases (game_id,finance_entry_id) VALUES (?,?)')->execute([$realGame, $purchase]);
    $pdo->prepare("UPDATE lot_lab_ticket_orders SET status='confirmed',debit_entry_id=?,purchase_entry_id=?,group_game_id=?,confirmed_at=UTC_TIMESTAMP() WHERE id=?")
        ->execute([$debit, $purchase, $realGame, $orderId]);
    $pdo->prepare("UPDATE lot_group_draws SET status='prepared' WHERE id=? AND status='draft'")->execute([$draw['draw_id']]);
}
