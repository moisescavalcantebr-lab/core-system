<?php
declare(strict_types=1);

const LOT_VIRTUAL_RANGES = ['impares' => [7, 9], 'repetidas' => [8, 10], 'soma' => [175, 215]];
const LOT_VIRTUAL_STRATEGY_VERSION = 3;

function lotVirtualMeasure(array $numbers, array $previous): array
{
    $odd = count(array_filter($numbers, static fn (int $number): bool => $number % 2 === 1));
    return ['impares' => $odd, 'repetidas' => count(array_intersect($numbers, $previous)), 'soma' => array_sum($numbers)];
}

function lotVirtualMatches(array $metrics): bool
{
    foreach (LOT_VIRTUAL_RANGES as $metric => [$min, $max]) {
        if ($metrics[$metric] < $min || $metrics[$metric] > $max) {
            return false;
        }
    }
    return true;
}

function lotVirtualCandidates(
    array $previous, array $existing, array $modes, int $tickets, ?string $manual, ?int $seed = null
): array
{
    $used = array_fill_keys($existing, true);
    $games = [];
    $rng = $seed === null ? new Random\Randomizer()
        : new Random\Randomizer(new Random\Engine\Mt19937($seed));
    $pool = range(1, 25);
    foreach ($modes as $mode) {
        $games[$mode] = [];
        if ($mode === 'manual') {
            $numberString = lotNumbers($manual ?? '');
            if (isset($used[$numberString])) {
                throw new DomainException('Esta combinação já existe neste concurso.');
            }
            $games[$mode][] = $numberString;
            continue;
        }
        for ($attempt = 0; $attempt < 10000 && count($games[$mode]) < $tickets; $attempt++) {
            $numbers = array_slice($rng->shuffleArray($pool), 0, 15);
            if ($mode === 'indicadores' && !lotVirtualMatches(lotVirtualMeasure($numbers, $previous))) {
                continue;
            }
            $numberString = lotNumbers(implode(' ', $numbers));
            if (isset($used[$numberString])) {
                continue;
            }
            $used[$numberString] = true;
            $games[$mode][] = $numberString;
        }
        if (count($games[$mode]) !== $tickets) {
            throw new DomainException('Não foi possível completar o lote com cartelas distintas dentro do limite de tentativas.');
        }
    }
    return $games;
}
