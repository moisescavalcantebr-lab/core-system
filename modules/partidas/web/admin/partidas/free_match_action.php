<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/lineup_helpers.php';requireProjectAdmin();if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}csrf_verify();matchLineupEnsureSchema($pdo);
$id=(int)($_POST['id']??0);$json=str_contains(strtolower($_SERVER['HTTP_ACCEPT']??''),'application/json');
try{$match=freeMatchAction($pdo,$id,$_POST,(int)projectUser()['id']);}catch(Throwable $e){$message=$e instanceof DomainException?$e->getMessage():'Nao foi possivel salvar. Confira a partida antes de repetir.';if($json){http_response_code($e instanceof DomainException?409:500);header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>$message]);exit;}flash('error',$message);redirect(PROJECT_URL.'/admin/partidas/review.php?id='.$id);}
$url=$match['status']==='review'?PROJECT_URL.'/admin/partidas/review.php?id='.$id:($match['status']==='finished'?matchAgendaHome($pdo,$id):PROJECT_URL.'/admin/partidas/index.php');
if($json){header('Content-Type: application/json');echo json_encode(['ok'=>true,'revision'=>(int)$match['live_revision'],'status'=>$match['status'],'url'=>$url]);exit;}
flash('success',$match['status']==='finished'?'Conferencia concluida. Partida enviada ao historico.':'Partida encerrada. Confira o resultado e os participantes.');redirect($url);
