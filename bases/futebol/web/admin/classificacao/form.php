<?php
$classificationCompetition=classificationCompetition($pdo,$table);
$table=classificationTrainingTable($table,$classificationCompetition);
$championshipClassification=classificationIsChampionship($classificationCompetition)||classificationIsTraining($classificationCompetition);
$availableFields = classificationFieldsForCompetition($classificationCompetition);
$activeFields = classificationDecodeFields($table['active_fields'] ?? '[]');
$columnValues=!empty($table['id'])?classificationPopulatedColumns($pdo,$table,$classificationCompetition):[];
$selectedCompetitionId = (int)($table['competition_id'] ?? 0);
$isCreate = empty($table['id']);
$competitions = [];

try {
    if ($isCreate) {
        $competitions = $pdo->query("
            SELECT c.id, c.name, c.status
            FROM competitions c
            LEFT JOIN classification_tables t ON t.competition_id = c.id
            WHERE t.id IS NULL
            ORDER BY c.status ASC, c.name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $pdo->prepare("
            SELECT c.id, c.name, c.status
            FROM competitions c
            LEFT JOIN classification_tables t
                ON t.competition_id = c.id
               AND t.id <> ?
            WHERE t.id IS NULL
            ORDER BY c.status ASC, c.name ASC
        ");
        $stmt->execute([(int)$table['id']]);
        $competitions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $competitions = [];
}
?>

<div class="c-page <?= function_exists('footballPlanIsFree')&&!footballPlanIsFree()?'football-classification-page':'' ?>">

    <div class="c-page-header">
        <div>
            <h1 class="c-page-title"><?= htmlspecialchars($title) ?></h1>
            <p class="c-page-subtitle"><?= classificationIsChampionship($classificationCompetition)?'Escolha as colunas do desempenho do Meu Time':'Escolha as colunas e a ordenação da classificação desta competição' ?></p>
        </div>

        <a href="<?= !empty($table['competition_id'])?htmlspecialchars(classificationCompetitionHome((int)$table['competition_id'])):PROJECT_URL.'/admin/classificacao/index.php' ?>" class="c-btn-secondary">
            Voltar
        </a>
    </div>

    <div class="c-page-content">

        <form action="<?= htmlspecialchars($formAction) ?>" method="POST">

            <?= csrf_field(); ?>
            <input type="hidden" name="confirm_remove_columns" value="0">
            <?php if($championshipClassification): ?><input type="hidden" name="active_fields[]" value="name"><?php endif; ?>


            <div class="c-card">
                <h3>Dados</h3>

                <div class="c-form-group">
                    <label>Competicao</label>
                    <?php if($selectedCompetitionId>0): ?><input type="hidden" name="competition_id" value="<?= $selectedCompetitionId ?>"><strong><?= htmlspecialchars($classificationCompetition['name']??'') ?></strong><?php else: ?>
                    <select name="competition_id" class="c-input" required>
                        <option value="">Selecione</option>
                        <?php foreach ($competitions as $competition): ?>
                            <option value="<?= (int)$competition['id'] ?>" <?= $selectedCompetitionId === (int)$competition['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($competition['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select><?php endif; ?>
                </div>

                <div class="c-form-grid">
                    <div class="c-form-group">
                        <label>Ordenar por</label>
                        <select name="sort_field" class="c-input">
                            <option value="name" <?= ($table['sort_field'] ?? '') === 'name' ? 'selected' : '' ?>>Nome</option>
                            <?php foreach ($availableFields as $field => $config): ?>
                                <option value="<?= htmlspecialchars($field) ?>" <?= ($table['sort_field'] ?? '') === $field ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($config['label']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="c-form-group">
                        <label>Direcao</label>
                        <select name="sort_direction" class="c-input">
                            <option value="asc" <?= ($table['sort_direction'] ?? '') === 'asc' ? 'selected' : '' ?>>Crescente</option>
                            <option value="desc" <?= ($table['sort_direction'] ?? '') === 'desc' ? 'selected' : '' ?>>Decrescente</option>
                        </select>
                    </div>
                </div>

                <div class="c-form-group">
                    <label>Status</label>
                    <select name="status" class="c-input">
                        <option value="active" <?= ($table['status'] ?? '') === 'active' ? 'selected' : '' ?>>Ativa</option>
                        <option value="inactive" <?= ($table['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inativa</option>
                    </select>
                </div>
            </div>

            <div class="c-card">
                <h3>Campos Ativos</h3>
                <?php if(classificationIsTraining($classificationCompetition)): ?><p>Treino: cada linha representa um jogador. Pontos por resultado usam 3 por vitória e 1 por empate. Gols registrados e cartões vêm dos eventos individuais das partidas finalizadas. Gols da equipe nas participações são indicadores coletivos, distintos dos gols do jogador. Posição do jogador usa o cadastro atual.</p><?php endif; ?>

                <div class="c-table-wrapper">
                    <table class="c-table">
                        <tbody>
                            <?php foreach ($availableFields as $field => $config): ?>
                                <tr>
                                    <td style="width:60px;">
                                        <input
                                            type="checkbox"
                                            name="active_fields[]"
                                            value="<?= htmlspecialchars($field) ?>"
                                            <?= in_array($field, $activeFields, true)||($championshipClassification&&$field==='name')?'checked':'' ?>
                                            <?= $championshipClassification&&$field==='name'?'disabled':'' ?>
                                        >
                                    </td>
                                    <td><strong><?= htmlspecialchars($config['label']) ?></strong></td>
                                    <td><?= htmlspecialchars($config['type'] === 'number' ? 'Numero' : 'Texto') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <button type="submit" class="c-btn-secondary">
                <?= htmlspecialchars($submitLabel) ?>
            </button>

        </form>
        <?php if(!$isCreate): ?><script>
        (function(){const script=document.currentScript,form=script.previousElementSibling;const original=<?= json_encode($activeFields) ?>,populated=<?= json_encode($columnValues) ?>;
        form.addEventListener('submit',event=>{const selected=[...form.querySelectorAll('[name="active_fields[]"]:checked')].map(el=>el.value);const removed=original.filter(key=>populated.includes(key)&&!selected.includes(key));const confirmation=form.querySelector('[name="confirm_remove_columns"]');confirmation.value='0';if(removed.length){if(!confirm('Há dados nas colunas removidas. Elas sairão da exibição, mas os dados e o histórico das partidas serão preservados. Deseja continuar?')){event.preventDefault();return;}confirmation.value='1';}});
        })();</script><?php endif; ?>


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
