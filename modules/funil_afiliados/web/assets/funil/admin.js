document.querySelectorAll('[data-link-path]').forEach(field=>{field.value=new URL(field.dataset.linkPath,location.origin).href;});
document.querySelectorAll('[data-copy-link]').forEach(button=>button.addEventListener('click',async()=>{
  const status=document.querySelector('[data-copy-status]');
  try{await navigator.clipboard.writeText(new URL(button.dataset.copyLink,location.origin).href);status.textContent='Link copiado.';}
  catch{status.textContent='Selecione o endereço acima para copiar.';}
}));
