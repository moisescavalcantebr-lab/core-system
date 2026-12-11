<?php
declare(strict_types=1);

require_once __DIR__ . '/evolution.php';

function lotDashParameterLabel(string $id): string
{
    $parts = explode(':', $id);
    $value = $parts[1];
    return match ($parts[0]) {
        'frequencia' => "Dezena $value",
        'impares' => "$value ímpares e " . (15 - (int) $value) . ' pares',
        'repetidas' => "$value repetidas",
        'soma' => "Soma $value",
        'perfil' => "$value ímpares · {$parts[2]} repetidas · soma {$parts[3]}",
    };
}

function lotDashboardEvolution(PDO $pdo, array $filters): array
{
    try {
        $query = $pdo->prepare('SELECT revision, last_contest, state_json FROM lot_lab_evolution_states
            WHERE catalog_version = ? ORDER BY revision DESC LIMIT 1');
        $query->execute([LOT_LAB_EVOLUTION_CATALOG_VERSION]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $exception) {
        if ($exception->getCode() !== '42S02') {
            throw $exception;
        }
        return [];
    }
    if (!$row) {
        return [];
    }

    $state = json_decode($row['state_json'], true, 512, JSON_THROW_ON_ERROR);
    $reference = (int) $row['last_contest'];
    $family = lotDashSelect($filters['familia'] ?? '', ['frequencia', 'impares', 'repetidas', 'soma', 'perfil'], 'frequencia');
    $options = array_filter($state['parametros'], static fn (string $id): bool => str_starts_with($id, "$family:"), ARRAY_FILTER_USE_KEY);
    uksort($options, 'strnatcmp');
    $id = lotDashSelect($filters['parametro'] ?? '', array_keys($options), array_key_first($options) ?? '');
    $contest = filter_var($filters['concurso'] ?? $reference, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => $reference]]) ?: $reference;
    $events = $pdo->prepare('SELECT events_json FROM lot_lab_evolution_events
        WHERE catalog_version = ? AND revision = ? AND contest_number = ?');
    $events->execute([LOT_LAB_EVOLUTION_CATALOG_VERSION, $row['revision'], $contest]);
    $eventJson = $events->fetchColumn();
    $balance = $eventJson === false ? [] : json_decode($eventJson, true, 512, JSON_THROW_ON_ERROR);
    $report = lotLabEvolutionReport($state)['parametros'];
    $parameter = $report[$id] ?? null;
    $series = [];
    if ($parameter !== null) {
        $eligible = $parameter['elegivel_desde'];
        $occurrences = $options[$id]['ocorrencias'];
        $step = max(1, (int) ceil(($reference - $eligible + 1) / 150));
        $count = 0;
        for ($i = $eligible; $i <= $reference; $i++) {
            if (($occurrences[$count] ?? null) === $i) {
                $count++;
            }
            if (($i - $eligible) % $step === 0 || $i === $reference) {
                $series[$i] = 100 * $count / ($i - $eligible + 1);
            }
        }
    }
    return compact('reference', 'family', 'options', 'id', 'contest', 'balance', 'parameter', 'series')
        + ['revision' => (int) $row['revision'], 'total' => count($report)];
}

function lotDashboardPerformance(PDO $pdo, array $filters): array
{
    $source = lotDashSelect($filters['origem'] ?? '', ['backtesting', 'prospectivo'], 'backtesting');
    $window = lotDashSelect($filters['janela'] ?? '', [0, 10, 50, 100, 500, 1000], 100);
    $moving = lotDashSelect($filters['media'] ?? '', [10, 25, 50, 100], 10);
    $backtest = $source === 'backtesting' ? lotDashboardBacktesting($pdo, $filters) : [];
    if ($source === 'backtesting') {
        $query = $pdo->prepare('SELECT target_contest, strategy, hits, COUNT(*) AS tickets
            FROM lot_lab_backtest_games WHERE run_id = ? AND target_contest BETWEEN ? AND ?
            GROUP BY target_contest, strategy, hits ORDER BY target_contest');
        $query->execute([$backtest['runId'], $backtest['result']['inicio'] ?? 0, $backtest['result']['fim'] ?? 0]);
    } else {
        $query = $pdo->query('SELECT g.target_contest, g.strategy, c.hits, COUNT(*) AS tickets
            FROM lot_lab_virtual_games g JOIN lot_official_results r ON r.contest_number = g.target_contest
            JOIN lot_lab_virtual_checks c ON c.game_id = g.id AND c.result_numbers = r.drawn_numbers
            GROUP BY g.target_contest, g.strategy, c.hits ORDER BY g.target_contest');
    }
    $byContest = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $byContest[(int) $row['target_contest']][$row['strategy']][(int) $row['hits']] = (int) $row['tickets'];
    }
    if ($window !== 0) {
        $byContest = array_slice($byContest, -$window, null, true);
    }
    $summary = $series = $averages = $accumulated = [];
    foreach ($byContest as $contest => $strategies) {
        foreach ($strategies as $strategy => $hits) {
            $tickets = array_sum($hits);
            $points = 0;
            $summary[$strategy] ??= ['cartelas' => 0, 'pontos' => 0, 'concursos' => 0, 'cobertura' => 0,
                'faixas' => array_fill_keys(range(11, 15), 0)];
            $item = &$summary[$strategy];
            foreach ($hits as $count => $quantity) {
                $points += $count * $quantity;
                if ($count >= 11) {
                    $item['faixas'][$count]++;
                }
            }
            $item['cartelas'] += $tickets;
            $item['pontos'] += $points;
            $item['concursos']++;
            $item['cobertura'] += (int) (max(array_keys($hits)) >= 11);
            $accumulated[$strategy][$contest] = $item['pontos'] - 9 * $item['cartelas'];
            unset($item);
            $averages[$strategy][] = $points / $tickets;
            if (count($averages[$strategy]) > $moving) {
                array_shift($averages[$strategy]);
            }
            $series[$strategy][$contest] = array_sum($averages[$strategy]) / count($averages[$strategy]);
        }
    }
    return compact('source', 'window', 'moving', 'backtest', 'summary', 'series', 'accumulated');
}
