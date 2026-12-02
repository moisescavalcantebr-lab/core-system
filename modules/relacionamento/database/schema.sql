CREATE TABLE IF NOT EXISTS relationship_settings (
 id TINYINT UNSIGNED PRIMARY KEY,
 enabled TINYINT(1) NOT NULL DEFAULT 0,
 consent_text VARCHAR(1000) NOT NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO relationship_settings(id,enabled,consent_text) VALUES(1,0,'Quero receber por e-mail conteúdos e ofertas deste projeto. Posso cancelar a inscrição a qualquer momento.');
CREATE TABLE IF NOT EXISTS relationship_contacts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 email VARCHAR(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 name VARCHAR(140) NOT NULL DEFAULT '',
 status ENUM('pending','active','unsubscribed','suppressed') NOT NULL DEFAULT 'pending',
 generation INT UNSIGNED NOT NULL DEFAULT 1,
 consent_text VARCHAR(1000) NOT NULL,
 consent_version CHAR(64) CHARACTER SET ascii NOT NULL,
 consent_at DATETIME NOT NULL,
 confirmed_at DATETIME NULL,
 unsubscribed_at DATETIME NULL,
 source_page_id INT UNSIGNED NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 UNIQUE KEY uq_relationship_email(email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS relationship_requests (
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 session_binding CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 page_id INT UNSIGNED NOT NULL DEFAULT 0,
 consent_text VARCHAR(1000) NOT NULL,
 consent_version CHAR(64) CHARACTER SET ascii NOT NULL,
 created_at DATETIME NOT NULL,
 expires_at DATETIME NOT NULL,
 used_at DATETIME NULL,
 submitted_hash CHAR(64) CHARACTER SET ascii NULL,
 contact_id INT UNSIGNED NULL,
 lead_id INT UNSIGNED NULL,
 KEY idx_relationship_request_expiry(expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS relationship_tokens (
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 contact_id INT UNSIGNED NOT NULL,
 generation INT UNSIGNED NOT NULL,
 purpose ENUM('confirm','unsubscribe') NOT NULL,
 expires_at DATETIME NULL,
 used_at DATETIME NULL,
 created_at DATETIME NOT NULL,
 KEY idx_relationship_token_contact(contact_id,purpose),
 CONSTRAINT fk_relationship_token_contact FOREIGN KEY(contact_id) REFERENCES relationship_contacts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS relationship_consent_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 contact_id INT UNSIGNED NOT NULL,
 generation INT UNSIGNED NOT NULL,
 action ENUM('requested','confirmed','revoked','suppressed') NOT NULL,
 actor VARCHAR(120) NOT NULL,
 reason VARCHAR(500) NOT NULL DEFAULT '',
 consent_version CHAR(64) CHARACTER SET ascii NOT NULL,
 created_at DATETIME NOT NULL,
 KEY idx_relationship_consent_contact(contact_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS relationship_steps (
 id TINYINT UNSIGNED PRIMARY KEY,
 delay_hours SMALLINT UNSIGNED NOT NULL,
 subject VARCHAR(180) NOT NULL,
 body TEXT NOT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 0,
 revision INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO relationship_steps(id,delay_hours,subject,body) VALUES(1,0,'Boas-vindas','Olá, {nome}! Obrigado por acompanhar nossos conteúdos.'),(2,24,'Um conteúdo para ajudar na sua escolha','Olá, {nome}! Inclua aqui uma demonstração útil e o link do artigo correspondente.'),(3,72,'Seu próximo passo','Olá, {nome}! Inclua aqui uma orientação útil e uma oferta que você tenha conferido.');
CREATE TABLE IF NOT EXISTS relationship_outbox (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 dedupe_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 contact_id INT UNSIGNED NOT NULL,
 generation INT UNSIGNED NOT NULL,
 kind ENUM('confirm','sequence') NOT NULL,
 step_id TINYINT UNSIGNED NULL,
 subject VARCHAR(180) NOT NULL,
 body TEXT NOT NULL,
 status ENUM('queued','previewed','sending','accepted','unknown','failed','cancelled') NOT NULL DEFAULT 'queued',
 scheduled_at DATETIME NOT NULL,
 lease_until DATETIME NULL,
 provider_id VARCHAR(180) NULL,
 error_code VARCHAR(80) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 UNIQUE KEY uq_relationship_message(dedupe_key),
 KEY idx_relationship_queue(status,scheduled_at),
 KEY idx_relationship_queue_contact(contact_id,status),
 CONSTRAINT fk_relationship_outbox_contact FOREIGN KEY(contact_id) REFERENCES relationship_contacts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
