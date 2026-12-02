<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
requireProjectAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Metodo invalido'); }
csrf_verify();
require_once __DIR__.'/formations_helpers.php';
require_once __DIR__.'/lineup_helpers.php';
teamEnsureFormationsSchema($pdo);
$playerId = (int)($_POST['player_id'] ?? 0);
$key = (string)($_POST['team_key'] ?? 'time_1');
$action = (string)($_POST['action'] ?? 'reserve');
if ($playerId <= 0 || !in_array($key,['time_1','time_2'],true) || !in_array($action,['reserve','remove'],true)) {
    http_response_code(422); exit('Dados invalidos.');
}
$pdo->beginTransaction();
try {
    $team = teamUsableFormations($pdo->query('SELECT * FROM team_profile WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC) ?: []);
    if ($key === 'time_2' && (int)($team['formations_count'] ?? 1) !== 2) throw new DomainException('Ative o segundo time antes de escolher seus reservas.');
    $query=$pdo->prepare("SELECT id FROM players WHERE id=? AND status='active' FOR UPDATE");
    $query->execute([$playerId]);
    if (!$query->fetchColumn()) throw new DomainException('Apenas jogadores ativos podem entrar no banco.');
    if ($action === 'remove') {
        $pdo->prepare("UPDATE team_roster SET status='inactive',selection_role='starter',slot_group=NULL,slot_index=NULL,field_position_code=NULL WHERE player_id=? AND team_key=? AND selection_role='reserve'")->execute([$playerId,$key]);
    } else {
        $resolved=teamResolveFormationRoster(teamLoadFormationRoster($pdo),$team);
        if (isset($resolved['assigned'][$playerId]) && !isset($resolved['benched'][$playerId])) throw new DomainException('Retire o jogador do campo antes de coloca-lo no banco.');
        $limit=max(0,min(8,(int)($team['reserves_count']??7)));
        $members=array_filter($resolved['teams'][$key]['reserves'],static fn($member)=>(int)$member['player_id']!==$playerId);
        if (count($members)>=$limit) throw new DomainException($limit===0?'O banco esta desativado nas configuracoes de Meu Time.':'Banco completo para este time.');
        $pdo->prepare("INSERT INTO team_roster(player_id,team_key,status,selection_role,slot_group,slot_index,field_position_code) VALUES (?,?,'active','reserve',NULL,NULL,NULL)
            ON DUPLICATE KEY UPDATE team_key=VALUES(team_key),status='active',selection_role='reserve',slot_group=NULL,slot_index=NULL,field_position_code=NULL")->execute([$playerId,$key]);
    }
    $pdo->commit();
    flash('success',$action==='remove'?'Jogador voltou aos disponiveis.':'Reserva definido para '.teamFormationName($team,$key).'.');
} catch (DomainException $error) {
    $pdo->rollBack(); flash('error',$error->getMessage());
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
}
redirect(PROJECT_URL.'/admin/meu_time/index.php');
