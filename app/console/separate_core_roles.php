<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
try{
    $coreConsoleRole='maintenance';require dirname(__DIR__).'/bootstrap/console.php';$actor=0;
    foreach($argv as$arg)if(str_starts_with($arg,'--actor='))$actor=filter_var(substr($arg,8),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
    $service=new CoreRoleSetup($pdo,$config,$consoleRoot);
    if(!in_array('--apply',$argv,true)){echo "Plano: runtime DML no Core; provisionador próprio; manutenção CLI; integração por projeto. Use --apply --actor=ID.\n";exit;}
    echo json_encode($service->apply($actor),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"Separação não concluída; confira ambiente, migrações e papéis privados. Nenhuma credencial foi exibida.\n");exit(1);}
