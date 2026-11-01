<?php
declare(strict_types=1);
// CLI-only laboratory and explicit owner/project checks from stage 1.
require __DIR__.'/setup_affiliate_pilot.php';
require_once __DIR__.'/../services/projects/ProjectAffiliateInstaller.php';
if(!array_key_exists('apply',$options)) {echo "READY: instalar Afiliados somente no piloto pessoal. Use --apply.\n";exit;}
ProjectAffiliateInstaller::install($projectPdo,$path);
echo "PASS: Afiliados instalado no projeto pessoal; base Marketing publicada preservada.\n";
