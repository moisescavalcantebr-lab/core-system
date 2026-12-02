<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/competition_helpers.php';require __DIR__.'/archive_helpers.php';
requireProjectAdmin();competitionEnsureTrackingSchema($pdo);
$id=max(0,(int)($_GET['id']??0));$q=$pdo->prepare('SELECT * FROM competitions WHERE id=?');$q->execute([$id]);$competition=$q->fetch(PDO::FETCH_ASSOC);
if(!$competition){http_response_code(404);exit('Competicao nao encontrada.');}
$isTraining=($competition['type']??'')==='training';$eventLabel=['training'=>'treino','friendly'=>'amistoso','championship'=>'campeonato'][$competition['type']]??'competição';$historyUrl=PROJECT_URL.'/admin/competicoes/history.php?type='.urlencode($competition['type']);
if(competitionFreeFriendlyOnly()&&in_array($competition['type']??'',['championship','training'],true)){http_response_code(403);exit('Competicao disponivel no Start.');}
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_verify();if(($_POST['confirm_finish']??'')!=='1'){flash('error','Confirme o encerramento.');redirect(PROJECT_URL.'/admin/competicoes/finish.php?id='.$id);}
 require __DIR__.'/../partidas/lineup_helpers.php';matchLineupEnsureSchema($pdo);
 try{competitionFinishArchive($pdo,$id);flash('success',ucfirst($eventLabel).' finalizado e preservado no historico.');redirect($historyUrl);}
 catch(Throwable $e){flash('error',$e instanceof DomainException?$e->getMessage():'Nao foi possivel finalizar. Os dados foram preservados.');redirect(PROJECT_URL.'/admin/competicoes/finish.php?id='.$id);}
}
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit('Metodo invalido.');}
$pending=competitionPendingMatches($pdo,$id);$title='Finalizar '.$eventLabel;ob_start(); ?>
<div class="c-page"><header class="c-page-header"><div><h1><?= htmlspecialchars($title) ?></h1><p><?= htmlspecialchars($competition['name']) ?></p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/competicoes/view.php?id=<?= $id ?>">Voltar</a></header><div class="c-page-content"><?php flash_show(); ?><section class="c-card competition-confirmation"><h2>Guardar no histórico</h2><p>Partidas, participantes, resultados e os demais registros serão preservados para consulta. Um novo <?= $eventLabel ?> poderá ser criado.</p>
<?php if($competition['status']==='finished'): ?><p>Este <?= $eventLabel ?> já foi finalizado.</p><?php elseif($competition['status']==='canceled'): ?><p>Esta competição está cancelada.</p><?php elseif($pending): ?><p role="alert">Existem partidas pendentes. Confira, finalize ou cancele essas partidas antes de encerrar o <?= $eventLabel ?>.</p><div class="competition-impact"><?php foreach($pending as$status=>$total): ?><div><span><?= htmlspecialchars(['scheduled'=>'Agendadas','live'=>'Em andamento','review'=>'Em revisão'][$status]??$status) ?></span><strong><?= (int)$total ?></strong></div><?php endforeach; ?></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/agenda/index.php?competition_id=<?= $id ?>">Abrir Agenda</a>
<?php else: ?><form method="post"><?= csrf_field() ?><label><input type="checkbox" name="confirm_finish" value="1" required> Conferi os dados e quero finalizar este <?= $eventLabel ?>.</label><button class="c-btn-secondary">Finalizar e guardar no histórico</button></form><?php endif; ?></section></div></div>
<?php require __DIR__.'/archive_appearance.php';$content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
