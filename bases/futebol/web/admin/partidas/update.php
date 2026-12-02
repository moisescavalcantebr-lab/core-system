<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/lineup_helpers.php';
require __DIR__ . '/plan_fallback.php';

$classificationFieldsPath = __DIR__ . '/../classificacao/fields.php';
$classificationEnabled = is_file(PROJECT_PATH . '/modules/classificacao/module.json')
    && is_file($classificationFieldsPath);

if ($classificationEnabled) {
    require_once $classificationFieldsPath;
}

requireProjectAdmin();
matchLineupEnsureSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo invalido');
}

csrf_verify();

// An upcoming game's edit form only corrects scheduling details; results have their own review flow.
$scheduleId=(int)($_GET['id']??0);$scheduleMatch=matchAgendaGet($pdo,$scheduleId);
if(matchAgendaApplies($scheduleMatch)&&matchAgendaFree()&&!matchAgendaFriendly($scheduleMatch)){flash('error',(matchAgendaTraining($scheduleMatch)?'Treino':'Campeonato').' fica disponivel a partir do Start.');redirect(PROJECT_URL.'/admin/competicoes/index.php');}
if(($scheduleMatch['status']??'')==='review'){flash('error','Use a conferencia da partida para validar o resultado.');redirect(PROJECT_URL.'/admin/partidas/review.php?id='.$scheduleId);}
if(matchAgendaApplies($scheduleMatch)&&in_array($scheduleMatch['status']??'',['live','finished','canceled'],true)){flash('error','Use o acompanhamento e a conferencia da partida para alterar o resultado.');redirect(PROJECT_URL.'/admin/partidas/index.php');}
if(matchAgendaApplies($scheduleMatch)&&($scheduleMatch['status']==='review'||(matchAgendaReview($scheduleMatch)&&($_POST['form_intent']??'')!=='schedule'))){flash('error','Confira o placar e os participantes na revisao da partida.');redirect(PROJECT_URL.'/admin/partidas/review.php?id='.$scheduleId);}
if(matchAgendaApplies($scheduleMatch)&&$scheduleMatch['status']==='scheduled'&&(!matchAgendaReview($scheduleMatch)||($_POST['form_intent']??'')==='schedule')){
    try{
        if((isset($_POST['status'])&&$_POST['status']!=='scheduled')||trim((string)($_POST['score_a']??''))!==''||trim((string)($_POST['score_b']??''))!=='')throw new DomainException('Edite apenas o agendamento. Placar e finalizacao ficam no fluxo de resultado.');
        $opponent=trim((string)($_POST['participant_b']??''));$venue=trim((string)($_POST['venue']??''));$notes=trim((string)($_POST['notes']??''));
        if($opponent===''||mb_strlen($opponent)>150||mb_strlen($venue)>150||mb_strlen($notes)>5000)throw new DomainException('Confira o adversario, local e observacoes.');
        $date=str_replace('T',' ',trim((string)($_POST['match_date']??'')));if(strlen($date)===16)$date.=':00';
        $parsed=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$date);if(!$parsed||$parsed->format('Y-m-d H:i:s')!==$date)throw new DomainException('Informe uma data e hora validas.');
        require_once __DIR__.'/contribution_helpers.php';$contributionInput=matchContributionPrepare($pdo,$_POST);
        matchAgendaLock($pdo);if($contributionInput!==null)$pdo->query('SELECT id FROM finance_team_mutex WHERE id=1 FOR UPDATE')->fetchColumn();$current=matchAgendaGet($pdo,$scheduleId,true);
        if($current['status']!=='scheduled'||(matchAgendaReview($current)&&($_POST['form_intent']??'')!=='schedule'))throw new DomainException('A partida mudou. Reabra a pagina antes de editar.');
        if(matchAgendaTraining($current))$opponent=(string)$current['participant_b'];
        if(matchAgendaReview($current)){if(substr($date,0,10)<matchAgendaToday())throw new DomainException('Informe uma data de hoje em diante para reagendar.');$pdo->prepare("UPDATE matches SET preparation_state='none' WHERE id=?")->execute([$scheduleId]);}
        $date=matchAgendaValidateSchedule($pdo,$date,$scheduleId);
        if(matchAgendaChampionship($current)){$round=trim((string)($_POST['round_name']??$current['round_name']??''));if(mb_strlen($round)>80)throw new DomainException('Informe uma rodada ou fase com ate 80 caracteres.');$pdo->prepare('UPDATE matches SET round_name=? WHERE id=?')->execute([$round?:null,$scheduleId]);}
        $pdo->prepare('UPDATE matches SET participant_b=?,match_date=?,venue=?,notes=? WHERE id=?')->execute([$opponent,$date,$venue!==''?$venue:null,$notes!==''?$notes:null,$scheduleId]);if($contributionInput!==null)financeTeamMatchContributionSave($pdo,$scheduleId,$contributionInput,(int)projectUser()['id']);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error',$e instanceof DomainException?$e->getMessage():'Nao foi possivel salvar o agendamento. Reabra a pagina antes de repetir.');redirect(PROJECT_URL.'/admin/partidas/edit.php?id='.$scheduleId);}
    flash('success','Agendamento atualizado.');redirect(matchAgendaHome($pdo,$scheduleId));
}


$id = (int)($_GET['id'] ?? 0);
$participantA = trim((string)($_POST['participant_a'] ?? ''));
$participantB = trim((string)($_POST['participant_b'] ?? ''));
$status = in_array($_POST['status'] ?? '', ['scheduled', 'live', 'finished', 'canceled'], true) ? $_POST['status'] : 'scheduled';
$lineupMode = in_array($_POST['lineup_mode'] ?? '', ['team_roster', 'arrival_order', 'automatic'], true) ? $_POST['lineup_mode'] : 'team_roster';
$matchDate = trim((string)($_POST['match_date'] ?? '')) ?: null;
$scoreA = ($_POST['score_a'] ?? '') !== '' ? max(0, (int)$_POST['score_a']) : null;
$scoreB = ($_POST['score_b'] ?? '') !== '' ? max(0, (int)$_POST['score_b']) : null;

if ($id <= 0 || $participantA === '' || $participantB === '') {
    flash('error', 'Dados invalidos.');
    redirect(PROJECT_URL . '/admin/partidas/index.php');
}

if ($matchDate === null) {
    flash('error', 'Informe a data e hora da partida.');
    redirect($id > 0 ? PROJECT_URL . '/admin/partidas/edit.php?id=' . $id : PROJECT_URL . '/admin/partidas/index.php');
}

if ($status === 'live' && !projectPlanAllows('live_match_enabled', false)) {
    flash('error', projectPlanName() . ' nao permite partida em andamento.');
    redirect(PROJECT_URL . '/admin/partidas/edit.php?id=' . $id);
}

if ($matchDate !== null) {
    $matchDate = str_replace('T', ' ', $matchDate);
}

if ($scoreA !== null && $scoreB !== null) {
    $status = 'finished';
}

$stmt = $pdo->prepare("
    SELECT m.*, c.context, c.type
    FROM matches m
    LEFT JOIN competitions c ON c.id = m.competition_id
    WHERE m.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$matchContext = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
$competitionContext = (string)($matchContext['context'] ?? 'external');
if (!$matchContext) {
    flash('error', 'Partida nao encontrada.');
    redirect(PROJECT_URL . '/admin/partidas/index.php');
}
$agendaUpdate=matchAgendaApplies($matchContext);
if($agendaUpdate){
    $error='';
    if($status==='live'&&$matchContext['status']!=='live')$error='Use Confirmar escalacao e Iniciar partida pela agenda.';
    if($matchContext['status']==='live'&&!in_array($status,['live','finished'],true))$error='Finalize a partida em andamento antes de preparar outra.';
    if(in_array($matchContext['status'],['finished','canceled'],true)&&$status!==$matchContext['status'])$error='Partida encerrada nao pode voltar para a agenda.';
    if(matchAgendaReview($matchContext)&&$status==='canceled')$error='Para encerrar a revisao, registre o resultado e finalize ou reagende.';
    if($status==='finished'&&($scoreA===null||$scoreB===null))$error='Informe os dois placares para finalizar a partida.';
    $validDate=DateTimeImmutable::createFromFormat('!Y-m-d H:i',substr($matchDate,0,16));
    if(!$validDate||$validDate->format('Y-m-d H:i')!==substr($matchDate,0,16))$error='Data e hora invalidas.';
    if($error!==''){flash('error',$error);redirect(PROJECT_URL.'/admin/partidas/edit.php?id='.$id);}
    matchAgendaLock($pdo);
    $current=matchAgendaGet($pdo,$id,true);
    if($current['status']!==$matchContext['status']){$pdo->rollBack();flash('error','A partida mudou. Reabra antes de salvar.');redirect(PROJECT_URL.'/admin/partidas/index.php');}
    // A reviewed game must be explicitly prepared again after rescheduling.
    if(matchAgendaReview($current)||$status!=='scheduled')$pdo->prepare("UPDATE matches SET preparation_state='none' WHERE id=?")->execute([$id]);
}
$participantA = (string)$matchContext['participant_a'];
if ($competitionContext === 'internal') $participantB = (string)$matchContext['participant_b'];

if ($competitionContext === 'internal') {
    $lineupMode = 'automatic';
} elseif (($matchContext['type'] ?? '') === 'friendly') {
    $lineupMode = 'team_roster';
} elseif ($lineupMode === 'automatic') {
    $lineupMode = 'team_roster';
}

if(!$pdo->inTransaction())matchAgendaLock($pdo);
try{if($status==='scheduled')$matchDate=matchAgendaValidateSchedule($pdo,(string)$matchDate,$id);}catch(DomainException $e){$pdo->rollBack();flash('error',$e->getMessage());redirect(PROJECT_URL.'/admin/partidas/edit.php?id='.$id);}
$stmt = $pdo->prepare("
    UPDATE matches
    SET participant_a = ?, participant_b = ?, score_a = ?, score_b = ?, match_date = ?, venue = ?, round_name = ?, status = ?, lineup_mode = ?, notes = ?
    WHERE id = ?
");
$stmt->execute([
    $participantA,
    $participantB,
    $scoreA,
    $scoreB,
    $matchDate,
    trim((string)($_POST['venue'] ?? '')) ?: null,
    trim((string)($_POST['round_name'] ?? '')) ?: null,
    $status,
    $lineupMode,
    trim((string)($_POST['notes'] ?? '')) ?: null,
    $id,
]);

$competitionId = (int)($matchContext['competition_id'] ?? 0);

if ($status === 'finished' && (!$agendaUpdate||!empty($matchContext['lineup_snapshot_at']))) {
    matchLineupSaveFieldSnapshot($pdo, $id);
}

if ($status === 'finished' && $competitionId > 0 && $classificationEnabled && function_exists('classificationRebuildInternalCompetition')) {
    classificationRebuildInternalCompetition($pdo, $competitionId);
}

if($pdo->inTransaction())$pdo->commit();
flash('success', 'Partida atualizada.');
redirect(matchAgendaManagementHome($competitionId));
