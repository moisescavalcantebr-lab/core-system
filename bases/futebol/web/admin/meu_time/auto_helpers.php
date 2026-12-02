<?php
declare(strict_types=1);

/** Match players to compatible places, with a separate capacity for each team. */
function teamAutoMatch(array $options, array $places, array $quotas): array
{
    $options = array_filter($options);
    $ids = array_keys($options);
    $placeIds = array_keys($places);
    shuffle($ids);
    shuffle($placeIds);
    $next = 1;
    $playerNodes = $placeNodes = $teamNodes = [];
    foreach ($ids as $id) $playerNodes[$id] = $next++;
    foreach ($placeIds as $id) $placeNodes[$id] = $next++;
    $keys = array_keys($quotas);
    shuffle($keys);
    foreach ($keys as $key) $teamNodes[$key] = $next++;
    $sink = $next++;
    $edges = [];
    $adjacent = array_fill(0, $next, []);
    $add = static function (int $from, int $to, int $capacity) use (&$edges, &$adjacent): int {
        $index = count($edges);
        $edges[] = ['to' => $to, 'capacity' => $capacity];
        $edges[] = ['to' => $from, 'capacity' => 0];
        $adjacent[$from][] = $index;
        $adjacent[$to][] = $index + 1;
        return $index;
    };
    $choices = [];
    foreach ($ids as $id) {
        $add(0, $playerNodes[$id], 1);
        $candidates = $options[$id];
        shuffle($candidates);
        foreach ($candidates as $place) {
            if (isset($placeNodes[$place])) $choices[$id][$place] = $add($playerNodes[$id], $placeNodes[$place], 1);
        }
    }
    foreach ($placeIds as $id) $add($placeNodes[$id], $teamNodes[$places[$id]['team']], 1);
    foreach ($keys as $key) $add($teamNodes[$key], $sink, max(0, (int)$quotas[$key]));
    while (true) {
        $parent = array_fill(0, $next, -1);
        $parent[0] = -2;
        $queue = [0];
        for ($head = 0; $head < count($queue); $head++) {
            foreach ($adjacent[$queue[$head]] as $edge) {
                $to = $edges[$edge]['to'];
                if ($edges[$edge]['capacity'] <= 0 || $parent[$to] !== -1) continue;
                $parent[$to] = $edge;
                $queue[] = $to;
                if ($to === $sink) break 2;
            }
        }
        if ($parent[$sink] === -1) break;
        for ($node = $sink; $node !== 0; $node = $edges[$parent[$node] ^ 1]['to']) {
            $edges[$parent[$node]]['capacity']--;
            $edges[$parent[$node] ^ 1]['capacity']++;
        }
    }
    $matched = [];
    foreach ($choices as $id => $candidates) {
        foreach ($candidates as $place => $edge) {
            if ($edges[$edge]['capacity'] === 0) $matched[$id] = $place;
        }
    }
    return $matched;
}

/** Prefer equal final counts; preserve existing selections when equality is impossible. */
function teamAutoBalancedMatch(array $options, array $places, array $counts, int $limit): array
{
    $keys = array_keys($counts);
    if (count($keys) === 1) return teamAutoMatch($options, $places, [$keys[0] => max(0, $limit - $counts[$keys[0]])]);
    [$first, $second] = $keys;
    $targets = [];
    $eligible = count(array_filter($options));
    for ($a = $counts[$first]; $a <= $limit; $a++) {
        for ($b = $counts[$second]; $b <= $limit; $b++) {
            $needed = $a + $b - array_sum($counts);
            if ($needed <= $eligible && $needed <= count($places)) $targets[] = [$a, $b];
        }
    }
    shuffle($targets);
    usort($targets, static fn($a, $b) => (abs($a[0] - $a[1]) <=> abs($b[0] - $b[1])) ?: (array_sum($b) <=> array_sum($a)));
    foreach ($targets as [$a, $b]) {
        $quotas = [$first => $a - $counts[$first], $second => $b - $counts[$second]];
        if (array_sum($quotas) === 0) return [];
        $matched = teamAutoMatch($options, $places, $quotas);
        if (count($matched) === array_sum($quotas)) return $matched;
    }
    return [];
}

/** Plan only with the current primary position; legacy RES is not a field wildcard. */
function teamAutoPlan(array $players, array $team, array $resolved, array $keys): array
{
    $slots = teamFormationSlots($team);
    $positionSlots = $fieldOptions = $fieldPlaces = $counts = $occupied = [];
    foreach ($keys as $key) {
        $counts[$key] = count($resolved['teams'][$key]['players']);
        $occupied[$key] = $resolved['teams'][$key]['occupied'];
        foreach ($slots as $slot => $definition) {
            if (!isset($occupied[$key][$slot])) $fieldPlaces[$key.'|'.$slot] = $definition + ['team' => $key, 'role' => 'starter'];
        }
    }
    foreach ($players as $player) {
        $id = (int)$player['id'];
        if (isset($resolved['assigned'][$id]) || empty($player['position_code']) || teamIsReservePosition($player)) continue;
        $positionSlots[$id] = [];
        $position = preg_replace('/\d+$/', '', strtoupper(trim($player['position_code'])));
        foreach ($slots as $slot => $definition) {
            $fieldPosition = preg_replace('/\d+$/', '', strtoupper($definition['code']));
            if ($fieldPosition === $position) $positionSlots[$id][] = $slot;
        }
        foreach ($keys as $key) {
            foreach ($positionSlots[$id] as $slot) {
                if (isset($fieldPlaces[$key.'|'.$slot])) $fieldOptions[$id][] = $key.'|'.$slot;
            }
        }
    }
    $fieldMatch = teamAutoBalancedMatch($fieldOptions, $fieldPlaces, $counts, count($slots));
    $plan = [];
    foreach ($fieldMatch as $id => $place) {
        $selection = $fieldPlaces[$place];
        $occupied[$selection['team']][$selection['group'].':'.$selection['index']] = true;
        $plan[$id] = $selection;
    }
    $benchLimit = max(0, min(8, (int)($team['reserves_count'] ?? 7)));
    $benchPlaces = $benchOptions = $benchCounts = [];
    foreach ($keys as $key) {
        $benchCounts[$key] = count($resolved['teams'][$key]['reserves']);
        if ($benchCounts[$key] > $benchLimit) throw new DomainException('Revise os reservas excedentes antes de autoescalar.');
        for ($index = $benchCounts[$key]; $index < $benchLimit; $index++) {
            $benchPlaces[$key.'|bench:'.$index] = ['team' => $key, 'role' => 'reserve', 'group' => null, 'index' => null, 'code' => null];
        }
    }
    foreach ($positionSlots as $id => $candidates) {
        if (isset($plan[$id]) || !$candidates) continue;
        foreach ($keys as $key) {
            // Overflow goes to the bench only when this player's field positions are full.
            foreach ($candidates as $slot) if (!isset($occupied[$key][$slot])) continue 2;
            foreach ($benchPlaces as $place => $definition) if ($definition['team'] === $key) $benchOptions[$id][] = $place;
        }
    }
    foreach (teamAutoBalancedMatch($benchOptions, $benchPlaces, $benchCounts, $benchLimit) as $id => $place) $plan[$id] = $benchPlaces[$place];
    return $plan;
}
