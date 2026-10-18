import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync, mkdirSync } from 'node:fs';
import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';

// Blade e SPA reais; chamadas interceptadas, sem pesquisas, pedidos ou débitos de produção.
const fixtures = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'RELATORIOS_TESTAR_CARTORIOS=1', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/consultas-relatorios.php', import.meta.url)), maxBuffer: 8 * 1024 * 1024,
}));
const publicRoot = new URL('../../public/', import.meta.url);
const manifest = JSON.parse(readFileSync(new URL('build/manifest.json', publicRoot)));
const css = manifest['resources/css/app.css'].file, spa = manifest['resources/js/spa.js'].file;
const cobertura = JSON.parse(fixtures.relatorios.match(/data-cobertura='([^']*)'/)[1]);
const evidence = new URL('../../storage/app/evidencias-frontend/relatorios-estado-spa-20261011/', import.meta.url);
mkdirSync(evidence, { recursive: true });
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
try {
    for (const width of process.env.REL_ESTADO_WIDTH ? [Number(process.env.REL_ESTADO_WIDTH)] : [1440, 390]) for (const theme of process.env.REL_ESTADO_THEME ? [process.env.REL_ESTADO_THEME] : ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        page.setDefaultTimeout(8000);
        const errors = [], requests = [], documents = [];
        let delayQuote = false, scope = '999001:999001', pedidoPronto = false;
        const aguardando = { ...fixtures.pedido, aguardando_dados: true, status: 'aguardando_dados' };
        page.on('pageerror', e => errors.push(e.message));
        page.on('request', r => { if (r.resourceType() === 'document') documents.push(r.url()); });
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url()), path = url.pathname;
            const fulfill = args => route.fulfill(args).catch(() => {});
            if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                try { return fulfill({ path: new URL(path.slice(1), publicRoot).pathname }); }
                catch { return fulfill({ status: 404, body: '' }); }
            }
            if (path === '/api/csrf-token') return fulfill({ json: { csrf_token: 'test' } });
            if (req.method() === 'POST') requests.push({ path, data: req.postDataJSON() });
            if (path === '/app/relatorios/cobertura') return fulfill({ json: { cobertura, precos_bens: { DF: 23, SP: 22.62 } } });
            if (path === '/app/relatorios/alvos') return fulfill({ json: { data: [{ documento: '00000000000191', documento_formatado: '00.000.000/0001-91', nome: 'Empresa de demonstração', tipo_pessoa: 'PJ', origem: 'Cliente', uf: 'DF' }] } });
            if (path === '/app/relatorios/orcamento') {
                const body = req.postDataJSON(), ufs = body.ufs ?? ['DF'];
                if (delayQuote) { delayQuote = false; await new Promise(r => setTimeout(r, 650)); }
                return fulfill({ json: { ...fixtures.orcamento, documento: body.documento, ufs,
                    preco: { ufs: ufs.length, total: 39, base_total: 39, empresas: 5, emolumentos: 0, taxas_pesquisa: 0, imoveis_total: 0, precos_por_uf: { DF: 23, SP: 22.62 }, nacional_total: 45.62 } } });
            }
            if (path === '/app/relatorios/imovel/orcamento') return fulfill({ json: { preco_label: 'R$ 129,00', nosso_label: 'R$ 129,00', cobertura_prometida: { blocos: [] } } });
            if (path === '/app/relatorios' && req.method() === 'POST') return fulfill({ json: { pedido: aguardando } });
            if (path === '/app/relatorios/99001') return fulfill({ json: { pedido: pedidoPronto ? fixtures.pronto : aguardando } });
            let html = path === '/app/relatorios'
                ? fixtures.relatorios.replace('data-estado-escopo="999001:999001"', `data-estado-escopo="${scope}"`)
                    .replace('data-tipo-inicial=""', `data-tipo-inicial="${url.searchParams.get('tipo') || ''}"`)
                : `<h1>Outra tela: ${path}</h1>`;
            if (req.resourceType() !== 'document') return fulfill({ contentType: 'text/html', body: html });
            return fulfill({ contentType: 'text/html', body: `<!doctype html><html data-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="test"><link rel="stylesheet" href="/build/${css}"></head><body><nav><a data-link href="/app/relatorios">Relatórios</a> <a data-link href="/app/dashboard">Dashboard</a></nav><main id="app">${html}</main><script type="module" src="/build/${spa}"></script></body></html>` });
        });
        const ready = () => page.waitForFunction(() => document.getElementById('relatorios-container')?._relatoriosLigado === true);
        const step = n => page.waitForSelector(`[data-rel-passo="${n}"][aria-current="step"]`);
        const quotes = () => requests.filter(r => r.path === '/app/relatorios/orcamento').length;
        const reload = async () => { await page.reload(); await ready(); };
        const toggleSP = () => page.locator(width < 768 ? '.rel-uf[data-uf="SP"]' : '[data-mapa-rotulo="SP"]').click();
        const leaveAndReturn = async () => {
            const before = documents.length;
            await page.locator('nav > a[href="/app/dashboard"]').click();
            await page.waitForFunction(() => document.querySelector('#app h1')?.textContent.includes('Outra tela'));
            await page.goBack(); await ready();
            assert.equal(documents.length, before, 'Voltar ao relatório fez reload');
        };
        for (const origem of ['/consultas', '/app/dashboard', '/app/clientes']) {
            await page.goto('https://oficialdata.com.br' + origem);
            await page.waitForFunction(() => typeof window.navigateTo === 'function');
            await page.locator('nav > a[href="/app/relatorios"]').click(); await ready(); await step(1);
            await page.locator('#rel-novo').click(); await step(2);
            await page.locator('#rel-documento').fill('Empresa de demonstração');
            await reload(); await step(2);
            assert.equal(await page.locator('#rel-documento').inputValue(), 'Empresa de demonstração');
            await page.locator('#rel-documento').focus();
            await page.locator('[data-indice="0"]').click();
            await page.waitForFunction(() => !document.getElementById('rel-continuar').disabled);
            await page.locator('#rel-continuar').click(); await step(3);
            await page.locator('#rel-finalidade').fill('Análise de risco antes de negociar com a empresa.');
            await toggleSP();
            await page.waitForFunction(() => !document.getElementById('rel-pagar').disabled);
            await page.waitForTimeout(300);
            const before = quotes();
            await reload(); await step(3);
            assert.equal(quotes(), before, 'F5 repetiu a identificação/orçamento');
            assert.equal(await page.locator('#rel-documento').inputValue(), '00.000.000/0001-91');
            assert.match(await page.locator('#rel-finalidade').inputValue(), /Análise de risco/);
            assert.equal(await page.locator('#rel-ufs input[value="SP"]').isChecked(), true);
            await leaveAndReturn(); await step(3);
            assert.equal(quotes(), before, 'Back repetiu o orçamento');
            const current = quotes();
            await toggleSP();
            await page.waitForTimeout(500);
            assert.equal(quotes(), current + 1, 'Listeners ausentes ou duplicados depois de voltar');
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        }
        await page.screenshot({ path: new URL(`cobertura-${width}-${theme}.png`, evidence).pathname, fullPage: true });
        // Confirmação é explícita e única; F5 retoma o pedido pela leitura atual do servidor.
        await page.locator('#rel-pagar').click(); await step(4);
        const orders = requests.filter(r => r.path === '/app/relatorios').length;
        await page.locator('#rel-nascimento').fill('1980-08-07');
        await reload(); await step(4);
        assert.equal(await page.locator('#rel-nascimento').inputValue(), '1980-08-07');
        pedidoPronto = true;
        await reload(); await step(5);
        assert.equal(requests.filter(r => r.path === '/app/relatorios').length, orders);
        await leaveAndReturn(); await step(5);
        await page.locator('#rel-gerar-outro').click(); await step(1);
        await reload(); await step(1);
        assert.equal(await page.locator('#rel-documento').inputValue(), '');
        // Formatos usam estado e preços separados; novos destinos não herdam outro rascunho.
        for (const tipo of ['completo', 'bens', 'inquilino']) {
            await page.locator(`#rel-novo-${tipo}`).click(); await step(2);
            await page.locator('#rel-documento').fill('Alvo ainda não selecionado');
            await reload(); await step(2);
            assert.equal(await page.locator('#rel-tipo').inputValue(), tipo);
            assert.equal(await page.locator('#rel-documento').inputValue(), 'Alvo ainda não selecionado');
            await page.locator('[data-rel-voltar="1"]').click();
        }
        await page.locator('#rel-novo-imovel').click();
        await page.locator('#rel-imovel-matricula').fill('12345');
        await page.locator('#rel-imovel-uf').selectOption('SP');
        await page.locator('#rel-imovel-vendedores [data-v="nome"]').fill('Vendedor de demonstração');
        await page.locator('#rel-imovel-add').click();
        await page.locator('#rel-imovel-cotar').click();
        await page.waitForFunction(() => !document.getElementById('rel-imovel-pagar').disabled);
        const imovelQuotes = requests.filter(r => r.path === '/app/relatorios/imovel/orcamento').length;
        await reload();
        assert.equal(await page.locator('#rel-imovel-pedido').isVisible(), true);
        assert.equal(await page.locator('#rel-imovel-matricula').inputValue(), '12345');
        assert.equal(await page.locator('#rel-imovel-uf').inputValue(), 'SP');
        assert.equal(await page.locator('#rel-imovel-vendedores fieldset').count(), 2);
        assert.equal(await page.locator('#rel-imovel-vendedores [data-v="nome"]').first().inputValue(), 'Vendedor de demonstração');
        assert.equal(requests.filter(r => r.path === '/app/relatorios/imovel/orcamento').length, imovelQuotes);
        await leaveAndReturn();
        assert.equal(await page.locator('#rel-imovel-pedido').isVisible(), true);
        await page.screenshot({ path: new URL(`imovel-${width}-${theme}.png`, evidence).pathname, fullPage: true });
        await page.locator('#rel-imovel-fechar').click(); await step(1);
        await reload(); await step(1);
        await page.locator('nav > a[href="/app/dashboard"]').click();
        await page.waitForFunction(() => !document.getElementById('relatorios-container'));
        await page.locator('nav > a[href="/app/relatorios"]').click(); await ready(); await step(1);
        // A resposta de uma view abandonada não pode modificar uma nova instância de Relatórios.
        await page.locator('#rel-novo').click(); await step(2);
        await page.locator('#rel-documento').fill('00000000000191');
        delayQuote = true;
        const pending = page.waitForRequest(r => new URL(r.url()).pathname === '/app/relatorios/orcamento');
        await page.locator('[data-indice="0"]').click(); await pending;
        await page.locator('nav > a[href="/app/dashboard"]').click();
        await page.waitForFunction(() => !document.getElementById('relatorios-container'));
        await page.locator('nav > a[href="/app/relatorios"]').click(); await ready(); await step(1);
        await page.waitForTimeout(850); await step(1);
        assert.equal(await page.locator('#rel-documento').inputValue(), '');
        await page.locator('#rel-novo').click(); await step(2);
        await page.locator('#rel-documento').fill('Rascunho da conta anterior');
        scope = '999002:999002';
        await reload(); await step(1);
        assert.equal(await page.locator('#rel-documento').inputValue(), '', 'Rascunho vazou para outra conta/ator');
        assert.deepEqual(errors, []);
        console.log(`${width}px ${theme}: três origens SPA, F5/Back com etapas/dados/UFs, cinco formatos, pedido sem recompra, eventos únicos e resposta atrasada isolada.`);
        await page.close();
    }
} finally { await browser.close(); }
