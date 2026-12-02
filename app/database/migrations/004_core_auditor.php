<?php
declare(strict_types=1);
return static function (PDO $pdo): void {
    $column = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='core_agents' AND column_name='profile_key'")->fetchColumn();
    if (!(int)$column) $pdo->exec('ALTER TABLE core_agents ADD profile_key VARCHAR(64) NULL, ADD UNIQUE KEY uniq_agent_profile_key(profile_key)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS core_agent_run_reports (
        run_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        mode ENUM('local','openai') NOT NULL,
        evidence_json LONGTEXT NOT NULL,
        analysis_text MEDIUMTEXT NOT NULL,
        input_tokens INT UNSIGNED NOT NULL DEFAULT 0,
        output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
        error_code VARCHAR(40) NULL,
        CONSTRAINT fk_agent_report_run FOREIGN KEY(run_id) REFERENCES core_agent_runs(id),
        CONSTRAINT chk_agent_report_evidence CHECK(JSON_VALID(evidence_json))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
