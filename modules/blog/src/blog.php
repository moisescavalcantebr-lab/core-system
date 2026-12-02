<?php
declare(strict_types=1);

function projectBlogEscape(mixed $text): string { return htmlspecialchars(is_scalar($text) ? (string)$text : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function projectBlogAdmin(): bool {
    global $project;
    $user = projectUser();
    return is_array($user) && ($user['role'] ?? '') === 'ADMIN' && ($user['status'] ?? '') === 'active'
        && (int)($user['must_change_password'] ?? 0) === 0
        && ($_SESSION['project_login_context'] ?? null) === (int)($project['id'] ?? 0)
        && (int)($project['id'] ?? 0)>0;
}
function projectBlogRequireAdmin(): void {
    if (!projectBlogAdmin()) { http_response_code(403); exit('Entre novamente no projeto para acessar o Blog. <a href="'.projectBlogEscape(PROJECT_URL.'/admin/login.php').'">Entrar no projeto</a>'); }
    header('Cache-Control: no-store');
}
function projectBlogSlug(string $text): string {
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
    return trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii === false ? $text : $ascii)), '-');
}
function projectBlogText(array $data, string $key, int $max, bool $required = false): string {
    if (!is_string($data[$key] ?? '')) throw new InvalidArgumentException('Campo invalido: '.$key);
    $value = trim($data[$key] ?? '');
    if (($required && $value === '') || mb_strlen($value) > $max) throw new InvalidArgumentException('Confira o campo '.$key.' (maximo '.$max.' caracteres).');
    return $value;
}
function projectBlogId(mixed $value): int {
    if ($value === null || $value === '') return 0;
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
    if ($id === false) throw new InvalidArgumentException('Identificador invalido.');
    return $id;
}
function projectBlogHasLanding(PDO $pdo): bool {
    return (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='landing_page_pages'")->fetchColumn();
}
function projectBlogLandings(PDO $pdo): array {
    return projectBlogHasLanding($pdo) ? $pdo->query("SELECT id,title,slug,status FROM landing_page_pages ORDER BY title")->fetchAll(PDO::FETCH_ASSOC) : [];
}
function projectBlogLanding(PDO $pdo, int $id): ?array {
    if (!$id || !projectBlogHasLanding($pdo)) return null;
    $q=$pdo->prepare("SELECT id,title,slug,status FROM landing_page_pages WHERE id=? AND status='published'"); $q->execute([$id]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
function projectBlogPost(PDO $pdo, int $id): ?array {
    $q=$pdo->prepare('SELECT * FROM project_blog_posts WHERE id=?'); $q->execute([$id]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
function projectBlogNew(): array {
    // Reuse the Core's Page Blog model, copied into this package during preparation.
    $model=json_decode((string)file_get_contents(__DIR__.'/../models/model_blog.json'), true, 512, JSON_THROW_ON_ERROR);
    $sections=[];
    foreach ($model['blocks'] as $block) if ($block['type']==='blog_content') $sections[]=['type'=>'blog_content','title'=>$block['title'],'text'=>''];
    return ['id'=>0,'category_id'=>'','title'=>'','slug'=>'','subtitle'=>'','author'=>'','blocks_json'=>json_encode($sections),
        'cover_path'=>'','cover_alt'=>'','landing_page_id'=>'','cta_text'=>'Conhecer a oferta','status'=>'draft','revision'=>0];
}
function projectBlogSections(array $input): array {
    $sections=$input['sections'] ?? [];
    if (!is_array($sections) || count($sections)>20) throw new InvalidArgumentException('Use ate 20 blocos por artigo.');
    $out=[];
    foreach ($sections as $section) {
        if (!is_array($section)) throw new InvalidArgumentException('Bloco invalido.');
        $type=$section['type'] ?? 'blog_content';
        if (!in_array($type,['blog_content','blog_text','blog_quote'],true)) throw new InvalidArgumentException('Tipo de bloco invalido.');
        $out[]=['type'=>$type,'title'=>projectBlogText($section,'title',180),'text'=>projectBlogText($section,'text',15000)];
    }
    return $out;
}
function projectBlogPayload(PDO $pdo, array $input): array {
    $title=projectBlogText($input,'title',180,true);
    $slug=projectBlogSlug(projectBlogText($input,'slug',190) ?: $title);
    if ($slug==='' || strlen($slug)>190) throw new InvalidArgumentException('Informe um slug valido de ate 190 caracteres.');
    $status=$input['status'] ?? 'draft';
    if (!in_array($status,['draft','published'],true)) throw new InvalidArgumentException('Status invalido.');
    $category=projectBlogId($input['category_id'] ?? null);
    if ($category) { $q=$pdo->prepare('SELECT id FROM project_blog_categories WHERE id=?'); $q->execute([$category]); if (!$q->fetchColumn()) throw new InvalidArgumentException('Categoria nao encontrada neste projeto.'); }
    $landing=projectBlogId($input['landing_page_id'] ?? null);
    if ($landing) {
        $found=false; foreach(projectBlogLandings($pdo) as $page) if ((int)$page['id']===$landing) $found=$page;
        if (!$found || ($status==='published' && $found['status']!=='published')) throw new InvalidArgumentException('Escolha uma landing publicada deste projeto ou remova o destino.');
    }
    $sections=projectBlogSections($input);
    if ($status==='published' && !array_filter($sections,static fn($s)=>trim($s['text'])!=='')) throw new InvalidArgumentException('Escreva o conteudo antes de publicar.');
    $cta=projectBlogText($input,'cta_text',100);
    if ($landing && $cta==='') throw new InvalidArgumentException('Informe o texto do CTA.');
    return ['category_id'=>$category ?: null,'title'=>$title,'slug'=>$slug,'subtitle'=>projectBlogText($input,'subtitle',500),
        'author'=>projectBlogText($input,'author',120,true),'blocks_json'=>json_encode($sections,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
        'cover_alt'=>projectBlogText($input,'cover_alt',180),'landing_page_id'=>$landing ?: null,'cta_text'=>$cta,'status'=>$status];
}
function projectBlogUpload(array $file): string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) throw new InvalidArgumentException('Falha no envio da imagem.');
    if (filesize($file['tmp_name'])>5*1024*1024) throw new InvalidArgumentException('A imagem deve ter ate 5 MB.');
    $info=@getimagesize($file['tmp_name']);
    if (!$info || !in_array($info['mime'],['image/jpeg','image/png','image/webp'],true) || $info[0]*$info[1]>20000000) throw new InvalidArgumentException('Use JPEG, PNG ou WebP de ate 20 megapixels.');
    $image=@imagecreatefromstring((string)file_get_contents($file['tmp_name']));
    if (!$image) throw new InvalidArgumentException('Imagem invalida.');
    $folder=PROJECT_PATH.'/storage/blog/images';
    if (!is_dir($folder) && !mkdir($folder,0750,true)) throw new RuntimeException('Nao foi possivel preparar as imagens.');
    $relative='storage/blog/images/'.bin2hex(random_bytes(16)).'.png';
    imagealphablending($image,false); imagesavealpha($image,true);
    $ok=imagepng($image,PROJECT_PATH.'/'.$relative); imagedestroy($image);
    if (!$ok) throw new RuntimeException('Nao foi possivel gravar a imagem.');
    return $relative;
}
function projectBlogSave(PDO $pdo, int $id, array $input, array $file = []): int {
    $payload=projectBlogPayload($pdo,$input); $revision=projectBlogId($input['revision'] ?? null);
    $newImage='';
    $pdo->beginTransaction();
    try {
        $old=null;
        if ($id) {
            $q=$pdo->prepare('SELECT * FROM project_blog_posts WHERE id=? FOR UPDATE'); $q->execute([$id]); $old=$q->fetch(PDO::FETCH_ASSOC);
            if (!$old) throw new OutOfBoundsException('Artigo nao encontrado.');
            if ((int)$old['revision']!==$revision) throw new DomainException('Este artigo mudou em outra aba. Reabra antes de salvar.');
        }
        $cover=$old['cover_path'] ?? '';
        if (($input['remove_cover'] ?? '')==='1') $cover='';
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) $cover=$newImage=projectBlogUpload($file);
        $payload['cover_path']=$cover;
        if ($cover!=='' && $payload['cover_alt']==='') throw new InvalidArgumentException('Descreva a imagem para acessibilidade.');
        if ($id) {
            $assign=implode(',',array_map(static fn($key)=>$key.'=?',array_keys($payload)));
            $q=$pdo->prepare('UPDATE project_blog_posts SET '.$assign.', revision=revision+1, published_at=CASE WHEN ?=\'published\' THEN COALESCE(published_at,UTC_TIMESTAMP()) ELSE published_at END WHERE id=?');
            $q->execute([...array_values($payload),$payload['status'],$id]);
        } else {
            $payload['published_at']=$payload['status']==='published' ? gmdate('Y-m-d H:i:s') : null;
            $q=$pdo->prepare('INSERT INTO project_blog_posts ('.implode(',',array_keys($payload)).') VALUES ('.implode(',',array_fill(0,count($payload),'?')).')');
            $q->execute(array_values($payload)); $id=(int)$pdo->lastInsertId();
        }
        $pdo->commit(); return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($newImage!=='' && is_file(PROJECT_PATH.'/'.$newImage)) unlink(PROJECT_PATH.'/'.$newImage);
        if ($error instanceof PDOException && $error->getCode()==='23000') throw new InvalidArgumentException('Este slug ja esta em uso ou uma referencia mudou.');
        throw $error;
    }
}
function projectBlogCategorySave(PDO $pdo,array $input): void {
    $name=projectBlogText($input,'name',100,true); $slug=projectBlogSlug($name);
    if ($slug==='') throw new InvalidArgumentException('Nome de categoria invalido.');
    $q=$pdo->prepare('INSERT INTO project_blog_categories(name,slug) VALUES(?,?)');
    try {$q->execute([$name,$slug]);} catch(PDOException $e) {if($e->getCode()==='23000') throw new InvalidArgumentException('Esta categoria ja existe.'); throw $e;}
}
function projectBlogUrl(string $slug, bool $preview=false): string {
    return PROJECT_URL.'/blog-post.php?slug='.rawurlencode($slug).($preview?'&preview=1':'');
}
function projectBlogRender(PDO $pdo,array $post,?array $funnelContext=null): void {
    $blocks=[['type'=>'blog_header','title'=>$post['title'],'subtitle'=>$post['subtitle'],'author'=>$post['author'],
        'date'=>$post['published_at'] ? (new DateTimeImmutable($post['published_at'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y') : 'Rascunho']];
    if ($post['cover_path']!=='') $blocks[]=['type'=>'blog_image','image'=>PROJECT_URL.'/blog-image.php?id='.(int)$post['id'],'caption'=>$post['cover_alt']];
    foreach(json_decode($post['blocks_json'],true,512,JSON_THROW_ON_ERROR) as $section) {
        // The original Core templates render HTML. Editor text is escaped here before entering them.
        $safe=nl2br(projectBlogEscape($section['text']));
        $blocks[]=['type'=>$section['type'],'title'=>$section['title'],'content'=>$safe,'text'=>$section['text'],'media_type'=>'none'];
    }
    $landing=projectBlogLanding($pdo,(int)$post['landing_page_id']);
    if ($landing) $blocks[]=['type'=>'blog_cta','button_text'=>$post['cta_text'],'link'=>$funnelContext!==null&&function_exists('funilBlogCta')?funilBlogCta($funnelContext,$landing):PROJECT_URL.'/landing_page.php?slug='.rawurlencode($landing['slug'])];
    foreach($blocks as $block) {
        if (!in_array($block['type'],['blog_header','blog_content','blog_text','blog_quote','blog_image','blog_cta'],true)) continue;
        (static function(array $block): void {
            $config=$block; $blockClass='block block-'.str_replace('_','-', $block['type']);
            include __DIR__.'/../blocks/'.$block['type'].'.php';
        })($block);
    }
}
