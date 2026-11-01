<?php
declare(strict_types=1);
// Affiliate pilot: scoped authentication; installed only in the selected project.
ini_set('display_errors','0');
function projectUser():?array {
    global $pdo,$project;
    $context=(int)($project['id']??0);
    if($context<=0||($_SESSION['project_login_context']??null)!==$context||empty($_SESSION['project_user_id']))return null;
    $q=$pdo->prepare('SELECT id,name,email,username,role,status,avatar,must_change_password FROM project_users WHERE id=? LIMIT 1');
    $q->execute([$_SESSION['project_user_id']]);$user=$q->fetch(PDO::FETCH_ASSOC);
    return $user&&$user['status']==='active'?$user:null;
}
function requireProjectAuth():void {
    $user=projectUser();
    if(!$user){header('Location: '.PROJECT_URL.'/admin/login.php');exit;}
    if((int)($user['must_change_password']??0)===1&&!in_array(basename($_SERVER['PHP_SELF']),['change-password.php','change-password-save.php','logout.php'],true)){
        header('Location: '.PROJECT_URL.'/admin/change-password.php');exit;
    }
}
function requireProjectRole(array $roles):void {
    requireProjectAuth();$user=projectUser();
    if(!$user||!in_array($user['role'],$roles,true)){http_response_code(403);exit('Acesso negado.');}
}
function requireProjectAdmin():void{requireProjectRole(['ADMIN']);}
function projectUserRole():string{return (string)(projectUser()['role']??'');}
function projectDashboardUrl():string{return projectUserRole()==='ADMIN'?PROJECT_URL.'/admin/dashboard.php':PROJECT_URL.'/admin/profile/index.php';}
function projectLogout():void{session_unset();session_destroy();}
