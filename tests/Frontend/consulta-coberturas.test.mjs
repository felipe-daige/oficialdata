import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

const fixtures = process.env.CONSULTA_COBERTURAS_FIXTURE
    ? JSON.parse(readFileSync(process.env.CONSULTA_COBERTURAS_FIXTURE))
    : JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'DB_DATABASE=oficialdata_test', '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'], {
        input: readFileSync(new URL('./fixtures/consulta-coberturas.php', import.meta.url)), maxBuffer: 10 * 1024 * 1024,
    }));
const root = new URL('../../public/', import.meta.url);
const manifest = JSON.parse(readFileSync(new URL('build/manifest.json', root)));
const css = manifest['resources/css/app.css'].file, spa = manifest['resources/js/spa.js'].file;
const evidence = new URL('../../storage/app/evidencias-frontend/consultas-desempenho-20261014/', import.meta.url);
mkdirSync(evidence, { recursive: true });
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        const errors = [], requests = [];
        let failNext = false;
        page.on('pageerror', error => { errors.push(error.message); console.error(error.message); });
        await page.route('**/*', async route => {
            const url = new URL(route.request().url()), path = url.pathname;
            if (/^\/(build|css|js|images)\//.test(path)) {
                try { return route.fulfill({ body: readFileSync(new URL(path.slice(1), root)), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : 'image/svg+xml' }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path.startsWith('/app/consultas/cobertura/')) {
                const key = path.split('/').pop(); requests.push(key);
                await new Promise(resolve => setTimeout(resolve, 100));
                if (failNext) { failNext = false; return route.fulfill({ status: 503, body: '' }); }
                return route.fulfill({ contentType: 'text/html', body: fixtures.paineis[key] });
            }
            const html = path === '/consultas' ? fixtures.alvos : path === '/app/consultas' ? fixtures.fontes : null;
            if (html !== null) {
                if (route.request().headers()['x-requested-with']) return route.fulfill({ contentType: 'text/html', body: html });
                return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html data-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="test"><link rel="stylesheet" href="/build/${css}"></head><body><script src="/js/mascaras-formulario.js"></script><script src="/js/campos-consulta.js"></script><main id="app">${html}</main><script type="module" src="/build/${spa}"></script></body></html>` });
            }
            return route.fulfill({ json: { success: true, data: [], clientes: [], grupos: [], pagination: { total: 0 }, atalhos: [] } });
        });
        await page.goto('https://consulta.oficialdata.test/app/consultas?fluxo=alvos&alvo=cliente:1');
        await page.waitForFunction(() => window.navigateTo && document.querySelector('#consulta-fontes-container')?.dataset.initialized === '1');
        assert.deepEqual(requests, [], 'Cobertura carregou antes do clique');
        assert.equal(await page.locator('#fontes-grid label.fonte-opt').count() > 100, true);
        await page.screenshot({ path: new URL(`${width}-${theme}-fontes.png`, evidence).pathname, fullPage: false });
        const panels = [
            ['municipal', 'CndMunicipal', 'cobertura-cnd-municipal-modal'], ['trf', 'Trf', 'cobertura-trf-modal'],
            ['ceat', 'Ceat', 'cobertura-ceat-modal'], ['onr', 'Onr', 'cobertura-registro-imoveis-modal'],
            ['previa', 'Previa', 'cobertura-previa-modal'], ['obito', 'Obito', 'cobertura-obito-modal'],
        ];
        for (const [key, name, id] of panels) {
            await page.evaluate(name => { window['abrirCobertura' + name](); window['abrirCobertura' + name](); }, name);
            await page.waitForSelector(`#${id}:not(.hidden)`);
            assert.equal(requests.filter(value => value === key).length, 1, 'Clique duplo duplicou a carga');
            await page.screenshot({ path: new URL(`${width}-${theme}-${key}.png`, evidence).pathname, fullPage: false });
            await page.evaluate(name => window['fecharCobertura' + name](), name);
            await page.evaluate(name => window['abrirCobertura' + name](), name);
            await page.waitForSelector(`#${id}:not(.hidden)`);
            assert.equal(requests.filter(value => value === key).length, 1, 'Reabertura repetiu a carga');
            await page.evaluate(name => window['fecharCobertura' + name](), name);
        }
        await page.evaluate(() => document.documentElement.dataset.theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
        await page.evaluate(() => window.navigateTo('/consultas'));
        await page.waitForSelector('#consulta-alvos');
        await page.goBack();
        await page.waitForSelector('#consulta-coberturas', { state: 'attached' });
        await page.waitForTimeout(300);
        assert.equal(await page.locator('#consulta-coberturas [id$="-modal"]').count(), 0, 'Snapshot restaurou painéis velhos');
        failNext = true;
        await page.evaluate(() => window.abrirCoberturaTrf());
        await page.waitForFunction(() => document.querySelector('#consulta-coberturas [role="status"]').textContent.includes('Não foi possível'));
        await page.evaluate(() => window.abrirCoberturaTrf());
        await page.waitForSelector('#cobertura-trf-modal:not(.hidden)');
        assert.equal(await page.locator('#cobertura-trf-modal').count(), 1);
        assert.deepEqual(errors, []);
        console.log(`${width}px ${theme}: catálogo, seis painéis, clique duplo, reabertura, SPA, tema e retry aprovados`);
        await page.close();
    }
} finally { await browser.close(); }
