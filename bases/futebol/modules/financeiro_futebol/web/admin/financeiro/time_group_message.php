<?php
// Included by the authorized group page. Preparing/copying text never changes charges.
if(!defined('PROJECT_PATH')){http_response_code(404);exit;}
$messageRows=[];
if($plan){foreach($plan['players'] as $player)$messageRows[]=['name'=>$player['name'],'due'=>financeTeamCents($player['amount']),'total'=>financeTeamCents($player['amount'])];}
else{foreach($items as $item){if($item['status']==='canceled'||financeTeamChargeInReview($pdo,(int)$item['id']))continue;$total=financeTeamCents($item['total_amount']);$messageRows[]=['name'=>$item['beneficiary_name'],'total'=>$total,'due'=>max(0,$total-financeTeamCents($item['received_amount'])),'review'=>$item['review_label']??financeTeamProofLabel($pdo,(int)$item['id'])];}}
$messageContext=$plan??$batch;
$messageData=['match'=>financeTeamActivityMessageLabel($pdo,$messageContext),'preview'=>(bool)$plan,'title'=>($plan??$batch)['title'],'date'=>($plan??$batch)['due_date'],'rows'=>$messageRows];
$messagePix=financeCorePixSettings();
?>
<section class="c-card team-group-message" id="teamGroupMessage">
 <h3><?= !empty($messageSingle)?'Mensagem para WhatsApp':'Lista para WhatsApp' ?></h3><p class="c-muted">Confira a chave e o titular antes de compartilhar. Copiar a lista nao envia mensagens nem confirma pagamentos.</p>
 <?php if($plan): ?><p class="c-muted">Esta e uma previa. As cobrancas so serao registradas ao confirmar a distribuicao acima.</p><?php else: ?><p class="c-muted">A lista mostra o saldo em aberto; pagamentos parciais ja foram descontados e cobrancas canceladas ficam de fora. Reabra esta pagina para atualizar os pagamentos.</p><?php endif; ?>
 <div class="c-form-grid">
  <div class="c-form-group"><label for="groupMessagePix">Chave Pix do time</label><input id="groupMessagePix" class="c-input" maxlength="255" value="<?= htmlspecialchars($messagePix['upgrade_pix_key']??'') ?>"></div>
  <div class="c-form-group"><label for="groupMessageHolder">Titular do Pix</label><input id="groupMessageHolder" class="c-input" maxlength="150" value="<?= htmlspecialchars($messagePix['upgrade_pix_holder']??'') ?>"></div>
 </div>
 <label for="groupMessageWhatsapp">WhatsApp para enviar o comprovante</label><input id="groupMessageWhatsapp" class="c-input" type="tel" maxlength="30" placeholder="DDD + numero do responsavel" value="<?= htmlspecialchars($messageContext['receipt_whatsapp']??'') ?>">
 <label for="groupMessageInstructions">Instrucoes para pagamento</label><textarea id="groupMessageInstructions" class="c-input" rows="2" maxlength="500">Envie o comprovante ao responsavel e informe seu nome para identificar o pagamento.</textarea>
 <p class="c-muted">Esses ajustes valem apenas para o texto desta pagina; nao alteram as configuracoes do Pix.</p>
 <label for="groupMessageFilter">Incluir na lista<select class="c-input" id="groupMessageFilter"><option value="pending">Somente pagamentos pendentes</option><option value="waiting">Aguardando conferência</option><option value="all">Todos os registros ativos</option></select></label>
 <fieldset id="groupMessagePlayers"><legend>Jogadores para copiar</legend><?php foreach($messageRows as$i=>$r):$waiting=($r['review']??'')==='Aguardando conferencia'; ?><label style="display:block;padding:6px 0" data-message-row="<?= $i ?>"><input type="checkbox" data-message-index="<?= $i ?>" <?= $r['due']>0&&!$waiting?'checked':'' ?>> <?= htmlspecialchars($r['name']) ?> · <?= $waiting?'Aguardando conferência':($r['due']===0?'Quitado':financeMoney($r['due']/100)) ?></label><?php endforeach; ?></fieldset>
 <label for="groupMessageText">Texto pronto para copiar</label><textarea id="groupMessageText" class="c-input" rows="14" readonly spellcheck="false"></textarea>
 <div class="c-page-actions"><button type="button" class="c-btn-secondary" id="groupMessageCopy">Copiar para WhatsApp</button><span id="groupMessageStatus" role="status" aria-live="polite"></span></div>
</section>
<style>.team-group-message [hidden]{display:none!important}.team-group-message{display:grid;gap:12px}.team-group-message .c-input{box-sizing:border-box;width:100%;min-width:0}.team-group-message .c-form-grid>*{min-width:0}.team-group-message #groupMessageText{font:inherit;line-height:1.6;white-space:pre-wrap;overflow-wrap:anywhere}.team-group-message label{font-size:12px}.team-group-message .c-page-actions{display:flex;gap:12px;flex-wrap:wrap;align-items:center}</style>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const data=<?= json_encode($messageData,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
 const whatsapp=document.getElementById('groupMessageWhatsapp'),pix=document.getElementById('groupMessagePix'),holder=document.getElementById('groupMessageHolder'),instructions=document.getElementById('groupMessageInstructions'),text=document.getElementById('groupMessageText'),status=document.getElementById('groupMessageStatus');
 const money=cents=>new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}).format(cents/100),plain=value=>String(value).replace(/[\r\n\t*_~`]+/g,' ').replace(/\s+/g,' ').trim();
 const filter=document.getElementById('groupMessageFilter'),boxes=[...document.querySelectorAll('[data-message-index]')];
 const waiting=row=>row.review==='Aguardando conferencia';
 const matches=row=>filter.value==='all'||(filter.value==='waiting'?row.due>0&&waiting(row):row.due>0&&!waiting(row));
 const visibleRows=()=>data.rows.filter((row,i)=>matches(row)&&boxes[i].checked);
 const update=()=>{let due=0;const lines=['*'+plain(data.title)+'*'];if(data.match)lines.push('Partida: '+plain(data.match));if(data.preview)lines.push('PREVIA - cobrancas ainda nao registradas.');if(data.date)lines.push('Pagamento ate: '+data.date.split('-').reverse().join('/'));lines.push('');visibleRows().forEach((row,index)=>{due+=row.due;lines.push((index+1)+'. '+plain(row.name)+' - '+(row.due===0?'Quitado':money(row.due)+(row.due<row.total?' (restante)':'')+(row.review?' - '+plain(row.review):'')));});if(!visibleRows().length)lines.push('Nenhum jogador selecionado neste filtro.');lines.push('','*Total em aberto: '+money(due)+'*');if(due>0){if(pix.value.trim()){lines.push('','*Pagamento via Pix*','Chave: '+plain(pix.value));if(holder.value.trim())lines.push('Titular: '+plain(holder.value));}else lines.push('','Chave Pix nao informada. Consulte o responsavel antes de pagar.');if(whatsapp.value.trim())lines.push('','Envie o comprovante para o WhatsApp: '+plain(whatsapp.value),'Informe seu nome e a partida.');if(instructions.value.trim())lines.push('',instructions.value.trim());lines.push('','Pagamento sujeito a confirmacao do responsavel.');}text.value=lines.join('\n');status.textContent='';};
 const syncFilter=()=>{boxes.forEach((box,i)=>{box.closest('[data-message-row]').hidden=!matches(data.rows[i]);});update();};
 filter.addEventListener('change',()=>{boxes.forEach((box,i)=>box.checked=matches(data.rows[i]));syncFilter();});boxes.forEach(box=>box.addEventListener('change',update));syncFilter();
 [pix,holder,instructions,whatsapp].forEach(input=>input.addEventListener('input',update));update();
 document.getElementById('groupMessageCopy').addEventListener('click',async()=>{try{if(!navigator.clipboard?.writeText)throw Error('clipboard');await navigator.clipboard.writeText(text.value);status.textContent='Lista copiada. Cole na conversa do WhatsApp.';}catch{ text.focus();text.select();text.setSelectionRange(0,text.value.length);status.textContent='Texto selecionado. Use Copiar no celular ou Ctrl+C no computador.';}});
});
</script>
