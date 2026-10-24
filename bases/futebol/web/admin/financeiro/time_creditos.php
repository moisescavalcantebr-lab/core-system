<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
require __DIR__.'/helpers.php';
requireProjectRole(['ADMIN','FINANCE']);
if(!financeTeamEnabled()){http_response_code(404);exit;}
financeEnsureEntryMetaSchema($pdo);
$players=financeTeamPlayers($pdo);$creditTotal=0;$playersWithCredit=0;
foreach($players as &$player){$player['credit_cents']=financeTeamCreditBalance($pdo,(int)$player['id']);$creditTotal+=$player['credit_cents'];if($player['credit_cents']>0)$playersWithCredit++;}unset($player);
$title='Creditos dos jogadores';ob_start();
?>
<div class="c-page team-credit-page">
 <?php financeRenderNavigation($pdo,'time_creditos.php'); ?>
 <div class="c-page-header">
  <div><h1 class="c-page-title">Creditos dos jogadores</h1><p class="credit-muted">Saldos do elenco e utilizacoes de credito</p></div>
  <div class="credit-header-actions"><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/create.php?mode=player_credit">Adicionar credito</a><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/index.php">Voltar</a></div>
 </div>
 <div class="c-page-content">
  <div class="credit-summary">
   <div class="c-card credit-summary-total"><span>Credito disponivel do elenco</span><strong><?= financeMoney($creditTotal/100) ?></strong><small>Valor ja incluido no caixa</small></div>
   <div class="c-card"><span>Jogadores com credito</span><strong><?= $playersWithCredit ?></strong><small>Com saldo para utilizar</small></div>
   <div class="c-card"><span>Jogadores cadastrados</span><strong><?= count($players) ?></strong><small>Elenco acompanhado</small></div>
  </div>
  <section class="c-card credit-balances">
   <div class="credit-section-heading"><div><h2>Saldo por jogador</h2><p class="credit-muted">Receber credito movimenta o caixa. Utilizar credito quita uma cobranca sem outra entrada.</p></div><span class="credit-count"><?= count($players) ?> jogadores</span></div>
   <div class="credit-player-grid">
    <?php foreach($players as $player): $nameParts=preg_split('/\s+/u',trim($player['name']));$initials=mb_substr($nameParts[0]??'',0,1).(count($nameParts)>1?mb_substr(end($nameParts),0,1):''); ?>
     <div class="credit-player <?= $player['credit_cents']>0?'has-credit':'' ?>">
      <span class="credit-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper($initials)) ?></span>
      <div><span class="credit-player-name"><?= htmlspecialchars($player['name']) ?></span><strong><?= financeMoney($player['credit_cents']/100) ?></strong></div>
     </div>
    <?php endforeach; ?>
   </div>
   <?php if(!$players): ?><p class="credit-muted">Nenhum jogador cadastrado.</p><?php endif; ?>
   <p class="credit-footnote">Devolucoes movimentam o caixa depois de realizadas pelo responsavel. Creditos anteriores a esta atualizacao nao sao conciliados automaticamente.</p>
  </section>
  <?php $creditDepositOnly=false;require __DIR__.'/time_credit_form.php'; ?>
  <section class="c-card credit-movements">
   <div class="credit-section-heading"><div><h2>Movimentos recentes</h2><p class="credit-muted">Recebimentos, utilizacoes e devolucoes</p></div></div>
   <?php $movements=$pdo->query('SELECT * FROM finance_team_credit_movements ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC); ?>
   <?php if(!$movements): ?><p class="credit-empty">Nenhum movimento registrado.</p><?php endif; ?>
   <?php foreach($movements as $row): ?>
    <article class="credit-movement <?= $row['status']==='active'?'':'is-canceled' ?>">
     <div class="credit-movement-top"><div><strong class="credit-movement-name"><?= htmlspecialchars($row['player_name']) ?></strong><div class="credit-movement-meta"><span class="credit-kind credit-kind-<?= htmlspecialchars($row['kind']) ?>"><?= ['deposit'=>'Credito recebido','use'=>'Credito utilizado','refund'=>'Credito devolvido'][$row['kind']] ?></span><time><?= htmlspecialchars($row['movement_date']) ?></time><span class="credit-status"><?= $row['status']==='active'?'Confirmado':'Cancelado' ?></span></div></div><strong class="credit-movement-amount"><?= financeMoney((float)$row['amount']) ?></strong></div>
     <div class="credit-movement-actions">
      <?php if($row['entry_id']): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_elenco.php?entry_id=<?= (int)$row['entry_id'] ?>">Registro e cancelamento</a>
      <?php else: ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_cobrancas.php?charge_id=<?= (int)$row['charge_id'] ?>">Cobranca #<?= (int)$row['charge_id'] ?></a>
       <?php if($row['status']==='active'): ?>
        <details class="credit-cancel"><summary class="c-btn-secondary">Cancelar uso</summary><form method="post" action="<?= PROJECT_URL ?>/admin/financeiro/time_manage_action.php" onsubmit="return confirm('Desfazer a quitacao e devolver o credito ao jogador?');">
         <?= csrf_field() ?><input type="hidden" name="section" value="credit"><input type="hidden" name="action" value="cancel_use"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><label for="creditCancel<?= (int)$row['id'] ?>">Motivo do cancelamento</label><input id="creditCancel<?= (int)$row['id'] ?>" name="reason" class="c-input" required maxlength="500"><button class="c-btn-secondary">Cancelar uso do credito</button>
        </form></details>
       <?php endif; ?>
      <?php endif; ?>
     </div>
    </article>
   <?php endforeach; ?>
  </section>
  <details class="c-card credit-history"><summary>Historico dos creditos <span class="credit-muted">· 100 eventos recentes</span></summary><ul>
   <?php foreach($pdo->query('SELECT * FROM finance_team_credit_history ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC) as $event): ?><li><div><strong><?= htmlspecialchars(['created'=>'Registrado','canceled'=>'Cancelado'][$event['action']]??$event['action']) ?></strong><time class="credit-muted"><?= htmlspecialchars($event['created_at']) ?></time></div><p class="credit-muted">Movimento #<?= (int)$event['movement_id'] ?> · Responsavel #<?= (int)$event['actor_user_id'] ?></p><?php if($event['reason']): ?><p><?= htmlspecialchars($event['reason']) ?></p><?php endif; ?></li><?php endforeach; ?>
  </ul></details>
 </div>
</div>
<style>
.team-credit-page{--credit-border:var(--border-color,#334155);--credit-muted:var(--text-secondary,#94a3b8)}
.team-credit-page .c-page-content{display:grid;gap:16px}.team-credit-page .c-page-content>.c-card{margin:0}.team-credit-page .c-page-header{gap:16px;flex-wrap:wrap;align-items:center}
.credit-header-actions,.credit-section-heading{display:flex;align-items:center;justify-content:space-between;gap:12px}.credit-header-actions{flex-wrap:wrap}.credit-muted{color:var(--credit-muted);font-size:13px;line-height:1.6;margin:5px 0 0}
.credit-summary{display:grid;grid-template-columns:1.4fr 1fr 1fr;gap:12px}.credit-summary .c-card{display:flex;flex-direction:column;gap:6px;margin:0;padding:18px;min-width:0}.credit-summary span,.credit-summary small{color:var(--credit-muted);font-size:12px}.credit-summary strong{font-size:26px;line-height:1.3}.credit-summary-total{border-top:3px solid var(--accent-color,#d6aa64)}
.credit-section-heading{align-items:flex-start;margin-bottom:18px}.credit-section-heading h2{font-size:16px;margin:0}.credit-count{font-size:12px;white-space:nowrap;border:1px solid var(--credit-border);border-radius:20px;padding:5px 10px;color:var(--credit-muted)}
.credit-player-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.credit-player{display:flex;align-items:center;gap:10px;padding:12px;border:1px solid var(--credit-border);border-radius:8px;min-width:0}.credit-avatar{width:34px;height:34px;flex:0 0 34px;display:grid;place-items:center;border-radius:50%;background:rgba(148,163,184,.1);color:var(--credit-muted);font-size:11px;font-weight:700}.credit-player>div{min-width:0}.credit-player-name{display:block;font-size:12px;line-height:1.5;overflow-wrap:anywhere}.credit-player strong{display:block;color:var(--credit-muted);font-size:16px;line-height:1.6}.credit-player.has-credit{border-color:rgba(52,211,153,.35);background:rgba(52,211,153,.04)}.credit-player.has-credit strong{color:var(--success-color,#34d399)}.credit-player.has-credit .credit-avatar{color:var(--success-color,#34d399);background:rgba(52,211,153,.1)}
.credit-footnote{font-size:12px;line-height:1.6;color:var(--credit-muted);margin:16px 0 0}.credit-empty{padding:18px 0;color:var(--credit-muted)}
.credit-movement{padding:16px 0;border-top:1px solid var(--credit-border)}.credit-movement:last-child{padding-bottom:0}.credit-movement-top{display:flex;justify-content:space-between;align-items:flex-start;gap:16px}.credit-movement-name{font-size:14px;overflow-wrap:anywhere}.credit-movement-meta{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin-top:8px;color:var(--credit-muted);font-size:12px}.credit-kind{font-size:11px;padding:4px 8px;border-radius:20px;background:rgba(148,163,184,.1)}.credit-kind-deposit{color:var(--success-color,#34d399);background:rgba(52,211,153,.09)}.credit-kind-use{color:var(--text-primary,#e2e8f0)}.credit-kind-refund{color:var(--accent-color,#d6aa64)}.credit-movement-amount{font-size:18px;white-space:nowrap}.credit-movement.is-canceled .credit-movement-amount{color:var(--credit-muted);text-decoration:line-through}.credit-movement-actions{display:flex;flex-wrap:wrap;align-items:flex-start;gap:8px;margin-top:12px}.credit-movement-actions a{text-decoration:none}.credit-cancel[open]{flex-basis:100%}.credit-cancel summary{cursor:pointer;width:fit-content}.credit-cancel form{display:grid;gap:10px;margin-top:12px;max-width:560px}.credit-cancel button{justify-self:start}.credit-cancel label{font-size:12px}
.team-credit-page input,.team-credit-page select{min-width:0;max-width:100%;box-sizing:border-box}.team-credit-page p{overflow-wrap:anywhere}.team-credit-page summary{cursor:pointer}.credit-history ul{list-style:none;padding:0;margin:16px 0 0}.credit-history li{border-top:1px solid var(--credit-border);padding:12px 0;font-size:12px;overflow-wrap:anywhere}.credit-history li>div{display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px}.credit-history li p{margin:6px 0 0}
@media(max-width:1000px){.credit-player-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}@media(max-width:680px){.credit-summary{grid-template-columns:repeat(2,minmax(0,1fr))}.credit-summary-total{grid-column:1/-1}.credit-summary strong{font-size:23px}.credit-player-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.credit-player{padding:10px;gap:8px}.credit-avatar{display:none}.credit-section-heading{flex-wrap:wrap}.credit-movement-top{gap:10px}.credit-movement-amount{font-size:16px}.credit-header-actions{width:100%}.credit-summary .c-card{padding:14px}}
</style>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
