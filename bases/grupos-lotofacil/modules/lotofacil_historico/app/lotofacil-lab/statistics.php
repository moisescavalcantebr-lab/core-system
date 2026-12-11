<?php
declare(strict_types=1);

function lotLabChoose(int $n, int $k): int
{
    if ($k < 0 || $k > $n) {
        return 0;
    }
    $result = 1;
    for ($i = 1; $i <= $k; $i++) {
        $result = intdiv($result * ($n - $i + 1), $i);
    }
    return $result;
}

function lotLabExpected(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $total = lotLabChoose(25, 15);
    $expected = ['frequencia' => array_fill_keys(range(1, 25), 0.6)];
    foreach (range(2, 13) as $odd) {
        $probability = lotLabChoose(13, $odd) * lotLabChoose(12, 15 - $odd) / $total;
        $expected['impares'][$odd] = $probability;
        $expected['pares'][15 - $odd] = $probability;
    }
    foreach (range(5, 15) as $repeated) {
        $expected['repetidas'][$repeated] = lotLabChoose(15, $repeated) * lotLabChoose(10, 15 - $repeated) / $total;
    }

    $ways = array_fill(0, 16, []);
    $ways[0][0] = 1;
    foreach (range(1, 25) as $number) {
        for ($size = min(15, $number); $size >= 1; $size--) {
            foreach ($ways[$size - 1] as $sum => $count) {
                $next = $sum + $number;
                $ways[$size][$next] = ($ways[$size][$next] ?? 0) + $count;
            }
        }
    }
    foreach ($ways[15] as $sum => $count) {
        $expected['soma'][$sum] = $count / $total;
    }
    return $cached = $expected;
}

function lotLabParameterValues(array $numbers, ?array $previous): array
{
    $odd = count(array_filter($numbers, static fn (int $number): bool => $number % 2 === 1));
    return [
        'impares' => $odd,
        'soma' => array_sum($numbers),
        'repetidas' => $previous === null ? null : count(array_intersect($numbers, $previous)),
    ];
}

function lotLabAnalyze(array $draws, int $reference, array $sizes = [10, 50, 100, 500, 1000, 0]): array
{
    $expected = lotLabExpected();
    $windows = [];
    foreach ($sizes as $window) {
        $start = $window === 0 ? 1 : max(1, $reference - $window + 1);
        $counts = array_map(static fn (array $values): array => array_fill_keys(array_keys($values), 0), $expected);
        $valid = 0;
        $pairs = 0;
        for ($contest = $start; $contest <= $reference; $contest++) {
            if (!isset($draws[$contest])) {
                continue;
            }
            $numbers = $draws[$contest];
            foreach ($numbers as $number) {
                $counts['frequencia'][$number]++;
            }
            $parameters = lotLabParameterValues($numbers, $draws[$contest - 1] ?? null);
            $odd = $parameters['impares'];
            $counts['impares'][$odd]++;
            $counts['pares'][15 - $odd]++;
            $counts['soma'][$parameters['soma']]++;
            $valid++;
            if ($parameters['repetidas'] !== null) {
                $counts['repetidas'][$parameters['repetidas']]++;
                $pairs++;
            }
        }
        $values = [];
        foreach ($counts as $metric => $distribution) {
            ksort($distribution);
            $denominator = $metric === 'repetidas' ? $pairs : $valid;
            foreach ($distribution as $value => $count) {
                $observed = $denominator ? 100 * $count / $denominator : null;
                $theoretical = 100 * $expected[$metric][$value];
                $values[] = [
                    'indicador' => $metric, 'valor' => $value, 'ocorrencias' => $count,
                    'denominador' => $denominator, 'observada_pct' => $observed,
                    'teorica_pct' => $theoretical, 'diferenca_pp' => $observed === null ? null : $observed - $theoretical,
                ];
            }
        }
        $windows[] = ['janela' => $window, 'inicio' => $start, 'concursos_validos' => $valid,
            'lacunas' => $reference - $start + 1 - $valid, 'pares_consecutivos' => $pairs, 'valores' => $values];
    }
    return $windows;
}
