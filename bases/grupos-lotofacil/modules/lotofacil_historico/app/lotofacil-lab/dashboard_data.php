<?php
declare(strict_types=1);

function lotDashEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function lotDashFormat(mixed $value, int $precision = 0, string $unit = ''): string
{
    return $value === null ? '—' : number_format((float) $value, $precision, ',', '.') . $unit;
}

function lotDashSelect(mixed $input, array $allowed, int|string $fallback): int|string
{
    foreach ($allowed as $option) {
        if (is_scalar($input) && (string) $option === (string) $input) {
            return $option;
        }
    }
    return $fallback;
}

function lotDashboardStatistics(PDO $pdo, array $filters): array
{
    $metrics = ['frequencia' => 'Frequência por dezena', 'pares' => 'Quantidade de pares', 'impares' => 'Quantidade de ímpares',
        'repetidas' => 'Dezenas repetidas', 'soma' => 'Soma das dezenas'];
    $windows = [10 => 'Últimos 10', 50 => 'Últimos 50', 100 => 'Últimos 100', 500 => 'Últimos 500',
        1000 => 'Últimos 1.000', 0 => 'Histórico completo'];
    $metric = lotDashSelect($filters['indicador'] ?? '', array_keys($metrics), 'frequencia');
    $window = lotDashSelect($filters['janela'] ?? '', array_keys($windows), 100);
    $rawMinimum = $filters['minimo'] ?? '';
    $minimum = is_string($rawMinimum)
        ? filter_var(str_replace(',', '.', $rawMinimum), FILTER_VALIDATE_FLOAT) : false;
    $minimum = $minimum !== false && $minimum >= 0 && $minimum <= 100 ? $minimum : 0.0;
    $showZeros = ($filters['zeros'] ?? $filters['todos'] ?? '') === '1';

    $run = $pdo->query('SELECT id, reference_contest, processed_at FROM lot_lab_stat_runs
        ORDER BY reference_contest DESC, id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $query = $pdo->prepare('SELECT metric_value, occurrences, denominator, observed_pct, theoretical_pct, difference_pp
        FROM lot_lab_stat_values WHERE run_id = ? AND window_size = ? AND metric = ?
        ORDER BY observed_pct DESC, metric_value ASC');
    $values = [];
    if ($run) {
        $query->execute([$run['id'], $window, $metric]);
        $values = $query->fetchAll(PDO::FETCH_ASSOC);
    }
    $total = count($values);
    $denominator = $values[0]['denominator'] ?? null;
    $values = array_filter($values, static function (array $value) use ($minimum, $showZeros): bool {
        if ((int) $value['occurrences'] === 0) {
            return $showZeros && $minimum === 0.0;
        }
        return $value['observed_pct'] !== null && (float) $value['observed_pct'] >= $minimum;
    });
    return compact('metrics', 'windows', 'run', 'metric', 'window', 'minimum', 'showZeros', 'values', 'total', 'denominator');
}

function lotDashboardContestIndicators(PDO $pdo, array $filters, int $latest): array
{
    $requested = filter_var($filters['ficha'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $selected = $requested ?: $latest;
    if ($selected < 1) {
        return ['selected' => 0, 'results' => []];
    }
    $query = $pdo->prepare('SELECT contest_number, drawn_numbers FROM lot_official_results
        WHERE contest_number BETWEEN ? AND ? ORDER BY contest_number');
    $query->execute([max(1, $selected - 2), $selected]);
    $draws = $query->fetchAll(PDO::FETCH_KEY_PAIR);
    $results = [];
    foreach ([$selected - 1, $selected] as $contest) {
        if (!isset($draws[$contest])) {
            continue;
        }
        $numbers = explode(' ', $draws[$contest]);
        $odd = count(array_filter($numbers, static fn (string $number): bool => (int) $number % 2 === 1));
        $previous = isset($draws[$contest - 1]) ? explode(' ', $draws[$contest - 1]) : null;
        $results[$contest] = ['odd' => $odd, 'even' => count($numbers) - $odd, 'sum' => array_sum($numbers),
            'repeated' => $previous === null ? null : array_intersect($numbers, $previous),
            'entered' => $previous === null ? null : array_diff($numbers, $previous)];
    }
    return ['selected' => $selected, 'results' => isset($results[$selected]) ? $results : []];
}

function lotDashboardBacktesting(PDO $pdo, array $filters): array
{
    $periods = ['desenvolvimento' => 'Desenvolvimento', 'validacao' => 'Validação', 'avaliacao_final' => 'Avaliação final'];
    $period = lotDashSelect($filters['periodo'] ?? '', array_keys($periods), 'avaliacao_final');
    $runs = $pdo->query("SELECT id, processed_at, JSON_UNQUOTE(JSON_EXTRACT(summary, '$.periodos.avaliacao_final.fim')) AS last_contest
        FROM lot_lab_backtest_runs ORDER BY id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
    $runId = lotDashSelect($filters['execucao'] ?? '', array_column($runs, 'id'), $runs[0]['id'] ?? 0);
    $query = $pdo->prepare('SELECT summary FROM lot_lab_backtest_runs WHERE id = ?');
    $query->execute([$runId]);
    $json = $query->fetchColumn();
    $summary = $json === false ? [] : json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    $result = $summary['periodos'][$period] ?? null;
    $config = $summary['configuracao'] ?? [];
    return compact('periods', 'period', 'runs', 'runId', 'result', 'config');
}

function lotDashboardTickets(PDO $pdo, array $filters): array
{
    $contests = $pdo->query('SELECT target_contest FROM lot_lab_virtual_batches ORDER BY target_contest DESC LIMIT 50')->fetchAll(PDO::FETCH_COLUMN);
    $target = lotDashSelect($filters['concurso'] ?? '', $contests, $contests[0] ?? 0);
    $query = $pdo->prepare('SELECT b.reference_contest, b.generated_at, b.draw_cutoff_utc, g.id, g.strategy, g.ticket_number, g.numbers, g.metrics,
        r.drawn_numbers, c.hits, o.status AS order_status FROM lot_lab_virtual_batches b JOIN lot_lab_virtual_games g ON g.target_contest = b.target_contest
        LEFT JOIN lot_lab_ticket_orders o ON o.active_game_id = g.id
        LEFT JOIN lot_official_results r ON r.contest_number = b.target_contest
        LEFT JOIN lot_lab_virtual_checks c ON c.game_id = g.id AND c.result_numbers = r.drawn_numbers
        WHERE b.target_contest = ? ORDER BY g.strategy DESC, g.ticket_number');
    $query->execute([$target]);
    $tickets = $query->fetchAll(PDO::FETCH_ASSOC);
    $official = $tickets[0]['drawn_numbers'] ?? null;
    $countChecked = count(array_filter($tickets, static fn (array $ticket): bool => $ticket['hits'] !== null));
    $preparation = $pdo->query('SELECT MAX(target_contest) FROM lot_lab_cycle_preparations')->fetchColumn();
    return compact('contests', 'target', 'tickets', 'official', 'countChecked', 'preparation');
}

function lotDashboardGeneration(PDO $pdo, int $next, bool $canOperate): array
{
    $query = $pdo->prepare('SELECT r.drawn_numbers, b.draw_cutoff_utc
        FROM lot_official_results r LEFT JOIN lot_lab_virtual_batches b ON b.target_contest = ?
        WHERE r.contest_number = ?');
    $query->execute([$next, $next - 1]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    $cutoff = !empty($row['draw_cutoff_utc']) ? new DateTimeImmutable($row['draw_cutoff_utc'], new DateTimeZone('UTC')) : null;
    return ['canOperate' => $canOperate, 'previous' => $row ? $row['drawn_numbers'] : null, 'cutoff' => $cutoff,
        'closed' => $cutoff !== null && $cutoff <= new DateTimeImmutable()];
}
