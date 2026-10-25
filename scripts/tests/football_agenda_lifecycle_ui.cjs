const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const{chromium}=require('playwright'),root=path.resolve(__dirname,'../..');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{
 for(const width of[1280,768,390,360]){
  const page=await browser.newPage({viewport:{width,height:850}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
  for(const name of['next','central','review','simple-live','free-live']){
   await page.setContent(fs.readFileSync(path.join(root,`_deploy/agenda-${name}-preview.html`),'utf8'));
   if(name==='next'){assert(await page.getByRole('link',{name:'Preparar escalacao',exact:true}).isVisible());assert.equal(await page.locator('form[action*="start.php"]').count(),0);}
   if(name==='central'){assert.equal(await page.locator('.c-next-match-card').count(),0);assert.equal(await page.locator('.c-upcoming-card').count(),1);assert.equal(await page.locator('a[href*="agenda.php"]').count(),0);const scheduled=await page.locator('.c-upcoming-card').boundingBox(),history=await page.locator('.c-history-card').boundingBox();if(width>1100)assert(Math.abs(scheduled.y-history.y)<2);}
   if(name==='review'){assert((await page.locator('body').innerText()).includes('automaticamente'));await page.getByText('Cancelar partida sem validar resultado',{exact:true}).click();assert(await page.locator('[name=reason]').isVisible());assert(await page.locator('[name=reason]').evaluate(e=>e.required));}
   if(name==='simple-live'||name==='free-live'){assert.equal(await page.locator('[data-live-mode],.c-lineup-field,[data-live-event]').count(),0);assert.equal(await page.locator('[name=yellow_cards_a]').count(),name==='simple-live'?1:0);}
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${name}: overflow ${width}`);await page.screenshot({path:path.join(root,`_deploy/agenda-${name}-${width}.png`),fullPage:true});
  }
  assert.deepEqual(errors,[]);await page.close();
 }
 console.log('PASS: agenda, proxima, revisao e placar simples em 1280/768/390/360 sem overflow ou erro JavaScript.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
