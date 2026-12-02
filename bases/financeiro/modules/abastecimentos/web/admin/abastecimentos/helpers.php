<?php
declare(strict_types=1);

function fuelEscape($value): string
{
    return htmlspecialchars(is_scalar($value) ? (string)$value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fuelToday(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
}

function fuelOwner(): int
{
    requireProjectRole(['ADMIN']);
    $user = projectUser();
    if (!$user || ($user['status'] ?? '') !== 'active') {
        http_response_code(403);
        exit('Acesso negado.');
    }
    return (int)$user['id'];
}

function fuelEnsureSchema(PDO $pdo): void
{
    $path = defined('PROJECT_PATH') ? PROJECT_PATH.'/modules/abastecimentos/database/schema.sql' : '';
    if (!is_file($path)) $path = dirname(__DIR__, 3).'/database/schema.sql';
    if (!is_file($path)) throw new RuntimeException('Esquema de Abastecimentos não encontrado.');
    $pdo->exec((string)file_get_contents($path));
}

function fuelText($value): string
{
    if (!is_string($value) && !is_int($value)) throw new InvalidArgumentException('Campo inválido.');
    $value = trim((string)$value);
    if (strlen($value) > 40) throw new InvalidArgumentException('Campo muito longo.');
    return $value;
}

function fuelInteger($value, int $min = 0): int
{
    $value = fuelText($value);
    if (!preg_match('/^\d{1,9}$/D', $value) || (int)$value < $min) throw new InvalidArgumentException('Quilometragem ou identificador inválido.');
    return (int)$value;
}

// Parse decimal inputs into integer units to preserve cents and milliliters.
function fuelUnits($value, int $precision): int
{
    $value = fuelText($value);
    if (str_contains($value, ',')) {
        if (!preg_match('/^(?:\d+|\d{1,3}(?:\.\d{3})+),\d{1,'.$precision.'}$/D', $value)) throw new InvalidArgumentException('Informe um número válido.');
        $value = str_replace(['.', ','], ['', '.'], $value);
    }
    if (!preg_match('/^(\d{1,7})(?:\.(\d{1,'.$precision.'}))?$/D', $value, $matches)) throw new InvalidArgumentException('Informe um número válido.');
    return (int)$matches[1] * (10 ** $precision) + (int)str_pad($matches[2] ?? '', $precision, '0');
}

function fuelDecimal(int $units, int $precision): string
{
    $scale = 10 ** $precision;
    return intdiv($units, $scale).'.'.str_pad((string)($units % $scale), $precision, '0', STR_PAD_LEFT);
}

function fuelMoney(int $cents): string
{
    return 'R$ '.number_format($cents / 100, 2, ',', '.');
}

function fuelNormalize(array $input): array
{
    $date = fuelText($input['filled_on'] ?? '');
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsed || $parsed->format('Y-m-d') !== $date || $date < '1900-01-01' || $date > fuelToday()) throw new InvalidArgumentException('Confira a data do abastecimento.');
    $liters = fuelUnits($input['liters'] ?? '', 3);
    $amount = fuelUnits($input['amount'] ?? '', 2);
    if ($liters <= 0 || $liters > 999999999 || $amount <= 0 || $amount > 999999999) throw new InvalidArgumentException('Litros e valor gasto devem ser maiores que zero e estar dentro do limite.');
    $full = fuelText($input['full_tank'] ?? '0');
    if (!in_array($full, ['0', '1'], true)) throw new InvalidArgumentException('Confira se completou o tanque.');
    return ['filled_on'=>$date, 'odometer'=>fuelInteger($input['odometer'] ?? ''), 'liters'=>fuelDecimal($liters, 3), 'amount'=>fuelDecimal($amount, 2), 'full_tank'=>(int)$full];
}

function fuelRecords(PDO $pdo, int $owner): array
{
    $stmt = $pdo->prepare('SELECT * FROM fuel_fillings WHERE owner_user_id=? ORDER BY odometer, id');
    $stmt->execute([$owner]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function fuelValidateSequence(array $rows): void
{
    usort($rows, static fn($a, $b)=>(int)$a['odometer'] <=> (int)$b['odometer']);
    $previous = null;
    foreach ($rows as $row) {
        if ($previous && ((int)$row['odometer'] <= (int)$previous['odometer'] || $row['filled_on'] < $previous['filled_on'])) {
            throw new InvalidArgumentException('Confira o km e a data: a quilometragem deve aumentar na ordem dos abastecimentos.');
        }
        $previous = $row;
    }
}

function fuelSave(PDO $pdo, int $owner, int $id, array $input, int $revision, string $token): void
{
    $data = fuelNormalize($input);
    if (!preg_match('/^[a-f0-9]{32}$/D', $token)) throw new InvalidArgumentException('Envio inválido. Reabra a página.');
    $pdo->beginTransaction();
    try {
        // Serialize changes for one owner, including concurrent first insertions.
        $lock = $pdo->prepare('SELECT id FROM project_users WHERE id=? FOR UPDATE');
        $lock->execute([$owner]);
        if (!$lock->fetchColumn()) throw new RuntimeException('Usuário não encontrado.');
        $rows = fuelRecords($pdo, $owner);
        $existing = null;
        foreach ($rows as $row) {
            if ($id === 0 && $row['request_key'] === $token) {
                foreach ($data as $field=>$value) {
                    if ((string)$row[$field] !== (string)$value) throw new InvalidArgumentException('Este envio já foi utilizado. Reabra a página.');
                }
                $pdo->commit();
                return;
            }
            if ((int)$row['id'] === $id) $existing = $row;
        }
        if ($id && (!$existing || (int)$existing['revision'] !== $revision)) throw new InvalidArgumentException('Registro alterado ou não encontrado. Atualize a página.');
        $sequence = array_values(array_filter($rows, static fn($row)=>(int)$row['id'] !== $id));
        $sequence[] = $data;
        fuelValidateSequence($sequence);
        if ($id) {
            $stmt = $pdo->prepare('UPDATE fuel_fillings SET filled_on=?, odometer=?, liters=?, amount=?, full_tank=?, revision=revision+1 WHERE id=? AND owner_user_id=?');
            $stmt->execute([...array_values($data), $id, $owner]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO fuel_fillings (filled_on,odometer,liters,amount,full_tank,owner_user_id,request_key) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([...array_values($data), $owner, $token]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function fuelDelete(PDO $pdo, int $owner, int $id, int $revision): void
{
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT id FROM project_users WHERE id=? FOR UPDATE');
        $lock->execute([$owner]);
        if (!$lock->fetchColumn()) throw new InvalidArgumentException('Usuário não encontrado.');
        $stmt = $pdo->prepare('DELETE FROM fuel_fillings WHERE owner_user_id=? AND id=? AND revision=?');
        $stmt->execute([$owner, $id, $revision]);
        if ($stmt->rowCount() !== 1) throw new InvalidArgumentException('Registro alterado ou não encontrado. Atualize a página.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function fuelAnalytics(array $rows, string $today): array
{
    usort($rows, static fn($a, $b)=>(int)$a['odometer'] <=> (int)$b['odometer']);
    $total = $month = $pendingLiters = $distance = $usedLiters = 0;
    $anchor = null;
    $lastConsumption = null;
    foreach ($rows as &$row) {
        $cents = fuelUnits($row['amount'], 2);
        $total += $cents;
        if (substr($row['filled_on'], 0, 7) === substr($today, 0, 7)) $month += $cents;
        $row['consumption'] = null;
        $row['distance'] = null;
        $row['consumption_note'] = $anchor === null ? 'Ponto de partida' : 'Aguardando tanque cheio';
        if ($anchor !== null) {
            $pendingLiters += fuelUnits($row['liters'], 3);
            if ((int)$row['full_tank'] === 1) {
                $km = (int)$row['odometer'] - $anchor;
                if ($pendingLiters > 0 && $km > 0) {
                    $row['distance'] = $km;
                    $row['consumption'] = $km * 1000 / $pendingLiters;
                    $lastConsumption = $row['consumption'];
                    $distance += $km;
                    $usedLiters += $pendingLiters;
                }
            }
        } elseif (!(int)$row['full_tank']) {
            $row['consumption_note'] = 'Aguardando primeiro tanque cheio';
        }
        if ((int)$row['full_tank'] === 1) {
            $anchor = (int)$row['odometer'];
            $pendingLiters = 0;
        }
    }
    unset($row);
    return ['rows'=>$rows, 'total'=>$total, 'month'=>$month, 'last'=>$lastConsumption, 'average'=>$usedLiters > 0 ? $distance * 1000 / $usedLiters : null];
}

function fuelConsumption(?float $value): string
{
    return $value === null ? '—' : number_format($value, 2, ',', '.').' km/L';
}
