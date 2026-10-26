import { chromium } from '../Browser/Admin/playwright.mjs';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Blade/layout e grafos reais, somente leitura. Todo transporte do navegador é interceptado.
const evidence = '/var/www/html/assets-privados/investigacao-canvas-validacao';
mkdirSync(evidence, { recursive: true });
const browser = await chromium.launch({ headless: true, executablePath: '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome', args: ['--no-sandbox'] });
const results = [];
try {
    for (const id of [20, 4]) {
        const fixture = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', `INV_CANVAS_ID=${id}`, 'oficialdata-app-1', 'php'], {
            input: readFileSync(new URL('./fixtures/investigacao-canvas.php', import.meta.url)), maxBuffer: 20 * 1024 * 1024,
        }));
        // Câmera sem posição salva para que as capturas mostrem o alvo. Não grava o quadro.
        fixture.grafo.viewport = {};
        for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
            const page = await browser.newPage({ viewport: { width, height: 960 }, colorScheme: theme, isMobile: width < 620, hasTouch: width < 620 });
            const errors = [], writes = [];
            page.on('pageerror', e => errors.push(e.message));
            await page.addInitScript(theme => {
                localStorage.setItem('oficialdata-theme', theme);
                window.EventSource = class { close() {} addEventListener() {} };
            }, theme);
            await page.route('**/*', async route => {
                const req = route.request(), url = new URL(req.url()), path = url.pathname;
                if (req.method() !== 'GET') { writes.push(path); return route.fulfill({ json: { success: true } }); }
                if (path.endsWith('/grafo')) return route.fulfill({ json: fixture.grafo });
                if (path === `/app/investigacao/${id}`) return route.fulfill({ body: fixture.html, contentType: 'text/html' });
                if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                    try { return route.fulfill({ body: readFileSync('/var/www/html/public' + path), contentType:
                        path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'application/octet-stream' }); }
                    catch { return route.fulfill({ status: 404, body: '' }); }
                }
                if (req.resourceType() === 'script') return route.fulfill({ body: '', contentType: 'application/javascript' });
                return route.fulfill({ json: { success: true, csrf_token: 'teste', data: [], total: 0 } });
            });
            await page.goto(`https://canvas.oficialdata.test/app/investigacao/${id}`);
            await page.waitForSelector('.inv-no');
            await page.evaluate(() => document.fonts.ready);
            await page.waitForTimeout(150);
            assert.match(await page.locator('#inv-resumo-caso').innerText(), new RegExp(`${fixture.grafo.resumo_caso.consultas} consultas feitas`));
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            const bar = await page.locator('.inv-casebar').boundingBox();
            const toolbar = await page.locator('.inv-toolbar').boundingBox();
            assert.ok(toolbar.y >= bar.y + bar.height, 'Ferramentas abaixo da faixa.');
            await page.screenshot({ path: `${evidence}/${id}-${width}-${theme}.png` });
            const toggle = page.locator('[data-theme-toggle]:visible').first();
            if (await toggle.count()) {
                await toggle.click();
                assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), theme === 'light' ? 'dark' : 'light');
                await toggle.click();
            }
            assert.deepEqual(errors, []);
            assert.ok(writes.every(path => path.endsWith('/salvar')), 'Nenhuma execução paga.');
            results.push({ id, width, theme, nos: fixture.grafo.nos.length, resumo: fixture.grafo.resumo_caso, errors });
            console.log(`OK canvas ${id} ${width}/${theme}`);
            await page.close();
        }
    }
} finally {
    await browser.close();
    writeFileSync(`${evidence}/resultados.json`, JSON.stringify(results, null, 2));
}
