<?php
declare(strict_types=1);
$auditorProfile=null;
foreach ($data['agents'] as $candidate) if (($candidate['profile_key']??null)===CoreAuditorService::PROFILE) $auditorProfile=$candidate;
$reportId=filter_var($_GET['report']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
$report=$auditorReady && $reportId ? $auditorService->report($actor,$reportId) : null;
$paused=(int)($data['settings']['paused']??1)===1;
?>
<section class="c-card">
    <span class="agents-kicker">Primeiro agente · Somente análise</span>
    <h2>Auditor do Core</h2>
    <p>Primeira tarefa: revisar credenciais e isolamento e propor correções por etapas. Nenhuma correção é aplicada pelo Auditor.</p>
    <p class="agents-muted">O diagnóstico local usa verificações fixas. Na análise com IA, somente esses indicadores, caminhos e números de linha são enviados à OpenAI. Conteúdos de arquivos, credenciais, logs e dados pessoais não são enviados. A IA não recebe ferramentas ou acesso direto ao servidor.</p>
    <?php if (!$auditorReady): ?><p>Atualização do banco pendente. Solicite ao administrador a atualização da Central.</p>
    <?php elseif (!$auditorProfile): ?>
        <p>O perfil ainda não foi cadastrado.</p>
        <?php if ($canManage): ?><form method="post" action="/app/actions/agents/control.php"><?= csrf_field() ?><input type="hidden" name="operation" value="register_auditor"><button class="c-btn-primary">Cadastrar Auditor do Core</button></form><?php endif; ?>
    <?php else: ?>
        <div class="agents-permissions">
            <div><span>Provedor</span><strong>OpenAI · <?= agentEscape(OpenAIReportClient::MODEL) ?></strong></div>
            <div><span>Conexão no servidor</span><strong><?= $auditorService->configured()?'Chave configurada; conexão ainda depende do provedor':'Chave ainda não configurada' ?></strong></div>
            <div><span>Limites do executor</span><strong>1 análise por vez · até 60 segundos · 20 por dia (UTC)</strong></div>
            <div><span>Reserva por análise com IA</span><strong>US$ 0,05 · diagnóstico local gratuito</strong></div>
        </div>
        <?php if (!$auditorService->configured()): ?><p class="agents-muted">O administrador precisa configurar a variável <code>CORE_AGENTS_OPENAI_API_KEY</code> no ambiente do PHP. Não cole a chave no chat ou no cadastro. O diagnóstico local já pode ser utilizado.</p><?php endif; ?>
        <?php if ($canManage): ?>
            <?php if ($paused || $auditorProfile['status']==='paused'): ?><form method="post" action="/app/actions/agents/control.php"><?= csrf_field() ?><input type="hidden" name="operation" value="enable_auditor"><button class="c-btn-secondary">Liberar auditorias manuais</button></form>
            <?php elseif ($auditorProfile['status']==='archived'): ?><p>O perfil está arquivado. Edite o cadastro para disponibilizá-lo novamente.</p>
            <?php else: ?><div class="agents-run-actions">
                <form method="post" action="/app/actions/agents/control.php"><?= csrf_field() ?><input type="hidden" name="operation" value="run_auditor"><input type="hidden" name="mode" value="local"><button class="c-btn-secondary">Gerar diagnóstico local</button></form>
                <form method="post" action="/app/actions/agents/control.php" onsubmit="return confirm('Enviar os indicadores filtrados à OpenAI para esta análise?');"><?= csrf_field() ?><input type="hidden" name="operation" value="run_auditor"><input type="hidden" name="mode" value="openai"><button class="c-btn-primary" <?= $auditorService->configured()?'':'disabled' ?>>Analisar com OpenAI</button></form>
            </div><?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php if ($reportId && !$report): ?><section class="c-card"><p>Relatório indisponível ou inexistente.</p></section><?php endif; ?>
<?php if ($report): $evidence=json_decode($report['evidence_json'],true)?:[]; ?>
<section class="c-card">
    <h2>Relatório #<?= (int)$report['id'] ?></h2>
    <p><?= agentEscape(AgentControlService::RUN_STATUSES[$report['status']]) ?> · <?= $report['mode']==='openai'?'Análise com OpenAI':'Diagnóstico local, sem IA' ?> · <?= agentEscape($report['created_at']) ?> UTC</p>
    <p class="agents-muted">Correlação: <?= agentEscape($report['correlation_id']) ?> · Chamadas: <?= (int)$report['tool_calls'] ?> · Reserva conservadora: US$ <?= number_format((int)$report['cost_cents']/100,2,'.','') ?></p>
    <?php if ($report['error_code']): ?><p>A análise não foi concluída. Motivo registrado: <code><?= agentEscape($report['error_code']) ?></code>. Consulte os indicadores coletados abaixo. Uma chamada interrompida pode gerar cobrança no provedor.</p><?php endif; ?>
    <h3>Evidências do diagnóstico local</h3>
    <?php foreach ($evidence['findings']??[] as $finding): ?><article class="agents-finding">
        <strong><?= agentEscape($finding['severity']) ?> · <?= agentEscape($finding['title']) ?></strong>
        <p class="agents-muted"><?= agentEscape($finding['certainty']) ?> · <?= agentEscape($finding['path']) ?><?= isset($finding['line'])?':'.(int)$finding['line']:'' ?></p>
        <p><?= agentEscape($finding['recommendation']) ?></p>
    </article><?php endforeach; ?>
    <?php foreach ($evidence['limitations']??[] as $limitation): ?><p class="agents-muted"><?= agentEscape($limitation) ?></p><?php endforeach; ?>
    <?php if ($report['analysis_text']!==''): ?><h3>Parecer da IA · Requer revisão humana</h3><div class="agents-analysis"><?= agentEscape($report['analysis_text']) ?></div><p class="agents-muted">Tokens de entrada: <?= (int)$report['input_tokens'] ?> · Tokens de saída: <?= (int)$report['output_tokens'] ?></p><?php endif; ?>
</section>
<?php endif; ?>
