<?php
declare(strict_types=1);

require_once __DIR__ . '/statistics_store.php';
require_once __DIR__ . '/virtual_engine.php';
require_once __DIR__ . '/evolution_store.php';

function lotLabCompleteImport(PDO $pdo, ?int $scheduledContest = null, ?DateTimeImmutable $cutoff = null): array
{
    // Both import entry points hold the official-history lock throughout this cycle.
    $evolution = lotLabCommitEvolution($pdo);
    $pending = $pdo->query('SELECT DISTINCT g.target_contest FROM lot_lab_virtual_games g
        JOIN lot_official_results r ON r.contest_number = g.target_contest
        LEFT JOIN lot_lab_virtual_checks c ON c.game_id = g.id AND c.result_numbers = r.drawn_numbers
        WHERE c.game_id IS NULL ORDER BY g.target_contest')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($pending as $contest) {
        lotVirtualCheck($pdo, (int) $contest);
    }

    $analysis = lotLabRecordAnalysis($pdo);
    $next = (int) $analysis['referencia'] + 1;
    $prepare = $pdo->prepare('INSERT INTO lot_lab_cycle_preparations (target_contest, analysis_id)
        VALUES (?, ?) ON DUPLICATE KEY UPDATE analysis_id = ?');
    $prepare->execute([$next, $analysis['execucao'], $analysis['execucao']]);

    $batch = $pdo->prepare('SELECT COUNT(*) FROM lot_lab_virtual_batches WHERE target_contest = ?');
    $batch->execute([$next]);
    $generated = (bool) $batch->fetchColumn();
    $status = $generated ? 'cartelas_geradas' : 'aguardando_horario_oficial';
    if (!$generated && $cutoff !== null) {
        if ($scheduledContest !== $next) {
            $status = 'horario_de_outro_concurso';
        } elseif ($cutoff <= new DateTimeImmutable()) {
            $status = 'horario_encerrado';
        } else {
            lotVirtualGenerate($pdo, $next, $cutoff, 1);
            $status = 'cartelas_geradas';
        }
    }

    return ['concursos_conferidos' => array_map('intval', $pending),
        'analise' => $analysis['execucao'], 'referencia' => $analysis['referencia'],
        'proximo_concurso' => $next, 'status' => $status, 'evolucao' => $evolution];
}
