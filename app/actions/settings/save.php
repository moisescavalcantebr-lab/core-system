<?php
declare(strict_types=1);
require __DIR__ . '/../../bootstrap/bootstrap.php';
require APP_PATH . '/helpers/auth.php';
require_once APP_PATH . '/helpers/image_upload.php';
requireAdmin();
csrf_verify();

$settings = new SettingsService($pdo);
$directory = PUBLIC_PATH . '/assets/uploads';
$prepared = [];
$previous = [];
try {
    $name = is_string($_POST['app_name'] ?? null) ? trim($_POST['app_name']) : '';
    if ($name === '' || strlen($name) > 150) throw new InvalidArgumentException('Informe um nome de até 150 caracteres.');
    $themes = array_map(static fn($file) => basename($file, '.css'), glob(PUBLIC_PATH . '/assets/css/themes/*.css') ?: []);
    $theme = is_string($_POST['theme'] ?? null) ? $_POST['theme'] : 'dark';
    if (!in_array($theme, $themes, true)) $theme = 'dark';
    foreach (['app_logo' => 'remove_logo', 'app_favicon' => 'remove_favicon'] as $field => $remove) {
        $old = (string)$settings->get($field, '');
        if (isset($_FILES[$field]) && ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $prepared[$field] = coreStoreImageUpload($_FILES[$field], $directory, 'core_' . $field, $field === 'app_favicon');
            $previous[] = $old;
        } elseif (($_POST[$remove] ?? '') === '1') {
            $prepared[$field] = '';
            $previous[] = $old;
        }
    }
    $pdo->beginTransaction();
    $settings->set('app_name', $name);
    $settings->set('theme', $theme);
    foreach ($prepared as $field => $value) $settings->set($field, $value);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    foreach ($prepared as $value) {
        try { coreRemoveImageFile($directory, $value); } catch (Throwable $ignored) {}
    }
    flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'Não foi possível salvar as configurações. Tente novamente.');
    redirect('/web/admin/settings/index.php');
}
foreach ($previous as $value) {
    try { coreRemoveImageFile($directory, $value); } catch (Throwable $ignored) { error_log('Core: falha ao limpar imagem substituída.'); }
}
flash('success', 'Configurações salvas com sucesso.');
redirect('/web/admin/settings/index.php');
