<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
require __DIR__.'/helpers.php';
projectBlogRequireAdmin();
$title='Blog';
$posts=$pdo->query('SELECT p.*,c.name AS category_name FROM project_blog_posts p LEFT JOIN project_blog_categories c ON c.id=p.category_id ORDER BY p.updated_at DESC,p.id DESC')->fetchAll(PDO::FETCH_ASSOC);
ob_start(); ?>
<link rel="stylesheet" href="<?= PROJECT_URL ?>/assets/blog/admin.css">
<div class="c-page-header"><div><h1>Blog</h1><p>Artigos e comparativos da sua operação.</p></div><div class="c-page-actions blog-actions">
<a class="c-btn-secondary" href="<?= PROJECT_URL ?>/blog.php" target="_blank" rel="noopener">Ver blog</a>
<a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/blog/categories.php">Categorias</a>
<a class="c-btn-primary" href="<?= PROJECT_URL ?>/admin/blog/edit.php">Novo artigo</a></div></div>
<?php flash_show(); ?>
<div class="c-card">
<?php if (!$posts): ?><h2>Seu primeiro artigo começa aqui</h2><p>Crie uma demonstração ou comparação e conecte a uma landing page do projeto.</p>
<?php else: ?><div class="c-table-wrap"><table class="c-table"><thead><tr><th>Artigo</th><th>Categoria</th><th>Status</th><th>Ações</th></tr></thead><tbody>
<?php foreach($posts as $post): ?><tr><td><strong><?= projectBlogEscape($post['title']) ?></strong><br><small><?= projectBlogEscape($post['slug']) ?></small></td><td><?= projectBlogEscape($post['category_name'] ?: 'Sem categoria') ?></td><td><?= $post['status']==='published'?'Publicado':'Rascunho' ?></td><td><div class="blog-actions">
<a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/blog/edit.php?id=<?= (int)$post['id'] ?>">Editar</a>
<a class="c-btn-secondary" href="<?= projectBlogEscape(projectBlogUrl($post['slug'],$post['status']==='draft')) ?>" target="_blank" rel="noopener"><?= $post['status']==='draft'?'Prévia':'Ver artigo' ?></a></div></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></div>
<?php $content=ob_get_clean(); require APP_PATH.'/views/layout_admin.php';
