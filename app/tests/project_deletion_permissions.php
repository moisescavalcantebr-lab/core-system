<?php
declare(strict_types=1);
require dirname(__DIR__) . '/helpers/project_deletion.php';

$fixture = sys_get_temp_dir() . '/project-deletion-check-' . bin2hex(random_bytes(6));
mkdir($fixture, 0755);
mkdir($fixture . '/project', 0755);
mkdir($fixture . '/project/backup', 0755);
file_put_contents($fixture . '/project/first.txt', 'must remain');
file_put_contents($fixture . '/project/backup/last.txt', 'must remain');

try {
    chmod($fixture . '/project/backup', 0500);
    clearstatcache();
    if (is_writable($fixture . '/project/backup')) {
        throw new RuntimeException('Execute este teste como www-data, sem privilégios de root.');
    }
    $rejected = false;
    try {
        projectDeletionCheckPermissions($fixture . '/project', $fixture);
    } catch (RuntimeException $e) {
        $rejected = str_contains($e->getMessage(), '/backup');
    }
    if (!$rejected || !is_file($fixture . '/project/first.txt') || !is_file($fixture . '/project/backup/last.txt')) {
        throw new RuntimeException('Falha: a permissão deve ser recusada antes de remover arquivos.');
    }

    chmod($fixture . '/project/backup', 0755);
    clearstatcache();
    projectDeletionCheckPermissions($fixture . '/project', $fixture);

    foreach ([$fixture, dirname($fixture)] as $invalid) {
        $rejected = false;
        try {
            projectDeletionCheckPermissions($invalid, $fixture);
        } catch (RuntimeException $e) {
            $rejected = true;
        }
        if (!$rejected) {
            throw new RuntimeException('Caminho fora do projeto foi aceito.');
        }
    }
    echo "Exclusão: bloqueio antecipado, preservação dos arquivos, permissões corrigidas e limites de caminho OK.\n";
} finally {
    chmod($fixture . '/project/backup', 0755);
    unlink($fixture . '/project/backup/last.txt');
    unlink($fixture . '/project/first.txt');
    rmdir($fixture . '/project/backup');
    rmdir($fixture . '/project');
    rmdir($fixture);
}
