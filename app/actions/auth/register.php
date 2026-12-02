<?php
declare(strict_types=1);

require __DIR__ . '/../../bootstrap/bootstrap.php';

error_reporting(E_ALL);

csrf_verify();

/*
|--------------------------------------------------------------------------
| INPUTS
|--------------------------------------------------------------------------
*/

$name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
$email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
$passwordConfirm = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';

/*
|--------------------------------------------------------------------------
| VALIDAÇÕES
|--------------------------------------------------------------------------
*/

if (!$name || !$email || !$password || strlen($name) > 100 || strlen($email) > 150) {
    flash('error', 'Preencha todos os campos.');
    redirect('/web/admin/register.php');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    flash('error', 'E-mail inválido.');
    redirect('/web/admin/register.php');
}

if ($password !== $passwordConfirm) {
    flash('error', 'As senhas não coincidem.');
    redirect('/web/admin/register.php');
}

if (strlen($password) < 6 || strlen($password) > 72) {
    flash('error', 'Senha deve ter entre 6 e 72 bytes.');
    redirect('/web/admin/register.php');
}

/*
|-------------------------------------------------------------------------- 
| VERIFICAR EXISTENTE
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("SELECT id FROM core_users WHERE email = :email");
$stmt->execute(['email' => $email]);

if ($stmt->fetch()) {
    flash('error', 'E-mail já cadastrado.');
    redirect('/web/admin/register.php');
}

/*
|-------------------------------------------------------------------------- 
| CRIAR USUÁRIO
|--------------------------------------------------------------------------
*/

$role = 'USER';
$status = 0;

$stmt = $pdo->prepare("
    INSERT INTO core_users (name, email, password, role, status)
    VALUES (:name, :email, :password, :role, :status)
");

$stmt->execute([
    'name' => $name,
    'email' => $email,
    'password' => password_hash($password, PASSWORD_DEFAULT),
    'role' => $role,
    'status' => $status,
]);

/*
|-------------------------------------------------------------------------- 
| FINAL
|--------------------------------------------------------------------------
*/

flash('success', 'Conta criada. Aguarde liberação pelo administrador.');
redirect('/web/admin/login.php');
