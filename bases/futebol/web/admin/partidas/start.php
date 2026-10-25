<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/lineup_helpers.php';

requireProjectAdmin();
matchLineupEnsureSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo invalido');
}

csrf_verify();

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    flash('error', 'Partida invalida.');
    redirect(PROJECT_URL . '/admin/partidas/index.php');
}

$stmt = $pdo->prepare("
    SELECT m.*, c.context AS competition_context, c.type AS competition_type
    FROM matches m
    LEFT JOIN competitions c ON c.id = m.competition_id
    WHERE m.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$match = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$match) {
    flash('error', 'Partida nao encontrada.');
    redirect(PROJECT_URL . '/admin/partidas/index.php');
}

$redirectUrl = !empty($match['competition_id'])
    ? PROJECT_URL . '/admin/competicoes/view.php?id=' . (int)$match['competition_id']
    : PROJECT_URL . '/admin/partidas/index.php';

if(matchAgendaApplies($match)){try{matchAgendaAction($pdo,$id,'start');flash('success','Partida iniciada.');}catch(DomainException $e){flash('error',$e->getMessage());redirect(PROJECT_URL.'/admin/partidas/lineup.php?id='.$id);}redirect(PROJECT_URL.'/admin/partidas/index.php');}

if (($match['status'] ?? '') !== 'scheduled') {
    flash('error', 'Apenas partidas agendadas podem ser iniciadas.');
    redirect($redirectUrl);
}

try{matchAgendaLock($pdo);$current=matchAgendaGet($pdo,$id,true);if(($current['status']??'')!=='scheduled')throw new DomainException('A partida mudou. Reabra Partidas.');matchAgendaRequireNext($pdo,$id);
$stmt = $pdo->prepare("SELECT COUNT(*) FROM matches WHERE status = 'live' AND id <> ?");
$stmt->execute([$id]);
if ((int)$stmt->fetchColumn() > 0) {
    flash('error', 'Ja existe uma partida em andamento. Finalize a partida aberta antes de iniciar outra.');
    redirect($redirectUrl);
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM match_lineup WHERE match_id = ?");
$stmt->execute([$id]);
if ((int)$stmt->fetchColumn() === 0) {
    if (($match['competition_context'] ?? '') === 'internal' && ($match['competition_type'] ?? '') === 'training') {
        matchLineupSaveTrainingFieldSnapshot($pdo, $id);
        matchLineupSyncTrainingSnapshot($pdo, $id);
    } else {
        matchLineupSaveFieldSnapshot($pdo, $id);
        matchLineupSyncTeamRosterSnapshot($pdo, $id);
    }
}

$stmt = $pdo->prepare("UPDATE matches SET status = 'live',started_at=? WHERE id = ?");
$stmt->execute([matchAgendaNow()->format('Y-m-d H:i:s'),$id]);
$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error',$e instanceof DomainException?$e->getMessage():'Nao foi possivel iniciar.');redirect(PROJECT_URL.'/admin/partidas/index.php');}

flash('success', 'Partida iniciada.');
redirect(PROJECT_URL . '/admin/partidas/index.php');
