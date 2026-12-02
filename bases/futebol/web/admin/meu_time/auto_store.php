<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
requireProjectAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Metodo invalido'); }
csrf_verify();
require_once __DIR__.'/formations_helpers.php';
require_once __DIR__.'/lineup_helpers.php';
require_once __DIR__.'/auto_helpers.php';
teamEnsureFormationsSchema($pdo);
$target = (string)($_POST['target'] ?? '');
$action = (string)($_POST['action'] ?? 'auto');
if (!in_array($action, ['auto', 'clear'], true)) { http_response_code(422); exit('Acao invalida.'); }
if (!in_array($target, ['time_1', 'time_2', 'both'], true)) { http_response_code(422); exit('Time invalido.'); }
$pdo->beginTransaction();
try {
    $team = teamUsableFormations($pdo->query('SELECT * FROM team_profile WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC) ?: []);
    if ($target !== 'time_1' && (int)($team['formations_count'] ?? 1) !== 2) throw new DomainException('Ative o segundo time para usar esta opcao.');
    $keys = $target === 'both' ? ['time_1', 'time_2'] : [$target];
    if ($action === 'clear') {
        $query = $pdo->prepare("UPDATE team_roster SET status='inactive',selection_role='starter',slot_group=NULL,slot_index=NULL,field_position_code=NULL WHERE team_key IN (".implode(',',array_fill(0,count($keys),'?')).")");
        $query->execute($keys);
        $message = 'Escalacao removida. Titulares e reservas voltaram aos disponiveis.';
    } else {
    $players = $pdo->query("SELECT p.id, pp.code position_code, pp.name position_name, pp.group_key FROM players p
        LEFT JOIN player_positions pp ON pp.id=p.position_id AND pp.status='active' WHERE p.status='active' ORDER BY p.id FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);
    $resolved = teamResolveFormationRoster(teamLoadFormationRoster($pdo), $team);
    $plan = teamAutoPlan($players, $team, $resolved, $keys);
    $save = $pdo->prepare("INSERT INTO team_roster(player_id,team_key,status,selection_role,slot_group,slot_index,field_position_code)
        VALUES (?,?,'active',?,?,?,?) ON DUPLICATE KEY UPDATE team_key=VALUES(team_key),status='active',selection_role=VALUES(selection_role),
        slot_group=VALUES(slot_group),slot_index=VALUES(slot_index),field_position_code=VALUES(field_position_code)");
    foreach ($plan as $id => $selection) $save->execute([$id, $selection['team'], $selection['role'], $selection['group'], $selection['index'], $selection['code']]);
    $message = $plan ? 'Autoescalacao concluida: '.count($plan).' jogador(es) adicionado(s). As escolhas anteriores foram mantidas.' : 'Nenhum jogador disponivel pode ser adicionado respeitando as posicoes, os limites e o equilibrio dos times.';
    }
    $pdo->commit();
    flash('success', $message);
} catch (DomainException $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash('error', $error->getMessage());
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
}
redirect(PROJECT_URL.'/admin/meu_time/index.php');
