<?php
declare(strict_types=1);
// Included by core_foundation.php, exclusively inside its disposable test database.
if (!isset($database) || !preg_match('/^test_core_foundation_[a-f0-9]{12}$/D',$database)) exit(1);
$auditConfig=['db'=>['host'=>'fixture','user'=>'SECRET_IDENTITY','pass'=>'SECRET_PASSWORD'],
    'project_db'=>['host'=>'fixture','user'=>'SECRET_IDENTITY','pass'=>'SECRET_PASSWORD']];
$auditor=new CoreAuditorService($pdo,$source,$auditConfig,new OpenAIReportClient(''));
foundationCheck($auditor->ready(),'Auditor não reconheceu migração.');
foundationReject(fn()=>$auditor->register($admin),'ADMIN cadastrou Auditor.',403);
foundationReject(fn()=>$auditor->report($user,1),'USER consultou relatório.',403);
$auditorId=$auditor->register($super);
foundationCheck($auditor->register($super)===$auditorId,'Cadastro do Auditor não é idempotente.');
foundationCheck($pdo->query('SELECT capabilities_json FROM core_agents WHERE id='.$auditorId)->fetchColumn()==='[]','Auditor ganhou ferramentas genéricas.');
foundationReject(fn()=>$auditor->run($super,'local'),'Pausa geral foi ignorada.');
foundationReject(fn()=>$auditor->enable($admin),'ADMIN liberou execução.',403);
$pdo->exec("UPDATE core_agent_runs SET status='cancelled',finished_at=UTC_TIMESTAMP() WHERE status='cancel_requested'");
$auditor->enable($super);
$pdo->prepare("INSERT INTO core_agent_runs(agent_id,requested_by_user_id,correlation_id,status,created_at,started_at) VALUES(?,?,?,'running',UTC_TIMESTAMP(),UTC_TIMESTAMP())")->execute([$auditorId,$super,bin2hex(random_bytes(16))]);
$busyRun=(int)$pdo->lastInsertId();
foundationReject(fn()=>$auditor->run($super,'local'),'Admissão aceitou duas execuções ativas.');
$pdo->prepare("UPDATE core_agent_runs SET status='cancelled',finished_at=UTC_TIMESTAMP() WHERE id=?")->execute([$busyRun]);
foundationReject(fn()=>$auditor->run($admin,'local'),'ADMIN iniciou auditoria.',403);
foundationReject(fn()=>$auditor->run($super,'shell'),'Modo livre foi aceito.');
foundationReject(fn()=>$auditor->run($super,'openai'),'OpenAI funcionou sem chave.');
$localRun=$auditor->run($super,'local');
$localReport=$auditor->report($admin,$localRun);
foundationCheck($localReport['status']==='succeeded'&&$localReport['mode']==='local'&&$localReport['analysis_text']===''&&(int)$localReport['cost_cents']===0,'Diagnóstico local simulou análise de IA ou teve custo.');
foundationCheck(!str_contains($localReport['evidence_json'],'SECRET_'),'Evidências vazaram credenciais.');
$evidence=json_decode($localReport['evidence_json'],true,32,JSON_THROW_ON_ERROR);
foundationCheck(count($evidence['findings'])===6&&$evidence['findings'][0]['severity']==='ALTO','Diagnóstico perdeu achados.');
foundationCheck($evidence['findings'][1]['line']>0&&$evidence['findings'][1]['certainty']==='comprovado','Evidências perderam caminho/linha.');
$linked=$fixture.'/symlink-audit';mkdir($linked);symlink($source.'/app',$linked.'/app');
$linkedEvidence=(new CoreAuditCollector($linked,$auditConfig))->collect();
foundationCheck($linkedEvidence['findings'][1]['certainty']==='pendente','Coletor atravessou link simbólico.');
$mockCalls=0;
$mockClient=new OpenAIReportClient('TEST_ONLY_KEY',static function(array $payload,Closure $checkpoint)use(&$mockCalls):array{
    $mockCalls++;
    foundationCheck($payload['store']===false&&$payload['tools']===[]&&$payload['tool_choice']==='none'&&$payload['max_output_tokens']===2500,'Payload habilitou ferramentas ou armazenamento.');
    foundationCheck($payload['model']===OpenAIReportClient::MODEL&&!str_contains(json_encode($payload),'SECRET_'),'Payload vazou configuração ou trocou modelo.');
    return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'<script>alert("untrusted")</script> Parecer de teste.']]]],
        'usage'=>['input_tokens'=>500,'output_tokens'=>80]];
});
$online=new CoreAuditorService($pdo,$source,$auditConfig,$mockClient);
$aiRun=$online->run($super,'openai');$aiReport=$online->report($admin,$aiRun);
foundationCheck($mockCalls===1&&$aiReport['status']==='succeeded'&&(int)$aiReport['cost_cents']===5&&(int)$aiReport['input_tokens']===500,'Análise perdeu execução, reserva ou uso.');
[$status,$html]=$http('/web/admin/agents/index.php?tab=auditor&report='.$aiRun,$admin);
foundationCheck($status===200&&str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>alert('),'Parecer não escapado no HTML.');
foundationCheck(!str_contains($html,'name="operation" value="run_auditor"'),'ADMIN recebeu formulário de execução.');
$runningClient=new OpenAIReportClient('TEST_ONLY_KEY',static function(array $payload,Closure $checkpoint)use($pdo,$service,$super):array{
    $running=(int)$pdo->query("SELECT id FROM core_agent_runs WHERE status='running' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $service->cancelRun($super,$running);$checkpoint();return [];
});
$cancelService=new CoreAuditorService($pdo,$source,$auditConfig,$runningClient);
$cancelRun=$cancelService->run($super,'openai');$cancelReport=$cancelService->report($super,$cancelRun);
foundationCheck($cancelReport['status']==='cancelled'&&$cancelReport['analysis_text']===''&&(int)$cancelReport['cost_cents']===5,'Cancelamento perdeu estado ou liberou reserva.');
$pauseClient=new OpenAIReportClient('TEST_ONLY_KEY',static function(array $payload,Closure $checkpoint)use($service,$super):array{$service->pauseAll($super);$checkpoint();return [];});
$pauseRun=(new CoreAuditorService($pdo,$source,$auditConfig,$pauseClient))->run($super,'openai');
foundationCheck($auditor->report($admin,$pauseRun)['status']==='cancelled','Pausa não interrompeu a análise.');
$auditor->enable($super);
$blockedClient=new OpenAIReportClient('TEST_ONLY_KEY',static function(array $payload,Closure $checkpoint)use($pdo,$super):array{$pdo->exec('UPDATE core_users SET status=0 WHERE id='.$super);$checkpoint();return [];});
$blockedRun=(new CoreAuditorService($pdo,$source,$auditConfig,$blockedClient))->run($super,'openai');
foundationCheck($auditor->report($admin,$blockedRun)['status']==='cancelled','Revogação de usuário não cancelou execução.');
$pdo->exec('UPDATE core_users SET status=1 WHERE id='.$super);
$failClient=new OpenAIReportClient('TEST_ONLY_KEY',static function():never{throw new RuntimeException('SECRET_PROVIDER_ERROR');});
$failedRun=(new CoreAuditorService($pdo,$source,$auditConfig,$failClient))->run($super,'openai');
$failedReport=$auditor->report($super,$failedRun);
foundationCheck($failedReport['status']==='failed'&&$failedReport['error_code']==='execution_failed'&&!str_contains(json_encode($failedReport),'SECRET_'),'Erro do provedor vazou informações.');
$pdo->exec('UPDATE core_agents SET max_cost_cents=0 WHERE id='.$auditorId);
foundationReject(fn()=>$online->run($super,'openai'),'Orçamento zero foi ignorado.');
$pdo->exec('UPDATE core_agents SET max_cost_cents=5 WHERE id='.$auditorId);
foundationCheck($http('/app/actions/agents/control.php',$admin,['_csrf'=>str_repeat('a',64),'operation'=>'run_auditor','mode'=>'local'])[0]===403,'ADMIN contornou executor via POST.');
foundationCheck($http('/app/actions/agents/control.php',$super,['operation'=>'run_auditor','mode'=>'local'])[0]===419,'Executor aceitou POST sem CSRF.');
[$status,$body]=$http('/app/actions/agents/control.php',$super,['_csrf'=>str_repeat('a',64),'operation'=>'run_auditor','mode'=>'local']);
foundationCheck($status===302,'Executor local falhou via HTTP.');
$pdo->exec('UPDATE core_agents SET max_tool_calls=0 WHERE id='.$auditorId);
foundationReject(fn()=>$auditor->run($super,'local'),'Limite zero de ferramentas foi ignorado.');
$pdo->exec('UPDATE core_agents SET max_tool_calls=1 WHERE id='.$auditorId);
$pdo->exec('RENAME TABLE core_agent_audit_events TO fixture_auditor_audit_unavailable');
$runsBefore=(int)$pdo->query('SELECT COUNT(*) FROM core_agent_runs')->fetchColumn();
try { $auditor->run($super,'local'); throw new RuntimeException('Execução admitida sem auditoria.'); }
catch (PDOException $e) { foundationCheck((int)$pdo->query('SELECT COUNT(*) FROM core_agent_runs')->fetchColumn()===$runsBefore,'Admissão sem auditoria persistiu.'); }
finally { $pdo->exec('RENAME TABLE fixture_auditor_audit_unavailable TO core_agent_audit_events'); }
while ((int)$pdo->query('SELECT COUNT(*) FROM core_agent_runs WHERE created_at>=UTC_DATE()')->fetchColumn()<20) {
    $pdo->prepare("INSERT INTO core_agent_runs(agent_id,requested_by_user_id,correlation_id,status,created_at,finished_at) VALUES(?,?,?,'succeeded',UTC_TIMESTAMP(),UTC_TIMESTAMP())")->execute([$auditorId,$super,bin2hex(random_bytes(16))]);
}
foundationReject(fn()=>$auditor->run($super,'local'),'Limite diário foi ignorado.');
$service->pauseAll($super);
