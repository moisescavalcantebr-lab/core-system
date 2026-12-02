CREATE TABLE IF NOT EXISTS affiliate_offers (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 create_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 name VARCHAR(160) NOT NULL,
 program VARCHAR(160) NOT NULL,
 destination_url VARCHAR(1000) NOT NULL,
 currency CHAR(3) CHARACTER SET ascii NOT NULL,
 commission_terms VARCHAR(1000) NOT NULL DEFAULT '',
 terms_url VARCHAR(1000) NOT NULL DEFAULT '',
 terms_checked_on DATE NULL,
 status ENUM('active','paused','archived') NOT NULL DEFAULT 'active',
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_affiliate_offer_create (create_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS affiliate_commissions (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 create_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 external_reference VARCHAR(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 occurred_on DATE NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 currency CHAR(3) CHARACTER SET ascii NOT NULL,
 status ENUM('pending','approved','paid','refunded') NOT NULL DEFAULT 'pending',
 paid_on DATE NULL,
 refunded_on DATE NULL,
 campaign VARCHAR(160) NOT NULL DEFAULT '',
 notes VARCHAR(2000) NOT NULL DEFAULT '',
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_affiliate_commission_create (create_key),
 UNIQUE KEY uq_affiliate_commission_reference (offer_id,external_reference),
 KEY idx_affiliate_commission_period (occurred_on,currency,status),
 CONSTRAINT fk_affiliate_commission_offer FOREIGN KEY (offer_id) REFERENCES affiliate_offers(id) ON DELETE RESTRICT,
 CONSTRAINT chk_affiliate_commission_amount CHECK(amount>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS affiliate_costs (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 create_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 description VARCHAR(180) NOT NULL,
 offer_id INT UNSIGNED NULL,
 occurred_on DATE NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 currency CHAR(3) CHARACTER SET ascii NOT NULL,
 status ENUM('active','voided') NOT NULL DEFAULT 'active',
 campaign VARCHAR(160) NOT NULL DEFAULT '',
 notes VARCHAR(2000) NOT NULL DEFAULT '',
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_affiliate_cost_create (create_key),
 KEY idx_affiliate_cost_period (occurred_on,currency,status),
 CONSTRAINT fk_affiliate_cost_offer FOREIGN KEY (offer_id) REFERENCES affiliate_offers(id) ON DELETE RESTRICT,
 CONSTRAINT chk_affiliate_cost_amount CHECK(amount>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS affiliate_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 entity_type ENUM('offer','commission','cost') NOT NULL,
 entity_id INT UNSIGNED NOT NULL,
 actor_user_id INT NOT NULL,
 actor_name VARCHAR(100) NOT NULL,
 reason VARCHAR(500) NOT NULL,
 before_json LONGTEXT NULL,
 after_json LONGTEXT NOT NULL,
 created_at DATETIME NOT NULL,
 KEY idx_affiliate_audit_entity(entity_type,entity_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
