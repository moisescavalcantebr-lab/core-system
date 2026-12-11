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
