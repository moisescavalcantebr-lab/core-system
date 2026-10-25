<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
requireProjectAdmin();require __DIR__.'/agenda_helpers.php';
$competitionId=max(0,(int)($_GET['competition_id']??0));
redirect($competitionId>0||matchAgendaHasAddon()?matchAgendaManagementHome($competitionId):PROJECT_URL.'/admin/partidas/index.php');
