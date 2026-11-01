<?php
declare(strict_types=1);
require __DIR__.'/setup_affiliate_pilot.php';require_once __DIR__.'/../services/projects/ProjectRelationshipInstaller.php';
if(!array_key_exists('apply',$options)){echo "READY: relacionamento com previas locais, sem envio. Use --apply.\n";exit;}
ProjectRelationshipInstaller::install($projectPdo,$path);
echo "PASS: relacionamento instalado no piloto; somente previas, inscricoes inicialmente pausadas.\n";
