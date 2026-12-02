const fs = require('node:fs');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
(async () => {
    const browser = await chromium.launch({ channel: 'msedge', headless: true });
    try {
        for (const width of [1280, 768, 390, 360]) {
            for (const state of ['public', 'invite', 'receipt', 'admin', 'admin-invite']) {
                const html = fs.readFileSync(`_deploy/player-registration-${state}-preview.html`, 'utf8');
                const page = await browser.newPage({ viewport: { width, height: 1000 } });
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                await page.route('http://registration.test/**', route => route.fulfill({ contentType: 'text/html', body: html }));
                await page.goto('http://registration.test/');
                if (state === 'public' || state === 'invite') {
                    assert.equal(await page.locator('[name=shirt_number],[name=position_id]').count(), 0);
                    assert.equal(await page.locator('[name=password]').inputValue(), '');
                    assert.equal(await page.locator('[name=confirm_password],[name=birth_date],[name=preferred_position],[name=dominant_foot]').count(), 0);
                    await page.getByRole('button', {name:'Mostrar senha', exact:true}).click();
                    assert.equal(await page.locator('[name=password]').getAttribute('type'), 'text');
                    await page.getByRole('button', {name:'Ocultar senha', exact:true}).click();
                    assert.equal(await page.locator('[name=password]').getAttribute('type'), 'password');
                    assert.equal(await page.locator('[name=password]').getAttribute('minlength'), '6');
                    assert.equal(await page.locator('[name=whatsapp]').getAttribute('required'), '');
                    assert(await page.getByLabel('Nome completo', { exact: true }).isVisible());
                    assert(await page.getByRole('button', { name: 'Enviar solicitação', exact: true }).isVisible());
                    assert.equal((await page.locator('[name=preferred_position] option').allTextContents()).some(text => /GO1|GO2/.test(text)), false);
                }
                if (state === 'receipt') {
                    assert(await page.getByRole('heading', { name: 'Solicitação enviada', exact: true }).isVisible());
                    assert.equal(await page.locator('form').count(), 0);
                }
                if (state === 'admin') {
                    await page.getByText('Criar um novo jogador a partir desta solicitação', { exact: true }).click();
                    assert(await page.locator('[name=shirt_number]').isVisible());
                    assert.equal(await page.locator('[name=roster_status]').count(), 0);
                    assert(await page.getByText('O jogador ficará disponível. Titulares e banco são definidos em Meu Time.', {exact:true}).isVisible());
                    assert.equal(await page.locator('[name=password],[name=password_hash]').count(), 0);
                }
                if (state === 'admin-invite') {
                    assert((await page.locator('#registration-invite-link').inputValue()).startsWith('http://registration.test/'));
                    await page.getByRole('button', { name: 'Copiar link', exact: true }).click();
                    assert.notEqual(await page.locator('#invite-copy-status').innerText(), '');
                }
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false, `${state}/${width}: overflow`);
                assert(await page.locator('h1').evaluate(element => { const rect = element.getBoundingClientRect(); return rect.x >= 0 && rect.right <= innerWidth + 1; }));
                assert.deepEqual(errors, []);
                await page.screenshot({ path: `_deploy/player-registration-${state}-${width}.png`, fullPage: true, animations: 'disabled' });
                await page.close();
            }
        }
        console.log('PASS: cadastro, convite, recibo e conferencia em 1280/768/390/360, campos corretos, senhas vazias, link copiavel e sem overflow.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
