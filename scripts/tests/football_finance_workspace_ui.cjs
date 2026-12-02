const fs = require('node:fs');
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const sections = ['index', 'lancamentos', 'categories', 'time_cobrancas', 'time_grupo', 'time_creditos', 'time_saques', 'time_caixas', 'time_elenco', 'wallet_requests', 'settings'];

(async () => {
    const browser = await chromium.launch({channel: 'msedge', headless: true});
    try {
        for (const width of [1440, 1280, 768, 390, 360]) {
            const page = await browser.newPage({viewport: {width, height: 900}});
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            for (const section of sections) {
                await page.setContent(fs.readFileSync(`_deploy/finance-workspace-${section}-preview.html`, 'utf8'));
                const nav = page.locator('.finance-section-nav');
                assert.equal(await nav.count(), 1, section);
                assert.equal(await nav.locator('a').count(), 11, section);
                assert.equal(await nav.locator('[aria-current=page]').count(), 1, section);
                assert.equal(await nav.locator('[aria-current=page]').getAttribute('href'), `/projects/finance-test/web/admin/financeiro/${section}.php`, section);
                assert.equal(await page.locator('h1').count(), 1, section);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false, `${section}/${width}: page overflow`);
                const cards = page.locator('.c-page-content > .c-card, .finance-summary-card, .finance-recent-card');
                for (const radius of await cards.evaluateAll(elements => elements.map(element => getComputedStyle(element).borderTopRightRadius))) assert.equal(radius, '10px', section);
                const targets = nav.locator('a');
                for (const height of await targets.evaluateAll(elements => elements.map(element => element.getBoundingClientRect().height))) assert(height >= (width <= 700 ? 42 : 38), `${section}: navigation target`);
                const hidden = await page.locator('[hidden]').evaluateAll(elements => elements.every(element => getComputedStyle(element).display === 'none'));
                assert(hidden, `${section}: hidden control visible`);
                await page.screenshot({path: `_deploy/finance-workspace-${section}-${width}.png`, fullPage: true});
            }
            assert.deepEqual(errors, []);
            await page.close();
        }
        console.log('PASS: onze secoes financeiras padronizadas, navegacao ativa, cards e controles em cinco larguras.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
