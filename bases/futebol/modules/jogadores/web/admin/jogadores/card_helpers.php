<?php
declare(strict_types=1);

function playerCardFormationState(PDO $pdo): ?array
{
    $helper = __DIR__ . '/../meu_time/lineup_helpers.php';
    if (!is_file($helper)) return null;
    foreach (['team_profile', 'team_roster'] as $table) {
        $query = $pdo->prepare('SHOW TABLES LIKE ?');
        $query->execute([$table]);
        if (!$query->fetchColumn()) return null;
    }
    try {
        require_once $helper;
        $team = $pdo->query('SELECT * FROM team_profile WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        if (!$team) return null;
        $resolved = teamResolveFormationRoster(teamLoadFormationRoster($pdo), $team);
        $labels = []; $roles = [];
        foreach ($resolved['teams'] as $key => $formation) {
            $name = trim((string)($team[$key.'_name'] ?? '')) ?: ($key === 'time_1' ? 'Time 1' : 'Time 2');
            foreach (['players'=>'Titular','reserves'=>'Reserva'] as $group=>$role) {
                foreach ($formation[$group] as $player) {
                    $id=(int)$player['player_id']; $labels[$id]=$name; $roles[$id]=$role;
                }
            }
        }
        return ['labels'=>$labels,'roles'=>$roles];
    } catch (PDOException $e) {
        error_log('Player formation labels unavailable: '.$e->getMessage());
        return null;
    }
}

function playerCardFormationLabels(PDO $pdo): ?array
{
    return playerCardFormationState($pdo)['labels'] ?? null;
}

function playerCardPosition(array $player): string
{
    $name = trim((string)($player['position_name'] ?? $player['position'] ?? ''));
    if ($name === '') return 'Sem posição';
    return preg_replace('/^(Goleiro|Zagueiro|Lateral Esquerdo|Lateral Direito|Volante|Meia Atacante|Ponta Esquerda|Ponta Direita|Atacante) \d+$/u', '$1', $name) ?? $name;
}
