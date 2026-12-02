<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
try {
    $coreConsoleRole='maintenance';
    require dirname(__DIR__) . '/bootstrap/console.php';
    require dirname(__DIR__) . '/services/system/CoreSchemaMigration.php';
    $apply = in_array('--apply', $argv, true);
    $migration = new CoreSchemaMigration($pdo, $consoleRoot);
    foreach ($migration->migrate($apply) as $version => $state) echo $version . ': ' . $state . PHP_EOL;
    if (!$apply) echo "Somente verificação. Use --apply para aplicar as migrações.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Manutenção não concluída: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
