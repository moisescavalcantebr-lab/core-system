<?php
declare(strict_types=1);
require __DIR__.'/setup_affiliate_pilot.php';
require_once __DIR__.'/../services/projects/ProjectFunnelInstaller.php';
if(!array_key_exists('apply',$options)){echo "READY: integrar o funil somente no piloto pessoal. Use --apply.\n";exit;}
ProjectFunnelInstaller::install($projectPdo,$path);
echo "PASS: funil integrado ao piloto pessoal; bases publicadas preservadas.\n";
