const fs=require('node:fs'),assert=require('node:assert/strict'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{
for(const width of [1440,1280,1024,901,768,390,360]){
 const page=await browser.newPage({viewport:{width,height:850}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 for(const [kind,file,targets] of [
  ['one','team-benches-one',['time_1']],
  ['two','team-benches-two',['time_1','time_2','both']],
  ['free','team-free',['time_1']],
  ['result','team-auto-result',['time_1','time_2','both']]
 ]){
  await page.route('http://auto-team.test/**',route=>route.fulfill({contentType:'text/html',body:fs.readFileSync(`_deploy/${file}-preview.html`,'utf8')}));
  await page.goto(`http://auto-team.test/${kind}`);
  const menu=page.locator('.c-team-auto-menu'),summary=menu.locator(':scope>summary');
  assert(await summary.isVisible());assert.equal(await menu.locator('.c-team-auto-options').isVisible(),false);
  await summary.click();assert(await menu.locator('.c-team-auto-options').isVisible());
  assert.deepEqual(await menu.locator('.c-team-auto-options>form button[name=target]').evaluateAll(items=>items.map(i=>i.value)),targets);
  const clear=menu.locator('.c-team-auto-clear');
  await clear.locator('summary').click();
  assert.deepEqual(await clear.locator('button[name=target]').evaluateAll(items=>items.map(i=>i.value)),targets);
  for(const form of await clear.locator('form').all())assert.equal(await form.locator('[name=action]').inputValue(),'clear');
  for(const form of await menu.locator('form').all()){
   assert.equal(await form.getAttribute('method'),'POST');
   assert.equal(await form.getAttribute('action'),'/projects/team-test/web/admin/meu_time/auto_store.php');
   assert.equal(await form.locator('[name=_csrf]').inputValue(),'test');
  }
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${kind}/${width}: overflow com menu aberto`);
  await page.screenshot({path:`_deploy/team-auto-${kind}-${width}.png`,fullPage:true});
  await summary.focus();await page.keyboard.press('Escape');assert.equal(await menu.getAttribute('open'),null);
  await page.keyboard.press('Enter');assert(await menu.locator('.c-team-auto-options').isVisible());
  await page.locator('.c-page-title').click();assert.equal(await menu.getAttribute('open'),null);
  if(kind==='result'){
   for(const key of ['time_1','time_2']){
    assert.equal(await page.locator(`[data-team-key=${key}] .c-team-token`).count(),3);
    assert.equal(await page.locator(`[data-bench-key=${key}] details`).count(),2);
   }
  }
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
  await page.unroute('http://auto-team.test/**');
 }
 assert.deepEqual(errors,[]);await page.close();
}
console.log('PASS: menu Autoescalar por time/ambos, plano Gratis, CSRF, teclado e resultado equilibrado em sete larguras.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
