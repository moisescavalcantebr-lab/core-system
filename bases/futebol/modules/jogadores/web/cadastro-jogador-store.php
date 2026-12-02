<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap/project_bootstrap.php';require __DIR__.'/admin/jogadores/registration_helpers.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Método inválido.');}csrf_verify();
$token=is_string($_POST['invite']??null)?$_POST['invite']:'';$key=is_string($_POST['submission_key']??null)?$_POST['submission_key']:'';
$old=[];foreach(['name','nickname','whatsapp','username','birth_date','preferred_position','dominant_foot']as$field)if(is_string($_POST[$field]??null))$old[$field]=mb_substr($_POST[$field],0,120);
try{
    if(!is_string($_SESSION['player_registration_submission_key']??null)||!hash_equals($_SESSION['player_registration_submission_key'],$key))throw new DomainException('Reabra o formulário antes de enviar.');
    playerRegistrationSubmit($pdo,$_POST,$key,$token);unset($_SESSION['player_registration_old']);
    redirect(PROJECT_URL.'/cadastro-jogador.php?sent=1');
}catch(Throwable $e){$_SESSION['player_registration_old']=$old;flash('error',$e instanceof DomainException?$e->getMessage():'Não foi possível enviar agora. Tente novamente ou fale com a administração.');}
redirect(PROJECT_URL.'/cadastro-jogador.php'.(preg_match('/^[a-f0-9]{64}$/D',$token)?'?invite='.$token:''));
