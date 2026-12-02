const fs=require('node:fs'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{
for(const width of [1280,768,390]){const page=await browser.newPage({viewport:{width,height:900}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
for(const state of ['classification','columns','panel','archive']){
 await page.setContent(fs.readFileSync(`_deploy/training-individual-${state}-preview.html`,'utf8'));
 if(state==='columns'){
  for(const key of ['field_position','goals','yellow_cards','red_cards'])assert.equal(await page.locator(`input[type=checkbox][value=${key}]`).count(),1);
  for(const key of ['group_name','category','score','presence_points'])assert.equal(await page.locator(`input[type=checkbox][value=${key}]`).count(),0);
  assert.equal(await page.locator('[name=sort_field]').inputValue(),'goals');
  assert.equal(await page.locator('input[type=hidden][name="active_fields[]"][value=name]').count(),1);
 }
 if(state==='classification'||state==='archive'){
  const headers=await page.locator('thead th').allTextContents();assert(headers.includes('Gols registrados'));assert(headers.includes('Posição do jogador'));assert(!headers.includes('Categoria'));assert(!headers.includes('Grupo'));
  assert((await page.locator('tbody tr').first().innerText()).includes('Jogador 3'));
  assert.equal(await page.getByRole('link',{name:'Configurar colunas',exact:true}).count(),state==='archive'?0:1);
 }
 if(state==='panel'){
  assert(await page.getByRole('heading',{name:'Classificação do treino',exact:true}).isVisible());
  assert((await page.locator('.training-classification-panel thead th').count())<=7);
  assert((await page.locator('.training-classification-panel tbody tr').first().innerText()).includes('Jogador 3'));
 }
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${state}/${width}: overflow`);
 await page.screenshot({path:`_deploy/training-individual-${state}-${width}.png`,fullPage:true});
}assert.deepEqual(errors,[]);await page.close();}
console.log('PASS: classificação individual, colunas por competição, prévia enxuta e arquivo em desktop/tablet/celular.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
