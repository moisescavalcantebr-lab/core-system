const fs=require('node:fs'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{
 for(const width of [1440,1180,768,390,360]){
  const page=await browser.newPage({viewport:{width,height:900}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
  for(const type of ['friendly','championship','training']){
   const file=type==='training'?'football-training-banks':`football-auto-${type}`;
   await page.setContent(fs.readFileSync(`_deploy/${file}-preview.html`,'utf8'));
   if(width<=800){const toggle=page.locator(type==='training'?'.training-fields-toggle':'[data-lineup-field-toggle]');await toggle.click();}
   const fields=page.locator('.c-lineup-field');assert.equal(await fields.count(),type==='training'?2:1);
   for(const field of await fields.all()){
    const hide=field.locator('[data-match-hide-x]'),removal=field.locator('form[action*="lineup_remove.php"]').first();
    assert(await hide.isVisible());assert(await removal.count()>0);
    await hide.check();assert.equal(await removal.isVisible(),false);
    await hide.uncheck();assert(await removal.isVisible());
   }
   const menu=page.locator('.match-auto-menu');await menu.locator(':scope > summary').click();
   assert.equal(await menu.locator('input[name=action][value=auto]').count(),type==='training'?3:1);
   const clear=menu.locator('details');await clear.locator('summary').click();
   assert.equal(await clear.locator('input[name=action][value=clear]').count(),type==='training'?3:1);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${type}/${width}: overflow`);
   await menu.locator(':scope > summary').click();
   await page.screenshot({path:`_deploy/match-tools-${type}-${width}.png`,fullPage:true});
  }
  assert.deepEqual(errors,[]);await page.close();
 }
 console.log('PASS: ocultar x por campo e menus de autoescalar/remover nos três tipos em cinco larguras.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
