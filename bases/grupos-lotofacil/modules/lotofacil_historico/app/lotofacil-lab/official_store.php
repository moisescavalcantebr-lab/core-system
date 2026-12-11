<?php
declare(strict_types=1);

require_once __DIR__ . '/../../web/admin/grupos-lotofacil/helpers.php';
require_once __DIR__ . '/cycle.php';

const LOT_CAIXA_API = 'https://servicebus2.caixa.gov.br/portaldeloterias/api/lotofacil';

function lotOfficialNormalize(int $contest, mixed $date, mixed $numbers): array
{
    if (!is_array($numbers) || !array_is_list($numbers) || !is_string($date)) {
        throw new DomainException("Registro inválido no concurso $contest.");
    }
    $parsed = DateTimeImmutable::createFromFormat('!d/m/Y', $date);
    if (!$parsed || $parsed->format('d/m/Y') !== $date) {
        throw new DomainException("Data inválida no concurso $contest.");
    }
    try {
        foreach ($numbers as $number) {
            if ((!is_string($number) && !is_int($number)) || !preg_match('/^[0-9]{1,2}$/D', (string) $number)) {
                throw new DomainException('Dezena inválida.');
            }
        }
        $drawn = lotNumbers(implode(' ', $numbers));
    } catch (DomainException $exception) {
        throw new DomainException("Concurso $contest. " . $exception->getMessage(), 0, $exception);
    }
    return [$parsed->format('Y-m-d'), $drawn];
}

function lotOfficialWithLock(PDO $pdo, callable $operation): mixed
{
    $lock = 'loto-lab:' . substr(hash('sha256', (string) $pdo->query('SELECT DATABASE()')->fetchColumn()), 0, 48);
    if ((int) $pdo->query("SELECT GET_LOCK('$lock', 2)")->fetchColumn() !== 1) {
        throw new RuntimeException('Outra importação está em andamento.');
    }
    try {
        return $operation();
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('$lock')");
    }
}

function lotOfficialStore(PDO $pdo, array $results): array
{
    $summary = ['incluidos' => 0, 'identicos' => 0];
    $pdo->beginTransaction();
    try {
        $existing = $pdo->query('SELECT contest_number, drawn_on, drawn_numbers FROM lot_official_results')
            ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_NUM);
        $insert = $pdo->prepare('INSERT INTO lot_official_results (contest_number, drawn_on, drawn_numbers, source_url) VALUES (?, ?, ?, ?)');
        foreach ($results as $contest => $result) {
            if (isset($existing[$contest])) {
                if ($existing[$contest] !== $result) {
                    throw new DomainException("Resultado divergente no concurso $contest. Importação cancelada.");
                }
                $summary['identicos']++;
                continue;
            }
            $insert->execute([$contest, ...$result, LOT_CAIXA_API . '/' . $contest]);
            $summary['incluidos']++;
        }
        $pdo->commit();
        return $summary;
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
