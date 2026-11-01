<?php

$title     = $config['title'] ?? '';
$content   = $config['content'] ?? '';
$link      = $config['link'] ?? '';
$mediaType = $config['media_type'] ?? 'image';
$media     = $config['image'] ?? '';

if (!$title && !$content && !$media) return;

$getEmbedUrl = function (string $url): string {
    if (str_contains($url, 'youtube.com') || str_contains($url, 'youtu.be')) {
        preg_match('/(?:youtu\.be\/|v=|embed\/)([^&?\/]+)/', $url, $matches);
        return !empty($matches[1]) ? 'https://www.youtube.com/embed/' . $matches[1] : '';
    }

    if (str_contains($url, 'vimeo.com')) {
        preg_match('/vimeo\.com\/(\d+)/', $url, $matches);
        return !empty($matches[1]) ? 'https://player.vimeo.com/video/' . $matches[1] : '';
    }

    return $url;
};

?>

<section class="block block-blog-content">

    <div class="c-container">

        <article class="blog-content-inner">

            <!-- HEADER -->
            <?php if ($title): ?>
                <header class="blog-content-header">
                    <h2 class="blog-content-title">
                        <?= htmlspecialchars($title) ?>
                    </h2>
                </header>
            <?php endif; ?>

            <!-- MEDIA -->
            <?php if ($media): ?>
                <div class="blog-content-media">

                    <?php if ($mediaType === 'image'): ?>
                        <img 
                            src="<?= htmlspecialchars($media) ?>" 
                            alt="<?= htmlspecialchars($title) ?>">
                    <?php endif; ?>

                    <?php if ($mediaType === 'video'): ?>
                        <div class="blog-video">
                            <iframe 
                                src="<?= htmlspecialchars($getEmbedUrl($media)) ?>" 
                                loading="lazy"
                                allowfullscreen>
                            </iframe>
                        </div>
                    <?php endif; ?>

                </div>
            <?php endif; ?>

            <!-- CONTENT -->
            <?php if ($content): ?>
                <div class="blog-content-body">
                    <?= $content ?>
                </div>
            <?php endif; ?>

            <!-- CTA -->
            <?php if ($link): ?>
                <div class="blog-content-footer">
                    <a href="<?= htmlspecialchars($link) ?>" class="btn btn-primary">
                        Ver mais
                    </a>
                </div>
            <?php endif; ?>

        </article>

    </div>

</section>
