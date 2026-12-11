CREATE TABLE IF NOT EXISTS lot_official_results (
    contest_number INT UNSIGNED PRIMARY KEY,
    drawn_on DATE NOT NULL,
    drawn_numbers CHAR(44) NOT NULL,
    source_url VARCHAR(255) NOT NULL,
    imported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_stat_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference_contest INT UNSIGNED NOT NULL,
    engine_version SMALLINT UNSIGNED NOT NULL,
    history_hash CHAR(64) NOT NULL,
    processed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_snapshot (reference_contest, engine_version, history_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_stat_values (
    run_id BIGINT UNSIGNED NOT NULL,
    window_size SMALLINT UNSIGNED NOT NULL,
    metric VARCHAR(16) NOT NULL,
    metric_value SMALLINT UNSIGNED NOT NULL,
    occurrences INT UNSIGNED NOT NULL,
    denominator INT UNSIGNED NOT NULL,
    observed_pct DECIMAL(13,9) NULL,
    theoretical_pct DECIMAL(13,9) NOT NULL,
    difference_pp DECIMAL(13,9) NULL,
    PRIMARY KEY (run_id, window_size, metric, metric_value),
    FOREIGN KEY (run_id) REFERENCES lot_lab_stat_runs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_backtest_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    snapshot_hash CHAR(64) NOT NULL UNIQUE,
    configuration JSON NOT NULL,
    summary JSON NOT NULL,
    processed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_backtest_games (
    run_id BIGINT UNSIGNED NOT NULL,
    target_contest INT UNSIGNED NOT NULL,
    strategy ENUM('indicadores','aleatorio','perfil_unico','variados_limite') NOT NULL,
    ticket_number SMALLINT UNSIGNED NOT NULL,
    numbers CHAR(44) NOT NULL,
    hits TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (run_id, target_contest, strategy, ticket_number),
    FOREIGN KEY (run_id) REFERENCES lot_lab_backtest_runs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_virtual_batches (
    target_contest INT UNSIGNED PRIMARY KEY,
    reference_contest INT UNSIGNED NOT NULL,
    draw_cutoff_utc DATETIME NOT NULL,
    configuration JSON NOT NULL,
    generated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_virtual_games (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    target_contest INT UNSIGNED NOT NULL,
    strategy ENUM('indicadores','aleatorio','manual') NOT NULL,
    ticket_number SMALLINT UNSIGNED NOT NULL,
    numbers CHAR(44) NOT NULL,
    metrics JSON NOT NULL,
    UNIQUE KEY unique_contest_numbers (target_contest, numbers),
    UNIQUE KEY unique_ticket (target_contest, strategy, ticket_number),
    FOREIGN KEY (target_contest) REFERENCES lot_lab_virtual_batches(target_contest)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_virtual_checks (
    game_id BIGINT UNSIGNED NOT NULL,
    result_numbers CHAR(44) NOT NULL,
    hits TINYINT UNSIGNED NOT NULL,
    checked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (game_id, result_numbers),
    FOREIGN KEY (game_id) REFERENCES lot_lab_virtual_games(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_cycle_preparations (
    target_contest INT UNSIGNED PRIMARY KEY,
    analysis_id BIGINT UNSIGNED NOT NULL,
    prepared_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (analysis_id) REFERENCES lot_lab_stat_runs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_ticket_orders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    draw_id INT UNSIGNED NOT NULL,
    virtual_game_id BIGINT UNSIGNED NOT NULL,
    member_id INT NOT NULL,
    user_id INT NOT NULL,
    group_number TINYINT UNSIGNED NOT NULL,
    amount_cents INT UNSIGNED NOT NULL,
    status ENUM('pending','confirmed','canceled') NOT NULL DEFAULT 'pending',
    active_game_id BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status='canceled', NULL, virtual_game_id)) STORED,
    quota_number TINYINT UNSIGNED NULL,
    active_quota_number TINYINT UNSIGNED GENERATED ALWAYS AS (IF(status='canceled', NULL, quota_number)) STORED,
    active_user_id INT GENERATED ALWAYS AS (IF(status='canceled' OR quota_number IS NOT NULL, NULL, user_id)) STORED,
    debit_entry_id INT NULL,
    purchase_entry_id INT NULL,
    group_game_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    confirmed_at DATETIME NULL,
    UNIQUE KEY lot_lab_order_virtual (active_game_id),
    UNIQUE KEY lot_lab_order_member (draw_id, active_user_id),
    UNIQUE KEY lot_lab_order_quota (draw_id, active_quota_number),
    INDEX lot_lab_order_reservation (user_id, status),
    FOREIGN KEY (draw_id) REFERENCES lot_group_draws(id),
    FOREIGN KEY (virtual_game_id) REFERENCES lot_lab_virtual_games(id),
    FOREIGN KEY (debit_entry_id) REFERENCES finance_entries(id),
    FOREIGN KEY (purchase_entry_id) REFERENCES finance_entries(id),
    FOREIGN KEY (group_game_id) REFERENCES lot_group_games(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_balance_notices (
    draw_id INT UNSIGNED NOT NULL,
    user_id INT NOT NULL,
    needed_cents INT UNSIGNED NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (draw_id, user_id),
    INDEX lot_lab_notice_user (user_id),
    FOREIGN KEY (draw_id) REFERENCES lot_group_draws(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_evolution_states (
    catalog_version INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    last_contest INT UNSIGNED NOT NULL,
    history_hash CHAR(64) NOT NULL,
    state_json JSON NOT NULL,
    PRIMARY KEY (catalog_version, revision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_evolution_events (
    catalog_version INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    contest_number INT UNSIGNED NOT NULL,
    events_json JSON NOT NULL,
    PRIMARY KEY (catalog_version, revision, contest_number),
    FOREIGN KEY (catalog_version, revision) REFERENCES lot_lab_evolution_states(catalog_version, revision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


CREATE TABLE IF NOT EXISTS lot_lab_virtual_decisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    target_contest INT UNSIGNED NOT NULL,
    reference_contest INT UNSIGNED NOT NULL,
    strategy_version INT UNSIGNED NOT NULL,
    decision_json JSON NOT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY lot_lab_decisions_contest (target_contest, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
