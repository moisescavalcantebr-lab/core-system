<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/app/bootstrap/bootstrap.php';require APP_PATH.'/helpers/auth.php';requireAdmin();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit;}
if(!is_string($_POST['_csrf']??null)){http_response_code(403);exit;}csrf_verify();
$id=filter_var($_POST['base_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id){http_response_code(400);exit('Base inválida.');}
$back='/web/admin/bases/lifecycle.php?id='.$id;
try{
    foreach(['operation','confirm_slug','server_name','reference_code','confirmed']as$key)if(isset($_POST[$key])&&!is_string($_POST[$key]))throw new DomainException('Campo inválido.');
    $service=new BaseLifecycleService($pdo,BASES_PATH,coreIsProduction(),(string)coreConfig('app_url',''));
    $action=$_POST['operation']??'';
    if($action==='remove_local'){
        if(coreIsProduction())throw new DomainException('No servidor, solicite a exclusão após despublicar.');
        $q=$pdo->prepare('SELECT slug FROM bases WHERE id=?');$q->execute([$id]);if(($_POST['confirm_slug']??'')!==$q->fetchColumn())throw new DomainException('Digite o identificador da base para confirmar.');
        $service->remove((int)$_SESSION['core_user']['id'],$id);$back='/web/admin/bases/retirements.php';flash('success','Base excluída do laboratório com cópia de recuperação e registro de retirada.');
    }else{
        $service->change((int)$_SESSION['core_user']['id'],$id,$action,$_POST);
        if(!coreIsProduction()){
            $q=$pdo->prepare('SELECT * FROM bases WHERE id=?');$q->execute([$id]);$base=$q->fetch(PDO::FETCH_ASSOC);
            try{base_write_manifest($base,BASES_PATH.'/'.$base['slug']);}catch(Throwable){flash('warning','Estado salvo. O manifesto não pôde ser atualizado; revise as permissões antes de publicar.');}
            if($action==='publish')base_ensure_plan_prices($pdo,$id);
        }
        flash('success',$action==='request_delete'?'Exclusão solicitada. A manutenção validará novamente os vínculos e arquivará a base.':'Estado da base atualizado.');
    }
}catch(DomainException $e){flash('error',$e->getMessage());}catch(Throwable $e){error_log('Base lifecycle failed: '.get_class($e));flash('error','Não foi possível concluir. A base foi preservada; confira o estado antes de tentar novamente.');}
header('Location: '.$back,true,303);exit;
