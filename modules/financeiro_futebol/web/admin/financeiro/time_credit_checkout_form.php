<?php
// Only the administrative new-entry form renders this addon enhancement.
$creditBalances=[];foreach(financeTeamPlayers($pdo) as $creditPlayer)$creditBalances[(int)$creditPlayer['id']]=financeTeamCreditBalance($pdo,(int)$creditPlayer['id']);
?>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const form=document.querySelector('.finance-entry-form'),method=form.querySelector('[name=payment_method]'),creditOption=method.querySelector('[value=player_credit]');
 const type=document.getElementById('financeType'),kind=document.getElementById('teamPartyKind'),player=document.getElementById('teamPlayer'),category=document.getElementById('financeCategory'),status=document.getElementById('financeStatus');
 const amount=form.elements.amount,paid=form.elements.paid_at,due=form.elements.due_date,account=form.elements.account_id,receipt=form.elements.receipt,tags=form.elements.tags;
 const balances=<?= json_encode($creditBalances,JSON_THROW_ON_ERROR) ?>,money=new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'});
 const note=document.createElement('p');note.id='financePlayerCreditBalance';note.className='finance-flow-note';note.setAttribute('role','status');document.getElementById('teamPlayerGroup').appendChild(note);
 const paidOption=status.querySelector('[value=paid]'),pendingOption=status.querySelector('[value=pending]'),paidText=paidOption.textContent,flow=document.getElementById('financeCashFlowNote'),flowText=flow.textContent,submit=form.querySelector('[type=submit]'),submitText=submit.textContent;
 const incomeOption=type.querySelector('[value=income]'),incomeText=incomeOption.textContent,typeLabel=document.querySelector('#financeTypeGroup label'),typeLabelText=typeLabel.textContent;
 const oldMax=amount.getAttribute('max');let syncing=false;
 function sync(){
  if(syncing)return;syncing=true;
  const simple=(category.selectedOptions[0]?.dataset.model||'simple')==='simple',eligible=type.value==='income'&&kind.value==='player'&&!!player.value&&simple;
  creditOption.hidden=!eligible;creditOption.disabled=!eligible;
  if(!eligible&&method.value==='player_credit')method.value='';
  const using=method.value==='player_credit',available=Number(balances[player.value]||0);
  note.hidden=!eligible;note.textContent='Credito disponivel: '+money.format(available/100)+(using?'. O valor sera descontado do jogador, sem outra movimentacao no caixa.':'');
  for(const field of [account,receipt,tags])if(field){field.disabled=using;field.closest('.c-form-group').hidden=using;}
  if(using)status.value='paid';status.dispatchEvent(new Event('change'));
  pendingOption.disabled=using;paidOption.textContent=using?'Pago com credito':paidText;
  incomeOption.textContent=using?'Pagamento ao time com credito':incomeText;typeLabel.textContent=using?'Operação':typeLabelText;
  if(using){document.getElementById('financePaidAtLabel').textContent='Data de utilizacao do credito';document.getElementById('financeModelHint').style.display='none';}
  due.disabled=using;due.required=!using&&status.value!=='paid';document.getElementById('financeDueDateGroup').style.display=using?'none':'';
  paid.required=status.value==='paid';
  if(using)amount.max=(available/100).toFixed(2);else if(oldMax===null)amount.removeAttribute('max');else amount.setAttribute('max',oldMax);
  amount.setCustomValidity(using&&Math.round(Number(amount.value||0)*100)>available?'O valor ultrapassa o credito disponivel do jogador.':'');
  flow.textContent=using?'Este pagamento utiliza credito ja recebido: reduz a reserva do jogador e aumenta o saldo livre do time. O caixa total permanece igual.':flowText;
  submit.textContent=using?'Confirmar pagamento com credito':submitText;
  syncing=false;form.dispatchEvent(new Event('finance:updated'));
 }
 for(const field of [type,kind,player,category,method,status])field.addEventListener('change',sync);
 amount.addEventListener('input',sync);sync();
});
</script>
