<?php
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/access.php';
playerAreaRequire($pdo);redirect(PROJECT_URL.'/admin/player/partidas.php?status=finished');
