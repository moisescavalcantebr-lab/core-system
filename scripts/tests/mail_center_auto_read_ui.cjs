const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require('playwright');const root=path.resolve(__dirname,'../..');
const script=fs.readFileSync(path.join(root,'web/assets/js/central_contas.js'),'utf8');
const preview=type=>fs.readFileSync(path.join(root,`_deploy/mail-auto-${type}.html`),'utf8');
const list=`<!doctype html><html><body><div class="mail-reader-layout"><button data-mail-close-reader hidden>Voltar</button><section>${[42,43].map(id=>`<div data-mail-message-entry data-message-id="${id}"><a data-mail-read class="is-unread" href="/message.php?id=${id}"><strong class="mail-row-subject">Mensagem ${id}</strong></a></div>`).join('')}</section><aside data-mail-reader hidden><div data-mail-reader-content></div></aside></div></body></html>`;
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});let checks=0;
 async function setup({type='plain',failure='',delay=0,full=false}={}){
  const page=await browser.newPage();const state={writes:[],external:[],errors:[],saveFailure:failure==='save'};page.on('pageerror',e=>state.errors.push(e.message));
  await page.context().route('**/*',async route=>{
   const request=route.request(),url=new URL(request.url());
   if(url.hostname==='example.test'){state.external.push({url:request.url(),headers:request.headers()});return route.fulfill({contentType:'text/html',body:'<!doctype html><title>Destino externo</title><script>window.externalScriptWorks=true</script><p>Destino</p>'});}
   if(url.hostname==='tracker.test')throw Error('External tracker requested');
   if(url.pathname==='/fixture')return route.fulfill({contentType:'text/html',body:full?'<!doctype html><html><body>'+preview(type)+'</body></html>':list});
   if(url.pathname==='/message.php'){
    if(delay&&url.searchParams.get('id')==='42')await new Promise(r=>setTimeout(r,delay));
    if(failure==='load')return route.fulfill({status:503,body:'Unavailable'});
    const body=preview(type).replaceAll('name="message_id" value="42"',`name="message_id" value="${url.searchParams.get('id')}"`);
    try{return await route.fulfill({contentType:'text/html',body});}catch{return;}
   }
   if(url.pathname==='/app/actions/central_contas/message_update.php'){
    const body=new URLSearchParams(request.postData());state.writes.push(body);
    assert.equal(request.method(),'POST');assert.equal(body.get('_csrf'),'synthetic-csrf');assert.equal(body.get('operation'),'read');assert.equal(body.get('return_account'),'0');
    return route.fulfill({status:state.saveFailure?422:200,contentType:'application/json',body:JSON.stringify(state.saveFailure?{error:'Unknown'}:{id:Number(body.get('message_id')),is_unread:0})});
   }
   return route.abort();
  });
  await page.goto('https://mail-center.test/fixture');await page.addScriptTag({content:script});return {page,state};
 }
 try{
  for(const type of ['plain','html'])for(const full of [false,true]){
   const {page,state}=await setup({type,full});if(!full){assert.equal(state.writes.length,0);await page.locator('[data-mail-read]').first().click();}
   await page.getByText('Marcada como lida.',{exact:true}).waitFor();assert.equal(state.writes.length,1);assert.equal(state.writes[0].get('message_id'),'42');
   if(!full)assert.equal(await page.locator('[data-message-id="42"] a.is-unread').count(),0);
   assert.equal(await page.locator('[data-mail-auto-read]').count(),0);assert.equal(state.external.length,0);
   const popupPromise=page.waitForEvent('popup');
   if(type==='plain')await page.locator('.mail-body-text a').first().click();else await page.frameLocator('iframe.mail-body-frame').getByRole('link',{name:'Acessar link HTML'}).click();
   const popup=await popupPromise;await popup.waitForURL(url=>url.hostname==='example.test');await popup.waitForLoadState();assert.equal(await popup.evaluate(()=>window.opener),null);assert.equal(await popup.evaluate(()=>window.externalScriptWorks),true);
   assert.equal(new URL(page.url()).pathname,'/fixture');assert.equal(state.external.length,1);assert.equal(state.external[0].headers.referer,undefined);assert.deepEqual(state.errors,[]);await popup.close();await page.close();checks++;
  }
  for(const failure of ['load','save']){
   const {page,state}=await setup({failure});await page.locator('[data-mail-read]').first().click();
   await page.getByText(failure==='load'?'Não foi possível carregar a prévia.':'Não foi possível confirmar a alteração. Atualize a página antes de tentar novamente.',{exact:false}).waitFor();
   assert.equal(state.writes.length,failure==='load'?0:1);assert(await page.locator('[data-message-id="42"] a').evaluate(e=>e.classList.contains('is-unread')));
   await page.locator('[data-mail-close-reader]').click();await page.locator('[data-mail-read]').first().click();await page.waitForTimeout(150);assert.equal(state.writes.length,failure==='load'?0:1);
   if(failure==='save'){state.saveFailure=false;await page.getByRole('button',{name:'Marcar como lida',exact:true}).click();await page.getByText('Marcada como lida.',{exact:true}).waitFor();assert.equal(state.writes.length,2);}
   assert.deepEqual(state.errors,[]);await page.close();checks++;
  }
  {
   const {page,state}=await setup({delay:250});await page.locator('[data-mail-read]').first().click();await page.locator('[data-mail-close-reader]').click();await page.waitForTimeout(300);assert.equal(state.writes.length,0);assert.equal(await page.locator('[data-mail-reader]').isVisible(),false);assert.deepEqual(state.errors,[]);await page.close();checks++;
  }
  {
   const {page,state}=await setup({delay:250});await page.locator('[data-mail-read]').first().click();await page.locator('[data-mail-read]').nth(1).click();await page.getByText('Marcada como lida.',{exact:true}).waitFor();await page.waitForTimeout(300);
   assert.deepEqual(state.writes.map(w=>w.get('message_id')),['43']);assert(await page.locator('[data-message-id="42"] a').evaluate(e=>e.classList.contains('is-unread')));assert.deepEqual(state.errors,[]);await page.close();checks++;
  }
  {
   const {page,state}=await setup({type:'readonly'});await page.locator('[data-mail-read]').first().click();await page.locator('article').waitFor();await page.waitForTimeout(100);assert.equal(state.writes.length,0);assert.equal(await page.locator('.mail-body-text a').count(),1);await page.close();checks++;
  }
  console.log(`PASS: ${checks} cenários; leitura automática no painel/página completa, HTML pronto, POST/CSRF, falhas sem retry, troca rápida, permissões e links em nova aba sem opener/referrer.`);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});

