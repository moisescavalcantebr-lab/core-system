<?php
declare(strict_types=1);
global $pdo;
if (!$pdo instanceof PDO) return [];
// Both plans share one presentation, with their own permitted data.
return require __DIR__.'/dashboard_start.php';
