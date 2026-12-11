<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/sync_engine.php';
require_once __DIR__ . '/project_database.php';

$watch = ($argv[1] ?? '') === '--watch';
$fromFile = ($argv[1] ?? '') === '--official-file' && $argc === 3;
if ($argc !== 1 && !($watch && $argc === 2) && !$fromFile) {
    fwrite(STDERR, "Uso: php sync.php [--watch | --official-file ARQUIVO_JSON_OFICIAL]\n");
    exit(1);
}

$scheduled = getenv('LOTO_SYNC_NEXT_CONTEST');
$scheduledTime = getenv('LOTO_SYNC_NEXT_CUTOFF');
$scheduledContest = $scheduled === false ? null : filter_var($scheduled, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
$cutoff = $scheduledTime === false ? null : DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $scheduledTime);
if ($scheduledContest === false || $cutoff === false || ($scheduledContest === null) !== ($cutoff === null)
    || ($cutoff !== null && $cutoff->format(DateTimeInterface::ATOM) !== $scheduledTime)) {
    fwrite(STDERR, "Informe juntos LOTO_SYNC_NEXT_CONTEST e LOTO_SYNC_NEXT_CUTOFF em ISO 8601.\n");
    exit(1);
}

do {
    try {
        $pdo = lotLabProjectDatabase();
        $fetch = $fromFile ? lotCaixaFromFile($argv[2]) : 'lotCaixaFetch';
        $summary = lotCaixaSync($pdo, $fetch, $scheduledContest, $cutoff);
        echo json_encode(['data_utc' => gmdate(DATE_ATOM), 'status' => 'ok',
            'fonte' => $fromFile ? 'arquivo_json_oficial' : 'caixa_https'] + $summary, JSON_THROW_ON_ERROR) . PHP_EOL;
        $delay = $summary['pendentes_importacao'] > 0 ? 120 : 900;
        $exitCode = 0;
    } catch (Throwable $exception) {
        $detail = $exception instanceof PDOException ? 'Falha no banco do laboratório.' : $exception->getMessage();
        fwrite(STDERR, json_encode(['data_utc' => gmdate(DATE_ATOM), 'status' => 'erro', 'motivo' => $detail],
            JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL);
        $delay = 300;
        $exitCode = 1;
    }
    unset($pdo);
    if ($watch) {
        sleep($delay);
    }
} while ($watch);
exit($exitCode);
