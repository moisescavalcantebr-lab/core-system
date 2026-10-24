<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/fields.php';

requireProjectAdmin();

$title = 'Classificacao';

$stmt = $pdo->query("
    SELECT t.*, c.name AS competition_name,
        (SELECT COUNT(*) FROM classification_rows r WHERE r.table_id = t.id) AS total_rows
    FROM classification_tables t
    LEFT JOIN competitions c ON c.id = t.competition_id
    ORDER BY t.id DESC
");
$tables = $stmt->fetchAll(PDO::FETCH_ASSOC);

ob_start();
?>

<div class="c-page <?= function_exists('footballPlanIsFree')&&!footballPlanIsFree()?'football-classification-page':'' ?>">

    <div class="c-page-header">
        <div>
            <h1 class="c-page-title">Classificacao</h1>
            <p class="c-page-subtitle"><?= function_exists('footballPlanIsFree')?'Resultados e pontuacao das competicoes e treinos.':'Rankings e tabelas com campos configuraveis' ?></p>
        </div>

        <a href="<?= PROJECT_URL ?>/admin/classificacao/create.php" class="c-btn-secondary">
            Nova Tabela
        </a>
    </div>

    <div class="c-page-content">

        <div class="c-card">

            <?php if (empty($tables)): ?>

                <p>Nenhuma classificacao criada.</p>

            <?php else: ?>

                <div class="c-table-wrapper">
                    <table class="c-table">
                        <thead>
                            <tr>
                                <th>Competicao</th>
                                <th>Campos</th>
                                <th>Linhas</th>
                                <th>Status</th>
                                <th>Acoes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tables as $table): ?>
                                <?php $fields = classificationDecodeFields($table['active_fields'] ?? '[]'); ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($table['competition_name'] ?? $table['name']) ?></strong></td>
                                    <td><?= count($fields) ?></td>
                                    <td><?= (int)$table['total_rows'] ?></td>
                                    <td>
                                        <span class="c-badge <?= $table['status'] === 'active' ? 'c-badge--success' : 'c-badge--neutral' ?>">
                                            <?= $table['status'] === 'active' ? 'Ativa' : 'Inativa' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/classificacao/rows.php?id=<?= (int)$table['id'] ?>">
                                            Linhas
                                        </a>
                                        <a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/classificacao/edit.php?id=<?= (int)$table['id'] ?>">
                                            Editar
                                        </a>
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
.football-classification-page .c-card{border-radius:10px;padding:20px;min-width:0}
.football-classification-page .c-page-header>div:last-child{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.football-classification-page form{display:grid;gap:16px}
.football-classification-page .c-form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:16px}
.football-classification-page .c-form-group{display:grid;gap:7px;min-width:0}
.football-classification-page .c-input{width:100%;box-sizing:border-box;min-width:0;min-height:42px;border-radius:7px}
.football-classification-page .c-btn-secondary{min-height:38px;border-radius:7px;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;justify-self:start}
.football-classification-page .c-table-wrapper{max-width:100%;overflow-x:auto;border-radius:7px}
.football-classification-page .c-table th{font-size:11px}
.football-classification-page .c-table td{font-size:12px}
.football-classification-page .c-table td .c-btn-secondary{margin:3px 0}
@media(max-width:600px){.football-classification-page .c-card{padding:16px}.football-classification-page .c-btn-secondary{min-height:42px}.football-classification-page .c-table{min-width:480px}}
</style>

<?php
$content = ob_get_clean();
require APP_PATH . '/views/layout_admin.php';

