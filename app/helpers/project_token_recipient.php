<?php
declare(strict_types=1);
require_once __DIR__.'/../services/system/ProjectDatabaseConfig.php';

/** A shared API key cannot authorize creating a new administrator at an arbitrary address. */
function coreProjectTokenRecipient(array $project, string $email, string $purpose, string $projectsRoot, ?Closure $connect = null): bool
{
    $slug = $project['slug'] ?? '';
    if (!is_string($slug) || !preg_match('/^[a-z0-9-]{3,150}$/D', $slug)
        || ($project['path'] ?? '') !== '/projects/' . $slug || ($project['status'] ?? '') !== 'active'
        || !in_array($purpose, ['access', 'reset'], true)) return false;
    $owner = strtolower(trim((string)($project['owner_email'] ?? '')));
    if ($owner !== '' && strtolower($email) === $owner) return true;
    if ($purpose === 'access') return false;
    $root = realpath($projectsRoot);
    $directory = realpath($projectsRoot . '/' . $slug);
    $file = $directory ? realpath($directory . '/app/config/database.php') : false;
    if (!$root || !$directory || !$file || is_link($projectsRoot . '/' . $slug)
        || !str_starts_with($directory, $root . DIRECTORY_SEPARATOR)
        || !str_starts_with($file, $directory . DIRECTORY_SEPARATOR)) return false;
    $database = ProjectDatabaseConfig::load($directory.'/app/config/database.php',$root);
    if (!is_array($database) || !isset($database['host'], $database['name'], $database['user'], $database['pass'])
        || !preg_match('/^[a-zA-Z0-9_]+$/D', (string)$database['name'])) return false;
    $pdo = $connect ? $connect($database) : new PDO(
        'mysql:host=' . $database['host'] . ';dbname=' . $database['name'] . ';charset=utf8mb4',
        $database['user'], $database['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $stmt = $pdo->prepare("SELECT id FROM project_users WHERE email = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$email]);
    return $stmt->fetchColumn() !== false;
}
