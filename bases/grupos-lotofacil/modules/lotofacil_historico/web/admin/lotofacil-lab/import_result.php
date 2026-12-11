<?php
declare(strict_types=1);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
requireProjectAdmin();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
if ((projectUser()['status'] ?? '') !== 'active' || !lotStartActive($project)) {
    http_response_code(403);
    exit('Acesso negado.');
}
$returnUrl = PROJECT_URL . '/admin/lotofacil-lab/index.php';
projectUploadVerify($returnUrl);
require APP_PATH . '/lotofacil-lab/sync_engine.php';

try {
    $file = $_FILES['resultado_oficial'] ?? [];
    $path = $file['tmp_name'] ?? null;
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        throw new DomainException('Selecione um arquivo JSON oficial da Caixa de até 1 MB.');
    }
    $summary = lotCaixaSync($pdo, lotCaixaFromFile($path));
    $contest = $summary['ultimo_caixa'];
    if ($summary['pendentes_importacao'] > 0) {
        flash('error', 'Há concursos anteriores ausentes. Importe os resultados oficiais em ordem.');
    } elseif ($summary['incluidos'] === 0 && $summary['ciclo']['concursos_conferidos'] === []) {
        flash('success', "O resultado do concurso $contest já está no Laboratório.");
    } else {
        $next = $summary['ciclo']['proximo_concurso'];
        $checked = $summary['ciclo']['concursos_conferidos'] === [] ? '' : ' Cartelas pendentes conferidas.';
        flash('success', "Concurso $contest processado. Estatísticas atualizadas e concurso $next preparado.$checked");
    }
} catch (JsonException) {
    flash('error', 'O arquivo enviado não contém um JSON válido.');
} catch (DomainException $exception) {
    flash('error', $exception->getMessage());
} catch (Throwable $exception) {
    error_log('Laboratório Lotofácil: falha na importação do resultado oficial.');
    flash('error', 'Não foi possível concluir a importação. Confira o estado do Laboratório antes de reenviar.');
}
redirect($returnUrl);
