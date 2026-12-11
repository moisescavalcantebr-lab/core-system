<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/evolution_store.php';
require __DIR__ . '/project_database.php';

try {
    $reference = isset($argv[1]) ? filter_var($argv[1], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 999999],
    ]) : null;
    if ($reference === false || $argc > 2) {
        throw new DomainException('Uso: php evolve_store.php [concurso de referência]');
    }
    $result = lotLabStoreEvolution(lotLabProjectDatabase(), $reference);
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, ($exception instanceof DomainException ? $exception->getMessage()
        : 'Falha ao gravar a evolução histórica. Verifique a instalação das tabelas do Laboratório.') . PHP_EOL);
    exit(1);
}
