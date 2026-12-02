<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
try {
    require dirname(__DIR__) . '/app/bootstrap/console.php';
    $result = (new ProjectLifecycleService($pdo))->process(false);
    echo json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit($result['failed'] ? 1 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, "Não foi possível concluir o processamento de projetos.\n");
    exit(1);
}
