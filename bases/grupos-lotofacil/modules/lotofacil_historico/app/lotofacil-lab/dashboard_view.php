<?php
declare(strict_types=1);

function lotDashDate(?string $value, bool $withTime = false): string
{
    if ($value === null) {
        return '—';
    }
    $date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
    if ($withTime) {
        $date = $date->setTimezone(new DateTimeZone('America/Sao_Paulo'));
    }
    return $date->format($withTime ? 'd/m/Y H:i' : 'd/m/Y');
}

$labels = ['indicadores' => 'Indicadores', 'aleatorio' => 'Controle aleatório'];
?>
<link rel="stylesheet" href="<?= lotDashEscape(PROJECT_URL) ?>/assets/css/admin/lotofacil-lab.css">
<section class="lab-shell lab-project">
    <h1>Laboratório Lotofácil</h1>
    <?php flash_show(); ?>
    <div class="lab-grid lab-overview" aria-label="Resumo do histórico">
        <section class="c-card lab-card"><span class="lab-muted">Resultados oficiais</span><strong><?= lotDashFormat($coverage['total']) ?></strong></section>
        <section class="c-card lab-card"><span class="lab-muted">Último concurso importado</span><strong><?= lotDashEscape($coverage['latest'] ?? '—') ?></strong><small><?= lotDashDate($coverage['drawn_on']) ?></small></section>
        <section class="c-card lab-card"><span class="lab-muted">Próximo concurso</span><strong><?= $coverage['latest'] ? $next : '—' ?></strong></section>
    </div>
    <nav class="lab-tabs" aria-label="Áreas do laboratório">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="?aba=<?= lotDashEscape($key) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= lotDashEscape($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($tab === 'evolucao' || $tab === 'desempenho'): ?>
        <?php require __DIR__ . '/dashboard_comparison_view.php'; ?>
    <?php elseif ($tab === 'estatisticas'): ?>
        <?php if (lotStartActive($project)): ?>
            <details class="c-card lab-card">
                <summary>Importar resultado oficial</summary>
                <form class="lab-filters" method="post" enctype="multipart/form-data" action="<?= lotDashEscape(PROJECT_URL) ?>/admin/lotofacil-lab/import_result.php">
                    <?= csrf_field() ?>
                    <label for="lab-official-result">Arquivo JSON da Caixa (até 1 MB)</label>
                    <input id="lab-official-result" name="resultado_oficial" type="file" accept=".json,application/json" required>
                    <a class="c-btn-secondary" href="https://servicebus2.caixa.gov.br/portaldeloterias/api/lotofacil" target="_blank" rel="noopener noreferrer">Abrir JSON oficial na Caixa</a>
                    <button class="c-btn-secondary" type="submit">Importar JSON</button>
                </form>
                <p class="lab-muted">Salve o arquivo .json no navegador e selecione-o acima.</p>
            </details>
        <?php endif; ?>
        <section class="c-card lab-card lab-contest-sheet">
            <h2>Indicadores por concurso</h2>
            <?php if ($data['ficha']['selected']): ?>
                <form class="lab-filters" method="get">
                    <input type="hidden" name="aba" value="estatisticas">
                    <input type="hidden" name="indicador" value="<?= lotDashEscape($data['metric']) ?>">
                    <input type="hidden" name="janela" value="<?= (int) $data['window'] ?>">
                    <input type="hidden" name="minimo" value="<?= lotDashEscape($data['minimum']) ?>">
                    <?php if ($data['showZeros']): ?><input type="hidden" name="zeros" value="1"><?php endif; ?>
                    <label>Concurso<input class="c-input" type="number" name="ficha" min="1" max="<?= (int) $coverage['latest'] ?>" value="<?= (int) $data['ficha']['selected'] ?>" required></label>
                    <button class="c-btn-secondary" type="submit">Consultar</button>
                </form>
            <?php endif; ?>
            <?php if (!$data['ficha']['results']): ?>
                <p class="lab-muted">Resultado oficial indisponível para esta consulta.</p>
            <?php else: ?>
                <div class="lab-table"><table><thead><tr><th>Concurso</th><th>Ímpares</th><th>Pares</th><th>Repetidas do anterior</th><th>Soma</th></tr></thead><tbody>
                    <?php foreach ($data['ficha']['results'] as $contest => $indicators): ?><tr>
                        <th scope="row"><?= (int) $contest ?></th><td><?= $indicators['odd'] ?></td><td><?= $indicators['even'] ?></td>
                        <td><?= $indicators['repeated'] === null ? '—' : count($indicators['repeated']) ?></td><td><?= $indicators['sum'] ?></td>
                    </tr><?php endforeach; ?>
                </tbody></table></div>
                <?php $selectedIndicators = $data['ficha']['results'][$data['ficha']['selected']]; ?>
                <?php if ($selectedIndicators['repeated'] !== null): ?>
                    <p class="lab-muted"><strong>Repetidas</strong> <?= lotDashEscape(implode(' ', $selectedIndicators['repeated'])) ?>
                        · <strong>Entraram</strong> <?= lotDashEscape(implode(' ', $selectedIndicators['entered']) ?: '—') ?></p>
                <?php else: ?>
                    <p class="lab-muted">A comparação exige o resultado do concurso anterior.</p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <section class="c-card lab-card">
            <div class="lab-heading"><h2>Estatísticas</h2>
                <?php if ($data['run']): ?><span class="lab-muted">Referência <?= (int) $data['run']['reference_contest'] ?> · <?= lotDashDate($data['run']['processed_at'], true) ?></span><?php endif; ?>
            </div>
            <form class="lab-filters" method="get">
                <input type="hidden" name="aba" value="estatisticas">
                <?php if ($data['ficha']['selected']): ?><input type="hidden" name="ficha" value="<?= (int) $data['ficha']['selected'] ?>"><?php endif; ?>
                <label>Indicador<select class="c-input" name="indicador">
                    <?php foreach ($data['metrics'] as $key => $label): ?><option value="<?= lotDashEscape($key) ?>"<?= $key === $data['metric'] ? ' selected' : '' ?>><?= lotDashEscape($label) ?></option><?php endforeach; ?>
                </select></label>
                <label>Período<select class="c-input" name="janela">
                    <?php foreach ($data['windows'] as $key => $label): ?><option value="<?= $key ?>"<?= $key === $data['window'] ? ' selected' : '' ?>><?= lotDashEscape($label) ?></option><?php endforeach; ?>
                </select></label>
                <label>Frequência mínima (%) <input class="c-input" name="minimo" type="number" min="0" max="100" step="any" value="<?= lotDashEscape($data['minimum']) ?>"></label>
                <label class="lab-check"><input type="checkbox" name="zeros" value="1"<?= $data['showZeros'] ? ' checked' : '' ?>> Mostrar valores com zero ocorrências</label>
                <button class="c-btn-secondary" type="submit">Aplicar</button>
            </form>
            <?php if ($data['run']): ?>
                <p class="lab-muted"><?= count($data['values']) ?> de <?= $data['total'] ?> valores · <?= lotDashFormat($data['denominator']) ?> <?= $data['metric'] === 'repetidas' ? 'pares de concursos' : 'concursos' ?><?= $data['minimum'] > 0 ? ' · Frequência mínima aplicada' : '' ?></p>
                <?php if ($data['showZeros'] && $data['minimum'] > 0): ?><p class="lab-muted">Use frequência mínima de 0% para incluir os valores zerados.</p><?php endif; ?>
            <?php endif; ?>
            <?php if (!$data['values']): ?><p><?= $data['run'] ? 'Nenhum valor neste filtro.' : 'Ainda não há uma análise gravada.' ?></p>
            <?php else: ?>
                <div class="lab-table"><table><thead><tr><th>Valor</th><th>Ocorrências</th><th>Observada</th><th>Teórica</th><th>Diferença</th></tr></thead><tbody>
                    <?php foreach ($data['values'] as $value): ?><tr>
                        <th scope="row"><?= $data['metric'] === 'frequencia' ? sprintf('%02d', $value['metric_value']) : (int) $value['metric_value'] ?></th>
                        <td><?= lotDashFormat($value['occurrences']) ?></td><td><?= lotDashFormat($value['observed_pct'], 2, '%') ?></td>
                        <td><?= lotDashFormat($value['theoretical_pct'], 2, '%') ?></td><td><?= lotDashFormat($value['difference_pp'], 2, ' p.p.') ?></td>
                    </tr><?php endforeach; ?>
                </tbody></table></div>
                <p class="lab-muted">A frequência observada descreve o período selecionado.</p>
            <?php endif; ?>
        </section>
    <?php elseif ($tab === 'backtesting'): ?>
        <section class="c-card lab-card">
            <h2>Backtesting</h2>
            <?php if (!$data['runs']): ?><p>Ainda não há execuções gravadas.</p>
            <?php else: ?>
                <form class="lab-filters" method="get">
                    <input type="hidden" name="aba" value="backtesting">
                    <label>Execução<select class="c-input" name="execucao"><?php foreach ($data['runs'] as $run): ?>
                        <option value="<?= (int) $run['id'] ?>"<?= $run['id'] == $data['runId'] ? ' selected' : '' ?>>#<?= (int) $run['id'] ?> · até <?= (int) $run['last_contest'] ?></option>
                    <?php endforeach; ?></select></label>
                    <label>Período<select class="c-input" name="periodo"><?php foreach ($data['periods'] as $key => $label): ?>
                        <option value="<?= lotDashEscape($key) ?>"<?= $key === $data['period'] ? ' selected' : '' ?>><?= lotDashEscape($label) ?></option>
                    <?php endforeach; ?></select></label>
                    <button class="c-btn-secondary" type="submit">Aplicar</button>
                </form>
            <?php endif; ?>
            <?php if ($result = $data['result']): ?>
                <?php
                $backtestLabels = isset($result['perfil_unico']) ? [
                    'perfil_unico' => 'Mesmo perfil',
                    'indicadores' => 'Perfis variados',
                    'variados_limite' => 'Perfis variados com limite',
                    'aleatorio' => 'Controle aleatório',
                ] : $labels;
                $historyLabel = isset($data['config']['window'])
                    ? 'janela de ' . (int) $data['config']['window'] . ' concursos'
                    : 'histórico disponível antes de cada sorteio';
                ?>
                <p class="lab-muted">Concursos <?= (int) $result['inicio'] ?> a <?= (int) $result['fim'] ?> · <?= lotDashFormat($result['concursos']) ?> no período · <?= lotDashEscape($historyLabel) ?></p>
                <div class="lab-grid lab-backtest">
                    <?php foreach ($backtestLabels as $key => $label): ?>
                        <div class="lab-inset"><span><?= lotDashEscape($label) ?></span><strong><?= lotDashFormat($result[$key]['media'], 3) ?></strong><small>acertos em média · <?= lotDashFormat($result[$key]['cartelas']) ?> cartelas</small></div>
                    <?php endforeach; ?>
                    <div class="lab-inset"><span><?= isset($result['perfil_unico']) ? 'Diferença entre perfis variados e controle aleatório' : 'Diferença média pareada' ?></span><strong><?= lotDashFormat($result['diferenca_media_pareada'], 3) ?></strong>
                        <small>IC 95% aproximado de <?= lotDashFormat($result['ic95_aproximado'][0], 3) ?> a <?= lotDashFormat($result['ic95_aproximado'][1], 3) ?></small></div>
                </div>
                <h3>Distribuição de acertos</h3>
                <?php $scale = max(1, ...array_map(static fn (string $key): int => max($result[$key]['distribuicao']), array_keys($backtestLabels))); ?>
                <div class="lab-table"><table><thead><tr><th>Acertos</th><?php foreach ($backtestLabels as $label): ?><th><?= lotDashEscape($label) ?></th><?php endforeach; ?></tr></thead><tbody>
                    <?php foreach (range(5, 15) as $hits): ?><tr><th scope="row"><?= $hits ?></th>
                        <?php foreach ($backtestLabels as $key => $label): $value = (int) $result[$key]['distribuicao'][$hits]; ?>
                            <td><div class="lab-bar"><meter class="<?= lotDashEscape($key) ?>" min="0" max="<?= $scale ?>" value="<?= $value ?>" aria-label="<?= lotDashEscape($label) ?>"></meter><span><?= $value ?></span></div></td>
                        <?php endforeach; ?>
                    </tr><?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="c-card lab-card lab-contest-sheet">
            <div class="lab-heading"><h2>Gerar cartelas virtuais</h2><span class="lab-status">Concurso <?= $next ?></span></div>
            <?php $generation = $data['generation']; ?>
            <?php if (!$generation['canOperate']): ?>
                <p class="lab-muted">A geração está disponível com o plano Start ativo.</p>
            <?php elseif (!$generation['previous'] || $generation['closed']): ?>
                <p class="lab-muted"><?= $generation['closed'] ? 'O horário de corte passou.' : 'Importe o resultado anterior para liberar a geração.' ?></p>
            <?php else: ?>
                <form method="post" class="lab-generation" data-generation
                    data-previous="<?= lotDashEscape($generation['previous']) ?>"
                    data-ranges="<?= lotDashEscape(json_encode(LOT_VIRTUAL_RANGES, JSON_THROW_ON_ERROR)) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="concurso" value="<?= $next ?>">
                    <label>Modo<select class="c-input" name="modo">
                        <option value="aleatorio">Aleatório — sem filtros</option>
                        <option value="indicadores">Aleatório com filtros fixos</option>
                        <option value="manual">Manual</option>
                    </select></label>
                    <label data-quantity>Quantidade<input class="c-input" type="number" name="quantidade" min="1" max="20" value="1"></label>
                    <?php if ($generation['cutoff']): ?>
                        <p class="lab-muted">Corte <?= lotDashDate($generation['cutoff']->format('Y-m-d H:i:s'), true) ?> · horário de Brasília</p>
                    <?php else: ?>
                        <label>Horário oficial de corte (Brasília)<input class="c-input" type="datetime-local" name="corte" required></label>
                    <?php endif; ?>
                    <p class="lab-muted" data-ranges-note>Faixas fixas:
                        <?= implode(' a ', LOT_VIRTUAL_RANGES['impares']) ?> ímpares ·
                        <?= implode(' a ', LOT_VIRTUAL_RANGES['repetidas']) ?> repetidas do concurso <?= $next - 1 ?> ·
                        soma de <?= implode(' a ', LOT_VIRTUAL_RANGES['soma']) ?>.</p>
                    <div data-manual>
                        <label>15 dezenas da cartela<textarea class="c-input" name="dezenas" rows="2" maxlength="110" placeholder="01 02 03 …"></textarea></label>
                        <p class="lab-muted" data-feedback aria-live="polite">Informe 15 dezenas distintas de 01 a 25.</p>
                    </div>
                    <button type="submit" class="c-btn-secondary">Salvar cartelas virtuais</button>
                </form>
                <script src="<?= lotDashEscape(PROJECT_URL) ?>/assets/js/lotofacil-lab.js" defer></script>
            <?php endif; ?>
        </section>
        <section class="c-card lab-card">
            <h2>Cartelas</h2>
            <?php if ($data['contests']): ?>
                <form class="lab-filters" method="get">
                    <input type="hidden" name="aba" value="cartelas">
                    <label>Concurso<select class="c-input" name="concurso"><?php foreach ($data['contests'] as $contest): ?>
                        <option value="<?= (int) $contest ?>"<?= $contest == $data['target'] ? ' selected' : '' ?>><?= (int) $contest ?></option>
                    <?php endforeach; ?></select></label>
                    <button class="c-btn-secondary" type="submit">Abrir</button>
                </form>
            <?php endif; ?>
            <?php if (!$data['tickets']): ?><p>Ainda não há cartelas virtuais gravadas.</p>
            <?php else: ?>
                <p class="lab-muted">Referência <?= (int) $data['tickets'][0]['reference_contest'] ?> · Geração <?= lotDashDate($data['tickets'][0]['generated_at'], true) ?>
                    · <?= $data['countChecked'] ?> de <?= count($data['tickets']) ?> conferidas</p>
                <?php if ($data['official']): ?><p>Dezenas oficiais <strong><?= lotDashEscape($data['official']) ?></strong></p><?php endif; ?>
                <div class="lab-grid lab-tickets">
                    <?php foreach ($data['tickets'] as $ticket): ?>
                        <?php
                        $metrics = json_decode($ticket['metrics'], true, 512, JSON_THROW_ON_ERROR);
                        $label = match ($metrics['modo'] ?? $ticket['strategy']) {
                            'faixas_fixas' => 'Aleatório com filtros',
                            'manual' => 'Manual',
                            default => $labels[$ticket['strategy']] ?? $ticket['strategy'],
                        };
                        ?>
                        <article class="lab-inset">
                            <div class="lab-heading"><h3><?= lotDashEscape($label) ?> · <?= (int) $ticket['ticket_number'] ?></h3>
                                <span class="lab-status"><?= $ticket['hits'] !== null ? (int) $ticket['hits'] . ' acertos' : ($data['official'] ? 'Aguardando conferência' : 'Aguardando resultado') ?></span></div>
                            <ul class="lab-numbers" aria-label="Dezenas">
                                <?php foreach (explode(' ', $ticket['numbers']) as $number):
                                    $hit = $ticket['hits'] === null ? null : in_array($number, explode(' ', $data['official']), true); ?>
                                    <li<?= $hit === null ? '' : ' class="' . ($hit ? 'lab-hit' : 'lab-miss') . '" aria-label="' . lotDashEscape($number) . ($hit ? ' acertou' : ' errou') . '"' ?>><?= lotDashEscape($number) ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if ($generation['canOperate'] && $ticket['order_status']): ?>
                                <p><a class="c-btn-secondary" href="<?= lotDashEscape(PROJECT_URL) ?>/admin/financeiro/ordens_cartelas.php"><?= $ticket['order_status'] === 'pending' ? 'Ordem aguardando comprovante' : 'Ordem confirmada' ?></a></p>
                            <?php elseif ($generation['canOperate'] && !$generation['closed'] && (int) $data['target'] === $next): ?>
                                <p><a class="c-btn-secondary" href="<?= lotDashEscape(PROJECT_URL) ?>/admin/lotofacil-lab/ordem.php?cartela=<?= (int) $ticket['id'] ?>">Revisar e vincular</a></p>
                            <?php endif; ?>
                            <?php if (isset($metrics['impares'], $metrics['repetidas'], $metrics['soma'])): ?>
                                <p class="lab-muted"><?= (int) $metrics['impares'] ?> ímpares · <?= (int) $metrics['repetidas'] ?> repetidas · soma <?= (int) $metrics['soma'] ?>
                                    <?php if (isset($metrics['atende_faixas']) && $ticket['strategy'] === 'manual'): ?>
                                        · <?= $metrics['atende_faixas'] ? 'Atende às faixas' : 'Fora de uma ou mais faixas' ?>
                                    <?php endif; ?>
                                </p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ((int) $data['preparation'] > (int) $data['target']): ?><p class="lab-muted">Concurso <?= (int) $data['preparation'] ?> preparado · aguardando geração</p><?php endif; ?>
        </section>
    <?php endif; ?>
</section>
