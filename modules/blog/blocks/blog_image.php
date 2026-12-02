<?php

$image   = $config['image'] ?? '';
$caption = $config['caption'] ?? '';

if (!$image) return;

?>

<section class="block block-blog-image">

    <div class="c-container">

        <figure class="blog-image-inner">

            <div class="blog-image-media">
                <img 
                    src="<?= htmlspecialchars($image) ?>" 
                    alt="<?= htmlspecialchars($caption ?: 'Imagem do artigo') ?>">
            </div>

            <?php if ($caption): ?>
                <figcaption class="blog-image-caption">
                    <?= htmlspecialchars($caption) ?>
                </figcaption>
            <?php endif; ?>

        </figure>

    </div>

</section>