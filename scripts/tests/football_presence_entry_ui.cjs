const fs=require('node:fs'),assert=require('node:assert/strict'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{for(const width of [1280,390,360,320]){
 const page=await browser.newPage({viewport:{width,height:900}}),errors=[];page.on('pageerror',e=>errors.push(e.message));let selected,login;
 await page.route('http://presence-entry.test/**',route=>{const request=route.request(),url=new URL(request.url());
  if(url.searchParams.get('action')==='search')return route.fulfill({contentType:'application/json',body:JSON.stringify({players:url.searchParams.get('q')==='nada'?[]:[{id:2,name:'João <Teste>',nickname:'<img src=x onerror=alert(1)>'}]})});
  if(request.method()==='POST'){const body=new URLSearchParams(request.postData());if(body.get('action')==='select'){selected=body;return route.fulfill({contentType:'text/html',body:fs.readFileSync('_deploy/presence-entry-password-preview.html','utf8')});}login=body;return route.fulfill({contentType:'text/html',body:fs.readFileSync('_deploy/presence-quick-preview.html','utf8')});}
  return route.fulfill({contentType:'text/html',body:fs.readFileSync('_deploy/presence-entry-preview.html','utf8')});
 });
 await page.goto('http://presence-entry.test/');assert.equal(await page.locator('[name=password]').count(),0);
 const search=page.getByRole('searchbox',{name:'Jogador',exact:true});await search.fill('nada');await page.getByRole('status').filter({hasText:'Nenhum jogador encontrado'}).waitFor();
 await search.fill('jo');const result=page.getByRole('button',{name:'João <Teste> · <img src=x onerror=alert(1)>',exact:true});await result.waitFor();assert.equal(await page.locator('#presence-player-results img').count(),0);
 await page.screenshot({path:`_deploy/presence-entry-search-${width}.png`,fullPage:true,animations:'disabled'});await result.focus();await page.keyboard.press('Enter');await page.locator('[name=password]').waitFor();assert.equal(selected.get('player_id'),'2');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);await page.screenshot({path:`_deploy/presence-entry-password-${width}.png`,fullPage:true,animations:'disabled'});
 await page.locator('[name=password]').fill('test-password');await page.getByRole('button',{name:'Entrar',exact:true}).click();await page.getByRole('button',{name:'Vou',exact:true}).waitFor();assert.equal(login.get('player_id'),'2');assert.equal(login.get('password'),'test-password');
 assert.equal(await page.locator('a[href*=financeiro]').count(),0);
 await page.setContent(fs.readFileSync('_deploy/presence-entry-no-access-preview.html','utf8'));assert(await page.getByRole('link',{name:'Solicitar acesso',exact:true}).isVisible());assert.equal(await page.locator('[name=password]').count(),0);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);await page.screenshot({path:`_deploy/presence-entry-request-${width}.png`,fullPage:true,animations:'disabled'});assert.deepEqual(errors,[]);await page.close();
}console.log('PASS: busca, resultado vazio, texto escapado, seleção por teclado, senha posterior, pedido de acesso e presença sem pagamento em 320/360/390/1280.');}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
