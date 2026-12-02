<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);$config=coreTestConfig($root);require $root.'/app/helpers/environment.php';
if(!coreIsLaboratory()||!in_array($config['db']['host'],['db','localhost','127.0.0.1'],true))throw new RuntimeException('Somente laboratorio local.');
foreach(['ROOT_PATH'=>$root,'BASES_PATH'=>$root.'/bases','PROJECTS_PATH'=>$root.'/projects','STORAGE_PATH'=>$root.'/storage']as$key=>$value)define($key,$value);
require $root.'/app/helpers/base_manifest.php';require $root.'/app/services/projects/ProjectProvisioner.php';require $root.'/app/services/projects/ProjectAffiliateInstaller.php';require $root.'/app/services/projects/ProjectBlogInstaller.php';require $root.'/app/services/projects/ProjectFunnelInstaller.php';require $root.'/modules/afiliados/src/afiliados.php';require $root.'/modules/funil_afiliados/src/funil.php';
$d=$config['db'];$core=new PDO('mysql:host='.$d['host'].';dbname='.$d['name'].';charset=utf8mb4',$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function rtAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rtCleanup(PDO $core,array $f):void{
    global $config;
    $slug=$f['slug'];$path=realpath(PROJECTS_PATH.'/'.$slug);rtAssert((bool)preg_match('/^relationship-check-[a-f0-9]{12}$/D',$slug)&&$f['db_name']===ProjectProvisioner::projectDatabaseName($slug),'Limpeza invalida.');
    $q=$core->prepare('SELECT owner_email FROM projects WHERE id=? AND slug=?');$q->execute([$f['project_id'],$slug]);rtAssert($q->fetchColumn()==='relationship-check@example.invalid','Fixture de outro dono.');
    rtAssert($path!==false&&dirname($path)===realpath(PROJECTS_PATH)&&!is_link(PROJECTS_PATH.'/'.$slug),'Caminho invalido.');$items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($items as$item)rtAssert(!$item->isLink(),'Link inesperado.');
    ProjectDatabaseService::fromConfig($config)->remove($f['db_name'],ProjectDatabaseConfig::load($path.'/app/config/database.php',PROJECTS_PATH),is_file($path.'/app/config/core_bridge.php')?CoreDatabaseRoles::privateConfig($path.'/app/config/core_bridge.php'):null);
    foreach(['project_access_tokens','project_logs']as$table)$core->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$f['project_id']]);$core->prepare('DELETE FROM projects WHERE id=? AND slug=?')->execute([$f['project_id'],$slug]);foreach($items as$item)$item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname());rmdir($path);
}
$qaFile=$root.'/_deploy/relationship-qa-fixtures.json';if(in_array('--cleanup',$argv,true)){foreach(json_decode((string)file_get_contents($qaFile),true,512,JSON_THROW_ON_ERROR)as$f)rtCleanup($core,$f);unlink($qaFile);echo "PASS: fixtures do funil removidas.\n";exit;}
rtAssert(!is_file($qaFile),'Limpe as fixtures anteriores.');$fixtures=[];$handles=[];$keep=false;
function rtHttp($h,string $slug,string $route,?array $data=null,array $headers=[],string $ua='Mozilla/5.0 PersonalFunnelTest'):array{
    if(str_starts_with($route,'/')){rtAssert(str_starts_with($route,'/projects/'.$slug.'/web/'),'Destino fora da fixture.');$url='https://127.0.0.1'.$route;}else $url='https://127.0.0.1/projects/'.$slug.'/web/'.$route;
    curl_setopt_array($h,[CURLOPT_URL=>$url,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_SSL_VERIFYPEER=>false,CURLOPT_SSL_VERIFYHOST=>0,CURLOPT_HTTPHEADER=>['Host: localhost:8443',...$headers],CURLOPT_USERAGENT=>$ua,CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>20]);
    if($data===null)curl_setopt($h,CURLOPT_HTTPGET,true);else{curl_setopt($h,CURLOPT_POST,true);curl_setopt($h,CURLOPT_POSTFIELDS,$data);}
    $raw=curl_exec($h);rtAssert(is_string($raw),'Transporte falhou.');$size=curl_getinfo($h,CURLINFO_HEADER_SIZE);$body=substr($raw,$size);$head=substr($raw,0,$size);rtAssert(!preg_match('/Warning:|Fatal error|Parse error|Stack trace:/',$body),'Erro PHP em '.$route.': '.substr($body,0,1000));preg_match('/^Location:\s*(.+)$/mi',$head,$m);
    return ['status'=>curl_getinfo($h,CURLINFO_RESPONSE_CODE),'body'=>$body,'headers'=>$head,'location'=>trim($m[1]??'')];
}
function rtHidden(array $r,string $name):string{preg_match('/name="'.preg_quote($name,'/').'" value="([^"]*)"/',$r['body'],$m);rtAssert(isset($m[1]),'Campo ausente: '.$name);return html_entity_decode($m[1],ENT_QUOTES,'UTF-8');}
function rtHref(array $r,string $fragment):string{preg_match('/href="([^"<>]*'.preg_quote($fragment,'/').'[^"<>]*)"/',$r['body'],$m);rtAssert(isset($m[1]),'Link ausente: '.$fragment);return html_entity_decode($m[1],ENT_QUOTES,'UTF-8');}
function rtLogin($h,string $slug,string $email='relationship-check@example.invalid'):void{$csrf=rtHidden(rtHttp($h,$slug,'admin/login.php'),'_csrf');rtAssert(rtHttp($h,$slug,'admin/login_action.php',['_csrf'=>$csrf,'email'=>$email,'password'=>'Relationship-fixture-HTTP-64!'])['status']===302,'Login falhou.');}
function rtCount(PDO $p,string $type):int{$q=$p->prepare('SELECT COUNT(*) FROM affiliate_events WHERE event_type=?');$q->execute([$type]);return(int)$q->fetchColumn();}
require $root.'/app/services/projects/ProjectRelationshipInstaller.php';require $root.'/app/services/projects/ProjectAffiliatePilotInstaller.php';require $root.'/modules/relacionamento/src/relacionamento.php';

try{
 $base=(int)$core->query("SELECT id FROM bases WHERE slug='marketing' AND status=1")->fetchColumn();
 for($i=0;$i<2;$i++){
  $f=ProjectProvisioner::createFreeProject($core,['name'=>'Relacionamento · Teste','slug'=>'relationship-check-'.bin2hex(random_bytes(6)),'owner_name'=>'Teste','owner_email'=>'relationship-check@example.invalid','base_id'=>$base]);$fixtures[]=$f;$path=PROJECTS_PATH.'/'.$f['slug'];$db=require $path.'/app/config/database.php';
  $p=new PDO('mysql:host='.$db['host'].';dbname='.$db['name'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  ProjectAffiliatePilotInstaller::install($p,$path);
  $p->prepare("INSERT INTO project_users(name,email,username,password,role,status)VALUES('Admin','relationship-check@example.invalid','admin',?,'ADMIN','active')")->execute([password_hash('Relationship-fixture-HTTP-64!',PASSWORD_DEFAULT)]);
  $p->exec("INSERT INTO landing_page_pages(title,slug,headline,status,action_type)VALUES('Landing teste','landing-teste','Conteúdo de demonstração','published','capture')");
  $fixtures[$i]['pdo']=$p;
 }
 [$a,$b]=$fixtures;$p=$a['pdo'];$slug=$a['slug'];$publicBase='https://localhost:8443/projects/'.$slug.'/web';
 $guest=curl_init();$admin=curl_init();$other=curl_init();$fresh=curl_init();$handles=[$guest,$admin,$other,$fresh];rtLogin($admin,$slug);rtLogin($other,$b['slug']);
 rtAssert(rtHttp($guest,$slug,'admin/relacionamento/index.php')['status']===403&&rtHttp($other,$slug,'admin/relacionamento/index.php')['status']===403,'Isolamento administrativo falhou.');
 foreach(['admin/dashboard.php','admin/profile/index.php','admin/landing_page/index.php']as$route)rtAssert(rtHttp($other,$slug,$route)['status']===302,'Rota legada aceitou sessao de outro projeto: '.$route);
 rtAssert(rtHttp($other,$slug,'admin/login.php')['status']===200,'Sessao de outro projeto impediu abrir login.');
 $passwordGuard=$p->query('SELECT password FROM project_users WHERE id=1')->fetchColumn();ProjectAffiliatePilotInstaller::install($p,PROJECTS_PATH.'/'.$slug);
 rtAssert($passwordGuard===$p->query('SELECT password FROM project_users WHERE id=1')->fetchColumn(),'Atualizacao alterou senha.');
 $screen=rtHttp($admin,$slug,'admin/relacionamento/index.php');rtAssert($screen['status']===200&&str_contains($screen['body'],'Modo de prévia local'),'Painel sem modo de teste.');
 $csrf=rtHidden($screen,'_csrf');$settings=['_csrf'=>$csrf,'action'=>'settings','enabled'=>'1','consent_text'=>'Quero receber conteúdo e ofertas de teste. Posso cancelar.','revision'=>'1'];
 rtAssert(rtHttp($admin,$slug,'admin/relacionamento/index.php',array_replace($settings,['_csrf'=>'bad']))['status']===403,'CSRF ignorado.');
 rtAssert(rtHttp($admin,$slug,'admin/relacionamento/index.php',$settings)['status']===303,'Ativacao local falhou.');
 rtAssert(rtHttp($admin,$slug,'admin/relacionamento/index.php',$settings)['status']===409,'Revisao de configuracao ignorada.');
 foreach([1,2,3]as$id)relationshipSaveStep($p,['id'=>(string)$id,'revision'=>'1','enabled'=>'1','delay_hours'=>(string)(($id-1)*24),'subject'=>'Mensagem '.$id,'body'=>'Olá {nome}, conteúdo fictício.']);
 $landing=rtHttp($guest,$slug,'landing_page.php?slug=landing-teste');rtAssert(str_contains($landing['body'],'name="relationship_consent" value="1"')&&!str_contains($landing['body'],'value="1" checked'),'Consentimento ausente ou preselecionado.');
 $post=['_csrf'=>rtHidden($landing,'_csrf'),'page_id'=>'1','slug'=>'landing-teste','funnel_form'=>rtHidden($landing,'funnel_form'),'relationship_form'=>rtHidden($landing,'relationship_form'),'website'=>'','name'=>'Visitante teste','email'=>'visitante@example.invalid','phone'=>''];
 rtAssert(rtHttp($guest,$slug,'landing_page-lead.php',$post)['status']===303,'Lead sem inscricao falhou.');rtAssert((int)$p->query('SELECT COUNT(*) FROM relationship_contacts')->fetchColumn()===0,'Lead virou inscrito sem consentimento.');
 rtAssert(rtHttp($guest,$slug,'landing_page-lead.php',array_replace($post,['relationship_consent'=>'1']))['status']===409,'Alteracao de consentimento por reenvio aceita.');
 $landing=rtHttp($guest,$slug,'landing_page.php?slug=landing-teste');$post=array_replace($post,['funnel_form'=>rtHidden($landing,'funnel_form'),'relationship_form'=>rtHidden($landing,'relationship_form'),'relationship_consent'=>'1']);
 rtAssert(rtHttp($guest,$slug,'landing_page-lead.php',$post)['status']===303,'Inscricao pela landing falhou.');
 rtHttp($guest,$slug,'landing_page-lead.php',$post);rtAssert((int)$p->query('SELECT COUNT(*) FROM landing_page_leads')->fetchColumn()===2&&(int)$p->query('SELECT COUNT(*) FROM relationship_contacts')->fetchColumn()===1,'Reenvio duplicou contato ou lead.');
 $contact=$p->query('SELECT * FROM relationship_contacts LIMIT 1')->fetch(PDO::FETCH_ASSOC);rtAssert($contact['status']==='pending'&&$contact['consent_text']===$settings['consent_text'],'Snapshot de consentimento incorreto.');
 rtAssert((int)$p->query("SELECT COUNT(*) FROM relationship_outbox WHERE kind='sequence'")->fetchColumn()===0,'Sequencia antes da confirmacao.');
 $body=$p->query("SELECT body FROM relationship_outbox WHERE kind='confirm' ORDER BY id DESC LIMIT 1")->fetchColumn();preg_match('/relationship-confirm\.php#([a-f0-9]{64})/',$body,$m);$confirm=$m[1];preg_match('/relationship-unsubscribe\.php#([a-f0-9]{64})/',$body,$m);$unsubscribe=$m[1];
 $stats=relationshipProcessQueue($p,new RelationshipPreviewSender());rtAssert($stats['previewed']===1&&$stats['accepted']===0,'Previa contada como envio.');
 $confirmScreen=rtHttp($guest,$slug,'relationship-confirm.php');rtAssert($p->query('SELECT status FROM relationship_contacts LIMIT 1')->fetchColumn()==='pending','GET confirmou inscricao.');
 $confirmPost=['_csrf'=>rtHidden($confirmScreen,'_csrf'),'token'=>$confirm];
 rtAssert(rtHttp($guest,$b['slug'],'relationship-confirm.php',array_replace($confirmPost,['_csrf'=>rtHidden(rtHttp($guest,$b['slug'],'relationship-confirm.php'),'_csrf')]))['status']===422,'Token aceito em outro projeto.');
 rtAssert(rtHttp($guest,$slug,'relationship-confirm.php',array_replace($confirmPost,['_csrf'=>'bad']))['status']===403,'Confirmacao sem CSRF.');
 rtAssert(rtHttp($guest,$slug,'relationship-confirm.php',$confirmPost)['status']===200,'Confirmacao falhou.');rtHttp($guest,$slug,'relationship-confirm.php',$confirmPost);
 rtAssert($p->query('SELECT status FROM relationship_contacts LIMIT 1')->fetchColumn()==='active'&&(int)$p->query("SELECT COUNT(*) FROM relationship_outbox WHERE kind='sequence'")->fetchColumn()===3,'Confirmacao ou deduplicacao da sequencia falhou.');
 rtAssert(relationshipProcessQueue($p,new RelationshipPreviewSender())['previewed']===1,'Espera das mensagens ignorada.');
 $unsubScreen=rtHttp($fresh,$slug,'relationship-unsubscribe.php');rtAssert(rtHttp($fresh,$slug,'relationship-unsubscribe.php',['_csrf'=>rtHidden($unsubScreen,'_csrf'),'token'=>$unsubscribe])['status']===200,'Descadastro falhou.');
 rtAssert($p->query('SELECT status FROM relationship_contacts LIMIT 1')->fetchColumn()==='unsubscribed'&&(int)$p->query("SELECT COUNT(*) FROM relationship_outbox WHERE status IN('queued','previewed')")->fetchColumn()===0,'Descadastro deixou mensagens pendentes.');
 rtAssert(rtHttp($guest,$slug,'relationship-confirm.php',$confirmPost)['status']===422,'Confirmacao antiga reativou descadastrado.');
 // New signup requires a new confirmation generation; old confirmation stays invalid.
 $signup=rtHttp($guest,$slug,'relationship-signup.php');$data=['_csrf'=>rtHidden($signup,'_csrf'),'relationship_form'=>rtHidden($signup,'relationship_form'),'relationship_consent'=>'1','website'=>'','name'=>'Visitante teste','email'=>'visitante@example.invalid'];
 rtAssert(rtHttp($guest,$slug,'relationship-signup.php',$data)['status']===200,'Reinscricao falhou.');
 rtAssert((int)$p->query('SELECT generation FROM relationship_contacts LIMIT 1')->fetchColumn()===2,'Reinscricao sem nova geracao.');
 rtAssert(rtHttp($guest,$slug,'relationship-confirm.php',$confirmPost)['status']===422,'Confirmacao de geracao antiga aceita.');
 relationshipSuppress($p,1,'Solicitação de bloqueio em teste',['name'=>'Admin teste']);
 $signup=rtHttp($guest,$slug,'relationship-signup.php');$data['relationship_form']=rtHidden($signup,'relationship_form');rtHttp($guest,$slug,'relationship-signup.php',$data);
 rtAssert($p->query('SELECT status FROM relationship_contacts LIMIT 1')->fetchColumn()==='suppressed','Formulario reativou bloqueado.');
 // Invalid receipt and an audit failure roll back the lead, contact and outbox together.
 $landing=rtHttp($guest,$slug,'landing_page.php?slug=landing-teste');$bad=array_replace($post,['funnel_form'=>rtHidden($landing,'funnel_form'),'relationship_form'=>rtHidden($landing,'relationship_form'),'email'=>'rollback@example.invalid']);
 $before=(int)$p->query('SELECT COUNT(*) FROM landing_page_leads')->fetchColumn();

 $p->exec("ALTER TABLE relationship_consent_events ADD CONSTRAINT relationship_test_failure CHECK(contact_id=1 OR action<>'requested')");
 try{rtAssert(rtHttp($guest,$slug,'landing_page-lead.php',$bad)['status']===500,'Falha de historico nao simulada.');}finally{$p->exec('ALTER TABLE relationship_consent_events DROP CHECK relationship_test_failure');}
 rtAssert((int)$p->query('SELECT COUNT(*) FROM landing_page_leads')->fetchColumn()===$before&&(int)$p->query('SELECT COUNT(*) FROM relationship_contacts')->fetchColumn()===1,'Falha deixou cadastro parcial.');
 rtAssert(rtHttp($guest,$slug,'landing_page-lead.php',$bad)['status']===303,'Rollback consumiu formulario.');
 // A fake provider exercises acceptance/uncertainty without any network or real mail.
 $fake=new class implements RelationshipSender{public int $calls=0;public function send(array $message,string $idempotencyKey):array{$this->calls++;return['status'=>'accepted','provider_id'=>'fixture-only'];}};
 rtAssert(relationshipProcessQueue($p,$fake)['accepted']===1&&$fake->calls===1,'Entrega simulada nao registrada.');
 relationshipProcessQueue($p,$fake);rtAssert($fake->calls===1,'Mensagem aceita reenviada.');
 $signup=rtHttp($guest,$slug,'relationship-signup.php');$data=array_replace($data,['relationship_form'=>rtHidden($signup,'relationship_form'),'email'=>'uncertain@example.invalid']);rtHttp($guest,$slug,'relationship-signup.php',$data);
 $uncertain=new class implements RelationshipSender{public int $calls=0;public function send(array $message,string $idempotencyKey):array{$this->calls++;throw new RuntimeException('Timeout simulado');}};
 rtAssert(relationshipProcessQueue($p,$uncertain)['unknown']===1,'Falha ambigua nao preservada.');relationshipProcessQueue($p,$uncertain);rtAssert($uncertain->calls===1,'Envio incerto repetido.');
 $p->exec("UPDATE relationship_outbox SET status='sending',lease_until=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE) WHERE status='unknown'");relationshipProcessQueue($p,$uncertain);
 rtAssert($uncertain->calls===1&&(int)$p->query("SELECT COUNT(*) FROM relationship_outbox WHERE status='unknown'")->fetchColumn()===1,'Recuperacao apos interrupcao reenviou mensagem.');
 $signup=rtHttp($guest,$slug,'relationship-signup.php');$expired=rtHidden($signup,'relationship_form');$p->prepare('UPDATE relationship_requests SET expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE token_hash=?')->execute([hash('sha256',$expired)]);
 rtAssert(rtHttp($guest,$slug,'relationship-signup.php',array_replace($data,['relationship_form'=>$expired]))['status']===422,'Formulario expirado aceito.');
 // Confirm token expiry and paused processing.
 $signup=rtHttp($guest,$slug,'relationship-signup.php');$data=array_replace($data,['relationship_form'=>rtHidden($signup,'relationship_form'),'email'=>'expired@example.invalid']);rtHttp($guest,$slug,'relationship-signup.php',$data);
 $body=$p->query("SELECT body FROM relationship_outbox ORDER BY id DESC LIMIT 1")->fetchColumn();preg_match('/relationship-confirm\.php#([a-f0-9]{64})/',$body,$m);$expiredConfirm=$m[1];
 $p->prepare("UPDATE relationship_tokens SET expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE token_hash=?")->execute([hash('sha256',$expiredConfirm)]);
 try{relationshipConfirm($p,$expiredConfirm,$publicBase);throw new RuntimeException('Confirmacao expirada aceita.');}catch(InvalidArgumentException $expected){}
 $p->exec('UPDATE relationship_settings SET enabled=0 WHERE id=1');rtAssert(relationshipProcessQueue($p,$fake)['cancelled']===1&&$fake->calls===1,'Pausa ignorada.');$p->exec('UPDATE relationship_settings SET enabled=1 WHERE id=1');
 // Relationship also works with Landing Pages alone.
 $bp=PROJECTS_PATH.'/'.$b['slug'];rename($bp.'/modules/funil_afiliados/src/funil.php',$bp.'/modules/funil_afiliados/src/funil.php.disabled');
 try{$b['pdo']->exec('UPDATE relationship_settings SET enabled=1');$lp=rtHttp($fresh,$b['slug'],'landing_page.php?slug=landing-teste');
 $fallback=['_csrf'=>rtHidden($lp,'_csrf'),'page_id'=>'1','slug'=>'landing-teste','relationship_form'=>rtHidden($lp,'relationship_form'),'relationship_consent'=>'1','email'=>'independent@example.invalid','name'=>'Teste independente','phone'=>'','message'=>'Original'];
 rtAssert(rtHttp($fresh,$b['slug'],'landing_page-lead.php',$fallback)['status']===302,'Captura sem addon falhou.');rtHttp($fresh,$b['slug'],'landing_page-lead.php',$fallback);
 rtAssert((int)$b['pdo']->query('SELECT COUNT(*) FROM landing_page_leads')->fetchColumn()===1,'Captura independente duplicou.');
 rtAssert(rtHttp($fresh,$b['slug'],'landing_page-lead.php',array_replace($fallback,['message'=>'Alterada']))['status']===409,'Captura independente ignorou conflito.');
 }finally{rename($bp.'/modules/funil_afiliados/src/funil.php.disabled',$bp.'/modules/funil_afiliados/src/funil.php');}
 // Restore a complete disposable snapshot into another guarded test database.
 $restoreName='relationship_restore_'.bin2hex(random_bytes(6));$core->exec('CREATE DATABASE `'.$restoreName.'` CHARACTER SET utf8mb4');
 try{$restore=new PDO('mysql:host='.$d['host'].';dbname='.$restoreName.';charset=utf8mb4',$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$restore->exec('SET FOREIGN_KEY_CHECKS=0');$tables=$p->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
 foreach($tables as$table){rtAssert((bool)preg_match('/^[a-z_]+$/D',$table),'Tabela inesperada.');$create=$p->query('SHOW CREATE TABLE `'.$table.'`')->fetch(PDO::FETCH_NUM)[1];$restore->exec($create);$rows=$p->query('SELECT * FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC);
 foreach($rows as$row){$q=$restore->prepare('INSERT INTO `'.$table.'`(`'.implode('`,`',array_keys($row)).'`) VALUES('.implode(',',array_fill(0,count($row),'?')).')');$q->execute(array_values($row));}
 rtAssert((int)$restore->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn()===count($rows),'Restauracao incompleta.');}$restore->exec('SET FOREIGN_KEY_CHECKS=1');
 }finally{rtAssert((bool)preg_match('/^relationship_restore_[a-f0-9]{12}$/D',$restoreName),'Banco de restauracao invalido.');$core->exec('DROP DATABASE `'.$restoreName.'`');}
 $beforeContacts=(int)$p->query('SELECT COUNT(*) FROM relationship_contacts')->fetchColumn();$beforeJobs=(int)$p->query('SELECT COUNT(*) FROM relationship_outbox')->fetchColumn();
 ProjectRelationshipInstaller::install($p,PROJECTS_PATH.'/'.$slug);ProjectRelationshipInstaller::install($p,PROJECTS_PATH.'/'.$slug);
 rtAssert((int)$p->query('SELECT COUNT(*) FROM relationship_contacts')->fetchColumn()===$beforeContacts&&(int)$p->query('SELECT COUNT(*) FROM relationship_outbox')->fetchColumn()===$beforeJobs&&(int)relationshipSettings($p)['enabled']===1,'Atualizacao perdeu dados ou configuracao.');
 $p->exec('UPDATE relationship_requests SET expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 3 DAY)');$counts=relationshipRetention($p,false);rtAssert($counts['relationship_requests']>0,'Retencao sem simulacao.');
 relationshipRetention($p,true);rtAssert((int)$p->query('SELECT COUNT(*) FROM relationship_requests')->fetchColumn()===0&&(int)$p->query('SELECT COUNT(*) FROM relationship_contacts')->fetchColumn()===$beforeContacts,'Retencao perdeu inscritos.');
 echo "PASS: consentimento separado, confirmacao, geracoes, descadastro, bloqueio, espera e previas sem envio.\n";
 echo "PASS: CSRF, isolamento, repeticao, expiracao, rollback, aceite/incerteza simulados e recuperacao sem reenvio.\n";
 echo "PASS: Landing independente, reinstalacao, restauracao em banco descartavel e retencao sem perda de inscritos.\n";
 if(in_array('--keep-ui',$argv,true)){$safe=array_map(static function($f){unset($f['pdo']);return$f;},$fixtures);file_put_contents($qaFile,json_encode($safe,JSON_PRETTY_PRINT));$keep=true;echo 'QA: https://localhost:8443/projects/'.$slug.'/web/admin/relacionamento/index.php'."\n";}
}finally{foreach($handles as$h)curl_close($h);if(!$keep)foreach($fixtures as$f)rtCleanup($core,$f);}
echo $keep?"QA: fixtures preservadas.\n":"PASS: fixtures removidas; piloto preservado.\n";
