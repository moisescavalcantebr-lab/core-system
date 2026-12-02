CREATE TABLE IF NOT EXISTS finance_team_activity_archives (
 target_kind ENUM('charge','batch','entry') NOT NULL,
 target_id BIGINT UNSIGNED NOT NULL,
 original_match_id INT NOT NULL,
 original_competition_id INT NULL,
 match_label VARCHAR(500) NOT NULL,
 competition_name VARCHAR(150) NULL,
 match_status VARCHAR(20) NOT NULL,
 deleted_by_user_id INT NOT NULL,
 deleted_at DATETIME NOT NULL,
 PRIMARY KEY(target_kind,target_id,original_match_id),
 INDEX(original_match_id),INDEX(original_competition_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
