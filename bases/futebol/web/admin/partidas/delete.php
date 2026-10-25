<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';

$classificationFieldsPath = __DIR__ . '/../classificacao/fields.php';
$classificationEnabled = is_file(PROJECT_PATH . '/modules/classificacao/module.json')
    && is_file($classificationFieldsPath);

if ($classificationEnabled) {
    require_once $classificationFieldsPath;
}

requireProjectAdmin();
require_once __DIR__.'/lineup_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo invalido');
}

csrf_verify();
matchLineupEnsureSchema($pdo);

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    flash('error', 'Partida invalida.');
    redirect(PROJECT_URL . '/admin/partidas/index.php');
}

$stmt = $pdo->prepare("
    SELECT m.id, m.competition_id, c.context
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

$agendaMatch=matchAgendaGet($pdo,$id);if(($agendaMatch['status']??'')==='review'||(matchAgendaApplies($agendaMatch)&&($agendaMatch['status']!=='scheduled'))){flash('error','Revise e finalize esta partida. Jogos em andamento ou encerrados ficam preservados.');redirect(PROJECT_URL.'/admin/partidas/index.php');}
$competitionId = (int)($match['competition_id'] ?? 0);
$redirectUrl = $competitionId > 0
    ? PROJECT_URL . '/admin/competicoes/view.php?id=' . $competitionId
    : PROJECT_URL . '/admin/partidas/index.php';

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM match_confirmations WHERE match_id = ? AND finance_entry_id IS NOT NULL");
    $stmt->execute([$id]);

    if ((int)$stmt->fetchColumn() > 0 || matchLineupHasActivityFinance($pdo,$id)) {
        flash('error', 'Esta partida possui pagamento financeiro vinculado e nao pode ser apagada.');
        redirect($redirectUrl);
    }
} catch (Throwable $e) {
    // Se a tabela ainda nao existir em uma base antiga, segue o fluxo normal.
}

if(matchAgendaApplies($agendaMatch)){
    matchAgendaLock($pdo);$fresh=matchAgendaGet($pdo,$id,true);
    if(!$fresh||$fresh['status']!=='scheduled'){$pdo->rollBack();flash('error','A partida mudou. Reabra a agenda antes de excluir.');redirect(PROJECT_URL.'/admin/partidas/index.php');}
}else{$pdo->beginTransaction();$lock=$pdo->prepare('SELECT id FROM matches WHERE id=? FOR UPDATE');$lock->execute([$id]);}

try {
    if(matchLineupHasActivityFinance($pdo,$id))throw new DomainException('Partida com vinculo financeiro preservada.');
    foreach ([
        'match_attendance',
        'match_lineup',
        'match_confirmation_logs',
        'match_confirmations',
        'statistic_records',
        'lineup_sheets',
        'scoreboards',
        'result_sets',
    ] as $table) {
        try {
            $stmt = $pdo->prepare("DELETE FROM {$table} WHERE match_id = ?");
            $stmt->execute([$id]);
        } catch (Throwable $e) {
            continue;
        }
    }

    $stmt = $pdo->prepare("DELETE FROM matches WHERE id = ?");
    $stmt->execute([$id]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    flash('error', 'Nao foi possivel apagar a partida.');
    redirect($redirectUrl);
}

if ($competitionId > 0 && ($match['context'] ?? '') === 'internal' && $classificationEnabled && function_exists('classificationRebuildInternalCompetition')) {
    classificationRebuildInternalCompetition($pdo, $competitionId);
}

flash('success', 'Partida apagada.');
redirect($redirectUrl);
