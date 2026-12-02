<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/competition_helpers.php';

requireProjectAdmin();

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM competitions WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$competition = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$competition) {
    http_response_code(404);
    exit('Competicao nao encontrada.');
}

if (competitionIsDefaultFriendly($competition)) {
    flash('error', 'O Amistoso padrão já possui fluxo fixo para partidas rápidas.');
    redirect(PROJECT_URL . '/admin/competicoes/view.php?id=' . $id);
}

$stmt = $pdo->prepare("
    SELECT *
    FROM competition_rules
    WHERE competition_id = ?
    ORDER BY sort_order ASC, id ASC
");
$stmt->execute([$id]);
$rules = $stmt->fetchAll(PDO::FETCH_ASSOC);

$title = 'Regras da Competicao';

ob_start();
?>

<div class="c-page competition-rules-page">
    <div class="c-page-header">
        <div>
            <h1 class="c-page-title">Regras</h1>
            <p class="c-page-subtitle"><?= htmlspecialchars((string)$competition['name']) ?></p>
        </div>

        <div class="c-rules-header-actions">
            <a href="<?= PROJECT_URL ?>/admin/competicoes/rule_create.php?id=<?= (int)$competition['id'] ?>" class="c-btn-secondary">
                Adicionar Regra
            </a>
            <a href="<?= PROJECT_URL ?>/admin/competicoes/view.php?id=<?= (int)$competition['id'] ?>" class="c-btn-secondary">
                Voltar
            </a>
        </div>
    </div>

    <div class="c-page-content">
        <?php flash_show(); ?>

        <div class="c-card">
            <h3>Tópicos</h3>

            <?php if (empty($rules)): ?>
                <p>Nenhuma regra cadastrada.</p>
            <?php else: ?>
                <div class="c-table-wrapper">
                    <table class="c-table">
                        <thead>
                            <tr>
                                <th>Ordem</th>
                                <th>Regra</th>
                                <th>Descrição</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rules as $rule): ?>
                                <tr>
                                    <td class="c-rule-order"><span class="c-rule-order-label">Ordem </span><?= (int)$rule['sort_order'] ?></td>
                                    <td class="c-rule-title"><strong><?= htmlspecialchars($rule['title']) ?></strong></td>
                                    <td class="c-rule-description"><?= htmlspecialchars($rule['description'] ?? '-') ?></td>
                                    <td class="c-rule-status">
                                        <span class="c-badge <?= $rule['status'] === 'active' ? 'c-badge--success' : 'c-badge--neutral' ?>">
                                            <?= $rule['status'] === 'active' ? 'Ativa' : 'Inativa' ?>
                                        </span>
                                    </td>
                                    <td class="c-rule-actions-cell">
                                        <div class="c-rule-actions">
                                            <a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/competicoes/rule_edit.php?id=<?= (int)$rule['id'] ?>">
                                                Editar
                                            </a>
                                            <form action="<?= PROJECT_URL ?>/admin/competicoes/rule_delete.php?id=<?= (int)$rule['id'] ?>&competition_id=<?= (int)$competition['id'] ?>" method="POST" onsubmit="return confirm('Excluir esta regra?');">
                                                <?= csrf_field(); ?>
                                                <button class="c-btn-secondary">Excluir</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.competition-rules-page .c-rule-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    align-items: flex-start;
    min-width: 148px;
}

.competition-rules-page .c-rule-actions-cell {
    width: 160px;
    vertical-align: top;
}

.competition-rules-page .c-rule-actions form {
    margin: 0;
    display: inline-flex;
}

.competition-rules-page .c-rule-actions .c-btn-secondary {
    white-space: nowrap;
}
.competition-rules-page .c-rule-order-label { display:none; }
.competition-rules-page .c-rules-header-actions { display:flex;flex-wrap:wrap;gap:8px; }
@media (max-width: 640px) {
 .competition-rules-page .c-page-header { align-items:stretch;flex-direction:column; }
 .competition-rules-page .c-rules-header-actions .c-btn-secondary { min-height:44px;display:inline-flex;align-items:center;justify-content:center;margin:0; }
 .competition-rules-page .c-rules-header-actions a:first-child { flex:1; }
 .competition-rules-page .c-card { min-width:0;padding:16px; }
 .competition-rules-page .c-table-wrapper { overflow:visible;border:0;border-radius:0; }
 .competition-rules-page .c-table { display:block;width:100%;min-width:0; }
 .competition-rules-page .c-table thead { display:none; }
 .competition-rules-page .c-table tbody { display:grid;gap:12px; }
 .competition-rules-page .c-table tr { display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;padding:14px;border:1px solid var(--border-color);border-radius:8px;background:var(--bg-card); }
 .competition-rules-page .c-table td { display:block;width:auto;min-width:0;padding:0;border:0;white-space:normal;overflow-wrap:anywhere;text-align:left; }
 .competition-rules-page .c-rule-order { grid-column:1;grid-row:1;align-self:center;color:var(--text-secondary); }
 .competition-rules-page .c-rule-order-label { display:inline; }
 .competition-rules-page .c-rule-status { grid-column:2;grid-row:1;justify-self:end; }
 .competition-rules-page .c-rule-title { grid-column:1 / -1;grid-row:2;font-size:15px; }
 .competition-rules-page .c-rule-description { grid-column:1 / -1;grid-row:3;white-space:pre-wrap!important;line-height:1.65;font-size:13px; }
 .competition-rules-page .c-rule-actions-cell { grid-column:1 / -1;grid-row:4;padding-top:12px!important;border-top:1px solid var(--border-color)!important; }
 .competition-rules-page .c-rule-actions { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;min-width:0; }
 .competition-rules-page .c-rule-actions form { display:flex;min-width:0; }
 .competition-rules-page .c-rule-actions .c-btn-secondary { width:100%;min-height:44px;display:inline-flex;align-items:center;justify-content:center;white-space:normal; }
}
</style>

<?php
$content = ob_get_clean();
require APP_PATH . '/views/layout_admin.php';
