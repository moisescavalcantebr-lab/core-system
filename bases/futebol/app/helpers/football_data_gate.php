<?php
require_once __DIR__.'/project_data_gate.php';
function footballDataGatePath():string{return projectDataGatePath();}
function footballDataSessionGeneration(PDO $pdo):void{projectDataSessionGeneration($pdo);}
