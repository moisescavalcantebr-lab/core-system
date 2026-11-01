<?php
declare(strict_types=1);
require __DIR__.'/setup_affiliate_pilot.php';require_once ROOT_PATH.'/modules/relacionamento/src/relacionamento.php';
$counts=relationshipRetention($projectPdo,array_key_exists('apply',$options));echo (array_key_exists('apply',$options)?'APPLY: ':'DRY RUN: ').json_encode($counts,JSON_THROW_ON_ERROR)."\n";
