<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
try{
    $coreConsoleRole='maintenance';
    require dirname(__DIR__).'/bootstrap/console.php';$actor=0;
    foreach($argv as$arg)if(str_starts_with($arg,'--actor='))$actor=filter_var(substr($arg,8),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
    $service=new LegacyProjectAccount($pdo,$config,$consoleRoot);
    $result=in_array('--apply',$argv,true)?$service->retire($actor):$service->inspect();
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    if(!in_array('--apply',$argv,true))echo "Somente diagnóstico. --apply --actor=ID aplica bloqueio reversível no ambiente local.\n";
}catch(Throwable $e){fwrite(STDERR,"Revisão da conta legada não concluída. Confira ambiente, permissões e consumidores. Nenhuma credencial foi exibida.\n");exit(1);}
