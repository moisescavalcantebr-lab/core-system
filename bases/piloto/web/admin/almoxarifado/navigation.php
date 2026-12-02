<?php
declare(strict_types=1);
if(!isset($epiUser,$epiUrl,$epiAdmin)){http_response_code(404);exit;}
$epiSection=$epiSection??'catalog';
$epiLinks=['catalog'=>['index.php','Catálogo'],'requests'=>['requests.php',$epiAdmin?'Solicitações':'Minhas solicitações']];
if(!$epiAdmin)$epiLinks['cart']=['cart.php','Minha lista ('.count(epiCart()).')'];
?>
<nav class="epi-navigation" aria-label="Páginas de EPIs">
<?php foreach($epiLinks as$key=>[$file,$label]): ?><a class="c-btn-secondary <?= $epiSection===$key?'is-active':'' ?>" href="<?= epiEscape($epiUrl.'/'.$file) ?>" <?= $epiSection===$key?'aria-current="page"':'' ?>><?= epiEscape($label) ?></a><?php endforeach; ?>
</nav>
