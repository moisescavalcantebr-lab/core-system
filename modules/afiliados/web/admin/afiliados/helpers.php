<?php
declare(strict_types=1);
if(!defined('PROJECT_PATH')) {http_response_code(404);exit;}
require_once PROJECT_PATH.'/modules/afiliados/src/afiliados.php';
if(is_file(PROJECT_PATH.'/modules/funil_afiliados/src/funil.php'))require_once PROJECT_PATH.'/modules/funil_afiliados/src/funil.php';
function affiliateTabs(string $active): void { ?>
<nav class="affiliate-tabs" aria-label="Afiliados"><?php $tabs=['summary'=>['Visão geral','index.php'],'offer'=>['Ofertas','offers.php'],'commission'=>['Comissões','records.php?type=commission'],'cost'=>['Custos','records.php?type=cost']];if(function_exists('funilLandingStart'))$tabs+=['links'=>['Links de campanha','links.php'],'funnel'=>['Funil','funnel.php']];foreach($tabs as $key=>[$label,$url]): ?><a class="c-btn-secondary <?= $active===$key?'is-active':'' ?>" <?= $active===$key?'aria-current="page"':'' ?> href="<?= PROJECT_URL ?>/admin/afiliados/<?= $url ?>"><?= $label ?></a><?php endforeach; ?></nav>
<?php }
function affiliateCsrf(): void {if(!is_string($_POST['_csrf']??null)) {http_response_code(403);exit('CSRF invalido.');} csrf_verify();}
function affiliatePeriodForm(string $from,string $to,string $type=''): void { ?>
<form method="get" class="affiliate-period"><?php if($type!==''): ?><input type="hidden" name="type" value="<?= affiliateEscape($type) ?>"><?php endif; ?><label>De<input class="c-input" type="date" name="from" value="<?= $from ?>" required></label><label>Até<input class="c-input" type="date" name="to" value="<?= $to ?>" required></label><button class="c-btn-secondary">Filtrar</button></form>
<?php }
function affiliateField(array $row,string $key,string $label,string $type='text',int $max=160,bool $required=false): void { ?>
<label><?= affiliateEscape($label) ?><input class="c-input" type="<?= $type ?>" name="<?= $key ?>" value="<?= affiliateEscape($row[$key]??'') ?>" maxlength="<?= $max ?>" <?= $required?'required':'' ?> <?= $key==='amount'?'inputmode="decimal" placeholder="0,00"':'' ?>></label>
<?php }
function affiliateOfferSelect(array $row,array $offers,bool $required=false): void { ?>
<label>Oferta<select class="c-input" name="offer_id" <?= $required?'required':'' ?>><option value=""><?= $required?'Escolha uma oferta':'Sem vínculo com oferta' ?></option><?php foreach($offers as $offer): ?><option value="<?= (int)$offer['id'] ?>" <?= (int)($row['offer_id']??0)===(int)$offer['id']?'selected':'' ?>><?= affiliateEscape($offer['name'].' · '.$offer['currency'].' · '.affiliateStatuses('offer')[$offer['status']]) ?></option><?php endforeach; ?></select></label>
<?php }
function affiliateCurrencySelect(array $row): void { ?>
<label>Moeda<select class="c-input" name="currency"><?php foreach(affiliateCurrencies() as $currency): ?><option value="<?= $currency ?>" <?= ($row['currency']??'USD')===$currency?'selected':'' ?>><?= $currency ?></option><?php endforeach; ?></select></label>
<?php }
