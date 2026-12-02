<?php
declare(strict_types=1);
require __DIR__.'/../../bootstrap/bootstrap.php';require_once APP_PATH.'/helpers/mail_pilot.php';
$owner=mailCenterRequireOwner($pdo,$config);mailCenterRequirePost();
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
try{
    $account=mailCenterId($_POST['account_id']??null,true);
    mailPilotLoadCode();
    // Network requests must not hold the browser's PHP session lock.
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    $service=new MailSyncAllService($pdo,$owner,static function(int $id)use($pdo,$config,$owner):array{return mailPilotRuntime($pdo,$config,$owner,$id)['sync']->run($id);});
    echo json_encode(['ok'=>true,'result'=>$service->run($account?:null,true)],JSON_THROW_ON_ERROR);
}catch(OutOfBoundsException|InvalidArgumentException $error){http_response_code(404);echo json_encode(['ok'=>false,'message'=>'Caixa indisponível.']);}
catch(DomainException $error){http_response_code(409);echo json_encode(['ok'=>false,'message'=>'A sincronização já está em andamento ou aguarda uma nova tentativa.']);}
catch(Throwable $error){http_response_code(503);echo json_encode(['ok'=>false,'message'=>'Não foi possível sincronizar agora. Use a atualização manual para tentar novamente.']);}
