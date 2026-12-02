CREATE TABLE IF NOT EXISTS match_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    season VARCHAR(80) NULL,
    category VARCHAR(80) NULL,
    status ENUM('draft','active','finished','canceled') DEFAULT 'active',
    starts_at DATETIME NULL,
    ends_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX(status),
    INDEX(category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS matches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    competition_id INT NULL,
    event_id INT NULL,
    title VARCHAR(150) NULL,
    participant_a VARCHAR(150) NOT NULL,
    participant_b VARCHAR(150) NULL,
    score_a INT NULL,
    score_b INT NULL,
    yellow_cards_a INT NOT NULL DEFAULT 0,
    yellow_cards_b INT NOT NULL DEFAULT 0,
    red_cards_a INT NOT NULL DEFAULT 0,
    red_cards_b INT NOT NULL DEFAULT 0,
    match_date DATETIME NULL,
    venue VARCHAR(150) NULL,
    round_name VARCHAR(80) NULL,
    status ENUM('scheduled','live','review','finished','canceled') DEFAULT 'scheduled',
    lineup_confirmed_only TINYINT UNSIGNED NULL DEFAULT NULL,
    lineup_mode enum('team_roster','arrival_order','automatic') NOT NULL DEFAULT 'team_roster',
    match_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    field_type_snapshot VARCHAR(40) NULL,
    field_slots_snapshot_json TEXT NULL,
    lineup_snapshot_at DATETIME NULL,
    preparation_state ENUM('none','draft','confirmed') NOT NULL DEFAULT 'none',
    live_revision INT UNSIGNED NOT NULL DEFAULT 0,
    closed_at DATETIME NULL,
    started_at DATETIME NULL,
    review_source VARCHAR(32) NULL,
    cancellation_reason TEXT NULL,
    canceled_at DATETIME NULL,
    canceled_by_user_id INT NULL,
    reviewed_at DATETIME NULL,
    reviewed_by_user_id INT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX(event_id),
    INDEX(competition_id),
    INDEX(status),
    INDEX(match_date),
    CONSTRAINT fk_matches_event
        FOREIGN KEY (event_id)
        REFERENCES match_events(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_confirmations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    match_id INT NOT NULL,
    player_id INT NOT NULL,
    status ENUM('confirmed','declined') NOT NULL DEFAULT 'confirmed',
    notes TEXT NULL,
    confirmed_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_match_player_confirmation (match_id, player_id),
    INDEX(match_id),
    INDEX(player_id),
    INDEX(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_confirmation_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    match_id INT NOT NULL,
    player_id INT NOT NULL,
    status ENUM('confirmed','declined') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(match_id),
    INDEX(player_id),
    INDEX(status),
    INDEX(created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_lineup (
    id INT AUTO_INCREMENT PRIMARY KEY,
    match_id INT NOT NULL,
    player_id INT NOT NULL,
    status ENUM('starter','reserve') NOT NULL DEFAULT 'reserve',
    lineup_team ENUM('team_1','team_2') NULL,
    slot_group VARCHAR(40) NULL,
    slot_index INT NULL,
    override_position_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_match_player_lineup (match_id, player_id),
    INDEX(match_id),
    INDEX(player_id),
        INDEX(status),
    INDEX(lineup_team),
    INDEX(slot_group),
    INDEX(override_position_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    match_id INT NOT NULL,
    player_id INT NOT NULL,
    status ENUM('present','excused_absence','no_response','confirmed_absent','justified_absent') NOT NULL DEFAULT 'no_response',
    points DECIMAL(4,1) NOT NULL DEFAULT 0.0,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_match_player_attendance (match_id, player_id),
    INDEX(match_id),
    INDEX(player_id),
    INDEX(status),
    INDEX(points)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_agenda_mutex(id TINYINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB;
INSERT IGNORE INTO match_agenda_mutex(id) VALUES(1);

-- Shared event ledger, compatible with the legacy placar_ao_vivo addon.
CREATE TABLE IF NOT EXISTS live_match_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    match_id INT NOT NULL,
    player_id INT NOT NULL,
    event_type ENUM('goal','yellow_card','red_card') NOT NULL DEFAULT 'goal',
    team_key ENUM('team_1','team_2') NOT NULL DEFAULT 'team_1',
    event_minute INT NULL,
    notes TEXT NULL,
    created_by_user_id INT NULL,
    revoked_at DATETIME NULL,
    revoked_by_user_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_live_match_events_match (match_id),
    INDEX idx_live_match_events_player (player_id),
    INDEX idx_live_match_events_type (event_type),
    INDEX idx_live_match_events_team (team_key),
    INDEX idx_live_match_events_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_lifecycle_logs(id INT AUTO_INCREMENT PRIMARY KEY,match_id INT NOT NULL,action VARCHAR(32) NOT NULL,actor_user_id INT NULL,details TEXT NULL,created_at DATETIME NOT NULL,INDEX(match_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_availability_settings (
 match_id INT NOT NULL PRIMARY KEY,
 is_open TINYINT(1) NOT NULL DEFAULT 0,
 deadline DATETIME NULL,
 updated_by_user_id INT NOT NULL,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_availability_match FOREIGN KEY(match_id) REFERENCES matches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS match_availability_responses (
 match_id INT NOT NULL,
 player_id INT NOT NULL,
 status ENUM('confirmed','declined') NOT NULL,
 source ENUM('player','admin') NOT NULL,
 actor_user_id INT NOT NULL,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(match_id,player_id),
 CONSTRAINT fk_response_match FOREIGN KEY(match_id) REFERENCES matches(id) ON DELETE CASCADE,
 CONSTRAINT fk_response_player FOREIGN KEY(player_id) REFERENCES players(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
