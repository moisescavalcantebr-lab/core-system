<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/lineup_helpers.php';require_once __DIR__.'/deletion_helpers.php';requireProjectAdmin();matchLineupEnsureSchema($pdo);
$id=(int)($_GET['id']??0);$match=matchAgendaGet($pdo,$id);if(!$match){http_response_code(404);exit('Partida não encontrada.');}
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_verify();if(($_POST['confirm_delete']??'')!=='1'){redirect(PROJECT_URL.'/admin/partidas/delete.php?id='.$id);exit;}
 try{
  matchDeletionPrepare($pdo);matchAgendaLock($pdo);matchDeletionLockFinance($pdo);
  $fresh=matchAgendaGet($pdo,$id,true);if(!$fresh)throw new DomainException('Partida já excluída.');
  matchDeletionDeleteLocked($pdo,$fresh,(int)projectUser()['id']);matchDeletionRefreshCompetition($pdo,(int)($fresh['competition_id']??0));
  $pdo->commit();flash('success','Partida excluída. Os registros financeiros resolvidos permanecem no financeiro.');redirect(matchAgendaManagementHome((int)($fresh['competition_id']??0)));exit;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error',$e instanceof DomainException?$e->getMessage():'Não foi possível excluir. Nenhum registro foi removido.');redirect(PROJECT_URL.'/admin/partidas/delete.php?id='.$id);exit;}
}
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit;}
$issues=matchDeletionBlockers($pdo,$match);$counts=[];foreach(matchDeletionTables()as$table)if(matchDeletionColumn($pdo,$table,'match_id')){$q=$pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE match_id=?");$q->execute([$id]);$counts[$table]=(int)$q->fetchColumn();}
$title='Excluir partida';ob_start(); ?>
<div class="c-page"><div class="c-page-header"><h1 class="c-page-title">Excluir partida</h1><a class="c-btn-secondary" href="<?= htmlspecialchars(matchAgendaHome($pdo,$id)) ?>">Voltar</a></div><div class="c-page-content"><?php flash_show(); ?><section class="c-card"><h2><?= htmlspecialchars($match['participant_a'].' × '.($match['participant_b']??'Adversário')) ?></h2><p>Esta exclusão remove o registro esportivo, incluindo escalação, presenças, gols e cartões da partida. Pagamentos, créditos e estornos já resolvidos continuam no financeiro, com a identificação da origem.</p><p>Escalados: <?= $counts['match_lineup']??0 ?> · Participações: <?= $counts['match_attendance']??0 ?> · Gols e cartões: <?= $counts['live_match_events']??0 ?></p>
<?php if($issues): ?><h3>Exclusão bloqueada</h3><p>Resolva os registros indicados e volte para conferir novamente.</p><?php foreach($issues as$issue): ?><article style="padding:12px 0;overflow-wrap:anywhere"><p><?= htmlspecialchars($issue['message']) ?></p><a class="c-btn-secondary" style="min-height:44px;white-space:normal" href="<?= PROJECT_URL.htmlspecialchars($issue['path']) ?>">Abrir registro para resolver</a></article><?php endforeach; ?>
<?php else: ?><p>Nenhuma pendência impede esta exclusão. Excluir não estorna pagamentos válidos de uma partida realizada.</p><form method="post" style="display:grid;gap:14px"><?= csrf_field() ?><label style="display:flex;gap:8px;align-items:start"><input type="checkbox" name="confirm_delete" value="1" required> Entendi que os registros esportivos desta partida serão excluídos permanentemente.</label><button class="c-btn-secondary" style="min-height:44px;white-space:normal">Excluir definitivamente a partida</button></form><?php endif; ?></section></div></div>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
