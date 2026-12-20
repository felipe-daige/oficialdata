import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import assert from 'node:assert/strict';

// Geradas por FiltrosAutomaticosTest com FILTROS_FIXTURE; nenhum transporte externo.
const fixtures = JSON.parse(readFileSync(process.env.FILTROS_FIXTURE || '/tmp/filtros-fixtures.json'));
const evidence = '/var/www/html/oficialdata/assets-privados/filtros-auto-20261114';
mkdirSync(evidence, { recursive: true });
const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome', args: ['--no-sandbox'] });

function resposta(html, url) {
    html = html.replace(/<input\b[^>]*>/g, tag => {
        const nome = tag.match(/name="([^"]+)"/)?.[1];
        if (!nome || !['busca', 'q'].includes(nome)) return tag;
        const valor = (url.searchParams.get(nome) || '').replaceAll('&', '&amp;').replaceAll('"', '&quot;').replaceAll('<', '&lt;');
        return tag.replace(/value="[^"]*"/, `value="${valor}"`);
    });
    html = html.replace(/<select\b[^>]*>[\s\S]*?<\/select>/g, tag => {
        const nome = tag.match(/name="([^"]+)"/)?.[1];
        if (!nome || !url.searchParams.has(nome)) return tag;
        return tag.replace(/\sselected(?:="[^"]*")?/g, '').replace(/<option\b[^>]*>/g, option =>
            option.match(/value="([^"]*)"/)?.[1] === url.searchParams.get(nome) ? option.replace('>', ' selected>') : option);
    });
    const termo = url.searchParams.get('busca') || url.searchParams.get('q') || '';
    const pagina = new URL(url); pagina.searchParams.set('page', '2');
    return html + `<p id="prova-filtro">${termo.replaceAll('<', '&lt;')}</p><a id="prova-pagina" href="${pagina}">Página seguinte</a>`;
}

try {
    for (const [path, fixture] of Object.entries(fixtures)) for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        if (process.env.FILTROS_ROTA && !path.includes(process.env.FILTROS_ROTA)) continue;
        const page = await browser.newPage({ viewport: { width, height: 1000 }, locale: 'pt-BR' });
        page.setDefaultTimeout(15000);
        const requests = [];
        await page.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url()), p = url.pathname;
            if (/^\/(build|css|js|images|binary_files)\//.test(p)) {
                try { return route.fulfill({ body: readFileSync('/var/www/html/oficialdata/public' + p), contentType: p.endsWith('.js') ? 'application/javascript' : p.endsWith('.css') ? 'text/css' : p.endsWith('.svg') ? 'image/svg+xml' : 'application/octet-stream' }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (fixtures[p]) {
                if (req.headers()['x-requested-with']) {
                    requests.push(url.search);
                    if (url.searchParams.get('busca') === 'falha') return route.fulfill({ status: 503, body: 'Indisponível' });
                    if ((url.searchParams.get('busca') || url.searchParams.get('q')) === 'lucia') await new Promise(r => setTimeout(r, 650));
                    return route.fulfill({ contentType: 'text/html', body: resposta(fixtures[p].partial, url) }).catch(() => {});
                }
                return route.fulfill({ contentType: 'text/html', body: fixtures[p].layout });
            }
            return route.fulfill({ json: { success: true, data: [], csrf_token: 'fixture' } });
        });
        await page.goto('https://oficialdata.com.br' + path);
        const campo = page.locator('form[data-filtros-auto] input[name="busca"], form[data-filtros-auto] input[name="q"]');
        await campo.waitFor({ state: 'visible' });
        await campo.fill('lucia');
        await page.waitForTimeout(450);
        await campo.fill('helena');
        await page.waitForFunction(() => document.querySelector('#prova-filtro')?.textContent === 'helena');
        await page.waitForTimeout(500);
        assert.equal(await campo.inputValue(), 'helena');
        assert.equal(await campo.evaluate(el => document.activeElement === el), true);
        assert.equal(await page.locator('#prova-filtro').textContent(), 'helena');
        if (path === '/app/monitoramento/historico' && width === 1440 && theme === 'light') {
            await page.locator('select[name="status"]').selectOption('erro');
            await page.waitForFunction(() => new URL(location.href).searchParams.get('status') === 'erro');
            assert.equal(await page.locator('select[name="status"]').inputValue(), 'erro');
            await campo.fill('falha');
            await page.waitForFunction(() => document.querySelector('[data-filtros-aviso]')?.textContent.includes('Não foi possível'));
            assert.equal(await page.locator('#prova-filtro').textContent(), 'helena');
            await page.getByRole('link', { name: 'Limpar', exact: true }).click();
            await page.waitForFunction(() => !location.search);
            assert.equal(await campo.inputValue(), '');
            assert.equal(await page.locator('select[name="status"]').inputValue(), '');
        }
        await page.locator('#prova-pagina').click();
        await page.waitForURL(/page=2/);
        await campo.fill('nome novo');
        await page.waitForFunction(() => document.querySelector('#prova-filtro')?.textContent === 'nome novo');
        assert(!new URL(page.url()).searchParams.has('page'));
        await campo.fill('');
        await page.waitForFunction(() => document.querySelector('#prova-filtro')?.textContent === '');
        assert(!new URL(page.url()).searchParams.has('busca'));
        assert(!new URL(page.url()).searchParams.has('q'));
        // Restauração do DOM da SPA deve continuar respondendo aos eventos delegados.
        await page.evaluate(() => window.navigateTo(location.href));
        await campo.fill('retorno');
        await page.waitForFunction(() => document.querySelector('#prova-filtro')?.textContent === 'retorno');
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        await campo.focus();
        await page.locator('form[data-filtros-auto]').screenshot({ path: `${evidence}/${path.replaceAll('/', '-')}-${width}-${theme}.png` });
        console.log('OK', path, width, theme, requests.length, 'requisições');
        await page.close();
    }
} finally { await browser.close(); }
