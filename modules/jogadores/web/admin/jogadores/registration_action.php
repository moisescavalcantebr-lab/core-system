<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/registration_helpers.php';requireProjectAdmin();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Método inválido.');}csrf_verify();
$id=max(0,(int)($_POST['id']??0));
try{
    $actor=(int)projectUser()['id'];playerRegistrationAdmin($pdo,$actor);playerRegistrationEnsureSchema($pdo);
    if(($_POST['action']??'')==='invite'){
        $token=playerRegistrationCreateInvite($pdo,(int)($_POST['player_id']??0),$actor);$_SESSION['player_registration_invite_link']=PROJECT_URL.'/cadastro-jogador.php?invite='.$token;flash('success','Convite gerado. Compartilhe o link com o jogador.');
    }else{
        if(($_POST['action']??'')==='approve'&&($_POST['confirm_identity']??'')!=='1')throw new DomainException('Confirme a identidade antes de aprovar.');
        playerRegistrationReview($pdo,$id,$_POST,$actor);flash('success',($_POST['action']??'')==='reject'?'Solicitação recusada.':'Solicitação aprovada. O jogador já pode entrar com o usuário e a senha escolhidos.');
    }
}catch(Throwable $e){flash('error',$e instanceof DomainException?$e->getMessage():'Não foi possível concluir. Os cadastros anteriores foram preservados.');}
redirect(PROJECT_URL.'/admin/jogadores/registration_requests.php'.($id?'?id='.$id:''));
