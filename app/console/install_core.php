<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

set_exception_handler(static function (Throwable $exception): void {
    echo '[core-install-error] ' . get_class($exception) . ': ' . $exception->getMessage() . PHP_EOL;
    echo '[core-install-error] ' . $exception->getFile() . ':' . $exception->getLine() . PHP_EOL;
    exit(1);
});

register_shutdown_function(static function (): void {
    $error = error_get_last();
    if ($error === null) {
        return;
    }

    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
    if (!in_array((int)$error['type'], $fatalTypes, true)) {
        return;
    }

    echo '[core-install-fatal] ' . (string)$error['message'] . PHP_EOL;
    echo '[core-install-fatal] ' . (string)$error['file'] . ':' . (string)$error['line'] . PHP_EOL;
});

$rootCandidates = [
    '/var/www/html',
    dirname(__DIR__, 2),
];

$root = '';
foreach ($rootCandidates as $candidate) {
    if (is_file($candidate . '/app/database/schema.sql')) {
        $root = $candidate;
        break;
    }
}

if ($root === '') {
    $root = dirname(__DIR__, 2);
}

$schemaPath = $root . '/app/database/schema.sql';
$envPath = $root . '/env/env.production.php';

function installCoreLog(string $message): void
{
    echo '[core-install] ' . $message . PHP_EOL;
}

function installCorePdo(?string $database = null): PDO
{
    global $root, $envPath;
    $credentials = ['host'=>'db','user'=>'root','pass'=>'root']; // Fresh Docker bootstrap only.
    if (is_file($envPath)) {
        $existing = require $envPath;
        require_once $root . '/app/services/system/CoreDatabaseRoles.php';
        $credentials = CoreDatabaseRoles::maintenance($existing);
    }
    $dsn = 'mysql:host=' . $credentials['host'] . ';charset=utf8mb4';
    if ($database !== null && $database !== '') {
        $dsn = 'mysql:host=' . $credentials['host'] . ';dbname=' . $database . ';charset=utf8mb4';
    }

    return new PDO($dsn, $credentials['user'], $credentials['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

if (!is_file($schemaPath)) {
    fwrite(STDERR, "Schema nao encontrado: {$schemaPath}" . PHP_EOL);
    exit(1);
}

$serverPdo = installCorePdo();
installCoreLog('conexao administrativa mysql OK');
$serverPdo->exec('CREATE DATABASE IF NOT EXISTS core CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
installCoreLog('banco core pronto');

$corePdo = installCorePdo('core');
installCoreLog('conexao core OK');
$schema = file_get_contents($schemaPath);
if ($schema === false || trim($schema) === '') {
    fwrite(STDERR, "Schema vazio ou ilegivel: {$schemaPath}" . PHP_EOL);
    exit(1);
}

$corePdo->exec($schema);
installCoreLog('schema core importado');
require_once $root . '/app/services/system/CoreSchemaMigration.php';
(new CoreSchemaMigration($corePdo, $root))->migrate(true);
installCoreLog('migracoes do Core aplicadas');

$settingsTable = $corePdo->query("SHOW TABLES LIKE 'core_settings'")->fetchColumn();
if ($settingsTable !== 'core_settings') {
    fwrite(STDERR, 'Tabela core_settings nao foi criada.' . PHP_EOL);
    exit(1);
}

if (!is_dir(dirname($envPath))) {
    mkdir(dirname($envPath), 0775, true);
}

$config = [
    'app_name' => 'MEU PROJETO WEB',
    'app_url' => 'https://meuprojetoweb.com',
    'app' => [
        'environment' => 'production',
        'laboratory_enabled' => false,
        'allow_laboratory_in_production' => false,
    ],
    'db' => [
        'host' => 'db',
        'name' => 'core',
        'user' => 'root',
        'pass' => 'root',
        'charset' => 'utf8mb4',
    ],
    'project_db' => [
        'host' => 'db',
        'charset' => 'utf8mb4',
    ],
    'mail' => [
        'provider' => 'smtp',
        'host' => 'smtppro.zoho.com',
        'port' => 465,
        'encryption' => 'ssl',
        'username' => '',
        'password' => '',
        'from' => 'Meu Projeto <no-reply@meuprojetoweb.com>',
        'reply_to' => '',
        'timeout' => 15,
    ],
    'api_key' => 'core_server_local',
];

if (is_file($envPath)) {
    $existingConfig = require $envPath;
    if (is_array($existingConfig)) {
        $config = array_replace_recursive($config, $existingConfig);
    }
}

$currentApiKey = trim((string)($config['api_key'] ?? ''));
if ($currentApiKey === '' || $currentApiKey === 'core_server_local' || str_contains($currentApiKey, 'TROQUE_')) {
    $config['api_key'] = 'core_' . bin2hex(random_bytes(24));
}

// Preserve configured connections. Never recreate, unlock or grant wildcard
// privileges to the obsolete shared project account during installation.
if (!isset($config['project_provisioner']) && is_string(getenv('CORE_PROVISIONER_USER')) && getenv('CORE_PROVISIONER_USER') !== '') {
    $config['project_provisioner'] = [
        'host' => $config['project_db']['host'],
        'user' => getenv('CORE_PROVISIONER_USER'),
        'pass' => getenv('CORE_PROVISIONER_PASSWORD') ?: '',
        'account_host' => '%',
    ];
}
if (($config['project_provisioner']['user'] ?? '') === '' && empty($config['project_provisioner']['credentials_file'])) {
    installCoreLog('configure o provisionador explicito antes de criar projetos');
}

$envContents = "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($config, true) . ";\n";
if (file_put_contents($envPath, $envContents) === false) {
    fwrite(STDERR, "Nao foi possivel gravar env: {$envPath}" . PHP_EOL);
    exit(1);
}

installCoreLog('env.production.php pronto');

$pdo = installCorePdo('core');
$database = $pdo->query('SELECT DATABASE()')->fetchColumn();
installCoreLog('PDO OK ' . (string)$database);
