<?php

$content = $config['content'] ?? '';

if (!$content) return;

?>

<div class="blog-text">

    <div class="blog-body">
        <?= $content ?>
    </div>

</div>