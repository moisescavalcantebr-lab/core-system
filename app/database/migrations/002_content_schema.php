<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    require_once dirname(__DIR__, 2) . '/services/ContentStudioService.php';
    require_once dirname(__DIR__, 2) . '/services/TrafficRequestService.php';
    ContentStudioService::installSchema($pdo);
    TrafficRequestService::installSchema($pdo);
};
