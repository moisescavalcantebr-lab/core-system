const fs=require('fs'),assert=require('assert/strict'),{chromium}=require('playwright');
(async()=>{const b=await chromium.launch({channel:'msedge',headless:true});try{for(const width of [1280,390,320]){const p=await b.newPage({viewport:{width,height:900}}),errors=[];p.on('pageerror',e=>errors.push(e.message));for(const variant of ['friendly','training','warning']){
 await p.setContent(fs.readFileSync(`_deploy/lineup-confirmed-${variant}-preview.html`,'utf8'));assert.equal(await p.locator('[name=confirmed_only]').inputValue(),'1');assert(await p.getByRole('button',{name:'Aplicar filtro',exact:true}).isVisible());
 if(variant==='training'){
  await p.locator('[data-training-tab=available]').click();assert.equal(await p.locator('[data-training-group=available] [data-lineup-player]').count(),0);
  await p.locator('[data-training-tab=pending]').click();const pending=p.locator('[data-training-group=pending] [data-lineup-player="3"]');assert(await pending.isVisible());await pending.locator(':scope>summary').click();assert(await pending.getByRole('link',{name:'Atualizar resposta',exact:true}).isVisible());assert.equal(await pending.locator('form[action*=lineup_store]').count(),0);
  await p.locator('[data-training-tab=declined]').click();assert(await p.locator('[data-training-group=declined] [data-lineup-player="2"]').isVisible());
 }else{
  await p.locator('[data-lineup-tab=available]').click();const available=p.locator('[data-lineup-group=available]');assert.equal(await available.locator('[data-lineup-player="3"],[data-lineup-player="2"]').count(),0);
  await p.locator('[data-lineup-tab=pending]').click();const pending=p.locator('[data-lineup-group=pending] [data-lineup-player="3"]');assert(await pending.isVisible());await pending.locator(':scope>summary').click();assert(await pending.getByRole('link',{name:'Atualizar resposta',exact:true}).isVisible());assert.equal(await pending.locator('form[action*=lineup_store]').count(),0);
  await p.locator('[data-lineup-tab=starter]').click();if(variant==='warning'){assert(await p.locator('.lineup-presence-warning').isVisible());assert(await p.locator('[data-lineup-group=starter] [data-lineup-player="4"]').isVisible());}
 }
 assert.equal(await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${variant}/${width}: overflow`);await p.screenshot({path:`_deploy/lineup-confirmed-${variant}-${width}.png`,fullPage:true});
}assert.deepEqual(errors,[]);await p.close();}console.log('PASS: filtro por partida, disponiveis, sem resposta, nao vai e aviso de escalado preservado em amistoso/treino e 320/390/1280.');}finally{await b.close();}})().catch(e=>{console.error(e);process.exit(1)});
