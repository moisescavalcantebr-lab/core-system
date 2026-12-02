<?php
declare(strict_types=1);
return static function(PDO $pdo):void{
    $columns=$pdo->query('SHOW COLUMNS FROM bases')->fetchAll(PDO::FETCH_COLUMN);
    foreach([
        'base_uid'=>'CHAR(32) NULL',
        'preparation_status'=>"ENUM('testing','ready') NOT NULL DEFAULT 'testing'",
        'publication_status'=>"ENUM('never','published','unpublished') NOT NULL DEFAULT 'never'",
        'server_status'=>"ENUM('published','discontinued','unpublished') NOT NULL DEFAULT 'published'",
    ]as$name=>$definition)if(!in_array($name,$columns,true))$pdo->exec('ALTER TABLE bases ADD COLUMN '.$name.' '.$definition);
    $pdo->exec("UPDATE bases SET base_uid=MD5(CONCAT('core-base:',slug)) WHERE base_uid IS NULL");
    if(!in_array('publication_status',$columns,true))$pdo->exec("UPDATE bases SET publication_status=IF(base_stage='published' AND slug<>'base','published','never'),preparation_status=IF(base_stage='published','ready','testing'),server_status=IF(base_stage IN ('legacy','archived'),'unpublished','published')");
    if(!$pdo->query("SHOW INDEX FROM bases WHERE Key_name='uniq_base_uid'")->fetchColumn())$pdo->exec('ALTER TABLE bases ADD UNIQUE KEY uniq_base_uid(base_uid)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS core_base_publications(
        base_uid CHAR(32) PRIMARY KEY,slug VARCHAR(150) NOT NULL UNIQUE,
        state ENUM('never','published','discontinued','unpublished','removed') NOT NULL DEFAULT 'never',
        server_name VARCHAR(200) NULL,reference_code VARCHAR(65) NULL,
        changed_by_user_id INT UNSIGNED NULL,changed_at DATETIME NOT NULL,
        removal_requested TINYINT NOT NULL DEFAULT 0,backup_path VARCHAR(255) NULL,
        backup_json LONGTEXT NULL,
        CHECK(backup_json IS NULL OR JSON_VALID(backup_json))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS core_base_lifecycle_events(
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,base_uid CHAR(32) NOT NULL,
        actor_user_id INT UNSIGNED NOT NULL,action VARCHAR(60) NOT NULL,
        details_json LONGTEXT NOT NULL,created_at DATETIME NOT NULL,
        INDEX(base_uid,id),CHECK(JSON_VALID(details_json))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT IGNORE INTO core_base_publications(base_uid,slug,state,changed_at) SELECT base_uid,slug,IF(publication_status='published','published',IF(publication_status='unpublished','unpublished','never')),UTC_TIMESTAMP() FROM bases");
};
