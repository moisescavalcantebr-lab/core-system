<?php
declare(strict_types=1);

final class CoreAuditorService
{
    public const PROFILE = 'core_auditor_v1';
    public function __construct(private PDO $pdo, private string $root, private array $config, private ?OpenAIReportClient $client = null) {}

    public function ready(): bool
    {
        try {
            $this->pdo->query('SELECT profile_key FROM core_agents LIMIT 0');
            $this->pdo->query('SELECT run_id FROM core_agent_run_reports LIMIT 0');
            return (bool)$this->pdo->query("SELECT 1 FROM core_schema_versions WHERE version='004_core_auditor'")->fetchColumn();
        } catch (PDOException $e) { return false; }
    }

    public function configured(): bool { return ($this->client ?? OpenAIReportClient::fromEnvironment())->configured(); }

    private function transaction(int $actor, Closure $operation): mixed
    {
        $this->pdo->beginTransaction();
        try {
            AgentPolicy::actor($this->pdo,$actor,true);
            $settings=$this->pdo->query('SELECT paused FROM core_agent_settings WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
            if (!$settings) throw new RuntimeException('Central indisponível.');
            $result=$operation($settings);
            $this->pdo->commit(); return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    private function event(int $actor, string $action, int $agent, ?int $run, string $correlation, array $details=[]): void
    {
        $stmt=$this->pdo->prepare('INSERT INTO core_agent_audit_events(agent_id,run_id,actor_user_id,action,correlation_id,details_json,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())');
        $stmt->execute([$agent,$run,$actor,$action,$correlation,json_encode($details,JSON_THROW_ON_ERROR)]);
    }

    public function register(int $actor): int
    {
        return $this->transaction($actor,function()use($actor):int{
            $stmt=$this->pdo->prepare('SELECT id FROM core_agents WHERE profile_key=?');$stmt->execute([self::PROFILE]);
            if ($id=$stmt->fetchColumn()) return (int)$id;
            $stmt=$this->pdo->prepare("INSERT INTO core_agents(name,description,provider,model,status,scope,capabilities_json,max_seconds,max_tool_calls,max_cost_cents,revision,created_by_user_id,created_at,updated_at,profile_key) VALUES(?,?,?,?,'draft','core','[]',60,1,5,1,?,UTC_TIMESTAMP(),UTC_TIMESTAMP(),?)");
            $stmt->execute(['Auditor do Core','Auditoria manual de credenciais e isolamento. Recebe apenas indicadores filtrados; não altera arquivos ou dados da aplicação.','openai',OpenAIReportClient::MODEL,$actor,self::PROFILE]);
            $id=(int)$this->pdo->lastInsertId();
            $this->event($actor,'auditor.registered',$id,null,bin2hex(random_bytes(16)));
            return $id;
        });
    }

    public function enable(int $actor): void
    {
        $this->transaction($actor,function()use($actor):void{
            $stmt=$this->pdo->prepare('SELECT id,status FROM core_agents WHERE profile_key=? FOR UPDATE');$stmt->execute([self::PROFILE]);$agent=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!$agent || $agent['status']==='archived') throw new DomainException('Cadastre o Auditor e retire-o do arquivo antes de liberar as auditorias.');
            $this->pdo->exec('UPDATE core_agent_settings SET paused=0,revision=revision+1,updated_at=UTC_TIMESTAMP() WHERE id=1');
            $this->pdo->prepare("UPDATE core_agents SET status='draft',revision=revision+1,updated_at=UTC_TIMESTAMP() WHERE id=?")->execute([$agent['id']]);
            $this->event($actor,'auditor.enabled',(int)$agent['id'],null,bin2hex(random_bytes(16)));
        });
    }

    public function report(int $actor, int $run): ?array
    {
        AgentPolicy::actor($this->pdo,$actor);
        $stmt=$this->pdo->prepare('SELECT r.*,p.mode,p.evidence_json,p.analysis_text,p.input_tokens,p.output_tokens,p.error_code FROM core_agent_runs r JOIN core_agent_run_reports p ON p.run_id=r.id JOIN core_agents a ON a.id=r.agent_id WHERE r.id=? AND a.profile_key=?');
        $stmt->execute([$run,self::PROFILE]);return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function run(int $actor, string $mode): int
    {
        AgentPolicy::actor($this->pdo,$actor,true);
        if (!in_array($mode,['local','openai'],true)) throw new InvalidArgumentException('Tipo de análise inválido.');
        $client=$this->client ?? OpenAIReportClient::fromEnvironment();
        if ($mode==='openai' && !$client->configured()) throw new DomainException('Configure CORE_AGENTS_OPENAI_API_KEY no servidor. Não informe a chave no chat ou no cadastro.');
        $correlation=bin2hex(random_bytes(16));
        [$id,$agent,$seconds,$revision]=$this->transaction($actor,function(array $settings)use($actor,$mode,$correlation):array{
            if ((int)$settings['paused']!==0) throw new DomainException('A Central está pausada. Libere as auditorias manuais antes de iniciar.');
            $stmt=$this->pdo->prepare('SELECT * FROM core_agents WHERE profile_key=? FOR UPDATE');$stmt->execute([self::PROFILE]);$agent=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!$agent || $agent['status']!=='draft') throw new DomainException('Auditor pausado ou indisponível.');
            if ((int)$agent['max_tool_calls']<1) throw new DomainException('O limite de chamadas do Auditor está bloqueado.');
            if ($mode==='openai' && ($agent['provider']!=='openai' || $agent['model']!==OpenAIReportClient::MODEL || (int)$agent['max_cost_cents']<OpenAIReportClient::RESERVATION_CENTS)) throw new DomainException('Confira o provedor, modelo e orçamento do Auditor. A reserva mínima por análise é US$ 0,05.');
            // A crashed HTTP process cannot permanently retain the admission slot.
            $stale=$this->pdo->query("SELECT id,agent_id,correlation_id FROM core_agent_runs WHERE status IN ('running','cancel_requested') AND started_at<UTC_TIMESTAMP()-INTERVAL 90 SECOND FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($stale as $old) {
                $this->pdo->prepare("UPDATE core_agent_runs SET status='failed',revision=revision+1,finished_at=UTC_TIMESTAMP() WHERE id=?")->execute([$old['id']]);
                $this->pdo->prepare("UPDATE core_agent_run_reports SET error_code='execution_interrupted' WHERE run_id=?")->execute([$old['id']]);
                $this->event($actor,'run.failed',(int)$old['agent_id'],(int)$old['id'],$old['correlation_id'],['reason'=>'execution_interrupted']);
            }
            if ($this->pdo->query("SELECT id FROM core_agent_runs WHERE status IN ('queued','running','cancel_requested') LIMIT 1")->fetchColumn()) throw new DomainException('Já existe uma execução ativa. Aguarde ou solicite o cancelamento.');
            if ((int)$this->pdo->query('SELECT COUNT(*) FROM core_agent_runs WHERE created_at>=UTC_DATE()')->fetchColumn()>=20) throw new DomainException('Limite de 20 auditorias diárias atingido (UTC).');
            $stmt=$this->pdo->prepare("INSERT INTO core_agent_runs(agent_id,requested_by_user_id,correlation_id,status,cost_cents,tool_calls,created_at,started_at) VALUES(?,?,?,'running',?,1,UTC_TIMESTAMP(),UTC_TIMESTAMP())");
            $stmt->execute([$agent['id'],$actor,$correlation,$mode==='openai'?OpenAIReportClient::RESERVATION_CENTS:0]);$id=(int)$this->pdo->lastInsertId();
            $this->pdo->prepare("INSERT INTO core_agent_run_reports(run_id,mode,evidence_json,analysis_text) VALUES(?,?,'{}','')")->execute([$id,$mode]);
            $this->event($actor,'run.started',(int)$agent['id'],$id,$correlation,['mode'=>$mode,'profile_revision'=>(int)$agent['revision'],'model'=>$mode==='openai'?OpenAIReportClient::MODEL:null]);
            return [$id,(int)$agent['id'],min(60,(int)$agent['max_seconds']),(int)$agent['revision']];
        });
        $deadline=microtime(true)+$seconds;
        $checkpoint=function()use($actor,$id,$deadline,$revision):void{
            AgentPolicy::actor($this->pdo,$actor,true);
            $stmt=$this->pdo->prepare('SELECT r.status,s.paused,a.status AS agent_status,a.revision FROM core_agent_runs r JOIN core_agents a ON a.id=r.agent_id JOIN core_agent_settings s ON s.id=1 WHERE r.id=?');$stmt->execute([$id]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row || $row['status']!=='running' || (int)$row['paused']!==0 || $row['agent_status']!=='draft' || (int)$row['revision']!==$revision) throw new RuntimeException('execution_cancelled');
            if (microtime(true)>$deadline) throw new RuntimeException('execution_timeout');
        };
        $result=['text'=>'','input_tokens'=>0,'output_tokens'=>0]; $evidence=[]; $error=null;
        try {
            $checkpoint();
            $evidence=(new CoreAuditCollector($this->root,$this->config))->collect();
            $checkpoint();
            $this->pdo->prepare('UPDATE core_agent_run_reports SET evidence_json=? WHERE run_id=?')->execute([json_encode($evidence,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$id]);
            if ($mode==='openai') $result=$client->analyze($evidence,$checkpoint,max(1,(int)ceil($deadline-microtime(true))));
            $checkpoint();
        } catch (Throwable $e) {
            // Never persist provider error bodies, SQL messages, credentials or exception traces.
            $error=in_array($e->getMessage(),['execution_cancelled','execution_timeout','provider_incomplete','provider_input_limit','provider_invalid_output','provider_invalid_usage','provider_unavailable'],true)?$e->getMessage():'execution_failed';
        }
        // Completion serializes with emergency pause and cancel. Recheck authorizations before
        // publishing a report; cleanup itself must work after the requester is deactivated.
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('SELECT id FROM core_users WHERE id=? FOR UPDATE')->execute([$actor]);
            $this->pdo->query('SELECT id FROM core_agent_settings WHERE id=1 FOR UPDATE')->fetchColumn();
            $stmt=$this->pdo->prepare('SELECT status FROM core_agent_runs WHERE id=? FOR UPDATE');$stmt->execute([$id]);$status=$stmt->fetchColumn();
            try { $checkpoint(); } catch (Throwable $e) { $error=$e->getMessage()==='execution_timeout'?'execution_timeout':'execution_cancelled'; }
            $terminal=$status!=='running'||$error==='execution_cancelled'?'cancelled':($error?'failed':'succeeded');
            if ($terminal!=='succeeded') $result['text']='';
            $this->pdo->prepare('UPDATE core_agent_run_reports SET analysis_text=?,input_tokens=?,output_tokens=?,error_code=? WHERE run_id=?')->execute([$result['text'],$result['input_tokens'],$result['output_tokens'],$error,$id]);
            $this->pdo->prepare('UPDATE core_agent_runs SET status=?,revision=revision+1,finished_at=UTC_TIMESTAMP() WHERE id=?')->execute([$terminal,$id]);
            $this->event($actor,'run.'.$terminal,$agent,$id,$correlation,['mode'=>$mode,'reason'=>$error]);
            $this->pdo->commit();
        } catch (Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack(); throw $e; }
        return $id;
    }
}
