<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php'; require __DIR__.'/helpers.php';
projectBlogRequireAdmin(); $error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_verify();
    try {projectBlogCategorySave($pdo,$_POST); flash('success','Categoria criada.'); redirect(PROJECT_URL.'/admin/blog/categories.php');}
    catch(InvalidArgumentException $e) {$error=$e->getMessage(); http_response_code(422);}
}
$categories=$pdo->query('SELECT c.*,COUNT(p.id) AS total FROM project_blog_categories c LEFT JOIN project_blog_posts p ON p.category_id=c.id GROUP BY c.id ORDER BY c.name')->fetchAll(PDO::FETCH_ASSOC);
$title='Categorias do Blog'; ob_start(); ?>
<link rel="stylesheet" href="<?= PROJECT_URL ?>/assets/blog/admin.css">
<div class="c-page-header"><div><h1>Categorias do Blog</h1><p>Organize os assuntos dos seus artigos.</p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/blog/index.php">Voltar ao Blog</a></div>
<?php flash_show(); if($error): ?><p class="c-card" role="alert"><?= projectBlogEscape($error) ?></p><?php endif; ?>
<form method="post" class="c-card blog-form"><?= csrf_field() ?><label>Nome da categoria<input class="c-input" name="name" maxlength="100" required value="<?= projectBlogEscape($_POST['name']??'') ?>"></label><button class="c-btn-primary">Criar categoria</button></form>
<div class="c-card"><h2>Categorias</h2><?php if(!$categories): ?><p>Nenhuma categoria criada.</p><?php else: ?><ul><?php foreach($categories as $category): ?><li><?= projectBlogEscape($category['name']) ?> — <?= (int)$category['total'] ?> artigo(s)</li><?php endforeach; ?></ul><?php endif; ?></div>
<?php $content=ob_get_clean(); require APP_PATH.'/views/layout_admin.php';
