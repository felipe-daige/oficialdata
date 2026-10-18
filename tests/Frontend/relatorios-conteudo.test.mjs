import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Render real em banco isolado; todas as requisições são interceptadas, sem consultas pagas.
const fixtures = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'RELATORIOS_TESTAR_LAYOUT=1', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/consultas-relatorios.php', import.meta.url)), maxBuffer: 8 * 1024 * 1024,
}));
const publicRoot = new URL('../../public/', import.meta.url);
const manifest = JSON.parse(readFileSync(new URL('build/manifest.json', publicRoot)));
const css = manifest['resources/css/app.css'].file;
const spa = manifest['resources/js/spa.js'].file;
const evidence = new URL('../../storage/app/evidencias-frontend/relatorios-conteudo-20261011/', import.meta.url);
mkdirSync(evidence, { recursive: true });
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
const nomes = { essencial: 'Essencial', completo: 'Completo', bens: 'Busca de bens', inquilino: 'Inquilino', imovel: 'Compra de imóvel' };
try {
    for (const width of [1440, 390, 320]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            const path = url.pathname;
            if (url.hostname !== 'oficialdata.com.br') return route.fulfill({ body: '', contentType: route.request().resourceType() === 'script' ? 'application/javascript' : 'text/plain' });
            if (/^\/(build|css|js|images)\//.test(path)) {
                try { return await route.fulfill({ path: new URL(path.slice(1), publicRoot).pathname }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            const html = path === '/app/relatorios' ? fixtures.relatorios : '<h1>Dashboard</h1>';
            if (route.request().headers()['x-requested-with']) return route.fulfill({ contentType: 'text/html', body: html });
            if (path === '/app/relatorios') return route.fulfill({ contentType: 'text/html', body: fixtures.relatoriosLayout });
            if (route.request().resourceType() !== 'document') return route.fulfill({ json: { success: true, data: [], total: 0 } });
            return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="pt-BR" data-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="test"><link rel="stylesheet" href="/build/${css}"></head><body><main id="app">${html}</main><script type="module" src="/build/${spa}"></script></body></html>` });
        });
        await page.goto('https://oficialdata.com.br/app/relatorios');
        await page.waitForFunction(() => typeof window.navigateTo === 'function');
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
        await page.evaluate(() => document.fonts.ready);
        assert.equal(await page.locator('[data-rel-conteudo]').count(), 5);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        const modal = page.locator('#rel-conteudo-modal');
        for (const [tipo, nome] of Object.entries(nomes)) {
            const trigger = page.locator(`[data-rel-conteudo="${tipo}"]`);
            await trigger.scrollIntoViewIfNeeded();
            await trigger.hover();
            const tooltip = trigger.locator('[role="tooltip"]');
            assert.equal(await tooltip.isVisible(), true, 'Tooltip não apareceu ao passar o mouse');
            await page.screenshot({ path: new URL(`tooltip-${tipo}-${width}-${theme}.png`, evidence).pathname });
            // Clique pelas coordenadas do ícone, exatamente como o usuário relatou.
            const icone = await trigger.locator('svg').boundingBox();
            await page.mouse.click(icone.x + icone.width / 2, icone.y + icone.height / 2);
            await page.waitForFunction(() => document.getElementById('rel-conteudo-modal').open);
            assert.equal(await page.locator('#rel-conteudo-titulo').textContent(), nome);
            assert.equal(await page.locator('#rel-conteudo-corpo section').count() >= 3, true);
            assert.equal(await page.evaluate(() => document.body.style.overflow), 'hidden');
            assert.equal(await modal.evaluate(el => el.scrollWidth <= el.clientWidth), true);
            assert.equal(await modal.evaluate(el => { const r = el.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth && r.top >= 0 && r.bottom <= innerHeight; }), true);
            assert.equal(await modal.locator('.rel-conteudo-fechar').evaluate(el => el === document.activeElement), true);
            const contrastes = await modal.evaluate(el => {
                const luminancia = rgb => {
                    const [r, g, b] = rgb.slice(0, 3).map(v => { v /= 255; return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; });
                    return .2126 * r + .7152 * g + .0722 * b;
                };
                return [...el.querySelectorAll('h2, h3, p, button, .rel-conteudo-modal__rodape span')].map(no => {
                    const cor = getComputedStyle(no).color.match(/[\d.]+/g).map(Number);
                    let fundo, pai = no;
                    do {
                        fundo = getComputedStyle(pai).backgroundColor.match(/[\d.]+/g).map(Number);
                        pai = pai.parentElement;
                    } while (fundo[3] === 0 && pai);
                    const a = luminancia(cor), b = luminancia(fundo);
                    return (Math.max(a, b) + .05) / (Math.min(a, b) + .05);
                });
            });
            assert.equal(contrastes.every(contraste => contraste >= 4.5), true, `Contraste insuficiente: ${contrastes}`);
            // Tab fica dentro do dialog, mesmo após percorrer todos os controles.
            await page.keyboard.press('Shift+Tab');
            assert.equal(await modal.evaluate(el => el.contains(document.activeElement)), true);
            for (let i = 0; i < 5; i++) {
                await page.keyboard.press('Tab');
                assert.equal(await modal.evaluate(el => el.contains(document.activeElement)), true);
            }
            await page.locator('#rel-conteudo-corpo').evaluate(el => el.scrollTop = el.scrollHeight);
            assert.equal(await page.locator('#rel-conteudo-corpo section').last().isVisible(), true);
            await page.locator('#rel-conteudo-corpo').evaluate(el => el.scrollTop = 0);
            await page.screenshot({ path: new URL(`${tipo}-${width}-${theme}.png`, evidence).pathname });
            if (tipo === 'essencial') {
                const background = await modal.evaluate(el => getComputedStyle(el).backgroundColor);
                await page.evaluate(value => document.documentElement.dataset.theme = value, theme === 'light' ? 'dark' : 'light');
                assert.notEqual(await modal.evaluate(el => getComputedStyle(el).backgroundColor), background);
                await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
                await page.keyboard.press('Escape');
            } else if (tipo === 'completo') {
                await page.mouse.click(2, 2);
            } else {
                await modal.locator(tipo === 'bens' ? '.rel-conteudo-fechar' : '.rel-conteudo-modal__rodape button').click();
            }
            await page.waitForFunction(() => !document.getElementById('rel-conteudo-modal').open && document.body.style.overflow === '');
            assert.equal(await page.evaluate(() => document.body.style.overflow), '');
            assert.equal(await trigger.evaluate(el => el === document.activeElement), true);
            await page.keyboard.press('Tab');
            await page.keyboard.press('Shift+Tab');
            assert.equal(await tooltip.isVisible(), true, 'Tooltip não apareceu no foco por teclado');
        }
        // Sair pelo SPA com o modal aberto deve restaurar o scroll e funcionar ao voltar.
        await page.locator('[data-rel-conteudo="essencial"]').click();
        await page.evaluate(() => window.navigateTo('/app/dashboard'));
        await page.waitForSelector('#app > h1');
        assert.equal(await page.evaluate(() => document.body.style.overflow), '');
        await page.goBack();
        await page.waitForSelector('[data-rel-conteudo="imovel"]');
        await page.locator('[data-rel-conteudo="imovel"]').click();
        await page.waitForFunction(() => document.getElementById('rel-conteudo-modal').open);
        assert.equal(await page.locator('#rel-conteudo-titulo').textContent(), nomes.imovel);
        await page.keyboard.press('Escape');
        // Repetir o histórico cobre revisitas e snapshots com scripts já processados.
        for (let visita = 0; visita < 2; visita++) {
            await page.evaluate(() => window.navigateTo('/app/dashboard'));
            await page.waitForSelector('#app > h1');
            await page.goBack();
            await page.waitForSelector('[data-rel-conteudo="completo"]');
            await page.locator('[data-rel-conteudo="completo"]').click();
            await page.waitForFunction(() => document.getElementById('rel-conteudo-modal').open);
            await page.keyboard.press('Escape');
        }
        assert.deepEqual(errors, []);
        await page.close();
        console.log(`OK: cinco modais, teclado, fechamento, tema e SPA — ${width}px/${theme}`);
    }
} finally { await browser.close(); }
