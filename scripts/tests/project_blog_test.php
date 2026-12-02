<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
if(PHP_SAPI!=='cli') exit(1);
$root=dirname(__DIR__,2); $config=coreTestConfig($root);
require $root.'/app/helpers/environment.php';
if(!coreIsLaboratory() || !in_array($config['db']['host'],['db','localhost','127.0.0.1'],true)) throw new RuntimeException('Somente laboratorio local.');
foreach(['ROOT_PATH'=>$root,'BASES_PATH'=>$root.'/bases','PROJECTS_PATH'=>$root.'/projects','STORAGE_PATH'=>$root.'/storage'] as $key=>$value) define($key,$value);
require $root.'/app/helpers/base_manifest.php';
require $root.'/app/services/projects/ProjectProvisioner.php';
require $root.'/app/services/projects/ProjectBlogInstaller.php';
$db=$config['db']; $core=new PDO('mysql:host='.$db['host'].';dbname='.$db['name'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function blogTest(bool $ok,string $message): void {if(!$ok) throw new RuntimeException($message);}
function blogTestCleanup(PDO $core,array $fixture): void {
    global $config;
    $slug=$fixture['slug']; $path=realpath(PROJECTS_PATH.'/'.$slug); $parent=realpath(PROJECTS_PATH);
    blogTest((bool)preg_match('/^blog-check-[a-f0-9]{12}$/D',$slug) && $fixture['db_name']===ProjectProvisioner::projectDatabaseName($slug),'Alvo de limpeza invalido.');
    $q=$core->prepare('SELECT owner_email FROM projects WHERE id=? AND slug=?');$q->execute([$fixture['project_id'],$slug]);
    blogTest($q->fetchColumn()==='blog-check@example.invalid','Fixture nao pertence ao teste.');
    blogTest($path!==false && dirname($path)===$parent && !is_link(PROJECTS_PATH.'/'.$slug),'Caminho de limpeza invalido.');
    $items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($items as $item) blogTest(!$item->isLink(),'Link inesperado na fixture.');
    ProjectDatabaseService::fromConfig($config)->remove($fixture['db_name'],ProjectDatabaseConfig::load($path.'/app/config/database.php',PROJECTS_PATH),is_file($path.'/app/config/core_bridge.php')?CoreDatabaseRoles::privateConfig($path.'/app/config/core_bridge.php'):null);
    $core->prepare('DELETE FROM project_access_tokens WHERE project_id=?')->execute([$fixture['project_id']]);
    $core->prepare('DELETE FROM project_logs WHERE project_id=?')->execute([$fixture['project_id']]);
    $core->prepare('DELETE FROM projects WHERE id=? AND slug=?')->execute([$fixture['project_id'],$slug]);
    foreach($items as $item) $item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname()); rmdir($path);
}
$keepFile=$root.'/_deploy/blog-qa-fixtures.json';
if(in_array('--cleanup', $argv,true)) {
    foreach(json_decode((string)file_get_contents($keepFile),true,512,JSON_THROW_ON_ERROR) as $fixture) blogTestCleanup($core,$fixture);
    unlink($keepFile); echo "PASS: fixtures de QA removidas.\n"; exit;
}
blogTest(!is_file($keepFile),'Limpe as fixtures anteriores antes de executar novamente.');
$fixtures=[]; $handles=[]; $keep=false;
function blogHttp($handle,string $slug,string $route,?array $data=null): array {
    curl_setopt_array($handle,[CURLOPT_URL=>'https://127.0.0.1/projects/'.$slug.'/web/'.$route,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,
        CURLOPT_SSL_VERIFYPEER=>false,CURLOPT_SSL_VERIFYHOST=>0,CURLOPT_HTTPHEADER=>['Host: localhost:8443'],CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>20]);
    if($data===null) curl_setopt($handle,CURLOPT_HTTPGET,true); else {curl_setopt($handle,CURLOPT_POST,true); curl_setopt($handle,CURLOPT_POSTFIELDS,$data);}
    $all=curl_exec($handle); blogTest(is_string($all),'Falha de transporte HTTP.');
    $size=curl_getinfo($handle,CURLINFO_HEADER_SIZE); $body=substr($all,$size);
    blogTest(!preg_match('/(?:Fatal error|Warning:|Parse error|Stack trace:)/',$body),'Erro PHP na rota '.$route.': '.substr($body,0,1000));
    return ['status'=>curl_getinfo($handle,CURLINFO_RESPONSE_CODE),'body'=>$body,'headers'=>substr($all,0,$size)];
}
function blogCsrf(array $response): string {preg_match('/name="_csrf" value="([a-f0-9]+)"/',$response['body'],$match);blogTest(!empty($match[1]),'CSRF ausente.');return $match[1];}
function blogLogin($h,string $slug,string $login): void {
    $token=blogCsrf(blogHttp($h,$slug,'admin/login.php'));
    $result=blogHttp($h,$slug,'admin/login_action.php',['_csrf'=>$token,'email'=>$login,'password'=>'Blog-fixture-HTTP-72!']);
    blogTest($result['status']===302 || $result['status']===303,'Login da fixture falhou.');
}
try {
    $baseId=(int)$core->query("SELECT id FROM bases WHERE slug='marketing' AND status=1")->fetchColumn();blogTest($baseId>0,'Base Marketing ausente.');
    for($i=0;$i<2;$i++) {
        $slug='blog-check-'.bin2hex(random_bytes(6));
        $f=ProjectProvisioner::createFreeProject($core,['name'=>'Blog • Teste local','slug'=>$slug,'owner_name'=>'Teste do Blog','owner_email'=>'blog-check@example.invalid','base_id'=>$baseId]);
        $fixtures[]=$f; $path=PROJECTS_PATH.'/'.$slug;
        $d=require $path.'/app/config/database.php'; $pdo=new PDO('mysql:host='.$d['host'].';dbname='.$d['name'].';charset=utf8mb4',$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        ProjectBlogInstaller::install($pdo,$path);
        $stmt=$pdo->prepare('INSERT INTO project_users(name,email,username,password,role,status) VALUES(?,?,?,?,?,?)');
        foreach([['Admin','blog-check@example.invalid','admin','ADMIN'],['Leitor','reader@example.invalid','reader','CLIENT']] as [$name,$email,$username,$role]) $stmt->execute([$name,$email,$username,password_hash('Blog-fixture-HTTP-72!',PASSWORD_DEFAULT),$role,'active']);
        $pdo->exec("INSERT INTO landing_page_pages(title,slug,headline,status) VALUES('Oferta de demonstracao','oferta-demo','Exemplo para testes','published'),('Oferta rascunho','oferta-rascunho','Rascunho','draft')");
        $fixtures[$i]['pdo']=$pdo;
    }
    [$a,$b]=$fixtures; $pdo=$a['pdo']; $slug=$a['slug'];
    $admin=curl_init();$guest=curl_init();$reader=curl_init();$other=curl_init();$handles=[$admin,$guest,$reader,$other];
    blogLogin($admin,$slug,'blog-check@example.invalid'); blogLogin($reader,$slug,'reader'); blogLogin($other,$b['slug'],'blog-check@example.invalid');
    blogTest(blogHttp($guest,$slug,'admin/blog/index.php')['status']===403,'Anonimo entrou no editor.');
    blogTest(blogHttp($reader,$slug,'admin/blog/index.php')['status']===403,'Leitor entrou no editor.');
    blogTest(blogHttp($other,$slug,'admin/blog/index.php')['status']===403,'Sessao de outro projeto aceita.');
    $catToken=blogCsrf(blogHttp($admin,$slug,'admin/blog/categories.php'));
    blogTest(blogHttp($admin,$slug,'admin/blog/categories.php',['_csrf'=>'invalid','name'=>'Recusada'])['status']===403,'Categoria sem CSRF aceita.');
    blogTest(blogHttp($admin,$slug,'admin/blog/categories.php',['_csrf'=>$catToken,'name'=>'Demonstrações'])['status']===302,'Categoria nao criada.');
    $category=(int)$pdo->query('SELECT id FROM project_blog_categories')->fetchColumn();
    blogTest($category>0 && (int)$b['pdo']->query('SELECT COUNT(*) FROM project_blog_categories')->fetchColumn()===0,'Categoria vazou para outro projeto.');
    $token=blogCsrf(blogHttp($admin,$slug,'admin/blog/edit.php'));
    $input=['_csrf'=>$token,'revision'=>'0','title'=>'Como avaliar uma ferramenta','slug'=>'avaliar-ferramenta','subtitle'=>'Uma demonstração para validar o Blog.','author'=>'Teste do Blog','category_id'=>(string)$category,'landing_page_id'=>'1','cta_text'=>'Ver demonstração','status'=>'draft','cover_alt'=>'Capa de demonstração',
        'sections[0][type]'=>'blog_content','sections[0][title]'=>'Comece pelo problema','sections[0][text]'=>'Compare o que você precisa resolver antes de escolher uma ferramenta.',
        'sections[1][type]'=>'blog_quote','sections[1][title]'=>'','sections[1][text]'=>'Uma demonstração clara vale mais que uma promessa.',
        'sections[2][type]'=>'blog_content','sections[2][title]'=>'Faça um teste pequeno','sections[2][text]'=>'Avalie os recursos e confira as condições da oferta.'];
    blogTest(blogHttp($admin,$slug,'admin/blog/edit.php',array_replace($input,['_csrf'=>'invalid']))['status']===403,'Artigo sem CSRF aceito.');
    blogTest(blogHttp($reader,$slug,'admin/blog/edit.php',$input)['status']===403,'Leitor escreveu artigo.');
    $image=sys_get_temp_dir().'/blog-fixture-'.bin2hex(random_bytes(5)).'.png'; $im=imagecreatetruecolor(960,540);imagefill($im,0,0,imagecolorallocate($im,38,74,104));imagepng($im,$image);imagedestroy($im);
    try {$result=blogHttp($admin,$slug,'admin/blog/edit.php',$input+['cover'=>new CURLFile($image,'image/png','cover.png')]);} finally {unlink($image);}
    blogTest($result['status']===302,'Rascunho nao salvo: '.$result['body']);
    $post=$pdo->query('SELECT * FROM project_blog_posts')->fetch(PDO::FETCH_ASSOC);$id=(int)$post['id'];
    blogTest(blogHttp($guest,$slug,'blog-post.php?slug=avaliar-ferramenta')['status']===404,'Rascunho publico.');
    blogTest(blogHttp($guest,$slug,'blog-post.php?slug=avaliar-ferramenta&preview=1')['status']===404,'Preview anonimo exposto.');
    blogTest(blogHttp($reader,$slug,'blog-post.php?slug=avaliar-ferramenta&preview=1')['status']===404,'Preview exposto a leitor.');
    blogTest(blogHttp($other,$slug,'blog-post.php?slug=avaliar-ferramenta&preview=1')['status']===404,'Preview exposto a outro projeto.');
    blogTest(blogHttp($guest,$slug,'blog-image.php?id='.$id)['status']===404,'Imagem de rascunho exposta.');
    blogTest(blogHttp($guest,$slug,'../'.$post['cover_path'])['status']===403,'Arquivo privado exposto diretamente.');
    $preview=blogHttp($admin,$slug,'blog-post.php?slug=avaliar-ferramenta&preview=1');
    blogTest($preview['status']===200 && str_contains(strtolower($preview['headers']),'no-store') && str_contains(strtolower($preview['headers']),'noindex'),'Preview administrativo sem protecao.');
    blogTest(!str_contains(blogHttp($guest,$slug,'blog.php')['body'],'Como avaliar uma ferramenta'),'Rascunho apareceu no indice.');
    $edit=blogHttp($admin,$slug,'admin/blog/edit.php?id='.$id);blogTest(str_contains($edit['body'],'data-blog-editor'),'Editor de artigo existente falhou.');
    $input['revision']='1';$input['status']='published';
    blogTest(blogHttp($admin,$slug,'admin/blog/edit.php?id='.$id,array_replace($input,['landing_page_id'=>'2']))['status']===422,'Publicacao com CTA de rascunho aceita.');
    blogTest(blogHttp($admin,$slug,'admin/blog/edit.php?id='.$id,$input)['status']===302,'Publicacao falhou.');
    $post=$pdo->query('SELECT * FROM project_blog_posts WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);$published=$post['published_at'];
    $public=blogHttp($guest,$slug,'blog-post.php?slug=avaliar-ferramenta');
    blogTest($public['status']===200 && str_contains($public['body'],'landing_page.php?slug=oferta-demo'),'Artigo ou CTA publicado ausente.');
    blogTest(blogHttp($guest,$slug,'blog-image.php?id='.$id)['status']===200,'Capa publicada nao abriu.');
    $list=blogHttp($guest,$slug,'blog.php?category=demonstracoes');blogTest(str_contains($list['body'],'Como avaliar uma ferramenta'),'Filtro por categoria falhou.');
    blogTest(!str_contains(blogHttp($guest,$b['slug'],'blog.php')['body'],'Como avaliar uma ferramenta'),'Artigo apareceu em outro projeto.');
    blogTest(blogHttp($admin,$slug,'admin/blog/edit.php?id='.$id,$input)['status']===409,'Revisao antiga sobrescreveu conteudo.');
    $input['revision']='2';$input['sections[0][text]']='<script>alert(1)</script><img src=x onerror=alert(1)> Texto seguro.';
    blogTest(blogHttp($admin,$slug,'admin/blog/edit.php?id='.$id,$input)['status']===302,'Edicao publicada falhou.');
    $public=blogHttp($guest,$slug,'blog-post.php?slug=avaliar-ferramenta');
    blogTest(str_contains($public['body'],'&lt;script&gt;') && !str_contains($public['body'],'<script>'),'HTML do editor executavel.');
    $pdo->exec("UPDATE landing_page_pages SET status='draft' WHERE id=1");
    blogTest(!str_contains(blogHttp($guest,$slug,'blog-post.php?slug=avaliar-ferramenta')['body'],'landing_page.php?slug=oferta-demo'),'CTA para landing retirada continuou visivel.');
    $pdo->exec("UPDATE landing_page_pages SET status='published' WHERE id=1");
    $input['revision']='3';$input['status']='draft';$input['sections[0][text]']='Compare o que você precisa resolver antes de escolher uma ferramenta.';
    blogTest(blogHttp($admin,$slug,'admin/blog/edit.php?id='.$id,$input)['status']===302,'Retirada do ar falhou.');
    blogTest(blogHttp($guest,$slug,'blog-post.php?slug=avaliar-ferramenta')['status']===404,'Artigo retirado continuou publico.');
    $input['revision']='4';$input['status']='published';
    blogTest(blogHttp($admin,$slug,'admin/blog/edit.php?id='.$id,$input)['status']===302,'Republicacao falhou.');
    blogTest($pdo->query('SELECT published_at FROM project_blog_posts WHERE id='.$id)->fetchColumn()===$published,'Data da primeira publicacao mudou.');
    $dup=$input;$dup['revision']='0'; blogTest(blogHttp($admin,$slug,'admin/blog/edit.php',$dup)['status']===422,'Slug duplicado aceito.');
    ProjectBlogInstaller::install($pdo,PROJECTS_PATH.'/'.$slug);ProjectBlogInstaller::install($pdo,PROJECTS_PATH.'/'.$slug);
    blogTest((int)$pdo->query('SELECT COUNT(*) FROM project_blog_posts')->fetchColumn()===1 && is_file(PROJECTS_PATH.'/'.$slug.'/'.$post['cover_path']),'Atualizacao perdeu artigo ou imagem.');
    $pdo->exec("UPDATE project_users SET status='blocked' WHERE role='ADMIN'");
    blogTest(blogHttp($admin,$slug,'blog-post.php?slug=avaliar-ferramenta&preview=1')['status']===404,'Admin bloqueado abriu preview.');
    $pdo->exec("UPDATE project_users SET status='active' WHERE role='ADMIN'");
    echo "PASS: categorias, criacao, upload privado, preview protegido, publicacao, edicao, CSRF, HTML seguro, conflito, CTA e retirada do ar.\n";
    echo "PASS: isolamento entre projetos/roles, admin bloqueado, data preservada e reinstalacao idempotente.\n";
    if(in_array('--keep-ui',$argv,true)) {
        $safe=array_map(static function($f){unset($f['pdo']);return $f;},$fixtures);
        if(!is_dir(dirname($keepFile))) mkdir(dirname($keepFile),0700,true);
        file_put_contents($keepFile,json_encode($safe,JSON_PRETTY_PRINT));$keep=true;
        echo 'QA: https://localhost:8443/projects/'.$slug.'/web/blog.php'."\n";
    }
} finally {
    foreach($handles as $handle) curl_close($handle);
    if(!$keep) foreach($fixtures as $fixture) blogTestCleanup($core,$fixture);
}
echo $keep ? "QA: fixtures temporarias preservadas para conferencia visual.\n" : "PASS: fixtures removidas; projeto pessoal e dados reais preservados.\n";
