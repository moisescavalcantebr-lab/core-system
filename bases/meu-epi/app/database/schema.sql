-- =====================================================
-- USERS
-- =====================================================

CREATE TABLE IF NOT EXISTS project_users (
    id INT AUTO_INCREMENT PRIMARY KEY,

    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    username VARCHAR(80) NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    must_change_password TINYINT(1) DEFAULT 0,

    role VARCHAR(50) DEFAULT 'CLIENT',
    status ENUM('active','inactive','blocked') DEFAULT 'active',

    avatar VARCHAR(255) NULL,
    bio TEXT NULL,

    last_login_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,

    INDEX(role),
    INDEX(status)
) ENGINE=InnoDB;
-- =====================================================
-- PASSWORD RESET
-- =====================================================

CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used TINYINT(1) DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
-- =====================================================
-- SETTINGS (EVOLUÍDA)
-- =====================================================

CREATE TABLE IF NOT EXISTS project_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value LONGTEXT NULL,
    setting_group VARCHAR(50) DEFAULT 'general',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX(setting_group)
) ENGINE=InnoDB;

INSERT INTO project_settings (setting_key, setting_value, setting_group)
VALUES ('site_name', 'Meu Projeto', 'general')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

INSERT INTO project_settings (setting_key, setting_value, setting_group)
VALUES 
('logo', '', 'branding'),
('favicon', '', 'branding')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

-- =====================================================
-- LOGS
-- =====================================================

CREATE TABLE IF NOT EXISTS activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(255) NOT NULL,
    description TEXT NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);


-- =====================================================


-- =====================================================
-- MODULE: almoxarifado
-- =====================================================
CREATE TABLE IF NOT EXISTS epi_products (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(150) NOT NULL,
 description TEXT NOT NULL,
 is_active TINYINT NOT NULL DEFAULT 1,
 seed_key VARCHAR(40) NULL UNIQUE,
 photo MEDIUMBLOB NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS epi_product_sizes (
 product_id INT UNSIGNED NOT NULL,
 size_label VARCHAR(30) NOT NULL,
 display_order SMALLINT NOT NULL DEFAULT 0,
 PRIMARY KEY(product_id,size_label)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS epi_request_sizes (
 request_id INT UNSIGNED PRIMARY KEY,
 size_label VARCHAR(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS epi_requests (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 product_id INT UNSIGNED NOT NULL,
 user_id INT NOT NULL,
 employee_name VARCHAR(150) NOT NULL,
 product_name VARCHAR(150) NOT NULL,
 quantity TINYINT NOT NULL DEFAULT 1,
 reason VARCHAR(1000) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'requested',
 open_slot TINYINT NULL DEFAULT 1,
 old_returned TINYINT NULL,
 return_reason VARCHAR(1000) NULL,
 delivery_photo MEDIUMBLOB NULL,
 delivered_by_user_id INT NULL,
 delivered_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 UNIQUE KEY epi_one_open(user_id,product_id,open_slot),
 INDEX epi_status(status,created_at),
 CHECK(quantity=1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS epi_request_events (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 request_id INT UNSIGNED NOT NULL,
 actor_user_id INT NOT NULL,
 actor_name VARCHAR(150) NOT NULL,
 status VARCHAR(20) NOT NULL,
 note VARCHAR(1000) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX epi_event_request(request_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO epi_products(name,description,seed_key) VALUES('EPI de teste','Edite o nome, a descrição e a foto antes de iniciar o teste com funcionários.','initial-epi') ON DUPLICATE KEY UPDATE seed_key=seed_key;
CREATE TABLE IF NOT EXISTS epi_request_photos (
 request_id INT UNSIGNED PRIMARY KEY,
 photo MEDIUMBLOB NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS epi_orders (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 employee_name VARCHAR(150) NOT NULL,
 employee_registration VARCHAR(40) NULL,
 legacy_request_id INT UNSIGNED NULL UNIQUE,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX epi_order_owner(user_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS epi_order_items (
 request_id INT UNSIGNED PRIMARY KEY,
 order_id INT UNSIGNED NOT NULL,
 INDEX epi_order_items_order(order_id),
 CONSTRAINT epi_order_item_request FOREIGN KEY(request_id) REFERENCES epi_requests(id) ON DELETE CASCADE,
 CONSTRAINT epi_order_item_order FOREIGN KEY(order_id) REFERENCES epi_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO epi_orders(user_id,employee_name,created_at,legacy_request_id)
 SELECT r.user_id,r.employee_name,r.created_at,r.id FROM epi_requests r
 LEFT JOIN epi_order_items i ON i.request_id=r.id WHERE i.request_id IS NULL
 ON DUPLICATE KEY UPDATE legacy_request_id=VALUES(legacy_request_id);
INSERT IGNORE INTO epi_order_items(request_id,order_id)
 SELECT r.id,o.id FROM epi_requests r JOIN epi_orders o ON o.legacy_request_id=r.id;


-- =====================================================
-- MODULE: participantes
-- =====================================================
CREATE TABLE IF NOT EXISTS participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    name VARCHAR(150) NOT NULL,
    nickname VARCHAR(30) NULL,
    whatsapp VARCHAR(30) NULL,
    birth_date DATE NULL,
    status ENUM('active','inactive','pending') DEFAULT 'active',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_participant_user (user_id),
    INDEX(status),
    INDEX(name),
    INDEX(whatsapp)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS participant_identifiers (
 participant_id INT PRIMARY KEY,
 registration_number VARCHAR(40) NOT NULL,
 UNIQUE KEY participant_registration_number(registration_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO project_settings (setting_key, setting_value, setting_group)
VALUES
('participant_context', 'funcionario', 'participants'),
('participant_label', 'Funcionário', 'participants'),
('participant_label_plural', 'Funcionários', 'participants'),
('participant_public_registration_enabled', '0', 'participants')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
