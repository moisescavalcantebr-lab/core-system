<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php'; require __DIR__.'/helpers.php';
projectBlogRequireAdmin();
try {$id=projectBlogId($_GET['id']??null);} catch(InvalidArgumentException $e) {http_response_code(400); exit('Artigo invalido.');}
$post=$id ? projectBlogPost($pdo,$id) : projectBlogNew();
if (!$post) {http_response_code(404); exit('Artigo nao encontrado.');}
if (!$id) $post['author']=$project['owner_name'] ?? '';
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_verify();
    try {
        $saved=projectBlogSave($pdo,$id,$_POST,$_FILES['cover']??[]);
        flash('success','Artigo salvo.'); redirect(PROJECT_URL.'/admin/blog/edit.php?id='.$saved);
    } catch(InvalidArgumentException|DomainException|OutOfBoundsException $e) {
        $error=$e->getMessage(); http_response_code($e instanceof DomainException ? 409 : 422);
        foreach(['title','slug','subtitle','author','category_id','landing_page_id','cta_text','cover_alt','status','revision'] as $key) if(is_string($_POST[$key]??null)) $post[$key]=$_POST[$key];
        try {$post['blocks_json']=json_encode(projectBlogSections($_POST),JSON_THROW_ON_ERROR);} catch(InvalidArgumentException $ignored) {}
    } catch(Throwable $e) {
        error_log('Blog save failed: '.get_class($e));
        $error='Não foi possível salvar o artigo. Tente novamente.'; http_response_code(500);
    }
}
$categories=$pdo->query('SELECT * FROM project_blog_categories ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$landings=projectBlogLandings($pdo);
$sections=json_decode($post['blocks_json'],true,512,JSON_THROW_ON_ERROR);
$title=$id?'Editar artigo':'Novo artigo'; ob_start(); ?>
<link rel="stylesheet" href="<?= PROJECT_URL ?>/assets/blog/admin.css">
<div class="c-page-header"><div><h1><?= $title ?></h1><p>Escreva, revise e publique no Blog do projeto.</p></div><div class="c-page-actions blog-actions"><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/blog/index.php">Voltar</a>
<?php if($id): ?><a class="c-btn-secondary" href="<?= projectBlogEscape(projectBlogUrl($post['slug'],true)) ?>" target="_blank" rel="noopener">Abrir prévia</a><?php endif; ?></div></div>
<?php flash_show(); if($error): ?><div class="c-card" role="alert"><?= projectBlogEscape($error) ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="c-card blog-form" data-blog-editor>
<?= csrf_field() ?><input type="hidden" name="revision" value="<?= (int)$post['revision'] ?>">
<div class="blog-grid"><label>Título<input class="c-input" name="title" maxlength="180" required value="<?= projectBlogEscape($post['title']) ?>"></label><label>Slug<input class="c-input" name="slug" maxlength="190" placeholder="Gerado pelo título se vazio" value="<?= projectBlogEscape($post['slug']) ?>"></label></div>
<label>Resumo<textarea class="c-input" name="subtitle" rows="3" maxlength="500"><?= projectBlogEscape($post['subtitle']) ?></textarea></label>
<div class="blog-grid"><label>Autor<input class="c-input" name="author" maxlength="120" required value="<?= projectBlogEscape($post['author']) ?>"></label>
<label>Categoria<select class="c-input" name="category_id"><option value="">Sem categoria</option><?php foreach($categories as $category): ?><option value="<?= (int)$category['id'] ?>" <?= (int)$post['category_id']===(int)$category['id']?'selected':'' ?>><?= projectBlogEscape($category['name']) ?></option><?php endforeach; ?></select></label></div>
<fieldset><legend>Imagem de capa</legend><div class="blog-grid"><label>Enviar imagem<input class="c-input" type="file" name="cover" accept="image/jpeg,image/png,image/webp"><small>JPEG, PNG ou WebP; até 5 MB.</small></label><label>Descrição da imagem<input class="c-input" name="cover_alt" maxlength="180" value="<?= projectBlogEscape($post['cover_alt']) ?>"></label></div>
<?php if($post['cover_path']!==''): ?><img class="blog-cover-preview" alt="<?= projectBlogEscape($post['cover_alt']) ?>" src="<?= PROJECT_URL ?>/blog-image.php?id=<?= (int)$post['id'] ?>"><label class="blog-checkbox"><input type="checkbox" name="remove_cover" value="1">Remover capa</label><?php endif; ?></fieldset>
<section><h2>Conteúdo por blocos</h2><p>Os títulos, textos e citações usam os blocos do Page Blog. O texto é exibido como escrito; não é necessário HTML.</p>
<div data-blocks><?php foreach($sections as $index=>$section): require __DIR__.'/section.php'; endforeach; ?></div>
<button class="c-btn-secondary" type="button" data-add-block>Adicionar bloco</button></section>
<fieldset><legend>Próximo passo do leitor</legend><div class="blog-grid"><label>Landing page do projeto<select class="c-input" name="landing_page_id"><option value="">Sem CTA</option><?php foreach($landings as $landing): ?><option value="<?= (int)$landing['id'] ?>" <?= (int)$post['landing_page_id']===(int)$landing['id']?'selected':'' ?>><?= projectBlogEscape($landing['title']) ?><?= $landing['status']==='draft'?' (rascunho)':'' ?></option><?php endforeach; ?></select></label>
<label>Texto do botão<input class="c-input" name="cta_text" maxlength="100" value="<?= projectBlogEscape($post['cta_text']) ?>"></label></div><p>Para publicar com CTA, escolha uma landing publicada deste projeto.</p></fieldset>
<div class="blog-grid"><label>Status<select class="c-input" name="status"><option value="draft" <?= $post['status']==='draft'?'selected':'' ?>>Rascunho</option><option value="published" <?= $post['status']==='published'?'selected':'' ?>>Publicado</option></select></label><div class="blog-save"><button class="c-btn-primary">Salvar artigo</button></div></div>
</form>
<template id="blog-section-template"><?php $index=0; $section=['type'=>'blog_content','title'=>'','text'=>'']; require __DIR__.'/section.php'; ?></template>
<script src="<?= PROJECT_URL ?>/assets/blog/editor.js" defer></script>
<?php $content=ob_get_clean(); require APP_PATH.'/views/layout_admin.php';
