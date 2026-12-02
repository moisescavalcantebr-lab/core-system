<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/fields.php';

requireProjectAdmin();

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT t.*, c.name AS competition_name, c.context AS competition_context
    FROM classification_tables t
    LEFT JOIN competitions c ON c.id = t.competition_id
    WHERE t.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$table = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$table) {
    http_response_code(404);
    exit('Classificacao nao encontrada');
}

$classificationCompetition=classificationCompetition($pdo,$table);
$table=classificationTrainingTable($table,$classificationCompetition);
$isChampionshipTable=classificationIsChampionship($classificationCompetition);
$availableFields = classificationFieldsForCompetition($classificationCompetition);
$activeFields = classificationDecodeFields($table['active_fields'] ?? '[]');
$archive=json_decode($classificationCompetition['closed_snapshot']??'null',true)?:[];if(($classificationCompetition['status']??'')==='finished'&&is_array($archive['classification_config']??null)){$table=array_replace($table,$archive['classification_config']);$activeFields=classificationDecodeFields($table['active_fields']);}

if (($table['competition_context'] ?? '') === 'internal' && !empty($table['competition_id'])) {
    classificationRebuildInternalCompetition($pdo, (int)$table['competition_id']);
}

$stmt = $pdo->prepare("SELECT * FROM classification_rows WHERE table_id = ?");
$stmt->execute([$id]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if($isChampionshipTable){$ownData=classificationChampionshipData($pdo,$classificationCompetition);$rows=[['name'=>$ownData['name'],'data_json'=>json_encode($ownData)]];if(!in_array('name',$activeFields,true))array_unshift($activeFields,'name');}

$sortField = $table['sort_field'] ?? 'position';
$sortDirection = $table['sort_direction'] ?? 'asc';

usort($rows, function ($a, $b) use ($sortField, $sortDirection) {
    $aData = json_decode((string)$a['data_json'], true) ?: [];
    $bData = json_decode((string)$b['data_json'], true) ?: [];

    $aValue = $sortField === 'name' ? $a['name'] : ($aData[$sortField] ?? null);
    $bValue = $sortField === 'name' ? $b['name'] : ($bData[$sortField] ?? null);

    if (is_numeric($aValue) && is_numeric($bValue)) {
        $result = ((float)$aValue <=> (float)$bValue);
    } else {
        $result = strcmp((string)$aValue, (string)$bValue);
    }

    return $sortDirection === 'desc' ? -$result : $result;
});

$title = $isChampionshipTable ? 'Desempenho do Meu Time' : 'Ver Classificacao';

ob_start();
?>

<div class="c-page <?= function_exists('footballPlanIsFree')&&!footballPlanIsFree()?'football-classification-page':'' ?>">

    <div class="c-page-header">
        <div>
            <h1 class="c-page-title"><?= htmlspecialchars((string)($table['competition_name'] ?: $table['name'])) ?></h1>
            <p class="c-page-subtitle"><?= $isChampionshipTable ? (($classificationCompetition['status'] ?? '') === 'finished' ? 'Campeonato encerrado · desempenho para consulta' : 'Campeonato vigente · desempenho e evolução do Meu Time') : 'Tabela de classificacao' ?></p>
        </div>

        <div>
            <?php if(($isChampionshipTable||classificationIsTraining($classificationCompetition))&&($classificationCompetition['status']??'')!=='finished'): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/classificacao/edit.php?id=<?= $id ?>">Configurar colunas</a><?php endif; ?>
            <?php if (!empty($table['competition_id'])): ?>
                <a href="<?= PROJECT_URL ?>/admin/competicoes/view.php?id=<?= (int)$table['competition_id'] ?>" class="c-btn-secondary">
                    Voltar
                </a>
            <?php else: ?>
                <a href="<?= PROJECT_URL ?>/admin/classificacao/index.php" class="c-btn-secondary">
                    Voltar
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="c-page-content">
        <?php flash_show(); ?>

        <?php if ($isChampionshipTable): ?>
            <?php require __DIR__ . '/championship_evolution.php'; ?>
        <?php else: ?>
        <div class="c-card">
            <h3>Classificacao</h3>
            <?php if(classificationIsTraining($classificationCompetition)&&($classificationCompetition['status']??'')!=='finished'): ?><p>Classificação individual conforme a ordenação configurada. Pontos por resultado: vitória 3, empate 1. Gols registrados e cartões são do jogador; os indicadores da equipe nas participações são coletivos. Só entram partidas finalizadas.</p><?php endif; ?>

            <?php if (empty($rows)): ?>
                <p>Nenhum dado cadastrado.</p>
            <?php else: ?>
                <div class="c-table-wrapper">
                    <table class="c-table">
                        <thead>
                            <tr>
                                <?php foreach ($activeFields as $field): ?>
                                    <?php if (!isset($availableFields[$field])) continue; ?>
                                    <th><?= htmlspecialchars($isChampionshipTable&&$field==='position'?'Posição oficial':$availableFields[$field]['label']) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $row): ?>
                                <?php $rowData = json_decode((string)$row['data_json'], true) ?: []; ?>
                                <tr>
                                    <?php foreach ($activeFields as $field): ?>
                                        <?php if (!isset($availableFields[$field])) continue; ?>
                                        <td><?= htmlspecialchars(classificationFieldValue($rowData, $field)) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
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
