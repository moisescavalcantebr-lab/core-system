<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/helpers.php';$actor=affiliateRequireAdmin();
$type=$_GET['type']??'';
if(!is_string($type) || !isset(affiliateTypes()[$type])) {http_response_code(404);exit('Registro invalido.');}
try{$id=affiliateId($_GET['id']??null);}catch(InvalidArgumentException $e){http_response_code(404);exit('Registro invalido.');}
$row=$id?affiliateFind($pdo,$type,$id):affiliateNew($type);
if(!$row){http_response_code(404);exit('Registro nao encontrado.');}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST') {
    affiliateCsrf();
    try {
        $saved=affiliateSave($pdo,$type,$id,$_POST,$actor);flash('success','Registro salvo.');redirect(PROJECT_URL.'/admin/afiliados/edit.php?type='.$type.'&id='.$saved);
    } catch(InvalidArgumentException|DomainException|OutOfBoundsException $e) {
        http_response_code($e instanceof DomainException?409:422);$error=$e->getMessage();
        foreach(array_keys($row) as $key) if(is_string($_POST[$key]??null) && !in_array($key,['id','created_at','updated_at'],true)) $row[$key]=$_POST[$key];
    } catch(Throwable $e) {http_response_code(500);error_log('Affiliate save failed: '.get_class($e));$error='Não foi possível salvar. Tente novamente.';}
}
$offers=affiliateOffers($pdo);
$offerNames=array_column($offers,'name','id');
$title=($id?'Editar ':'Nova ').match($type){'offer'=>'oferta','commission'=>'comissão','cost'=>'despesa'};
$back=match($type){'offer'=>'offers.php',default=>'records.php?type='.$type};
$history=[];
if($id){$q=$pdo->prepare('SELECT * FROM affiliate_audit WHERE entity_type=? AND entity_id=? ORDER BY id DESC');$q->execute([$type,$id]);$history=$q->fetchAll(PDO::FETCH_ASSOC);}
ob_start(); ?>
<link rel="stylesheet" href="<?= PROJECT_URL ?>/assets/afiliados/admin.css">
<div class="c-page-header"><div><h1><?= $title ?></h1><p><?= $type==='offer'?'Mantenha os dados e as condições da oferta.':'Registre o valor exato e o estado observado na sua operação.' ?></p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/afiliados/<?= $back ?>">Voltar</a></div>
<?php affiliateTabs($type);flash_show();if($error): ?><div class="c-card affiliate-error" role="alert"><?= affiliateEscape($error) ?></div><?php endif; ?>
<form method="post" class="c-card affiliate-form"><?= csrf_field() ?><input type="hidden" name="revision" value="<?= (int)$row['revision'] ?>"><input type="hidden" name="create_key" value="<?= affiliateEscape($row['create_key']) ?>">
<?php if($type==='offer'): ?>
<div class="affiliate-grid"><?php affiliateField($row,'name','Nome da oferta','text',160,true);affiliateField($row,'program','Programa de afiliados','text',160,true); ?></div>
<?php affiliateField($row,'destination_url','Seu link de indicação','url',1000,true); ?>
<div class="affiliate-grid"><?php affiliateCurrencySelect($row);affiliateField($row,'terms_checked_on','Termos conferidos em','date',10); ?></div>
<label>Condições de comissão<textarea class="c-input" name="commission_terms" rows="4" maxlength="1000" placeholder="Registre o que foi confirmado nos termos do programa."><?= affiliateEscape($row['commission_terms']) ?></textarea></label>
<?php affiliateField($row,'terms_url','Link dos termos do programa','url',1000); ?>
<?php else: ?>
<?php if($type==='commission'): affiliateOfferSelect($row,$offers,true); ?><p class="affiliate-muted">O valor será registrado na moeda da oferta selecionada.</p><?php affiliateField($row,'external_reference','Referência do parceiro (única por oferta)','text',160,true); ?>
<?php else: affiliateField($row,'description','Descrição do custo','text',180,true);affiliateOfferSelect($row,$offers);endif; ?>
<div class="affiliate-grid"><?php affiliateField($row,'occurred_on',$type==='commission'?'Data de origem da comissão':'Data do gasto','date',10,true);affiliateField($row,'amount','Valor','text',30,true); ?></div>
<?php if($type==='cost'): affiliateCurrencySelect($row);endif; ?>
<small>Use vírgula ou ponto para centavos, sem separador de milhar. Exemplo: 1234,56.</small>
<?php affiliateField($row,'campaign','Campanha / identificação interna','text',160); ?>
<?php if($type==='commission'): ?><div class="affiliate-grid"><?php affiliateField($row,'paid_on','Recebida em (obrigatória para Recebida)','date',10);affiliateField($row,'refunded_on','Estornada em (obrigatória para Estornada)','date',10); ?></div><?php endif; ?>
<label>Observações<textarea class="c-input" name="notes" rows="4" maxlength="2000"><?= affiliateEscape($row['notes']) ?></textarea></label>
<?php endif; ?>
<label>Status<select class="c-input" name="status"><?php foreach(affiliateStatuses($type) as $status=>$label): ?><option value="<?= $status ?>" <?= $row['status']===$status?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label>
<?php if($id): ?><label>Motivo da alteração<textarea class="c-input" name="change_reason" rows="2" maxlength="500" required><?= affiliateEscape($_POST['change_reason']??'') ?></textarea></label><small>A alteração e seu responsável ficam registrados no histórico.</small><?php endif; ?>
<button class="c-btn-primary">Salvar <?= $type==='offer'?'oferta':($type==='commission'?'comissão':'custo') ?></button>
</form>
<?php if($history): ?><section class="c-card affiliate-history"><h2>Histórico</h2><?php foreach($history as $event): $before=$event['before_json']?json_decode($event['before_json'],true,512,JSON_THROW_ON_ERROR):[];$after=json_decode($event['after_json'],true,512,JSON_THROW_ON_ERROR); ?>
<article><h3><?= (new DateTimeImmutable($event['created_at'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i') ?> · <?= affiliateEscape($event['actor_name']) ?></h3><p><?= affiliateEscape($event['reason']) ?></p><details><summary><?= $before?'Campos alterados':'Registro inicial' ?></summary><dl><?php foreach(affiliateLabels() as $field=>$label): if(!array_key_exists($field,$after) || ($before && ($before[$field]??null)===$after[$field]))continue; $display=static function($value,array $snapshot)use($field,$type,$offerNames):string {if($field==='amount')return affiliateMoney((string)$value,$snapshot['currency']);if($field==='status')return affiliateStatuses($type)[$value]??(string)$value;if($field==='offer_id' && $value)return $offerNames[$value]??'Oferta indisponivel';return $value===null||$value===''?'—':(string)$value;}; ?><dt><?= $label ?></dt><dd><?php if($before): ?><span><?= affiliateEscape($display($before[$field]??null,$before)) ?></span> → <?php endif; ?><strong><?= affiliateEscape($display($after[$field],$after)) ?></strong></dd><?php endforeach; ?></dl></details></article><?php endforeach; ?></section><?php endif; ?>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
