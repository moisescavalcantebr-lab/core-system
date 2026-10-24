const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require('playwright');const root=path.resolve(__dirname,'../..');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{for(const width of [1280,390]){const page=await browser.newPage();await page.setViewportSize({width,height:850});const errors=[];page.on('pageerror',e=>errors.push(e.message));
for(const name of ['friendly-dashboard','prepared-match','agenda','competition-agenda','preparation-pending','agenda-lineup','agenda-review']){await page.setContent(fs.readFileSync(path.join(root,`_deploy/football-${name}-preview.html`),'utf8'));
if(name==='friendly-dashboard'){
 assert.equal(await page.locator('a[href*="/partidas/create.php"]').count(),1);
 assert.equal(await page.locator('.c-next-match-card a[href*="/partidas/show.php"]').count(),1);
 assert.equal(await page.locator('.c-upcoming-card a[href*="/partidas/show.php"]').count(),0);
 assert(await page.locator('.friendly-agenda-actions a[href*="edit.php"]').count());
 const deleteForm=page.locator('.friendly-agenda-actions form').first();assert((await deleteForm.getAttribute('onsubmit')).includes('confirm'));assert.equal(await deleteForm.locator('[name=_csrf]').count(),1);
 assert.equal(await page.locator('.friendly-result').count(),2);assert((await page.locator('.friendly-history-footer').innerText()).includes('2'));
 assert.equal(await page.getByRole('link',{name:'Ver finalizadas',exact:true}).count(),1);
}
if(name==='prepared-match'){assert.equal(await page.locator('form[action*="start.php"]').count(),1);assert((await page.locator('body').innerText()).includes('Partida preparada'));assert((await page.locator('body').innerText()).includes('Competição'));assert((await page.locator('body').innerText()).includes('Local'));}
if(name==='agenda'){assert.equal(await page.locator('.agenda-section').count(),0);assert((await page.locator('body').innerText()).includes('Nenhuma partida em andamento'));assert.equal(await page.locator('a[href*="/partidas/create.php"]').count(),0);}
if(name==='competition-agenda'){assert((await page.locator('body').innerText()).includes('Revisoes pendentes'));assert(await page.getByRole('link',{name:'Ver partida',exact:true}).count());assert.equal(await page.getByRole('link',{name:'Escalar / preparar na agenda',exact:true}).count(),0);}
if(name==='preparation-pending'){assert(await page.locator('[value=prepare]').isVisible());assert.equal(await page.locator('.c-lineup-token').count(),0);assert.equal(await page.locator('[value=confirm]').count(),0);}

if(name==='agenda-lineup'){assert.equal(await page.locator('.c-lineup-small-box').count(),2);assert.equal(await page.locator('.c-lineup-penalty-arc').count(),2);assert((await page.locator('.c-lineup-field').evaluate(el=>getComputedStyle(el).backgroundImage)).includes('repeating-linear-gradient'));assert(await page.locator('.agenda-lineup-controls [value=confirm]').isVisible());assert(await page.locator('.agenda-lineup-controls [value=refresh]').getAttribute('name')==='action');assert.equal(await page.locator('.agenda-lineup-controls form[action*="start.php"]').count(),0);assert(await page.getByRole('link',{name:'Ir para Partidas para iniciar'}).isVisible());}
if(name==='agenda-review'){assert((await page.locator('body').innerText()).includes('Revisar agendamento'));assert(await page.locator('[name=attendance_reviewed]').evaluate(e=>e.required));assert.equal(await page.locator('[name=status] [value=live]').count(),0);assert.equal(await page.locator('[name=status] [value=canceled]').count(),0);assert.equal(await page.locator('[name=score_a]').count(),1);}
assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${name} excedeu a largura ${width}`);await page.screenshot({path:path.join(root,`_deploy/football-${name}-${width}.png`),fullPage:true});}
assert.deepEqual(errors,[]);await page.close();}console.log('PASS: agenda, preparacao e revisao em desktop/celular sem rolagem horizontal.');}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
