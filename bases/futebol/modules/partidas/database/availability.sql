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
