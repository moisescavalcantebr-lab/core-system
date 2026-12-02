<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
try{
    require dirname(__DIR__).'/bootstrap/console.php';
    echo json_encode((new CoreAccessAudit($pdo,$config,$consoleRoot))->collect(),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"Não foi possível concluir o diagnóstico de acessos. Nenhuma permissão foi alterada.\n");exit(1);}
