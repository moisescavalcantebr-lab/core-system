<?php
if(!defined('PROJECT_PATH')){http_response_code(404);exit;}
$agendaRows=$pdo->query("SELECT m.*,c.name AS competition_name,c.context AS competition_context,c.type AS competition_type FROM matches m LEFT JOIN competitions c ON c.id=m.competition_id WHERE m.status IN ('scheduled','live') ORDER BY m.match_date IS NULL,m.match_date,m.id")->fetchAll(PDO::FETCH_ASSOC);
$agendaGroups=['active'=>[],'upcoming'=>[],'review'=>[]];foreach($agendaRows as $row){if(!matchAgendaApplies($row)&&$row['status']!=='live')continue;$group=$row['status']==='live'?'active':(matchAgendaReview($row)?'review':(($row['preparation_state']??'none')!=='none'?'active':'upcoming'));$agendaGroups[$group][]=$row;}
$agendaBusy=matchAgendaBusy($pdo);
?>
<div class="match-agenda">
 <div class="c-page-header"><div><h1 class="c-page-title">Agenda de partidas</h1><p class="c-muted">Crie os jogos dentro de sua competicao. Prepare e confirme uma escalacao por vez.</p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/competicoes/index.php">Competicoes e historico</a></div>
 <?php foreach(['active'=>'Em preparacao / em andamento','upcoming'=>'Proximas agendadas','review'=>'Revisoes pendentes'] as $key=>$heading): ?>
 <section class="c-card agenda-section" data-section="<?= $key ?>"><h2><?= $heading ?> <small>(<?= count($agendaGroups[$key]) ?>)</small></h2>
 <?php if(!$agendaGroups[$key]): ?><p class="c-muted">Nenhuma partida nesta secao.</p><?php endif; ?>
 <?php foreach($agendaGroups[$key] as $game): $agendaId=(int)$game['id']; ?>
 <article class="agenda-game"><div><h3><?= htmlspecialchars($game['participant_a'].' x '.($game['participant_b']??'-')) ?></h3><p><a href="<?= PROJECT_URL ?>/admin/competicoes/view.php?id=<?= (int)$game['competition_id'] ?>"><?= htmlspecialchars($game['competition_name']??'Sem competicao') ?></a></p><p><?= !empty($game['match_date'])?htmlspecialchars(date('d/m/Y H:i',strtotime($game['match_date']))):'Data nao informada' ?> · <?= htmlspecialchars($game['venue']?:'Local a definir') ?></p><strong><?= htmlspecialchars(matchAgendaLabel($game)) ?></strong></div>
 <div class="agenda-actions"><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/partidas/show.php?id=<?= $agendaId ?>">Ver partida</a>
 <?php if($key==='review'): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/partidas/edit.php?id=<?= $agendaId ?>">Revisar / finalizar</a>
 <?php elseif($game['status']==='live'): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/partidas/index.php">Acompanhar partida</a>
 <?php elseif(matchAgendaApplies($game)): ?>
  <?php if(($game['preparation_state']??'none')==='none'): ?>
   <?php if(!$agendaBusy): ?><form method="post" action="<?= PROJECT_URL ?>/admin/partidas/agenda_action.php"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $agendaId ?>"><button class="c-btn-secondary" name="action" value="prepare">Escalar time</button></form><?php else: ?><span class="c-muted">Aguarda a preparacao atual</span><?php endif; ?>
  <?php else: ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/partidas/lineup.php?id=<?= $agendaId ?>">Conferir escalacao</a>
   <?php if($game['preparation_state']==='confirmed'): ?><form method="post" action="<?= PROJECT_URL ?>/admin/partidas/start.php?id=<?= $agendaId ?>" onsubmit="return confirm('Iniciar esta partida com a escalacao confirmada?');"><?= csrf_field() ?><button class="c-btn-secondary">Iniciar partida</button></form><?php endif; ?>
   <form method="post" action="<?= PROJECT_URL ?>/admin/partidas/agenda_action.php" onsubmit="return confirm('Liberar a preparacao e manter o agendamento?');"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $agendaId ?>"><button class="c-btn-secondary" name="action" value="release">Desfazer preparacao</button></form>
  <?php endif; ?>
 <?php endif; ?></div></article>
 <?php endforeach; ?>
 <?php if($key==='review'): ?><p class="c-muted">Jogos de dias anteriores aguardam revisao e nao bloqueiam outra preparacao. Registre o resultado e finalize ou corrija a data para reagendar.</p><?php endif; ?>
 </section><?php endforeach; ?>
</div>
<style>.match-agenda{display:grid;gap:16px;min-width:0}.match-agenda .c-page-header{flex-wrap:wrap;gap:12px}.match-agenda .c-card{margin:0}.match-agenda h2{font-size:17px}.match-agenda small{font-weight:normal}.agenda-game{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;border-top:1px solid var(--border-color,#334155);padding:16px 0}.agenda-game>div{min-width:0}.agenda-game h3,.agenda-game p{overflow-wrap:anywhere}.agenda-game h3{font-size:15px}.agenda-game p{font-size:13px}.agenda-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.agenda-actions form{margin:0}.agenda-actions .c-muted{font-size:12px}</style>
