CREATE TABLE IF NOT EXISTS affiliate_links (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 create_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 public_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 name VARCHAR(160) NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 landing_page_id INT UNSIGNED NULL,
 source VARCHAR(80) NOT NULL DEFAULT '',
 campaign VARCHAR(80) NOT NULL DEFAULT '',
 medium VARCHAR(80) NOT NULL DEFAULT '',
 content VARCHAR(80) NOT NULL DEFAULT '',
 cta_text VARCHAR(80) NOT NULL DEFAULT 'Conhecer a oferta',
 after_capture TINYINT(1) NOT NULL DEFAULT 0,
 status ENUM('active','paused') NOT NULL DEFAULT 'active',
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_affiliate_link_create(create_key),
 UNIQUE KEY uq_affiliate_link_public(public_key),
 KEY idx_affiliate_link_landing(landing_page_id,status),
 CONSTRAINT fk_affiliate_link_offer FOREIGN KEY(offer_id) REFERENCES affiliate_offers(id) ON DELETE RESTRICT,
 CONSTRAINT fk_affiliate_link_landing FOREIGN KEY(landing_page_id) REFERENCES landing_page_pages(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS affiliate_link_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 link_id INT UNSIGNED NOT NULL,
 actor_user_id INT NOT NULL,
 actor_name VARCHAR(100) NOT NULL,
 reason VARCHAR(500) NOT NULL,
 before_json LONGTEXT NULL,
 after_json LONGTEXT NOT NULL,
 created_at DATETIME NOT NULL,
 KEY idx_affiliate_link_history(link_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS affiliate_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 event_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_type ENUM('article_view','landing_view','offer_click','lead_capture') NOT NULL,
 journey_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 link_id INT UNSIGNED NULL,
 article_id INT UNSIGNED NULL,
 landing_page_id INT UNSIGNED NULL,
 lead_id INT UNSIGNED NULL,
 source VARCHAR(80) NOT NULL DEFAULT '',
 campaign VARCHAR(80) NOT NULL DEFAULT '',
 medium VARCHAR(80) NOT NULL DEFAULT '',
 content VARCHAR(80) NOT NULL DEFAULT '',
 occurred_at DATETIME NOT NULL,
 UNIQUE KEY uq_affiliate_event_key(event_key),
 UNIQUE KEY uq_affiliate_event_lead(lead_id),
 KEY idx_affiliate_event_period(occurred_at,event_type),
 KEY idx_affiliate_event_link(link_id,occurred_at),
 CONSTRAINT fk_affiliate_event_lead FOREIGN KEY(lead_id) REFERENCES landing_page_leads(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS affiliate_capture_forms (
 token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 session_binding CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 landing_page_id INT UNSIGNED NOT NULL,
 link_id INT UNSIGNED NULL,
 article_id INT UNSIGNED NULL,
 journey_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 source VARCHAR(80) NOT NULL DEFAULT '',
 campaign VARCHAR(80) NOT NULL DEFAULT '',
 medium VARCHAR(80) NOT NULL DEFAULT '',
 content VARCHAR(80) NOT NULL DEFAULT '',
 eligible TINYINT(1) NOT NULL,
 lead_id INT UNSIGNED NULL,
 submitted_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 after_capture TINYINT(1) NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL,
 expires_at DATETIME NOT NULL,
 UNIQUE KEY uq_affiliate_form_lead(lead_id),
 KEY idx_affiliate_form_expiry(expires_at),
 CONSTRAINT fk_affiliate_form_page FOREIGN KEY(landing_page_id) REFERENCES landing_page_pages(id) ON DELETE RESTRICT,
 CONSTRAINT fk_affiliate_form_lead FOREIGN KEY(lead_id) REFERENCES landing_page_leads(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
