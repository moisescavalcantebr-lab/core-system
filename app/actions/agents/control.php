<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/bootstrap/bootstrap.php';
require_once APP_PATH . '/helpers/auth.php';
requireAdmin();
csrf_verify();
$service = new AgentControlService($pdo);
$actor = (int)$_SESSION['core_user']['id'];
try {
    AgentPolicy::actor($pdo, $actor, true);
    if (!$service->ready()) throw new DomainException('A Central aguarda a preparação do banco pelo administrador.');
    $operation = $_POST['operation'] ?? null;
    if (in_array($operation, ['register_auditor','enable_auditor','run_auditor'], true)) {
        $auditor = new CoreAuditorService($pdo,ROOT_PATH,$config);
        if (!$auditor->ready()) throw new DomainException('Aplique a atualização da Central antes de usar o Auditor.');
        if ($operation === 'register_auditor') {
            $id=$auditor->register($actor);
            flash('success','Auditor cadastrado. Nenhuma análise foi iniciada.');
            redirect('/web/admin/agents/index.php?tab=auditor');
        }
        if ($operation === 'enable_auditor') {
            $auditor->enable($actor);
            flash('success','Auditorias manuais liberadas. Nenhuma análise foi iniciada.');
            redirect('/web/admin/agents/index.php?tab=auditor');
        }
        $mode=$_POST['mode'] ?? null;
        if (!is_string($mode)) throw new InvalidArgumentException('Tipo de análise inválido.');
        // Release the browser session lock so pause/cancel works in another tab.
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        $id=$auditor->run($actor,$mode);
        redirect('/web/admin/agents/index.php?tab=auditor&report='.$id);
    } elseif ($operation === 'save') {
        $id = $service->save($actor, $_POST);
        flash('success', 'Cadastro salvo. Nenhuma tarefa foi iniciada.');
        redirect('/web/admin/agents/index.php?tab=agents&edit=' . $id);
    } elseif ($operation === 'pause_all') {
        $service->pauseAll($actor);
        flash('success', 'Pausa geral registrada. Execuções na fila foram canceladas; as que já estavam em andamento receberam uma solicitação de cancelamento.');
    } elseif ($operation === 'cancel_run') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id) throw new InvalidArgumentException('Execução inválida.');
        $service->cancelRun($actor, $id);
        flash('success', 'Controle de cancelamento aplicado. Consulte o status da execução.');
    } else {
        throw new InvalidArgumentException('Operação inválida.');
    }
} catch (DomainException $e) {
    if ($e->getCode() === 403) { http_response_code(403); exit('Acesso restrito.'); }
    if (session_status()===PHP_SESSION_NONE && !headers_sent()) session_start();
    flash('error', $e->getMessage());
} catch (InvalidArgumentException|OutOfBoundsException $e) {
    if (session_status()===PHP_SESSION_NONE && !headers_sent()) session_start();
    flash('error', $e->getMessage());
} catch (Throwable $e) {
    if (session_status()===PHP_SESSION_NONE && !headers_sent()) session_start();
    error_log('Central de Agentes: falha ao aplicar controle.');
    flash('error', 'Não foi possível concluir a operação. Confira o histórico antes de repetir.');
}
redirect('/web/admin/agents/index.php');
