<?php
declare(strict_types=1);

/** Reserve an attempt under an exclusive lock, using only the direct peer IP. */
function coreReserveLoginAttempt(string $directory, string $address, int $now, int $limit = 30, int $window = 900): int
{
    if ($limit < 1 || $window < 1) throw new InvalidArgumentException('Limite de acesso inválido.');
    if (is_link($directory) || (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory))) {
        throw new RuntimeException('Controle de acesso indisponível.');
    }
    $path = rtrim($directory, '/\\') . '/' . hash('sha256', $address) . '.json';
    if (is_link($path)) throw new RuntimeException('Controle de acesso indisponível.');
    $handle = fopen($path, 'c+b');
    if (!$handle) throw new RuntimeException('Controle de acesso indisponível.');
    try {
        if (!flock($handle, LOCK_EX)) throw new RuntimeException('Controle de acesso indisponível.');
        $state = json_decode(stream_get_contents($handle, 4096), true);
        if (!is_array($state) || !is_int($state['start'] ?? null) || !is_int($state['attempts'] ?? null)
            || $state['start'] > $now || $now - $state['start'] >= $window) {
            $state = ['start' => $now, 'attempts' => 0];
        }
        if ($state['attempts'] >= $limit) return max(1, $state['start'] + $window - $now);
        $state['attempts']++;
        $encoded = json_encode($state, JSON_THROW_ON_ERROR);
        rewind($handle);
        if (!ftruncate($handle, 0) || fwrite($handle, $encoded) !== strlen($encoded) || !fflush($handle)) {
            throw new RuntimeException('Controle de acesso indisponível.');
        }
        chmod($path, 0600);
        return 0;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
