import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Blade, shell, catálogo e scripts reais. Transporte interceptado; nenhum débito ou envio à origem.
const database = process.env.CONSULTA_BARRA_DB || 'oficialdata_test';
assert.match(database, /^oficialdata_test(?:_[a-z0-9_]+)?$/);
const php = readFileSync(new URL('./fixtures/consulta-categorias.php', import.meta.url), 'utf8')
    .replaceAll("'oficialdata_test'", `'${database}'`)
    .replace("echo json_encode(compact(", `
$account = new App\\Models\\Account(['owner_user_id' => $user->id]);
$account->id = 999001;
$member = new App\\Models\\AccountMember(['user_id' => $user->id, 'papel' => 'owner']);
$app->instance(App\\Support\\AccountContext::class, new App\\Support\\AccountContext($user, $user, $account, $member));
$portal = $render('api_portal.layout', ['initialView' => 'api_portal.webhook']);
echo json_encode(compact('portal', `);
const fixtures = process.env.CONSULTA_CATEGORIAS_FIXTURE
    ? JSON.parse(readFileSync(process.env.CONSULTA_CATEGORIAS_FIXTURE))
    : JSON.parse(execFileSync('docker', ['exec', '-i', '-e', `DB_DATABASE=${database}`, '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'], {input: php, maxBuffer: 20 * 1024 * 1024}));
const root = new URL('../../public/', import.meta.url);
const evidence = new URL('file://' + (process.env.CONSULTA_BARRA_EVIDENCIAS || '/tmp/consulta-barra-verificacao') + '/');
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
    for (const width of (process.env.CONSULTA_CATEGORIAS_LARGURAS || '1440,1024,768,390,320').split(',').map(Number)) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: width < 640 ? 844 : 1000 }, hasTouch: width === 768 });
        page.setDefaultTimeout(10000);
        const errors = [], executions = [];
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
                return route.fulfill({ json: { success: true, custo_total_reais: 0, saldo_suficiente: true, saldo_disponivel_reais: 200, fontes_resumo: [] } });
            }
            if (path === '/app/consulta/meus-planos' && req.method() === 'POST') return route.fulfill({ json: { success: true, preset: { id: 99003, nome: 'Seleção salva no teste', fontes: ['cndt'], preco_total: 0 } } });
            if (path.endsWith('/executar')) { executions.push(path); return route.fulfill({ status: 422, json: { success: false, error: 'Execução bloqueada no teste' } }); }
            if (path === '/app/conta/resumo-plano') return route.fulfill({ contentType: 'text/html', body: fixtures.resumoPlano });
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            let html = path === '/portal' ? fixtures.portal : path === '/consultas' ? fixtures.alvos : path === '/app/consultas' ? fixtures.fontes : path === '/app/monitoramento/contratar' ? fixtures.monitoramento : null;
            if (path === '/app/consultas' && url.searchParams.get('alvo')?.includes('cliente:3')) {
                // O servidor monta o prefill a partir da URL; reproduz o novo alvo no transporte interceptado.
                html = html.replace(/data-prefill='([^']+)'/, (_, valor) => {
                    const prefill = JSON.parse(valor);
                    prefill.alvos.push({ tipo: 'cliente', id: 3, nome: 'Marina Costa', documento: '52998224725', tipoPessoa: 'PF', label: 'Marina Costa', uf: 'SP' });
                    return `data-prefill='${JSON.stringify(prefill)}'`;
                });
            }
            if (html !== null) {
                return route.fulfill({ contentType: 'text/html', body: path === '/portal' || req.headers()['x-requested-with'] ? html : fixtures.layout.replace(fixtures.alvos, html) });
            }
            if (['script', 'stylesheet'].includes(req.resourceType())) return route.fulfill({ body: '', contentType: req.resourceType() === 'script' ? 'application/javascript' : 'text/css' });
            return route.fulfill({ json: { success: true, data: [], clientes: [], grupos: [], pagination: { total: 0 }, atalhos: [] } });
        });
        async function sidebarFixa() {
            const geometria = await page.locator('.sidebar__panel').evaluate(el => ({top:el.getBoundingClientRect().top,bottom:el.getBoundingClientRect().bottom,height:innerHeight}));
            assert.equal(geometria.top,0,JSON.stringify(geometria));
            assert.equal(geometria.bottom,geometria.height,JSON.stringify(geometria));
        }
        async function conferirBarra(selector, button) {
            const bar = await page.locator(selector).boundingBox();
            const action = await page.locator(button).boundingBox();
            assert.ok(bar.y >= 120 && bar.y + bar.height <= (width < 640 ? 844 : 1000));
            assert.ok(action.height >= 48);
            assert.ok(action.x >= bar.x && action.x + action.width <= bar.x + bar.width);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),true);
        }
        await page.goto('http://localhost/consultas');
        await page.locator('tr[data-ref="cliente:1"]').waitFor();
        await sidebarFixa();
        await page.evaluate(() => scrollTo(0,document.documentElement.scrollHeight));
        await sidebarFixa();
        await page.locator('tr[data-ref="cliente:1"]').click();
        await conferirBarra('#ca-barra-mob','#ca-mob-continuar');
        await page.locator('#ca-mob-continuar').focus();
        await page.screenshot({path:new URL(`alvos-${width}-${theme}.png`,evidence).pathname});
        await page.locator('#ca-mob-ver').click();
        assert.equal(await page.locator('#ca-mob-ver').getAttribute('aria-expanded'),'true');
        await page.locator('#ca-mob-continuar').click();
        await page.waitForFunction(() => document.querySelector('#consulta-fontes-container')?.dataset.initialized === '1');
        assert.equal(await page.locator('#cfa-alvos-detalhes').getAttribute('open'), null);
        if (width >= 1024) {
            const linhas = await page.locator('#fontes-grid label.fonte-opt:visible').evaluateAll(els => Object.values(els.reduce((linhas, el) => {
                const topo = Math.round(el.getBoundingClientRect().top);
                linhas[topo] = (linhas[topo] || 0) + 1;
                return linhas;
            }, {})));
            assert.ok(linhas.length > 1 && linhas.every(total => total === linhas[0]), 'Página do catálogo terminou com linha incompleta');
        }
        await page.locator('.cat-chip[data-grupo="fiscal"]').click();
        await page.locator('label.fonte-opt').filter({has:page.locator('input[value="cndt"]')}).click();
        await page.waitForFunction(() => document.querySelector('#etapas-barra-info strong')?.textContent.includes('Total'));
        await conferirBarra('#etapas-barra','#fontes-executar');
        assert.equal(await page.locator('#fontes-executar').isEnabled(),true);
        // O texto de seleção já regressou a branco sobre branco no tema claro.
        const selecao = await page.locator('#cfa-ver-selecao').evaluate(el => ({text:getComputedStyle(el).color,surface:getComputedStyle(document.querySelector('#etapas-barra')).backgroundColor}));
        assert.notEqual(selecao.text,selecao.surface);
        await page.screenshot({path:new URL(`fontes-${width}-${theme}.png`,evidence).pathname});
        await page.locator('#cfa-ver-selecao').click();
        assert.equal(await page.locator('#cfa-relacao').isVisible(),true);
        await page.keyboard.press('Escape');
        await page.evaluate(() => scrollTo(0,document.documentElement.scrollHeight));
        await sidebarFixa();
        await page.goto('http://localhost/portal');
        await page.evaluate(() => {document.querySelector('#conteudo-api').style.minHeight='1800px';});
        await sidebarFixa();
        await page.evaluate(() => scrollTo(0,document.documentElement.scrollHeight));
        await sidebarFixa();
        if(width >= 768) {
            await page.locator('.sidebar__panel').hover();
            await page.waitForTimeout(600);
            await sidebarFixa();
            const expanded = await page.locator('.sidebar__panel').boundingBox();
            assert.equal(expanded.width,256);
        } else {
            await page.locator('#sidebar-open-btn').click();
            await page.waitForTimeout(350);
            assert.equal(await page.locator('#sidebar').isVisible(),true);
            await sidebarFixa();
            await page.keyboard.press('Escape');
            assert.equal(await page.locator('#sidebar').isVisible(),false);
            await page.locator('#sidebar-open-btn').click();
            await page.waitForTimeout(350);
        }
        await page.screenshot({path:new URL(`portal-${width}-${theme}.png`,evidence).pathname});
        if(width < 768) await page.keyboard.press('Escape');
        await page.evaluate(() => scrollTo(0,0));
        await page.locator('[data-theme-toggle]:visible').first().click();
        assert.equal(await page.locator('html').getAttribute('data-theme'),theme === 'light' ? 'dark' : 'light');
        await sidebarFixa();
        assert.deepEqual(errors,[]);
        assert.deepEqual(executions,[]);
        console.log(width,theme,'barras e sidebar aprovadas');
        await page.close();
    }
} finally { await browser.close(); }
