<?php
declare(strict_types=1);

/** Read-only ranking: actual attendance in finished friendly games, among active players. */
function playerParticipationRanking(PDO $pdo): ?array
{
    if (!function_exists('footballPlanIsFree') || !footballPlanIsFree()) return null;
    foreach (['matches', 'match_attendance', 'competitions'] as $table) {
        $query = $pdo->prepare('SHOW TABLES LIKE ?');
        $query->execute([$table]);
        if (!$query->fetchColumn()) return null;
    }
    $rows = $pdo->query("SELECT p.id, COUNT(DISTINCT eligible.match_id) AS participations
        FROM players p
        LEFT JOIN (
            SELECT a.player_id, a.match_id FROM match_attendance a
            JOIN matches m ON m.id=a.match_id AND m.status='finished'
            JOIN competitions c ON c.id=m.competition_id AND c.type='friendly' AND c.context='external'
            WHERE a.status='present'
        ) eligible ON eligible.player_id=p.id
        WHERE p.status='active'
        GROUP BY p.id ORDER BY participations DESC, p.id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $result = []; $previous = null; $position = null;
    foreach ($rows as $index => $row) {
        $count = (int)$row['participations'];
        if ($count !== $previous) $position = $index + 1;
        $result[(int)$row['id']] = ['count'=>$count, 'position'=>$count > 0 ? $position : null];
        $previous = $count;
    }
    return $result;
}
