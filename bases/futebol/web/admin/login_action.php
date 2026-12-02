<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap/project_bootstrap.php';
$presenceHelper=__DIR__.'/partidas/presence_links.php';if(is_file($presenceHelper))require_once $presenceHelper;

/* =========================
CSRF
========================= */

csrf_verify();

/* =========================
INPUT
========================= */

$login = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';

/* =========================
BUSCAR USUÁRIO
========================= */

$stmt = $pdo->prepare("
    SELECT id, password, must_change_password
    FROM project_users
    WHERE (
        (role = 'ADMIN' AND LOWER(email) = :login)
        OR LOWER(username) = :login
    )
      AND status = 'active'
    LIMIT 1
");

$stmt->execute(['login' => $login]);

$user = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================
VALIDAÇÃO
========================= */

if (!$user || !password_verify($password, $user['password'])) {

    flash('error', 'Email ou senha inválidos.');
    redirect(PROJECT_URL . '/admin/login.php');
}

/* =========================
LOGIN
========================= */

$_SESSION['project_user_id'] = $user['id'];

/* Segurança */
session_regenerate_id(true);

/* =========================
REDIRECT
========================= */

redirect((function_exists('matchPresenceReturnUrl')?matchPresenceReturnUrl():null)??projectDashboardUrl());
