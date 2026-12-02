<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/lineup_helpers.php';requireProjectAdmin();matchLineupEnsureSchema($pdo);
$id=(int)($_POST['id']??$_GET['id']??0);$match=matchAgendaGet($pdo,$id);if(!$match){http_response_code(404);exit('Partida não encontrada.');}
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_verify();try{if(!isset($_POST['revision'])||!ctype_digit((string)$_POST['revision']))throw new DomainException('Reabra a partida.');matchAgendaCancel($pdo,$id,(int)projectUser()['id'],(string)($_POST['reason']??''),(int)$_POST['revision']);flash('success','Partida cancelada. Créditos e cobranças serão regularizados no financeiro.');redirect(matchAgendaHome($pdo,$id));}catch(Throwable $e){flash('error',$e instanceof DomainException?$e->getMessage():'Não foi possível cancelar. Reabra a partida.');redirect(PROJECT_URL.'/admin/partidas/cancel.php?id='.$id);}
}
$title='Cancelar partida';ob_start(); ?>
<div class="c-page"><div class="c-page-header"><h1 class="c-page-title">Cancelar partida</h1><a class="c-btn-secondary" href="<?= htmlspecialchars(matchAgendaHome($pdo,$id)) ?>">Voltar</a></div><div class="c-page-content"><?php flash_show(); ?><section class="c-card"><h2><?= htmlspecialchars($match['participant_a'].' × '.($match['participant_b']??'Adversário')) ?></h2>
<?php if($match['status']==='canceled'): ?><p>Esta partida já foi cancelada. O histórico está preservado.</p><?php else: ?>
<p>A partida sairá do acompanhamento ativo. Valores pagos e cobranças serão conferidos no financeiro, sem impedir o cancelamento.</p>
<form method="post" class="football-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="revision" value="<?= (int)$match['live_revision'] ?>"><label>Motivo<textarea class="c-input" name="reason" required minlength="3" maxlength="2000" style="width:100%;box-sizing:border-box"></textarea></label><button class="c-btn-secondary">Confirmar cancelamento</button></form><?php endif; ?></section></div></div>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
