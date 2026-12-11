<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/official_store.php';
require_once __DIR__ . '/project_database.php';

function readSnapshot(string $directory, int $lastContest): array
{
    $results = [];
    $missing = [];
    for ($contest = 1; $contest <= $lastContest; $contest++) {
        $file = $directory . '/' . $contest . '.json';
        if (!is_file($file)) {
            $missing[] = $contest;
            continue;
        }
        $row = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (($row['contest'] ?? null) !== $contest) {
            throw new DomainException("Registro inválido no concurso $contest.");
        }
        [$drawnOn, $numbers] = lotOfficialNormalize($contest, $row['date'] ?? null, $row['numbers'] ?? null);
        if (isset($results[$contest - 1]) && $drawnOn < $results[$contest - 1][0]) {
            throw new DomainException("Data fora de sequência no concurso $contest.");
        }
        $results[$contest] = [$drawnOn, $numbers];
    }
    if ($missing) {
        throw new DomainException(count($missing) . ' concursos ausentes. Primeiros: ' . implode(', ', array_slice($missing, 0, 25)));
    }
    return $results;
}

try {
    $mode = $argv[1] ?? '';
    $directory = $argv[2] ?? '';
    $lastContest = filter_var($argv[3] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999999]]);
    if (!in_array($mode, ['--validate', '--import'], true) || !is_dir($directory) || !$lastContest
        || ($mode === '--validate' ? $argc !== 4 : !in_array($argc, [4, 5], true))) {
        throw new DomainException('Uso: php import.php --validate|--import DIRETÓRIO ÚLTIMO_CONCURSO [CORTE_ISO8601_DO_PRÓXIMO]');
    }
    $cutoff = null;
    if (isset($argv[4])) {
        $cutoff = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $argv[4]);
        if (!$cutoff || $cutoff->format(DateTimeInterface::ATOM) !== $argv[4]) {
            throw new DomainException('Use o horário oficial do próximo concurso em ISO 8601, com fuso.');
        }
    }
    $results = readSnapshot($directory, $lastContest);
    $summary = ['validos' => count($results), 'primeiro' => 1, 'ultimo' => $lastContest,
        'primeira_data' => $results[1][0], 'ultima_data' => $results[$lastContest][0],
        'incluidos' => 0, 'identicos' => 0];
    if ($mode === '--import') {
        $pdo = lotLabProjectDatabase();
        $summary = lotOfficialWithLock($pdo, static function () use ($pdo, $results, $summary, $lastContest, $cutoff): array {
            $summary = array_replace($summary, lotOfficialStore($pdo, $results));
            try {
                $summary['ciclo'] = lotLabCompleteImport($pdo, $lastContest + 1, $cutoff);
            } catch (Throwable $exception) {
                $reason = $exception instanceof DomainException ? ' ' . $exception->getMessage() : '';
                throw new DomainException('Resultados oficiais salvos, mas o ciclo ficou incompleto. Repita a importação para retomar.' . $reason, 0, $exception);
            }
            return $summary;
        });
    }
    echo json_encode($summary, JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (DomainException | JsonException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
} catch (RuntimeException $exception) {
    fwrite(STDERR, "Importação local indisponível. Confira o banco e o acesso do laboratório.\n");
    exit(1);
}
