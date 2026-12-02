const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const root = path.resolve(__dirname,'../..');
const output = path.join(root,'_deploy/system-pages-preview');
const targets = JSON.parse(fs.readFileSync(path.join(output,'targets.json'),'utf8'));
(async()=>{
 const browser=await chromium.launch({channel:'msedge',headless:true});let count=0;
 try {
  for(const target of ['bases-base','bases-futebol','projects-meu-financeiro-01'])for(const theme of ['dark','light','sunset'])for(const width of [1280,390])for(const [screen,state]of [['profile','normal'],['settings','normal'],['upgrade','normal'],['checkout','funded'],['checkout','low']]){
   const page=await browser.newPage({viewport:{width,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
   await page.route('http://preview.test/**',route=>{
    const url=new URL(route.request().url());
    if(url.pathname.endsWith('.svg'))return route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"><rect width="80" height="80" rx="20" fill="#334155"/><text x="40" y="51" text-anchor="middle" font-family="Arial" font-size="34" fill="white">M</text></svg>'});
    if(url.pathname.startsWith('/assets/')){
     const parts=url.pathname.split('/');const prefix=targets[parts[2]];const file=path.join(root,prefix,'web/assets',...parts.slice(3));
     return fs.existsSync(file)?route.fulfill({contentType:'text/css',body:fs.readFileSync(file,'utf8')}):route.fulfill({status:404,body:''});
    }
    return route.fulfill({contentType:'text/html',body:fs.readFileSync(path.join(output,`${target}-${screen}-${theme}-${state}.html`),'utf8')});
   });
   await page.goto('http://preview.test/');await page.evaluate(()=>document.fonts.ready);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${target}/${screen}/${theme}/${width}: overflow`);
   assert(await page.locator('h1').isVisible());
   if(screen==='profile'){
    assert.equal(await page.getByLabel('E-mail',{exact:true}).isDisabled(),true);
    assert.equal(await page.getByLabel('Nova senha',{exact:true}).inputValue(),'');
    assert.equal(await page.locator('form').getAttribute('action'),'/projects/visual-preview/web/admin/profile/save.php');
    assert(await page.getByRole('button',{name:'Salvar alterações',exact:true}).isVisible());
    assert.equal(await page.locator('[name=remove_avatar]').count(),1);
   }
   if(screen==='settings'){
    assert.equal(await page.getByLabel('Tema',{exact:true}).inputValue(),theme);
    assert.equal(await page.locator('[name=remove_logo],[name=remove_favicon]').count(),2);
    assert(await page.getByRole('button',{name:'Salvar configurações',exact:true}).isVisible());
   }
   if(screen==='profile'||screen==='settings'){
    assert.equal(await page.locator('[name=_csrf]').inputValue(),'visual-fixture');
    assert.equal(await page.locator('.c-form-section').first().evaluate(e=>getComputedStyle(e).borderRadius),'10px');
    for(const input of await page.locator('.c-input:visible').all())assert(await input.evaluate(e=>e.getBoundingClientRect().height>=41));
   }
   if(screen==='upgrade')assert.equal(await page.getByRole('link',{name:'Fazer upgrade',exact:true}).count(),2);
   if(screen==='checkout'){
    assert.equal(await page.locator('[name=base_plan_price_id]').inputValue(),'22');
    assert.equal(await page.getByRole('button',{name:'Confirmar upgrade',exact:true}).count(),state==='funded'?1:0);
    if(state==='low')assert.equal(await page.getByRole('link',{name:'Adicionar credito',exact:true}).getAttribute('href'),'/projects/visual-preview/web/admin/saldo.php');
   }
   assert.deepEqual(errors,[]);
   if(target==='bases-futebol'&&((theme==='sunset'&&width===1280)||(theme==='light'&&width===390)))await page.screenshot({path:path.join(output,`${screen}-${state}-${theme}-${width}.png`),fullPage:true});
   count++;await page.close();
  }
  console.log(`PASS: ${count} combinações de páginas, saldo, temas e telas; formulários, cache CSS, ações e ausência de overflow conferidos sem enviar dados.`);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
