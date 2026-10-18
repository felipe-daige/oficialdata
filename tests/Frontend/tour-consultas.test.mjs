import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';

// HTML Blade real, conta sintética e transporte local. Não executa consultas.
const fixture = process.env.TOUR_FIXTURE
    ? JSON.parse(readFileSync(process.env.TOUR_FIXTURE))
    : JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'DB_DATABASE=oficialdata_test', '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'], {
        input: readFileSync(new URL('./fixtures/consulta-categorias.php', import.meta.url)), maxBuffer: 20 * 1024 * 1024,
    }));
const evidence = '/tmp/tutorial-consultas-validacao';
mkdirSync(evidence, { recursive: true });
const browser = await chromium.launch({ headless: true, executablePath: '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome', args: ['--no-sandbox'] });
try {
    for (const width of [1440, 390, 320]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: width < 640 ? 844 : 1000 } });
        const errors = [], executions = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.addInitScript(value => localStorage.setItem('oficialdata-theme', value), theme);
        await page.route('**/*', async route => {
            const request = route.request(), url = new URL(request.url()), path = url.pathname;
            if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                try { return route.fulfill({ body: readFileSync(new URL('../../public' + path, import.meta.url)), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : 'image/svg+xml' }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path.endsWith('/executar')) executions.push(path);
            if (path.includes('/nova/clientes')) return route.fulfill({ json: { success: true, data: [{ id: 1, nome: 'Agro Vale Comércio Ltda.', documento: '00000000000191', uf: 'DF' }] } });
            if (path.includes('calcular-custo')) return route.fulfill({ json: { success: true, custo_total_reais: 0, saldo_suficiente: true, saldo_disponivel_reais: 200, fontes_resumo: [] } });
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            const html = path === '/consultas' ? fixture.alvos : path === '/app/consultas' ? fixture.fontes : null;
            if (html) return route.fulfill({ contentType: 'text/html', body: request.headers()['x-requested-with'] ? html : fixture.layout.replace(fixture.alvos, html) });
            if (['script', 'stylesheet'].includes(request.resourceType())) return route.fulfill({ body: '', contentType: request.resourceType() === 'script' ? 'application/javascript' : 'text/css' });
            return route.fulfill({ json: { success: true, data: [], atalhos: [], grupos: [] } });
        });
        async function step(name, capture = true) {
            await page.waitForFunction(text => document.querySelector('.tg-titulo')?.textContent === text, name);
            await page.waitForTimeout(550);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            const balloon = await page.locator('.tg-balao').boundingBox();
            assert.ok(balloon.x >= 0 && balloon.x + balloon.width <= width && balloon.y >= 0 && balloon.y + balloon.height <= (width < 640 ? 844 : 1000), JSON.stringify({ name, balloon }));
            if (capture) await page.screenshot({ path: `${evidence}/${width}-${theme}-${name.replaceAll(' ', '-')}.png` });
        }
        async function next() { await page.locator('.tg-acoes button').last().click(); }
        await page.goto('http://localhost/consultas');
        await page.locator('#ca-campo').waitFor();
        await page.locator('[data-topbar-tour]:visible').first().click();
        await step('Monte sua consulta');
        await next();
        await step('Pessoa ou empresa é o caminho principal');
        await next();
        await step('Busque quem você quer consultar');
        await page.locator('#ca-campo').fill('Agro');
        await step('Adicione aos selecionados');
        await page.locator('#ca-sug .ca-sug-item').first().click();
        await step('Seus selecionados');
        await next();
        await step('Ou marque direto da carteira');
        await next();
        await step('Agora escolha o que consultar');
        await page.locator('#ca-mob-continuar').click();
        await step('Seus alvos vieram junto');
        await next();
        await step('Explore o catálogo por categorias');
        await next();
        await step('Marque o que quer consultar');
        await page.locator('#consulta-filtro-busca').fill('CNDT');
        await page.locator('label.fonte-opt:visible').filter({ has: page.locator('input[value="cndt"]') }).click();
        await step('Preço na hora');
        await next();
        await step('Confirme e consulte');
        await next();
        assert.equal(await page.locator('.tg').count(), 0);
        await page.locator('[data-topbar-tour]:visible').first().click();
        await step('Seus alvos vieram junto', false);
        await page.keyboard.press('Escape');
        assert.equal(await page.locator('.tg').count(), 0);
        assert.deepEqual(executions, []);
        assert.deepEqual(errors, []);
        console.log(`OK ${width}px ${theme}: 12 passos, navegação SPA, reabertura e Esc`);
        await page.close();
    }
} finally { await browser.close(); }
