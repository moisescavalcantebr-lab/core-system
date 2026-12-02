<?php
declare(strict_types=1);

/** Small, read-only feed. Raw log messages and agent details never reach the dashboard. */
function dashboardRecentActivity(PDO $pdo): array
{
    $projects=$pdo->query("SELECT 'project' AS source,l.id,l.action,l.created_at,p.name AS subject,p.id AS target_id,l.message AS historical_message
         FROM project_logs l LEFT JOIN projects p ON p.id=l.project_id
         WHERE l.action IN ('created_installed','plan_changed','upgrade_approved','force_deleted','project_deleted')
         ORDER BY l.created_at DESC,l.id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    $agents=$pdo->query("SELECT 'agent' AS source,e.id,e.action,e.created_at,a.name AS subject,e.run_id AS target_id
         FROM core_agent_audit_events e LEFT JOIN core_agents a ON a.id=e.agent_id
         WHERE e.action IN ('run.succeeded','run.failed','run.cancelled')
         ORDER BY e.created_at DESC,e.id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    // These tables can use different collations. Merge only the ten bounded rows in PHP.
    $rows=array_merge($projects,$agents);
    usort($rows,static fn(array $a,array $b):int=>strcmp($b['created_at'],$a['created_at'])?:strcmp($a['source'],$b['source'])?:((int)$b['id']<=>(int)$a['id']));
    $rows=array_slice($rows,0,5);
    $labels=[
        'created_installed'=>'Projeto criado','plan_changed'=>'Plano alterado',
        'upgrade_approved'=>'Upgrade aprovado','force_deleted'=>'Projeto excluído',
        'project_deleted'=>'Projeto excluído','run.succeeded'=>'Auditoria concluída',
        'run.failed'=>'Auditoria interrompida ou falhou','run.cancelled'=>'Execução cancelada',
    ];
    foreach($rows as&$row){
        $row['label']=$labels[$row['action']];
        if(empty($row['subject'])&&in_array($row['action'],['force_deleted','project_deleted'],true)){
            // Recover only a validated slug from known deletion formats, never the full message.
            foreach(['/^Limpeza local autorizada: projeto de teste ([a-z0-9-]{3,60});/D','/\| Slug: ([a-z0-9-]{3,60}) \|/D','/^Projeto removido: ([a-z0-9-]{3,60})$/D']as$pattern){
                if(preg_match($pattern,$row['historical_message']??'',$match)){$row['subject']=$match[1];break;}
            }
        }
        unset($row['historical_message']);
        $row['subject']=$row['subject']?:($row['source']==='agent'?'Central de Agentes':'Histórico de projetos');
        $when=(new DateTimeImmutable($row['created_at'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Sao_Paulo'));
        $row['occurred_iso']=$when->format(DATE_ATOM);
        $row['occurred_label']=$when->format('d/m H:i');
        $row['occurred_title']=$when->format('d/m/Y H:i').' (horário de Brasília)';
        $row['url']=$row['source']==='agent'
            ?'/web/admin/agents/index.php?tab=runs'
            :(!empty($row['target_id'])?'/web/admin/projects/view.php?id='.(int)$row['target_id']:'/web/admin/logs/index.php');
        $row['warning']=in_array($row['action'],['run.failed','run.cancelled'],true);
    }
    unset($row);
    return $rows;
}
