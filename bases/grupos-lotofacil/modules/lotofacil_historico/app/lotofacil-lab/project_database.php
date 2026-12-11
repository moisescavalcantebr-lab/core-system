<?php
declare(strict_types=1);

function lotLabProjectDatabase(): PDO
{
    $path = dirname(__DIR__) . '/config/database.php';
    if (!is_file($path)) {
        throw new DomainException('Execute o comando na instalação de um projeto da base Grupos Lotofácil.');
    }
    $config = require $path;
    $pdo = new PDO(
        "mysql:host={$config['host']};dbname={$config['name']};charset={$config['charset']}",
        $config['user'],
        $config['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}
