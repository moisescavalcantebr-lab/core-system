<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap/project_bootstrap.php';
require PROJECT_PATH.'/modules/blog/src/blog.php';
$filter=is_string($_GET['category']??null) ? $_GET['category'] : '';
$q=$pdo->prepare("SELECT p.*,c.name AS category_name FROM project_blog_posts p LEFT JOIN project_blog_categories c ON c.id=p.category_id WHERE p.status='published' AND (?='' OR c.slug=?) ORDER BY p.published_at DESC,p.id DESC LIMIT 100");
$q->execute([$filter,$filter]); $posts=$q->fetchAll(PDO::FETCH_ASSOC);
$categories=$pdo->query("SELECT c.* FROM project_blog_categories c WHERE EXISTS(SELECT 1 FROM project_blog_posts p WHERE p.category_id=c.id AND p.status='published') ORDER BY c.name")->fetchAll(PDO::FETCH_ASSOC);
$pageTitle='Blog'; $siteName=$project['name']??'Blog';
require PROJECT_PATH.'/modules/blog/views/head.php'; ?>
<main class="blog-shell"><header class="blog-index-header"><span class="blog-eyebrow">Conteúdo para decidir melhor</span><h1>Blog</h1><p>Demonstrações, comparativos e ideias para colocar em prática.</p></header>
<nav class="blog-categories" aria-label="Categorias"><a <?= $filter===''?'aria-current="page"':'' ?> href="<?= PROJECT_URL ?>/blog.php">Todos os artigos</a><?php foreach($categories as $category): ?><a <?= $filter===$category['slug']?'aria-current="page"':'' ?> href="<?= PROJECT_URL ?>/blog.php?category=<?= rawurlencode($category['slug']) ?>"><?= projectBlogEscape($category['name']) ?></a><?php endforeach; ?></nav>
<?php if(!$posts): ?><section class="blog-empty"><h2>Novos artigos em breve</h2><p>Estamos preparando os próximos conteúdos.</p></section><?php else: ?><div class="blog-cards"><?php foreach($posts as $post): ?><article class="blog-card">
<?php if($post['cover_path']!==''): ?><a tabindex="-1" aria-hidden="true" href="<?= projectBlogEscape(projectBlogUrl($post['slug'])) ?>"><img loading="lazy" src="<?= PROJECT_URL ?>/blog-image.php?id=<?= (int)$post['id'] ?>" alt=""></a><?php endif; ?>
<div class="blog-card-body"><span class="blog-eyebrow"><?= projectBlogEscape($post['category_name']?:'Artigo') ?></span><h2><a href="<?= projectBlogEscape(projectBlogUrl($post['slug'])) ?>"><?= projectBlogEscape($post['title']) ?></a></h2><p><?= projectBlogEscape($post['subtitle']) ?></p><small><?= projectBlogEscape($post['author']) ?></small></div></article><?php endforeach; ?></div><?php endif; ?></main>
<?php require PROJECT_PATH.'/modules/blog/views/foot.php';
