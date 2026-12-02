<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
if (PHP_SAPI === 'cli-server') {
    $fixture = getenv('CORE_AGENTS_TEST_ROOT');
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (!in_array($uri, ['/web/admin/agents/index.php','/app/actions/agents/control.php','/web/admin/projects/index.php'], true)) { http_response_code(404); return; }
    require $fixture.$uri; return;
}
if (PHP_SAPI !== 'cli') exit(1);
$source = dirname(__DIR__,2);
require $source.'/app/bootstrap/autoload.php';
$config = coreTestConfig($source);
$db = $config['db'];
$server = new PDO('mysql:host='.$db['host'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database = 'test_core_foundation_'.bin2hex(random_bytes(6));
$fixture = sys_get_temp_dir().'/'.$database;
$httpServer = null; $checks=0;
function foundationCheck(bool $ok,string $message):void { global $checks; if(!$ok)throw new RuntimeException($message);$checks++; }
function foundationReject(Closure $call,string $message,?int $code=null):void {
    try { $call(); } catch (DomainException|InvalidArgumentException|OutOfBoundsException $e) { foundationCheck($code===null||$e->getCode()===$code,$message.' (código)'); return; }
    throw new RuntimeException($message);
}
try {
    mkdir($fixture,0700);
    $server->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $dsn='mysql:host='.$db['host'].';dbname='.$database.';charset=utf8mb4';
    $pdo=new PDO($dsn,$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec((string)file_get_contents($source.'/app/database/schema.sql'));
    $migration=new CoreSchemaMigration($pdo,$source);
    foundationCheck(count(array_filter($migration->status(),static fn($s)=>$s==='pending'))===6,'Status de migração incorreto.');
    foundationCheck(!(bool)$pdo->query("SHOW TABLES LIKE 'core_schema_versions'")->fetchColumn(),'Verificação de migração criou tabela.');
    $plans=$pdo->query('SELECT * FROM plans ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $prices=$pdo->query('SELECT * FROM plan_prices ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $migration->migrate(true); $migration->migrate(true);
    foundationCheck(!in_array('pending',$migration->status(),true),'Migração não foi concluída.');
    foundationCheck($plans===$pdo->query('SELECT * FROM plans ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Migração modificou planos comerciais.');
    foundationCheck($prices===$pdo->query('SELECT * FROM plan_prices ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Migração modificou preços.');
    foundationCheck(count(array_filter(CoreSchema::tableStatus($pdo)))===count(CoreSchema::TABLES),'Diagnóstico perdeu tabelas essenciais.');
    $bootstrap=(string)file_get_contents($source.'/app/bootstrap/bootstrap.php');
    foundationCheck(!preg_match('/\$pdo->exec|ALTER TABLE|CREATE TABLE|base_register_manifests/',$bootstrap),'Bootstrap ainda modifica schema ou catálogo.');
    $readOnly=new class($dsn,$db['user'],$db['pass']) extends PDO {
        public function exec(string $statement):int|false { throw new RuntimeException('DDL em fluxo de leitura.'); }
    };
    ContentStudioService::ensureSchema($readOnly); TrafficRequestService::ensureSchema($readOnly);
    foundationCheck(true,'Verificações de schema somente de leitura.');
    $service=new AgentControlService($pdo);
    foundationCheck($service->ready(),'Central não reconhece a instalação.');
    $users=[];
    foreach (['SUPER_ADMIN','ADMIN','USER'] as $role) {
        $stmt=$pdo->prepare('INSERT INTO core_users(name,email,password,role,status) VALUES(?,?,?,?,1)');
        $stmt->execute([$role,strtolower($role).'@example.invalid',password_hash('fixture-password',PASSWORD_DEFAULT),$role]);$users[$role]=(int)$pdo->lastInsertId();
    }
    $super=$users['SUPER_ADMIN'];$admin=$users['ADMIN'];$user=$users['USER'];
    $input=['id'=>0,'revision'=>0,'name'=>'Agente de teste','description'=>'Papel a definir.','provider'=>'','model'=>'','status'=>'draft','max_seconds'=>60,'max_tool_calls'=>0,'max_cost_usd'=>'0.00'];
    foundationReject(fn()=>$service->overview($user),'USER leu a Central.',403);
    foundationCheck($service->overview($admin)['counts']['agents']==0,'ADMIN não consulta a Central.');
    foundationReject(fn()=>$service->save($admin,$input),'ADMIN alterou a Central.',403);
    foreach ([['name'=>[]],['status'=>'enabled'],['max_seconds'=>0],['max_tool_calls'=>-1],['max_cost_usd'=>'1000.01'],['command'=>'whoami'],['capabilities'=>['all']]] as $bad) foundationReject(fn()=>$service->save($super,array_replace($input,$bad)),'Entrada indevida aceita.');
    $id=$service->save($super,$input);
    $row=$pdo->query('SELECT * FROM core_agents WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);
    foundationCheck($row['capabilities_json']==='[]'&&$row['scope']==='core'&&$row['status']==='draft','Agente recebeu acesso ou execução implicitamente.');
    $updated=array_replace($input,['id'=>$id,'revision'=>1,'max_cost_usd'=>'1.23']);
    $service->save($super,$updated);
    foundationCheck((int)$pdo->query('SELECT max_cost_cents FROM core_agents WHERE id='.$id)->fetchColumn()===123,'Orçamento perdeu precisão.');
    foundationReject(fn()=>$service->save($super,$updated),'Edição desatualizada foi aceita.',409);
    foundationReject(fn()=>AgentPolicy::assertExecutionAllowed(),'Execução habilitada na fundação.',403);
    $count=(int)$pdo->query('SELECT COUNT(*) FROM core_agents')->fetchColumn();
    $pdo->exec('RENAME TABLE core_agent_audit_events TO fixture_audit_unavailable');
    try { $service->save($super,$input); throw new RuntimeException('Gravação sem auditoria aceita.'); }
    catch (PDOException $e) { foundationCheck((int)$pdo->query('SELECT COUNT(*) FROM core_agents')->fetchColumn()===$count,'Cadastro persistiu sem auditoria.'); }
    finally { $pdo->exec('RENAME TABLE fixture_audit_unavailable TO core_agent_audit_events'); }
    $runs=[];
    foreach (['queued','running','succeeded'] as $status) {
        $stmt=$pdo->prepare('INSERT INTO core_agent_runs(agent_id,requested_by_user_id,correlation_id,status,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())');$stmt->execute([$id,$super,bin2hex(random_bytes(16)),$status]);$runs[$status]=(int)$pdo->lastInsertId();
    }
    foundationReject(fn()=>$service->pauseAll($admin),'ADMIN aplicou pausa geral.',403);
    $service->pauseAll($super);
    $states=$pdo->query('SELECT id,status FROM core_agent_runs')->fetchAll(PDO::FETCH_KEY_PAIR);
    foundationCheck($states[$runs['queued']]==='cancelled'&&$states[$runs['running']]==='cancel_requested'&&$states[$runs['succeeded']]==='succeeded','Pausa geral alterou estados incorretamente.');
    foundationCheck($pdo->query('SELECT status FROM core_agents WHERE id='.$id)->fetchColumn()==='paused','Perfil não pausado.');
    $events=(int)$pdo->query('SELECT COUNT(*) FROM core_agent_audit_events')->fetchColumn();
    $service->cancelRun($super,$runs['queued']);
    foundationCheck((int)$pdo->query('SELECT COUNT(*) FROM core_agent_audit_events')->fetchColumn()===$events,'Cancelamento repetido duplicou evento.');
    foundationReject(fn()=>$service->cancelRun($admin,$runs['running']),'ADMIN cancelou execução.',403);
    $pdo->exec('UPDATE core_users SET status=0 WHERE id='.$super);
    foundationReject(fn()=>$service->save($super,$input),'Usuário bloqueado alterou agente.',403);
    $pdo->exec('UPDATE core_users SET status=1 WHERE id='.$super);
    $checksum=$pdo->query("SELECT checksum FROM core_schema_versions WHERE version='003_agents_foundation'")->fetchColumn();
    $pdo->exec("UPDATE core_schema_versions SET checksum=REPEAT('0',64) WHERE version='003_agents_foundation'");
    $rejected=false;try{$migration->status();}catch(RuntimeException $e){$rejected=true;}
    foundationCheck($rejected,'Checksum adulterado não detectado.');
    $pdo->prepare("UPDATE core_schema_versions SET checksum=? WHERE version='003_agents_foundation'")->execute([$checksum]);
    $pdo->exec('RENAME TABLE core_agent_runs TO fixture_missing_runs');
    $rejected=false;try{$migration->status();}catch(RuntimeException $e){$rejected=true;}
    foundationCheck($rejected,'Diagnóstico ignorou tabela ausente em migração já registrada.');
    $pdo->exec('RENAME TABLE fixture_missing_runs TO core_agent_runs');

    foreach (['base/app/config','base/web/storage','base/web/assets/uploads','project/app/config','project/web/storage','project/web/assets/uploads'] as $dir) mkdir($fixture.'/'.$dir,0700,true);
    foreach (['base/app/code.php'=>'new','project/app/code.php'=>'old','base/app/config/database.php'=>'source-secret','project/app/config/database.php'=>'keep-secret','base/web/storage/data.txt'=>'source-data','project/web/storage/data.txt'=>'keep-data','project/web/custom.php'=>'keep-custom','base/web/assets/uploads/picture.png'=>'source-image','project/web/assets/uploads/picture.png'=>'keep-image'] as $file=>$value) file_put_contents($fixture.'/'.$file,$value);
    $stats=ProjectFileSync::synchronize($fixture.'/base',$fixture.'/project');
    foundationCheck($stats['copied']===1&&!$stats['failed'],'Sincronização de código falhou.');
    foreach (['app/config/database.php'=>'keep-secret','web/storage/data.txt'=>'keep-data','web/custom.php'=>'keep-custom','web/assets/uploads/picture.png'=>'keep-image'] as $file=>$value) foundationCheck(file_get_contents($fixture.'/project/'.$file)===$value,'Sincronização perdeu dados: '.$file);
    symlink($fixture.'/project/app/code.php',$fixture.'/base/app/link.php');
    $rejected=false;try{ProjectFileSync::synchronize($fixture.'/base',$fixture.'/project');}catch(RuntimeException $e){$rejected=true;}
    foundationCheck($rejected,'Link simbólico aceito.');unlink($fixture.'/base/app/link.php');
    $base=(int)$pdo->query('SELECT id FROM bases ORDER BY id LIMIT 1')->fetchColumn();$plan=(int)$pdo->query('SELECT id FROM plans ORDER BY id LIMIT 1')->fetchColumn();
    $insert=$pdo->prepare("INSERT INTO projects(name,slug,owner_name,owner_email,base_id,plan_id,path,status,billing_status,expires_at,created_at) VALUES(?,?,?,?,?,?,?,?,'active',?,NOW()-INTERVAL 10 DAY)");
    $insert->execute(['Expired','fixture-expired','Fixture','owner@example.invalid',$base,$plan,'/projects/fixture-expired','active','2000-01-01']);$expired=(int)$pdo->lastInsertId();
    $insert->execute(['Pending','fixture-pending','Fixture','owner@example.invalid',$base,$plan,'/projects/fixture-pending','pending',null]);$pending=(int)$pdo->lastInsertId();
    $result=(new ProjectLifecycleService($pdo,static function(int $id):void{throw new RuntimeException('fixture failure');}))->process();
    foundationCheck($result['blocked']===1&&$result['failed']===1,'Suspensão ou registro de falha incorreto.');
    $result=(new ProjectLifecycleService($pdo,static fn(int $id)=>null))->process();
    foundationCheck($result['blocked']===0&&$result['synced']===1,'Sincronização pendente não foi retomada.');
    $result=(new ProjectLifecycleService($pdo,static fn(int $id)=>null))->process(true);
    foundationCheck($result['blocked']===1&&$result['synced']===1,'Expiração de cadastro pendente falhou.');
    foundationCheck($pdo->query('SELECT status FROM projects WHERE id='.$pending)->fetchColumn()==='blocked','Cron gravou status incompatível.');

    foreach (['web/admin/agents','web/admin/projects','app/actions/agents','app/bootstrap','storage'] as $dir) mkdir($fixture.'/'.$dir,0700,true);
    foreach (['web/admin/agents/index.php','app/actions/agents/control.php','web/admin/projects/index.php'] as $file) copy($source.'/'.$file,$fixture.'/'.$file);
    file_put_contents($fixture.'/app/bootstrap/bootstrap.php','<?php require_once '.var_export(__DIR__.'/agents_fixture.php',true).';');
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);
    $environment=array_merge(getenv(),['CORE_AGENTS_TEST_ROOT'=>$fixture,'CORE_AGENTS_TEST_SOURCE'=>$source,'CORE_AGENTS_TEST_DB'=>json_encode(['dsn'=>$dsn,'user'=>$db['user'],'pass'=>$db['pass']])]);
    $httpServer=proc_open([PHP_BINARY,'-S',$address,__FILE__],[0=>['pipe','r'],1=>['file',$fixture.'/http.log','a'],2=>['file',$fixture.'/http.log','a']],$pipes,$fixture,$environment);fclose($pipes[0]);
    for($i=0;$i<50;$i++){if($connection=@stream_socket_client('tcp://'.$address,$errno,$error,0.1)){fclose($connection);break;}usleep(100000);}
    $http=static function(string $uri,?int $actor=null,?array $post=null)use($address):array{
        $curl=curl_init('http://'.$address.$uri);$headers=$actor?['X-Test-Actor: '.$actor]:[];
        curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>$headers]);
        if($post!==null){curl_setopt($curl,CURLOPT_POST,true);curl_setopt($curl,CURLOPT_POSTFIELDS,http_build_query($post));}
        $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);return[$status,(string)$body];
    };
    foundationCheck($http('/web/admin/agents/index.php')[0]===302,'Central pública sem login.');
    foundationCheck($http('/web/admin/agents/index.php',$user)[0]===403,'USER acessou a interface.');
    foreach (['overview','agents','runs','audit','auditor'] as $tab) {
        [$status,$html]=$http('/web/admin/agents/index.php?tab='.$tab,$super);
        foundationCheck($status===200&&!preg_match('/Fatal error|Warning:|Deprecated:/',$html),'Falha na aba '.$tab.': '.strip_tags(substr($html,0,300)));
        $output=$source.'/tmp/core-foundation-preview';if(!is_dir($output))mkdir($output,0755,true);file_put_contents($output.'/'.$tab.'.html',$html);
    }
    [$status,$html]=$http('/web/admin/agents/index.php?tab=agents',$admin);
    foundationCheck($status===200&&!str_contains($html,'name="operation" value="save"'),'ADMIN recebeu formulário de gravação.');
    foundationCheck($http('/app/actions/agents/control.php',$super)[0]===405,'Controle aceita GET.');
    foundationCheck($http('/app/actions/agents/control.php',$super,['operation'=>'pause_all'])[0]===419,'Controle sem CSRF aceito.');
    foundationCheck($http('/app/actions/agents/control.php',$admin,['_csrf'=>str_repeat('a',64),'operation'=>'pause_all'])[0]===403,'Controle administrativo contornável por POST.');
    foundationCheck($http('/app/actions/agents/control.php',$super,array_replace($input,['_csrf'=>str_repeat('a',64),'operation'=>'save','name'=>'Cadastro pelo painel']))[0]===302,'Cadastro pelo painel falhou.');
    foundationCheck((int)$pdo->query("SELECT COUNT(*) FROM core_agents WHERE name='Cadastro pelo painel'")->fetchColumn()===1,'Cadastro HTTP não persistiu.');

    require __DIR__.'/core_projects_checks.php';
    require __DIR__.'/core_auditor_checks.php';
    echo "PASS: {$checks} verificações de migração, permissões, auditoria, concorrência, sincronização, crons e interface. Banco temporário isolado.\n";
} finally {
    if(is_resource($httpServer)){proc_terminate($httpServer);proc_close($httpServer);}
    if(preg_match('/^test_core_foundation_[a-f0-9]{12}$/D',$database))$server->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    if(is_dir($fixture)){
        $remove=static function(string $dir)use(&$remove):void{foreach(scandir($dir)?:[]as$name){if($name==='.'||$name==='..')continue;$file=$dir.'/'.$name;if(is_dir($file)&&!is_link($file))$remove($file);else unlink($file);}rmdir($dir);};$remove($fixture);
    }
}
