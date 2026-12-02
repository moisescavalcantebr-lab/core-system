<?php

$text  = $config['text'] ?? '';
$btn   = $config['button_text'] ?? '';
$link  = $config['link'] ?? '#';
$align = $config['align'] ?? 'center';

$label = $btn ?: $text ?: 'Saiba mais';

if (!$label) return;

?>

<section class="block block-blog-cta">

    <div class="c-container text-<?= htmlspecialchars($align) ?>">

        <div class="blog-cta-inner">

            <a 
                href="<?= htmlspecialchars($link) ?>" 
                class="btn btn-primary"
            >
                <?= htmlspecialchars($label) ?>
            </a>

        </div>

    </div>

</section>