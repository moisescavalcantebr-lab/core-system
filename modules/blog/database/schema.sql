CREATE TABLE IF NOT EXISTS project_blog_categories (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL,
 slug VARCHAR(120) NOT NULL,
 UNIQUE KEY uq_project_blog_category_name (name),
 UNIQUE KEY uq_project_blog_category_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_blog_posts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 category_id INT UNSIGNED NULL,
 title VARCHAR(180) NOT NULL,
 slug VARCHAR(190) NOT NULL,
 subtitle VARCHAR(500) NOT NULL DEFAULT '',
 author VARCHAR(120) NOT NULL,
 blocks_json LONGTEXT NOT NULL,
 cover_path VARCHAR(180) NOT NULL DEFAULT '',
 cover_alt VARCHAR(180) NOT NULL DEFAULT '',
 landing_page_id INT UNSIGNED NULL,
 cta_text VARCHAR(100) NOT NULL DEFAULT '',
 status ENUM('draft','published') NOT NULL DEFAULT 'draft',
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 published_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_project_blog_post_slug (slug),
 KEY idx_project_blog_public (status,published_at,id),
 KEY idx_project_blog_category (category_id),
 CONSTRAINT fk_project_blog_category FOREIGN KEY (category_id) REFERENCES project_blog_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
