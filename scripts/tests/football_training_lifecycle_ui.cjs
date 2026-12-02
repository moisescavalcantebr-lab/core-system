const fs=require('node:fs'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{
 for(const width of [1280,768,390]){
  const page=await browser.newPage({viewport:{width,height:900}}),errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  for(const state of ['create-entry','create-form','open-view','overview-results','history','closed-view']){
   await page.setContent(fs.readFileSync(`_deploy/training-${state}-preview.html`,'utf8'));
   if(state==='create-entry'){
    assert(await page.getByRole('link',{name:'Criar Treino',exact:true}).isVisible());
    assert.equal(await page.getByRole('link',{name:'Histórico',exact:true}).count(),1);
    assert.equal(await page.locator('a[href*="history.php"]').count(),1);
   }
   if(state==='create-form'){
    assert(await page.getByRole('button',{name:'Criar Treino',exact:true}).isVisible());
    assert.equal(await page.locator('input[name=type]').inputValue(),'training');
    assert.equal(await page.locator('select[name=type]').count(),0);
    assert.equal(await page.locator('#championshipTableSetup').count(),0);
   }
   if(state==='open-view')assert(await page.getByRole('link',{name:'Finalizar treino',exact:true}).isVisible());
   if(state==='open-view'||state==='overview-results'||state==='closed-view'){
    assert(await page.getByRole('heading',{name:'Participação do elenco',exact:true}).isVisible());
    assert(await page.getByRole('heading',{name:'Classificação do treino',exact:true}).isVisible());
    assert.equal(await page.getByRole('heading',{name:'Lider',exact:true}).count(),0);
   }
   if(state==='overview-results'){
    assert.equal(await page.locator('.friendly-result').count(),1);
    assert.equal(await page.locator('.training-classification-panel tbody tr').count(),5);
    assert((await page.locator('.c-history-card').innerText()).includes('Time 1 venceu'));
   }
   if(state==='history'){
    assert(await page.getByRole('link',{name:'Ver treino',exact:true}).isVisible());
    assert.equal(await page.locator('#archiveType').inputValue(),'training');
    assert.equal(await page.locator('#archiveType option').count(),2);
   }
   if(state==='closed-view')assert.equal(await page.getByRole('link',{name:'Finalizar treino',exact:true}).count(),0);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${state}/${width}: overflow`);
   await page.screenshot({path:`_deploy/training-${state}-${width}.png`,fullPage:true});
  }
  assert.deepEqual(errors,[]);await page.close();
 }
 console.log('PASS: criar, entrar, finalizar e consultar treino em desktop, tablet e celular.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
