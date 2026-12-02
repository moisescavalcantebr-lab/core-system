<?php
declare(strict_types=1);
require_once __DIR__ . '/AgentPolicy.php';

final class AgentControlService
{
    public const STATUSES = ['draft' => 'Rascunho', 'paused' => 'Pausado', 'archived' => 'Arquivado'];
    public const RUN_STATUSES = ['queued'=>'Na fila','running'=>'Em execução','cancel_requested'=>'Cancelamento solicitado','cancelled'=>'Cancelada','succeeded'=>'Concluída','failed'=>'Falhou'];
    public const ACTIONS = ['agent.created'=>'Agente cadastrado','agent.updated'=>'Agente atualizado','central.paused'=>'Pausa geral solicitada','run.cancelled'=>'Execução cancelada','run.cancel_requested'=>'Cancelamento solicitado','auditor.registered'=>'Auditor do Core cadastrado','auditor.enabled'=>'Auditorias manuais liberadas','run.started'=>'Auditoria iniciada','run.succeeded'=>'Auditoria concluída','run.failed'=>'Auditoria interrompida ou falhou'];
    public function __construct(private PDO $pdo) {}

    public function ready(): bool
    {
        try {
            foreach (['core_agent_settings','core_agents','core_agent_runs','core_agent_audit_events'] as $table) $this->pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
            $stmt = $this->pdo->prepare('SELECT 1 FROM core_schema_versions WHERE version=?'); $stmt->execute(['003_agents_foundation']);
            return (bool)$stmt->fetchColumn();
        } catch (PDOException $e) { return false; }
    }

    public function overview(int $actor): array
    {
        AgentPolicy::actor($this->pdo, $actor);
        return [
            'settings' => $this->pdo->query('SELECT paused,revision FROM core_agent_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC),
            'agents' => $this->pdo->query('SELECT * FROM core_agents ORDER BY updated_at DESC,id DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC),
            'runs' => $this->pdo->query('SELECT r.*,a.name AS agent_name FROM core_agent_runs r JOIN core_agents a ON a.id=r.agent_id ORDER BY r.id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC),
            'events' => $this->pdo->query('SELECT e.*,a.name AS agent_name FROM core_agent_audit_events e LEFT JOIN core_agents a ON a.id=e.agent_id ORDER BY e.id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC),
            'counts' => $this->pdo->query("SELECT (SELECT COUNT(*) FROM core_agents WHERE status<>'archived') AS agents,(SELECT COUNT(*) FROM core_agent_runs) AS runs,(SELECT COUNT(*) FROM core_agent_audit_events) AS events")->fetch(PDO::FETCH_ASSOC),
        ];
    }

    private static function text(array $input, string $key, int $limit, bool $required = false): string
    {
        $value = $input[$key] ?? '';
        if (!is_string($value) || strlen($value) > $limit || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)) throw new InvalidArgumentException('Campo inválido: ' . $key);
        $value = trim($value);
        if ($required && $value === '') throw new InvalidArgumentException('Informe o nome do agente.');
        return $value;
    }

    private static function number(array $input, string $key, int $min, int $max): int
    {
        $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min,'max_range'=>$max]]);
        if ($value === false) throw new InvalidArgumentException('Limite inválido: ' . $key);
        return $value;
    }

    private function transaction(int $actor, Closure $operation): mixed
    {
        $this->pdo->beginTransaction();
        try {
            AgentPolicy::actor($this->pdo, $actor, true);
            // All controls serialize on one row, including pause and future queue admission.
            if (!$this->pdo->query('SELECT id FROM core_agent_settings WHERE id=1 FOR UPDATE')->fetchColumn()) throw new RuntimeException('Central indisponível.');
            $result = $operation();
            $this->pdo->commit(); return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    private function audit(int $actor, string $action, ?int $agent = null, ?int $run = null, array $details = []): void
    {
        if (!isset(self::ACTIONS[$action])) throw new LogicException('Evento inválido.');
        $stmt = $this->pdo->prepare('INSERT INTO core_agent_audit_events(agent_id,run_id,actor_user_id,action,correlation_id,details_json,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())');
        $stmt->execute([$agent,$run,$actor,$action,bin2hex(random_bytes(16)),json_encode($details, JSON_THROW_ON_ERROR)]);
    }

    public function save(int $actor, array $input): int
    {
        AgentPolicy::actor($this->pdo, $actor, true);
        foreach (['command','task','prompt','instructions','tools','capabilities','file_access','database_access','network_access'] as $field) {
            if (isset($input[$field]) && $input[$field] !== '' && $input[$field] !== []) throw new InvalidArgumentException('Ferramentas e tarefas ainda não estão habilitadas.');
        }
        $id = self::number($input, 'id', 0, PHP_INT_MAX);
        $name = self::text($input, 'name', 120, true);
        $description = self::text($input, 'description', 2000);
        $provider = self::text($input, 'provider', 64);
        if ($provider !== '' && !preg_match('/^[a-zA-Z0-9_-]+$/D', $provider)) throw new InvalidArgumentException('Identificação do provedor inválida.');
        $model = self::text($input, 'model', 120);
        $status = self::text($input, 'status', 20);
        if (!isset(self::STATUSES[$status])) throw new InvalidArgumentException('Status inválido.');
        $seconds = self::number($input, 'max_seconds', 5, 3600);
        $calls = self::number($input, 'max_tool_calls', 0, 100);
        $budget = self::text($input, 'max_cost_usd', 10);
        if (!preg_match('/^[0-9]{1,4}(?:[.,][0-9]{1,2})?$/D', $budget)) throw new InvalidArgumentException('Orçamento inválido.');
        [$whole,$fraction] = array_pad(explode('.', str_replace(',', '.', $budget)), 2, '');
        $cost = (int)$whole * 100 + (int)str_pad($fraction, 2, '0');
        if ($cost > 100000) throw new InvalidArgumentException('O orçamento máximo permitido é US$ 1.000.');
        $revision = self::number($input, 'revision', $id ? 1 : 0, PHP_INT_MAX);
        return $this->transaction($actor, function () use ($actor,$id,$name,$description,$provider,$model,$status,$seconds,$calls,$cost,$revision): int {
            if ($id) {
                $stmt = $this->pdo->prepare('SELECT revision,status FROM core_agents WHERE id=? FOR UPDATE'); $stmt->execute([$id]); $current = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$current) throw new OutOfBoundsException('Agente não encontrado.');
                if ((int)$current['revision'] !== $revision) throw new DomainException('O cadastro mudou em outra janela. Atualize a página.', 409);
                $stmt = $this->pdo->prepare('UPDATE core_agents SET name=?,description=?,provider=?,model=?,status=?,max_seconds=?,max_tool_calls=?,max_cost_cents=?,revision=revision+1,updated_at=UTC_TIMESTAMP() WHERE id=?');
                $stmt->execute([$name,$description,$provider,$model,$status,$seconds,$calls,$cost,$id]);
                $this->audit($actor, 'agent.updated', $id, null, ['revision'=>$revision+1,'status'=>$status]);
                return $id;
            }
            $stmt = $this->pdo->prepare("INSERT INTO core_agents(name,description,provider,model,status,scope,capabilities_json,max_seconds,max_tool_calls,max_cost_cents,created_by_user_id,created_at,updated_at) VALUES(?,?,?,?,?,'core','[]',?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())");
            $stmt->execute([$name,$description,$provider,$model,$status,$seconds,$calls,$cost,$actor]);
            $created = (int)$this->pdo->lastInsertId();
            $this->audit($actor, 'agent.created', $created, null, ['revision'=>1,'status'=>$status]);
            return $created;
        });
    }

    public function pauseAll(int $actor): void
    {
        $this->transaction($actor, function () use ($actor): void {
            $this->pdo->exec('UPDATE core_agent_settings SET paused=1,revision=revision+1,updated_at=UTC_TIMESTAMP() WHERE id=1');
            $this->pdo->exec("UPDATE core_agents SET status='paused',revision=revision+1,updated_at=UTC_TIMESTAMP() WHERE status='draft'");
            $stmt = $this->pdo->query("SELECT id,agent_id,status FROM core_agent_runs WHERE status IN ('queued','running') FOR UPDATE");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $run) $this->cancelLocked($actor, $run);
            $this->audit($actor, 'central.paused');
        });
    }

    private function cancelLocked(int $actor, array $run): void
    {
        $queued = $run['status'] === 'queued';
        $status = $queued ? 'cancelled' : 'cancel_requested';
        $stmt = $this->pdo->prepare('UPDATE core_agent_runs SET status=?,revision=revision+1,finished_at=' . ($queued ? 'UTC_TIMESTAMP()' : 'NULL') . ' WHERE id=?');
        $stmt->execute([$status,$run['id']]);
        $this->audit($actor, 'run.' . $status, (int)$run['agent_id'], (int)$run['id']);
    }

    public function cancelRun(int $actor, int $id): void
    {
        if ($id < 1) throw new InvalidArgumentException('Execução inválida.');
        $this->transaction($actor, function () use ($actor,$id): void {
            $stmt = $this->pdo->prepare('SELECT id,agent_id,status FROM core_agent_runs WHERE id=? FOR UPDATE'); $stmt->execute([$id]); $run = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$run) throw new OutOfBoundsException('Execução não encontrada.');
            if (in_array($run['status'], ['queued','running'], true)) $this->cancelLocked($actor, $run);
        });
    }
}
