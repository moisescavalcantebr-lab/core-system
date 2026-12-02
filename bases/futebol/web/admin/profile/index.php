<?php
declare(strict_types=1);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';

requireProjectAuth();
if(projectUserRole()==='PLAYER'&&is_file(__DIR__.'/../player/access.php')){
    require_once __DIR__.'/../player/access.php';playerAreaRequire($pdo);
    redirect(PROJECT_URL.'/admin/player/index.php');
}


$user = projectUser();

$title = 'Meu Perfil';

ob_start();
?>
<div class="c-page c-system-page">
    <div class="c-page-header"><div><h1 class="c-page-title">Meu Perfil</h1><p class="c-page-subtitle">Gerencie seus dados e a segurança do seu acesso.</p></div></div>
    <div class="c-page-content">
        <?php flash_show(); ?>
        <form method="post" action="<?= PROJECT_URL ?>/admin/profile/save.php" enctype="multipart/form-data" class="c-form c-system-form">
            <?= csrf_field(); ?>
            <div class="c-system-grid">
                <div class="c-system-stack">
                    <section class="c-form-section">
                        <div class="c-form-section-title"><h2>Dados pessoais</h2><p>Confira como você aparece no projeto.</p></div>
                        <div class="c-form-grid">
                            <div class="c-form-group"><label for="profile-name">Nome</label><input class="c-input" id="profile-name" name="name" autocomplete="name" value="<?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="c-form-group"><label for="profile-email">E-mail</label><input class="c-input" id="profile-email" type="email" autocomplete="email" value="<?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>" disabled><small>O e-mail identifica sua conta de acesso.</small></div>
                        </div>
                    </section>
                    <section class="c-form-section">
                        <div class="c-form-section-title"><h2>Segurança</h2><p>Deixe os campos em branco para manter a senha atual.</p></div>
                        <div class="c-form-grid">
                            <div class="c-form-group"><label for="profile-password">Nova senha</label><input class="c-input" id="profile-password" type="password" name="password" autocomplete="new-password"></div>
                            <div class="c-form-group"><label for="profile-confirm-password">Confirmar nova senha</label><input class="c-input" id="profile-confirm-password" type="password" name="confirm_password" autocomplete="new-password"></div>
                        </div>
                    </section>
                </div>
                <section class="c-form-section c-system-photo">
                    <div class="c-form-section-title"><h2>Foto do perfil</h2><p>Uma imagem para identificar sua conta.</p></div>
                    <div class="c-system-avatar">
                        <?php if (!empty($user['avatar'])): ?>
                            <img src="<?= PROJECT_URL ?>/<?= htmlspecialchars($user['avatar'], ENT_QUOTES, 'UTF-8') ?>" alt="Foto do perfil">
                        <?php else: ?>
                            <span aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($user['name'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="c-form-group"><label for="profile-avatar">Escolher imagem</label><input type="file" id="profile-avatar" name="avatar" class="c-input" accept="image/jpeg,image/png,image/webp"><small>JPG, PNG ou WebP.</small></div>
                    <?php if (!empty($user['avatar'])): ?><label class="c-check-label"><input type="checkbox" name="remove_avatar">Remover foto atual</label><?php endif; ?>
                </section>
            </div>
            <div class="c-form-actions"><button type="submit" class="c-btn-secondary c-form-save">Salvar alterações</button></div>
        </form>
    </div>
</div>

<?php
$content = ob_get_clean();

$rightSidebarEnabled = true;

$rightSidebarContent = '
<div class="c-card">
    <h3>Informações</h3>
    <p>Mantenha seus dados atualizados e seguros.</p>
</div>
';

require APP_PATH . '/views/layout_admin.php';
