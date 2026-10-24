<?php
$creditId=(int)($_GET['credit_id']??0);
$q=$pdo->prepare('SELECT m.*,u.name AS actor_name FROM finance_team_credit_movements m LEFT JOIN project_users u ON u.id=m.actor_user_id WHERE m.id=?');$q->execute([$creditId]);$movement=$q->fetch(PDO::FETCH_ASSOC);
if(!$movement){http_response_code(404);exit('Registro de credito nao encontrado.');}
$title='Historico do credito';ob_start();
?>
<div class="c-page"><?php financeRenderNavigation($pdo,'time_elenco.php'); ?>
 <div class="c-page-header"><h1 class="c-page-title">Historico do credito</h1><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_creditos.php">Voltar aos creditos</a></div>
 <div class="c-page-content"><article class="c-card">
  <h2><?= htmlspecialchars($movement['player_name']) ?></h2><p><?= ['deposit'=>'Credito recebido','use'=>'Credito utilizado','refund'=>'Credito devolvido'][$movement['kind']] ?> · <strong><?= financeMoney((float)$movement['amount']) ?></strong> · <?= $movement['status']==='active'?'Confirmado':'Cancelado' ?></p>
  <p>Data: <?= htmlspecialchars($movement['movement_date']) ?> · Registrado por: <?= htmlspecialchars($movement['actor_name']??('Responsavel #'.$movement['actor_user_id'])) ?></p>
  <?php if($movement['charge_id']): ?><p><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_cobrancas.php?charge_id=<?= (int)$movement['charge_id'] ?>">Ver cobranca</a></p><?php endif; ?>
  <?php if($movement['entry_id']): ?><p><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_elenco.php?entry_id=<?= (int)$movement['entry_id'] ?>">Ver lancamento no caixa</a></p><?php endif; ?>
  <ul class="credit-detail-events"><?php $history=$pdo->prepare('SELECT h.*,u.name AS actor_name FROM finance_team_credit_history h LEFT JOIN project_users u ON u.id=h.actor_user_id WHERE h.movement_id=? ORDER BY h.id');$history->execute([$creditId]);foreach($history->fetchAll(PDO::FETCH_ASSOC) as $event): ?>
   <li><p><?= htmlspecialchars($event['created_at']) ?> · <?= htmlspecialchars(['created'=>'Registrado','canceled'=>'Cancelado'][$event['action']]??$event['action']) ?> · <?= htmlspecialchars($event['actor_name']??('Responsavel #'.$event['actor_user_id'])) ?></p><?php if($event['reason']): ?><p><strong>Motivo:</strong> <?= htmlspecialchars($event['reason']) ?></p><?php endif; ?></li>
  <?php endforeach; ?></ul>
  <?php if($movement['kind']==='use'&&$movement['status']==='active'): ?>
   <form method="post" action="<?= PROJECT_URL ?>/admin/financeiro/time_manage_action.php" class="credit-detail-cancel" onsubmit="return confirm('Cancelar o uso, devolver o credito ao jogador e reabrir a cobranca?');">
    <?= csrf_field() ?><input type="hidden" name="section" value="credit"><input type="hidden" name="action" value="cancel_use"><input type="hidden" name="id" value="<?= $creditId ?>"><label for="creditCancelReason">Motivo do cancelamento</label><input id="creditCancelReason" name="reason" class="c-input" required maxlength="500"><button class="c-btn-secondary">Cancelar</button>
   </form>
  <?php endif; ?>
 </article></div>
</div><style>.credit-detail-cancel{display:grid;gap:10px;margin-top:18px}.credit-detail-cancel button{justify-self:start}.credit-detail-events{padding-left:20px}.credit-detail-events li{margin:14px 0}.credit-detail-events p{overflow-wrap:anywhere}.credit-detail-cancel input{width:100%;box-sizing:border-box;min-width:0}</style>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
