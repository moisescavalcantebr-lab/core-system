<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/lineup_helpers.php';
requireProjectAdmin();if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}csrf_verify();matchLineupEnsureSchema($pdo);
$id=(int)($_POST['id']??0);$actor=(int)projectUser()['id'];
try{
    matchAgendaLock($pdo);$match=matchAgendaGet($pdo,$id,true);
    if(!$match||$match['status']!=='review')throw new DomainException('Esta partida nao esta aguardando conferencia.');
    if(matchAgendaApplies($match))matchAgendaAssertPlan($match);
    if(!isset($_POST['revision'])||!ctype_digit((string)$_POST['revision'])||(int)$_POST['revision']!==(int)$match['live_revision'])throw new DomainException('A partida mudou. Reabra a conferencia.');
    if(($_POST['action']??'')==='reschedule'){
        if(($match['review_source']??'')!=='timeout_scheduled')throw new DomainException('Somente jogos nao iniciados podem ser reagendados.');
        $date=matchAgendaValidateSchedule($pdo,(string)($_POST['match_date']??''),$id);
        if($date<matchAgendaNow()->format('Y-m-d H:i:s'))throw new DomainException('Escolha uma data e hora futuras.');
        if((int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status='scheduled'")->fetchColumn()>=projectPlanLimit('matches_scheduled',4))throw new DomainException('Limite de partidas agendadas atingido.');
        $opponent=trim((string)($_POST['participant_b']??''));$venue=trim((string)($_POST['venue']??''));$notes=trim((string)($_POST['notes']??''));
        if($opponent===''||mb_strlen($opponent)>150||mb_strlen($venue)>150||mb_strlen($notes)>5000)throw new DomainException('Confira os dados do agendamento.');
        if(($match['competition_context']??'')==='internal')$opponent=(string)$match['participant_b'];
        if(matchAgendaChampionship($match)){$round=trim((string)($_POST['round_name']??$match['round_name']??''));if(mb_strlen($round)>80)throw new DomainException('Confira a rodada ou fase.');$pdo->prepare('UPDATE matches SET round_name=? WHERE id=?')->execute([$round?:null,$id]);}
        $pdo->prepare("UPDATE matches SET status='scheduled',preparation_state='none',match_date=?,participant_b=?,venue=?,notes=?,review_source=NULL,closed_at=NULL,live_revision=live_revision+1 WHERE id=?")->execute([$date,$opponent,$venue?:null,$notes?:null,$id]);
        matchAgendaLog($pdo,$id,'rescheduled',$actor,['old_date'=>$match['match_date'],'new_date'=>$date]);
    }elseif(($_POST['action']??'')==='cancel'){
        $reason=trim((string)($_POST['reason']??''));if(mb_strlen($reason)<3||mb_strlen($reason)>2000)throw new DomainException('Informe a justificativa do cancelamento (3 a 2000 caracteres).');
        $pdo->prepare("UPDATE matches SET status='canceled',preparation_state='none',cancellation_reason=?,canceled_by_user_id=?,canceled_at=?,live_revision=live_revision+1 WHERE id=?")->execute([$reason,$actor,matchAgendaNow()->format('Y-m-d H:i:s'),$id]);
        matchAgendaLog($pdo,$id,'canceled',$actor,['reason'=>$reason,'previous_review_source'=>$match['review_source']]);
    }else throw new DomainException('Acao invalida.');
    $pdo->commit();flash('success','Partida atualizada. Os registros financeiros foram preservados.');
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error',$e instanceof DomainException?$e->getMessage():'Nao foi possivel atualizar. Reabra a partida.');redirect(PROJECT_URL.'/admin/partidas/review.php?id='.$id);}
redirect(matchAgendaHome($pdo,$id));
