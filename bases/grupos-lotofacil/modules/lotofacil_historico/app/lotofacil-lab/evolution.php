<?php
declare(strict_types=1);

require_once __DIR__ . '/statistics.php';

const LOT_LAB_EVOLUTION_CATALOG_VERSION = 1;

function lotLabEvolutionParameters(array $numbers, ?array $previous): array
{
    $values = lotLabParameterValues($numbers, $previous);
    $ids = array_map(static fn (int $number): string => sprintf('frequencia:%02d', $number), $numbers);
    $ids[] = 'impares:' . $values['impares'];
    $ids[] = 'soma:' . $values['soma'];
    if ($values['repetidas'] !== null) {
        $ids[] = 'repetidas:' . $values['repetidas'];
        $ids[] = sprintf('perfil:%d:%d:%d', $values['impares'], $values['repetidas'], $values['soma']);
    }
    sort($ids, SORT_STRING);
    return $ids;
}

function lotLabEvolutionInitialState(): array
{
    return ['referencia' => 0, 'parametros' => [], 'anteriores' => [], 'acima' => [], 'dezenas' => null];
}

function lotLabEvolutionAdvance(array &$state, int $contest, array $numbers): array
{
    if ($contest !== $state['referencia'] + 1) {
        throw new DomainException("Concurso fora da sequência: $contest.");
    }

    $parameters = &$state['parametros'];
    $above = &$state['acima'];
    $previousIds = $state['anteriores'];
    $previous = $state['dezenas'];
    if (count($numbers) !== 15 || count(array_unique($numbers)) !== 15
        || array_diff($numbers, range(1, 25)) !== []) {
        throw new DomainException("Resultado ausente ou inválido no concurso $contest.");
    }
    $ids = array_fill_keys(lotLabEvolutionParameters($numbers, $previous), true);
    $events = ['primeiros' => [], 'mantidos' => [], 'interrompidos' => [],
        'retornos' => [], 'acima_de_10_pct' => [], 'deixaram_10_pct' => []];

    foreach (array_diff_key($previousIds, $ids) as $id => $unused) {
        $events['interrompidos'][] = $id;
        $parameters[$id]['interrupcoes']++;
    }

    foreach ($ids as $id => $unused) {
        $comparative = str_starts_with($id, 'repetidas:') || str_starts_with($id, 'perfil:');
        $parameters[$id] ??= [
            'elegivel_desde' => $comparative ? 2 : 1, 'ocorrencias' => [],
            'maior_sequencia_presenca' => 0, 'maior_sequencia_ausencia' => 0,
            'presenca_atual' => 0, 'interrupcoes' => 0, 'retornos' => 0,
            'concursos_acima_de_10_pct' => 0,
        ];
        $parameter = &$parameters[$id];
        $last = end($parameter['ocorrencias']);
        if ($last === false) {
            $events['primeiros'][] = $id;
            $parameter['maior_sequencia_ausencia'] = $contest - $parameter['elegivel_desde'];
        } elseif (isset($previousIds[$id])) {
            $events['mantidos'][] = $id;
        } else {
            $events['retornos'][] = $id;
            $parameter['retornos']++;
            $parameter['maior_sequencia_ausencia'] = max($parameter['maior_sequencia_ausencia'], $contest - $last - 1);
        }
        $parameter['presenca_atual'] = isset($previousIds[$id]) ? $parameter['presenca_atual'] + 1 : 1;
        $parameter['maior_sequencia_presenca'] = max($parameter['maior_sequencia_presenca'], $parameter['presenca_atual']);
        $parameter['ocorrencias'][] = $contest;
        unset($parameter);
    }

    foreach ($ids + $above as $id => $unused) {
        $parameter = &$parameters[$id];
        $eligible = $contest - $parameter['elegivel_desde'] + 1;
        if (10 * count($parameter['ocorrencias']) > $eligible) {
            if (!isset($above[$id])) {
                $events['acima_de_10_pct'][] = $id;
                $above[$id] = true;
            }
            $parameter['concursos_acima_de_10_pct']++;
        } elseif (isset($above[$id])) {
            $events['deixaram_10_pct'][] = $id;
            unset($above[$id]);
        }
        unset($parameter);
    }

    $state['referencia'] = $contest;
    $state['anteriores'] = $ids;
    $state['dezenas'] = $numbers;
    foreach ($events as &$eventIds) {
        sort($eventIds, SORT_STRING);
    }
    unset($eventIds);
    return $events;
}


function lotLabEvolution(array $draws, ?int $reference = null): array
{
    ksort($draws, SORT_NUMERIC);
    $reference ??= (int) array_key_last($draws);
    if ($reference < 1 || !isset($draws[$reference])) {
        throw new DomainException('Concurso de referência indisponível no histórico.');
    }

    $state = lotLabEvolutionInitialState();
    $timeline = [];
    for ($contest = 1; $contest <= $reference; $contest++) {
        $timeline[$contest] = lotLabEvolutionAdvance($state, $contest, $draws[$contest] ?? []);
    }

    return lotLabEvolutionReport($state, $timeline);
}

function lotLabEvolutionReport(array $state, array $timeline = []): array
{
    $reference = $state['referencia'];
    $parameters = $state['parametros'];
    foreach ($parameters as &$parameter) {
        $occurrences = $parameter['ocorrencias'];
        $first = $occurrences[0];
        $last = end($occurrences);
        $count = count($occurrences);
        $eligible = $reference - $parameter['elegivel_desde'] + 1;
        $absence = $reference - $last;
        $parameter['maior_sequencia_ausencia'] = max($parameter['maior_sequencia_ausencia'], $absence);
        $parameter['sequencia_atual'] = $absence === 0
            ? ['tipo' => 'presenca', 'concursos' => $parameter['presenca_atual']]
            : ['tipo' => 'ausencia', 'concursos' => $absence];
        unset($parameter['presenca_atual'], $parameter['ocorrencias']);
        $parameter += [
            'primeira_ocorrencia' => $first, 'ultima_ocorrencia' => $last,
            'total_ocorrencias' => $count, 'concursos_elegiveis' => $eligible,
            'frequencia_pct' => 100 * $count / $eligible,
            'intervalo_medio' => $count > 1 ? ($last - $first) / ($count - 1) : null,
        ];
        foreach ([10, 50, 100, 500, 1000] as $window) {
            $start = max($parameter['elegivel_desde'], $reference - $window + 1);
            $windowCount = count(array_filter($occurrences, static fn (int $i): bool => $i >= $start));
            $parameter['janelas'][$window] = [
                'ocorrencias' => $windowCount, 'concursos_elegiveis' => $reference - $start + 1,
                'frequencia_pct' => 100 * $windowCount / ($reference - $start + 1),
            ];
        }
    }
    unset($parameter);
    ksort($parameters, SORT_STRING);

    return [
        'catalogo_versao' => LOT_LAB_EVOLUTION_CATALOG_VERSION, 'referencia' => $reference,
        'parametros' => $parameters, 'linha_do_tempo' => $timeline,
    ];
}
