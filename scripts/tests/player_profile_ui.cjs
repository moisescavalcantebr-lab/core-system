const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'../..');
(async()=>{
 const browser=await chromium.launch({channel:'msedge',headless:true});
 try{
  for(const theme of ['dark','sunset','light'])for(const width of [1280,768,390,320]){
   const context=await browser.newContext({viewport:{width,height:900},isMobile:width<641,hasTouch:width<641});
   const page=await context.newPage(),errors=[];let posts=0;page.on('pageerror',e=>errors.push(e.message));
   await page.route('http://profile-test.local/**',route=>{
    if(route.request().method()==='POST')posts++;
    if(route.request().url().endsWith('card-photo.svg'))return route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="92" height="92"><rect width="92" height="92" fill="#375b49"/><text x="46" y="56" text-anchor="middle" fill="white" font-size="28">JD</text></svg>'});
    return route.fulfill({contentType:'text/html',body:fs.readFileSync(path.join(root,'_deploy/player-profile-preview.html'),'utf8')});
   });
   await page.goto('http://profile-test.local/projects/cards-test/web/admin/jogadores/show.php?id=1');
   await page.locator('#card-test-theme').evaluate((el,css)=>el.textContent=css,fs.readFileSync(path.join(root,`bases/futebol/web/assets/css/themes/${theme}.css`),'utf8'));
   assert.equal(await page.locator('h1').innerText(),'Perfil do jogador');
   assert(await page.locator('.player-profile-avatar').evaluate(e=>e.complete&&e.naturalWidth>0));
   const personal=page.locator('#profile-personal'),roster=page.locator('#profile-roster');
   assert.equal(await personal.locator('details').getAttribute('open'),null);
   assert(await personal.locator('.player-profile-values').isVisible());
   await personal.locator('summary').click();assert(await personal.locator('form').isVisible());assert.equal(await personal.locator('.player-profile-values').isVisible(),false);
   const input=personal.locator('[name=name]'),original=await input.inputValue();
   await input.fill('');assert.equal(await input.evaluate(e=>e.checkValidity()),false);
   await input.fill('Nao salvar');await personal.locator('[data-profile-cancel]').click();
   assert(await personal.locator('.player-profile-values').isVisible());await personal.locator('summary').click();assert.equal(await input.inputValue(),original);
   assert.equal(await page.locator('[name=password],[name=user_id],[name=promote_finance]').count(),0);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
   await personal.locator('[data-profile-cancel]').click();
   await roster.locator('summary').click();assert.equal(await roster.locator('[name=shirt_number]').inputValue(),'40');
   assert.equal(await roster.locator('[name=dominant_foot]').inputValue(),'left');assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
   await roster.locator('[data-profile-cancel]').click();assert.equal(posts,0);assert.deepEqual(errors,[]);
   await page.screenshot({path:path.join(root,`_deploy/player-profile-${theme}-${width}.png`),fullPage:true});
   if(theme==='dark'&&width===390){
    await page.setContent(fs.readFileSync(path.join(root,'_deploy/player-profile-free-preview.html'),'utf8'));
    await page.locator('#card-test-theme').evaluate((el,css)=>el.textContent=css,fs.readFileSync(path.join(root,'bases/futebol/web/assets/css/themes/dark.css'),'utf8'));
    assert((await page.locator('.player-profile-access').innerText()).includes('Gerenciado pelo administrador.'));
    await page.screenshot({path:path.join(root,'_deploy/player-profile-free-390.png'),fullPage:true});
   }
   await context.close();
  }
  console.log('PASS: perfil em tres temas e quatro larguras reais, foto, edicao por secao, cancelar sem envio e plano Gratis.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
