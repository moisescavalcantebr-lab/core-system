<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/app/bootstrap/bootstrap.php';require APP_PATH.'/helpers/auth.php';requireAdmin();
$id=filter_var($_POST['id']??$_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id){http_response_code(400);exit('Base inválida.');}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!is_string($_POST['_csrf']??null)){http_response_code(403);exit;}csrf_verify();
 try{
  $q=$pdo->prepare('SELECT slug FROM bases WHERE id=?');$q->execute([$id]);$slug=$q->fetchColumn();
  if(!$slug||!is_string($_POST['confirm_slug']??null)||$_POST['confirm_slug']!==$slug)throw new DomainException('Confirme o identificador na tela de preparação e publicação.');
  $service=new BaseLifecycleService($pdo,BASES_PATH,coreIsProduction(),(string)coreConfig('app_url',''));
  if(coreIsProduction()){$service->change((int)$_SESSION['core_user']['id'],$id,'request_delete',$_POST);flash('success','Exclusão solicitada à manutenção.');}
  else{$service->remove((int)$_SESSION['core_user']['id'],$id);flash('success','Base arquivada com recuperação.');header('Location: /web/admin/bases/retirements.php',true,303);exit;}
 }catch(DomainException $e){flash('error',$e->getMessage());}catch(Throwable $e){error_log('Base removal failed: '.get_class($e));flash('error','Não foi possível concluir a retirada. A base foi preservada.');}
}elseif($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit;}
header('Location: /web/admin/bases/lifecycle.php?id='.$id,true,303);exit;
