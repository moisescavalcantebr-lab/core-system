const fs=require('node:fs'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{
 for(const width of [1440,1180,768,390,360]){
  const page=await browser.newPage({viewport:{width,height:900}}),errors=[];page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept());
  const state={revision:4,score_a:1,score_b:1,yellow_cards_a:1,red_cards_a:0,yellow_cards_b:0,red_cards_b:1,events:[]};let eventId=100;
  await page.route('http://training.test/**',async route=>{
   if(route.request().method()!=='POST')return route.fulfill({contentType:'text/html',body:fs.readFileSync('_deploy/football-training-live-events-preview.html','utf8')});
   const body=route.request().postData()||'',get=name=>(new RegExp('name="'+name+'"\\r\\n\\r\\n([^\\r]*)').exec(body)||[])[1]||'';
   assert.equal(Number(get('revision')),state.revision);
   if(get('action')==='player_event'){
    const player=Number(get('player_id')),side=[1,2,5].includes(player)?'a':'b',kind=get('event_type'),column={goal:'score_',yellow_card:'yellow_cards_',red_card:'red_cards_'}[kind]+side;
    state[column]++;state.events.unshift({id:++eventId,player_id:player,event_type:kind,team_key:side==='a'?'team_1':'team_2',team_name:side==='a'?'Sabia A':'Sabia B',player_name:'Atleta '+player,created_at:'2026-10-26 20:00:00',revoked_at:null,column});
   }else if(get('action')==='undo_event'){const event=state.events.find(e=>e.id===Number(get('event_id')));assert(event);state[event.column]--;event.revoked_at='2026-10-26 20:01:00';}
   state.revision++;return route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,...state,status:'live'})});
  });
  await page.goto('http://training.test/live');
  assert(await page.locator('#friendlyLiveField').isVisible());
  assert.equal(await page.locator('[data-live-mode]').count(),0);
  assert.equal(await page.locator('.training-team-panel').count(),2);
  assert.equal(await page.locator('.training-team-bank [data-field-player]').count(),1);
  assert.equal(await page.locator('.friendly-team-card-totals [data-live-total]').count(),4);
  assert.equal(await page.locator('[data-simple-card]').count(),0);
  assert(await page.locator('.friendly-player-action').isVisible());
  assert(await page.locator('[data-live-event=goal]').isDisabled());
  const scoreboard=await page.locator('.free-live-card').boundingBox(),bar=await page.locator('.friendly-player-action').boundingBox(),formation=await page.locator('.training-formation-grid').boundingBox();assert(bar.y>=scoreboard.y+scoreboard.height-1&&bar.y+bar.height<=formation.y,`${width}: bar is not between score and field`);
  const teamPanels=await page.locator('.training-team-panel').all(),pitches=await page.locator('.training-team-panel .c-lineup-field').all();
  if(width>760){const a=await pitches[0].boundingBox(),b=await pitches[1].boundingBox();assert(Math.abs(a.y-b.y)<2);assert(a.width>=(width>1100?340:250),`${width}: fields too small`);}
  for(let i=0;i<teamPanels.length;i++){const panel=teamPanels[i],pitch=await panel.locator('.c-lineup-field').boundingBox(),bank=await panel.locator('.training-team-bank').boundingBox();if(width>1100){assert(Math.abs(bank.y-pitch.y)<2,`${width}: bench not aligned`);assert(i===0?bank.x>=pitch.x+pitch.width-1:bank.x+bank.width<=pitch.x+1,`${width}: benches not between fields`);}else assert(bank.y>=pitch.y+pitch.height-1,`${width}: bench is not below field`);}
  assert.equal(await page.locator('.training-formation-grid').evaluate(el=>getComputedStyle(el,'::after').content),'none');
  assert.equal(await page.locator('.training-bank-player').first().evaluate(el=>getComputedStyle(el).borderTopWidth),'0px');
  assert.equal(await page.locator('.training-bank-avatar').first().evaluate(el=>getComputedStyle(el).width),'36px');
  assert((await page.locator('.free-live-card').boundingBox()).height<260,`${width}: scoreboard too tall`);
  await page.locator('[data-field-player="3"]').click();
  assert(await page.locator('.friendly-player-action').isVisible());
  assert.equal(await page.locator('.friendly-player-action').evaluate(el=>getComputedStyle(el).position),'static');
  assert((await page.locator('#friendlySelectedPlayer').innerText()).includes('Sabia B'));
  await page.locator('[data-live-event=goal]').click();
  await page.waitForFunction(()=>document.querySelector('[name=score_b]').value==='2');assert.equal(state.score_a,1);
  await page.locator('[data-live-event=yellow_card]').click();
  await page.waitForFunction(()=>document.querySelector('[data-live-total=yellow_cards_b]').textContent==='1');assert.equal(state.yellow_cards_a,1);
  await page.locator('#friendlyPlayerDismiss').click();
  await page.locator('[data-field-player="5"]').click();
  assert((await page.locator('#friendlySelectedPlayer').innerText()).includes('Sabia A'));
  await page.locator('[data-live-event=red_card]').click();
  await page.waitForFunction(()=>document.querySelector('[data-live-total=red_cards_a]').textContent==='1');
  await page.screenshot({path:`_deploy/training-live-selected-${width}.png`,fullPage:true});
  await page.keyboard.press('Escape');assert(await page.locator('.friendly-player-action').isVisible());assert(await page.locator('[data-live-event=goal]').isDisabled());assert((await page.locator('#friendlySelectedPlayer').innerText()).includes('Selecione um jogador'));
  await page.locator('[data-live-undo]').click();
  await page.waitForFunction(()=>document.querySelector('[data-live-total=red_cards_a]').textContent==='0');assert.equal(state.red_cards_b,1);
  assert.equal(await page.locator('[data-live-undo]').count(),1);
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`overflow/${width}`);
  await page.screenshot({path:`_deploy/training-live-events-${width}.png`,fullPage:true});
  assert(await page.locator('#friendlyLiveField').isVisible());
  assert.deepEqual(errors,[]);await page.close();
 }
 console.log('PASS: placar/campo do treino, seleção dos dois lados e banco, gols, cartões, desfazer e celular em cinco larguras.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
