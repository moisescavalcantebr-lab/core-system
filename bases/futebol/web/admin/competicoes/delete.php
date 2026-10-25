<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
require __DIR__.'/competition_helpers.php';require __DIR__.'/archive_helpers.php';
requireProjectAdmin();
$id=max(0,(int)($_GET['id']??0));$q=$pdo->prepare('SELECT * FROM competitions WHERE id=?');$q->execute([$id]);$competition=$q->fetch(PDO::FETCH_ASSOC);
if(!$competition){http_response_code(404);exit('Competicao nao encontrada.');}
if(competitionFreeFriendlyOnly()&&($competition['type']??'')==='championship'){http_response_code(403);exit('Campeonato disponivel no Start.');}
if(competitionIsDefaultFriendly($competition)){flash('error','O Amistoso padrao nao pode ser excluido.');redirect(PROJECT_URL.'/admin/competicoes/view.php?id='.$id);}
if($_SERVER['REQUEST_METHOD']==='POST'){
    csrf_verify();
    if(($_POST['confirm_delete']??'')!=='1'){flash('error','Confirme a exclusao na tela de aviso.');redirect(PROJECT_URL.'/admin/competicoes/delete.php?id='.$id);}
    require __DIR__.'/../partidas/lineup_helpers.php';matchLineupEnsureSchema($pdo);matchAgendaLock($pdo);
    try{
        $q=$pdo->prepare('SELECT id FROM competitions WHERE id=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn())throw new DomainException('Competicao ja excluida.');
        $q=$pdo->prepare('SELECT id FROM matches WHERE competition_id=? FOR UPDATE');$q->execute([$id]);$q->fetchAll();
        if(competitionHasFinance($pdo,$id))throw new DomainException('Esta competicao possui vinculo financeiro e deve ser preservada.');
        foreach(competitionDeleteRelations()as[$table,$column,$parent]){
            if(!competitionColumnExists($pdo,$table,$column))continue;
            $q=$pdo->prepare("DELETE FROM `$table` WHERE ".competitionRelationWhere($column,$parent));$q->execute([$id]);
        }
        $q=$pdo->prepare('DELETE FROM competitions WHERE id=?');$q->execute([$id]);$pdo->commit();
        flash('success','Competicao e registros vinculados excluidos.');redirect(PROJECT_URL.'/admin/competicoes/index.php');
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error',$e instanceof DomainException?$e->getMessage():'Nao foi possivel excluir. Nenhum registro foi removido.');redirect(PROJECT_URL.'/admin/competicoes/delete.php?id='.$id);}
}
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit('Metodo invalido.');}
$counts=competitionDeletionCounts($pdo,$id);$blocked=competitionHasFinance($pdo,$id);$title='Excluir competicao';ob_start(); ?>
<div class="c-page"><header class="c-page-header"><div><h1>Excluir competição</h1><p><?= htmlspecialchars($competition['name']) ?></p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/competicoes/view.php?id=<?= $id ?>">Voltar</a></header><div class="c-page-content"><?php flash_show(); ?><section class="c-card competition-confirmation"><h2>Esta exclusão é permanente</h2><p>Os registros abaixo pertencem a esta competição e serão removidos. Jogadores, Meu Time e outras competições serão preservados.</p>
<div class="competition-impact"><?php foreach(['matches'=>'Partidas','match_lineup'=>'Jogadores escalados','match_attendance'=>'Participações','live_match_events'=>'Gols e cartões','match_lifecycle_logs'=>'Eventos do fluxo','classification_tables'=>'Tabelas de classificação','classification_rows'=>'Linhas cadastradas','competition_rules'=>'Regras','competition_participants'=>'Participantes']as$table=>$label): ?><div><span><?= $label ?></span><strong><?= $counts[$table]??0 ?></strong></div><?php endforeach; ?></div>
<?php if($competition['status']==='finished'): ?><p>O campeonato já está no histórico. Excluir também remove seu registro de encerramento e a classificação arquivada.</p><?php else: ?><p>Para guardar os resultados, use “Finalizar campeonato” em vez de excluir.</p><?php endif; ?>
<?php if($blocked): ?><p role="alert">Exclusão bloqueada: existem vínculos financeiros com esta competição.</p><?php else: ?><form method="post"><?= csrf_field() ?><label><input type="checkbox" name="confirm_delete" value="1" required> Entendi que a competição e seus registros vinculados serão excluídos permanentemente.</label><div><button class="c-btn-secondary competition-danger">Excluir definitivamente</button><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/competicoes/view.php?id=<?= $id ?>">Manter competição</a></div></form><?php endif; ?></section></div></div>
<?php require __DIR__.'/archive_appearance.php';$content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
