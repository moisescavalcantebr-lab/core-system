<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
requireProjectAdmin();
$title='Cadastros encerrados';
$page=max(1,min(100000,(int)($_GET['page']??1)));$offset=($page-1)*30;
$rows=[];
if($pdo->query("SHOW TABLES LIKE 'player_cycle_closures'")->fetchColumn())$rows=$pdo->query("SELECT player_id,player_name,closed_at FROM player_cycle_closures ORDER BY closed_at DESC,player_id DESC LIMIT 31 OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
$more=count($rows)>30;$rows=array_slice($rows,0,30);
ob_start(); ?>
<div class="c-page"><div class="c-page-header"><div><h1 class="c-page-title">Cadastros encerrados</h1><p class="c-page-subtitle">Ciclos anteriores, preservados para consulta.</p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/jogadores/inativos.php">Voltar</a></div><section class="c-card">
<?php if(!$rows): ?><p>Nenhum cadastro encerrado.</p><?php endif; ?>
<?php foreach($rows as $row): ?><article style="padding:12px 0;border-bottom:1px solid var(--border-color)"><strong><?= htmlspecialchars($row['player_name']) ?></strong><p>Encerrado em <?= date('d/m/Y H:i',strtotime($row['closed_at'])) ?></p><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/jogadores/show.php?id=<?= (int)$row['player_id'] ?>">Cadastro encerrado</a> <a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_elenco.php?player_id=<?= (int)$row['player_id'] ?>">Histórico financeiro</a></article><?php endforeach; ?>
<?php if($page>1): ?><a class="c-btn-secondary" href="?page=<?= $page-1 ?>">Anterior</a><?php endif; ?>
<?php if($more): ?><a class="c-btn-secondary" href="?page=<?= $page+1 ?>">Próxima</a><?php endif; ?>
</section></div>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
