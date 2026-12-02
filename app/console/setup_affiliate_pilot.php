<?php
declare(strict_types=1);

// Local personal pilot only. Defaults to inspection; never sends e-mail.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$options = getopt('', ['owner-id:', 'apply', 'access-link']);
$root = dirname(__DIR__, 2);
$config = require $root . '/env/env.production.php';
require_once $root . '/app/helpers/environment.php';
if (!coreIsLaboratory() || !in_array($config['db']['host'] ?? '', ['db', 'localhost', '127.0.0.1'], true)
    || !in_array($config['project_db']['host'] ?? '', ['db', 'localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('Preparacao permitida somente no laboratorio com MySQL local.');
}
foreach (['ROOT_PATH'=>$root, 'BASES_PATH'=>$root.'/bases', 'PROJECTS_PATH'=>$root.'/projects', 'STORAGE_PATH'=>$root.'/storage'] as $key=>$value) define($key, $value);
require_once $root . '/app/helpers/base_manifest.php';
require_once $root . '/app/services/projects/ProjectProvisioner.php';
require_once $root . '/app/services/projects/templates/project_local_tokens.php';

$ownerId = filter_var($options['owner-id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if (!$ownerId) throw new InvalidArgumentException('Informe --owner-id com o administrador proprietario.');
function pilotPdo(array $db): PDO {
    return new PDO('mysql:host='.$db['host'].';dbname='.$db['name'].';charset=utf8mb4', $db['user'], $db['pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
}
function pilotAssert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$pdo = pilotPdo($config['db']);
$q = $pdo->prepare('SELECT id,name,email,role FROM core_users WHERE id=? AND status=1');
$q->execute([$ownerId]); $owner = $q->fetch(PDO::FETCH_ASSOC);
pilotAssert($owner && in_array($owner['role'], ['ADMIN','SUPER_ADMIN'], true) && (bool)filter_var($owner['email'], FILTER_VALIDATE_EMAIL), 'Proprietario administrativo invalido.');
$q = $pdo->query("SELECT id FROM bases WHERE slug='marketing' AND status=1");
$baseId = (int)$q->fetchColumn();
pilotAssert($baseId > 0, 'Base Marketing ativa nao encontrada.');
$slug = 'laboratorio-afiliados';
$path = PROJECTS_PATH.'/'.$slug;
$expectedDb = ProjectProvisioner::projectDatabaseName($slug);
pilotAssert($expectedDb !== $config['db']['name'], 'Banco do projeto deve ser distinto do Core.');
$lock = fopen(sys_get_temp_dir().'/core-affiliate-pilot.lock', 'c');
pilotAssert($lock !== false && flock($lock, LOCK_EX | LOCK_NB), 'Preparacao ja esta em execucao.');

$q = $pdo->prepare('SELECT * FROM projects WHERE slug=?'); $q->execute([$slug]);
$project = $q->fetch(PDO::FETCH_ASSOC);
if ($project) {
    pilotAssert((int)$project['base_id'] === $baseId && $project['owner_email'] === $owner['email'] && $project['status'] === 'active'
        && $project['path'] === '/projects/'.$slug, 'Projeto existente tem identidade diferente; nada foi alterado.');
} else {
    pilotAssert(!file_exists($path), 'Pasta existente sem projeto correspondente; nada foi alterado.');
    $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name=?'); $q->execute([$expectedDb]);
    pilotAssert((int)$q->fetchColumn() === 0, 'Banco existente sem projeto correspondente; nada foi alterado.');
    if (!array_key_exists('apply', $options)) {
        echo "READY: criar laboratorio-afiliados pela base Marketing; banco proprio; sem envio de e-mail. Use --apply.\n";
        exit;
    }
    $created = ProjectProvisioner::createFreeProject($pdo, [
        'name'=>'Laboratorio de Afiliados', 'slug'=>$slug,
        'owner_name'=>$owner['name'], 'owner_email'=>$owner['email'], 'base_id'=>$baseId,
    ]);
    $q = $pdo->prepare('SELECT * FROM projects WHERE id=?'); $q->execute([$created['project_id']]);
    $project = $q->fetch(PDO::FETCH_ASSOC);
    echo "CREATED: projeto pessoal local pela base Marketing.\n";
}

$db = ProjectDatabaseConfig::load($path.'/app/config/database.php',PROJECTS_PATH);
$manifest = json_decode((string)file_get_contents($path.'/project.json'), true, 512, JSON_THROW_ON_ERROR);
pilotAssert($db['name'] === $expectedDb && $db['host'] === $config['project_db']['host'], 'Configuracao do banco divergente.');
pilotAssert((int)$manifest['id'] === (int)$project['id'] && $manifest['slug'] === $slug && $manifest['owner_email'] === $owner['email'], 'Manifesto divergente.');
$projectPdo = pilotPdo($db);
foreach (['project_users','project_settings','landing_page_pages','landing_page_leads'] as $table) {
    $q = $projectPdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?'); $q->execute([$table]);
    pilotAssert((int)$q->fetchColumn() === 1, 'Tabela ausente: '.$table);
}
foreach (['landing_page','trafego'] as $module) pilotAssert(is_file($path.'/modules/'.$module.'/module.json'), 'Modulo ausente: '.$module);
pilotAssert(hash_file('sha256', $path.'/app/helpers/project_local_tokens.php') === hash_file('sha256', $root.'/app/services/projects/templates/project_local_tokens.php'), 'Helper de primeiro acesso divergente.');
$adminCount = (int)$projectPdo->query("SELECT COUNT(*) FROM project_users WHERE role='ADMIN'")->fetchColumn();
echo 'PASS: identidade, banco separado, tabelas, modulos e primeiro acesso. Administradores: '.$adminCount.".\n";
echo 'PROJECT: '.$slug.' | id='.(int)$project['id'].' | database='.$expectedDb."\n";

if (array_key_exists('access-link', $options)) {
    pilotAssert(array_key_exists('apply', $options), 'Emitir acesso exige --apply.');
    pilotAssert($adminCount === 0, 'Administrador ja existe; use o login normal.');
    $appUrl = rtrim((string)($config['app_url'] ?? ''), '/');
    pilotAssert(in_array(strtolower((string)parse_url($appUrl, PHP_URL_HOST)), ['localhost','127.0.0.1','::1','[::1]'], true), 'URL de acesso deve ser local.');
    $q = $pdo->prepare('SELECT token FROM project_access_tokens WHERE project_id=? AND email=? AND used=0 AND expires_at>NOW() ORDER BY id DESC LIMIT 1');
    $q->execute([$project['id'], $owner['email']]); $token = $q->fetchColumn();
    if (!$token) {
        $token = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO project_access_tokens(project_id,email,token,expires_at,used) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 24 HOUR),0)')->execute([$project['id'],$owner['email'],$token]);
    }
    (new ProjectLocalAccessTokens($pdo, (int)$project['id'], $slug, $expectedDb, 'marketing'))->validate($token);
    echo 'ACCESS: '.$appUrl.'/projects/'.$slug.'/web/create-password.php?token='.rawurlencode($token)."\n";
}
