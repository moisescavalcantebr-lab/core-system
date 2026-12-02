<?php
require __DIR__ . '/../../../app/bootstrap/bootstrap.php';
require APP_PATH . '/helpers/auth.php';
require_once APP_PATH . '/helpers/project_deletion.php';

requireAdmin();
csrf_verify();

$id = (int)($_POST['id'] ?? 0);

if (!$id) {
    die('ID inválido');
}

/* =========================
BUSCAR PROJETO
========================= */

$stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ?");
$stmt->execute([$id]);

$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project) {
    die('Projeto não encontrado.');
}

/* =========================
SEGURANÇA: só deletado
========================= */

if (empty($project['deletion_scheduled_at']) || strtotime((string)$project['deletion_scheduled_at']) > time()) {
    die('Projeto ainda não completou o prazo de exclusão.');
}

$projectPath = ROOT_PATH . '/' . ltrim($project['path'], '/');
$dbName = null;
$configPath = $projectPath . '/app/config/database.php';
// Validate the full tree before loading its configuration or removing anything.
if (is_dir($projectPath)) projectDeletionCheckPermissions($projectPath, ROOT_PATH . '/projects');

if (file_exists($configPath)) {
    try { $dbConf = ProjectDatabaseConfig::load($configPath,PROJECTS_PATH); }
    catch (Throwable $e) {
        flash('error','Configuração do banco exige revisão. Nenhuma exclusão foi iniciada.');
        redirect('/web/admin/projects/view.php?id='.$id);
    }
    $dbName = $dbConf['name'] ?? null;
}
if (!is_string($dbName) || !preg_match('/^project_[A-Za-z0-9_]+$/D', $dbName)
    || $dbName !== ProjectProvisioner::projectDatabaseName((string)$project['slug'])) {
    flash('error', 'Banco fora do padrão gerenciado. A exclusão precisa de revisão administrativa.');
    redirect('/web/admin/projects/view.php?id=' . $id);
}
$projectDatabases=ProjectDatabaseService::fromConfig($config);
$bridgeCredentials=is_file($projectPath.'/app/config/core_bridge.php')?CoreDatabaseRoles::privateConfig($projectPath.'/app/config/core_bridge.php'):null;

/* =========================
REMOVER ARQUIVOS
========================= */

if (is_dir($projectPath)) {

    function deleteFolder(string $dir): void {
        @chmod($dir, 0775);

        $files = array_diff(scandir($dir) ?: [], ['.', '..']);

        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;

            if (is_dir($path) && !is_link($path)) {
                deleteFolder($path);
                continue;
            }

            @chmod($path, 0664);

            if (!@unlink($path)) {
                throw new RuntimeException('Não foi possível remover o arquivo: ' . $path);
            }
        }

        @chmod($dir, 0775);

        if (!@rmdir($dir)) {
            throw new RuntimeException('Não foi possível remover a pasta: ' . $dir);
        }
    }

    try {
        projectDeletionCheckPermissions($projectPath, ROOT_PATH . '/projects');
        deleteFolder($projectPath);
    } catch (Throwable $e) {
        flash('error', 'Não foi possível remover os arquivos do projeto. Verifique permissões no servidor. Detalhe: ' . $e->getMessage());
        redirect('/web/admin/projects/view.php?id=' . $id);
    }
}

/* =========================
REMOVER BANCO (SE EXISTIR)
========================= */

try {

    if ($dbName) {
        $projectDatabases->remove($dbName,$dbConf??null,$bridgeCredentials);
    }

} catch (Throwable $e) {
    $pdo->prepare("INSERT INTO project_logs(project_id,action,message,level) VALUES(?,'deletion_failed','Arquivos removidos; banco e cadastro preservados para revisão.','error')")->execute([$id]);
    flash('error', 'A exclusão não foi concluída. O banco e o cadastro foram preservados para revisão.');
    redirect('/web/admin/projects/view.php?id=' . $id);
}

/* =========================
REMOVER DO CORE
========================= */

$pdo->prepare("DELETE FROM plan_refund_requests WHERE project_id = ?")->execute([$id]);
$pdo->prepare("DELETE FROM plan_upgrade_requests WHERE project_id = ?")->execute([$id]);
$pdo->prepare("DELETE FROM project_wallet_movements WHERE project_id = ?")->execute([$id]);
$pdo->prepare("DELETE FROM project_wallet_requests WHERE project_id = ?")->execute([$id]);
$pdo->prepare("DELETE FROM project_access_tokens WHERE project_id = ?")->execute([$id]);
$pdo->prepare("UPDATE project_logs SET project_id=NULL WHERE project_id = ?")->execute([$id]);
$pdo->prepare("INSERT INTO project_logs(project_id,action,message,level) VALUES(NULL,'project_deleted',?,'warning')")->execute(['Projeto removido: ' . $project['slug']]);
$pdo->prepare("DELETE FROM projects WHERE id = ?")->execute([$id]);

flash('success', 'Projeto removido completamente.');
redirect('/web/admin/projects/index.php');
