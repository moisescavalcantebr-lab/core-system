const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');
const root = path.resolve(__dirname, '../..');
(async () => {
  const browser = await chromium.launch({channel:'msedge',headless:true});
  try {
    for (const width of [1280,360]) {
      const page = await browser.newPage({viewport:{width,height:900}});await page.setViewportSize({width,height:900});
      const errors = [];
      page.on('pageerror',error=>errors.push(error.message));
      for (const name of ['championship','training','tracking-edit','tracking-index','friendly','friendly-lineup','friendly-create','friendly-edit','friendly-stats','free-index']) {
        await page.route('http://football-test.local/**',route=>route.fulfill({contentType:'text/html',body:fs.readFileSync(path.join(root,`_deploy/football-${name}-preview.html`),'utf8')}));
        await page.goto(`http://football-test.local/${name}`);
        if(name==='free-index'&&(await page.locator('.c-competition-card').count()!==1||!await page.getByRole('heading',{name:'Amistoso',exact:true}).isVisible()))throw new Error('Gratis deve mostrar apenas Amistoso');
        if (name==='championship') {
          if (!await page.getByText('Pontos do meu time',{exact:true}).isVisible()) throw new Error('Pontos ausentes');
          if (!await page.getByText('Posição oficial',{exact:true}).isVisible()) throw new Error('Posicao ausente');
          const points = page.locator('.c-dashboard-card').filter({has:page.getByText('Pontos do meu time',{exact:true})});
          if (await points.locator('.c-metric').innerText() !== '4') throw new Error('Pontos do campeonato incorretos');
        }
        if (name==='tracking-edit' && await page.locator('[name=official_position]').inputValue()!=='4') throw new Error('Posicao nao recuperada');
        if(name==='friendly-create'){if(await page.locator('select[name=lineup_mode]').count()||await page.locator('input[name=lineup_mode]').inputValue()!=='team_roster')throw Error('Criacao oferece outro modo');}
        if(name==='friendly-edit'){if(await page.locator('[name=score_a],[name=score_b],[name=status],[name=lineup_mode],[name=match_fee]').count())throw Error('Edicao de agendamento exibe campos de resultado');if(!await page.locator('#matchScheduleEditForm').isVisible())throw Error('Formulario de agendamento ausente');}
        if (name==='friendly-stats' && (await page.getByText('Pontos do meu time',{exact:true}).count() || !await page.getByText('Desempenho',{exact:true}).isVisible())) throw new Error('Resumo do amistoso incorreto');
        if (name==='friendly' || name==='friendly-lineup') {
          const toggle=page.locator('[data-lineup-field-toggle]');if(await toggle.isVisible())await toggle.click();
          const selector = '.c-lineup-token';
          const attacker = page.locator(selector).filter({has:page.getByText('Atleta 2',{exact:true})});
          if (!await attacker.isVisible() || await attacker.locator('small').innerText()!=='CA') throw new Error('Posicao escalada nao aparece no amistoso');
          if (!await attacker.locator('img, span').first().isVisible()) throw new Error('Avatar do amistoso ausente');
        }
        if (await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)) throw new Error(`Overflow ${name}/${width}`);
        await page.screenshot({path:path.join(root,`_deploy/football-${name}-${width}.png`),fullPage:true});
      }
      if (errors.length) throw new Error(errors.join('\n'));
      await page.close();
    }
    console.log('PASS: campeonato, treino e posicao oficial em desktop/celular, sem overflow ou erros JS.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
