<?php
declare(strict_types=1);

require __DIR__ . '/../../bootstrap/bootstrap.php';

csrf_verify();
require_once APP_PATH . '/helpers/login_limiter.php';
try {
    $retry = coreReserveLoginAttempt(STORAGE_PATH . '/private/login_attempts', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), time());
} catch (Throwable $e) {
    http_response_code(503);
    exit('Não foi possível verificar o acesso. Tente novamente.');
}
if ($retry > 0) {
    header('Retry-After: ' . $retry);
    http_response_code(429);
    exit('Muitas tentativas de acesso. Aguarde alguns minutos e tente novamente.');
}

$email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

if (!$email || !$password || strlen($email) > 150 || strlen($password) > 4096) {
    flash('error', 'Informe email e senha.');
    redirect('/public/admin/login.php');
}

$authService = new AuthService($pdo);

try {

    $user = $authService->login($email, $password);

    if (!$user) {
        flash('error', 'Credenciais inválidas.');
        redirect('/public/admin/login.php');
    }

    $authService->createSession($user);

    redirect('/public/admin/dashboard.php');

} catch (Throwable $e) {

    flash('error', 'Credenciais inválidas ou conta não liberada.');
    redirect('/public/admin/login.php');
}
