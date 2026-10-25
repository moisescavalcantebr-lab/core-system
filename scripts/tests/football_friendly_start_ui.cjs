const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require('playwright');const root=path.resolve(__dirname,'../..');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{
for(const width of[1280,768,390,360]){
 const page=await browser.newPage({viewport:{width,height:850}}),errors=[];page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept());
 const state={revision:0,score_a:0,score_b:0,yellow_cards_a:0,red_cards_a:0,events:[]};let fail=false;let calls=0;
 await page.route('http://friendly-start.test/**',async route=>{
  const request=route.request();if(request.method()!=='POST')return route.fulfill({contentType:'text/html',body:fs.readFileSync(path.join(root,'_deploy/friendly-start-live-preview.html'),'utf8')});
  calls++;if(fail){fail=false;return route.abort('failed');}
  const body=request.postData()||'',get=name=>(new RegExp('name="'+name+'"\\r\\n\\r\\n([^\\r]*)').exec(body)||[])[1]||'';
  if(Number(get('revision'))!==state.revision)return route.fulfill({status:409,contentType:'application/json',body:JSON.stringify({ok:false,message:'A partida mudou. Reabra antes de repetir.'})});
  const action=get('action');if(action==='save'){state.score_a=Number(get('score_a'));state.score_b=Number(get('score_b'));}
  else if(action==='player_event'){const kind=get('event_type');state[{goal:'score_a',yellow_card:'yellow_cards_a',red_card:'red_cards_a'}[kind]]++;state.events.unshift({id:calls,player_id:Number(get('player_id')),event_type:kind,player_name:'Atleta '+get('player_id'),created_at:'2026-10-25 20:01:00',revoked_at:null});}
  else if(action==='undo_event'){const event=state.events.find(e=>e.id===Number(get('event_id')));assert(event);event.revoked_at='2026-10-25 20:02:00';state[{goal:'score_a',yellow_card:'yellow_cards_a',red_card:'red_cards_a'}[event.event_type]]--;}
  state.revision++;await route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,...state,status:'live',url:'http://friendly-start.test/live'})});
 });
 await page.goto('http://friendly-start.test/live');assert.equal(await page.locator('#friendlyLiveField').isVisible(),false);
 await page.locator('[data-live-mode=field]').click();assert(await page.locator('#friendlyLiveField').isVisible());assert.equal(await page.locator('[data-field-player]').count(),3);
 await page.locator('[data-field-player="1"]').click();assert(await page.locator('[data-live-event=goal]').isEnabled());
 await page.locator('[data-live-event=goal]').click();await page.waitForFunction(()=>document.querySelector('[name=score_a]').value==='1'&&document.getElementById('freeLiveSaveStatus').textContent==='Salvo');
 assert.equal(state.events.length,1);assert.equal(state.events[0].player_id,1);
 await page.locator('[data-live-event=yellow_card]').click();await page.waitForFunction(()=>document.querySelector('[data-live-total=yellow_cards_a]').textContent==='1');
 await page.locator('[data-live-undo]').first().click();await page.waitForFunction(()=>document.querySelector('[data-live-total=yellow_cards_a]').textContent==='0');assert.equal(state.events.length,2);assert(state.events[0].revoked_at);
 if(width<=760){await page.locator('#friendlyPlayerDismiss').click();assert.equal(await page.locator('[data-live-event=goal]').isVisible(),false);await page.locator('[data-field-player="5"]').click();assert((await page.locator('#friendlySelectedPlayer').innerText()).includes('Atleta 5'));}
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
 await page.screenshot({path:path.join(root,`_deploy/friendly-start-events-${width}.png`),fullPage:true});
 await page.locator('[data-live-mode=score]').click();assert.equal(await page.locator('#friendlyLiveField').isVisible(),false);
 await page.locator('[data-score=b][data-step="1"]').click();await page.waitForFunction(()=>document.getElementById('freeLiveSaveStatus').textContent==='Salvo'&&document.querySelector('[name=revision]').value==='4');assert.equal(state.score_b,1);
 await page.locator('[data-live-mode=field]').click();fail=true;await page.locator('[data-live-event=goal]').click();await page.waitForFunction(()=>!document.getElementById('freeLiveReload').hidden);assert.equal(await page.locator('#freeLiveRetry').isVisible(),false);assert.equal(state.events.length,2);
 assert.deepEqual(errors,[]);await page.close();console.log('PASS: Start eventos, placar e erro de rede '+width);
}
for(const width of[1280,390]){const page=await browser.newPage({viewport:{width,height:850}});for(const name of['ready','review','dashboard']){await page.setContent(fs.readFileSync(path.join(root,`_deploy/friendly-start-${name}-preview.html`),'utf8'));assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,name+'/'+width);if(name==='dashboard'){assert.equal(await page.locator('form[action*="/partidas/start.php"]').count(),0);assert.equal(await page.locator('.friendly-result').count(),1);}if(name==='review'){assert.equal(await page.locator('#matchReviewForm').count(),1);assert(await page.locator('[name=attendance_reviewed]').evaluate(e=>e.required));}await page.screenshot({path:path.join(root,`_deploy/friendly-start-${name}-${width}.png`),fullPage:true});}await page.close();}
for(const width of[1280,390,360]){const page=await browser.newPage({viewport:{width,height:850}});await page.setContent(fs.readFileSync(path.join(root,'_deploy/friendly-start-full-live-preview.html'),'utf8'));await page.locator('[data-live-mode=field]').click();assert.equal(await page.locator('.c-lineup-token').count(),11);const overlap=await page.locator('.c-lineup-field').evaluate(field=>{const names=[...field.querySelectorAll('.c-lineup-token strong')].map(e=>e.getBoundingClientRect());return names.some((a,i)=>names.slice(i+1).some(b=>a.left<b.right&&a.right>b.left&&a.top<b.bottom&&a.bottom>b.top));});assert.equal(overlap,false,'Nomes sobrepostos com onze titulares '+width);await page.screenshot({path:path.join(root,`_deploy/friendly-start-eleven-${width}.png`),fullPage:true});await page.close();}
console.log('PASS: Amistoso Start pronto, campo/placar, registros por jogador, desfazer, falha de rede e conferencia responsiva.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
