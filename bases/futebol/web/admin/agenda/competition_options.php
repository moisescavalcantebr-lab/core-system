<?php
declare(strict_types=1);

/** Resolve each scheduling category to its current open workspace. */
function footballAgendaCurrentCompetitions(PDO $pdo): array
{
    $labels = ['friendly'=>'Amistoso','training'=>'Treino','championship'=>'Campeonato'];
    $rows = $pdo->query("SELECT id,name,type,context,status FROM competitions WHERE status IN ('active','draft') AND ((context='external' AND type IN ('friendly','championship')) OR (context='internal' AND type='training')) ORDER BY CASE status WHEN 'active' THEN 0 ELSE 1 END,id DESC")->fetchAll(PDO::FETCH_ASSOC);
    $current = [];
    foreach ($rows as $row) {
        $type = $row['type'];
        if (matchAgendaFree() && $type !== 'friendly') continue;
        if ($type === 'training' && !competitionTrainingAvailable($pdo)) continue;
        if (!isset($current[$type])) $current[$type] = $row + ['label'=>$labels[$type]];
        // Friendly and training use the permanent workspace when it exists.
        if ($type !== 'championship' && mb_strtolower(trim($row['name'])) === mb_strtolower($labels[$type])) $current[$type] = $row + ['label'=>$labels[$type]];
    }
    return array_values(array_intersect_key(array_replace(array_fill_keys(array_keys($labels), null), $current), $current));
}
