<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!in_array('--apply', $argv, true)) { echo "Nenhuma alteração. Use --apply para registrar os manifestos das bases no Core.\n"; exit; }
try {
    require dirname(__DIR__) . '/bootstrap/console.php';
    require dirname(__DIR__) . '/helpers/base_manifest.php';
    base_register_manifests($pdo);
    echo "Catálogo sincronizado.\n";
} catch (Throwable $e) { fwrite(STDERR, "Falha na sincronização do catálogo.\n"); exit(1); }
