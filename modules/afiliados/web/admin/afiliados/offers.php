<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/helpers.php';affiliateRequireAdmin();
$offers=affiliateOffers($pdo);$title='Ofertas de afiliados';ob_start(); ?>
<link rel="stylesheet" href="<?= PROJECT_URL ?>/assets/afiliados/admin.css">
<div class="c-page-header"><div><h1>Ofertas</h1><p>Seus programas, links de indicação e condições conferidas.</p></div><a class="c-btn-primary" href="<?= PROJECT_URL ?>/admin/afiliados/edit.php?type=offer">Nova oferta</a></div>
<?php affiliateTabs('offer');flash_show(); ?>
<div class="affiliate-offers"><?php foreach($offers as $offer): ?><article class="c-card affiliate-offer"><div class="affiliate-currency-heading"><span class="affiliate-eyebrow"><?= affiliateEscape($offer['program']) ?></span><span><?= affiliateStatuses('offer')[$offer['status']] ?></span></div><h2><?= affiliateEscape($offer['name']) ?></h2><p>Comissões em <strong><?= $offer['currency'] ?></strong></p><p class="affiliate-notes"><?= affiliateEscape($offer['commission_terms']?:'Condições ainda não registradas.') ?></p><small>Termos conferidos: <?= affiliateEscape($offer['terms_checked_on']?:'não informado') ?></small><div class="affiliate-actions"><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/afiliados/edit.php?type=offer&id=<?= (int)$offer['id'] ?>">Editar oferta</a><a class="c-btn-secondary" href="<?= affiliateEscape($offer['destination_url']) ?>" target="_blank" rel="noopener noreferrer">Abrir destino</a></div></article><?php endforeach; ?>
<?php if(!$offers): ?><div class="c-card"><h2>Nenhuma oferta cadastrada</h2><p>Cadastre uma oferta para começar a acompanhar suas comissões.</p></div><?php endif; ?></div>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
