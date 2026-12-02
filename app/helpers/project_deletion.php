<?php
declare(strict_types=1);

/** Check the entire tree before deletion can remove its first file. */
function projectDeletionCheckPermissions(string $path, string $projectsRoot): void
{
    $root = realpath($projectsRoot);
    $target = realpath($path);

    if ($root === false || $target === false || is_link($path)
        || !str_starts_with($target, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Caminho do projeto fora da pasta permitida.');
    }

    if (!is_writable(dirname($target))) {
        throw new RuntimeException('Sem permissão para remover a pasta do projeto: ' . $target);
    }

    $pending = [$target];
    while ($pending) {
        $directory = array_pop($pending);
        if (!is_readable($directory) || !is_writable($directory)) {
            throw new RuntimeException('Pasta sem permissão de leitura ou escrita: ' . $directory);
        }

        $items = @scandir($directory);
        if ($items === false) {
            throw new RuntimeException('Não foi possível conferir a pasta: ' . $directory);
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $child = $directory . DIRECTORY_SEPARATOR . $item;
            if (!is_link($child) && is_dir($child)) {
                $pending[] = $child;
            }
        }
    }
}
