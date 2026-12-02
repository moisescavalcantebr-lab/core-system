<?php
if (!defined('PROJECT_PATH')) exit;
$evolution = classificationChampionshipEvolution($pdo, $classificationCompetition);
$closed = ($classificationCompetition['status'] ?? '') === 'finished';
$evolutionFields = array_values(array_filter($activeFields, static fn($field) => isset($availableFields[$field])));
$displayRows = [['label' => $closed ? 'Geral final' : 'Geral atual', 'data' => $ownData, 'match' => null]];
foreach (array_reverse($evolution) as $entry) {
    $displayRows[] = ['label' => 'Após o ' . $entry['number'] . 'º jogo', 'data' => $entry['data'], 'match' => $entry['match']];
}
?>
<section class="c-card championship-evolution">
    <header><h2>Desempenho do Meu Time</h2><p>A primeira linha mostra o total <?= $closed ? 'final' : 'atual' ?>. Abaixo, os números acumulados após cada jogo, do mais recente ao mais antigo.</p></header>
    <?php if ((int)($classificationCompetition['initial_points'] ?? 0) > 0): ?><p>Pontuação inicial: <?= (int)$classificationCompetition['initial_points'] ?>. Incluída nos pontos acumulados; o aproveitamento considera apenas os jogos acompanhados.</p><?php endif; ?>
    <?php if ($closed && !isset($archive['classification_evolution'])): ?><p>Arquivo anterior à evolução por jogo: as linhas abaixo foram reconstruídas com os resultados preservados.</p><?php endif; ?>
    <div class="c-table-wrapper">
        <table class="c-table evolution-table">
            <thead><tr><th scope="col">Atualização / partida</th><?php foreach ($evolutionFields as $field): ?><th scope="col"><?= htmlspecialchars($availableFields[$field]['label']) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($displayRows as $index => $entry): $game = $entry['match']; ?>
                <tr class="<?= $index === 0 ? 'evolution-total' : 'evolution-game' ?>">
                    <th scope="row">
                        <strong><?= htmlspecialchars($entry['label']) ?></strong>
                        <?php if ($game): ?>
                            <span><?= !empty($game['match_date']) ? htmlspecialchars(date('d/m/Y · H:i', strtotime($game['match_date']))) : 'Data não informada' ?></span>
                            <span><?= htmlspecialchars($game['participant_b'] ?: 'Adversário') ?> · <?= (int)$game['score_a'] ?> × <?= (int)$game['score_b'] ?></span>
                            <?php if (!empty($game['round_name'])): ?><span><?= htmlspecialchars($game['round_name']) ?></span><?php endif; ?>
                        <?php else: ?><span><?= $closed ? 'Campeonato finalizado' : 'Partidas finalizadas e conferidas' ?></span><?php endif; ?>
                    </th>
                    <?php foreach ($evolutionFields as $field): ?>
                        <td data-label="<?= htmlspecialchars($availableFields[$field]['label']) ?>"><?= htmlspecialchars(classificationFieldValue($entry['data'], $field)) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (!$evolution): ?><p class="evolution-empty">A evolução aparecerá após a conferência da primeira partida.</p><?php endif; ?>
</section>
<style>
.championship-evolution{min-width:0}
.championship-evolution h2{margin:0 0 8px;font-size:18px}
.championship-evolution p{color:var(--text-secondary,#94a3b8);font-size:12px;line-height:1.6}
.evolution-table{width:100%}
.evolution-table th,.evolution-table td{white-space:nowrap}
.evolution-table tbody th{text-align:left;white-space:normal;min-width:180px;font-weight:400;padding:14px 10px}
.evolution-table tbody th strong{display:block;font-size:12px}
.evolution-table tbody th span{display:block;font-size:11px;color:var(--text-secondary,#94a3b8);margin-top:5px;overflow-wrap:anywhere}
.evolution-total{background:#38bdf812}
.evolution-total td{font-weight:700}
.championship-evolution .evolution-empty{margin-bottom:0}
@media(max-width:760px){
.championship-evolution .c-table-wrapper{overflow:visible}
.championship-evolution table.evolution-table{display:block;min-width:0}
.evolution-table thead{display:none}
.evolution-table tbody{display:grid;gap:12px}
.evolution-table tbody tr{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));border:1px solid var(--border-color,#334155);border-radius:8px;overflow:hidden}
.evolution-table tbody th{grid-column:1/-1;min-width:0;padding:14px;border-bottom:1px solid var(--border-color,#334155)}
.evolution-table tbody td{display:block;white-space:normal;overflow-wrap:anywhere;min-width:0;padding:10px 14px;font-size:13px}
.evolution-table td:before{content:attr(data-label);display:block;font-weight:400;font-size:11px;color:var(--text-secondary,#94a3b8);margin-bottom:5px}
}
</style>
