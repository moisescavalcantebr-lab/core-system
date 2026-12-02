CREATE TABLE IF NOT EXISTS core_agent_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    paused TINYINT(1) NOT NULL DEFAULT 1,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO core_agent_settings(id,paused,revision,updated_at) VALUES(1,1,1,UTC_TIMESTAMP());

CREATE TABLE IF NOT EXISTS core_agents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    description TEXT NOT NULL,
    provider VARCHAR(64) NOT NULL DEFAULT '',
    model VARCHAR(120) NOT NULL DEFAULT '',
    status ENUM('draft','paused','archived') NOT NULL DEFAULT 'draft',
    scope ENUM('core') NOT NULL DEFAULT 'core',
    capabilities_json LONGTEXT NOT NULL,
    max_seconds INT UNSIGNED NOT NULL DEFAULT 60,
    max_tool_calls INT UNSIGNED NOT NULL DEFAULT 0,
    max_cost_cents INT UNSIGNED NOT NULL DEFAULT 0,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    created_by_user_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_agent_status(status),
    CONSTRAINT chk_agent_capabilities CHECK(JSON_VALID(capabilities_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_agent_runs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    agent_id INT UNSIGNED NOT NULL,
    requested_by_user_id INT UNSIGNED NOT NULL,
    correlation_id CHAR(32) NOT NULL,
    status ENUM('queued','running','cancel_requested','cancelled','succeeded','failed') NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    cost_cents INT UNSIGNED NOT NULL DEFAULT 0,
    tool_calls INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    UNIQUE KEY uniq_agent_run_correlation(correlation_id),
    KEY idx_agent_run_status(status,id),
    CONSTRAINT fk_agent_run_profile FOREIGN KEY(agent_id) REFERENCES core_agents(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_agent_audit_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    agent_id INT UNSIGNED NULL,
    run_id BIGINT UNSIGNED NULL,
    actor_user_id INT UNSIGNED NOT NULL,
    action VARCHAR(64) NOT NULL,
    correlation_id CHAR(32) NOT NULL,
    details_json LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_agent_audit_created(id),
    KEY idx_agent_audit_profile(agent_id,id),
    CONSTRAINT chk_agent_audit_details CHECK(JSON_VALID(details_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
