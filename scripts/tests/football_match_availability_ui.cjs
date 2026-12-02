const fs=require('node:fs'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{
for(const width of [1280,390,360]){
 const page=await browser.newPage({viewport:{width,height:900}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.setContent(fs.readFileSync('_deploy/match-availability-unlinked-preview.html','utf8'));
 assert.equal(await page.locator('form[action*="partidas_confirm.php"]').count(),1);
 assert.equal(await page.locator('form[action*="partidas_confirm.php"] [name=_csrf]').count(),1);
 assert.equal(await page.getByRole('button',{name:'Vou',exact:true}).count(),1);
 assert.equal(await page.getByRole('button',{name:'Não vou',exact:true}).count(),1);
 assert.equal(await page.locator('form[action*="lineup_store"]').count(),0);
 assert.equal(await page.locator('#player-match-copy-pix').count(),0);assert.equal(await page.locator('a[href$="/player/financeiro.php"]').count(),1);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,'player/'+width);
 await page.screenshot({path:`_deploy/match-availability-player-${width}.png`,fullPage:true});
 await page.setContent(fs.readFileSync('_deploy/match-availability-player-preview.html','utf8'));assert.equal(await page.locator('form[action*="partidas_confirm.php"],.player-match-availability').count(),0);
 await page.setContent(fs.readFileSync('_deploy/match-availability-admin-preview.html','utf8'));
 assert.equal(await page.locator('[name=is_open]').count(),1);assert.equal(await page.locator('[name=deadline]').count(),1);
 assert((await page.locator('body').innerText()).includes('Registrado pelo admin'));
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,'admin/'+width);
 await page.screenshot({path:`_deploy/match-availability-admin-${width}.png`,fullPage:true});
 await page.setContent(fs.readFileSync('_deploy/match-pending-admin-preview.html','utf8'));
 assert.equal(await page.locator('[data-payment-state=pending]:visible').count(),1);
 assert.equal(await page.locator('[data-payment-state=waiting]:visible').count(),0);
 assert.equal(await page.locator('[data-payment-state=paid]:visible').count(),0);
 const text=page.locator('#groupMessageText');let message=await text.inputValue();
 assert(message.includes('(restante)'));assert(!message.includes('Aguardando conferencia'));assert(!message.includes('Quitado'));
 assert(message.includes('\n'));assert(!message.includes('Pagamento ate:  '));
 await page.locator('#match-payment-filter').selectOption('waiting');assert.equal(await page.locator('[data-payment-state=waiting]:visible').count(),1);
 await page.locator('#groupMessageFilter').selectOption('waiting');message=await text.inputValue();assert(message.includes('Aguardando conferencia'));assert(!message.includes('(restante)'));
 await page.locator('#groupMessageFilter').selectOption('all');message=await text.inputValue();assert(message.includes('Quitado'));assert(message.includes('Aguardando conferencia'));
 await page.locator('#groupMessageFilter').selectOption('pending');await page.locator('[data-message-index]:checked').uncheck();assert((await text.inputValue()).includes('Nenhum jogador selecionado'));
 await page.locator('#groupMessageCopy').click();assert((await page.locator('#groupMessageStatus').innerText()).length>0);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,'pending/'+width);
 await page.screenshot({path:`_deploy/match-pending-admin-${width}.png`,fullPage:true});assert.deepEqual(errors,[]);await page.close();
}
console.log('PASS: confirmação/admin/Pix e filtros de cobrança/cópia em 1280/390/360, seleção de nomes, restante correto, conferência separada e sem overflow/erros JS.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});