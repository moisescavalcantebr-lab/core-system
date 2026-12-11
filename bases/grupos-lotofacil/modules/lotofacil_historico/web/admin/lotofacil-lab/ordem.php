<?php
declare(strict_types=1);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
requireProjectAdmin();
if (!lotStartActive($project) || (projectUser()['status'] ?? '') !== 'active') {
    http_response_code(403);
    exit('Acesso negado.');
}
require APP_PATH . '/lotofacil-lab/dashboard_data.php';
require APP_PATH . '/lotofacil-lab/ticket_orders.php';

$game = filter_var($_GET['cartela'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$labUrl = PROJECT_URL . '/admin/lotofacil-lab/index.php?aba=cartelas';
$financeUrl = PROJECT_URL . '/admin/financeiro/ordens_cartelas.php';
$ticket = $game ? lotOrderReviewTicket($pdo, $game) : false;
if (!$ticket) {
    http_response_code(404);
    exit('Cartela virtual não encontrada.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['_csrf'] ?? null)) {
        http_response_code(403);
        exit('Acesso negado.');
    }
    csrf_verify();
    try {
        $action = $_POST['acao'] ?? '';
        $pdo->beginTransaction();
        if ($action === 'excluir') {
            lotOrderDeleteDraft($pdo, $game);
            $pdo->commit();
            flash('success', 'Cartela em rascunho excluída.');
            redirect($labUrl);
        }
        if ($action !== 'vincular') {
            throw new DomainException('Ação inválida.');
        }
        $user = filter_var($_POST['membro'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$user) {
            throw new DomainException('Selecione o membro.');
        }
        $needed = lotOrderLink($pdo, $game, $user);
        $pdo->commit();
        if (!$needed) {
            flash('success', 'Ordem criada. O saldo será debitado quando você confirmar o comprovante.');
            redirect($financeUrl);
        }
        flash('error', 'Saldo insuficiente. Faltam ' . lotOrderMoney($needed) . '. Aviso registrado para o membro.');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', $exception instanceof DomainException ? $exception->getMessage() : 'Não foi possível concluir a ação.');
    }
    redirect(PROJECT_URL . '/admin/lotofacil-lab/ordem.php?cartela=' . $game);
}
$cents = lotOrderContestPrice($pdo, (int) $ticket['draw_id']);
$byQuota = $ticket['participation_mode'] === 'quotas';
$nextQuota = $byQuota ? lotOrderNextQuota($pdo, (int) $ticket['draw_id']) : null;
$metrics = json_decode($ticket['metrics'], true, 512, JSON_THROW_ON_ERROR);
$members = $pdo->query("SELECT u.id,p.name FROM project_users u JOIN participants p ON p.user_id=u.id
    WHERE u.role='CLIENT' AND u.status='active' AND p.status='active' ORDER BY p.id")->fetchAll(PDO::FETCH_ASSOC);
$title = 'Revisar cartela';
ob_start();
?>
<div class="c-page">
    <header class="c-page-header"><h1>Revisar cartela · concurso <?= (int) $ticket['target_contest'] ?></h1>
        <a class="c-btn-secondary" href="<?= lotDashEscape($labUrl) ?>">Voltar às cartelas</a></header>
    <div class="c-page-content">
        <?php flash_show(); ?>
        <section class="c-card">
            <h2>Dezenas</h2><p><strong><?= lotDashEscape($ticket['numbers']) ?></strong></p>
            <?php if (isset($metrics['impares'], $metrics['repetidas'], $metrics['soma'])): ?>
                <p><?= (int) $metrics['impares'] ?> ímpares · <?= (int) $metrics['repetidas'] ?> repetidas · soma <?= (int) $metrics['soma'] ?></p>
            <?php endif; ?>
            <?php if (in_array($ticket['order_status'], ['pending','confirmed'], true)): ?>
                <p><?= $ticket['order_status'] === 'pending' ? 'Ordem aguardando comprovante' : 'Ordem confirmada' ?>
                    <?php if ($ticket['quota_number'] !== null): ?> · Grupo <?= (int) $ticket['group_number'] ?> · Cota <?= (int) $ticket['quota_number'] ?><?php endif; ?></p>
                <a class="c-btn-secondary" href="<?= lotDashEscape($financeUrl) ?>">Ver ordem no Financeiro</a>
            <?php elseif (!$ticket['draw_id']): ?><p>Crie este concurso na área <a href="<?= PROJECT_URL ?>/admin/grupos-lotofacil/index.php">Concursos</a> antes de vincular.</p>
            <?php elseif (!in_array($ticket['status'], ['draft','prepared'], true) || !$ticket['open_cutoff'] || $ticket['official_result'] !== null): ?>
                <p>O concurso está fechado para novos vínculos.</p>
            <?php elseif ($byQuota && $nextQuota === null): ?><p>As 50 cotas do concurso estão ocupadas.</p>
            <?php elseif ($cents === null): ?>
                <p>Defina o valor padrão em <a href="<?= lotDashEscape($financeUrl) ?>">Ordens de cartelas</a> antes de vincular.</p>
            <?php elseif (!$members): ?><p>Cadastre um membro ativo para vincular.</p>
            <?php else: ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="acao" value="vincular">
                    <label>Membro <select name="membro" class="c-input" required><option value="">Selecione</option>
                        <?php foreach ($members as $member): ?><option value="<?= (int) $member['id'] ?>"><?= lotDashEscape($member['name']) ?></option><?php endforeach; ?>
                    </select></label>
                    <p>Valor por cartela <strong><?= lotDashEscape(lotOrderMoney($cents)) ?></strong></p>
                    <?php if ($byQuota): ?>
                        <p>Próxima vaga disponível agora: <strong>Grupo <?= intdiv($nextQuota - 1, 10) + 1 ?> · Cota <?= $nextQuota ?></strong>. O sistema confirma a vaga ao salvar.</p>
                    <?php else: ?><p>Este concurso usa a regra de uma cartela por membro.</p><?php endif; ?>
                    <p>O vínculo reserva o valor. A cobrança será registrada após confirmar o comprovante no Financeiro.</p>
                    <button class="c-btn-secondary" type="submit">Vincular e criar ordem</button>
                </form>
            <?php endif; ?>
        </section>
        <?php if (lotOrderDraftCanDelete($ticket)): ?>
            <form class="c-card" method="post" onsubmit="return confirm('Excluir esta cartela em rascunho?')">
                <?= csrf_field() ?>
                <button class="c-btn-secondary" type="submit" name="acao" value="excluir">Excluir rascunho</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php
$content = ob_get_clean();
require APP_PATH . '/views/layout_admin.php';
