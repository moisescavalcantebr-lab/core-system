<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$coreConsoleRole='maintenance';require dirname(__DIR__).'/bootstrap/console.php';
if(!in_array('--apply',$argv,true)){echo "Somente verificação. Use --apply para processar solicitações administrativas.\n";exit;}
if(coreIsProduction()&&function_exists('posix_geteuid')&&posix_geteuid()!==0)exit(1);
$lock=$pdo->query("SELECT GET_LOCK('core_base_retirements',0)")->fetchColumn();if((int)$lock!==1)exit;
try{
    $rows=$pdo->query("SELECT b.id,p.changed_by_user_id FROM bases b JOIN core_base_publications p ON p.base_uid=b.base_uid WHERE p.removal_requested=1 AND p.state='unpublished' AND b.server_status='unpublished' ORDER BY b.id")->fetchAll(PDO::FETCH_ASSOC);
    $service=new BaseLifecycleService($pdo,BASES_PATH,coreIsProduction(),(string)($config['app_url']??''));
    foreach($rows as$r){try{$service->remove((int)$r['changed_by_user_id'],(int)$r['id'],true);echo 'Base #'.(int)$r['id'].": retirada concluída com recuperação.\n";}catch(Throwable $e){fwrite(STDERR,'Base #'.(int)$r['id'].': retirada bloqueada ('.get_class($e)."). Revise vínculos e permissões.\n");}}
}finally{$pdo->query("SELECT RELEASE_LOCK('core_base_retirements')");}
