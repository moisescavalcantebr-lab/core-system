<?php

$text   = $config['text'] ?? '';
$author = $config['author'] ?? '';

if (!$text) return;

?>

<section class="block block-blog-quote">

    <div class="c-container">

        <blockquote class="blog-quote-inner">

            <p class="blog-quote-text">
                <?= htmlspecialchars($text) ?>
            </p>

            <?php if ($author): ?>
                <footer class="blog-quote-author">
                    — <?= htmlspecialchars($author) ?>
                </footer>
            <?php endif; ?>

        </blockquote>

    </div>

</section>