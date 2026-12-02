<?php
declare(strict_types=1);

final class AgentPolicy
{
    public static function actor(PDO $pdo, int $id, bool $manage = false): array
    {
        $stmt = $pdo->prepare('SELECT id, role, status FROM core_users WHERE id=? LIMIT 1' . ($manage && $pdo->inTransaction() ? ' FOR UPDATE' : ''));
        $stmt->execute([$id]); $actor = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$actor || (int)$actor['status'] !== 1 || !in_array($actor['role'], $manage ? ['SUPER_ADMIN'] : ['ADMIN', 'SUPER_ADMIN'], true)) {
            throw new DomainException('Você não tem permissão para esta operação.', 403);
        }
        return $actor;
    }

    public static function assertExecutionAllowed(): never
    {
        // No providers, tools, commands or task execution are installed in this foundation.
        throw new DomainException('A execução de agentes ainda não está habilitada.', 403);
    }
}
