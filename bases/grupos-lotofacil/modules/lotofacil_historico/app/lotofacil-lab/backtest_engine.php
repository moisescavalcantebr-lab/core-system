<?php
declare(strict_types=1);

require_once __DIR__ . '/evolution.php';
require_once __DIR__ . '/virtual_candidates.php';

function lotBacktestRandomizer(int $seed, int $contest, string $stream): Random\Randomizer
{
    $derivedSeed = (int) hexdec(substr(hash('sha256', "$seed:$contest:$stream"), 0, 8));
    return new Random\Randomizer(new Random\Engine\Mt19937($derivedSeed));
}

function lotBacktestSample(int $seed, int $contest, string $stream, int $count): array
{
    $rng = lotBacktestRandomizer($seed, $contest, $stream);
    $pool = range(1, 25);
    $samples = [];
    while (count($samples) < $count) {
        $numbers = array_slice($rng->shuffleArray($pool), 0, 15);
        sort($numbers, SORT_NUMERIC);
        $samples[implode(' ', $numbers)] = $numbers;
    }
    return array_values($samples);
}

function lotBacktestGenerate(array $history, int $target, array $config): array
{
    $reference = $target - 1;
    if (!$history || max(array_keys($history)) !== $reference) {
        throw new DomainException('A geração exige histórico encerrado no concurso imediatamente anterior.');
    }
    $values = lotLabAnalyze($history, $reference, [$config['window']])[0]['valores'];
    $frequencies = [];
    foreach ($values as $value) {
        $frequencies[$value['indicador']][$value['valor']] = $value['observada_pct'] ?? 0.0;
    }
    $peaks = array_map('max', $frequencies);
    $previous = $history[$reference];
    $candidates = [];
    foreach (lotBacktestSample($config['seed'], $target, 'indicadores', $config['candidates']) as $index => $game) {
        $frequency = 0.0;
        $odd = 0;
        foreach ($game as $number) {
            $frequency += $frequencies['frequencia'][$number];
            $odd += $number % 2;
        }
        $score = 0.25 * (
            $frequency / (15 * $peaks['frequencia'])
            + $frequencies['impares'][$odd] / $peaks['impares']
            + $frequencies['repetidas'][count(array_intersect($game, $previous))] / $peaks['repetidas']
            + $frequencies['soma'][array_sum($game)] / $peaks['soma']
        );
        $candidates[] = ['numbers' => $game, 'score' => $score, 'index' => $index];
    }
    usort($candidates, static fn (array $a, array $b): int => ($b['score'] <=> $a['score']) ?: ($a['index'] <=> $b['index']));
    return [
        'indicadores' => array_column(array_slice($candidates, 0, $config['tickets']), 'numbers'),
        'aleatorio' => lotBacktestSample($config['seed'], $target, 'controle', $config['tickets']),
    ];
}

function lotBacktestChronologicalGames(array $state, int $target, array $config): array
{
    if ($state['referencia'] !== $target - 1 || $state['dezenas'] === null) {
        throw new DomainException('A geração exige histórico encerrado no concurso imediatamente anterior.');
    }
    $profiles = [];
    foreach ($state['parametros'] as $id => $parameter) {
        if (!str_starts_with($id, 'perfil:')) {
            continue;
        }
        $values = array_map('intval', array_slice(explode(':', $id), 1));
        if (lotVirtualMatches(array_combine(['impares', 'repetidas', 'soma'], $values))) {
            $profiles[implode(':', $values)] = count($parameter['ocorrencias']);
        }
    }
    if ($profiles === []) {
        throw new DomainException('O histórico anterior não contém perfis nas faixas de geração.');
    }
    ksort($profiles, SORT_STRING);
    arsort($profiles, SORT_NUMERIC);
    $modal = array_key_first($profiles);
    $games = [];
    foreach (['perfil_unico', 'indicadores', 'variados_limite'] as $strategy) {
        $stream = $strategy === 'variados_limite' ? 'indicadores' : $strategy;
        $rng = lotBacktestRandomizer($config['seed'], $target, $stream);
        $games[$strategy] = lotBacktestFilteredGames($rng, $state['dezenas'], $config['tickets'],
            $strategy === 'perfil_unico' ? $modal : null,
            $strategy === 'variados_limite' ? $config['limite_sobreposicao'] : null);
    }
    $games['aleatorio'] = lotBacktestSample($config['seed'], $target, 'controle', $config['tickets']);
    return $games;
}

function lotBacktestFilteredGames(Random\Randomizer $rng, array $previous, int $count, ?string $profile, ?int $limit): array
{
    $pool = range(1, 25);
    $game = [];
    $profiles = [];
    for ($attempt = 0; $attempt < 500000 && count($game) < $count; $attempt++) {
        $numbers = array_slice($rng->shuffleArray($pool), 0, 15);
        $metrics = lotVirtualMeasure($numbers, $previous);
        if (!lotVirtualMatches($metrics)) {
            continue;
        }
        $id = implode(':', $metrics);
        if (($profile !== null && $id !== $profile) || ($profile === null && isset($profiles[$id]))) {
            continue;
        }
        if ($limit !== null && array_filter($game, static fn (array $other): bool =>
            count(array_intersect($numbers, $other)) > $limit) !== []) {
            continue;
        }
        sort($numbers, SORT_NUMERIC);
        $game[implode(' ', $numbers)] = $numbers;
        $profiles[$id] = true;
    }
    if (count($game) !== $count) {
        throw new DomainException('Não foi possível gerar um lote completo nas condições do backtesting.');
    }
    return array_values($game);
}

function lotBacktestOverlap(array $games): array
{
    $sum = $pairs = $maximum = 0;
    foreach ($games as $index => $game) {
        for ($other = 0; $other < $index; $other++) {
            $shared = count(array_intersect($game, $games[$other]));
            $sum += $shared;
            $pairs++;
            $maximum = max($maximum, $shared);
        }
    }
    return ['soma' => $sum, 'pares' => $pairs, 'maxima' => $maximum];
}

function lotBacktestSummarize(array $byContest, array $overlaps = []): array
{
    $summary = [];
    foreach (array_keys(reset($byContest)) as $strategy) {
        $counts = array_fill_keys(range(5, 15), 0);
        $coverage = array_fill_keys(range(11, 15), 0);
        $any = 0;
        foreach ($byContest as $contest) {
            foreach ($contest[$strategy] as $hits) {
                $counts[$hits]++;
            }
            foreach (array_unique($contest[$strategy]) as $hits) {
                if ($hits >= 11) {
                    $coverage[$hits]++;
                }
            }
            $any += (int) (max($contest[$strategy]) >= 11);
        }
        $total = array_sum($counts);
        $mean = 0.0;
        $variance = 0.0;
        foreach ($counts as $hits => $count) {
            $mean += $hits * $count / $total;
        }
        foreach ($counts as $hits => $count) {
            $variance += ($hits - $mean) ** 2 * $count / $total;
        }
        $summary[$strategy] = [
            'cartelas' => $total, 'media' => $mean, 'desvio_padrao' => sqrt($variance),
            'distribuicao' => $counts, 'taxa_11_a_15_pct' => array_map(
                static fn (int $count): float => 100 * $count / $total,
                array_slice($counts, 6, null, true)
            ),
        ];
        $overlap = $overlaps[$strategy] ?? ['pares' => 0, 'soma' => 0, 'maxima' => 0];
        $summary[$strategy] += [
            'concursos_por_faixa_exata' => $coverage, 'concursos_com_11_ou_mais' => $any,
            'cobertura_11_ou_mais_pct' => 100 * $any / count($byContest),
            'sobreposicao_media' => $overlap['pares'] ? $overlap['soma'] / $overlap['pares'] : null,
            'sobreposicao_maxima' => $overlap['pares'] ? $overlap['maxima'] : null,
        ];
    }
    $differences = [];
    foreach ($byContest as $contest) {
        $tickets = count($contest['aleatorio']);
        $differences[] = (array_sum($contest['indicadores']) - array_sum($contest['aleatorio'])) / $tickets;
    }
    $meanDelta = array_sum($differences) / count($differences);

    // Moving-block bootstrap of paired differences, keeping neighboring contests together.
    $block = min(25, count($differences));
    $rng = new Random\Randomizer(new Random\Engine\Mt19937(25));
    $bootstrap = [];
    for ($rep = 0; $rep < 1000; $rep++) {
        $sum = 0.0;
        $remaining = count($differences);
        while ($remaining > 0) {
            $start = $rng->getInt(0, count($differences) - $block);
            $size = min($block, $remaining);
            $sum += array_sum(array_slice($differences, $start, $size));
            $remaining -= $size;
        }
        $bootstrap[] = $sum / count($differences);
    }
    sort($bootstrap, SORT_NUMERIC);
    return $summary + ['diferenca_media_pareada' => $meanDelta, 'ic95_aproximado' => [$bootstrap[25], $bootstrap[974]]];
}
