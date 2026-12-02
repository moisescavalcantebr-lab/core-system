<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';

requireProjectAdmin();

/* =========================
DADOS
========================= */

$themes = array_map(function($file){
    return basename($file, '.css');
}, glob(PUBLIC_PATH . '/assets/css/themes/*.css') ?: []);

$siteName = getSetting('site_name', $project['name'] ?? '');
$theme = getSetting('theme', 'light');

$logo = getSetting('logo') ?? '';
$favicon = getSetting('favicon') ?? '';

$title = 'Configurações';

ob_start();
?>
<div class="c-page c-system-page">
    <div class="c-page-header"><div><h1 class="c-page-title">Configurações</h1><p class="c-page-subtitle">Personalize a identidade e a aparência do seu projeto.</p></div></div>
    <div class="c-page-content">
        <?php if (function_exists('flash_show')) flash_show(); ?>
        <form method="post" action="<?= PROJECT_URL ?>/admin/settings/save.php" enctype="multipart/form-data" class="c-form c-system-form">
            <?php if (function_exists('csrf_field')) echo csrf_field(); ?>
            <section class="c-form-section">
                <div class="c-form-section-title"><h2>Identidade do projeto</h2><p>Defina o nome e o tema usados nas suas páginas.</p></div>
                <div class="c-form-grid">
                    <div class="c-form-group"><label for="settings-site-name">Nome do site</label><input class="c-input" id="settings-site-name" name="site_name" value="<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>"></div>
                    <div class="c-form-group"><label for="settings-theme">Tema</label><select class="c-input" id="settings-theme" name="theme"><?php foreach ($themes as $t): ?><option value="<?= htmlspecialchars($t, ENT_QUOTES, 'UTF-8') ?>" <?= $theme === $t ? 'selected' : '' ?>><?= htmlspecialchars(ucfirst($t), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                </div>
            </section>
            <div class="c-system-assets">
                <section class="c-form-section">
                    <div class="c-form-section-title"><h2>Logo</h2><p>Identificação visual exibida no projeto.</p></div>
                    <div class="c-system-image-preview"><?php if (!empty($logo)): ?><img src="<?= media($logo) ?>" alt="Logo atual"><?php else: ?><span>Nenhuma logo definida</span><?php endif; ?></div>
                    <div class="c-form-group"><label for="settings-logo">Escolher logo</label><input type="file" id="settings-logo" name="logo" class="c-input"></div>
                    <?php if (!empty($logo)): ?><label class="c-check-label"><input type="checkbox" name="remove_logo">Remover logo atual</label><?php endif; ?>
                </section>
                <section class="c-form-section">
                    <div class="c-form-section-title"><h2>Ícone do site</h2><p>Imagem pequena exibida na aba do navegador.</p></div>
                    <div class="c-system-image-preview c-system-image-preview--icon"><?php if (!empty($favicon)): ?><img src="<?= media($favicon) ?>" alt="Ícone atual"><?php else: ?><span>Nenhum ícone definido</span><?php endif; ?></div>
                    <div class="c-form-group"><label for="settings-favicon">Escolher ícone</label><input type="file" id="settings-favicon" name="favicon" class="c-input"></div>
                    <?php if (!empty($favicon)): ?><label class="c-check-label"><input type="checkbox" name="remove_favicon">Remover ícone atual</label><?php endif; ?>
                </section>
            </div>
            <div class="c-form-actions"><button type="submit" class="c-btn-secondary c-form-save">Salvar configurações</button></div>
        </form>
    </div>
</div>

<?php
$content = ob_get_clean();

$rightSidebarEnabled = true;

$rightSidebarContent = '
<div class="c-card">
    <h3>Informações</h3>
    <p>Configure as principais configurações do seu projeto.</p>
</div>
';

require APP_PATH . '/views/layout_admin.php';