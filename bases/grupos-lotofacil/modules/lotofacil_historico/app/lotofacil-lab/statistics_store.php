<?php
declare(strict_types=1);

require_once __DIR__ . '/statistics.php';

const LOT_LAB_ENGINE_VERSION = 1;

function lotLabRecordAnalysis(PDO $pdo, ?int $reference = null): array
{
    $query = $pdo->prepare('SELECT contest_number, drawn_numbers FROM lot_official_results WHERE contest_number <= ? ORDER BY contest_number');
    $query->execute([$reference ?? 4294967295]);
    $source = $query->fetchAll(PDO::FETCH_KEY_PAIR);
    $reference ??= array_key_last($source);
    if (!isset($source[$reference])) {
        throw new DomainException('Concurso de referência indisponível no histórico.');
    }
    $draws = array_map(static fn (string $numbers): array => array_map('intval', explode(' ', lotNumbers($numbers))), $source);
    $windows = lotLabAnalyze($draws, $reference);
    $hash = hash('sha256', json_encode($draws, JSON_THROW_ON_ERROR));

    $pdo->beginTransaction();
    $run = $pdo->prepare('INSERT INTO lot_lab_stat_runs (reference_contest, engine_version, history_hash)
        VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
    $run->execute([$reference, LOT_LAB_ENGINE_VERSION, $hash]);
    $id = $pdo->lastInsertId();
    if ($run->rowCount() === 1) {
        $insert = $pdo->prepare('INSERT INTO lot_lab_stat_values
            (run_id, window_size, metric, metric_value, occurrences, denominator, observed_pct, theoretical_pct, difference_pp)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($windows as $window) {
            foreach ($window['valores'] as $value) {
                $insert->execute([$id, $window['janela'], ...array_values($value)]);
            }
        }
    }
    $pdo->commit();
    return ['execucao' => (int) $id, 'referencia' => $reference, 'janelas' => $windows];
}
