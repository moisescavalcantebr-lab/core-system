<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
try {
    require dirname(__DIR__).'/bootstrap/console.php';
    $actor=0;
    foreach ($argv as $arg) if (str_starts_with($arg,'--actor=')) $actor=filter_var(substr($arg,8),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
    $apply=in_array('--apply',$argv,true);
    $local=in_array('--local-report',$argv,true);
    if (!$apply) {
        echo "Somente verificação. --apply --actor=ID cadastra o Auditor; --local-report também gera o diagnóstico local.\n";
        echo "Nenhuma chamada à OpenAI é feita por este comando.\n"; exit;
    }
    $service=new CoreAuditorService($pdo,$consoleRoot,$config);
    AgentPolicy::actor($pdo,$actor,true);
    if (!$service->ready()) throw new RuntimeException('Aplique as migrações do Core antes de cadastrar o Auditor.');
    $id=$service->register($actor);
    echo 'Auditor do Core: #'.$id."\n";
    if ($local) {
        $wasPaused=(int)$pdo->query('SELECT paused FROM core_agent_settings WHERE id=1')->fetchColumn()===1;
        try {
            $service->enable($actor);
            $run=$service->run($actor,'local');
            echo 'Relatório local: #'.$run." (sem chamada externa)\n";
        } finally {
            if ($wasPaused) (new AgentControlService($pdo))->pauseAll($actor);
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR,"Auditor não preparado. Confira o usuário, as migrações e os controles da Central.\n");exit(1);
}
