<?php
declare(strict_types=1);

require_once __DIR__ . '/official_store.php';

function lotCaixaFetch(?int $contest = null): array
{
    $url = LOT_CAIXA_API . ($contest === null ? '' : '/' . $contest);
    $request = curl_init($url);
    curl_setopt_array($request, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    try {
        $body = curl_exec($request);
        $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        if ($status === 403) {
            throw new RuntimeException('A CAIXA recusou o acesso deste servidor (HTTP 403). Enquanto isso, use --official-file com o JSON oficial.');
        }
        if ($body === false || $status !== 200) {
            throw new RuntimeException($status === 0 ? 'A CAIXA não respondeu.' : "A CAIXA respondeu HTTP $status.");
        }
        $row = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($row)) {
            throw new DomainException('A CAIXA retornou um resultado inválido.');
        }
        return $row;
    } finally {
        curl_close($request);
    }
}

function lotCaixaFromFile(string $path): callable
{
    $size = is_file($path) && is_readable($path) ? filesize($path) : false;
    if ($size === false || $size < 1 || $size > 1048576) {
        throw new DomainException('Informe um arquivo JSON oficial legível de até 1 MB.');
    }
    $body = file_get_contents($path);
    if ($body === false) {
        throw new DomainException('Não foi possível ler o arquivo oficial.');
    }
    $result = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($result)) {
        throw new DomainException('O arquivo precisa conter a resposta JSON oficial de um concurso.');
    }
    return static function (?int $contest) use ($result): array {
        if ($contest !== null && ($result['numero'] ?? null) !== $contest) {
            throw new DomainException("Falta o concurso $contest. Importe os arquivos oficiais em ordem.");
        }
        return $result;
    };
}

function lotCaixaResult(array $row, int $contest): array
{
    if (($row['numero'] ?? null) !== $contest) {
        throw new DomainException("A CAIXA retornou um concurso diferente do solicitado ($contest).");
    }
    return lotOfficialNormalize($contest, $row['dataApuracao'] ?? null, $row['listaDezenas'] ?? null);
}

function lotCaixaSync(PDO $pdo, callable $fetch, ?int $scheduledContest = null, ?DateTimeImmutable $cutoff = null): array
{
    return lotOfficialWithLock($pdo, static function () use ($pdo, $fetch, $scheduledContest, $cutoff): array {
        $latest = $fetch(null);
        $last = $latest['numero'] ?? null;
        if (!is_int($last) || $last < 1 || $last > 999999) {
            throw new DomainException('Último concurso inválido na resposta da CAIXA.');
        }
        $lastResult = lotCaixaResult($latest, $last);
        $stored = $pdo->query('SELECT contest_number, drawn_on, drawn_numbers FROM lot_official_results ORDER BY contest_number')
            ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_NUM);
        $local = (int) array_key_last($stored);
        if ($last < $local) {
            throw new DomainException("A CAIXA retornou o concurso $last, anterior ao resultado local $local.");
        }
        if (isset($stored[$last]) && $stored[$last] !== $lastResult) {
            throw new DomainException("Resultado divergente no concurso $last. Sincronização cancelada.");
        }
        $dates = array_map(static fn (array $row): string => $row[0], $stored);
        $missing = [];
        for ($contest = 1; $contest <= $last; $contest++) {
            if (!isset($stored[$contest])) {
                $missing[] = $contest;
            }
        }
        $results = [];
        foreach (array_slice($missing, 0, 10) as $contest) {
            $result = $contest === $last ? $lastResult : lotCaixaResult($fetch($contest), $contest);
            if ((isset($dates[$contest - 1]) && $result[0] < $dates[$contest - 1])
                || (isset($dates[$contest + 1]) && $result[0] > $dates[$contest + 1])
                || $result[0] > $lastResult[0]) {
                throw new DomainException("Data fora de sequência no concurso $contest.");
            }
            $dates[$contest] = $result[0];
            $results[$contest] = $result;
        }

        $summary = lotOfficialStore($pdo, $results);
        $remaining = count($missing) - count($results);
        $summary += ['ultimo_caixa' => $last, 'pendentes_importacao' => $remaining];
        if ($remaining === 0) {
            if ($cutoff !== null && (($latest['numeroConcursoProximo'] ?? null) !== $scheduledContest
                || $scheduledContest !== $last + 1
                || ($latest['dataProximoConcurso'] ?? null) !== $cutoff->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y'))) {
                $cutoff = null;
            }
            $summary['ciclo'] = lotLabCompleteImport($pdo, $scheduledContest, $cutoff);
        }
        return $summary;
    });
}
