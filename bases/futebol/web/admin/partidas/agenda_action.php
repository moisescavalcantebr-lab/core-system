<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/lineup_helpers.php';requireProjectAdmin();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}csrf_verify();matchLineupEnsureSchema($pdo);
$id=(int)($_POST['id']??0);$action=(string)($_POST['action']??'');
try{matchAgendaAction($pdo,$id,$action);}catch(Throwable $e){flash('error',$e instanceof DomainException?$e->getMessage():'Nao foi possivel concluir. Reabra a agenda antes de repetir.');redirect(matchAgendaHome($pdo,$id));}
flash('success',['prepare'=>'Escalacao carregada para conferencia.','refresh'=>'Escalacao substituida pela formacao atual de Meu Time.','confirm'=>'Escalacao confirmada. A partida pode ser iniciada.','release'=>'Preparacao desfeita. O agendamento foi mantido.'][$action]??'Partida atualizada.');
redirect(in_array($action,['prepare','refresh','confirm'],true)?PROJECT_URL.'/admin/partidas/lineup.php?id='.$id:matchAgendaHome($pdo,$id));
