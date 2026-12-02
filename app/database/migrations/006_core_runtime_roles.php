<?php
declare(strict_types=1);
return static function(PDO $pdo):void{
    $column=$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='base_module_prices' AND column_name='settings_json'")->fetchColumn();
    if(!(int)$column)$pdo->exec('ALTER TABLE base_module_prices ADD COLUMN settings_json LONGTEXT NULL AFTER annual_price');
    require_once dirname(__DIR__,2).'/services/projects/system/project_data_manager.php';
    ProjectDataManager::installCoreSchema($pdo);
};
