<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap/project_bootstrap.php';require_once PROJECT_PATH.'/modules/relacionamento/src/relacionamento.php';
$action='unsubscribe';$message='';$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!is_string($_POST['_csrf']??null)){http_response_code(403);exit('CSRF invalido.');}csrf_verify();
    try{relationshipRevoke($pdo,relationshipText($_POST,'token',64,true));$message='Inscrição cancelada. As mensagens pendentes foram canceladas.';}
    catch(InvalidArgumentException $e){http_response_code(422);$error=$e->getMessage();}
    catch(Throwable $e){error_log('Relationship unsubscribe failed: '.get_class($e));http_response_code(500);$error='Não foi possível cancelar agora. Tente novamente mais tarde.';}
}
require PROJECT_PATH.'/modules/relacionamento/views/public.php';
