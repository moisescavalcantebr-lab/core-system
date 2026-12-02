const fs = require('node:fs');
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
(async () => {
    const browser = await chromium.launch({channel: 'msedge', headless: true});
    try {
        for (const width of [1440, 1280, 768, 390, 360]) {
            const page = await browser.newPage({viewport: {width, height: 850}});
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            for (const state of ['', '-full', '-empty', '-readonly']) {
                await page.setContent(fs.readFileSync(`_deploy/lineup-selection${state}-preview.html`, 'utf8'));
                assert.equal(await page.getByRole('link', {name: 'Ajustar limite de reservas', exact: true}).count(), 0);
                assert.equal(await page.locator('.c-lineup-presence-badge').count(), 0);
                assert.match(await page.locator('[data-lineup-tab=reserve]').innerText(), /^Banco/);
                for (const group of ['starter', 'reserve', 'available']) {
                    await page.locator(`[data-lineup-tab=${group}]`).click();
                    const section = page.locator(`[data-lineup-group=${group}]`);
                    assert(await section.isVisible());
                    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false, `${width}/${state}/${group}`);
                    if (state === '-readonly') {
                        assert.equal(await page.locator('form[action*="lineup_store.php"]').count(), 0);
                        assert.equal(await section.locator('details.lineup-player-row').count(), 0);
                        continue;
                    }
                    if (group === 'reserve' && state === '-empty') {
                        assert(await section.getByText('Nenhum reserva selecionado.', {exact: false}).isVisible());
                        continue;
                    }
                    const rows = section.locator('.lineup-player-row');
                    assert(await rows.count() > 0);
                    assert.equal(await section.locator('.lineup-row-options').first().isVisible(), false);
                    for (const row of await rows.all()) {
                        const name = await row.locator('.lineup-row-identity strong').boundingBox();
                        const trigger = await row.locator('.lineup-row-trigger').boundingBox();
                        const collapsed = await row.boundingBox();
                        assert(name.width > 25 && name.x + name.width <= trigger.x, `${width}/${group}: player name clipped`);
                        assert(collapsed.height <= 80, `${width}/${group}: collapsed row too tall`);
                        await row.locator(':scope > summary').click();
                        assert.equal(await page.locator('.lineup-player-row[open]').count(), 1);
                        if (group !== 'starter') {
                            const choice = row.locator('.lineup-field-choice');
                            assert.equal(await choice.locator('select').isVisible(), false);
                            await choice.locator('summary').click();
                            assert(await choice.locator('select').isVisible());
                            assert(await choice.getByRole('button', {name: 'Confirmar no campo', exact: true}).isVisible());
                            await choice.locator('summary').click();
                        }
                        if (group !== 'reserve') {
                            const bank = row.getByRole('button', {name: 'Colocar no banco', exact: true});
                            assert(await bank.isVisible());
                            assert.equal(await bank.isDisabled(), state === '-full' || state === '-empty');
                        }
                        if (group !== 'available') assert(await row.getByRole('button', {name: 'Retirar da convocação', exact: true}).isVisible());
                        await row.locator(':scope > summary').focus();
                        await page.keyboard.press('Escape');
                        assert.equal(await row.getAttribute('open'), null);
                    }
                    if (await rows.count() > 1) {
                        await rows.nth(0).locator(':scope > summary').click();
                        await rows.nth(1).locator(':scope > summary').click();
                        assert.equal(await rows.nth(0).getAttribute('open'), null);
                    }
                    await page.locator(`[data-lineup-tab=${group}]`).click();
                    await page.screenshot({path: `_deploy/lineup-compact${state}-${group}-${width}.png`, fullPage: true});
                    await rows.first().locator(':scope > summary').click();
                    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false);
                    await page.screenshot({path: `_deploy/lineup-compact-menu${state}-${group}-${width}.png`, fullPage: true});
                }
            }
            assert.deepEqual(errors, []);
            await page.close();
        }
        console.log('PASS: lista compacta, acoes recolhidas, um jogador aberto por vez, teclado, limites e leitura em cinco larguras.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
