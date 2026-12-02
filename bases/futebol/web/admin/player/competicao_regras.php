<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/access.php';
$player=playerAreaRequire($pdo);$competition=playerAreaCompetition($pdo,(int)($_GET['id']??0));
$q=$pdo->prepare("SELECT title,description FROM competition_rules WHERE competition_id=? AND status='active' ORDER BY sort_order,id");$q->execute([$competition['id']]);$rules=$q->fetchAll(PDO::FETCH_ASSOC);ob_start(); ?>
<div class="c-page player-area"><header class="c-page-header"><div><h1>Regras</h1><p><?= playerAreaEscape($competition['name']) ?></p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/player/competicao.php?id=<?= (int)$competition['id'] ?>">Voltar</a></header><div class="c-page-content"><?php foreach($rules as$rule): ?><section class="player-card"><h2><?= playerAreaEscape($rule['title']) ?></h2><p><?= nl2br(playerAreaEscape($rule['description'])) ?></p></section><?php endforeach;if(!$rules): ?><p>Nenhuma regra publicada.</p><?php endif; ?></div></div><?php playerAreaFinish('Regras');
