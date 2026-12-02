<?php
declare(strict_types=1);

function requireLogin(): void
{
    global $pdo, $config;
    $id = filter_var($_SESSION['core_user']['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) redirect('/web/admin/login.php');
    $now = time();
    $idle = max(300, min(86400, (int)($config['app']['session_idle_timeout'] ?? 7200)));
    $last = (int)($_SESSION['core_last_activity'] ?? $_SESSION['core_authenticated_at'] ?? $now);
    try {
        $stmt = $pdo->prepare('SELECT id, name, email, role, avatar, status FROM core_users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        http_response_code(503);
        exit('Não foi possível verificar o acesso. Tente novamente.');
    }
    if (!$user || (int)$user['status'] !== 1 || $now - $last > $idle) {
        unset($_SESSION['core_user'], $_SESSION['_csrf'], $_SESSION['core_authenticated_at'], $_SESSION['core_last_activity'], $_SESSION['mail_center_last_activity']);
        redirect('/web/admin/login.php');
    }
    unset($user['status']);
    $_SESSION['core_user'] = $user;
    $_SESSION['core_last_activity'] = $now;
}

function requireAdmin(): void
{
    requireLogin();

    $role = $_SESSION['core_user']['role'] ?? '';

    if (!in_array($role, ['ADMIN', 'SUPER_ADMIN'], true)) {
        http_response_code(403);
        die('Acesso restrito');
    }
}
