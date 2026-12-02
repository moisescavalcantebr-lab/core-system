<?php
declare(strict_types=1);

final class CoreSchema
{
    public const TABLES = ['core_settings', 'core_users', 'bases', 'plans', 'plan_bases', 'plan_prices', 'base_plan_prices', 'base_module_prices', 'projects', 'plan_upgrade_requests', 'plan_refund_requests', 'project_wallet_requests', 'project_wallet_movements', 'project_logs', 'project_access_tokens', 'project_requests', 'leads', 'core_media', 'core_page_contents', 'blog_categories', 'blog_subcategories'];

    public static function requireTables(PDO $pdo, array $tables): void
    {
        foreach ($tables as $table) {
            if (!preg_match('/^[a-z][a-z0-9_]+$/D', $table)) throw new InvalidArgumentException('Tabela inválida.');
            try { $pdo->query('SELECT 1 FROM `' . $table . '` LIMIT 0'); }
            catch (PDOException $e) { throw new RuntimeException('Estrutura do Core pendente de atualização. Execute a manutenção pelo console.', 0, $e); }
        }
    }

    public static function tableStatus(PDO $pdo, array $tables = self::TABLES): array
    {
        $found = $pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
        return array_fill_keys(array_intersect($tables, $found), true) + array_fill_keys($tables, false);
    }
}
