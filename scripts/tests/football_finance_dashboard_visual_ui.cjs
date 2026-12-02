const fs = require('node:fs');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
(async () => {
    const browser = await chromium.launch({ channel: 'msedge', headless: true });
    try {
        for (const width of [1280, 768, 390, 360]) {
            const signatures = [];
            for (const plan of ['gratis', 'start']) {
                const page = await browser.newPage({ viewport: { width, height: 900 } });
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                await page.setContent(fs.readFileSync(`_deploy/football-finance-dashboard-${plan}-preview.html`, 'utf8'));
                assert(await page.locator('.football-finance-dashboard').isVisible());
                assert.equal(await page.getByRole('heading', { name: 'Caixa do time', exact: true }).count(), 1);
                assert.equal(await page.locator('.dash-metric-card--primary').isVisible(), plan === 'gratis');
                assert.equal(await page.locator('[data-start-money]').count(), plan === 'start' ? 4 : 0);
                signatures.push(await page.locator('.dash-pair-card').evaluate(element => {
                    const style = getComputedStyle(element);
                    return [style.borderRadius, style.padding, style.backgroundColor];
                }));
                await page.locator('[data-finance-chart-tab=m12]').click();
                assert(await page.locator('[data-finance-chart-set=m12]').isVisible());
                assert.equal(await page.locator('[data-finance-chart-set=m6]').isVisible(), false);
                await page.locator('[data-finance-chart-tab=m6]').click();
                assert(await page.locator('[data-finance-chart-set=m6]').isVisible());
                assert.equal(await page.locator('[data-finance-chart-tab=years]').count(), plan === 'start' ? 1 : 0);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false, `${plan}/${width}: overflow`);
                assert.deepEqual(errors, []);
                await page.screenshot({ path: `_deploy/football-finance-dashboard-${plan}-${width}.png`, fullPage: true });
                await page.close();
            }
            assert.deepEqual(signatures[0], signatures[1], `${width}: card styles differ between plans`);
        }
        console.log('PASS: Financeiro Gratis/Start com cards iguais, cabecalho unico, graficos funcionais e sem overflow em 1280/768/390/360.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
