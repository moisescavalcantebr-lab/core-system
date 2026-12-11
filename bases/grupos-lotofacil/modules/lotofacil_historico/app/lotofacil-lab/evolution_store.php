<?php
declare(strict_types=1);

require_once __DIR__ . '/evolution.php';
require_once __DIR__ . '/official_store.php';

function lotLabEvolutionHistoryHash(array $source, int $reference): string
{
    return hash('sha256', json_encode(array_slice($source, 0, $reference, true), JSON_THROW_ON_ERROR));
}

function lotLabStoreEvolution(PDO $pdo, ?int $reference = null): array
{
    return lotOfficialWithLock($pdo, static fn (): array => lotLabCommitEvolution($pdo, $reference));
}

function lotLabCommitEvolution(PDO $pdo, ?int $reference = null): array
{
    $pdo->beginTransaction();
    try {
        $result = lotLabAdvanceStoredEvolution($pdo, $reference);
        $pdo->commit();
        return $result;
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function lotLabAdvanceStoredEvolution(PDO $pdo, ?int $reference): array
{
    $version = LOT_LAB_EVOLUTION_CATALOG_VERSION;
    $latest = $pdo->prepare('SELECT revision, last_contest, history_hash, state_json FROM lot_lab_evolution_states
        WHERE catalog_version = ? ORDER BY revision DESC LIMIT 1 FOR UPDATE');
    $latest->execute([$version]);
    $stored = $latest->fetch(PDO::FETCH_ASSOC);
    $revision = $stored ? (int) $stored['revision'] : 1;
    $processed = $stored ? (int) $stored['last_contest'] : 0;

    $query = $pdo->prepare('SELECT contest_number, drawn_numbers FROM lot_official_results
        WHERE contest_number <= ? ORDER BY contest_number');
    $query->execute([$reference ?? 4294967295]);
    $source = $query->fetchAll(PDO::FETCH_KEY_PAIR);
    $reference ??= (int) array_key_last($source);
    if ($reference < 1 || !isset($source[$reference]) || count($source) !== $reference) {
        throw new DomainException('O histórico oficial precisa estar completo até o concurso de referência.');
    }
    if ($reference < $processed) {
        return ['catalogo_versao' => $version, 'revisao' => $revision, 'referencia' => $processed, 'processados' => 0];
    }

    $historyHash = lotLabEvolutionHistoryHash($source, $reference);
    $revised = $stored && $stored['history_hash'] !== lotLabEvolutionHistoryHash($source, $processed);
    if ($stored && !$revised && $reference === $processed) {
        return ['catalogo_versao' => $version, 'revisao' => $revision, 'referencia' => $processed, 'processados' => 0];
    }

    $state = !$stored || $revised
        ? lotLabEvolutionInitialState()
        : json_decode($stored['state_json'], true, 512, JSON_THROW_ON_ERROR);
    if ($revised) {
        $revision++;
    }

    $start = $state['referencia'] + 1;
    if (!$stored || $revised) {
        $insert = $pdo->prepare('INSERT INTO lot_lab_evolution_states
            (catalog_version, revision, last_contest, history_hash, state_json) VALUES (?, ?, 0, ?, ?)');
        $insert->execute([$version, $revision, lotLabEvolutionHistoryHash([], 0), json_encode($state, JSON_THROW_ON_ERROR)]);
    }

    $insertEvent = $pdo->prepare('INSERT INTO lot_lab_evolution_events
        (catalog_version, revision, contest_number, events_json) VALUES (?, ?, ?, ?)');
    for ($contest = $start; $contest <= $reference; $contest++) {
        $numbers = array_map('intval', explode(' ', $source[$contest]));
        $events = lotLabEvolutionAdvance($state, $contest, $numbers);
        $insertEvent->execute([$version, $revision, $contest, json_encode($events, JSON_THROW_ON_ERROR)]);
    }
    $update = $pdo->prepare('UPDATE lot_lab_evolution_states SET last_contest = ?, history_hash = ?, state_json = ?
        WHERE catalog_version = ? AND revision = ?');
    $update->execute([$reference, $historyHash, json_encode($state, JSON_THROW_ON_ERROR), $version, $revision]);

    return ['catalogo_versao' => $version, 'revisao' => $revision, 'referencia' => $reference,
        'processados' => $reference - $start + 1];
}
