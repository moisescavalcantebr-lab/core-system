<?php
declare(strict_types=1);

final class ProjectLifecycleService
{
    public function __construct(private PDO $pdo, private ?Closure $synchronize = null) {}

    public function process(bool $pendingOnly = false): array
    {
        $condition = $pendingOnly
            ? "status='pending' AND created_at < NOW() - INTERVAL 7 DAY"
            : "billing_status='active' AND expires_at IS NOT NULL AND expires_at < CURDATE() AND status='active'";
        $ids = $this->pdo->query('SELECT id FROM projects WHERE ' . $condition . ' ORDER BY id LIMIT 100')->fetchAll(PDO::FETCH_COLUMN);
        $result = ['blocked'=>0,'synced'=>0,'failed'=>0];
        foreach ($ids as $id) {
            $this->pdo->beginTransaction();
            try {
                $stmt = $this->pdo->prepare('SELECT id FROM projects WHERE id=? AND ' . $condition . ' FOR UPDATE'); $stmt->execute([$id]);
                if ($stmt->fetchColumn()) {
                    $this->pdo->prepare("UPDATE projects SET status='blocked',billing_status='suspended' WHERE id=?")->execute([$id]);
                    $this->log((int)$id, $pendingOnly?'pending_expired':'billing_suspended', $pendingOnly?'Cadastro pendente bloqueado após sete dias.':'Projeto suspenso por expiração.');
                    $this->log((int)$id, 'project_sync_pending', 'Atualização dos metadados pendente.');
                    $result['blocked']++;
                }
                $this->pdo->commit();
            } catch (Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
        }
        $ids = $this->pdo->query("SELECT DISTINCT p.id FROM projects p JOIN project_logs l ON l.project_id=p.id AND l.action='project_sync_pending' WHERE NOT EXISTS(SELECT 1 FROM project_logs done WHERE done.project_id=p.id AND done.action='project_sync_completed' AND done.id>l.id) ORDER BY p.id LIMIT 100")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            try {
                if ($this->synchronize) ($this->synchronize)((int)$id); else ProjectInstaller::syncFromDatabase($this->pdo, (int)$id);
                $this->log((int)$id, 'project_sync_completed', 'Metadados atualizados.');
                $result['synced']++;
            } catch (Throwable $e) {
                $this->log((int)$id, 'project_sync_failed', 'Não foi possível atualizar os metadados. Uma nova tentativa será feita na próxima execução.');
                $result['failed']++;
            }
        }
        return $result;
    }

    private function log(int $id, string $action, string $message): void
    {
        $stmt = $this->pdo->prepare("INSERT INTO project_logs(project_id,action,message,level) VALUES(?,?,?,'warning')");
        $stmt->execute([$id,$action,$message]);
    }
}
