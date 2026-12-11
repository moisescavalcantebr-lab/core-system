<?php
declare(strict_types=1);

require_once __DIR__ . '/dashboard_charts.php';
?>
<?php if ($tab === 'evolucao'): ?>
    <section class="c-card lab-card">
        <h2>Evolução de Parâmetros</h2>
        <?php if (!$data): ?>
            <p>A evolução histórica ainda não foi processada.</p>
        <?php else: ?>
            <p class="lab-muted"><?= lotDashFormat($data['total']) ?> parâmetros observados até o concurso <?= $data['reference'] ?> · revisão <?= $data['revision'] ?></p>
            <form class="lab-filters" method="get">
                <input type="hidden" name="aba" value="evolucao">
                <label>Família <select name="familia">
                    <?php foreach (['frequencia' => 'Dezenas', 'impares' => 'Paridade', 'repetidas' => 'Repetidas', 'soma' => 'Soma', 'perfil' => 'Perfil combinado'] as $key => $name): ?>
                        <option value="<?= $key ?>"<?= $key === $data['family'] ? ' selected' : '' ?>><?= $name ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Parâmetro da família exibida <select name="parametro">
                    <?php foreach ($data['options'] as $id => $option): ?>
                        <option value="<?= lotDashEscape($id) ?>"<?= $id === $data['id'] ? ' selected' : '' ?>><?= lotDashEscape(lotDashParameterLabel($id)) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Concurso do balanço <input name="concurso" type="number" min="1" max="<?= $data['reference'] ?>" value="<?= $data['contest'] ?>"></label>
                <button class="c-btn-secondary" type="submit">Consultar</button>
            </form>
            <?php if ($parameter = $data['parameter']): ?>
                <h3><?= lotDashEscape(lotDashParameterLabel($data['id'])) ?></h3>
                <?php lotDashLineChart(['Frequência acumulada (%)' => $data['series']], 'Frequência acumulada do parâmetro',
                    0, 100, $data['family'] === 'frequencia' ? 60 : null); ?>
                <div class="lab-table"><table>
                    <thead><tr><th>Ocorrências</th><th>Frequência</th><th>Primeira ocorrência</th><th>Última ocorrência</th><th>Interrupções</th><th>Retornos</th></tr></thead>
                    <tbody><tr>
                        <td><?= lotDashFormat($parameter['total_ocorrencias']) ?> de <?= lotDashFormat($parameter['concursos_elegiveis']) ?></td>
                        <td><?= lotDashFormat($parameter['frequencia_pct'], 2, '%') ?></td>
                        <td><?= $parameter['primeira_ocorrencia'] ?></td><td><?= $parameter['ultima_ocorrencia'] ?></td>
                        <td><?= $parameter['interrupcoes'] ?></td><td><?= $parameter['retornos'] ?></td>
                    </tr></tbody>
                </table></div>
            <?php endif; ?>
            <h3>Balanço do concurso <?= $data['contest'] ?></h3>
            <div class="lab-table"><table><thead><tr>
                <?php $eventLabels = ['primeiros' => 'Estreias', 'mantidos' => 'Mantidos', 'interrompidos' => 'Interrompidos',
                    'retornos' => 'Retornos', 'acima_de_10_pct' => 'Superaram 10%', 'deixaram_10_pct' => 'Deixaram de superar 10%']; ?>
                <?php foreach ($eventLabels as $name): ?><th><?= $name ?></th><?php endforeach; ?>
            </tr></thead><tbody><tr>
                <?php foreach ($eventLabels as $key => $name): ?><td><?= count($data['balance'][$key] ?? []) ?></td><?php endforeach; ?>
            </tr></tbody></table></div>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="c-card lab-card">
        <h2>Desempenho Comparativo</h2>
        <form class="lab-filters" method="get">
            <input type="hidden" name="aba" value="desempenho">
            <label>Origem <select name="origem">
                <option value="backtesting">Backtesting cronológico</option>
                <option value="prospectivo"<?= $data['source'] === 'prospectivo' ? ' selected' : '' ?>>Cartelas virtuais conferidas</option>
            </select></label>
            <?php if ($data['backtest']): ?>
                <label>Execução <select name="execucao">
                    <?php foreach ($data['backtest']['runs'] as $run): ?>
                        <option value="<?= (int) $run['id'] ?>"<?= (int) $run['id'] === (int) $data['backtest']['runId'] ? ' selected' : '' ?>>#<?= (int) $run['id'] ?> · até <?= lotDashEscape($run['last_contest']) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Etapa <select name="periodo">
                    <?php foreach ($data['backtest']['periods'] as $key => $name): ?>
                        <option value="<?= $key ?>"<?= $key === $data['backtest']['period'] ? ' selected' : '' ?>><?= $name ?></option>
                    <?php endforeach; ?>
                </select></label>
            <?php endif; ?>
            <label>Concursos exibidos <select name="janela">
                <?php foreach ([0, 10, 50, 100, 500, 1000] as $window): ?>
                    <option value="<?= $window ?>"<?= $window === $data['window'] ? ' selected' : '' ?>><?= $window === 0 ? 'Todos no recorte' : 'Últimos ' . lotDashFormat($window) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Média móvel <select name="media">
                <?php foreach ([10, 25, 50, 100] as $window): ?>
                    <option value="<?= $window ?>"<?= $window === $data['moving'] ? ' selected' : '' ?>><?= $window ?> concursos</option>
                <?php endforeach; ?>
            </select></label>
            <button class="c-btn-secondary" type="submit">Aplicar</button>
        </form>
        <?php if (!$data['summary']): ?>
            <p>Nenhuma cartela conferida para o recorte selecionado.</p>
        <?php else: ?>
            <?php $strategyLabels = [
                'perfil_unico' => 'Mesmo perfil',
                'indicadores' => ($data['backtest']['config']['version'] ?? 0) >= 2 ? 'Perfis variados' : 'Indicadores',
                'variados_limite' => 'Perfis variados com limite', 'aleatorio' => 'Aleatório', 'manual' => 'Manual',
            ];
            $chart = $accumulated = [];
            foreach ($data['series'] as $strategy => $points) {
                $label = $strategyLabels[$strategy] ?? $strategy;
                $chart[$label] = $points;
                $accumulated[$label] = $data['accumulated'][$strategy];
            }
            $values = array_merge(...array_values($chart));
            $deltas = array_merge(...array_values($accumulated)); ?>
            <h3>Média móvel de acertos</h3>
            <?php lotDashLineChart($chart, 'Média móvel de acertos por estratégia', floor(min(8, min($values))),
                ceil(max(10, max($values))), 9); ?>
            <h3>Diferença acumulada de acertos</h3>
            <p class="lab-muted">Total observado menos 9 acertos por cartela, contado desde o início do recorte.</p>
            <?php lotDashLineChart($accumulated, 'Diferença acumulada de acertos por estratégia',
                min(-1, min($deltas)), max(1, max($deltas)), 0); ?>
            <h3>Cobertura por concurso</h3>
            <p class="lab-muted">Cada faixa conta concursos com pelo menos uma cartela com aquele total exato de acertos.</p>
            <div class="lab-table"><table><thead><tr>
                <th>Estratégia</th><th>Cartelas</th><th>Concursos</th><th>Média</th>
                <th>11</th><th>12</th><th>13</th><th>14</th><th>15</th><th>Pelo menos 11</th>
            </tr></thead><tbody>
                <?php foreach ($data['summary'] as $strategy => $result): ?><tr>
                    <th scope="row"><?= lotDashEscape($strategyLabels[$strategy] ?? $strategy) ?></th>
                    <td><?= lotDashFormat($result['cartelas']) ?></td><td><?= lotDashFormat($result['concursos']) ?></td>
                    <td><?= lotDashFormat($result['pontos'] / $result['cartelas'], 3) ?></td>
                    <?php foreach ($result['faixas'] as $count): ?><td><?= lotDashFormat($count) ?></td><?php endforeach; ?>
                    <td><?= lotDashFormat(100 * $result['cobertura'] / $result['concursos'], 2, '%') ?></td>
                </tr><?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>
<?php endif; ?>
