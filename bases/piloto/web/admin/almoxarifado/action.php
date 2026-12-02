<?php
declare(strict_types=1);require __DIR__.'/_init.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit;}
if(!$_POST&&(int)($_SERVER['CONTENT_LENGTH']??0)>0){flash('error','O envio excedeu o limite do servidor. Nenhuma alteração foi salva. Volte ao pedido ou à sua lista e selecione menos fotos por envio.');header('Location: '.$epiUrl.($epiAdmin?'/requests.php':'/cart.php'),true,303);exit;}
if(!is_string($_POST['_csrf']??null)){http_response_code(403);exit('CSRF inválido.');}csrf_verify();
$destination=$epiUrl.'/index.php';
try{
    $action=is_string($_POST['action']??null)?$_POST['action']:'';
    foreach(['name','description','note','return_reason','expected','next','sizes','size','back']as$field)if(isset($_POST[$field])&&!is_string($_POST[$field]))throw new DomainException('Campo inválido.');
    if($action!=='cart_send'&&isset($_POST['reason'])&&!is_string($_POST['reason']))throw new DomainException('Campo inválido.');
    if(in_array($action,['cart_add','cart_remove','cart_send'],true)){
        if($epiAdmin)throw new DomainException('Use a conta do funcionário para solicitar uma troca.');
        $destination=$epiUrl.'/cart.php';$cart=&epiCart();
        if($action==='cart_add'){
            $destination=$epiUrl.'/'.epiCatalogReturn($_POST['back']??'');$id=epiId($_POST['product_id']??null);$p=$epi->product((int)$epiUser['id'],$id);
            if(!$p)throw new DomainException('EPI indisponível.');
            $size=trim($_POST['size']??'');if(($p['sizes']&&!in_array($size,$p['sizes'],true))||(!$p['sizes']&&$size!==''))throw new DomainException('Selecione um tamanho disponível.');
            if(isset($cart[$id]))throw new DomainException('Este EPI já está na sua solicitação.');
            if(count($cart)>=10)throw new DomainException('Adicione no máximo 10 EPIs por solicitação.');
            if(isset($epi->openProducts((int)$epiUser['id'])[$id]))throw new DomainException('Já existe uma solicitação aberta para este EPI.');
            $cart[$id]=['size'=>$size,'reason'=>''];
        }elseif($action==='cart_remove'){unset($cart[epiId($_POST['product_id']??null)]);}
        else{
            if(!is_array($_POST['reason']??null))throw new DomainException('Preencha os motivos ou envie as fotos dos itens.');
            foreach($cart as$id=>&$draft){$reason=$_POST['reason'][$id]??'';if(!is_string($reason)||mb_strlen($reason)>1000)throw new DomainException('Motivo inválido; use até 1000 caracteres.');$draft['reason']=trim($reason);}unset($draft);
            $items=[];$uploadWarnings=[];
            foreach($cart as$id=>$draft){$photo=null;try{$photo=epiUpload('used_photo',(int)$id);}catch(DomainException $e){if($draft['reason']==='')throw new DomainException('A foto de um item falhou. Escreva o motivo ou selecione a foto novamente.');$uploadWarnings[]=$id;}
                $items[]=['product_id'=>(int)$id,'reason'=>$draft['reason'],'size'=>$draft['size'],'photo'=>$photo];
            }
            $result=$epi->requestBatch((int)$epiUser['id'],$items,true);$cart=[];
            foreach(array_unique(array_merge($uploadWarnings,$result['photo_warnings']))as$productId)flash('error','A foto do produto #'.$productId.' não foi incluída. O pedido foi enviado com o motivo em texto.');
            flash('success','Solicitação #'.$result['order_id'].' enviada com '.count($result['ids']).' item(ns). Acompanhe o andamento de cada EPI.');$destination=$epiUrl.'/order.php?id='.$result['order_id'];
        }
    }
    elseif($action==='request'){$id=$epi->request((int)$epiUser['id'],epiId($_POST['product_id']??null),$_POST['reason']??'',epiUpload('used_photo'),$_POST['size']??'');$destination=$epiUrl.'/request.php?id='.$id;}
    elseif($action==='product'){$id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);if($id===false)throw new DomainException('Produto inválido.');$back=rawurlencode(substr($_POST['back']??'',0,1500));$destination=$epiUrl.'/product.php'.($id?'?id='.$id.'&':'?').'back='.$back;$id=$epi->saveProduct((int)$epiUser['id'],$id,$_POST['name']??'',$_POST['description']??'',($_POST['active']??'')==='1',epiUpload('photo'),$_POST['sizes']??'');$destination=$epiUrl.'/product.php?id='.$id.'&back='.$back;}
    elseif($action==='order_update'){
        $id=epiId($_POST['order_id']??null);$destination=$epiUrl.'/order.php?id='.$id;$input=$_POST['changes']??null;
        if(!is_array($input)||count($input)>10)throw new DomainException('Atualização inválida.');$only=isset($_POST['only_item'])?epiId($_POST['only_item']):null;$changes=[];
        foreach($input as$itemId=>$values){$itemId=epiId($itemId);if($only!==null&&$itemId!==$only)continue;if(!is_array($values))throw new DomainException('Item inválido.');foreach(['expected','next','note','returned','return_reason']as$key)if(isset($values[$key])&&!is_string($values[$key]))throw new DomainException('Campo inválido.');if(($values['next']??'')==='')continue;
            $changes[$itemId]=['expected'=>$values['expected']??'','next'=>$values['next'],'note'=>$values['note']??'','returned'=>match($values['returned']??''){'1'=>true,'0'=>false,default=>null},'return_reason'=>$values['return_reason']??'','photo'=>$values['next']==='delivered'?epiUpload('delivery_photo',$itemId):null];
        }
        $epi->updateOrder((int)$epiUser['id'],$id,$changes);
    }
    elseif($action==='transition'){
        $id=epiId($_POST['id']??null);$destination=$epiUrl.'/request.php?id='.$id;$returned=match($_POST['returned']??''){'1'=>true,'0'=>false,default=>null};
        $epi->transition((int)$epiUser['id'],$id,$_POST['expected']??'',$_POST['next']??'',$_POST['note']??'',$returned,$_POST['return_reason']??'',epiUpload('photo'));
    }else throw new DomainException('Operação inválida.');
    flash('success','Operação registrada.');
}catch(DomainException $e){flash('error',$e->getMessage());}catch(Throwable $e){error_log('EPI operation failed: '.get_class($e));flash('error','Não foi possível concluir a operação. Confira o pedido antes de tentar novamente.');}
header('Location: '.$destination,true,303);exit;
