<?php
declare(strict_types=1);
// Project login, with an explicit project binding required by the Blog.
require __DIR__.'/../../app/bootstrap/project_bootstrap.php';
if ($_SERVER['REQUEST_METHOD']!=='POST') {http_response_code(405); exit;}
csrf_verify();
$login=is_string($_POST['email']??null) ? strtolower(trim($_POST['email'])) : '';
$password=is_string($_POST['password']??null) ? $_POST['password'] : '';
$q=$pdo->prepare("SELECT id,password FROM project_users WHERE ((role='ADMIN' AND LOWER(email)=?) OR LOWER(username)=?) AND status='active' LIMIT 1");
$q->execute([$login,$login]); $user=$q->fetch(PDO::FETCH_ASSOC);
if (!$user || !password_verify($password,$user['password'])) {
    flash('error','Email ou senha inválidos.'); redirect(PROJECT_URL.'/admin/login.php');
}
session_regenerate_id(true);
$_SESSION['project_user_id']=(int)$user['id'];
$_SESSION['project_login_context']=(int)$project['id'];
redirect(projectDashboardUrl());
