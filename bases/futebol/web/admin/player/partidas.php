<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/access.php';
$player=playerAreaRequire($pdo);
$status=in_array($_GET['status']??'',['live','finished'],true)?$_GET['status']:'upcoming';$mine=($_GET['view']??'')==='mine';
$where="c.status='active' AND c.type IN ('friendly','training','championship') AND ".($status==='upcoming'?"m.status IN ('scheduled','live')":"m.status=?");$params=[$player['id']];if($status!=='upcoming')$params[]=$status;
if($mine)$where.=" AND ml.id IS NOT NULL AND (m.preparation_state='confirmed' OR m.status IN ('live','finished') OR (m.status='review' AND m.started_at IS NOT NULL))";
$join=" FROM matches m JOIN competitions c ON c.id=m.competition_id LEFT JOIN match_lineup ml ON ml.match_id=m.id AND ml.player_id=? WHERE $where";
$q=$pdo->prepare('SELECT COUNT(*)'.$join);$q->execute($params);$total=(int)$q->fetchColumn();$pages=max(1,(int)ceil($total/12));$page=max(1,min($pages,(int)($_GET['page']??1)));$offset=($page-1)*12;
$order=$status==='finished'?'m.match_date DESC,m.id DESC':"CASE m.status WHEN 'live' THEN 0 ELSE 1 END,m.match_date IS NULL,m.match_date,m.id";
$q=$pdo->prepare('SELECT m.*,c.name competition_name,c.type competition_type,ml.status own_lineup_status'.$join." ORDER BY $order LIMIT 12 OFFSET $offset");$q->execute($params);$matches=$q->fetchAll(PDO::FETCH_ASSOC);ob_start(); ?>
<div class="c-page player-area"><header class="c-page-header"><div><h1>Partidas do time</h1><p>Agenda e resultados das competições abertas, com suas convocações em destaque.</p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/player/competicoes.php?view=history">Histórico de competições</a></header><div class="c-page-content">
<form class="player-card player-actions" method="get"><label for="player-match-status">Mostrar</label><select id="player-match-status" name="status" class="c-input"><?php foreach(['upcoming'=>'Próximas partidas','live'=>'Em andamento','finished'=>'Finalizadas']as$key=>$label): ?><option value="<?= $key ?>" <?= $status===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select><label><input type="checkbox" name="view" value="mine" <?= $mine?'checked':'' ?>> Somente minhas convocações publicadas</label><button class="c-btn-secondary">Filtrar</button></form>
<div class="player-match-list"><?php playerAreaRenderMatches($matches,(int)$player['id']); ?></div><nav class="player-actions" aria-label="Páginas"><?php foreach(['Anterior'=>$page-1,'Próxima'=>$page+1]as$label=>$number):if($number<1||$number>$pages)continue; ?><a class="c-btn-secondary" href="?<?= playerAreaEscape(http_build_query(['status'=>$status,'view'=>$mine?'mine':'','page'=>$number])) ?>"><?= $label ?></a><?php endforeach; ?><span class="player-muted">Página <?= $page ?> de <?= $pages ?> · <?= $total ?> partidas</span></nav>
</div></div><?php playerAreaFinish('Partidas do time');
