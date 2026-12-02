<?php if (!defined('PROJECT_PATH')) exit; ?>
<section class="c-card championship-classification" id="classificacao">
    <header>
        <div><h2>Desempenho do Meu Time</h2><p>Números acumulados das partidas conferidas.</p></div>
        <div class="classification-panel-actions">
            <?php if ($classification): ?>
                <a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/classificacao/view.php?id=<?= (int)$classification['id'] ?>">Ver desempenho completo</a>
            <?php elseif (($competition['status'] ?? '') !== 'finished'): ?>
                <a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/classificacao/create.php?competition_id=<?= (int)$competition['id'] ?>">Criar tabela de desempenho</a>
            <?php endif; ?>
        </div>
    </header>
    <?php if (!$classification): ?>
        <p><?= ($competition['status'] ?? '') === 'finished' ? 'Este campeonato foi encerrado sem tabela de desempenho.' : 'Crie a tabela e escolha as colunas necessárias para este campeonato.' ?></p>
    <?php else:
        $archive = json_decode($competition['closed_snapshot'] ?? 'null', true) ?: [];
        if (($competition['status'] ?? '') === 'finished' && is_array($archive['classification_config'] ?? null)) {
            $classification = array_replace($classification, $archive['classification_config']);
        }
        $visibleFields = classificationDecodeFields($classification['active_fields']);
        if (!in_array('name', $visibleFields, true)) array_unshift($visibleFields, 'name');
        $fieldLabels = classificationFieldsForCompetition($competition);
        $ownData = classificationChampionshipData($pdo, $competition);
    ?>
        <?php if ($classification['status'] !== 'active'): ?><p>Tabela inativa.</p><?php endif; ?>
        <dl class="classification-summary-grid">
            <?php foreach ($visibleFields as $field): if (!isset($fieldLabels[$field])) continue; ?>
                <div<?= $field === 'name' ? ' class="classification-summary-team"' : '' ?>>
                    <dt><?= htmlspecialchars($fieldLabels[$field]['label']) ?></dt>
                    <dd><?= htmlspecialchars(classificationFieldValue($ownData, $field)) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    <?php endif; ?>
</section>
<style>
.championship-classification{margin:0 0 16px;border-radius:10px;padding:20px;min-width:0}
.championship-dashboard .c-page-content>.championship-classification{margin-bottom:16px}
.championship-classification>header{display:flex;justify-content:space-between;gap:16px;align-items:start;flex-wrap:wrap}
.championship-classification h2{font-size:16px;margin:0 0 6px}
.championship-classification p{font-size:12px;color:var(--text-secondary,#94a3b8);line-height:1.6;margin:0}
.classification-panel-actions{display:flex;gap:8px;flex-wrap:wrap}
.championship-classification .c-btn-secondary{display:inline-flex;align-items:center;min-height:38px;box-sizing:border-box;border-radius:7px}
.classification-summary-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(105px,1fr));gap:12px;margin:18px 0 0}
.classification-summary-grid>div{min-width:0;padding:10px 12px;border:1px solid var(--border-color,#334155);border-radius:8px}
.classification-summary-grid dt{font-size:11px;color:var(--text-secondary,#94a3b8);overflow-wrap:anywhere}
.classification-summary-grid dd{font-size:18px;font-weight:700;margin:8px 0 0;overflow-wrap:anywhere}
.classification-summary-grid .classification-summary-team{grid-column:span 2}
@media(max-width:600px){.championship-classification{padding:16px}.classification-panel-actions{width:100%}.classification-panel-actions>a{flex:1;justify-content:center}.classification-summary-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}}
</style>
