import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Views e bundle reais; somente transporte e dados são sintéticos. Sem escrita ou consulta paga.
const fixtures = JSON.parse(execFileSync('docker', ['exec', '-i', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/consultas-relatorios.php', import.meta.url)), maxBuffer: 8 * 1024 * 1024,
}));
const publicRoot = new URL('../../public/', import.meta.url);
const manifest = JSON.parse(readFileSync(new URL('build/manifest.json', publicRoot)));
const css = manifest['resources/css/app.css'].file, spa = manifest['resources/js/spa.js'].file;
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        page.setDefaultTimeout(8000);
        const errors = [], warnings = [], documents = [];
        page.on('pageerror', e => errors.push(e.message));
        page.on('console', m => { if (['error', 'warning'].includes(m.type())) warnings.push(m.text()); });
        page.on('request', r => { if (r.resourceType() === 'document') documents.push(r.url()); });
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url()), path = url.pathname;
            if (/^\/(build|css|js|images)\//.test(path)) {
                try {
                    return await route.fulfill({ body: readFileSync(new URL(path.slice(1), publicRoot)),
                        contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : 'image/svg+xml' });
                } catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            if (path === '/app/relatorios/alvos') return route.fulfill({ json: { success: true, data: [{ documento: '00000000000191', documento_formatado: '00.000.000/0001-91', nome: 'Empresa de demonstração', tipo_pessoa: 'PJ', origem: 'Cliente', uf: 'DF' }] } });
            if (path === '/app/relatorios/orcamento') return route.fulfill({ json: fixtures.orcamento });
            if (path === '/app/relatorios/99001') return route.fulfill({ json: { success: true, pedido: fixtures.pronto } });
            let html = path === '/consultas' ? fixtures.alvos : path === '/app/relatorios/historico' ? fixtures.historico : path === '/app/relatorios' ? fixtures.relatorios : path === '/app/dashboard' ? '<h1>Dashboard</h1>' : null;
            if (path === '/app/relatorios' && url.searchParams.has('pedido')) html = html.replace('var pedidoSelecionado = null;', 'var pedidoSelecionado = ' + JSON.stringify(fixtures.pedido) + ';');
            if (html !== null) {
                if (req.headers()['x-requested-with']) return route.fulfill({ contentType: 'text/html', body: html });
                return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html data-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="test"><link rel="stylesheet" href="/build/${css}"></head><body><nav><a data-link href="/consultas">Consultas</a><a data-link href="/app/relatorios">Relatórios</a><a data-link href="/app/dashboard">Dashboard</a></nav><main id="app">${html}</main><script type="module" src="/build/${spa}"></script></body></html>` });
            }
            return route.fulfill({ json: { success: true, data: [], clientes: [], grupos: [], pagination: { total: 0 }, atalhos: [] } });
        });
        const settled = () => page.waitForTimeout(700);
        const chooseImovel = async () => {
            const button = page.locator('[data-entrada="imovel"]');
            await button.click();
            assert.equal(await page.locator('#ca-especifica').evaluate(el => el.open), true, 'Alvos perdeu os listeners');
            await page.locator('[data-ce-fechar]').first().click();
        };
        const chooseReport = async () => {
            await page.locator('#rel-novo').click();
            assert.equal(await page.locator('#rel-form').isVisible(), true);
            assert.equal(await page.locator('[data-rel-inicial]').first().isVisible(), false);
            assert.equal(await page.locator('[data-rel-inicial]').last().isVisible(), false);
        };
        const chooseImovelReport = async () => {
            await page.locator('#rel-novo-imovel').click();
            assert.equal(await page.locator('#rel-imovel-pedido').isVisible(), true, 'Compra de imóvel perdeu os listeners');
            assert.equal(await page.locator('[data-rel-inicial]').last().isVisible(), false);
        };

        // A primeira entrada é capturada depois do script da view ligar seus eventos.
        await page.goto('https://oficialdata.com.br/consultas');
        await page.waitForFunction(() => typeof window.navigateTo === 'function');
        await settled();
        await chooseImovel();
        await page.locator('nav > [href="/app/relatorios"]').click();
        await settled();
        await chooseReport();
        await page.goBack();
        await settled();
        await chooseImovel();
        await page.screenshot({ path: `/tmp/consultas-spa-${width}-${theme}.png`, fullPage: true });
        await page.goForward();
        await settled();
        assert.equal(await page.locator('#rel-form').isVisible(), true, 'Avançar perdeu a etapa do relatório');
        await page.locator('[data-rel-passo="1"]').click();
        await chooseReport();
        await page.screenshot({ path: `/tmp/relatorios-spa-${width}-${theme}.png`, fullPage: true });
        assert.equal(documents.length, 1, 'Links autenticados saíram do SPA');

        // Compra de imóvel também guarda uma marca de init no carregamento direto.
        await page.goto('https://oficialdata.com.br/app/relatorios');
        await page.waitForFunction(() => typeof window.navigateTo === 'function');
        await settled();
        await page.locator('[data-rel-passo="1"]').click();
        await chooseImovelReport();
        await page.locator('nav > [href="/app/dashboard"]').click();
        await settled();
        await page.goBack();
        await settled();
        assert.equal(await page.locator('#rel-imovel-pedido').isVisible(), true, 'Voltar perdeu a seleção de Compra de imóvel');
        await page.locator('#rel-imovel-add').click();
        assert.equal(await page.locator('#rel-imovel-vendedores fieldset').count(), 2, 'Compra de imóvel perdeu os listeners');
        assert.equal(documents.length, 2, 'O histórico fez reload');
        await page.locator('#rel-imovel-fechar').click();
        assert.equal(await page.locator('[data-rel-inicial]').last().isVisible(), true);
        await page.locator('.rel-hero [data-rel-inicial]').click();
        await settled();
        assert.equal(new URL(page.url()).pathname, '/app/relatorios/historico');
        assert.equal(await page.locator('.sidebar [data-grupo-produto="relatorios"] [data-sidebar-group-item][aria-current="page"]').textContent().then(s => s.trim()), 'Histórico');
        assert.equal(await page.locator('#rel-hist-busca').isVisible(), true);
        assert.equal(await page.locator('.rel-tabela a').filter({ hasText: 'Baixar PDF' }).count(), 1);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'Histórico transbordou');
        await page.locator('#rel-hist-busca').focus();
        assert.equal(await page.locator('.rel-hero .rel-btn--primario').evaluate(el => getComputedStyle(el).color), 'rgb(255, 255, 255)');
        const background = await page.locator('#relatorios-container').evaluate(el => getComputedStyle(el).backgroundColor);
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme === 'light' ? 'dark' : 'light');
        assert.notEqual(await page.locator('#relatorios-container').evaluate(el => getComputedStyle(el).backgroundColor), background, 'Alternância de tema não alterou a superfície');
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
        await page.screenshot({ path: `/tmp/relatorios-historico-${width}-${theme}.png`, fullPage: true });
        await page.locator('a[href*="page=2"]:visible').first().click();
        await settled();
        assert.equal(new URL(page.url()).searchParams.get('page'), '2');
        await page.goBack();
        await settled();
        await page.locator('.rel-tabela a').filter({ hasText: 'Acompanhar' }).click();
        await page.waitForSelector('[data-rel-passo="4"][aria-current="step"]');
        assert.equal(await page.locator('[data-rel-inicial]').last().isVisible(), false);
        await page.waitForSelector('[data-rel-passo="5"][aria-current="step"]');
        assert.equal(await page.locator('[data-rel-inicial]').last().isVisible(), false);
        await page.locator('#rel-gerar-outro').click();
        assert.equal(await page.locator('[data-rel-inicial]').last().isVisible(), true);
        await chooseReport();
        await page.locator('#rel-documento').fill('00000000000191');
        await page.locator('[data-indice="0"]').click();
        await page.waitForFunction(() => !document.getElementById('rel-continuar').disabled);
        await page.locator('#rel-continuar').click();
        assert.equal(await page.locator('[data-rel-passo="3"]').getAttribute('aria-current'), 'step');
        assert.equal(await page.locator('[data-rel-inicial]').last().isVisible(), false);
        await page.locator('[data-rel-passo="1"]').click();
        assert.equal(await page.locator('[data-rel-inicial]').last().isVisible(), true);
        assert.equal(documents.length, 2, 'Página de histórico saiu do SPA');
        assert.deepEqual(errors, []);
        assert.deepEqual(warnings, []);
        console.log(JSON.stringify({ width, theme, consultas: 'ok', relatorios: 'ok', errors }));
        await page.close();
    }
} finally { await browser.close(); }
