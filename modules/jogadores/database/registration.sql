-- Public player registration: pending requests never create an active account.
CREATE TABLE IF NOT EXISTS player_registration_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    nickname VARCHAR(14) NULL,
    whatsapp VARCHAR(30) NOT NULL,
    username VARCHAR(30) NOT NULL,
    password_hash VARCHAR(255) NULL,
    birth_date DATE NULL,
    preferred_position VARCHAR(20) NULL,
    dominant_foot ENUM('right','left','both') NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    pending_username VARCHAR(30) NULL,
    submission_key CHAR(64) NOT NULL,
    invited_player_id INT NULL,
    invitation_id BIGINT UNSIGNED NULL,
    player_id INT NULL,
    reviewed_by INT NULL,
    review_reason VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    UNIQUE KEY unique_pending_registration_username(pending_username),
    UNIQUE KEY unique_registration_submission(submission_key),
    INDEX(status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS player_registration_invitations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL,
    created_by INT NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    revoked_at DATETIME NULL,
    request_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_registration_invitation_token(token_hash),
    INDEX(player_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- End public player registration.
