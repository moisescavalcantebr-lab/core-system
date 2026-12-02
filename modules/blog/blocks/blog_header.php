<?php
$title = $config['title'] ?? '';
$subtitle = $config['subtitle'] ?? '';
$author = $config['author'] ?? '';
$date = $config['date'] ?? '';
?>

<section class="<?= $blockClass ?> blog-header">

<div class="c-container blog-header-inner">

<h1 class="blog-title"><?= htmlspecialchars($title) ?></h1>

<?php if($subtitle): ?>
<p class="blog-subtitle"><?= htmlspecialchars($subtitle) ?></p>
<?php endif; ?>

<div class="blog-meta">
<?= htmlspecialchars($author) ?> • <?= htmlspecialchars($date) ?>
</div>

</div>

</section>
