<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';requireProjectAdmin();if(!is_file(__DIR__.'/../partidas/lineup_helpers.php')){http_response_code(409);exit('Instale Partidas para utilizar a Agenda.');}require __DIR__.'/../partidas/lineup_helpers.php';require_once __DIR__.'/../competicoes/competition_helpers.php';
$free=matchAgendaFree()?" AND context='external' AND type='friendly'":'';
$canTrain=competitionTrainingAvailable($pdo);
$rows=$pdo->query("SELECT id,name FROM competitions WHERE status IN ('draft','active') {$free}".(!$canTrain?" AND NOT (context='internal' AND type='training')":'')." ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);$id=max(0,(int)($_GET['competition_id']??0));$allowed=array_column($rows,null,'id');
if($id&&isset($allowed[$id]))redirect(PROJECT_URL.'/admin/partidas/create.php?competition_id='.$id);
$title='Agendar partida';ob_start(); ?>
<div class="c-page"><div class="c-page-header"><div><h1 class="c-page-title">Agendar partida</h1><p>Escolha a competição do jogo.</p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/agenda/index.php">Voltar</a></div><div class="c-page-content"><?php flash_show(); ?><form method="get" class="c-card football-form"><label for="agendaCreateCompetition">Competição</label><select id="agendaCreateCompetition" name="competition_id" class="c-input" required><option value="">Selecione</option><?php foreach($rows as$row): ?><option value="<?= (int)$row['id'] ?>"><?= htmlspecialchars($row['name']) ?></option><?php endforeach; ?></select><button class="c-btn-secondary" <?= !$rows?'disabled':'' ?>>Continuar</button><?php if(!$rows): ?><p>Crie ou abra uma competição para agendar partidas.</p><?php endif; ?></form></div></div>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
