<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';requireProjectAdmin();header('Location: '.PROJECT_URL.'/admin/backup/index.php',true,307);exit;
