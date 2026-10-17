import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

const root = new URL('../../', import.meta.url).pathname.replace(/\/$/, '');
const fx = JSON.parse(execFileSync('docker', [
    'exec', '-e', 'APP_ENV=testing', '-e', 'DB_DATABASE=oficialdata_test_renovacao',
    '-e', 'CACHE_STORE=array', '-e', 'QUEUE_CONNECTION=sync', '-e', 'MAIL_MAILER=array',
    'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/certidoes-resumo.php',
], { encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 }));
const evidence = root + '/storage/app/evidencias-frontend/certidoes-resumo-20261017';
mkdirSync(evidence, { recursive: true });
writeFileSync(evidence + '/email.html', fx.mail);
writeFileSync(evidence + '/whatsapp.txt', fx.whatsapp);
assert.ok(fx.pacote_base64);
writeFileSync(evidence + '/comprovantes.pdf', Buffer.from(fx.pacote_base64, 'base64'));
assert.ok(fx.whatsapp.includes('Faltou saldo. Adicione saldo'));
assert.ok(fx.whatsapp.includes('*Hoje*'));
assert.ok(fx.whatsapp.includes('*Próximos dias*'));
assert.equal(fx.anexos, 1);
assert.ok(fx.whatsapp.includes('Comprovante da fonte em anexo.'));
for (const text of [fx.whatsapp, fx.mail]) {
    assert.ok(!text.includes('R$'));
    assert.ok(!text.includes('tabela do dia'));
    assert.ok(!text.includes('O valor voltou ao saldo'));
    assert.ok(text.includes('Renovar em 04/11.'));
}

const browser = await chromium.launch({
    executablePath: '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome',
    headless: true, args: ['--no-sandbox'],
});
const results = [];
const contrast = (a, b) => {
    const lum = rgb => {
        const c = rgb.match(/[\d.]+/g).slice(0, 3).map(n => Number(n) / 255)
            .map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4);
        return c[0] * .2126 + c[1] * .7152 + c[2] * .0722;
    };
    const x = lum(a), y = lum(b);
    return (Math.max(x, y) + .05) / (Math.min(x, y) + .05);
};
try {
    for (const width of [1440, 390, 320]) for (const theme of ['light', 'dark']) {
        const context = await browser.newContext({ viewport: { width, height: 1000 }, colorScheme: theme });
        const errors = [];
        await context.route('**/*', route => {
            const p = new URL(route.request().url()).pathname;
            if (p.includes('/renovacao/previa')) return route.fulfill({ json: { success: true, previa: fx.previa } });
            if (/^\/(css|js|build)\//.test(p)) {
                try { return route.fulfill({ path: root + '/public' + p }); } catch { /* bloqueia rede */ }
            }
            return route.fulfill({ status: 200, body: '' });
        });
        const page = await context.newPage();
        page.on('pageerror', e => errors.push(e.message));
        await page.setContent(fx.mail);
        assert.ok((await page.textContent('body')).includes('Faltou saldo'));
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false);
        const mailScale = await page.locator('table[style*="table-layout: fixed"] div').evaluateAll(nodes =>
            Math.min(...nodes.map(n => parseFloat(getComputedStyle(n).fontSize))));
        assert.ok(mailScale >= 14);
        const mailColors = await page.locator('table[style*="table-layout: fixed"] div').evaluateAll(nodes => nodes.map(n => getComputedStyle(n).color));
        assert.ok(mailColors.every(c => contrast(c, 'rgb(255, 255, 255)') >= 4.5));
        await page.screenshot({ path: `${evidence}/email-${width}-${theme}.png`, fullPage: true });

        await page.setContent(fx.vencimentos);
        await page.evaluate(t => { document.documentElement.dataset.theme = t; document.documentElement.classList.toggle('dark', t === 'dark'); }, theme);
        await page.addScriptTag({ content: readFileSync(root + '/public/js/renovacao-certidao.js', 'utf8') });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false);
        const prazos = page.locator('[data-vencimento-prazo]:visible');
        assert.equal(await prazos.count(), 2);
        for (const prazo of await prazos.all()) {
            const bounds = await prazo.locator(':scope > span').evaluateAll(nodes => nodes.map(n => {
                const box = n.getBoundingClientRect();
                return { left: box.left, right: box.right, top: box.top, bottom: box.bottom };
            }));
            assert.ok(bounds[1].left >= bounds[0].right);
            assert.ok(Math.max(bounds[0].top, bounds[1].top) < Math.min(bounds[0].bottom, bounds[1].bottom));
        }
        assert.ok((await prazos.last().textContent()).includes('03/10/2026'));
        assert.ok((await prazos.last().textContent()).includes('venceu há 14 dias'));
        await page.screenshot({ path: `${evidence}/vencimentos-${width}-${theme}.png`, fullPage: true });
        await page.evaluate(() => { window.fetch = async () => ({ json: async () => ({ success: true, previa: window.__previa }) }); });
        await page.evaluate(p => { window.__previa = p; }, fx.previa);
        const button = page.locator('[data-renovacao-controle] button').filter({ hasText: 'Renovar automaticamente' }).filter({ visible: true }).first();
        await button.click();
        const modal = page.locator('#modal-renovacao-certidao');
        await modal.waitFor();
        assert.ok((await modal.textContent()).includes('1 dia útil após o vencimento'));
        assert.equal((await modal.textContent()).includes('-1'), false);
        assert.equal(await modal.evaluate(el => el.scrollWidth > el.clientWidth + 1), false);
        const before = await modal.locator('.rnc-painel').evaluate(el => getComputedStyle(el).backgroundColor);
        await page.evaluate(t => { document.documentElement.dataset.theme = t; document.documentElement.classList.toggle('dark', t === 'dark'); }, theme === 'light' ? 'dark' : 'light');
        const after = await modal.locator('.rnc-painel').evaluate(el => getComputedStyle(el).backgroundColor);
        assert.notEqual(before, after);
        await page.evaluate(t => { document.documentElement.dataset.theme = t; document.documentElement.classList.toggle('dark', t === 'dark'); }, theme);
        await modal.locator('.rnc-primario').hover();
        await modal.locator('.rnc-primario').focus();
        const cta = await modal.locator('.rnc-primario').evaluate(el => ({color:getComputedStyle(el).color, bg:getComputedStyle(el).backgroundColor}));
        assert.ok(contrast(cta.color, cta.bg) >= 4.5);
        await page.screenshot({ path: `${evidence}/modal-${width}-${theme}.png`, fullPage: true });
        await page.keyboard.press('Escape');
        assert.equal(await modal.count(), 0);
        assert.deepEqual(errors, []);
        results.push({ width, theme, mailScale, overflow: false, modalThemeToggle: true });
        await context.close();
    }
} finally { await browser.close(); }
writeFileSync(evidence + '/resultados.json', JSON.stringify(results, null, 2));
console.log(JSON.stringify(results));
