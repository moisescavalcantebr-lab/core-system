<?php
declare(strict_types=1);
// Reuse the CLI-only laboratory, owner, project identity and database checks from stage 1.
require __DIR__.'/setup_affiliate_pilot.php';
require_once __DIR__.'/../services/projects/ProjectBlogInstaller.php';
if(!array_key_exists('apply',$options)) {echo "READY: instalar/atualizar Blog somente no piloto pessoal. Use --apply.\n"; exit;}
ProjectBlogInstaller::install($projectPdo,$path);
echo "PASS: Blog instalado no projeto pessoal; base Marketing publicada preservada.\n";
