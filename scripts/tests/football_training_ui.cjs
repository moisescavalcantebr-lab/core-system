const fs=require('node:fs'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({channel:'msedge',headless:true});try{
for(const width of [1440,1180,768,390,360]){
 const page=await browser.newPage({viewport:{width,height:900}}),errors=[];
 page.on('pageerror',e=>errors.push(e.message));
 for(const state of ['start-training-lineup','training-banks','training-confirmed','training-live']){
  await page.setContent(fs.readFileSync(`_deploy/football-${state}-preview.html`,'utf8'));
  const preparing=state.includes('lineup')||state==='training-banks';
  if(preparing&&width<=800){
   assert.equal(await page.locator('.training-preparation-fields').isVisible(),false);
   await page.getByRole('button',{name:'Ver campos',exact:true}).click();
  }
  if(state==='training-live'){
   assert.equal(await page.locator('[data-live-mode]').count(),0);
   assert(await page.locator('#friendlyLiveField').isVisible());
   assert.equal(await page.locator('.training-formation-grid form').count(),0);
  }
  assert.equal(await page.locator('.training-team-panel').count(),2,`${state}/${width}: two teams`);
  const fields=await page.locator('.training-team-panel .c-lineup-field').all();
  const first=await fields[0].boundingBox(),second=await fields[1].boundingBox();
  assert(Math.abs(first.height-second.height)<2,`${state}/${width}: unequal fields`);
  assert(first.width>180&&first.height>200,`${state}/${width}: field too small`);
  if(preparing){
   if(width>1100){const roster=await page.locator('.training-roster').boundingBox(),pitches=await page.locator('.training-preparation-fields').boundingBox();assert(roster.x>=pitches.x+pitches.width,`${width}: roster below fields`);assert(Math.abs(first.y-second.y)<2);}
   assert.equal(await page.locator('.training-team-bank:visible').count(),0);
   assert.equal(await page.locator('#trainingRosterTeam').count(),0);
   assert.equal(await page.locator('[data-training-team-choice]').count(),2);
   if(width>1100)assert(first.width>=350,`${width}: fields smaller than championship`);
   for(const side of ['team_1','team_2']){
    await page.locator(`[data-training-team-choice=${side}]`).click();
    assert.equal(await page.locator('[data-training-team-choice][aria-pressed=true]').count(),1);
    const members=page.locator('[data-training-group=starter] [data-training-member-team]:visible');
    for(const member of await members.all())assert.equal(await member.getAttribute('data-training-member-team'),side);
    await page.locator('[data-training-tab=available]').click();
    assert.equal(await page.locator('[data-training-group=available] [data-training-member-team]:visible').evaluateAll(els=>els.filter(el=>el.dataset.trainingMemberTeam).length),0);
    assert.equal(await page.locator('[data-training-group=available] [data-training-member-team]:visible').count(),state==='training-banks'?0:1);
    for(const select of await page.locator('[data-training-group=available] select[name=lineup_team]').all())assert.equal(await select.inputValue(),side);
    await page.locator('[data-training-tab=starter]').click();
   }
   await page.locator('[data-training-team-choice=team_1]').click();
   for(const key of ['starter','reserve','available','declined']){
    await page.locator(`[data-training-tab=${key}]`).click();
    const group=page.locator(`[data-training-group=${key}]`);
    assert(await group.isVisible());
    const row=group.locator('[data-training-member-team]:visible details.lineup-player-row').first();
    if(await row.count()){
     await row.locator(':scope > summary').click();
     const choice=row.locator('.lineup-field-choice').first();
     await choice.locator('summary').click();
     assert.equal(await choice.locator('select[name=lineup_team] option').count(),2);
     assert(await choice.locator('select[name=override_position_id]').isVisible());
     await page.keyboard.press('Escape');
     assert.equal(await row.getAttribute('open'),null);
    }
   }
  }
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${state}/${width}: overflow`);
  await page.screenshot({path:`_deploy/football-${state}-${width}.png`,fullPage:true});
 }
 await page.setContent(fs.readFileSync('_deploy/football-training-review-preview.html','utf8'));
 assert.equal(await page.locator('[name="player_ids[]"]:checked').count(),4);
 assert.equal(await page.locator('[name="player_ids[]"][value="5"]').isChecked(),false);
 assert((await page.locator('.review-players').innerText()).includes('Sabia B'));
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`review/${width}: overflow`);
 assert.deepEqual(errors,[]);await page.close();
}console.log('PASS: treino com dois campos iguais, bancos separados, ações recolhidas e placar/campo em cinco larguras.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
