<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require_once __DIR__.'/registration_helpers.php';require_once __DIR__.'/lifecycle_helpers.php';requireProjectAdmin();
$id=(int)($_GET['id']??0);$q=$pdo->prepare('SELECT * FROM players WHERE id=?');$q->execute([$id]);$player=$q->fetch(PDO::FETCH_ASSOC);if(!$player){http_response_code(404);exit('Jogador não encontrado.');}
$return=($_GET['return']??'')==='inactive'?'&return=inactive':'';$back=PROJECT_URL.'/admin/jogadores/inativos.php';
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_verify();if(($_POST['confirm_close']??'')!=='1'){header('Location: '.PROJECT_URL.'/admin/jogadores/delete.php?id='.$id.$return,true,303);exit;}
 try{playerCycleClose($pdo,$id,(int)($_SESSION['project_user_id']??0));flash('success','Cadastro encerrado. O histórico foi preservado e um novo cadastro poderá começar do zero.');header('Location: '.$back,true,303);exit;}
 catch(DomainException $e){flash('error',$e->getMessage());}catch(Throwable $e){error_log('Player cycle closure failed: '.$e->getMessage());flash('error','Não foi possível encerrar o cadastro. Nenhuma alteração foi concluída.');}
 header('Location: '.PROJECT_URL.'/admin/jogadores/delete.php?id='.$id.$return,true,303);exit;
}
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit;}
$issues=playerCycleBlockers($pdo,$id);$title='Encerrar cadastro do jogador';ob_start(); ?>
<div class="c-page"><div class="c-page-header"><h1 class="c-page-title">Encerrar cadastro do jogador</h1><a class="c-btn-secondary" href="<?= $back ?>">Voltar</a></div><div class="c-page-content"><?php flash_show(); ?><section class="c-card"><h2><?= htmlspecialchars($player['name']) ?></h2>
<?php if($player['status']==='archived'): ?><p>Este cadastro já está encerrado. O histórico anterior permanece preservado.</p>
<?php elseif($issues): ?><h3>Exclusão bloqueada</h3><p>Resolva os registros indicados antes de encerrar este ciclo.</p><?php foreach($issues as$issue): ?><article style="padding:12px 0;overflow-wrap:anywhere"><p><?= htmlspecialchars($issue['message']) ?></p><a class="c-btn-secondary" style="min-height:44px;white-space:normal" href="<?= PROJECT_URL.htmlspecialchars($issue['path']) ?>">Abrir registro para resolver</a></article><?php endforeach; ?>
<?php else: ?><p>Encerrar é definitivo para este cadastro. O acesso será invalidado e o usuário ficará disponível para um cadastro novo, começando do zero. O histórico esportivo e financeiro anterior permanece preservado.</p><p>Se quiser recuperar o mesmo cadastro e histórico, use a reativação do jogador inativo.</p><form method="post" style="display:grid;gap:14px"><?= csrf_field() ?><label style="display:flex;gap:8px;align-items:start"><input type="checkbox" name="confirm_close" value="1" required> Conferi os dados e quero encerrar este cadastro.</label><button class="c-btn-secondary" style="min-height:44px;white-space:normal">Encerrar cadastro definitivamente</button></form><?php endif; ?></section></div></div>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
