<?php
declare(strict_types=1);
require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/lineup_helpers.php';
requireProjectAdmin();
matchLineupEnsureSchema($pdo);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Metodo invalido'); }
csrf_verify();
$matchId = (int)($_GET['id'] ?? 0);
$playerId = (int)($_POST['player_id'] ?? 0);
$selection = (string)($_POST['selection'] ?? 'auto');
$overridePositionId = ($_POST['override_position_id'] ?? '') !== '' ? (int)$_POST['override_position_id'] : null;
if ($matchId <= 0 || $playerId <= 0 || !in_array($selection, ['auto', 'starter', 'reserve'], true)) {
    flash('error', 'Dados invalidos.');
    redirect(PROJECT_URL . '/admin/partidas/index.php');
}
matchAgendaEditGuard($pdo, $matchId);
if (!$pdo->inTransaction()) $pdo->beginTransaction();
try {
    $match = matchAgendaGet($pdo, $matchId, true);
    if (!$match || ($selection !== 'auto' && $match['status'] !== 'scheduled')) {
        throw new DomainException('Ajuste a convocacao antes de iniciar a partida.');
    }
    matchLineupAssertEligibleAddition($pdo,$matchId,$playerId);
    $query = $pdo->prepare("SELECT id FROM players WHERE id=? AND status='active'");
    $query->execute([$playerId]);
    if (!$query->fetchColumn()) throw new DomainException('Jogador indisponivel para esta partida.');
    $training=matchAgendaTraining($match);
    $trainingTeam=(string)($_POST['lineup_team']??'team_1');
    if ($training && !in_array($trainingTeam,['team_1','team_2'],true)) throw new DomainException('Time invalido.');
    if ($selection !== 'auto' && ($match['competition_context'] ?? '') === 'internal' && !$training) {
        throw new DomainException('Use a distribuicao dos dois times para ajustar este treino.');
    }
    if ($selection === 'reserve' && !$training) {
        $team = $pdo->query('SELECT reserves_count FROM team_profile WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC) ?: [];
        $limit = max(0, min(8, (int)($team['reserves_count'] ?? 7)));
        $query = $pdo->prepare("SELECT COUNT(*) FROM match_lineup WHERE match_id=? AND status='reserve' AND player_id<>?");
        $query->execute([$matchId, $playerId]);
        if ((int)$query->fetchColumn() >= $limit) {
            throw new DomainException($limit === 0 ? 'O banco esta desativado. Ajuste a quantidade de reservas em Configurar Time.' : 'Banco completo. Retire um reserva ou ajuste a quantidade em Configurar Time.');
        }
    }
    // Choosing a place does not change existing payment data or finance links.
    $query = $pdo->prepare("INSERT INTO match_confirmations(match_id,player_id,status,payment_status,confirmed_at)
        VALUES (?,?,'confirmed','not_required',NOW())
        ON DUPLICATE KEY UPDATE status='confirmed',confirmed_at=COALESCE(confirmed_at,NOW())");
    $query->execute([$matchId, $playerId]);
    if ($training) {
        require_once __DIR__.'/training_helpers.php';
        $status=trainingAssignPlayer($pdo,$match,$playerId,$trainingTeam,$selection,$overridePositionId);
    } elseif ($selection === 'reserve') {
        matchLineupSavePlayer($pdo, $matchId, $playerId, 'reserve', null, null, null, 'team_1');
        $status = 'reserve';
    } else {
        $status = matchLineupAssignConfirmedPlayer($pdo, $matchId, $playerId, $overridePositionId, true, $selection === 'starter');
        if ($selection === 'starter' && $status !== 'starter') {
            throw new DomainException('Nao ha vaga compativel no campo. Escolha outra posicao ou libere uma vaga; o jogador foi mantido como estava.');
        }
    }
    $pdo->commit();
    flash('success', $status === 'starter' ? 'Jogador colocado no campo.' : 'Jogador colocado no banco.');
} catch (DomainException $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash('error', $error->getMessage());
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
}
redirect(PROJECT_URL . '/admin/partidas/lineup.php?id=' . $matchId);
