<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap/project_bootstrap.php'; require PROJECT_PATH.'/modules/blog/src/blog.php';
$slug=is_string($_GET['slug']??null) ? $_GET['slug'] : '';
$preview=isset($_GET['preview']);
if ($preview && !projectBlogAdmin()) {http_response_code(404); exit('Artigo nao encontrado.');}
if($preview) {header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow');}
$q=$pdo->prepare('SELECT * FROM project_blog_posts WHERE slug=?'.($preview?'':" AND status='published'").' LIMIT 1'); $q->execute([$slug]); $post=$q->fetch(PDO::FETCH_ASSOC);
if (!$post) {http_response_code(404); header('Cache-Control: no-store'); exit('Artigo nao encontrado.');}
$funnelContext=null;
if(is_file(PROJECT_PATH.'/modules/funil_afiliados/src/funil.php')) {
    require_once PROJECT_PATH.'/modules/funil_afiliados/src/funil.php';
    header('Cache-Control: no-store');
    $funnelContext=funilArticleStart($pdo,$post,$preview);
}
$pageTitle=$post['title']; $siteName=$project['name']??'Blog'; $description=$post['subtitle'];
require PROJECT_PATH.'/modules/blog/views/head.php'; ?>
<main class="blog-shell blog-article"><?php if($preview): ?><div class="blog-preview" role="status">Prévia administrativa — <?= $post['status']==='draft'?'rascunho não publicado':'artigo publicado' ?></div><?php endif; ?>
<?php projectBlogRender($pdo,$post,$funnelContext); ?>
<a class="blog-back" href="<?= PROJECT_URL ?>/blog.php">← Voltar aos artigos</a></main>
<?php require PROJECT_PATH.'/modules/blog/views/foot.php';
