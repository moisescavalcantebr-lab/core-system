<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
require __DIR__.'/competition_helpers.php';require __DIR__.'/archive_helpers.php';require_once __DIR__.'/../partidas/deletion_helpers.php';
requireProjectAdmin();
$id=max(0,(int)($_GET['id']??0));$q=$pdo->prepare('SELECT * FROM competitions WHERE id=?');$q->execute([$id]);$competition=$q->fetch(PDO::FETCH_ASSOC);
if(!$competition){http_response_code(404);exit('Competicao nao encontrada.');}
if(competitionFreeFriendlyOnly()&&($competition['type']??'')==='championship'){http_response_code(403);exit('Campeonato disponivel no Start.');}
if($_SERVER['REQUEST_METHOD']==='POST'){
    csrf_verify();
    if(($_POST['confirm_delete']??'')!=='1'){flash('error','Confirme a exclusao na tela de aviso.');redirect(PROJECT_URL.'/admin/competicoes/delete.php?id='.$id);}
    require __DIR__.'/../partidas/lineup_helpers.php';matchLineupEnsureSchema($pdo);
    try{
        matchDeletionPrepare($pdo);matchAgendaLock($pdo);matchDeletionLockFinance($pdo);
        $q=$pdo->prepare('SELECT id FROM competitions WHERE id=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn())throw new DomainException('Competicao ja excluida.');
        $q=$pdo->prepare('SELECT * FROM matches WHERE competition_id=? FOR UPDATE');$q->execute([$id]);$matches=$q->fetchAll(PDO::FETCH_ASSOC);
        $issues=competitionDeletionBlockers($pdo,$id);if($issues)throw new DomainException('Exclusão bloqueada: '.$issues[0]['message']);
        if(matchDeletionFinance($pdo))foreach($matches as$match)financeTeamArchiveMatchOrigin($pdo,$match,(int)projectUser()['id']);
        foreach(competitionDeleteRelations()as[$table,$column,$parent]){
            if(!competitionColumnExists($pdo,$table,$column))continue;
            $q=$pdo->prepare("DELETE FROM `$table` WHERE ".competitionRelationWhere($column,$parent));$q->execute([$id]);
        }
        $q=$pdo->prepare('DELETE FROM competitions WHERE id=?');$q->execute([$id]);$pdo->commit();
        flash('success','Competicao e registros vinculados excluidos.');redirect(PROJECT_URL.'/admin/competicoes/index.php');
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error',$e instanceof DomainException?$e->getMessage():'Nao foi possivel excluir. Nenhum registro foi removido.');redirect(PROJECT_URL.'/admin/competicoes/delete.php?id='.$id);}
}
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit('Metodo invalido.');}
$counts=competitionDeletionCounts($pdo,$id);$issues=competitionDeletionBlockers($pdo,$id);$blocked=(bool)$issues;$title='Excluir competicao';ob_start(); ?>
<div class="c-page"><header class="c-page-header"><div><h1>Excluir competição</h1><p><?= htmlspecialchars($competition['name']) ?></p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/competicoes/view.php?id=<?= $id ?>">Voltar</a></header><div class="c-page-content"><?php flash_show(); ?><section class="c-card competition-confirmation"><h2>Esta exclusão é permanente</h2><p>Os registros abaixo pertencem a esta competição e serão removidos. Jogadores, Meu Time e outras competições serão preservados. Pagamentos, créditos e estornos já resolvidos permanecem no financeiro, identificados pela origem. Excluir uma competição realizada não estorna pagamentos válidos.</p>
<div class="competition-impact"><?php foreach(['matches'=>'Partidas','match_lineup'=>'Jogadores escalados','match_attendance'=>'Participações','live_match_events'=>'Gols e cartões','match_lifecycle_logs'=>'Eventos do fluxo','classification_tables'=>'Tabelas de classificação','classification_rows'=>'Linhas cadastradas','competition_rules'=>'Regras','competition_participants'=>'Participantes']as$table=>$label): ?><div><span><?= $label ?></span><strong><?= $counts[$table]??0 ?></strong></div><?php endforeach; ?></div>
<?php if($competition['status']==='finished'): ?><p>Esta competição já está no histórico. Excluir também remove seu registro de encerramento e a classificação arquivada.</p><?php else: ?><p>Para guardar os resultados, use “<?= ['training'=>'Finalizar treino','friendly'=>'Finalizar amistoso'][$competition['type']]??'Finalizar campeonato' ?>” em vez de excluir.</p><?php endif; ?>
<?php if($blocked): ?><p role="alert">Exclusão bloqueada: resolva os registros abaixo.</p><?php foreach($issues as$issue): ?><article style="padding:12px 0;overflow-wrap:anywhere"><p><?= htmlspecialchars($issue['message']) ?></p><a class="c-btn-secondary" style="min-height:44px;white-space:normal" href="<?= PROJECT_URL.htmlspecialchars($issue['path']) ?>">Abrir registro para resolver</a></article><?php endforeach; ?><?php else: ?><form method="post"><?= csrf_field() ?><label><input type="checkbox" name="confirm_delete" value="1" required> Entendi que a competição e seus registros vinculados serão excluídos permanentemente.</label><div><button class="c-btn-secondary competition-danger">Excluir definitivamente</button><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/competicoes/view.php?id=<?= $id ?>">Manter competição</a></div></form><?php endif; ?></section></div></div>
<?php require __DIR__.'/archive_appearance.php';$content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
