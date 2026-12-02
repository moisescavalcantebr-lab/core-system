<?php
declare(strict_types=1);

// Only manages system.css and its import; keeps layouts, themes and custom CSS intact.
$root = dirname(__DIR__);
$check = in_array('--check', $argv, true);
$withProjects = in_array('--projects', $argv, true);
$source = $root.'/web/assets/css/admin/system.css';
$css = file_get_contents($source);
if ($css === false) throw new RuntimeException('Padrão visual não encontrado.');
$version = substr(hash('sha256', $css), 0, 12);
$targets = [$root];
foreach (glob($root.'/bases/*', GLOB_ONLYDIR) ?: [] as $path) {
    if (is_file($path.'/base.json') && is_file($path.'/web/assets/css/core_admin.css')) $targets[] = $path;
}
if ($withProjects) {
    foreach (glob($root.'/projects/*', GLOB_ONLYDIR) ?: [] as $path) {
        if (is_file($path.'/project.json') && is_file($path.'/web/assets/css/core_admin.css')) $targets[] = $path;
    }
}
$changes = 0;
foreach ($targets as $target) {
    $resolved = realpath($target);
    if (!$resolved || ($resolved !== realpath($root) && !str_starts_with($resolved, realpath($root).DIRECTORY_SEPARATOR))) throw new RuntimeException('Destino fora do workspace.');
    $relative = $target === $root ? 'Core' : str_replace($root.'/', '', $target);
    $entry = $target.'/web/assets/css/core_admin.css';
    $destination = $target.'/web/assets/css/admin/system.css';
    $currentEntry = file_get_contents($entry);
    if ($currentEntry === false) throw new RuntimeException('Entrada CSS ausente: '.$relative);
    $updated = preg_replace('~\s*/\* Shared admin design \*/\s*@import url\([\x27\x22]?\./admin/system\.css\?v=[a-f0-9]+[\x27\x22]?\);~', '', $currentEntry);
    $import = "\n\n/* Shared admin design */\n@import url('./admin/system.css?v=".$version."');";
    // Imports must precede regular CSS rules. Preserve any custom rules afterwards.
    preg_match_all('~@import\s+[^;]+;~', $updated, $matches, PREG_OFFSET_CAPTURE);
    $last = $matches[0] ? $matches[0][count($matches[0])-1] : ['', 0];
    $offset = $last[1] + strlen($last[0]);
    $updated = substr($updated, 0, $offset).$import.substr($updated, $offset);
    $writes = [];
    if ($target !== $root && (!is_file($destination) || file_get_contents($destination) !== $css)) $writes[$destination] = $css;
    if ($currentEntry !== $updated) $writes[$entry] = $updated;
    foreach ($writes as $file=>$content) {
        if (!$check) {
            $parent = dirname($file);
            if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) throw new RuntimeException('Falha ao criar destino.');
            $temporary = tempnam($parent, '.admin-design-');
            if ($temporary === false) throw new RuntimeException('Falha ao preparar atualização.');
            try {
                if (file_put_contents($temporary, $content) !== strlen($content) || !chmod($temporary, 0644) || !rename($temporary, $file)) throw new RuntimeException('Falha ao atualizar '.$relative);
            } finally { if (is_file($temporary)) unlink($temporary); }
        }
        $changes++;
    }
    echo $relative.': '.($writes ? ($check ? 'atualização pendente' : 'atualizado') : 'conferido').PHP_EOL;
}
echo count($targets).' destinos; '.$changes.' arquivo(s) '.($check ? 'pendente(s)' : 'atualizado(s)').'.'.PHP_EOL;
exit($check && $changes ? 1 : 0);
