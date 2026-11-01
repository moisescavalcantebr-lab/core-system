<?php
header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= projectBlogEscape($pageTitle.' · '.$siteName) ?></title><meta name="description" content="<?= projectBlogEscape($description??'Artigos, demonstrações e comparativos.') ?>">
<link rel="stylesheet" href="<?= PROJECT_URL ?>/assets/blog/public.css">
<?php foreach(['blog_header','blog_content','blog_image','blog_text','blog_quote','blog_cta'] as $block): ?><link rel="stylesheet" href="<?= PROJECT_URL ?>/assets/blog/<?= $block ?>.css"><?php endforeach; ?></head>
<body><a class="blog-skip" href="#blog-content">Pular para o conteúdo</a><header class="blog-site-header"><a class="blog-brand" href="<?= PROJECT_URL ?>/blog.php"><?= projectBlogEscape($siteName) ?></a><a href="<?= PROJECT_URL ?>/blog.php">Blog</a></header><div id="blog-content">
