const fs = require('node:fs');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
(async () => {
    const browser = await chromium.launch({ channel: 'msedge', headless: true });
    try {
        for (const width of [1280, 768, 390, 360]) {
            for (const state of ['home', 'games', 'lineup', 'private', 'championship', 'profile', 'archive', 'finance']) {
                const page = await browser.newPage({ viewport: { width, height: 900 } });
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                await page.setContent(fs.readFileSync(`_deploy/player-area-${state}-preview.html`, 'utf8'));
                assert(await page.locator('.player-area').isVisible());
                assert.equal(await page.locator('form[action*="/admin/partidas/"]').count(), 0);
                assert.equal(await page.locator('button[value=confirmed],button[value=declined]').count(), 0);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false, `${state}/${width}`);
                if (state === 'lineup') {
                    assert(await page.getByRole('heading', { name: 'Escalação publicada' }).isVisible());
                    assert.equal(await page.locator('form').count(), 0);
                }
                if (state === 'private') assert.equal(await page.getByText('Atleta 2', { exact: true }).count(), 0);
                if (state === 'profile') {
                    assert.equal(await page.locator('[name=name],[name=role],[name=player_id]').count(), 0);
                    assert(await page.locator('[name=current_password]').isVisible());
                }
                assert.deepEqual(errors, []);
                await page.screenshot({ path: `_deploy/player-area-${state}-${width}.png`, fullPage: true });
                await page.close();
            }
        }
        console.log('PASS: area do jogador em 1280/768/390/360, sem acoes administrativas, rascunho privado, perfil limitado e sem overflow.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
