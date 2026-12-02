const fs = require('node:fs');
const assert = require('node:assert/strict');
const {chromium} = require('playwright');

(async () => {
    const browser = await chromium.launch({channel: 'msedge', headless: true});
    try {
        for (const width of [1440, 1280, 768, 390, 360]) {
            const page = await browser.newPage({viewport: {width, height: 850}});
            await page.setContent(fs.readFileSync('_deploy/championship-evolution-preview.html', 'utf8'));
            assert.equal(await page.locator('.evolution-total').count(), 1);
            assert.equal(await page.locator('.evolution-game').count(), 3);
            assert.match(await page.locator('.evolution-total').innerText(), /Geral atual/);
            assert.match(await page.locator('.evolution-game').first().innerText(), /Após o 3º jogo/);
            assert.equal(await page.locator('.evolution-total [data-label=Pontos]').innerText(), '9');
            assert.equal(await page.locator('.evolution-game').last().locator('[data-label=Pontos]').innerText(), '8');
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false, `overflow/${width}`);
            if (width < 760) {
                assert.equal(await page.locator('.evolution-table').evaluate(e => getComputedStyle(e).minWidth), '0px');
                assert.equal(await page.locator('.evolution-table thead').isVisible(), false);
            }
            await page.screenshot({path: `_deploy/championship-evolution-${width}.png`, fullPage: true});
            await page.close();
        }
        console.log('PASS: geral no topo, ordem dos jogos, pontos acumulados e leitura em desktop/celular.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
