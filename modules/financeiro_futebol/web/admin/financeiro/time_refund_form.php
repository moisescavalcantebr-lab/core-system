<?php
$refundPayments=financeTeamRefundablePayments($pdo);$refundBalances=[];foreach(financeTeamPlayers($pdo) as $refundPlayer)$refundBalances[(int)$refundPlayer['id']]=financeTeamCreditBalance($pdo,(int)$refundPlayer['id']);
?>
<div id="financeRefundFields" class="c-card" hidden>
 <h3 id="financeRefundTitle">Devolucao</h3><p id="financeRefundInfo" class="finance-flow-note" role="status"></p>
 <div id="financeRefundOriginalGroup" class="c-form-group"><label for="financeRefundOriginal">Pagamento original</label><select id="financeRefundOriginal" name="refund_original_id" class="c-input" disabled><option value="">Selecione o pagamento recebido</option>
 <?php foreach($refundPayments as $original): ?><option value="<?= (int)$original['id'] ?>" data-player="<?= (int)$original['party_id'] ?>" data-available="<?= financeTeamCents($original['remaining']) ?>"><?= htmlspecialchars($original['title'].' · '.$original['paid_at'].' · Disponivel: '.financeMoney((float)$original['remaining'])) ?></option><?php endforeach; ?>
 </select></div>
 <div class="c-form-group"><label for="financeRefundReason">Motivo da devolucao</label><textarea id="financeRefundReason" name="refund_reason" class="c-input" rows="3" maxlength="500" disabled></textarea></div>
</div>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const form=document.querySelector('.finance-entry-form'),category=document.getElementById('financeCategory'),player=document.getElementById('teamPlayer'),kind=document.getElementById('teamPartyKind'),status=document.getElementById('financeStatus');
 const box=document.getElementById('financeRefundFields'),source=document.getElementById('financeRefundOriginal'),reason=document.getElementById('financeRefundReason'),amount=form.elements.amount,due=form.elements.due_date,paid=form.elements.paid_at,submit=form.querySelector('[type=submit]');
 const balances=<?= json_encode($refundBalances,JSON_THROW_ON_ERROR) ?>,money=new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}),normalSubmit=submit.textContent,normalPaid=status.querySelector('[value=paid]').textContent;
 let wasRefund=false,syncing=false;
 function sync(){
  if(syncing)return;syncing=true;
  const mode=category.selectedOptions[0]?.dataset.refund||'',active=!!mode,payment=mode==='payment';
  box.hidden=!active;reason.required=active;reason.disabled=!active;source.disabled=!payment;source.required=payment;document.getElementById('financeRefundOriginalGroup').hidden=!payment;
  if(!active){if(wasRefund){wasRefund=false;kind.setCustomValidity('');amount.setCustomValidity('');due.disabled=false;status.querySelector('[value=pending]').disabled=false;status.querySelector('[value=paid]').textContent=normalPaid;submit.textContent=normalSubmit;status.dispatchEvent(new Event('change'));}syncing=false;return;}
  wasRefund=true;status.value='paid';status.querySelector('[value=pending]').disabled=true;status.querySelector('[value=paid]').textContent='Pago — devolucao realizada';due.disabled=true;due.required=false;document.getElementById('financeDueDateGroup').style.display='none';paid.required=true;document.getElementById('financePaidAtGroup').style.display='';document.getElementById('financePaidAtLabel').textContent='Data da devolucao';document.getElementById('financeModelHint').style.display='none';
  kind.setCustomValidity(kind.value==='player'&&player.value?'':'Selecione o jogador que recebera a devolucao.');
  for(const option of source.options)if(option.value){option.disabled=option.dataset.player!==player.value;option.hidden=option.disabled;}
  if(source.selectedOptions[0]?.disabled)source.value='';
  const available=payment?Number(source.selectedOptions[0]?.dataset.available||0):Number(balances[player.value]||0);
  amount.max=(available/100).toFixed(2);amount.setCustomValidity(Math.round(Number(amount.value||0)*100)>available?'O valor ultrapassa o saldo disponivel para devolucao.':'');
  document.getElementById('financeRefundTitle').textContent=payment?'Devolucao de pagamento':'Devolucao de credito';
  document.getElementById('financeRefundInfo').textContent=(payment?'Saldo do pagamento disponivel para devolver: ':'Credito do jogador disponivel para devolver: ')+money.format(available/100)+'. '+(payment?'Reduz o caixa, preservando o recebimento original e o credito do jogador.':'Reduz o caixa e o credito do jogador pelo mesmo valor.');
  document.getElementById('financeCashFlowNote').textContent='Registre somente uma devolucao ja realizada, com justificativa. O historico preserva o responsavel e o valor devolvido.';
  if(form.elements.tags){form.elements.tags.disabled=true;form.elements.tags.closest('.c-form-group').hidden=true;}
  submit.textContent='Registrar devolucao';syncing=false;
 }
 form.addEventListener('finance:updated',sync);source.addEventListener('change',sync);sync();
});
</script>
