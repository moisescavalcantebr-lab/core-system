<?php
declare(strict_types=1);

// Loaded only by the temporary HTTP fixture, never by the application bootstrap.
$fixture = getenv('CORE_SECURITY_FIXTURE');
$source = getenv('CORE_SECURITY_SOURCE');
if (!$fixture || !$source || PHP_SAPI !== 'cli-server') exit(1);
define('ROOT_PATH', $fixture);
define('APP_PATH', $source . '/app');
define('PUBLIC_PATH', $fixture . '/web');
define('STORAGE_PATH', $fixture . '/storage');
define('PROJECTS_PATH', $fixture . '/projects');
define('BASES_PATH', $fixture . '/bases');
require_once APP_PATH . '/helpers/http.php';
require_once APP_PATH . '/helpers/csrf.php';
require_once APP_PATH . '/helpers/flash.php';
require_once APP_PATH . '/helpers/environment.php';
require_once APP_PATH . '/services/Media/MediaService.php';
require_once APP_PATH . '/services/Media/ImageService.php';
require_once APP_PATH . '/services/system/SettingsService.php';
$config = ['app' => ['environment' => 'local'], 'api_key' => 'fixture-key'];
$_SESSION = ['_csrf' => str_repeat('a', 64)];
if (isset($_SERVER['HTTP_X_TEST_ROLE'])) {
    $_SESSION['core_user'] = ['id' => 1, 'role' => $_SERVER['HTTP_X_TEST_ROLE']];
    $_SESSION['core_authenticated_at'] = time();
    $_SESSION['core_last_activity'] = time() - (int)($_SERVER['HTTP_X_TEST_IDLE'] ?? 0);
}

final class SecurityFixtureStatement extends PDOStatement
{
    private array $parameters = [];
    public function __construct(private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->parameters = $params ?? [];
        if (!preg_match('/^\s*(SELECT|SHOW)\b/i', $this->sql)) {
            file_put_contents(ROOT_PATH . '/mutations.log', $this->sql . "\n", FILE_APPEND);
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM projects')) return ['id' => 1, 'slug' => 'fixture', 'path' => '/projects/fixture', 'status' => 'active', 'name' => 'Fixture', 'owner_email' => 'owner@example.invalid'];
        if (str_contains($this->sql, 'SELECT password, avatar')) return ['password' => password_hash('fixture-password', PASSWORD_DEFAULT), 'avatar' => null];
        if (str_contains($this->sql, 'core_users')) return [
            'id' => 1, 'name' => 'Fixture', 'email' => 'fixture@example.invalid',
            'role' => $_SERVER['HTTP_X_TEST_DB_ROLE'] ?? $_SERVER['HTTP_X_TEST_ROLE'] ?? 'USER',
            'status' => (int)($_SERVER['HTTP_X_TEST_ACTIVE'] ?? 1), 'avatar' => null,
        ];
        return false;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if (str_contains($this->sql, 'core_media')) return $_SERVER['HTTP_X_TEST_FILE'] ?? false;
        if (str_contains($this->sql, 'core_settings')) return false;
        return false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
}
final class SecurityFixturePdo extends PDO
{
    private bool $transaction = false;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false { return new SecurityFixtureStatement($query); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false { return new SecurityFixtureStatement($query); }
    public function beginTransaction(): bool { $this->transaction = true; return true; }
    public function commit(): bool { $this->transaction = false; return true; }
    public function rollBack(): bool { $this->transaction = false; return true; }
    public function inTransaction(): bool { return $this->transaction; }
}
$pdo = new SecurityFixturePdo();
