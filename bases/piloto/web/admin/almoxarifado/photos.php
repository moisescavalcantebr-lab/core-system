<dialog class="epi-photo-dialog"><button type="button" class="c-btn-secondary" aria-label="Fechar imagem">Fechar</button><img alt="Foto ampliada do EPI"></dialog>
<script>
(()=>{
const dialog=document.querySelector('.epi-photo-dialog');
document.querySelectorAll('a[data-epi-photo]').forEach(link=>link.addEventListener('click',event=>{
 if(!dialog||typeof dialog.showModal!=='function'||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
 event.preventDefault();dialog.querySelector('img').src=link.href;dialog.showModal();
}));
if(dialog){dialog.querySelector('button').addEventListener('click',()=>dialog.close());dialog.addEventListener('click',e=>{if(e.target===dialog)dialog.close();});dialog.addEventListener('close',()=>dialog.querySelector('img').removeAttribute('src'));}
document.querySelectorAll('[data-epi-preview]').forEach(input=>{
 let url;input.addEventListener('change',()=>{if(url)URL.revokeObjectURL(url);const preview=document.getElementById(input.dataset.epiPreview);preview.hidden=true;preview.removeAttribute('src');const file=input.files[0];if(file&&['image/jpeg','image/png','image/webp'].includes(file.type)){url=URL.createObjectURL(file);preview.src=url;preview.hidden=false;}});
});
})();
</script>
