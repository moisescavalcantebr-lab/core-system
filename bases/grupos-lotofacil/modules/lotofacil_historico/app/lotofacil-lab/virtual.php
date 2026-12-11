<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/virtual_engine.php';
require_once __DIR__ . '/project_database.php';

try {
    $action = $argv[1] ?? '';
    $target = filter_var($argv[2] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2, 'max_range' => 999999]]);
    if (!$target || !in_array($action, ['generate', 'check', 'show', 'decisions'], true)
        || ($action === 'generate' ? $argc < 4 || $argc > 5 : $argc !== 3)) {
        throw new DomainException('Uso: php virtual.php generate CONCURSO CORTE_ISO8601 [CARTELAS_POR_ESTRATÉGIA] | check CONCURSO | show CONCURSO | decisions CONCURSO');
    }
    $pdo = lotLabProjectDatabase();
    if ($action === 'generate') {
        $cutoff = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $argv[3]);
        $tickets = filter_var($argv[4] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
        if (!$cutoff || $cutoff->format(DateTimeInterface::ATOM) !== $argv[3] || $tickets === false) {
            throw new DomainException('Informe o horário oficial com fuso em ISO 8601 e de 1 a 20 cartelas por estratégia.');
        }
        lotVirtualGenerate($pdo, $target, $cutoff, $tickets);
    } elseif ($action === 'check') {
        lotVirtualCheck($pdo, $target);
    }
    $rows = $action === 'decisions' ? lotVirtualReadDecisions($pdo, $target) : lotVirtualRead($pdo, $target);
    echo json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, ($exception instanceof DomainException ? $exception->getMessage() : 'Falha no laboratório virtual local.') . PHP_EOL);
    exit(1);
}
