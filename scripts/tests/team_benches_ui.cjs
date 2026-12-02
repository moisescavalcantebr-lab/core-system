const fs=require('node:fs'),assert=require('node:assert/strict'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{
for(const [width,height] of [[1440,900],[1280,850],[1194,634],[1183,553],[1024,768],[901,650],[768,850],[390,667],[360,800],[320,667]]){
 const page=await browser.newPage({viewport:{width,height}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 for(const kind of ['one','two','full','uneven']){
  await page.route('http://team-bench.test/**',route=>route.fulfill({contentType:'text/html',body:fs.readFileSync(`_deploy/team-benches-${kind}-preview.html`,'utf8')}));
  await page.goto(`http://team-bench.test/${kind}`);
  assert.equal(await page.locator('.c-team-bench').count(),kind==='one'?1:2);
  assert.equal(await page.locator('.c-team-bench-note').count(),0);
  assert.equal(await page.getByRole('link',{name:'Ajustar quantidade de reservas',exact:true}).count(),0);
  const keys=kind==='one'?['time_1']:['time_1','time_2'];
  const pitchSizes=[];
  for(const key of keys){
   if(width<=900)await page.locator(`[data-team-view=${key}]`).click();
   const card=page.locator(`[data-team-key=${key}]`),field=await card.locator('.c-team-field').boundingBox(),bank=await card.locator('.c-team-bench').boundingBox();
   pitchSizes.push({width:field.width,height:field.height});
   assert(Math.abs(field.y-bank.y)<1,'Campo e banco com espaco superior diferente');
   assert(field&&bank&&(width>900&&key==='time_2'?bank.x+bank.width<=field.x+1:bank.x>=field.x+field.width-1),`${kind}/${width}/${key}: banco sobrepoe campo`);
   if(width<=900){assert(bank.y+bank.height<=field.y+field.height+1,`${kind}/${width}: banco ultrapassa o campo`);assert.equal(await card.locator('.c-team-bench-grid').evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length),2);}
   const avatarIds=await card.locator('.c-team-bench [data-player-id]').evaluateAll(items=>items.map(i=>i.dataset.playerId));
   assert.equal(avatarIds.length,kind==='uneven'?(key==='time_1'?8:0):kind==='full'?8:(key==='time_2'?2:kind==='one'?1:2));
   for(const label of await card.locator('.c-team-bench-grid>details>summary .c-team-available-name').all()){const box=await label.boundingBox();assert(box.y+box.height<=bank.y+bank.height+1,`${kind}/${width}/${key}: nome de reserva cortado`);}
   const overlap=await card.locator('.c-team-field').evaluate(field=>{const labels=[...field.querySelectorAll('.c-team-token strong')].map(n=>n.getBoundingClientRect());return labels.some((a,i)=>labels.slice(i+1).some(b=>a.left<b.right&&a.right>b.left&&a.top<b.bottom&&a.bottom>b.top));});
   assert.equal(overlap,false,`${kind}/${width}/${key}: nomes sobrepostos`);
   assert(await card.locator('.c-team-bench').evaluate(el=>{const overflow=getComputedStyle(el).overflowY;return overflow!=='scroll'&&(overflow!=='auto'||el.scrollHeight<=el.clientHeight+1)}),'Rolagem interna no banco');
   if(avatarIds.length){
   const first=card.locator('.c-team-bench details').first();await first.locator('summary').click();
   assert(await first.getByRole('button',{name:'Retirar do banco',exact:true}).isVisible());
   assert(await first.locator('[data-assignment-form]').isVisible());
   await page.keyboard.press('Escape');
   }
   await page.screenshot({path:`_deploy/team-benches-${kind}-${key}-${width}.png`,fullPage:true});
   if(width<=900&&keys.length===2)assert.equal(await page.locator(`[data-team-key=${key==='time_1'?'time_2':'time_1'}]`).isVisible(),false);
  }
  if(pitchSizes.length===2){assert(Math.abs(pitchSizes[0].width-pitchSizes[1].width)<1,'Larguras de campo diferentes');assert(Math.abs(pitchSizes[0].height-pitchSizes[1].height)<1,'Alturas de campo diferentes');}
  if(width>900&&keys.length===2){
   const firstField=await page.locator('[data-team-key=time_1]>.c-team-field').boundingBox(),firstBank=await page.locator('[data-bench-key=time_1]').boundingBox(),secondBank=await page.locator('[data-bench-key=time_2]').boundingBox(),secondField=await page.locator('[data-team-key=time_2]>.c-team-field').boundingBox();
   assert(firstField.x+firstField.width<=firstBank.x&&firstBank.x+firstBank.width<=secondBank.x&&secondBank.x+secondBank.width<=secondField.x,'Bancos fora do centro dos campos');
  }
  if(width>900)assert.equal(await page.evaluate(()=>document.documentElement.scrollHeight>innerHeight+1),false,'Rolagem vertical no desktop');
  const selected=await page.locator('.c-team-bench [data-player-id]').evaluateAll(items=>items.map(i=>i.dataset.playerId));
  const available=await page.locator('.c-team-available-stage [data-player-id]').evaluateAll(items=>items.map(i=>i.dataset.playerId));
  assert(selected.every(id=>!available.includes(id)),'Reserva aparece tambem nos disponiveis');
  if(width<=900)await page.locator('[data-team-view=available]').click();
  const menu=page.locator('.c-team-available-stage details').first();await menu.locator('summary').click();
  assert.equal(await menu.locator('.c-team-bench-action').count(),kind==='one'?1:2);
  await page.keyboard.press('Escape');
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${kind}/${width}: overflow`);
  await page.unroute('http://team-bench.test/**');
 }
 assert.deepEqual(errors,[]);await page.close();
}
console.log('PASS: um/dois campos com seus bancos, oito reservas por time, sem duplicidade, nomes legiveis e abas mobile.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
