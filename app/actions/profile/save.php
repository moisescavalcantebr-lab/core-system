<?php
declare(strict_types=1);
require __DIR__ . '/../../bootstrap/bootstrap.php';
require APP_PATH . '/helpers/auth.php';
require_once APP_PATH . '/helpers/image_upload.php';
requireAdmin();
csrf_verify();

$userId = (int)$_SESSION['core_user']['id'];
$redirectTo = is_string($_POST['redirect_to'] ?? null) ? $_POST['redirect_to'] : '/web/admin/profile/index.php';
if (!str_starts_with($redirectTo, '/web/admin/') || preg_match('/[\r\n]/', $redirectTo)) $redirectTo = '/web/admin/profile/index.php';
$newAvatar = null;
$oldAvatar = null;
$removeAvatar = !empty($_POST['remove_avatar']);
$directory = STORAGE_PATH . '/uploads/avatars';
try {
    $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    if ($name === '' || strlen($name) > 100 || strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Informe nome e e-mail válidos.');
    }
    $password = $_POST['new_password'] ?? '';
    if (!is_string($password)) throw new InvalidArgumentException('Senha inválida.');
    if (isset($_FILES['avatar']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $newAvatar = coreStoreImageUpload($_FILES['avatar'], $directory, 'avatar_' . $userId);
    }
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT password, avatar FROM core_users WHERE id = ? FOR UPDATE');
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) throw new RuntimeException('Conta indisponível.');
    $oldAvatar = $user['avatar'];
    $hash = $user['password'];
    if ($password !== '') {
        $current = $_POST['current_password'] ?? null;
        if (!is_string($current) || !password_verify($current, $hash)) throw new InvalidArgumentException('Senha atual incorreta.');
        if (strlen($password) < 6 || strlen($password) > 72) throw new InvalidArgumentException('A senha deve ter entre 6 e 72 bytes.');
        if ($password !== ($_POST['confirm_password'] ?? null)) throw new InvalidArgumentException('As senhas não coincidem.');
        $hash = password_hash($password, PASSWORD_DEFAULT);
    }
    $avatar = $newAvatar ?? ($removeAvatar ? null : $oldAvatar);
    $pdo->prepare('UPDATE core_users SET name = ?, email = ?, password = ?, avatar = ? WHERE id = ?')->execute([$name, $email, $hash, $avatar, $userId]);
    $pdo->commit();
    $_SESSION['core_user']['name'] = $name;
    $_SESSION['core_user']['email'] = $email;
    $_SESSION['core_user']['avatar'] = $avatar;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($newAvatar !== null) { try { coreRemoveImageFile($directory, $newAvatar); } catch (Throwable $ignored) {} }
    flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'Não foi possível salvar o perfil. Confira os dados e tente novamente.');
    redirect($redirectTo);
}
if (($newAvatar !== null || $removeAvatar) && $oldAvatar !== $newAvatar) {
    try { coreRemoveImageFile($directory, $oldAvatar); } catch (Throwable $ignored) { error_log('Core: falha ao limpar avatar substituído.'); }
}
flash('success', 'Perfil atualizado.');
redirect($redirectTo);
