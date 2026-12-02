<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/lineup_helpers.php';
require __DIR__ . '/plan_fallback.php';

requireProjectAdmin();
matchLineupEnsureSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo invalido');
}

csrf_verify();

$competitionId = (int)($_POST['competition_id'] ?? 0);
if($competitionId<=0){flash('error','Crie a partida dentro de uma competicao.');redirect(PROJECT_URL.'/admin/competicoes/index.php');}
$participantA = trim((string)($_POST['participant_a'] ?? ''));
$participantB = trim((string)($_POST['participant_b'] ?? ''));
$status = in_array($_POST['status'] ?? '', ['scheduled', 'live', 'finished', 'canceled'], true) ? $_POST['status'] : 'scheduled';
$lineupMode = in_array($_POST['lineup_mode'] ?? '', ['team_roster', 'arrival_order', 'automatic'], true) ? $_POST['lineup_mode'] : 'team_roster';
$matchDate = trim((string)($_POST['match_date'] ?? '')) ?: null;
// Charges belong to Financeiro. Ignore legacy fee values submitted to this endpoint.
$matchFee = 0.0;
$competitionContext = 'external';
$competitionType = '';

if ($participantA === '' || $participantB === '') {
    flash('error', 'Informe os participantes da partida.');
    redirect($competitionId > 0 ? PROJECT_URL . '/admin/partidas/create.php?competition_id=' . $competitionId : PROJECT_URL . '/admin/partidas/create.php');
}

if ($matchDate === null) {
    flash('error', 'Informe a data e hora da partida.');
    redirect($competitionId > 0 ? PROJECT_URL . '/admin/partidas/create.php?competition_id=' . $competitionId : PROJECT_URL . '/admin/partidas/create.php');
}

if ($competitionId > 0) {
    $stmt = $pdo->prepare("SELECT status, context, type FROM competitions WHERE id = ? LIMIT 1");
    $stmt->execute([$competitionId]);
    $competition = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    if (!$competition) {
        flash('error', 'Competicao nao encontrada.');
        redirect(PROJECT_URL . '/admin/competicoes/index.php');
    }
    $competitionStatus = (string)($competition['status'] ?? '');
    $competitionContext = (string)($competition['context'] ?? 'external');
    $competitionType = (string)($competition['type'] ?? '');

    if (in_array($competitionStatus, ['finished', 'canceled'], true)) {
        flash('error', 'Esta competicao esta finalizada ou cancelada e nao permite novas partidas.');
        redirect(PROJECT_URL . '/admin/competicoes/view.php?id=' . $competitionId);
    }

    if ($competitionContext === 'internal') {
        $lineupMode = 'automatic';
    } elseif ($lineupMode === 'automatic') {
        $lineupMode = 'team_roster';
    }
} elseif ($lineupMode === 'automatic') {
    $lineupMode = 'team_roster';
}

$agendaNew=matchAgendaApplies(['competition_context'=>$competitionContext,'competition_type'=>$competitionType]);
if($agendaNew)$status='scheduled';
$ownTeam = matchLineupOwnTeam($pdo);
if ($agendaNew) $lineupMode = $competitionContext === 'internal' ? 'automatic' : 'team_roster';
if ($competitionContext === 'internal' && $competitionType === 'training') {
    if (!teamSecondFormationAllowed() || (int)($ownTeam['formations_count'] ?? 1) !== 2) {
        flash('error', 'Ative os dois times em Meu Time para criar um treino.');
        redirect(PROJECT_URL . '/admin/competicoes/view.php?id=' . $competitionId);
    }
    $participantA = teamFormationName($ownTeam, 'time_1');
    $participantB = teamFormationName($ownTeam, 'time_2');
} else {
    $participantA = trim((string)($ownTeam['name'] ?? '')) ?: 'Meu Time';
}

if(matchAgendaFree()&&!matchAgendaFriendly(['context'=>$competitionContext,'type'=>$competitionType])){flash('error','No Gratis, crie partidas apenas em Amistoso.');redirect(PROJECT_URL.'/admin/competicoes/index.php');}

if ($status === 'live') {
    if (!projectPlanAllows('live_match_enabled', false)) {
        flash('error', projectPlanName() . ' nao permite partida ao vivo.');
        redirect(matchAgendaManagementHome($competitionId));
    }

    $liveLimit = projectPlanLimit('live_matches_open', 1);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM matches WHERE status = 'live'");
    $stmt->execute();

    if ((int)$stmt->fetchColumn() >= $liveLimit) {
        flash('error', 'Limite de ' . $liveLimit . ' partida ao vivo atingido neste plano.');
        redirect(matchAgendaManagementHome($competitionId));
    }
}

if ($matchDate !== null) {
    $matchDate = str_replace('T', ' ', $matchDate);
}

require_once __DIR__.'/contribution_helpers.php';
try{$contributionInput=matchContributionPrepare($pdo,$_POST);}catch(DomainException $e){flash('error',$e->getMessage());redirect(PROJECT_URL.'/admin/partidas/create.php?competition_id='.$competitionId);}
matchAgendaLock($pdo);
try {
    if($contributionInput!==null)$pdo->query('SELECT id FROM finance_team_mutex WHERE id=1 FOR UPDATE')->fetchColumn();
    $freshCompetition=$pdo->prepare('SELECT status FROM competitions WHERE id=? FOR UPDATE');$freshCompetition->execute([$competitionId]);$freshStatus=$freshCompetition->fetchColumn();if(!$freshStatus||in_array($freshStatus,['finished','canceled'],true))throw new DomainException('Esta competicao esta encerrada ou foi excluida.');
    $matchDate=matchAgendaValidateSchedule($pdo,(string)$matchDate);
    if($status==='scheduled')matchAgendaAssertScheduleCapacity($pdo,$competitionId);

    $stmt = $pdo->prepare("
        INSERT INTO matches (competition_id, participant_a, participant_b, match_date, venue, round_name, status, lineup_mode, match_fee, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $competitionId > 0 ? $competitionId : null,
        $participantA,
        $participantB,
        $matchDate,
        trim((string)($_POST['venue'] ?? '')) ?: null,
        trim((string)($_POST['round_name'] ?? '')) ?: null,
        $status,
        $lineupMode,
        $matchFee,
        trim((string)($_POST['notes'] ?? '')) ?: null,
    ]);

    $matchId = (int)$pdo->lastInsertId();
    if($contributionInput!==null)financeTeamMatchContributionSave($pdo,$matchId,$contributionInput,(int)projectUser()['id']);
    if($status==='live'){$pdo->prepare('UPDATE matches SET started_at=? WHERE id=?')->execute([matchAgendaNow()->format('Y-m-d H:i:s'),$matchId]);}

    if (!$agendaNew && $competitionContext === 'internal' && $competitionType === 'training') {
        matchLineupSaveTrainingFieldSnapshot($pdo, $matchId, true);
        matchLineupSyncTrainingSnapshot($pdo, $matchId, true);
    } elseif (!$agendaNew) {
        matchLineupSaveFieldSnapshot($pdo, $matchId, true);
        matchLineupSyncTeamRosterSnapshot($pdo, $matchId, true);
    }

    if ($status === 'finished') {
        if ($competitionContext === 'internal' && $competitionType === 'training') {
            matchLineupSaveTrainingFieldSnapshot($pdo, $matchId);
        } else {
            matchLineupSaveFieldSnapshot($pdo, $matchId);
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Match creation failed: '.$e->getMessage());
    flash('error', $e instanceof DomainException?$e->getMessage():'Nao foi possivel criar a partida. Confira as formacoes de Meu Time.');
    redirect(PROJECT_URL . '/admin/competicoes/index.php');
}

flash('success', 'Partida criada.');
redirect(matchAgendaManagementHome($competitionId));
