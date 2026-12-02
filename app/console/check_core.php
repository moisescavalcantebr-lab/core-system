<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
try {
    require dirname(__DIR__) . '/bootstrap/console.php';
    if (version_compare(PHP_VERSION, '8.3.0', '<')) throw new RuntimeException('PHP 8.3 ou superior é necessário.');
    $status = CoreSchema::tableStatus($pdo);
    $missing = array_keys(array_filter($status, static fn($exists) => !$exists));
    if ($missing) throw new RuntimeException('Tabelas ausentes: ' . implode(', ', $missing));
    $migrations = (new CoreSchemaMigration($pdo, $consoleRoot))->status();
    $pending = array_keys(array_filter($migrations, static fn($state) => $state !== 'applied'));
    if ($pending) throw new RuntimeException('Migrações pendentes: ' . implode(', ', $pending) . '. Use migrate_core.php.');
    echo 'Core OK: ' . count($status) . ' tabelas essenciais; migrações conferidas; PHP ' . PHP_VERSION . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Core: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
