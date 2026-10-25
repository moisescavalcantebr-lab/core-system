<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
requireProjectAdmin();
$competitionId=max(0,(int)($_GET['competition_id']??0));
redirect($competitionId?PROJECT_URL.'/admin/competicoes/view.php?id='.$competitionId:PROJECT_URL.'/admin/partidas/index.php');
