<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/app/bootstrap/bootstrap.php';
require_once APP_PATH . '/helpers/auth.php';
requireAdmin();
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
$agentService = new AgentControlService($pdo);
$actor = (int)$_SESSION['core_user']['id'];
$canManage = AgentPolicy::actor($pdo, $actor)['role'] === 'SUPER_ADMIN';
$ready = $agentService->ready();
$tab = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : 'overview';
$tabs = ['overview'=>'Visão geral','auditor'=>'Auditor do Core','agents'=>'Agentes','runs'=>'Execuções','audit'=>'Histórico'];
if (!isset($tabs[$tab])) $tab = 'overview';
$data = $ready ? $agentService->overview($actor) : ['agents'=>[],'runs'=>[],'events'=>[],'counts'=>['agents'=>0,'runs'=>0,'events'=>0]];
$auditorService = new CoreAuditorService($pdo,ROOT_PATH,$config);
$auditorReady = $ready && $auditorService->ready();
$editId = filter_var($_GET['edit'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
$editing = null;
foreach ($data['agents'] as $row) if ((int)$row['id'] === $editId) $editing = $row;
if ($editId && !$editing) { http_response_code(404); exit('Agente não encontrado nesta listagem.'); }
$agent = $editing ?? ['id'=>0,'revision'=>0,'name'=>'','description'=>'','provider'=>'','model'=>'','status'=>'draft','max_seconds'=>60,'max_tool_calls'=>0,'max_cost_cents'=>0];
function agentEscape(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
$title = 'Central de Agentes';
$agentsPage = true;
ob_start();
?>
<div class="c-page agents-page">
    <div class="c-page-header">
        <div><h1>Central de Agentes</h1><p class="c-page-subtitle">Organize os agentes, acompanhe os controles e preserve o histórico.</p></div>
        <span class="c-badge c-badge--warning"><?= !$auditorReady || (int)($data['settings']['paused']??1)===1?'Central pausada':'Auditorias manuais liberadas' ?></span>
    </div>
    <nav class="agents-tabs" aria-label="Central de Agentes">
        <?php foreach ($tabs as $key=>$label): ?><a href="?tab=<?= $key ?>" class="<?= $tab===$key?'is-active':'' ?>" <?= $tab===$key?'aria-current="page"':'' ?>><?= $label ?></a><?php endforeach; ?>
    </nav>
    <?php if (!$ready): ?>
        <section class="c-card agents-notice"><h2>Preparação pendente</h2><p>A estrutura da Central precisa ser preparada pelo administrador antes do primeiro cadastro.</p><p>Nenhuma tarefa ou ferramenta está habilitada.</p></section>
    <?php else: ?>
        <?php if ($tab==='overview'): ?>
            <section class="agents-intro c-card"><div><span class="agents-kicker">Fundação da Central</span><h2>Primeiro a estrutura.<br>Depois, as tarefas úteis.</h2><p>Cadastre os papéis que deseja organizar. Criar um agente não inicia tarefas, não conecta um provedor e não concede acesso aos dados do Core.</p><a class="c-btn-primary" href="?tab=agents"><?= $canManage?'Organizar agentes':'Consultar agentes' ?></a></div><div class="agents-shield" aria-hidden="true"><svg viewBox="0 0 100 110" fill="none"><path d="M50 5 90 20v30c0 25-18 43-40 55C28 93 10 75 10 50V20L50 5Z" stroke="currentColor" stroke-width="3"/><path d="m30 54 14 14 28-32" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Controle antes de autonomia</span></div></section>
            <section class="agents-metrics" aria-label="Resumo">
                <?php foreach (['agents'=>'Agentes cadastrados','runs'=>'Execuções registradas','events'=>'Eventos no histórico'] as $key=>$label): ?><div class="c-card"><strong><?= (int)$data['counts'][$key] ?></strong><span><?= $label ?></span></div><?php endforeach; ?>
            </section>
            <section class="c-card"><h2>Permissões atuais</h2><div class="agents-permissions"><?php foreach (['Arquivos'=>'Indicadores predefinidos','Banco de dados'=>'Sem consultas livres','Rede externa'=>'Somente OpenAI, se configurada','Ferramentas'=>'Diagnóstico de credenciais e isolamento'] as $label=>$value): ?><div><span><?= $label ?></span><strong><?= $value ?></strong></div><?php endforeach; ?></div><p class="agents-muted">SUPER_ADMIN inicia auditorias e gerencia controles. ADMIN consulta. O Auditor recebe indicadores filtrados. Outros cadastros continuam sem execução habilitada.</p><a href="?tab=auditor">Abrir Auditor do Core</a></section>
            <?php if ($canManage): ?><section class="c-card agents-emergency"><div><h2>Pausa geral</h2><p>Pausa os cadastros, cancela itens na fila e solicita o cancelamento de execuções em andamento.</p></div><form method="post" action="/app/actions/agents/control.php" onsubmit="return confirm('Aplicar a pausa geral da Central?');"><?= csrf_field() ?><input type="hidden" name="operation" value="pause_all"><button class="c-btn-danger" type="submit">Pausar todos</button></form></section><?php endif; ?>
        <?php elseif ($tab==='auditor'): ?>
            <?php require APP_PATH . '/views/agents/auditor.php'; ?>
        <?php elseif ($tab==='agents'): ?>
            <div class="agents-workspace">
                <section class="c-card"><div class="agents-section-heading"><h2>Agentes</h2><?php if ($canManage): ?><a class="c-btn-secondary" href="?tab=agents">Novo cadastro</a><?php endif; ?></div>
                    <?php if (!$data['agents']): ?><div class="agents-empty"><h3>Nenhum agente cadastrado</h3><p>Comece pelos papéis que deseja organizar. As tarefas podem ser decididas depois.</p></div><?php endif; ?>
                    <?php foreach ($data['agents'] as $row): ?><article class="agents-profile"><div><h3><?= agentEscape($row['name']) ?></h3><p><?= agentEscape($row['description'] ?: 'Finalidade a definir.') ?></p><span class="c-badge c-badge--neutral"><?= AgentControlService::STATUSES[$row['status']] ?></span></div><?php if ($canManage): ?><a class="c-btn-secondary" href="?tab=agents&amp;edit=<?= (int)$row['id'] ?>">Editar</a><?php endif; ?></article><?php endforeach; ?>
                </section>
                <?php if ($canManage): ?><section class="c-card"><h2><?= $editing?'Editar agente':'Cadastrar agente' ?></h2><p class="agents-muted">Um cadastro de configuração, sem tarefas ou ferramentas habilitadas.</p><form method="post" action="/app/actions/agents/control.php" class="agents-form">
                    <?= csrf_field() ?><input type="hidden" name="operation" value="save"><input type="hidden" name="id" value="<?= (int)$agent['id'] ?>"><input type="hidden" name="revision" value="<?= (int)$agent['revision'] ?>">
                    <label>Nome<input class="c-input" name="name" maxlength="120" required value="<?= agentEscape($agent['name']) ?>" autocomplete="off"></label>
                    <label>Finalidade<textarea class="c-input" name="description" rows="3" maxlength="2000" placeholder="Descreva o papel; as tarefas serão definidas depois."><?= agentEscape($agent['description']) ?></textarea></label>
                    <div class="agents-form-row"><label>Provedor <small>Opcional</small><input class="c-input" name="provider" maxlength="64" pattern="[a-zA-Z0-9_-]*" placeholder="A definir" value="<?= agentEscape($agent['provider']) ?>"></label><label>Modelo <small>Opcional</small><input class="c-input" name="model" maxlength="120" placeholder="A definir" value="<?= agentEscape($agent['model']) ?>"></label></div>
                    <label>Status<select class="c-input" name="status"><?php foreach (AgentControlService::STATUSES as $key=>$label): ?><option value="<?= $key ?>" <?= $agent['status']===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label>
                    <fieldset><legend>Limites para futuras execuções</legend><div class="agents-form-row"><label>Duração máxima (segundos)<input class="c-input" type="number" name="max_seconds" min="5" max="3600" required value="<?= (int)$agent['max_seconds'] ?>"></label><label>Chamadas de ferramentas<input class="c-input" type="number" name="max_tool_calls" min="0" max="100" required value="<?= (int)$agent['max_tool_calls'] ?>"></label></div><label>Orçamento máximo (US$)<input class="c-input" type="number" name="max_cost_usd" min="0" max="1000" step="0.01" required value="<?= number_format((int)$agent['max_cost_cents']/100,2,'.','') ?>"></label><small>Zero mantém gastos e chamadas bloqueados. Estes limites não habilitam execução.</small></fieldset>
                    <button type="submit" class="c-btn-primary">Salvar cadastro</button>
                </form></section><?php endif; ?>
            </div>
        <?php elseif ($tab==='runs'): ?>
            <section class="c-card"><h2>Execuções</h2><p class="agents-muted">Auditorias são iniciadas manualmente na aba Auditor do Core. Valores reservados podem incluir chamadas interrompidas; o faturamento efetivo é conferido no provedor.</p><?php if (!$data['runs']): ?><div class="agents-empty"><h3>Nenhuma execução registrada</h3></div><?php else: ?><div class="c-table-wrapper"><table class="c-table"><thead><tr><th>Agente</th><th>Status</th><th>Data (UTC)</th><th>Controle e relatório</th></tr></thead><tbody><?php foreach ($data['runs'] as $run): ?><tr><td><?= agentEscape($run['agent_name']) ?></td><td><?= AgentControlService::RUN_STATUSES[$run['status']] ?></td><td><?= agentEscape($run['created_at']) ?></td><td><a href="?tab=auditor&amp;report=<?= (int)$run['id'] ?>">Consultar relatório</a><?php if ($canManage && in_array($run['status'],['queued','running'],true)): ?><form method="post" action="/app/actions/agents/control.php"><?= csrf_field() ?><input type="hidden" name="operation" value="cancel_run"><input type="hidden" name="id" value="<?= (int)$run['id'] ?>"><button class="c-btn-secondary" type="submit">Cancelar</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
        <?php else: ?>
            <section class="c-card"><h2>Histórico da Central</h2><p class="agents-muted">Cadastros e controles ficam associados ao usuário responsável.</p><?php if (!$data['events']): ?><div class="agents-empty"><h3>Nenhum evento registrado</h3><p>As primeiras alterações aparecerão aqui.</p></div><?php else: ?><div class="c-table-wrapper"><table class="c-table"><thead><tr><th>Evento</th><th>Agente</th><th>Usuário</th><th>Data (UTC)</th></tr></thead><tbody><?php foreach ($data['events'] as $event): ?><tr><td><?= agentEscape(AgentControlService::ACTIONS[$event['action']] ?? $event['action']) ?><small class="agents-correlation"><?= agentEscape($event['correlation_id']) ?></small></td><td><?= agentEscape($event['agent_name'] ?? 'Central') ?></td><td>#<?= (int)$event['actor_user_id'] ?></td><td><?= agentEscape($event['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require APP_PATH . '/views/layout_admin.php';
