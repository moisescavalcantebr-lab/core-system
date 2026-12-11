CREATE TABLE IF NOT EXISTS lot_lab_virtual_decisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    target_contest INT UNSIGNED NOT NULL,
    reference_contest INT UNSIGNED NOT NULL,
    strategy_version INT UNSIGNED NOT NULL,
    decision_json JSON NOT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY lot_lab_decisions_contest (target_contest, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
