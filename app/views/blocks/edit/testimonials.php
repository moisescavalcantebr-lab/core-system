<?php require APP_PATH . '/helpers/form_renderer.php'; ?>

<div class="c-page">

    <div class="c-page-header">
        <h1>Depoimentos</h1>
    </div>

    <div class="c-card">

        <form method="post" action="/app/actions/pages/block_update.php">
                    <?= csrf_field() ?>

            <input type="hidden" name="page_id" value="<?= $pageId ?>">
            <input type="hidden" name="index" value="<?= $index ?>">
            <input type="hidden" name="type" value="testimonials">

            <?php
            $schema = require APP_PATH . '/config/blocks.php';
            $fields = $schema['testimonials']['fields'];

            foreach ($fields as $name => $config) {
                $value = $block[$name] ?? null;
                renderField($name, $config, $value);
            }
            ?>

            <br>

            <button class="c-btn-primary">
                Salvar
            </button>

        </form>

    </div>

</div>