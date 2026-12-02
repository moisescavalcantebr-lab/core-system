(() => {
  const compose = document.getElementById('mail-compose');
  const confirm = document.getElementById('mail-confirm-send');
  if (!compose || !confirm) return;
  const dirty = () => {
    confirm.querySelectorAll('button, input[type=checkbox]').forEach(control => { control.disabled = true; });
    const warning = document.getElementById('mail-unsaved-warning');
    if (warning) warning.hidden = false;
  };
  compose.addEventListener('input', dirty);
  compose.addEventListener('change', dirty);
  confirm.addEventListener('submit', () => { confirm.querySelector('button[type=submit]').disabled = true; });
})();

(() => {
// A failed/uncertain write is never retried automatically during this page session.
const mailAutoReadAttempts=new Set();
function mailMarkDisplayedMessage(article,isCurrent=()=>article.isConnected){
  if(!isCurrent())return;
  const form=article.querySelector('form[data-mail-auto-read]');if(!form)return;
  if(document.documentElement.dataset.mailSyncBusy==='yes'){
    if(form.dataset.waitingForSync!=='yes'){form.dataset.waitingForSync='yes';document.addEventListener('mail:sync-finished',()=>{delete form.dataset.waitingForSync;mailMarkDisplayedMessage(article,isCurrent);},{once:true});}
    return;
  }
  const id=Number(form.elements.namedItem('message_id')?.value);
  if(!Number.isSafeInteger(id)||id<=0)return;
  if(mailAutoReadAttempts.has(id)||form.dataset.autoReadAttempted==='yes')return;
  const button=form.querySelector('button[name=operation][value=read]');if(!button||button.disabled)return;
  form.dataset.autoReadAttempted='yes';mailAutoReadAttempts.add(id);form.requestSubmit(button);
}
// Delegation includes message controls loaded into the side-by-side reader.
document.addEventListener('submit',async event=>{
  const form=event.target;
  if(!(form instanceof HTMLFormElement)||!form.matches('[data-mail-remote-action]'))return;
  if(form.dataset.submitting==='yes'){event.preventDefault();return;}
  form.dataset.submitting='yes';form.setAttribute('aria-busy','true');
  const operation=event.submitter?.name==='operation'?event.submitter.value:form.elements.namedItem('operation')?.value;
  if(!['read','unread'].includes(operation))return;
  event.preventDefault();
  const body=new URLSearchParams(new FormData(form));body.set('operation',operation);
  const id=Number(body.get('message_id'));const buttons=[...form.querySelectorAll('button')];buttons.forEach(button=>button.disabled=true);
  let status=form.parentElement.querySelector('[data-mail-read-status]');
  if(!status){status=document.createElement('span');status.dataset.mailReadStatus='';status.setAttribute('role','status');form.parentElement.append(status);}
  status.textContent='Salvando…';
  try{
    const response=await fetch(form.action,{method:'POST',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},body});
    if(!response.ok)throw new Error('Unavailable');const result=await response.json();
    if(Number(result.id)!==id||![0,1].includes(result.is_unread))throw new Error('Unavailable');
    document.querySelectorAll('[data-mail-message-entry]').forEach(entry=>{
      if(Number(entry.dataset.messageId)!==id)return;const link=entry.querySelector('[data-mail-read]');if(!link)return;
      link.classList.toggle('is-unread',result.is_unread===1);const subject=link.querySelector('.mail-row-subject')?.textContent||'';link.setAttribute('aria-label',(result.is_unread?'Não lida: ':'Lida: ')+subject);
    });
    status.textContent=result.is_unread?'Marcada como não lida.':'Marcada como lida.';
    if(result.is_unread===0){
      mailAutoReadAttempts.delete(id);
      document.querySelectorAll('form[data-mail-auto-read]').forEach(current=>{if(Number(current.elements.namedItem('message_id')?.value)===id)current.remove();});
      form.remove();
    }else{mailAutoReadAttempts.delete(id);}
  }catch(error){status.textContent='Não foi possível confirmar a alteração. Atualize a página antes de tentar novamente.';}
  finally{delete form.dataset.submitting;form.removeAttribute('aria-busy');buttons.forEach(button=>button.disabled=false);}
});

(() => {
  const reader = document.querySelector('[data-mail-reader]');
  if (!reader || document.querySelector('[data-mail-reading-mode]')?.dataset.mailReadingMode==='full') return;
  const content=reader.querySelector('[data-mail-reader-content]')||reader;
  const layout=reader.closest('.mail-reader-layout');
  const close=document.querySelector('[data-mail-close-reader]');
  let pending;
  document.querySelector('[data-mail-close-reader]')?.addEventListener('click',()=>{pending?.abort();reader.hidden=true;close.hidden=true;layout.classList.remove('has-message');reader.removeAttribute('aria-busy');document.querySelector('[data-mail-read].is-selected')?.focus();});
  document.addEventListener('click', async event => {
      const link=event.target instanceof Element?event.target.closest('[data-mail-read]'):null;
      if(!link||!layout?.contains(link))return;
      if(event.button!==0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      reader.hidden=false;close.hidden=false;layout.classList.add('has-message');
      pending?.abort();const controller=new AbortController();pending=controller;
      document.querySelectorAll('[data-mail-read]').forEach(item=>item.classList.toggle('is-selected',item===link));
      const status=document.createElement('div');status.className='mail-reading-empty';status.textContent='Carregando mensagem…';content.replaceChildren(status);reader.setAttribute('aria-busy','true');
      try {
        const url=new URL(link.href,location.href);url.searchParams.set('preview','1');
        const response=await fetch(url,{credentials:'same-origin',cache:'no-store',signal:controller.signal,headers:{'Accept':'text/html'}});
        if(!response.ok)throw new Error('Unavailable');
        const parsed=new DOMParser().parseFromString(await response.text(),'text/html');const article=parsed.querySelector('article[data-mail-message-preview]');
        if(!article)throw new Error('Unavailable');
        if(controller.signal.aborted)return;
        const displayed=document.importNode(article,true);
        const isCurrent=()=>!controller.signal.aborted&&pending===controller&&displayed.isConnected&&!reader.hidden;
        const htmlFrame=displayed.querySelector('iframe.mail-body-frame');
        if(htmlFrame&&!displayed.querySelector('.mail-body-text'))htmlFrame.addEventListener('load',()=>mailMarkDisplayedMessage(displayed,isCurrent),{once:true});
        content.replaceChildren(displayed);
        if(!htmlFrame||displayed.querySelector('.mail-body-text'))mailMarkDisplayedMessage(displayed,isCurrent);
        if(matchMedia('(max-width: 1200px)').matches)reader.scrollIntoView({behavior:'smooth',block:'start'});
      } catch(error) {
        if(error.name==='AbortError')return;
        const message=document.createElement('div');message.className='mail-reading-empty';message.textContent='Não foi possível carregar a prévia. ';
        if(new URL(link.href,location.href).searchParams.get('source')==='unified'){message.textContent='Não foi possível carregar a mensagem. Atualize a página e tente novamente.';}
        else{const open=document.createElement('a');open.href=link.href;open.textContent='Abrir mensagem';message.append(open);}content.replaceChildren(message);
      } finally {if(pending===controller)reader.removeAttribute('aria-busy');}
  });
})();

// Full-page and next-message navigation use the same POST after the body has loaded.
if(!document.querySelector('[data-mail-reader]')){
  const mark=()=>document.querySelectorAll('article[data-mail-message-preview]').forEach(article=>mailMarkDisplayedMessage(article));
  if(document.readyState==='complete')mark();else addEventListener('load',mark,{once:true});
}
})();

(() => {
  document.querySelector('[data-mail-account-switch]')?.addEventListener('change',event=>{
    const url=new URL(event.target.value,location.href);
    if(url.origin===location.origin && ['/web/admin/central_contas/messages.php','/web/admin/central_contas/unified.php'].includes(url.pathname))location.assign(url.href);
  });
})();
if(matchMedia('(max-width: 650px)').matches)document.querySelectorAll('.mail-account-accordion').forEach(group=>{group.open=false;});
(() => {
  const form=document.querySelector('[data-mail-sync-all]');
  if(!form)return;
  form.addEventListener('submit',()=>{const button=form.querySelector('button');button.disabled=true;button.textContent='Sincronizando…';form.setAttribute('aria-busy','true');});
  addEventListener('pageshow',()=>{if(document.documentElement.dataset.mailSyncBusy==='yes')return;const button=form.querySelector('button');button.disabled=false;button.textContent='↻ Sincronizar todos';form.removeAttribute('aria-busy');});
})();
(() => {
  const root=document.querySelector('[data-mail-mark-filter]');if(!root)return;
  root.addEventListener('submit',async event=>{
    const form=event.target;if(!(form instanceof HTMLFormElement)||!form.matches('[data-mail-mark-form]'))return;
    const button=event.submitter;if(!button)return;event.preventDefault();
    const body=new FormData(form);body.set('mark',button.value);const entry=form.closest('[data-mail-message-entry]');const status=root.querySelector('[data-mail-mark-status]');
    form.querySelectorAll('button').forEach(b=>b.disabled=true);status.hidden=true;
    try{
      const response=await fetch(form.action,{method:'POST',credentials:'same-origin',headers:{Accept:'application/json'},body});if(!response.ok)throw new Error();
      const result=await response.json();const marks=result.marks;if(!marks||Number(marks.id)!==Number(entry.dataset.messageId))throw new Error();
      for(const field of ['favorite','flagged','pinned']){const enabled=Number(marks['is_'+field])===1;const control=form.querySelector('[data-mark-field="'+field+'"]');control.setAttribute('aria-pressed',String(enabled));control.value=field+':'+Number(!enabled);if(field==='favorite')control.textContent=enabled?'★':'☆';}
      entry.classList.toggle('is-flagged',Number(marks.is_flagged)===1);entry.dataset.pinned=String(Number(marks.is_pinned));
      const filter=root.dataset.mailMarkFilter;if(filter!=='all'&&Number(marks['is_'+filter])!==1)entry.remove();
      else{const list=entry.parentElement;[...list.children].sort((a,b)=>Number(b.dataset.pinned)-Number(a.dataset.pinned)||b.dataset.received.localeCompare(a.dataset.received)||Number(b.dataset.messageId)-Number(a.dataset.messageId)).forEach(row=>list.append(row));}
      if(!root.querySelector('[data-mail-message-entry]')){status.textContent='Nenhuma mensagem nesta seleção.';status.hidden=false;}
    }catch(error){status.textContent='Não foi possível salvar. Atualize a página e tente novamente.';status.hidden=false;}
    finally{form.querySelectorAll('button').forEach(b=>b.disabled=false);}
  });
})();



// One background batch per mailbox view; refreshing the list never navigates or starts another sync.
(() => {
  const form=document.querySelector('[data-mail-auto-sync]');if(!form)return;
  const root=form.closest('.mail-center'),status=root?.querySelector('[data-mail-sync-status]');if(!root||!status)return;
  let running=false,started=false,mutations=0;
  document.addEventListener('submit',event=>{if(event.target instanceof HTMLFormElement&&event.target.matches('[data-mail-mark-form],[data-mail-remote-action]'))mutations++;},true);
  const manual=[...document.querySelectorAll('.mail-menu-footer form[action$="/sync.php"] button,[data-mail-sync-all] button')];
  const setStatus=text=>{status.hidden=false;status.textContent=text;};
  const refresh=async()=>{
    if(document.querySelector('[data-mail-remote-action][aria-busy=true],[data-mail-mark-form] button:disabled'))return false;
    const revision=mutations,current=location.href;
    const response=await fetch(current,{credentials:'same-origin',cache:'no-store',headers:{Accept:'text/html'}});
    if(!response.ok)throw new Error('Listing unavailable');
    const parsed=new DOMParser().parseFromString(await response.text(),'text/html');
    const fresh=parsed.querySelector('.mail-list-pane'),old=root.querySelector('.mail-list-pane');
    if(!fresh||!old)throw new Error('Listing unavailable');
    if(revision!==mutations||location.href!==current||document.querySelector('[data-mail-remote-action][aria-busy=true],[data-mail-mark-form] button:disabled'))return false;
    const selected=old.querySelector('[data-mail-read].is-selected')?.closest('[data-mail-message-entry]')?.dataset.messageId;
    const scroll=old.querySelector('.mail-message-list')?.scrollTop||0;
    const replacement=document.importNode(fresh,true);old.replaceWith(replacement);
    replacement.querySelectorAll('[data-mail-message-entry]').forEach(row=>row.querySelector('[data-mail-read]')?.classList.toggle('is-selected',row.dataset.messageId===selected));
    const list=replacement.querySelector('.mail-message-list');if(list)list.scrollTop=scroll;
    const page=root.querySelector('.mail-pagination'),next=parsed.querySelector('.mail-center .mail-pagination');if(page&&next)page.replaceWith(document.importNode(next,true));
    for(const selector of ['.mail-individual-folders','.mail-unified-folders']){const existing=document.querySelector(selector),updated=parsed.querySelector(selector);if(existing&&updated)existing.replaceWith(document.importNode(updated,true));}
    return true;
  };
  const run=async()=>{
    if(running||started)return;running=true;started=true;
    document.documentElement.dataset.mailSyncBusy='yes';form.setAttribute('aria-busy','true');manual.forEach(button=>button.disabled=true);setStatus('Sincronizando e-mails…');
    try{
      const response=await fetch(form.action,{method:'POST',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},body:new URLSearchParams(new FormData(form))});
      if(!response.ok)throw new Error('Sync unavailable');const payload=await response.json(),result=payload.result;
      if(payload.ok!==true||!result||!['total','updated','pending','failed','processed','deferred'].every(key=>Number.isSafeInteger(result[key])&&result[key]>=0))throw new Error('Invalid sync result');
      if(result.updated>0){
        const refreshed=await refresh();
        let message=refreshed?'E-mails sincronizados.':'E-mails sincronizados. Recarregue a lista para ver as alterações.';
        if(result.pending)message+=' Há mensagens anteriores para carregar; use a sincronização manual para continuar.';
        if(result.failed)message+=' Algumas caixas não puderam ser atualizadas. Confira as conexões.';
        setStatus(message);
      }else if(!result.total)setStatus('Nenhuma caixa conectada para sincronizar.');
      else if(result.failed)setStatus('Não foi possível atualizar as caixas agora. Confira as conexões ou tente a sincronização manual.');
      else setStatus('Atualização recente ou sincronização em andamento. Os limites do provedor foram respeitados.');
    }catch(error){setStatus('Não foi possível concluir a atualização automática. A lista foi preservada; você pode usar a sincronização manual.');}
    finally{running=false;delete document.documentElement.dataset.mailSyncBusy;form.removeAttribute('aria-busy');manual.forEach(button=>button.disabled=false);document.dispatchEvent(new Event('mail:sync-finished'));}
  };
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',run,{once:true});else run();
  addEventListener('pageshow',event=>{if(event.persisted&&!running){started=false;run();}});
})();
