<?php if (!defined('PROJECT_PATH')) {http_response_code(404); exit;} ?>
<fieldset data-block><legend>Bloco <span data-number><?= $index+1 ?></span></legend>
<div class="blog-grid"><label>Tipo<select class="c-input" name="sections[<?= $index ?>][type]" data-field="type"><?php foreach(['blog_content'=>'Conteúdo com título','blog_text'=>'Texto','blog_quote'=>'Citação'] as $type=>$label): ?><option value="<?= $type ?>" <?= $section['type']===$type?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label>
<label>Título do bloco<input class="c-input" name="sections[<?= $index ?>][title]" data-field="title" maxlength="180" value="<?= projectBlogEscape($section['title']) ?>"></label></div>
<label>Texto<textarea class="c-input" name="sections[<?= $index ?>][text]" data-field="text" rows="6" maxlength="15000"><?= projectBlogEscape($section['text']) ?></textarea></label>
<div class="blog-actions"><button class="c-btn-secondary" type="button" data-move="up">Subir</button><button class="c-btn-secondary" type="button" data-move="down">Descer</button><button class="c-btn-secondary" type="button" data-remove>Remover bloco</button></div></fieldset>
