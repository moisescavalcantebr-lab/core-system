<?php
declare(strict_types=1);

error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/bootstrap.php';
require APP_PATH . '/helpers/auth.php';
require APP_PATH . '/services/projects/ProjectInstaller.php';

requireAdmin();
csrf_verify();

/* =========================
   VALIDAR DADOS
========================= */

$id     = (int)($_POST['id'] ?? 0);
$dbName = is_string($_POST['db_name']??null)?trim($_POST['db_name']):'';

if (!$id || !$dbName) {
    die('Dados inválidos.');
}

/* =========================
   BUSCAR PROJETO + BASE
========================= */

$stmt = $pdo->prepare("
    SELECT p.*, b.slug AS base_slug
    FROM projects p
    LEFT JOIN bases b ON b.id = p.base_id
    WHERE p.id = :id
    LIMIT 1
");
$stmt->execute(['id' => $id]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project) {
    die('Projeto não encontrado.');
}

if (empty($project['base_slug'])) {
    die('Base do projeto não encontrada.');
}

/* =========================
   CONFIG DO CORE (ENV)
========================= */

$projectRoot=PROJECTS_PATH.'/'.$project['slug'];
if(!preg_match('/^[a-z0-9-]{3,60}$/D',(string)$project['slug'])||$dbName!==ProjectProvisioner::projectDatabaseName($project['slug'])||!preg_match('/^[a-z0-9-]+$/D',(string)$project['base_slug']))die('Projeto ou banco fora do padrão gerenciado.');
$createdAccount=false;$projectCredentials=null;
$databases=ProjectDatabaseService::fromConfig($config);

/* =========================
   TESTAR CONEXÃO
========================= */

try {

    if(is_file($projectRoot.'/app/config/database.php')){
        $databases->migrate($projectRoot,PROJECTS_PATH,$dbName);
        $projectCredentials=ProjectDatabaseConfig::load($projectRoot.'/app/config/database.php',PROJECTS_PATH);
    }else{
        $projectCredentials=$databases->createAccount($dbName);$createdAccount=true;
    }
    $projectPdo=ProjectDatabaseService::connect($projectCredentials);

} catch (Throwable $e) {
    if($createdAccount&&is_array($projectCredentials))$databases->discard($projectCredentials['user']);
    die('Erro ao conectar no banco. Verifique se o banco foi criado.');
}

/* =========================
   EXECUTAR SCHEMA DA BASE
========================= */

$schemaPath = BASES_PATH . '/' . $project['base_slug'] . '/app/database/schema.sql';

if (!file_exists($schemaPath)) {
    if($createdAccount)$databases->discard($projectCredentials['user']);
    die('Schema da base não encontrado.');
}

$schemaSql = file_get_contents($schemaPath);

try {
    $projectPdo->exec($schemaSql);
} catch (Throwable $e) {
    if($createdAccount)$databases->discard($projectCredentials['user']);
    die('Erro ao executar schema. Confira o provisionamento.');
}

/* =========================
   CRIAR database.php
========================= */

$configPath = PROJECTS_PATH . '/' . $project['slug'] . '/app/config/database.php';

if (!is_dir(dirname($configPath))) {
    mkdir(dirname($configPath), 0755, true);
}

ProjectDatabaseService::writeConfig($projectRoot,$projectCredentials);
if(!empty($config['database_roles']['enabled']))$databases->installBridge($projectRoot,$config['db']['name'],$dbName);

/* =========================
   GARANTIR ESTRUTURA DE PASTAS
========================= */

$projectRoot = PROJECTS_PATH . '/' . $project['slug'];

$directories = [
    $projectRoot . '/storage/uploads',
    $projectRoot . '/storage/uploads/images',
    $projectRoot . '/storage/uploads/avatars',
    $projectRoot . '/storage/uploads/temp'
];

foreach ($directories as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

/* =========================
   ATIVAR PROJETO (TRANSACIONAL)
========================= */

try {

    $pdo->beginTransaction();

    $pdo->prepare("
        UPDATE projects
        SET 
            status = 'active',
            billing_status = 'active',
            path = :path
        WHERE id = :id
    ")->execute([
        'path' => '/projects/' . $project['slug'],
        'id'   => $id
    ]);

    /* =========================
       SINCRONIZAR JSON
    ========================= */

    ProjectInstaller::syncFromDatabase($pdo, $id);

    /* =========================
       LOG
    ========================= */

    $pdo->prepare("
        INSERT INTO project_logs (project_id, action, message, level)
        VALUES (:project_id, 'installed', :message, 'info')
    ")->execute([
        'project_id' => $id,
        'message'    => "Projeto instalado com banco '{$dbName}'"
    ]);

    $pdo->commit();

} catch (Throwable $e) {

    $pdo->rollBack();
    die('Erro ao ativar projeto: ' . $e->getMessage());
}

header("Location: /web/admin/projects/view.php?id={$id}");
exit;
