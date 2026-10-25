<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/helpers.php';requireProjectRole(['ADMIN','FINANCE']);
if(!financeTeamEnabled()){http_response_code(404);exit;}financeEnsureEntryMetaSchema($pdo);
$players=financeTeamPlayers($pdo);$balances=[];foreach($players as $player)$balances[(int)$player['id']]=financeTeamCreditBalance($pdo,(int)$player['id']);
$transfers=$pdo->query('SELECT * FROM finance_team_credit_transfers ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
$title='Transferencias entre jogadores';ob_start();
?>
<div class="c-page player-transfers">
 <?php financeRenderNavigation($pdo,'time_caixas.php'); ?>
 <div class="c-page-header"><div><h1 class="c-page-title">Transferencias entre jogadores</h1><p class="transfer-muted">Transfira credito disponivel de um jogador para outro.</p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_creditos.php">Ver creditos</a></div>
 <div class="c-page-content">
  <section class="c-card finance-form-panel"><h2>Nova transferencia</h2><p class="transfer-muted">O credito sai do jogador de origem e entra no destino. O caixa e o total de creditos do time permanecem iguais.</p>
   <form method="post" action="<?= PROJECT_URL ?>/admin/financeiro/time_manage_action.php" class="football-form football-form-embedded" id="playerTransferForm" onsubmit="return confirm('Confirmar a transferencia de credito entre os jogadores selecionados?');">
    <?= csrf_field() ?><input type="hidden" name="section" value="credit_transfer"><input type="hidden" name="action" value="transfer"><input type="hidden" name="request_key" value="<?= bin2hex(random_bytes(32)) ?>">
    <div class="transfer-grid c-form-grid"><?php foreach(['from_player_id'=>'Jogador de origem','to_player_id'=>'Jogador de destino'] as $key=>$label): ?><div class="c-form-group"><label for="<?= $key ?>"><?= $label ?></label><select id="<?= $key ?>" name="<?= $key ?>" class="c-input" required><option value="">Selecione o jogador</option><?php foreach($players as $player): ?><option value="<?= (int)$player['id'] ?>"><?= htmlspecialchars($player['name']) ?><?= $player['status']!=='active'?' (inativo)':'' ?></option><?php endforeach; ?></select><p class="transfer-balance" id="<?= $key ?>_balance" role="status">Selecione para consultar o saldo.</p></div><?php endforeach; ?></div>
    <div class="transfer-grid c-form-grid"><div class="c-form-group"><label for="transferAmount">Valor</label><input id="transferAmount" name="amount" type="number" class="c-input" min="0.01" max="9999999999.99" step="0.01" required></div><div class="c-form-group"><label for="transferDate">Data da transferencia</label><input id="transferDate" name="movement_date" type="date" class="c-input" required></div></div>
    <div class="c-form-group"><label for="transferReason">Motivo da transferencia</label><textarea id="transferReason" name="reason" class="c-input" rows="3" maxlength="500" required></textarea></div>
    <button class="c-btn-secondary" type="submit">Confirmar transferencia</button>
   </form>
  </section>
  <section class="c-card"><h2>Transferencias recentes</h2><?php if(!$transfers): ?><p class="transfer-muted transfer-empty">Nenhuma transferencia entre jogadores registrada.</p><?php endif; ?>
   <?php foreach($transfers as $transfer): ?><article class="transfer-row"><div class="transfer-row-top"><div><strong><?= htmlspecialchars($transfer['from_player_name']) ?> <span class="transfer-arrow" aria-label="para">→</span> <?= htmlspecialchars($transfer['to_player_name']) ?></strong><p class="transfer-muted"><?= htmlspecialchars($transfer['movement_date']) ?> · <?= $transfer['status']==='active'?'Confirmada':'Cancelada' ?></p></div><strong class="transfer-amount <?= $transfer['status']==='canceled'?'transfer-canceled':'' ?>"><?= financeMoney((float)$transfer['amount']) ?></strong></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_elenco.php?transfer_id=<?= (int)$transfer['id'] ?>">Ver registro</a></article><?php endforeach; ?>
  </section>
 </div>
</div>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const f=document.getElementById('playerTransferForm'),from=f.elements.from_player_id,to=f.elements.to_player_id,amount=f.elements.amount,balances=<?= json_encode($balances,JSON_THROW_ON_ERROR) ?>,money=new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'});
 const sync=()=>{
  for(const option of to.options)if(option.value){option.disabled=option.value===from.value;option.hidden=option.disabled;}
  if(to.value&&to.value===from.value)to.value='';
  for(const field of [from,to])document.getElementById(field.name+'_balance').textContent=field.value?'Credito disponivel: '+money.format(Number(balances[field.value]||0)/100):'Selecione para consultar o saldo.';
  const available=Number(balances[from.value]||0);amount.max=(available/100).toFixed(2);amount.setCustomValidity(from.value&&Math.round(Number(amount.value||0)*100)>available?'Credito insuficiente no jogador de origem.':'');
 };
 from.addEventListener('change',sync);to.addEventListener('change',sync);amount.addEventListener('input',sync);sync();
});
</script>
<style>
.player-transfers .c-page-content{display:grid;gap:16px}.player-transfers .c-page-content>.c-card{margin:0}.player-transfers .c-page-header{gap:16px;flex-wrap:wrap;align-items:center}.player-transfers h2{font-size:16px;margin:0 0 10px}.transfer-muted{color:var(--text-secondary,#94a3b8);font-size:12px;line-height:1.6;margin:6px 0 0}.transfer-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.player-transfers form{display:grid;gap:16px;margin-top:20px}.player-transfers label{display:block;font-size:12px;margin-bottom:7px}.player-transfers .c-input{width:100%;min-width:0;box-sizing:border-box}.player-transfers button{justify-self:start}.transfer-balance{font-size:12px;color:var(--text-secondary,#94a3b8);margin:8px 0 0}.transfer-row{border-top:1px solid var(--border-color,#334155);padding:16px 0}.transfer-row:last-child{padding-bottom:0}.transfer-row-top{display:flex;justify-content:space-between;gap:16px;margin-bottom:12px}.transfer-row-top>div{min-width:0;overflow-wrap:anywhere}.transfer-arrow{color:var(--text-secondary,#94a3b8);padding:0 5px}.transfer-amount{white-space:nowrap;font-size:18px}.transfer-canceled{text-decoration:line-through;color:var(--text-secondary,#94a3b8)}.transfer-empty{padding:16px 0}@media(max-width:600px){.transfer-grid{grid-template-columns:minmax(0,1fr)}.transfer-row-top{flex-direction:column;gap:8px}.player-transfers .c-page-title{font-size:22px}}
</style>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
