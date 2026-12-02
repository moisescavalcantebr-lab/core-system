<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);require $root.'/app/tests/database_config.php';require $root.'/modules/almoxarifado/web/admin/almoxarifado/service.php';
$db=coreTestConfig($root)['db'];$server=new PDO('mysql:host='.$db['host'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$tag=bin2hex(random_bytes(6));$name='test_epi_'.$tag;$fixture=sys_get_temp_dir().'/'.$name;$checks=0;$process=null;$clients=[];
function epiCheck(bool $condition,string $message):void{global$checks;if(!$condition)throw new RuntimeException($message);$checks++;}
function epiReject(callable $call,string $message):void{try{$call();}catch(DomainException){epiCheck(true,$message);return;}throw new RuntimeException($message);}
function epiCopy(string $from,string $to):void{if(!is_dir($to))mkdir($to,0700,true);foreach(scandir($from)as$f){if($f==='.'||$f==='..')continue;if(is_dir($from.'/'.$f))epiCopy($from.'/'.$f,$to.'/'.$f);else copy($from.'/'.$f,$to.'/'.$f);}}
try{
    $server->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$db['name']=$name;$pdo=new PDO('mysql:host='.$db['host'].';dbname='.$name.';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec((string)file_get_contents($root.'/bases/base/app/database/schema.sql'));$pdo->exec((string)file_get_contents($root.'/modules/participantes/database/schema.sql'));
    $schema=(string)file_get_contents($root.'/modules/almoxarifado/database/schema.sql');$pdo->exec($schema);$pdo->exec($schema);
    $insert=$pdo->prepare("INSERT INTO project_users(id,name,email,password,role,status,must_change_password) VALUES(?,?,?,?,?,'active',0)");foreach([1=>'ADMIN',2=>'CLIENT',3=>'CLIENT']as$id=>$role)$insert->execute([$id,'Fixture '.$id,'fixture'.$id.'@example.invalid',password_hash('fixture-password',PASSWORD_DEFAULT),$role]);
    $pdo->exec("INSERT INTO participants(user_id,name,status) VALUES(2,'Funcionário A','active'),(3,'Funcionário B','active')");
    $service=new EpiService($pdo);$product=(int)$pdo->query('SELECT id FROM epi_products')->fetchColumn();epiCheck((int)$pdo->query('SELECT COUNT(*) FROM epi_products')->fetchColumn()===1,'Schema repetido duplicou o produto inicial.');

    $emptyDashboard=$service->dashboardSummary(1,new DateTimeImmutable('2026-12-02T12:00:00-03:00'));
    epiCheck($emptyDashboard['counts']===['awaiting_review'=>0,'in_progress'=>0,'ready'=>0,'delivered_month'=>0]&&$emptyDashboard['oldest']===[],'Dashboard vazia não apresentou zeros e ausência de pendências.');
    epiReject(fn()=>$service->dashboardSummary(2),'Funcionário acessou resumo geral administrativo.');
    $pdo->beginTransaction();
    try{
        $add=$pdo->prepare("INSERT INTO epi_requests(product_id,user_id,employee_name,product_name,reason,status,open_slot,delivered_at,created_at) VALUES(?,2,'Fixture 2',?,'Teste dashboard',?,NULL,?,?)");
        for($n=0;$n<107;$n++)$add->execute([$product,'Pendência '.$n,'requested',null,gmdate('Y-m-d H:i:s',strtotime('2026-12-01 03:00:00 UTC')+$n*60)]);
        foreach(['reviewing','approved','preparing','ready','rejected','cancelled']as$status)$add->execute([$product,'Estado '.$status,$status,null,'2026-12-02 10:00:00']);
        foreach(['2026-12-01 02:59:59','2026-12-01 03:00:00','2027-01-01 02:59:59','2027-01-01 03:00:00']as$at)$add->execute([$product,'Entrega limite','delivered',$at,'2026-12-02 10:00:00']);
        $summary=$service->dashboardSummary(1,new DateTimeImmutable('2026-12-02T12:00:00-03:00'));
        epiCheck($summary['counts']['awaiting_review']===108,'Dashboard truncou pendências nas últimas 100 solicitações.');
        epiCheck($summary['counts']['in_progress']===2&&$summary['counts']['ready']===1,'Dashboard contou estados incorretamente.');
        epiCheck($summary['counts']['delivered_month']===2&&$summary['month']==='12/2026','Entregas não respeitam início/fim do mês em Brasília.');
        epiCheck(count($summary['oldest'])===5&&array_column($summary['oldest'],'product_name')===['Pendência 0','Pendência 1','Pendência 2','Pendência 3','Pendência 4'],'Dashboard não prioriza as cinco pendências mais antigas.');
        epiCheck(!array_key_exists('delivery_photo',$summary['oldest'][0])&&!array_key_exists('reason',$summary['oldest'][0]),'Resumo carregou fotos ou conteúdo desnecessário.');
        $pdo->exec("UPDATE project_users SET status='blocked' WHERE id=1");
        epiReject(fn()=>$service->dashboardSummary(1),'Admin bloqueado acessou resumo.');
    }finally{$pdo->rollBack();}
    $im=imagecreatetruecolor(12,12);ob_start();imagepng($im);$photo=(string)ob_get_clean();imagedestroy($im);
    epiCheck(str_starts_with(EpiService::image($photo),"\xff\xd8"),'Imagem não normalizada.');epiReject(fn()=>EpiService::image('<svg onload="alert(1)"></svg>'),'SVG aceito.');epiReject(fn()=>EpiService::image(str_repeat('x',5*1024*1024+1)),'Foto maior que o limite aceita.');
    $service->saveProduct(1,$product,'EPI demonstrativo','Uso em testes',true,$photo);epiReject(fn()=>$service->saveProduct(2,$product,'Adulterado','',true,null),'Funcionário alterou catálogo.');
    $id=$service->request(2,$product,'Desgaste do equipamento antigo',$photo);epiCheck($service->find(2,$id)['quantity']===1,'Quantidade diferente de um.');
    epiCheck((int)$service->find(1,$id)['has_used_photo']===1&&$service->photo(1,'used',$id)===$service->photo(2,'used',$id),'Admin não recebeu foto do EPI usado.');
    epiReject(fn()=>$service->photo(3,'used',$id),'Foto de EPI usado atravessou funcionário.');
    $countBefore=(int)$pdo->query('SELECT COUNT(*) FROM epi_requests')->fetchColumn();
    epiReject(fn()=>$service->request(3,$product,'Foto inválida','<svg>bad</svg>'),'Foto inválida aceita na solicitação.');
    epiCheck((int)$pdo->query('SELECT COUNT(*) FROM epi_requests')->fetchColumn()===$countBefore,'Foto inválida deixou pedido parcial.');
    epiReject(fn()=>$service->request(2,$product,'Duplicado'),'Pedido duplicado aceito.');epiReject(fn()=>$service->request(1,$product,'Admin'),'Administrador solicitou como funcionário.');epiReject(fn()=>$service->find(3,$id),'Outro funcionário acessou pedido.');
    epiCheck($service->requests(3)===[],'Histórico atravessou funcionário.');epiReject(fn()=>$service->transition(2,$id,'requested','approved',''),'Funcionário aprovou pedido.');epiReject(fn()=>$service->transition(1,$id,'requested','ready',''),'Admin pulou etapas.');
    $service->transition(1,$id,'requested','reviewing','Em análise');epiReject(fn()=>$service->transition(1,$id,'requested','approved',''),'Atualização desatualizada aceita.');
    $service->transition(1,$id,'reviewing','approved','Aprovado');$service->transition(1,$id,'approved','preparing','Separando o EPI');$service->transition(1,$id,'preparing','ready','Retire no almoxarifado');
    epiReject(fn()=>$service->transition(2,$id,'ready','cancelled',''),'Funcionário cancelou pedido pronto.');
    epiReject(fn()=>$service->transition(1,$id,'ready','delivered','',true),'Entrega sem foto aceita.');epiReject(fn()=>$service->transition(1,$id,'ready','delivered','',false,'',$photo),'Entrega sem devolução nem justificativa aceita.');
    $service->transition(1,$id,'ready','delivered','Entrega registrada',false,'Equipamento antigo extraviado, justificativa avaliada.',$photo);
    epiCheck($service->find(2,$id)['status']==='delivered','Entrega não concluída.');epiCheck(count($service->events(2,$id))===6,'Histórico incompleto.');epiCheck($service->photo(1,'delivery',$id)===$service->photo(2,'delivery',$id),'Foto não acessível ao responsável.');epiReject(fn()=>$service->photo(3,'delivery',$id),'Foto atravessou funcionário.');
    $second=$service->request(2,$product,'Nova troca após a entrega');epiCheck((int)$service->find(1,$second)['has_used_photo']===0,'Pedido sem foto perdeu compatibilidade.');$service->transition(2,$second,'requested','cancelled','Desisti');$third=$service->request(2,$product,'Troca novamente');epiReject(fn()=>$service->transition(1,$third,'requested','rejected',''),'Recusa sem justificativa aceita.');$service->transition(1,$third,'requested','rejected','EPI ainda está adequado');
    $pdo->exec("UPDATE participants SET status='inactive' WHERE user_id=2");epiReject(fn()=>$service->requests(2),'Funcionário inativo acessou dados.');$pdo->exec("UPDATE participants SET status='active' WHERE user_id=2;UPDATE project_users SET status='blocked' WHERE id=2");epiReject(fn()=>$service->requests(2),'Usuário bloqueado acessou dados.');$pdo->exec("UPDATE project_users SET status='active' WHERE id=2");
    $sized=$service->saveProduct(1,0,'Calçado de segurança','Com numeração',true,null,'38, 40, 42');
    epiCheck($sized!==$product,'Cadastro de novo produto alterou o existente.');
    epiCheck(EpiService::parseSizes("P, M\nG, p")===['p','M','G'],'Normalização de tamanhos inválida.');
    epiReject(fn()=>$service->request(3,$sized,'Troca sem escolher tamanho'),'Produto numerado aceitou tamanho vazio.');
    epiReject(fn()=>$service->request(3,$sized,'Tamanho adulterado',null,'99'),'Tamanho não cadastrado aceito.');
    $sizedRequest=$service->request(3,$sized,'Sola desgastada',null,'40');epiCheck($service->find(1,$sizedRequest)['size_label']==='40','Pedido não registrou numeração.');
    $service->saveProduct(1,$sized,'Calçado de segurança','Opções atualizadas',true,null,'38,42');

    epiCheck($service->find(1,$sizedRequest)['size_label']==='40','Mudança no catálogo alterou tamanho de pedido existente.');
    epiReject(fn()=>$service->request(3,$sized,'Outro tamanho',null,'38'),'Troca de tamanho burlou bloqueio de pedido aberto.');
    $service->transition(3,$sizedRequest,'requested','cancelled','Cancelado para teste');

    $batchA=$service->saveProduct(1,0,'Capacete lote','',true,null,'');
    $batchB=$service->saveProduct(1,0,'Óculos lote','',true,null,'');
    $beforeBatch=(int)$pdo->query('SELECT COUNT(*) FROM epi_requests')->fetchColumn();
    epiReject(fn()=>$service->requestBatch(2,[['product_id'=>$batchA,'reason'=>'','photo'=>null,'size'=>'']]),'Item sem foto nem texto aceito.');
    epiReject(fn()=>$service->requestBatch(2,[['product_id'=>$batchA,'reason'=>'Teste','photo'=>null,'size'=>''],['product_id'=>$batchB,'reason'=>'Teste','photo'=>null,'size'=>'Inválido']]),'Lote com tamanho inválido aceito.');
    epiCheck((int)$pdo->query('SELECT COUNT(*) FROM epi_requests')->fetchColumn()===$beforeBatch,'Lote inválido deixou pedido parcial.');
    $batch=$service->requestBatch(2,[['product_id'=>$batchA,'reason'=>'','photo'=>$photo,'size'=>''],['product_id'=>$batchB,'reason'=>'Sem foto','photo'=>'bad-image','size'=>'']],true);
    epiCheck(count($batch['ids'])===2&&$batch['photo_warnings']===[$batchB],'Lote não informou foto inválida com texto.');
    epiCheck($service->find(2,$batch['ids'][0])['reason']===''&&(int)$service->find(2,$batch['ids'][0])['has_used_photo']===1,'Foto sem motivo rejeitada.');
    epiCheck($service->find(2,$batch['ids'][1])['reason']==='Sem foto'&&(int)$service->find(2,$batch['ids'][1])['has_used_photo']===0,'Fallback em texto perdeu informação.');
    epiReject(fn()=>$service->requestBatch(3,[['product_id'=>$batchA,'reason'=>'Teste','photo'=>null,'size'=>''],['product_id'=>$batchA,'reason'=>'Teste','photo'=>null,'size'=>'']]),'Lote repetiu um EPI.');
    epiReject(fn()=>$service->requestBatch(3,[['product_id'=>$batchB,'reason'=>'','photo'=>'bad-image','size'=>'']],true),'Falha de foto sem motivo passou.');

    epiCheck($service->order(2,$batch['order_id'])['total']===2&&$service->orderForRequest(2,$batch['ids'][0])===$service->orderForRequest(2,$batch['ids'][1]),'Itens do mesmo envio não foram agrupados.');
    epiReject(fn()=>$service->order(3,$batch['order_id']),'Funcionário acessou solicitação de outro.');
    $change=static fn(string $expected,string $next,string $note=''):array=>['expected'=>$expected,'next'=>$next,'note'=>$note,'return_reason'=>''];
    $eventsBefore=count($service->events(2,$batch['ids'][0]));
    epiReject(fn()=>$service->updateOrder(1,$batch['order_id'],[$batch['ids'][0]=>$change('requested','approved'),$batch['ids'][1]=>$change('reviewing','approved')]),'Atualização global aceitou estado antigo.');
    epiCheck($service->find(2,$batch['ids'][0])['status']==='requested'&&count($service->events(2,$batch['ids'][0]))===$eventsBefore,'Falha no segundo item deixou atualização parcial.');
    epiReject(fn()=>$service->updateOrder(2,$batch['order_id'],[$batch['ids'][0]=>$change('requested','approved')]),'Funcionário aprovou item pelo pedido.');
    epiReject(fn()=>$service->updateOrder(1,$batch['order_id'],[$third=>$change('rejected','approved')]),'Pedido alterou item de outro envio.');
    $service->updateOrder(1,$batch['order_id'],[$batch['ids'][0]=>$change('requested','approved'),$batch['ids'][1]=>$change('requested','approved')]);
    epiCheck($service->order(2,$batch['order_id'])['state']==='in_progress','Situação agrupada não reflete aprovação.');
    $service->updateOrder(1,$batch['order_id'],[$batch['ids'][0]=>$change('approved','preparing')]);
    $service->updateOrder(1,$batch['order_id'],[$batch['ids'][0]=>$change('preparing','ready')]);
    epiCheck($service->order(2,$batch['order_id'])['state']==='partial_ready','Pedido parcialmente pronto foi marcado pronto por completo.');
    epiReject(fn()=>$service->updateOrder(1,$batch['order_id'],[$batch['ids'][0]=>$change('ready','delivered')]),'Entrega agrupada dispensou comprovante.');
    $delivery=$change('ready','delivered');$delivery['returned']=true;$delivery['photo']=$photo;$service->updateOrder(1,$batch['order_id'],[$batch['ids'][0]=>$delivery]);
    epiCheck($service->order(2,$batch['order_id'])['state']==='partial_delivery','Entrega parcial não foi representada.');
    $service->updateOrder(1,$batch['order_id'],[$batch['ids'][1]=>$change('approved','rejected','Sem necessidade de troca')]);
    epiCheck($service->order(2,$batch['order_id'])['state']==='completed','Pedido com entrega e recusa não concluiu corretamente.');
    $pdo->beginTransaction();try{
        $seed=$pdo->prepare("INSERT INTO epi_products(name,description,is_active) VALUES(?,'Catálogo de teste',?)");
        for($n=1;$n<=61;$n++)$seed->execute(['Paginação '.sprintf('%03d',$n),$n%2]);
        $page1=$service->catalog(1,'Paginação','all','',1);$page2=$service->catalog(1,'Paginação','all','',2);
        epiCheck($page1['total']===61&&count($page1['rows'])===25&&$page1['pages']===3&&count($page2['rows'])===25,'Catálogo não paginou por 25 registros.');
        epiCheck(array_intersect(array_column($page1['rows'],'id'),array_column($page2['rows'],'id'))===[],'Paginação repetiu produtos.');
        epiCheck($service->catalog(2,'Paginação','inactive')['total']===31,'Funcionário acessou produtos indisponíveis.');
        epiCheck($service->catalog(1,'Paginação','inactive')['total']===30,'Filtro de disponibilidade não funcionou.');
        epiCheck($service->catalog(1,'Paginação','all','',999)['page']===3,'Página além do catálogo não foi ajustada.');
    }finally{$pdo->rollBack();}
    // Exercise real controllers over HTTP with independent cookie jars and real multipart uploads.
    epiCopy($root.'/modules/almoxarifado/web/admin/almoxarifado',$fixture.'/web/admin/almoxarifado');epiCopy($root.'/bases/base/app/views',$fixture.'/app/views');epiCopy($root.'/bases/base/web/assets',$fixture.'/web/assets');mkdir($fixture.'/app/helpers',0700,true);mkdir($fixture.'/app/bootstrap',0700,true);mkdir($fixture.'/modules',0700,true);
    foreach(['project_auth','csrf','flash','http','settings','media']as$helper)copy($root.'/bases/base/app/helpers/'.$helper.'.php',$fixture.'/app/helpers/'.$helper.'.php');
    $boot='<?php session_start();define("PROJECT_PATH",'.var_export($fixture,true).');define("APP_PATH",PROJECT_PATH."/app");define("PUBLIC_PATH",PROJECT_PATH."/web");define("PROJECT_URL","");$d='.var_export($db,true).';$pdo=new PDO("mysql:host=".$d["host"].";dbname=".$d["name"].";charset=utf8mb4",$d["user"],$d["pass"],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$project=["name"=>"Teste de EPI","plan_name"=>"Teste"];foreach(["project_auth","csrf","flash","http","settings","media"]as$h)require_once APP_PATH."/helpers/".$h.".php";';file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php',$boot);
    file_put_contents($fixture.'/router.php','<?php if(parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH)==="/fixture-login"){require '.var_export($fixture.'/app/bootstrap/project_bootstrap.php',true).';$_SESSION["project_user_id"]=(int)$_GET["id"];echo csrf_token();return true;}return false;');
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);$port=(int)substr(strrchr(stream_socket_get_name($socket,false),':'),1);fclose($socket);$process=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,'-t',$fixture.'/web',$fixture.'/router.php'],[0=>['pipe','r'],1=>['file',$fixture.'/server.log','a'],2=>['file',$fixture.'/server.log','a']],$pipes);fclose($pipes[0]);
    for($i=0;$i<40;$i++){if($probe=@fsockopen('127.0.0.1',$port)){fclose($probe);break;}usleep(50000);}
    $call=static function($client,string $path,?array $post=null)use($port):array{curl_setopt_array($client,[CURLOPT_URL=>'http://127.0.0.1:'.$port.$path,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>15,CURLOPT_POST=>$post!==null]);if($post!==null)curl_setopt($client,CURLOPT_POSTFIELDS,$post);$body=curl_exec($client);return[(int)curl_getinfo($client,CURLINFO_RESPONSE_CODE),(string)$body];};
    $tokens=[];foreach([1,2,3]as$who){$client=curl_init();curl_setopt($client,CURLOPT_COOKIEFILE,'');$clients[$who]=$client;[, $tokens[$who]]=$call($client,'/fixture-login?id='.$who);}
    [$code,$body]=$call($clients[1],'/admin/almoxarifado/product.php');epiCheck($code===200&&str_contains($body,'Adicionar produto')&&str_contains($body,'name="sizes"'),'Novo produto não abriu formulário.');
    [$code]=$call($clients[2],'/admin/almoxarifado/product.php');epiCheck($code===403,'Funcionário abriu cadastro de produtos.');
    [$code]=$call($clients[1],'/admin/almoxarifado/action.php',['action'=>'product','id'=>'0','name'=>'Luva HTTP','description'=>'Produto com tamanho','sizes'=>'P, M, G','active'=>'1','_csrf'=>$tokens[1]]);$httpProduct=(int)$pdo->query('SELECT MAX(id) FROM epi_products')->fetchColumn();epiCheck($code===303&&$httpProduct>$sized,'Cadastro HTTP de produto falhou.');
    [$code,$body]=$call($clients[3],'/admin/almoxarifado/index.php');epiCheck($code===200&&str_contains($body,'name="size"'),'Catálogo não mostrou seleção de tamanho.');
    [$code]=$call($clients[3],'/admin/almoxarifado/action.php',['action'=>'request','product_id'=>$httpProduct,'reason'=>'Troca de luva','size'=>'G','_csrf'=>$tokens[3]]);$httpSizedId=(int)$pdo->query('SELECT MAX(id) FROM epi_requests')->fetchColumn();epiCheck($code===303&&$service->find(3,$httpSizedId)['size_label']==='G','Solicitação HTTP perdeu tamanho.');
    [$code,$body]=$call($clients[2],'/admin/almoxarifado/index.php');epiCheck($code===200&&str_contains($body,'Adicionar à solicitação')&&!str_contains($body,'Fatal error'),'Tela do funcionário falhou.');
    [$code,$body]=$call($clients[1],'/admin/almoxarifado/requests.php');epiCheck($code===200&&str_contains($body,'Solicitações dos funcionários'),'Tela administrativa falhou.');
    [$code]=$call($clients[2],'/admin/almoxarifado/action.php');epiCheck($code===405,'Ação permitiu GET.');[$code]=$call($clients[2],'/admin/almoxarifado/action.php',['action'=>'request','product_id'=>$product,'reason'=>'Teste','_csrf'=>'invalid']);epiCheck($code===403,'Ação ignorou CSRF.');
    [$code]=$call($clients[3],'/admin/almoxarifado/request.php?id='.$id);epiCheck($code===404,'HTTP expôs pedido de outro funcionário.');[$code]=$call($clients[3],'/admin/almoxarifado/photo.php?kind=delivery&id='.$id);epiCheck($code===404,'HTTP expôs foto de outro funcionário.');
    [$code,$body]=$call($clients[2],'/admin/almoxarifado/photo.php?kind=delivery&id='.$id);epiCheck($code===200&&str_starts_with($body,"\xff\xd8"),'Foto autenticada falhou.');
    file_put_contents($fixture.'/photo.png',$photo);
    [$code]=$call($clients[2],'/admin/almoxarifado/action.php',['action'=>'request','product_id'=>$product,'reason'=>'Teste HTTP','used_photo'=>new CURLFile($fixture.'/photo.png','image/png','used.png'),'_csrf'=>$tokens[2]]);epiCheck($code===303,'Solicitação HTTP falhou.');$httpId=(int)$pdo->query('SELECT MAX(id) FROM epi_requests')->fetchColumn();
    [$code,$body]=$call($clients[1],'/admin/almoxarifado/request.php?id='.$httpId);epiCheck($code===200&&str_contains($body,'Estado do EPI usado'),'Detalhes HTTP não mostraram foto recebida.');
    [$code,$body]=$call($clients[1],'/admin/almoxarifado/photo.php?kind=used&id='.$httpId);epiCheck($code===200&&str_starts_with($body,"\xff\xd8"),'Upload HTTP da foto usada falhou.');
    [$code]=$call($clients[3],'/admin/almoxarifado/photo.php?kind=used&id='.$httpId);epiCheck($code===404,'HTTP expôs foto usada a outro funcionário.');
    $service->transition(1,$httpId,'requested','approved','');$service->transition(1,$httpId,'approved','preparing','');$service->transition(1,$httpId,'preparing','ready','');file_put_contents($fixture.'/photo.png',$photo);
    [$code]=$call($clients[1],'/admin/almoxarifado/action.php',['action'=>'transition','id'=>$httpId,'expected'=>'ready','next'=>'delivered','returned'=>'1','photo'=>new CURLFile($fixture.'/photo.png','image/png','proof.png'),'_csrf'=>$tokens[1]]);epiCheck($code===303&&$service->find(2,$httpId)['status']==='delivered','Entrega HTTP com foto falhou.');
    // The photo is part of the encrypted backup and follows restored user identities.

    $cartA=$service->saveProduct(1,0,'Luva carrinho','',true,$photo,'P,M');
    $cartB=$service->saveProduct(1,0,'Protetor carrinho','',true,null,'');
    [$code]=$call($clients[1],'/admin/almoxarifado/cart.php');epiCheck($code===403,'Admin abriu carrinho de funcionário.');
    [$code]=$call($clients[2],'/admin/almoxarifado/action.php',['action'=>'cart_add','product_id'=>$cartA,'size'=>'M','_csrf'=>'invalid']);epiCheck($code===403,'Carrinho ignorou CSRF.');
    foreach([[$cartA,'M'],[$cartB,'']]as[$pid,$size]){[$code]=$call($clients[2],'/admin/almoxarifado/action.php',['action'=>'cart_add','product_id'=>$pid,'size'=>$size,'_csrf'=>$tokens[2]]);epiCheck($code===303,'Não adicionou EPI à lista.');}
    [$code,$body]=$call($clients[2],'/admin/almoxarifado/cart.php');epiCheck($code===200&&str_contains($body,'Luva carrinho')&&str_contains($body,'reason['.$cartA.']')&&str_contains($body,'used_photo['.$cartA.']'),'Carrinho sem dados, foto ou motivo.');
    [$code,$body]=$call($clients[3],'/admin/almoxarifado/cart.php');epiCheck($code===200&&!str_contains($body,'Luva carrinho')&&str_contains($body,'Sua lista está vazia'),'Carrinho atravessou funcionário.');
    $beforeCart=(int)$pdo->query('SELECT COUNT(*) FROM epi_requests')->fetchColumn();
    [$code]=$call($clients[2],'/admin/almoxarifado/action.php',['action'=>'cart_add','product_id'=>$cartA,'size'=>'P','_csrf'=>$tokens[2]]);
    [$code,$body]=$call($clients[2],'/admin/almoxarifado/cart.php');epiCheck(str_contains($body,'já está')&&substr_count($body,'name="reason['.$cartA.']"')===1,'Carrinho duplicou EPI.');
    [$code]=$call($clients[2],'/admin/almoxarifado/action.php',['action'=>'cart_send','reason['.$cartA.']'=>'Texto preservado','reason['.$cartB.']'=>'','_csrf'=>$tokens[2]]);
    epiCheck((int)$pdo->query('SELECT COUNT(*) FROM epi_requests')->fetchColumn()===$beforeCart,'Envio incompleto deixou pedido parcial.');
    [$code,$body]=$call($clients[2],'/admin/almoxarifado/cart.php');epiCheck(str_contains($body,'Texto preservado')&&str_contains($body,'Protetor carrinho'),'Erro apagou rascunho do carrinho.');
    file_put_contents($fixture.'/bad-photo.png','invalid-image');
    [$code]=$call($clients[2],'/admin/almoxarifado/action.php',['action'=>'cart_send','reason['.$cartA.']'=>'','reason['.$cartB.']'=>'Motivo sem imagem válida','used_photo['.$cartA.']'=>new CURLFile($fixture.'/photo.png','image/png','used.png'),'used_photo['.$cartB.']'=>new CURLFile($fixture.'/bad-photo.png','image/png','bad.png'),'_csrf'=>$tokens[2]]);
    epiCheck($code===303&&(int)$pdo->query('SELECT COUNT(*) FROM epi_requests')->fetchColumn()===$beforeCart+2,'Lote HTTP não criou dois pedidos.');
    [$code,$body]=$call($clients[2],'/admin/almoxarifado/requests.php');epiCheck(str_contains($body,'não foi incluída')&&str_contains($body,'enviada com 2 item(ns)'),'Falha de foto ficou silenciosa.');
    $sentRows=$pdo->query('SELECT id,product_id,reason FROM epi_requests WHERE product_id IN ('.$cartA.','.$cartB.')')->fetchAll(PDO::FETCH_ASSOC);
    epiCheck(count($sentRows)===2&&$service->find(2,(int)$sentRows[0]['id'])['size_label']==='M','Lote HTTP perdeu tamanho.');
    $cartOrder=$service->orderForRequest(2,(int)$sentRows[0]['id']);
    [$code,$body]=$call($clients[1],'/admin/almoxarifado/order.php?id='.$cartOrder);epiCheck(str_contains($body,'data-epi-photo')&&str_contains($body,'Ampliar foto do EPI usado')&&str_contains($body,'Motivo sem imagem válida'),'Admin não recebeu miniatura e texto.');

    [$code]=$call($clients[3],'/admin/almoxarifado/order.php?id='.$cartOrder);epiCheck($code===404,'HTTP expôs solicitação agrupada de outro funcionário.');
    $firstCart=(int)$sentRows[0]['id'];$secondCart=(int)$sentRows[1]['id'];
    $orderPost=static function(array $states,string $token,int $orderId,?int $only=null):array{
        $post=['action'=>'order_update','order_id'=>$orderId,'_csrf'=>$token];if($only!==null)$post['only_item']=$only;
        foreach($states as$itemId=>[$expected,$next]){$post['changes['.$itemId.'][expected]']=$expected;$post['changes['.$itemId.'][next]']=$next;$post['changes['.$itemId.'][note]']='Atualização HTTP';}
        return $post;
    };
    [$code]=$call($clients[1],'/admin/almoxarifado/action.php',$orderPost([$firstCart=>['requested','approved']],'invalid',$cartOrder));epiCheck($code===403,'Atualização do pedido ignorou CSRF.');
    [$code]=$call($clients[2],'/admin/almoxarifado/action.php',$orderPost([$firstCart=>['requested','approved']],$tokens[2],$cartOrder));
    epiCheck($service->find(1,$firstCart)['status']==='requested','Funcionário aprovou pedido pelo controller.');
    [$code]=$call($clients[1],'/admin/almoxarifado/action.php',$orderPost([$firstCart=>['requested','reviewing'],$secondCart=>['requested','approved']],$tokens[1],$cartOrder,$firstCart));
    epiCheck($code===303&&$service->find(1,$firstCart)['status']==='reviewing'&&$service->find(1,$secondCart)['status']==='requested','Botão de um item alterou outro item.');
    [$code]=$call($clients[1],'/admin/almoxarifado/action.php',$orderPost([$firstCart=>['requested','approved'],$secondCart=>['requested','approved']],$tokens[1],$cartOrder));
    epiCheck($service->find(1,$secondCart)['status']==='requested','Controller salvou atualização parcial em conflito.');
    [$code]=$call($clients[1],'/admin/almoxarifado/action.php',$orderPost([$firstCart=>['reviewing','approved'],$secondCart=>['requested','approved']],$tokens[1],$cartOrder));
    epiCheck($code===303&&$service->order(2,$cartOrder)['state']==='in_progress','Atualização geral HTTP falhou.');
    foreach(['approved'=>'preparing','preparing'=>'ready']as$from=>$to)$service->updateOrder(1,$cartOrder,[$firstCart=>$change($from,$to),$secondCart=>$change($from,$to)]);
    [$code,$body]=$call($clients[2],'/admin/almoxarifado/order.php?id='.$cartOrder);
    epiCheck(str_contains($body,'2 de 2 item(ns) pronto(s)')&&str_contains($body,'combine a retirada')&&str_contains($body,'Atualização HTTP'),'Funcionário não recebeu progresso e resposta do administrador.');
    $deliveryPost=$orderPost([$firstCart=>['ready','delivered'],$secondCart=>['ready','delivered']],$tokens[1],$cartOrder);
    foreach([$firstCart,$secondCart]as$rid){$deliveryPost['changes['.$rid.'][returned]']='1';$deliveryPost['delivery_photo['.$rid.']']=new CURLFile($fixture.'/photo.png','image/png','delivery.png');}
    $deliveryPost['delivery_photo['.$secondCart.']']=new CURLFile($fixture.'/bad-photo.png','image/png','invalid.png');
    [$code]=$call($clients[1],'/admin/almoxarifado/action.php',$deliveryPost);
    epiCheck($service->find(1,$firstCart)['status']==='ready','Foto inválida no segundo item deixou entrega parcial.');
    $deliveryPost['delivery_photo['.$secondCart.']']=new CURLFile($fixture.'/photo.png','image/png','delivery.png');
    [$code]=$call($clients[1],'/admin/almoxarifado/action.php',$deliveryPost);
    epiCheck($code===303&&$service->order(2,$cartOrder)['state']==='delivered'&&strlen($service->photo(2,'delivery',$secondCart))>0,'Entrega geral com duas fotos falhou.');
    [$code,$body]=$call($clients[2],'/admin/almoxarifado/cart.php');epiCheck(str_contains($body,'Sua lista está vazia'),'Carrinho não foi limpo após envio.');
    [$code]=$call($clients[2],'/admin/almoxarifado/action.php',['action'=>'cart_send','reason['.$cartA.']'=>'Reenvio','_csrf'=>$tokens[2]]);
    epiCheck((int)$pdo->query('SELECT COUNT(*) FROM epi_requests')->fetchColumn()===$beforeCart+2,'Duplo envio duplicou pedidos.');
    [$code]=$call($clients[3],'/admin/almoxarifado/action.php',['action'=>'cart_add','product_id'=>$cartA,'size'=>'P','_csrf'=>$tokens[3]]);
    [$code]=$call($clients[3],'/admin/almoxarifado/action.php',['action'=>'cart_remove','product_id'=>$cartA,'_csrf'=>$tokens[3]]);
    [$code,$body]=$call($clients[3],'/admin/almoxarifado/cart.php');epiCheck(str_contains($body,'Sua lista está vazia'),'Remoção de item falhou.');

    [$code,$body]=$call($clients[1],'/admin/almoxarifado/index.php');
    epiCheck($code===200&&str_contains($body,'Catálogo de EPI')&&str_contains($body,'<table')&&!str_contains($body,'Solicitações dos funcionários'),'Catálogo ainda mistura lista de pedidos.');
    epiCheck(str_contains($body,'href="/admin/almoxarifado/requests.php"')&&str_contains($body,'aria-current="page"'),'Navegação do catálogo ausente.');
    [$code,$body]=$call($clients[1],'/admin/almoxarifado/requests.php');
    epiCheck($code===200&&str_contains($body,'<table')&&!str_contains($body,'class="epi-products"'),'Solicitações ainda misturam catálogo.');
    [$code,$body]=$call($clients[3],'/admin/almoxarifado/requests.php');
    epiCheck($code===200&&str_contains($body,'Minhas solicitações')&&!str_contains($body,'Motivo sem imagem válida'),'Nova lista expõe dados de outro funcionário.');
    [$code]=$call($clients[2],'/admin/almoxarifado/requests.php',['_csrf'=>$tokens[2]]);
    epiCheck($code===405,'Página de solicitações permite POST.');
    [$code,$body]=$call($clients[2],'/admin/almoxarifado/request.php?id='.$httpId);
    epiCheck($code===200&&str_contains($body,'/requests.php">Voltar às solicitações'),'Detalhe não retorna à nova lista.');

    [$code,$body]=$call($clients[1],'/admin/almoxarifado/index.php?q=Luva&availability=active&size=M&page=1');
    epiCheck($code===200&&str_contains($body,'Luva carrinho')&&!str_contains($body,'Protetor carrinho'),'Busca/filtro de tamanho HTTP falhou.');
    $back=http_build_query(['q'=>'Luva','availability'=>'active','size'=>'M','page'=>1]);
    [$code,$body]=$call($clients[1],'/admin/almoxarifado/product.php?id='.$cartA.'&back='.rawurlencode($back));
    epiCheck($code===200&&str_contains($body,'index.php?q=Luva&amp;size=M&amp;availability=active&amp;page=1'),'Edição perdeu filtros do catálogo.');
    [$code]=$call($clients[1],'/admin/almoxarifado/index.php?q[]=invalid');epiCheck($code===400,'Catálogo aceitou busca em formato inválido.');
    $pdo->prepare("INSERT INTO epi_requests(product_id,user_id,employee_name,product_name,reason,status) VALUES(?,3,'Funcionário legado','EPI legado','Pedido anterior','requested')")->execute([$product]);$legacy=(int)$pdo->lastInsertId();
    $pdo->exec($schema);$legacyOrder=$service->orderForRequest(3,$legacy);$ordersAfter=(int)$pdo->query('SELECT COUNT(*) FROM epi_orders')->fetchColumn();$pdo->exec($schema);
    epiCheck($legacyOrder!==null&&$service->order(3,$legacyOrder)['total']===1,'Atualização não preservou pedido legado como solicitação individual.');
    epiCheck((int)$pdo->query('SELECT COUNT(*) FROM epi_orders')->fetchColumn()===$ordersAfter&&$service->orderForRequest(3,$legacy)===$legacyOrder,'Reaplicação duplicou solicitações legadas.');
    $coreName='test_epi_core_'.$tag;$server->exec('CREATE DATABASE `'.$coreName.'`');$core=new PDO('mysql:host='.$db['host'].';dbname='.$coreName.';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $core->exec("CREATE TABLE bases(id INT PRIMARY KEY,slug VARCHAR(80));CREATE TABLE projects(id INT PRIMARY KEY,slug VARCHAR(80),path VARCHAR(150),owner_email VARCHAR(150),status VARCHAR(20),base_id INT);INSERT INTO bases VALUES(1,'epi-fixture')");
    $slug='epi-fixture-'.$tag;$core->prepare("INSERT INTO projects VALUES(1,?,?,'fixture1@example.invalid','active',1)")->execute([$slug,'/projects/'.$slug]);
    epiCopy($root.'/modules/almoxarifado',$fixture.'/modules/almoxarifado');epiCopy($root.'/modules/participantes',$fixture.'/modules/participantes');epiCopy($root.'/bases/base/app/database',$fixture.'/app/database');
    require_once $root.'/app/services/projects/ProjectInstaller.php';$productCount=(int)$pdo->query('SELECT COUNT(*) FROM epi_products')->fetchColumn();ProjectInstaller::installModuleSchemas($pdo,$fixture);
    epiCheck((int)$pdo->query('SELECT COUNT(*) FROM epi_products')->fetchColumn()===$productCount&&$pdo->query('SELECT name FROM epi_products WHERE id='.$product)->fetchColumn()==='EPI demonstrativo','Reinstalação pelo instalador alterou o catálogo configurado.');
    [$code,$body]=$call($clients[2],'/admin/almoxarifado/index.php');epiCheck($code===200&&preg_match('~class="c-sidebar-link [^"]*" href="/admin/almoxarifado/index.php"[^>]*>.*?Meus EPIs~s',$body)===1,'Menu do funcionário não descobriu o módulo instalado.');

    file_put_contents($fixture.'/web/dashboard-fixture.php','<?php require '.var_export($fixture.'/app/bootstrap/project_bootstrap.php',true).';requireProjectAuth();$panel=require PROJECT_PATH."/modules/almoxarifado/dashboard.php";echo $panel["html"]??"Sem indicadores";');
    [$code,$body]=$call($clients[1],'/dashboard-fixture.php');
    epiCheck($code===200&&str_contains($body,'Visão geral dos EPIs')&&str_contains($body,'Entregues no mês')&&str_contains($body,'Pendências mais antigas')&&str_contains($body,'/admin/almoxarifado/requests.php'),'Painel do módulo não renderizou pela integração HTTP.');
    [$code,$body]=$call($clients[2],'/dashboard-fixture.php');
    epiCheck($code===200&&$body==='Sem indicadores','Painel administrativo expôs indicadores ao funcionário.');
    $pdo->exec("UPDATE project_users SET name='<script>alert(1)</script>' WHERE id=2");
    $xssProduct=$service->saveProduct(1,0,'<img src=x onerror=alert(1)>','',true,null,'');
    $xssId=$service->request(2,$xssProduct,'Teste escape');
    $pdo->prepare("UPDATE epi_requests SET created_at='2000-01-01 00:00:00' WHERE id=?")->execute([$xssId]);
    [$code,$body]=$call($clients[1],'/dashboard-fixture.php');
    epiCheck(str_contains($body,'&lt;script&gt;')&&str_contains($body,'&lt;img')&&!str_contains($body,'<script>alert(1)</script>'),'Dashboard não escapou dados do funcionário e do produto.');
    $service->transition(2,$xssId,'requested','cancelled','Teste concluído');
    $pdo->exec("UPDATE project_users SET name='Fixture 2' WHERE id=2");
    $pdo->exec("INSERT INTO participant_identifiers(participant_id,registration_number) SELECT id,'000007' FROM participants WHERE user_id=2");

    $regProduct=$service->saveProduct(1,0,'Produto matrícula','',true,null,'');
    $regRequest=$service->request(2,$regProduct,'Teste matrícula no pedido');$regOrder=$service->orderForRequest(2,$regRequest);
    epiCheck($service->order(1,$regOrder)['employee_registration']==='000007'&&$service->orders(1,'000007')['total']===1,'Pedido não registrou/pesquisou matrícula com zeros.');
    require $root.'/app/services/projects/system/project_data_manager.php';ProjectDataManager::installCoreSchema($core);
    $backup=new ProjectDataManager($pdo,$core,1,$slug,random_bytes(32),$fixture.'/backup.lock',$fixture.'/modules',$name);$backup->prepare();$backup->authorize(1,'fixture-password');$before=$backup->snapshot();$bytes=$backup->export();$incoming=$backup->decode($bytes);
    epiCheck(isset($incoming['tables']['epi_requests'][0]['delivery_photo']['__project_binary_v1']),'Backup perdeu foto binária.');
    $proof=$service->photo(2,'delivery',$httpId);$backup->apply('reset',$backup->digest($before),bin2hex(random_bytes(32)));epiCheck((int)$pdo->query('SELECT COUNT(*) FROM epi_requests')->fetchColumn()===0&&(int)$pdo->query('SELECT COUNT(*) FROM epi_products')->fetchColumn()===1,'Reset não recriou produto inicial ou preservou pedidos.');
    $backup->apply('restore',$backup->digest($backup->snapshot()),bin2hex(random_bytes(32)),$incoming);$restoredUser=(int)$pdo->query("SELECT id FROM project_users WHERE email='fixture2@example.invalid'")->fetchColumn();
    epiCheck($restoredUser!==2&&$service->photo($restoredUser,'delivery',$httpId)===$proof,'Restauração perdeu foto ou vínculo de funcionário.');
    epiCheck($service->photo($restoredUser,'used',$httpId)===$service->photo(1,'used',$httpId),'Restauração perdeu a foto do EPI usado.');
    epiCheck($service->find(1,$sizedRequest)['size_label']==='40','Backup perdeu tamanho histórico.');
    epiCheck($service->order($restoredUser,$cartOrder)['total']===2&&$service->order($restoredUser,$cartOrder)['state']==='delivered','Backup perdeu agrupamento ou proprietário da solicitação.');
    epiCheck($service->order($restoredUser,$regOrder)['employee_registration']==='000007','Backup perdeu matrícula da solicitação.');
    $reg=$pdo->prepare('SELECT i.registration_number FROM participant_identifiers i JOIN participants p ON p.id=i.participant_id WHERE p.user_id=?');$reg->execute([$restoredUser]);epiCheck($reg->fetchColumn()==='000007','Backup perdeu matrícula ou vínculo restaurado.');
    echo 'PASS: '.$checks.' verificações de EPI, fluxo completo, isolamento, duplicidade, estados, foto, uploads HTTP, CSRF e backup/reset/restore; somente bancos e projeto descartáveis.'.PHP_EOL;
}finally{
    foreach($clients as$client)curl_close($client);if(is_resource($process)){proc_terminate($process);proc_close($process);}
    if(preg_match('/^test_epi_[a-f0-9]{12}$/D',$name))$server->exec('DROP DATABASE IF EXISTS `'.$name.'`');
    if(isset($coreName)&&preg_match('/^test_epi_core_[a-f0-9]{12}$/D',$coreName))$server->exec('DROP DATABASE IF EXISTS `'.$coreName.'`');
    if(is_dir($fixture)&&dirname($fixture)===sys_get_temp_dir()&&basename($fixture)===$name){$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as$f){if($f->isDir()&&!$f->isLink())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($fixture);}
}
