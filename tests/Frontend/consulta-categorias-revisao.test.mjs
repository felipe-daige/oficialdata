import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Blade, shell, catálogo e scripts reais. Transporte interceptado; nenhum débito ou envio à origem.
const fixtures = process.env.CONSULTA_CATEGORIAS_FIXTURE
    ? JSON.parse(readFileSync(process.env.CONSULTA_CATEGORIAS_FIXTURE))
    : JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'DB_DATABASE=oficialdata_test', '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'], {
        input: readFileSync(new URL('./fixtures/consulta-categorias.php', import.meta.url)), maxBuffer: 20 * 1024 * 1024,
    }));
const root = new URL('../../public/', import.meta.url);
const phase = process.env.REVISAO_ANTES ? 'antes' : 'depois';
const evidence = new URL('../../assets-privados/consulta-ajustes-20261017/' + phase + '/', import.meta.url);
mkdirSync(evidence, { recursive: true });
const clientes = [
    { id: 1, nome: 'Agro Vale Comércio Ltda.', documento: '00000000000191', municipio: 'Brasília', uf: 'DF', alerta_label: 'Vencendo', alerta_nivel: 'vencendo', alerta_motivo_curto: 'CND Federal vence em 3 dias' },
    { id: 2, nome: 'Aurora Serviços Ltda.', documento: '11222333000181', municipio: 'São Paulo', uf: 'SP', alerta_label: 'Apontamento', alerta_motivo_curto: 'CNDT positiva em 12/10/2026' },
    { id: 3, nome: 'Marina Costa', documento: '52998224725', tipo_pessoa: 'PF', municipio: 'Campinas', uf: 'SP' },
    { id: 4, nome: 'Vértice Logística e Distribuição Nacional Ltda.', documento: '33444555000181', municipio: 'Curitiba', uf: 'PR' },
];
const executable = process.env.CHROMIUM_PATH || '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome';
const browser = await chromium.launch({ headless: true, ...(existsSync(executable) ? { executablePath: executable } : {}), args: ['--no-sandbox'] });
try {
    for (const width of (process.env.CONSULTA_CATEGORIAS_LARGURAS || '1440,1024,390,320').split(',').map(Number)) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: width < 640 ? 844 : 1000 } });
        page.setDefaultTimeout(10000);
        const errors = [], executions = [];
        let quoteFailure = false, quoteValue = 0;
        page.on('pageerror', error => { errors.push(error.message); console.error(error.stack); });
        await page.addInitScript(value => localStorage.setItem('oficialdata-theme', value), theme);
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url()), path = url.pathname;
            if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                try { return route.fulfill({ body: readFileSync(new URL(path.slice(1), root)), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'image/png' }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path.includes('/alvos/atalhos')) return route.fulfill({ json: { success: true, atalhos: { atencao: { total: 2, itens: [
                { ref: 'cliente:1', motivos: [{ tipo: 'vencendo', fonte: 'CND Federal', dias: 3, valida_ate: '2026-10-20' }] },
                { ref: 'cliente:2', motivos: [{ tipo: 'apontamento', fonte: 'CNDT', data: '2026-10-12', explica: 'Indica débito trabalhista registrado.', lote_id: 99001 }] },
            ] }, nomes: Object.fromEntries(clientes.map(item => ['cliente:' + item.id, { nome: item.nome, doc: item.documento, tipo_pessoa: item.tipo_pessoa || 'PJ', uf: item.uf }])) } } });
            if (path.includes('/nova/clientes')) {
                const busca = (url.searchParams.get('busca') || '').toLowerCase();
                return route.fulfill({ json: { success: true, data: clientes.filter(item => !busca || item.nome.toLowerCase().includes(busca)) } });
            }
            if (path.includes('calcular-custo')) {
                await new Promise(resolve => setTimeout(resolve, 100));
                return route.fulfill({ json: quoteFailure ? { success: false, error: 'Falha simulada da cotação' } : { success: true, custo_total_reais: quoteValue, saldo_suficiente: true, saldo_disponivel_reais: 200, fontes_resumo: [] } });
            }
            if (path === '/app/consulta/meus-planos' && req.method() === 'POST') return route.fulfill({ json: { success: true, preset: { id: 99003, nome: 'Seleção salva no teste', fontes: ['cndt'], preco_total: 0 } } });
            if (path.endsWith('/executar')) { executions.push(path); return route.fulfill({ status: 422, json: { success: false, error: 'Execução bloqueada no teste' } }); }
            if (path === '/app/conta/resumo-plano') return route.fulfill({ contentType: 'text/html', body: fixtures.resumoPlano });
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            let html = path === '/consultas' ? fixtures.alvos : path === '/app/consultas' ? fixtures.fontes : path === '/app/monitoramento/contratar' ? fixtures.monitoramento : null;
            if (path === '/app/consultas' && url.searchParams.get('alvo')?.includes('cliente:3')) {
                // O servidor monta o prefill a partir da URL; reproduz o novo alvo no transporte interceptado.
                html = html.replace(/data-prefill='([^']+)'/, (_, valor) => {
                    const prefill = JSON.parse(valor);
                    prefill.alvos.push({ tipo: 'cliente', id: 3, nome: 'Marina Costa', documento: '52998224725', tipoPessoa: 'PF', label: 'Marina Costa', uf: 'SP' });
                    return `data-prefill='${JSON.stringify(prefill)}'`;
                });
            }
            if (html !== null) {
                return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? html : fixtures.layout.replace(fixtures.alvos, html) });
            }
            if (['script', 'stylesheet'].includes(req.resourceType())) return route.fulfill({ body: '', contentType: req.resourceType() === 'script' ? 'application/javascript' : 'text/css' });
            return route.fulfill({ json: { success: true, data: [], clientes: [], grupos: [], pagination: { total: 0 }, atalhos: [] } });
        });
        const shot = async name => page.screenshot({ path: new URL(`${name}-${width}-${theme}.png`, evidence).pathname });
        const visibleAboveBar = async locator => {
            await locator.focus();
            await page.waitForTimeout(200);
            const pos = await locator.evaluate(el => {
                const r = el.getBoundingClientRect(), bar = document.querySelector('#etapas-barra, #ca-barra-mob').getBoundingClientRect();
                return { top: r.top, bottom: r.bottom, bar: bar.top, viewport: innerHeight };
            });
            assert.ok(pos.top >= 60 && pos.bottom <= Math.min(pos.bar, pos.viewport) - 3, JSON.stringify(pos));
        };
        await page.goto('http://localhost/consultas');
        await page.locator('tr[data-ref="cliente:1"]').waitFor();
        await page.waitForTimeout(300);
        const metrics = { input: await page.locator('#ca-campo').boundingBox() };
        await shot('alvos-inicio');
        await page.locator('tr[data-ref="cliente:1"]').click();
        await page.locator('tr[data-ref="cliente:2"]').click();
        await page.locator('#ca-mob-ver').click();
        await page.waitForTimeout(500);
        await shot('alvos-selecionados');
        if (!process.env.REVISAO_ANTES) {
            await visibleAboveBar(page.locator('#ca-limpar'));
            assert.equal(await page.locator('#ca-campo').getAttribute('placeholder'), 'Digite CPF, CNPJ ou nome');
            assert.ok(metrics.input.y + metrics.input.height < (width < 640 ? 780 : 700));
            assert.ok(metrics.input.height >= (width < 640 ? 56 : 60));
        }
        await page.locator('#ca-mob-continuar').click();
        await page.waitForFunction(() => document.querySelector('#consulta-fontes-container')?.dataset.initialized === '1');
        await page.locator('.cat-chip[data-grupo="fiscal"]').click();
        await page.waitForTimeout(300);
        await page.evaluate(() => scrollTo({top:0,behavior:'instant'}));
        await shot('fontes-inicio');
        metrics.busca = await page.locator('#consulta-filtro-busca').boundingBox();
        if (!process.env.REVISAO_ANTES) {
            assert.match(await page.locator('.catalogo-titulo-longo').textContent(), /Cadastro e certidões fiscais/);
            assert.match(await page.locator('#consulta-filtro-contagem').textContent(), /fontes?/);
            assert.match(await page.locator('#catalogo-trava-tipo').textContent(), /apenas empresas.*exclusivas de CPF não se aplicam/s);
            assert.match(await page.locator('#catalogo-trava-tipo-liberar').textContent(), /Adicionar pessoa/);
            assert.equal(await page.locator('.cfa-conjunto').count(), 0);
            if (width < 640) {
                const filter = await page.locator('#catalogo-filtros-toggle').boundingBox();
                assert.ok(filter.y >= metrics.busca.y + metrics.busca.height);
                assert.ok(metrics.busca.width >= width - 60);
            }
        }
        await page.locator('#consulta-filtro-busca').fill('CNDT');
        await page.waitForTimeout(200);
        await page.locator('label.fonte-opt:visible').click();
        await page.waitForTimeout(400);
        await page.locator('#consulta-filtro-busca').fill('');
        await page.waitForTimeout(250);
        const cards = page.locator('label.fonte-opt:visible');
        for (const [name, index] of [['inicio', 0], ['meio', Math.floor(await cards.count()/2)], ['fim', (await cards.count())-1]]) {
            await cards.nth(index).scrollIntoViewIfNeeded();
            await page.waitForTimeout(150);
            if (!process.env.REVISAO_ANTES) {
                // A rolagem deve permitir ver o cartão inteiro acima da barra, inclusive fontes indisponíveis.
                await cards.nth(index).evaluate(el => {
                    const r = el.getBoundingClientRect(), limite = document.querySelector('#etapas-barra').getBoundingClientRect().top - 16;
                    if (r.bottom > limite) scrollBy({ top: r.bottom - limite, behavior: 'instant' });
                });
                const card = await cards.nth(index).boundingBox(), barra = await page.locator('#etapas-barra').boundingBox();
                assert.ok(card.y >= (width < 640 ? 120 : 64) && card.y + card.height < barra.y);
            }
            await shot('fontes-rolagem-' + name);
        }
        if (!process.env.REVISAO_ANTES) {
            await page.locator('label.fonte-opt:visible input[name="fontes[]"]:not(:disabled)').first().focus();
            for (let i = 0; i < 3; i++) {
                await page.keyboard.press('Tab');
                const pos = await page.evaluate(() => {
                    const label = document.activeElement.closest('label.fonte-opt');
                    if (!label) return null;
                    const r = label.getBoundingClientRect(), barra = document.querySelector('#etapas-barra').getBoundingClientRect();
                    return { top: r.top, bottom: r.bottom, barra: barra.top };
                });
                if (pos) assert.ok(pos.top >= (width < 640 ? 120 : 64) && pos.bottom < pos.barra, JSON.stringify(pos));
            }
        }
        await page.locator('#cfa-ver-selecao').click();
        await page.waitForTimeout(150);
        await shot('fontes-selecionados');
        if (!process.env.REVISAO_ANTES) {
            const panel = await page.locator('#cfa-relacao').boundingBox(), bar = await page.locator('#etapas-barra').boundingBox();
            assert.ok(panel.y >= 65 && panel.y + panel.height <= bar.y);
            assert.equal(await page.locator('#cfa-relacao').getAttribute('role'), 'dialog');
            await page.keyboard.press('Tab');
            assert.equal(await page.locator('#cfa-relacao').evaluate(el => el.contains(document.activeElement)), true);
        }
        await page.keyboard.press('Escape');
        if (!process.env.REVISAO_ANTES) {
            assert.equal(await page.locator('#cfa-ver-selecao').evaluate(el => el === document.activeElement), true);
            assert.equal(await page.locator('#cfa-revisao').getAttribute('open'), null);
            await page.locator('#cfa-conferir-resumo').click();
            await page.waitForTimeout(500);
            assert.equal(await page.locator('#cfa-revisao').getAttribute('open'), '');
            await visibleAboveBar(page.locator('#cfa-revisao > summary'));
            await shot('fontes-cobranca');
            await page.locator('#catalogo-trava-tipo-liberar').click();
            await page.waitForSelector('#consulta-alvos');
            await page.waitForTimeout(300);
            await page.locator('tr[data-ref="cliente:3"]').click();
            await page.locator('#ca-mob-continuar').click();
            await page.waitForSelector('#consulta-fontes-container');
            await page.waitForTimeout(400);
            assert.equal(await page.locator('#catalogo-trava-tipo').isVisible(), false, 'Aviso persistiu em seleção mista');
            assert.equal(await page.locator('input[value="cndt"]').isChecked(), true);
            assert.equal(await page.locator('#cfa-alvos-chips > li').count(), 3);
            await page.locator('.cat-chip[data-grupo="fiscal"]').click();
            assert.match(await page.locator('.catalogo-titulo-longo').textContent(), /Cadastro e certidões fiscais/);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            assert.deepEqual(errors, []);
            assert.deepEqual(executions, []);
        }
        console.log(JSON.stringify({ phase, width, theme, ...metrics }));
        await page.close();
    }
} finally { await browser.close(); }
