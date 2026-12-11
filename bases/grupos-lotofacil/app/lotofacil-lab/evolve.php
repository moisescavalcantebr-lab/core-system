<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/evolution.php';
require __DIR__ . '/project_database.php';

try {
    $reference = isset($argv[1]) ? filter_var($argv[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;
    if ($reference === false || $argc > 2) {
        throw new DomainException('Uso: php evolve.php [concurso de referência]');
    }
    $pdo = lotLabProjectDatabase();
    $query = $pdo->prepare('SELECT contest_number, drawn_numbers FROM lot_official_results WHERE contest_number <= ? ORDER BY contest_number');
    $query->execute([$reference ?? 4294967295]);
    $draws = array_map(static fn (string $numbers): array => array_map('intval', explode(' ', $numbers)),
        $query->fetchAll(PDO::FETCH_KEY_PAIR));
    echo json_encode(lotLabEvolution($draws, $reference), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, ($exception instanceof DomainException ? $exception->getMessage() : 'Falha ao calcular a evolução histórica.') . PHP_EOL);
    exit(1);
}
