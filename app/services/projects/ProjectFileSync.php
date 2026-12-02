<?php
declare(strict_types=1);

/** Copy application code without deleting project-specific files or touching mutable data. */
final class ProjectFileSync
{
    public static function protectedPath(string $relative): bool
    {
        $relative = str_replace('\\', '/', $relative);
        return preg_match('~(^|/)(?:storage|uploads|cache|logs|backups|env|tmp|_notes|\.git)(?:/|$)~i', $relative)
            || preg_match('~(^|/)(?:database\.php|project\.json|\.env)$~i', $relative)
            || preg_match('~(^|/)app/config/core_bridge\.php$~i',$relative)
            || str_contains($relative, '..') || str_contains($relative, "\0");
    }

    public static function synchronize(string $base, string $project): array
    {
        require_once dirname(__DIR__, 2) . '/helpers/module_sync.php';
        $sourceRoot = realpath($base); $targetRoot = realpath($project);
        if (!$sourceRoot || !$targetRoot || is_link($base) || is_link($project) || $sourceRoot === $targetRoot) throw new RuntimeException('Caminho de sincronização inválido.');
        $files = [];
        $visit = static function (string $relative) use (&$visit,&$files,$sourceRoot,$targetRoot): void {
            if (self::protectedPath($relative)) return;
            $source = $sourceRoot . '/' . $relative; $target = $targetRoot . '/' . $relative;
            if (is_link($source) || is_link($target)) throw new RuntimeException('Link simbólico não permitido na sincronização.');
            $probe = dirname($target);
            while (!is_dir($probe)) $probe = dirname($probe);
            $parent = realpath($probe);
            if (!$parent || ($parent !== $targetRoot && !str_starts_with($parent, $targetRoot . DIRECTORY_SEPARATOR))) throw new RuntimeException('Destino fora do projeto.');
            if (is_dir($source)) {
                foreach (scandir($source) ?: [] as $name) if ($name !== '.' && $name !== '..') $visit($relative . '/' . $name);
            } elseif (is_file($source)) {
                $files[] = [$source,$target];
            }
        };
        foreach (['app','web'] as $directory) if (is_dir($sourceRoot . '/' . $directory)) $visit($directory);
        $stats = ['copied'=>0,'failed'=>[]];
        foreach ($files as [$source,$target]) {
            try { if (copyModuleFile($source,$target)) $stats['copied']++; }
            catch (Throwable $e) { $stats['failed'][] = substr($target, strlen($targetRoot)+1); }
        }
        return $stats;
    }
}
