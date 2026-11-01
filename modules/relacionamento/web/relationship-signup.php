<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap/project_bootstrap.php';require_once PROJECT_PATH.'/modules/relacionamento/src/relacionamento.php';
$action='signup';$error='';$message='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!is_string($_POST['_csrf']??null)){http_response_code(403);exit('CSRF invalido.');}csrf_verify();
    try{relationshipSignup($pdo,$_POST,relationshipBase());$message='Solicitação registrada. Em modo de teste, a confirmação aparece nas prévias do administrador.';}
    catch(InvalidArgumentException|DomainException $e){http_response_code($e instanceof DomainException?409:422);$error=$e->getMessage();}
    catch(Throwable $e){error_log('Relationship signup failed: '.get_class($e));http_response_code(500);$error='Não foi possível registrar. Reabra a página e tente novamente.';}
}
require PROJECT_PATH.'/modules/relacionamento/views/public.php';
