<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/access.php';
$player=playerAreaRequire($pdo);
$q=$pdo->prepare("SELECT m.*,c.name competition_name,c.type competition_type,ml.status own_lineup_status FROM matches m JOIN competitions c ON c.id=m.competition_id LEFT JOIN match_lineup ml ON ml.match_id=m.id AND ml.player_id=? WHERE c.status='active' AND c.type IN ('friendly','training','championship') AND m.status IN ('scheduled','live') ORDER BY CASE m.status WHEN 'live' THEN 0 ELSE 1 END,m.match_date IS NULL,m.match_date,m.id LIMIT 1");$q->execute([$player['id']]);$next=$q->fetchAll(PDO::FETCH_ASSOC);
$q=$pdo->prepare("SELECT COUNT(DISTINCT ma.match_id) FROM match_attendance ma JOIN matches m ON m.id=ma.match_id WHERE ma.player_id=? AND ma.status='present' AND m.status='finished'");$q->execute([$player['id']]);$participations=(int)$q->fetchColumn();
$personalMoney=null;
if(is_file(__DIR__.'/../financeiro/helpers.php')){
    try{require_once __DIR__.'/../financeiro/helpers.php';if(financeTeamEnabled())$personalMoney=['credit'=>financeTeamCreditBalance($pdo,(int)$player['id'])/100,'charges'=>financeTeamOutstanding($pdo,(int)$player['id'])];}catch(Throwable $e){$personalMoney=null;}
}
$user=projectUser();ob_start(); ?>
<div class="c-page player-area"><header class="c-page-header"><div><span class="player-eyebrow">Área do jogador</span><h1>Olá, <?= playerAreaEscape($player['nickname']?:$player['name']) ?></h1><p>Suas partidas, convocações e informações pessoais.</p></div></header><div class="c-page-content"><?php flash_show(); ?>
<?php if($personalMoney&&is_file(__DIR__.'/credit_summary.php'))require __DIR__.'/credit_summary.php'; ?>
<section class="player-card"><h2>Próxima partida</h2><?php playerAreaRenderMatches($next,(int)$player['id']); ?></section>
<div class="player-grid"><section class="player-card"><h2>Minha participação</h2><strong class="player-score"><?= $participations ?></strong><p>O total considera apenas os jogos finalizados em que sua participação foi conferida.</p><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/player/resultados.php">Consultar resultados</a></section><section class="player-card"><h2>Meu Financeiro</h2><?php if($personalMoney): ?><p>Crédito disponível: <strong><?= playerAreaEscape(financeMoney($personalMoney['credit'])) ?></strong><br>Cobranças em aberto: <strong><?= playerAreaEscape(financeMoney((float)$personalMoney['charges'])) ?></strong></p><?php endif; ?><p>Consulte suas cobranças, créditos e solicitações. Os pagamentos são conferidos pela administração.</p><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/player/financeiro.php">Abrir Meu Financeiro</a></section></div>
<section class="player-card"><h2>Sobre sua convocação</h2><p>A escalação fica disponível após confirmação do administrador. Abra a partida para responder “Vou” ou “Não vou” quando as confirmações estiverem liberadas.</p></section>
</div></div><?php playerAreaFinish('Início do jogador');
