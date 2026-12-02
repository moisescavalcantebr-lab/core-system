<?php

error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/bootstrap.php';
require APP_PATH . '/helpers/auth.php';

requireAdmin();
csrf_verify();

$projectId = (int)($_POST['id'] ?? 0);

/* =========================
   BUSCAR PROJETO
========================= */

$stmt = $pdo->prepare("
    SELECT p.*, b.slug AS base_slug
    FROM projects p
    INNER JOIN bases b ON b.id = p.base_id
    WHERE p.id = :id
");
$stmt->execute(['id' => $projectId]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project || empty($project['path']) || empty($project['base_slug'])) {
    die('Projeto inválido.');
}

$baseSlug = trim((string)($project['base_slug'] ?? ''));
if(coreIsProduction()){try{BaseLifecycleService::assertUpdatesAllowed($pdo,(int)$project['base_id']);}catch(DomainException $e){flash('error',$e->getMessage());redirect('/web/admin/projects/view.php?id='.$projectId);}}

$basePath = BASES_PATH . '/' . $baseSlug;
$projectPath = ROOT_PATH . '/' . ltrim($project['path'], '/');

if (!is_dir($basePath)) {
    die('Base do projeto não encontrada.');
}

$baseRoot = realpath(BASES_PATH);
$projectRoot = realpath(PROJECTS_PATH);
$realBase = realpath($basePath);
$realProject = realpath($projectPath);
if (!$baseRoot || !$projectRoot || !$realBase || !$realProject
    || !str_starts_with($realBase, $baseRoot . DIRECTORY_SEPARATOR)
    || !str_starts_with($realProject, $projectRoot . DIRECTORY_SEPARATOR)) {
    http_response_code(400); exit('Caminho de sincronização inválido.');
}
try { $syncStats = ProjectFileSync::synchronize($basePath, $projectPath); }
catch (Throwable $e) { flash('error', 'Sincronização recusada. Confira os caminhos e permissões.'); redirect('/web/admin/projects/view.php?id=' . $projectId); }

/* =========================
   ATUALIZAR VERSÃO
========================= */

$baseConfigPath = $basePath . '/project.json';
$projectConfigPath = $projectPath . '/project.json';

if (!$syncStats['failed'] && file_exists($baseConfigPath) && file_exists($projectConfigPath)) {

    $baseConfig = json_decode(file_get_contents($baseConfigPath), true);
    $projectConfig = json_decode(file_get_contents($projectConfigPath), true);

    try {
        if (!is_array($baseConfig) || !is_array($projectConfig)) throw new RuntimeException('Metadados inválidos.');
        $projectConfig['version'] = $baseConfig['version'] ?? '1.0';
        writeModuleFile($projectConfigPath, json_encode($projectConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    } catch (Throwable $e) { $syncStats['failed'][] = 'project.json'; }
}

/* =========================
   LOG
========================= */

$logMessage = 'Projeto sincronizado com base "' . $baseSlug . '". Arquivos copiados/alterados: ' . $syncStats['copied'] . '.';

if (!empty($syncStats['failed'])) {
    $logMessage .= ' Falhas: ' . implode(', ', array_slice($syncStats['failed'], 0, 10));
}

$pdo->prepare("
    INSERT INTO project_logs (project_id, action, message)
    VALUES (:project_id, 'sync', :message)
")->execute([
    'project_id' => $projectId,
    'message' => $logMessage,
]);

/* =========================
   REDIRECT
========================= */

flash($syncStats['failed'] ? 'warning' : 'success', $syncStats['failed']
    ? 'A sincronização teve falhas. Consulte o histórico antes de continuar.'
    : 'Código sincronizado. Arquivos próprios e dados do projeto foram preservados.');
header("Location: /web/admin/projects/view.php?id={$projectId}");
exit;
