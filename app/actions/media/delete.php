<?php
declare(strict_types=1);

require dirname(__DIR__, 3) . '/app/bootstrap/bootstrap.php';
require APP_PATH . '/helpers/auth.php';
requireAdmin();
csrf_verify();

/* =========================
VALIDAÇÃO
========================= */

$id = (int)($_POST['id'] ?? 0);

if ($id <= 0) {
    exit('ID inválido');
}

/* =========================
EXECUÇÃO
========================= */

$service = new MediaService($pdo);

try {

    $service->delete($id);

    echo 'Imagem excluída com sucesso';

} catch (Throwable $e) {

    http_response_code(500);
    echo 'Erro ao excluir imagem';
}
