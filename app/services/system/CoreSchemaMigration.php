<?php
declare(strict_types=1);

/** No application bootstrap is loaded and no migration runs during HTTP requests. */
final class CoreSchemaMigration
{
    public function __construct(private PDO $pdo, private string $root) {}

    private function files(): array
    {
        return [
            '001_runtime_upgrade' => $this->root . '/app/database/migrations/001_runtime_upgrade.php',
            '002_content_schema' => $this->root . '/app/database/migrations/002_content_schema.php',
            '003_agents_foundation' => $this->root . '/app/database/agents_001_foundation.sql',
            '004_core_auditor' => $this->root . '/app/database/migrations/004_core_auditor.php',
            '005_project_credentials' => $this->root . '/app/database/migrations/005_project_credentials.php',
            '006_core_runtime_roles' => $this->root . '/app/database/migrations/006_core_runtime_roles.php',
            '007_base_lifecycle' => $this->root . '/app/database/migrations/007_base_lifecycle.php',
        ];
    }

    public function status(): array
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='core_schema_versions'");
        $stmt->execute();
        $stored = (int)$stmt->fetchColumn() ? $this->pdo->query('SELECT version, checksum FROM core_schema_versions')->fetchAll(PDO::FETCH_KEY_PAIR) : [];
        $status = [];
        foreach ($this->files() as $version => $file) {
            $checksum = hash_file('sha256', $file);
            if ($checksum === false) throw new RuntimeException('Arquivo de migração indisponível.');
            if (isset($stored[$version]) && !hash_equals($stored[$version], $checksum)) throw new RuntimeException('Checksum divergente na migração ' . $version . '.');
            if (isset($stored[$version])) $this->verify($version);
            $status[$version] = isset($stored[$version]) ? 'applied' : 'pending';
        }
        return $status;
    }

    private function verify(string $version): void
    {
        require_once __DIR__ . '/CoreSchema.php';
        if ($version === '001_runtime_upgrade') {
            $this->pdo->query('SELECT deletion_requested_at,deletion_scheduled_at,deletion_canceled_at,deleted_at,plan_price_id FROM projects LIMIT 0');
            $this->pdo->query('SELECT continue_token,continue_expires_at FROM leads LIMIT 0');
        } elseif ($version === '002_content_schema') {
            require_once $this->root . '/app/services/ContentStudioService.php';
            require_once $this->root . '/app/services/TrafficRequestService.php';
            ContentStudioService::ensureSchema($this->pdo);
            TrafficRequestService::ensureSchema($this->pdo);
            $this->pdo->query('SELECT guidance_question,conversation_open FROM content_studio_traffic_requests LIMIT 0');
        } elseif ($version === '003_agents_foundation') {
            CoreSchema::requireTables($this->pdo, ['core_agent_settings','core_agents','core_agent_runs','core_agent_audit_events']);
            if (!$this->pdo->query('SELECT id FROM core_agent_settings WHERE id=1')->fetchColumn()) throw new RuntimeException('Configuração da Central ausente.');
        } elseif ($version === '004_core_auditor') {
            $this->pdo->query('SELECT profile_key FROM core_agents LIMIT 0');
            CoreSchema::requireTables($this->pdo, ['core_agent_run_reports']);
        } elseif ($version === '005_project_credentials') {
            $this->pdo->query('SELECT project_id,token_hash,revoked FROM core_project_api_credentials LIMIT 0');
        } elseif ($version === '006_core_runtime_roles') {
            $this->pdo->query('SELECT settings_json FROM base_module_prices LIMIT 0');
            CoreSchema::requireTables($this->pdo,['project_data_owners','project_data_bindings']);
        } elseif ($version === '007_base_lifecycle') {
            $this->pdo->query('SELECT base_uid,preparation_status,publication_status,server_status FROM bases LIMIT 0');
            CoreSchema::requireTables($this->pdo,['core_base_publications','core_base_lifecycle_events']);
        }
    }

    public function migrate(bool $apply = false): array
    {
        if (!$apply) return $this->status();
        require_once __DIR__ . '/CoreSchema.php';
        CoreSchema::requireTables($this->pdo, ['core_users', 'projects', 'plans', 'bases', 'leads', 'core_page_contents']);
        $lock = 'core_migration:' . substr(hash('sha256', (string)$this->pdo->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
        $stmt = $this->pdo->prepare('SELECT GET_LOCK(?, 5)'); $stmt->execute([$lock]);
        if ((int)$stmt->fetchColumn() !== 1) throw new RuntimeException('Outra manutenção está em execução.');
        try {
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS core_schema_versions (version VARCHAR(80) PRIMARY KEY, checksum CHAR(64) NOT NULL, applied_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            foreach ($this->status() as $version => $state) {
                if ($state === 'applied') continue;
                $file = $this->files()[$version];
                if (str_ends_with($file, '.php')) {
                    $migration = require $file;
                    $migration($this->pdo);
                } else {
                    foreach (explode(';', (string)file_get_contents($file)) as $sql) if (trim($sql) !== '') $this->pdo->exec($sql);
                }
                $stmt = $this->pdo->prepare('INSERT INTO core_schema_versions(version,checksum,applied_at) VALUES(?,?,UTC_TIMESTAMP())');
                $stmt->execute([$version, hash_file('sha256', $file)]);
            }
            return $this->status();
        } finally {
            $stmt = $this->pdo->prepare('SELECT RELEASE_LOCK(?)'); $stmt->execute([$lock]);
        }
    }
}
