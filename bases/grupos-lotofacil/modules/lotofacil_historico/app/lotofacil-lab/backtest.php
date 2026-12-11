<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/backtest_engine.php';
require_once __DIR__ . '/project_database.php';
require __DIR__ . '/../../web/admin/grupos-lotofacil/helpers.php';

try {
    $tickets = filter_var($argv[1] ?? '10', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
    $seed = filter_var($argv[2] ?? '20261210', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    if ($tickets === false || $seed === false || $argc > 3) {
        throw new DomainException('Uso: php backtest.php [cartelas por estratégia de 1 a 20] [semente inteira não negativa]');
    }
    $config = ['version' => 2, 'catalogo' => LOT_LAB_EVOLUTION_CATALOG_VERSION,
        'faixas' => LOT_VIRTUAL_RANGES, 'limite_sobreposicao' => 10, 'tickets' => $tickets, 'seed' => $seed,
        'development_start' => 1001, 'validation_start' => 2001, 'evaluation_start' => 2501];
    $pdo = lotLabProjectDatabase();
    $source = $pdo->query('SELECT contest_number, drawn_numbers FROM lot_official_results ORDER BY contest_number')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    $last = array_key_last($source) ?? 0;
    if ($last < $config['evaluation_start'] || array_keys($source) !== range(1, $last)) {
        throw new DomainException('O backtest exige histórico contínuo do concurso 1 até o período de avaliação.');
    }
    $hash = hash('sha256', json_encode([$config, $source], JSON_THROW_ON_ERROR));
    $cached = $pdo->prepare('SELECT id, summary FROM lot_lab_backtest_runs WHERE snapshot_hash=?');
    $cached->execute([$hash]);
    if ($row = $cached->fetch(PDO::FETCH_ASSOC)) {
        echo json_encode(['execucao' => (int) $row['id'], 'resumo' => json_decode($row['summary'], true, 512, JSON_THROW_ON_ERROR)],
            JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
        exit;
    }

    $state = lotLabEvolutionInitialState();
    $records = [];
    $periods = [];
    $overlaps = [];
    foreach ($source as $contest => $numbers) {
        if ($contest >= $config['development_start']) {
            $games = lotBacktestChronologicalGames($state, $contest, $config);
        }
        $actual = array_map('intval', explode(' ', lotNumbers($numbers)));
        if ($contest >= $config['development_start']) {
            $period = match (true) {
                $contest < $config['validation_start'] => 'desenvolvimento',
                $contest < $config['evaluation_start'] => 'validacao',
                default => 'avaliacao_final',
            };
            foreach ($games as $strategy => $combinations) {
                $overlap = lotBacktestOverlap($combinations);
                $aggregate = &$overlaps[$period][$strategy];
                $aggregate ??= ['soma' => 0, 'pares' => 0, 'maxima' => 0];
                $aggregate['soma'] += $overlap['soma'];
                $aggregate['pares'] += $overlap['pares'];
                $aggregate['maxima'] = max($aggregate['maxima'], $overlap['maxima']);
                unset($aggregate);
                foreach ($combinations as $index => $game) {
                    $hits = count(array_intersect($game, $actual));
                    $periods[$period][$contest][$strategy][] = $hits;
                    $records[] = [$contest, $strategy, $index + 1, lotNumbers(implode(' ', $game)), $hits];
                }
            }
        }
        lotLabEvolutionAdvance($state, $contest, $actual);
    }

    $summary = ['configuracao' => $config, 'periodos' => []];
    foreach ($periods as $period => $contests) {
        $summary['periodos'][$period] = ['inicio' => array_key_first($contests), 'fim' => array_key_last($contests),
            'concursos' => count($contests)] + lotBacktestSummarize($contests, $overlaps[$period]);
    }
    $pdo->beginTransaction();
    $run = $pdo->prepare('INSERT INTO lot_lab_backtest_runs (snapshot_hash, configuration, summary) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
    $run->execute([$hash, json_encode($config, JSON_THROW_ON_ERROR), json_encode($summary, JSON_THROW_ON_ERROR)]);
    $id = $pdo->lastInsertId();
    if ($run->rowCount() === 1) {
        $insert = $pdo->prepare('INSERT INTO lot_lab_backtest_games
            (run_id, target_contest, strategy, ticket_number, numbers, hits) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($records as $record) {
            $insert->execute([$id, ...$record]);
        }
    }
    $pdo->commit();
    echo json_encode(['execucao' => (int) $id, 'resumo' => $summary], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, ($exception instanceof DomainException ? $exception->getMessage() : 'Falha ao executar o backtest local.') . PHP_EOL);
    exit(1);
}
