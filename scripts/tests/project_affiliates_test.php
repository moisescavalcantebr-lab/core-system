<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);$config=coreTestConfig($root);require $root.'/app/helpers/environment.php';
if(!coreIsLaboratory() || !in_array($config['db']['host'],['db','localhost','127.0.0.1'],true))throw new RuntimeException('Somente laboratorio local.');
foreach(['ROOT_PATH'=>$root,'BASES_PATH'=>$root.'/bases','PROJECTS_PATH'=>$root.'/projects','STORAGE_PATH'=>$root.'/storage'] as $key=>$value)define($key,$value);
require $root.'/app/helpers/base_manifest.php';require $root.'/app/services/projects/ProjectProvisioner.php';require $root.'/app/services/projects/ProjectAffiliateInstaller.php';
require $root.'/app/services/projects/ProjectBlogInstaller.php';require $root.'/modules/afiliados/src/afiliados.php';
$d=$config['db'];$core=new PDO('mysql:host='.$d['host'].';dbname='.$d['name'].';charset=utf8mb4',$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function affTest(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function affCleanup(PDO $core,array $f):void{
    global $config;
    $slug=$f['slug'];$path=realpath(PROJECTS_PATH.'/'.$slug);
    affTest((bool)preg_match('/^affiliate-check-[a-f0-9]{12}$/D',$slug)&&$f['db_name']===ProjectProvisioner::projectDatabaseName($slug),'Alvo de limpeza invalido.');
    $q=$core->prepare('SELECT owner_email FROM projects WHERE id=? AND slug=?');$q->execute([$f['project_id'],$slug]);affTest($q->fetchColumn()==='affiliate-check@example.invalid','Fixture nao pertence ao teste.');
    affTest($path!==false&&dirname($path)===realpath(PROJECTS_PATH)&&!is_link(PROJECTS_PATH.'/'.$slug),'Caminho de limpeza invalido.');
    $items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($items as $item)affTest(!$item->isLink(),'Link inesperado.');
    ProjectDatabaseService::fromConfig($config)->remove($f['db_name'],ProjectDatabaseConfig::load($path.'/app/config/database.php',PROJECTS_PATH),is_file($path.'/app/config/core_bridge.php')?CoreDatabaseRoles::privateConfig($path.'/app/config/core_bridge.php'):null);
    $core->prepare('DELETE FROM project_access_tokens WHERE project_id=?')->execute([$f['project_id']]);$core->prepare('DELETE FROM project_logs WHERE project_id=?')->execute([$f['project_id']]);$core->prepare('DELETE FROM projects WHERE id=? AND slug=?')->execute([$f['project_id'],$slug]);
    foreach($items as $item)$item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname());rmdir($path);
}
$qaFile=$root.'/_deploy/affiliate-qa-fixtures.json';
if(in_array('--cleanup',$argv,true)){foreach(json_decode((string)file_get_contents($qaFile),true,512,JSON_THROW_ON_ERROR)as$f)affCleanup($core,$f);unlink($qaFile);echo "PASS: fixtures de QA removidas.\n";exit;}
affTest(!is_file($qaFile),'Limpe as fixtures anteriores antes de executar novamente.');
$fixtures=[];$handles=[];$keep=false;
function affHttp($h,string $slug,string $route,?array $data=null):array{
    curl_setopt_array($h,[CURLOPT_URL=>'https://127.0.0.1/projects/'.$slug.'/web/'.$route,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_SSL_VERIFYPEER=>false,CURLOPT_SSL_VERIFYHOST=>0,CURLOPT_HTTPHEADER=>['Host: localhost:8443'],CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>20]);
    if($data===null)curl_setopt($h,CURLOPT_HTTPGET,true);else{curl_setopt($h,CURLOPT_POST,true);curl_setopt($h,CURLOPT_POSTFIELDS,$data);}
    $all=curl_exec($h);affTest(is_string($all),'Falha de transporte.');$size=curl_getinfo($h,CURLINFO_HEADER_SIZE);$body=substr($all,$size);
    affTest(!preg_match('/(?:Warning:|Fatal error|Parse error|Stack trace:)/',$body),'Erro PHP em '.$route.': '.substr($body,0,1200));
    return ['status'=>curl_getinfo($h,CURLINFO_RESPONSE_CODE),'body'=>$body,'headers'=>substr($all,0,$size)];
}
function affToken(array $r):string{preg_match('/name="_csrf" value="([a-f0-9]+)"/',$r['body'],$m);affTest(!empty($m[1]),'CSRF ausente.');return $m[1];}
function affLogin($h,string $slug,string $login):void{
    $csrf=affToken(affHttp($h,$slug,'admin/login.php'));$r=affHttp($h,$slug,'admin/login_action.php',['_csrf'=>$csrf,'email'=>$login,'password'=>'Affiliate-fixture-HTTP-93!']);affTest(in_array($r['status'],[302,303],true),'Login falhou.');
}
function affCreate($h,string $slug,string $type,array $data):array{
    $r=affHttp($h,$slug,'admin/afiliados/edit.php?type='.$type,$data);affTest($r['status']===302,'Criacao falhou: '.$r['body']);return $r;
}
class AffiliateFailingAuditPDO extends PDO{
    public function prepare(string $query,array $options=[]):PDOStatement|false{if(str_starts_with($query,'INSERT INTO affiliate_audit'))throw new PDOException('Synthetic audit failure');return parent::prepare($query,$options);}
}
try{
    $baseId=(int)$core->query("SELECT id FROM bases WHERE slug='marketing' AND status=1")->fetchColumn();affTest($baseId>0,'Base ausente.');
    for($i=0;$i<2;$i++){
        $f=ProjectProvisioner::createFreeProject($core,['name'=>'Afiliados • Teste local','slug'=>'affiliate-check-'.bin2hex(random_bytes(6)),'owner_name'=>'Teste de Afiliados','owner_email'=>'affiliate-check@example.invalid','base_id'=>$baseId]);$fixtures[]=$f;
        $db=require PROJECTS_PATH.'/'.$f['slug'].'/app/config/database.php';$p=new PDO('mysql:host='.$db['host'].';dbname='.$db['name'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);ProjectAffiliateInstaller::install($p,PROJECTS_PATH.'/'.$f['slug']);
        $q=$p->prepare('INSERT INTO project_users(name,email,username,password,role,status)VALUES(?,?,?,?,?,?)');
        foreach([['Admin','affiliate-check@example.invalid','admin','ADMIN'],['Leitor','reader@example.invalid','reader','CLIENT']]as[$name,$email,$username,$role])$q->execute([$name,$email,$username,password_hash('Affiliate-fixture-HTTP-93!',PASSWORD_DEFAULT),$role,'active']);
        $fixtures[$i]['pdo']=$p;
    }
    [$a,$b]=$fixtures;$pdo=$a['pdo'];$slug=$a['slug'];$today=affiliateToday();$yesterday=(new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
    $admin=curl_init();$guest=curl_init();$reader=curl_init();$other=curl_init();$handles=[$admin,$guest,$reader,$other];
    affLogin($admin,$slug,'affiliate-check@example.invalid');affLogin($reader,$slug,'reader');affLogin($other,$b['slug'],'affiliate-check@example.invalid');
    foreach([$guest,$reader,$other]as$h)affTest(affHttp($h,$slug,'admin/afiliados/index.php')['status']===403,'Acesso indevido ao painel.');
    $token=affToken(affHttp($admin,$slug,'admin/afiliados/edit.php?type=offer'));
    $offer=['_csrf'=>$token,'create_key'=>bin2hex(random_bytes(16)),'revision'=>'0','name'=>'Ferramenta de demonstração','program'=>'Programa de teste','destination_url'=>'https://example.com/oferta','currency'=>'USD','commission_terms'=>'Dados fictícios para testes; sem receita real.','terms_url'=>'https://example.com/termos','terms_checked_on'=>$today,'status'=>'active'];
    affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=offer',array_replace($offer,['_csrf'=>'invalid']))['status']===403,'Oferta sem CSRF aceita.');
    affTest(affHttp($other,$slug,'admin/afiliados/edit.php?type=offer',$offer)['status']===403,'Escrita de outro projeto aceita.');
    affCreate($admin,$slug,'offer',$offer);affCreate($admin,$slug,'offer',$offer);
    affTest((int)$pdo->query('SELECT COUNT(*) FROM affiliate_offers')->fetchColumn()===1&&(int)$pdo->query('SELECT COUNT(*) FROM affiliate_audit')->fetchColumn()===1,'Reenvio duplicou oferta ou historico.');
    affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=offer',array_replace($offer,['name'=>'Outro nome']))['status']===409,'Chave reutilizada com dados diferentes aceita.');
    foreach(['javascript:alert(1)','https://user:pass@example.com','data:text/html,test']as$url)affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=offer',array_replace($offer,['create_key'=>bin2hex(random_bytes(16)),'destination_url'=>$url]))['status']===422,'Destino inseguro aceito.');
    affCreate($admin,$slug,'offer',array_replace($offer,['create_key'=>bin2hex(random_bytes(16)),'name'=>'Oferta em reais','currency'=>'BRL']));
    $makeCommission=static fn(string $reference,string $amount,string $status='approved')=>['_csrf'=>$token,'create_key'=>bin2hex(random_bytes(16)),'revision'=>'0','offer_id'=>'1','external_reference'=>$reference,'occurred_on'=>$today,'amount'=>$amount,'status'=>$status,'paid_on'=>$status==='paid'?$today:'','refunded_on'=>$status==='refunded'?$today:'','campaign'=>'Campanha de demonstração','notes'=>'Teste descartável.'];
    $c1=$makeCommission('ref-001','0,10');affCreate($admin,$slug,'commission',$c1);affCreate($admin,$slug,'commission',$c1);
    affCreate($admin,$slug,'commission',$makeCommission('ref-002','0.20'));
    affCreate($admin,$slug,'commission',$makeCommission('ref-pendente','30.00','pending'));
    affCreate($admin,$slug,'commission',array_replace($makeCommission('ref-recebida','90.00','paid'),['occurred_on'=>$yesterday]));
    affCreate($admin,$slug,'commission',$makeCommission('ref-estorno','20.00','refunded'));
    affTest((int)$pdo->query('SELECT COUNT(*) FROM affiliate_commissions')->fetchColumn()===5,'Reenvio duplicou comissao.');
    affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=commission',array_replace($c1,['create_key'=>bin2hex(random_bytes(16))]))['status']===422,'Referencia duplicada aceita.');
    foreach(['-1','0','1e3','1.001','1,234.56','10000000000.00']as$amount)affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=commission',$makeCommission('invalid-'.$amount,$amount))['status']===422,'Valor invalido aceito: '.$amount);
    affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=commission',array_replace($makeCommission('invalid-date','1'),['occurred_on'=>'2026-02-30']))['status']===422,'Data inexistente aceita.');
    affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=commission',array_replace($makeCommission('invalid-paid','1','paid'),['paid_on'=>'']))['status']===422,'Recebida sem data aceita.');
    affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=commission',array_replace($makeCommission('invalid-refund','1','refunded'),['refunded_on'=>'']))['status']===422,'Estorno sem data aceito.');
    $makeCost=static fn(string $description,string $amount,string $currency='USD',string $status='active')=>['_csrf'=>$token,'create_key'=>bin2hex(random_bytes(16)),'revision'=>'0','description'=>$description,'offer_id'=>'','occurred_on'=>$today,'amount'=>$amount,'currency'=>$currency,'status'=>$status,'campaign'=>'Campanha de demonstração','notes'=>'Teste descartável.'];
    $cost=$makeCost('Distribuição de conteúdo','5.10');affCreate($admin,$slug,'cost',$cost);affCreate($admin,$slug,'cost',$cost);
    affCreate($admin,$slug,'cost',$makeCost('Custo anulado','3.00','USD','voided'));affCreate($admin,$slug,'cost',$makeCost('Ferramenta em reais','12.50','BRL'));affCreate($admin,$slug,'cost',$makeCost('Custo em euros','1.00','EUR'));
    $summary=array_column(affiliateSummary($pdo,$yesterday,$today),null,'currency');
    affTest($summary['USD']['approved']==='0.30'&&$summary['USD']['paid']==='90.00'&&$summary['USD']['pending']==='30.00'&&$summary['USD']['refunded']==='20.00','Estados ou soma decimal incorretos.');
    affTest($summary['USD']['cost']==='5.10'&&$summary['USD']['after_costs']==='85.20','Custo anulado entrou no resumo ou resultado incorreto.');
    affTest($summary['BRL']['after_costs']==='-12.50'&&$summary['EUR']['after_costs']==='-1.00','Moedas misturadas ou custo sem comissao omitido.');
    $current=array_column(affiliateSummary($pdo,$today,$today),null,'currency');affTest($current['USD']['paid']==='0.00','Resumo usou data de pagamento em vez da data de origem.');
    $currencyChange=array_replace($offer,['currency'=>'BRL','revision'=>'1','change_reason'=>'Teste de moeda']);
    affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=offer&id=1',$currencyChange)['status']===422,'Moeda historica alterada.');
    $paidUpdate=array_replace($c1,['revision'=>'1','status'=>'paid','paid_on'=>$today,'change_reason'=>'Pagamento confirmado no relatório de teste']);
    affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=commission&id=1',array_replace($paidUpdate,['change_reason'=>'']))['status']===422,'Correcao sem motivo aceita.');
    affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=commission&id=1',$paidUpdate)['status']===302,'Recebimento nao salvo.');
    affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=commission&id=1',$paidUpdate)['status']===409,'Revisao antiga aceita.');
    $refund=array_replace($paidUpdate,['revision'=>'2','status'=>'refunded','refunded_on'=>$today,'change_reason'=>'Estorno integral de teste']);affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=commission&id=1',$refund)['status']===302,'Estorno nao salvo.');
    $summary=array_column(affiliateSummary($pdo,$yesterday,$today),null,'currency');affTest($summary['USD']['refunded']==='20.10'&&$summary['USD']['after_costs']==='85.10','Estorno contado duas vezes.');
    $audit=$pdo->query("SELECT * FROM affiliate_audit WHERE entity_type='commission' AND entity_id=1 ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    affTest(json_decode($audit['before_json'],true)['status']==='paid'&&json_decode($audit['after_json'],true)['status']==='refunded'&&$audit['reason']==='Estorno integral de teste','Historico financeiro incompleto.');
    $void=array_replace($cost,['revision'=>'1','status'=>'voided','change_reason'=>'Anulação de teste']);affTest(affHttp($admin,$slug,'admin/afiliados/edit.php?type=cost&id=1',$void)['status']===302,'Anulacao de custo falhou.');
    $summary=array_column(affiliateSummary($pdo,$yesterday,$today),null,'currency');affTest($summary['USD']['cost']==='0.00'&&$summary['USD']['after_costs']==='90.20','Anulacao nao atualizou resumo.');
    $before=affiliateFind($pdo,'cost',1);$db=require PROJECTS_PATH.'/'.$slug.'/app/config/database.php';
    $fail=new AffiliateFailingAuditPDO('mysql:host='.$db['host'].';dbname='.$db['name'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $raised=false;try{affiliateSave($fail,'cost',1,array_replace($void,['revision'=>'2','amount'=>'123.45']),['id'=>1,'name'=>'Teste']);}catch(PDOException $e){$raised=true;}
    affTest($raised&&affiliateFind($pdo,'cost',1)===$before,'Falha de historico deixou alteracao financeira parcial.');
    affCreate($admin,$slug,'cost',$makeCost('Distribuição confirmada','5.10'));
    $xss=$makeCost('<script>alert(1)</script>','1.00','GBP');affCreate($admin,$slug,'cost',$xss);
    $html=affHttp($admin,$slug,'admin/afiliados/records.php?type=cost')['body'];affTest(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>alert(1)</script>'),'Texto de custo executavel.');
    affTest((int)$b['pdo']->query('SELECT COUNT(*) FROM affiliate_offers')->fetchColumn()===0&&(int)$b['pdo']->query('SELECT COUNT(*) FROM affiliate_commissions')->fetchColumn()===0,'Dados apareceram no segundo projeto.');
    affTest(affHttp($admin,$slug,'admin/afiliados/index.php?from=2026-10-29&to=2026-10-01')['status']===422,'Periodo invertido aceito.');
    $count=(int)$pdo->query('SELECT COUNT(*) FROM affiliate_audit')->fetchColumn();
    ProjectAffiliateInstaller::install($pdo,PROJECTS_PATH.'/'.$slug);ProjectAffiliateInstaller::install($pdo,PROJECTS_PATH.'/'.$slug);
    affTest((int)$pdo->query('SELECT COUNT(*) FROM affiliate_audit')->fetchColumn()===$count&&(int)$pdo->query('SELECT COUNT(*) FROM affiliate_commissions')->fetchColumn()===5,'Reinstalacao alterou historico/dados.');
    ProjectBlogInstaller::install($pdo,PROJECTS_PATH.'/'.$slug);affTest(affHttp($admin,$slug,'admin/afiliados/index.php')['status']===200&&affHttp($admin,$slug,'admin/blog/index.php')['status']===200,'Blog e Afiliados nao coexistem.');
    $pdo->exec("UPDATE project_users SET status='blocked' WHERE role='ADMIN'");affTest(affHttp($admin,$slug,'admin/afiliados/index.php')['status']===403,'Admin bloqueado aceito.');$pdo->exec("UPDATE project_users SET status='active',must_change_password=1 WHERE role='ADMIN'");
    affTest(affHttp($admin,$slug,'admin/afiliados/index.php')['status']!==200,'Admin com troca pendente aceito.');$pdo->exec("UPDATE project_users SET must_change_password=0 WHERE role='ADMIN'");
    echo "PASS: ofertas, referencias, datas, centavos exatos, estados, estorno, custos anulados e totais por moeda/periodo.\n";
    echo "PASS: CSRF, papeis/sessoes isolados, idempotencia, revisoes, historico atomico com rollback, reinstalacao e coexistencia com Blog.\n";
    if(in_array('--keep-ui',$argv,true)){
        $safe=array_map(static function($f){unset($f['pdo']);return $f;},$fixtures);if(!is_dir(dirname($qaFile)))mkdir(dirname($qaFile),0700,true);file_put_contents($qaFile,json_encode($safe,JSON_PRETTY_PRINT));$keep=true;echo 'QA: https://localhost:8443/projects/'.$slug.'/web/admin/afiliados/index.php'."\n";
    }
}finally{foreach($handles as $h)curl_close($h);if(!$keep)foreach($fixtures as$f)affCleanup($core,$f);}
echo $keep?"QA: fixtures preservadas para conferencia visual.\n":"PASS: fixtures removidas; dados reais preservados.\n";
