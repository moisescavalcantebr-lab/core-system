<?php
$transferId=(int)($_GET['transfer_id']??0);$q=$pdo->prepare('SELECT t.*,u.name AS actor_name FROM finance_team_credit_transfers t LEFT JOIN project_users u ON u.id=t.actor_user_id WHERE t.id=?');$q->execute([$transferId]);$transfer=$q->fetch(PDO::FETCH_ASSOC);
if(!$transfer){http_response_code(404);exit('Transferencia nao encontrada.');}
$title='Historico da transferencia';ob_start();
?>
<div class="c-page"><?php financeRenderNavigation($pdo,'time_elenco.php'); ?>
 <div class="c-page-header"><h1 class="c-page-title">Historico da transferencia</h1><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_caixas.php">Voltar as transferencias</a></div>
 <div class="c-page-content"><article class="c-card">
  <h2><?= htmlspecialchars($transfer['from_player_name']) ?> → <?= htmlspecialchars($transfer['to_player_name']) ?></h2><p><strong><?= financeMoney((float)$transfer['amount']) ?></strong> · <?= $transfer['status']==='active'?'Confirmada':'Cancelada' ?> · <?= htmlspecialchars($transfer['movement_date']) ?></p>
  <p>Registrado por: <?= htmlspecialchars($transfer['actor_name']??('Responsavel #'.$transfer['actor_user_id'])) ?></p><p>Motivo: <?= htmlspecialchars($transfer['reason']) ?></p><p class="c-muted">Transferencia de credito entre jogadores, sem movimentacao de dinheiro no caixa.</p>
  <ul class="transfer-detail-events"><?php $q=$pdo->prepare('SELECT h.*,u.name AS actor_name FROM finance_team_credit_transfer_history h LEFT JOIN project_users u ON u.id=h.actor_user_id WHERE h.transfer_id=? ORDER BY h.id');$q->execute([$transferId]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $event): $before=json_decode($event['before_json'],true,512,JSON_THROW_ON_ERROR);$after=json_decode($event['after_json'],true,512,JSON_THROW_ON_ERROR); ?>
   <li><p><?= htmlspecialchars($event['created_at']) ?> · <?= $event['action']==='created'?'Registrada':'Cancelada' ?> · <?= htmlspecialchars($event['actor_name']??('Responsavel #'.$event['actor_user_id'])) ?></p><p><strong>Motivo:</strong> <?= htmlspecialchars($event['reason']) ?></p><details><summary>Antes e depois</summary><dl><dt>Credito do jogador de origem</dt><dd><?= financeMoney((float)$before['from_balance']) ?> → <?= financeMoney((float)$after['from_balance']) ?></dd><dt>Credito do jogador de destino</dt><dd><?= financeMoney((float)$before['to_balance']) ?> → <?= financeMoney((float)$after['to_balance']) ?></dd></dl></details></li>
  <?php endforeach; ?></ul>
  <?php if($transfer['status']==='active'): ?><form method="post" action="<?= PROJECT_URL ?>/admin/financeiro/time_manage_action.php" class="transfer-detail-cancel" onsubmit="return confirm('Cancelar esta transferencia e devolver o credito ao jogador de origem?');">
   <?= csrf_field() ?><input type="hidden" name="section" value="credit_transfer"><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $transferId ?>"><label for="transferCancelReason">Motivo do cancelamento</label><input id="transferCancelReason" class="c-input" name="reason" required maxlength="500"><button class="c-btn-secondary">Cancelar</button><p class="c-muted">O destino precisa ter credito disponivel para desfazer a transferencia.</p>
  </form><?php endif; ?>
 </article></div>
</div><style>.transfer-detail-events{padding-left:20px}.transfer-detail-events li{margin:16px 0}.transfer-detail-events p{overflow-wrap:anywhere}.transfer-detail-events dd{margin:5px 0 12px}.transfer-detail-cancel{display:grid;gap:10px;margin-top:20px}.transfer-detail-cancel button{justify-self:start}.transfer-detail-cancel input{width:100%;min-width:0;box-sizing:border-box}.c-page h2{overflow-wrap:anywhere}</style>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
