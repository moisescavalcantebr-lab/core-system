<?php
declare(strict_types=1);

require_once __DIR__ . '/statistics.php';
require_once __DIR__ . '/virtual_candidates.php';
require_once __DIR__ . '/../../web/admin/grupos-lotofacil/helpers.php';

function lotVirtualGenerate(PDO $pdo, int $target, ?DateTimeImmutable $cutoff, int $tickets, ?string $mode = null, ?string $manual = null): void
{
    if (($mode !== null && !in_array($mode, ['aleatorio', 'indicadores', 'manual'], true)) || $tickets < 1 || $tickets > 20) {
        throw new DomainException('Escolha um modo e informe de 1 a 20 cartelas.');
    }
    $database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $lock = 'loto-cartelas:' . substr(hash('sha256', "$database:$target"), 0, 48);
    $lockQuery = $pdo->prepare('SELECT GET_LOCK(?, 5)');
    $lockQuery->execute([$lock]);
    if ((int) $lockQuery->fetchColumn() !== 1) {
        throw new DomainException('Outra geração está em andamento. Tente novamente.');
    }

    try {
        $pdo->beginTransaction();
        $query = $pdo->prepare('SELECT draw_cutoff_utc FROM lot_lab_virtual_batches WHERE target_contest = ? FOR UPDATE');
        $query->execute([$target]);
        $storedCutoff = $query->fetchColumn();
        if ($mode === null && $storedCutoff !== false) {
            return;
        }
        if ($storedCutoff !== false) {
            $cutoff = new DateTimeImmutable($storedCutoff, new DateTimeZone('UTC'));
        }
        if (!$cutoff || $cutoff <= new DateTimeImmutable()) {
            throw new DomainException('Informe um horário oficial de corte que ainda esteja no futuro.');
        }
        $reference = $target - 1;
        $latest = (int) $pdo->query('SELECT contest_number FROM lot_official_results ORDER BY contest_number DESC LIMIT 1 FOR SHARE')->fetchColumn();
        if ($latest !== $reference) {
            throw new DomainException('A geração está disponível apenas para o concurso seguinte ao último resultado oficial.');
        }

        $query = $pdo->prepare('SELECT contest_number, drawn_numbers FROM lot_official_results
            WHERE contest_number BETWEEN ? AND ? ORDER BY contest_number');
        $query->execute([max(1, $reference - 100), $reference]);
        $history = array_map(static fn (string $row): array => array_map('intval', explode(' ', lotNumbers($row))),
            $query->fetchAll(PDO::FETCH_KEY_PAIR));
        $previous = $history[$reference];
        $query = $pdo->prepare('SELECT strategy, ticket_number, numbers FROM lot_lab_virtual_games WHERE target_contest = ? FOR UPDATE');
        $query->execute([$target]);
        $existing = $query->fetchAll(PDO::FETCH_ASSOC);
        $modes = $mode === null ? ['indicadores', 'aleatorio'] : [$mode];
        $excluded = array_column($existing, 'numbers');
        sort($excluded, SORT_STRING);
        $seed = $mode === 'manual' ? null : random_int(0, 2147483647);
        $games = lotVirtualCandidates($previous, $excluded, $modes, $tickets, $manual, $seed);

        $utc = $cutoff->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        if ($storedCutoff === false) {
            $batch = $pdo->prepare('INSERT INTO lot_lab_virtual_batches (target_contest, reference_contest, draw_cutoff_utc, configuration)
                SELECT ?, ?, ?, ? WHERE UTC_TIMESTAMP() < ?');
            $batch->execute([$target, $reference, $utc, json_encode([
                'version' => LOT_VIRTUAL_STRATEGY_VERSION, 'faixas' => LOT_VIRTUAL_RANGES,
            ], JSON_THROW_ON_ERROR), $utc]);
            if ($batch->rowCount() !== 1) {
                throw new DomainException('O horário de corte foi alcançado durante a geração.');
            }
        }

        $observed = [];
        foreach (lotLabAnalyze($history, $reference, [100])[0]['valores'] as $value) {
            $observed[$value['indicador']][$value['valor']] = $value['observada_pct'];
        }
        $lastTicket = [];
        foreach ($existing as $game) {
            $strategy = $game['strategy'];
            $lastTicket[$strategy] = max($lastTicket[$strategy] ?? 0, (int) $game['ticket_number']);
        }
        $insert = $pdo->prepare('INSERT INTO lot_lab_virtual_games (target_contest, strategy, ticket_number, numbers, metrics)
            SELECT ?, ?, ?, ?, ? WHERE UTC_TIMESTAMP() < ?');
        $accepted = [];
        foreach ($games as $strategy => $combinations) {
            $numbering = $lastTicket[$strategy] ?? 0;
            foreach ($combinations as $numbers) {
                $parts = array_map('intval', explode(' ', $numbers));
                $values = lotVirtualMeasure($parts, $previous);
                $metrics = $values + [
                    'pares' => 15 - $values['impares'],
                    'frequencia_individual_pct' => array_intersect_key($observed['frequencia'], array_fill_keys($parts, true)),
                    'paridade_pct' => $observed['impares'][$values['impares']],
                    'repetidas_pct' => $observed['repetidas'][$values['repetidas']],
                    'soma_pct' => $observed['soma'][$values['soma']],
                    'atende_faixas' => lotVirtualMatches($values),
                    'faixas' => LOT_VIRTUAL_RANGES,
                    'modo' => $strategy === 'indicadores' ? 'faixas_fixas' : $strategy,
                    'gerada_em_utc' => gmdate(DATE_ATOM),
                ];
                $insert->execute([$target, $strategy, ++$numbering, $numbers, json_encode($metrics, JSON_THROW_ON_ERROR), $utc]);
                if ($insert->rowCount() !== 1) {
                    throw new DomainException('O horário de corte foi alcançado durante a geração.');
                }
                $accepted[] = [
                    'id_original' => (int) $pdo->lastInsertId(), 'estrategia' => $strategy,
                    'numero_cartela' => $numbering, 'dezenas' => $numbers, 'parametros' => $values,
                    'atende_faixas' => $metrics['atende_faixas'],
                ];
            }
        }
        $decisions = [
            'modos' => $modes, 'quantidade_por_modo' => $tickets, 'corte_utc' => $utc,
            'faixas_aplicadas' => in_array('indicadores', $modes, true) ? LOT_VIRTUAL_RANGES : null,
            'pesos' => null, 'semente' => $seed,
            'gerador' => $seed === null ? null : 'MT19937', 'versao_php' => PHP_VERSION,
            'historico_disponivel' => $history, 'cartelas_existentes' => $excluded, 'cartelas' => $accepted,
        ];
        $record = $pdo->prepare('INSERT INTO lot_lab_virtual_decisions
            (target_contest, reference_contest, strategy_version, decision_json) VALUES (?, ?, ?, ?)');
        $record->execute([$target, $reference, LOT_VIRTUAL_STRATEGY_VERSION, json_encode($decisions, JSON_THROW_ON_ERROR)]);
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lock]);
    }
}

function lotVirtualReadDecisions(PDO $pdo, int $target): array
{
    $query = $pdo->prepare('SELECT id, target_contest, reference_contest, strategy_version, decision_json, recorded_at
        FROM lot_lab_virtual_decisions WHERE target_contest = ? ORDER BY id');
    $query->execute([$target]);
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['decision_json'] = json_decode($row['decision_json'], true, 512, JSON_THROW_ON_ERROR);
    }
    unset($row);
    return $rows;
}

function lotVirtualHits(string $game, string $result): int
{
    return count(array_intersect(explode(' ', lotNumbers($game)), explode(' ', lotNumbers($result))));
}

function lotVirtualCheck(PDO $pdo, int $target): void
{
    $pdo->beginTransaction();
    try {
        $query = $pdo->prepare('SELECT drawn_numbers FROM lot_official_results WHERE contest_number = ? FOR SHARE');
        $query->execute([$target]);
        $official = $query->fetchColumn();
        if ($official !== false) {
            $query = $pdo->prepare('SELECT id, numbers FROM lot_lab_virtual_games WHERE target_contest = ?');
            $query->execute([$target]);
            $insert = $pdo->prepare('INSERT INTO lot_lab_virtual_checks (game_id, result_numbers, hits) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE game_id = lot_lab_virtual_checks.game_id');
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $game) {
                $insert->execute([$game['id'], $official, lotVirtualHits($game['numbers'], $official)]);
            }
        }
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

function lotVirtualRead(PDO $pdo, int $target): array
{
    $query = $pdo->prepare('SELECT b.target_contest, b.reference_contest, b.draw_cutoff_utc, b.generated_at,
        b.configuration, g.strategy, g.ticket_number, g.numbers, g.metrics, r.drawn_numbers, c.hits, c.checked_at
        FROM lot_lab_virtual_batches b JOIN lot_lab_virtual_games g ON g.target_contest = b.target_contest
        LEFT JOIN lot_official_results r ON r.contest_number = b.target_contest
        LEFT JOIN lot_lab_virtual_checks c ON c.game_id = g.id AND c.result_numbers = r.drawn_numbers
        WHERE b.target_contest = ? ORDER BY g.strategy, g.ticket_number');
    $query->execute([$target]);
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) {
        throw new DomainException('Nenhuma cartela virtual foi gerada para esse concurso.');
    }
    foreach ($rows as &$row) {
        $row['configuration'] = json_decode($row['configuration'], true, 512, JSON_THROW_ON_ERROR);
        $row['metrics'] = json_decode($row['metrics'], true, 512, JSON_THROW_ON_ERROR);
        $row['status'] = match (true) {
            $row['drawn_numbers'] === null => 'aguardando_resultado',
            $row['hits'] === null => 'aguardando_conferencia',
            default => 'conferida',
        };
        $total = lotLabChoose(25, 15);
        $row['probabilidade_teorica_11_a_15'] = [];
        for ($hits = 11; $hits <= 15; $hits++) {
            $row['probabilidade_teorica_11_a_15'][$hits] = lotLabChoose(15, $hits) * lotLabChoose(10, 15 - $hits) / $total;
        }
    }
    unset($row);
    return $rows;
}
