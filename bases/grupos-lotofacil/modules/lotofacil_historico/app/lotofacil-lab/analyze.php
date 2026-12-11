<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/statistics_store.php';
require_once __DIR__ . '/project_database.php';
require __DIR__ . '/../../web/admin/grupos-lotofacil/helpers.php';

try {
    $threshold = filter_var($argv[1] ?? '10', FILTER_VALIDATE_FLOAT);
    $reference = isset($argv[2]) ? filter_var($argv[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;
    if ($threshold === false || $threshold < 0 || $threshold > 100 || $reference === false || $argc > 3) {
        throw new DomainException('Uso: php analyze.php [percentual mínimo de 0 a 100] [concurso de referência]');
    }
    $pdo = lotLabProjectDatabase();
    $analysis = lotLabRecordAnalysis($pdo, $reference);
    $windows = $analysis['janelas'];

    foreach ($windows as &$window) {
        $window['valores'] = array_values(array_filter($window['valores'],
            static fn (array $value): bool => $value['observada_pct'] !== null && $value['observada_pct'] > $threshold));
    }
    unset($window);
    echo json_encode(['execucao' => $analysis['execucao'], 'referencia' => $analysis['referencia'], 'limite_pct' => $threshold,
        'janelas' => $windows], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, ($exception instanceof DomainException ? $exception->getMessage() : 'Falha ao calcular ou gravar a análise local.') . PHP_EOL);
    exit(1);
}
