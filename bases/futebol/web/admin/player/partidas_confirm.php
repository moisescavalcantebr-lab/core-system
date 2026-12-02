<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/access.php';
$player=playerAreaRequire($pdo);
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Método inválido.');}
csrf_verify();
require_once __DIR__.'/../partidas/availability_helpers.php';
$id=(int)($_GET['id']??0);
try{matchAvailabilityWrite($pdo,$id,(int)$player['id'],(string)($_POST['status']??''),(int)projectUser()['id'],'player');flash('success','Sua resposta foi registrada. Pagamento e escalação são acompanhados separadamente.');}
catch(DomainException $e){flash('error',$e->getMessage());}
redirect(PROJECT_URL.'/admin/player/partidas_show.php?id='.$id);
