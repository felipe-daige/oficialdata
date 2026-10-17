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
const evidence = new URL('../../assets-privados/consulta-categorias-20261017/', import.meta.url);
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
        const page = await browser.newPage({ viewport: { width, height: 1000 } });
        page.setDefaultTimeout(10000);
        const errors = [], executions = [];
        let quoteFailure = false, quoteValue = 0;
        page.on('pageerror', error => errors.push(error.message));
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
            const html = path === '/consultas' ? fixtures.alvos : path === '/app/consultas' ? fixtures.fontes : path === '/app/monitoramento/contratar' ? fixtures.monitoramento : null;
            if (html !== null) {
                return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? html : fixtures.layout.replace(fixtures.alvos, html) });
            }
            if (['script', 'stylesheet'].includes(req.resourceType())) return route.fulfill({ body: '', contentType: req.resourceType() === 'script' ? 'application/javascript' : 'text/css' });
            return route.fulfill({ json: { success: true, data: [], clientes: [], grupos: [], pagination: { total: 0 }, atalhos: [] } });
        });
        const overflow = async () => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, `${width}/${theme}: overflow`);
        const shot = async step => {
            await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
            await page.waitForTimeout(150);
            await overflow();
            await page.screenshot({ path: new URL(`05-${step}-${width}-${theme}.png`, evidence).pathname, fullPage: true });
        };
        const row = id => page.locator(`tr[data-ref="cliente:${id}"]`);
        await page.goto('http://localhost/consultas');
        await row(1).waitFor();
        await page.waitForFunction(() => typeof window.navigateTo === 'function');
        assert.equal(await page.locator('#ca-barra-mob').isVisible(), false);
        const inputHeight = await page.locator('#ca-campo').evaluate(el => el.getBoundingClientRect().height);
        assert.ok(inputHeight >= (width > 640 ? 60 : 56));
        await page.locator('#ca-campo').focus();
        assert.notEqual(await page.locator('.ca-campo-linha').first().evaluate(el => getComputedStyle(el).outlineStyle), 'none');
        await page.locator('[data-entrada="imovel"]').click();
        await page.waitForSelector('#ca-especifica[open]');
        assert.equal(await page.locator('#ce-dados').isVisible(), false, 'Serviço deve vir antes da matrícula');
        await page.locator('[name="servico"][value="registradores_matricula"]').check();
        await page.locator('#ce-valor').fill('12345');
        await page.locator('[data-ce-fechar]').first().click();
        await page.locator('[data-entrada="imovel"]').click();
        await page.locator('[name="servico"][value="registradores_matricula"]').check();
        assert.equal(await page.locator('#ce-valor').inputValue(), '12345');
        await page.locator('[data-ce-fechar]').first().click();
        await page.locator('[data-entrada="pessoa"]').click();
        await page.locator('#ca-campo').fill('Agro');
        await page.waitForSelector('#ca-sug');
        await page.locator('#ca-campo').press('Enter');
        assert.equal(await page.locator('#ca-rel-lista > li').count(), 1, 'Sugestão por teclado não adicionou o alvo');
        await row(1).click();
        // aria-disabled sinaliza restrição; o clique abre somente a explicação de acesso.
        await page.locator('[data-entrada="telefone"]').click({ force: true });
        assert.equal(await page.locator('#ca-entrada-bloqueio').isVisible(), true);
        await page.locator('[data-entrada="nome"]').click();
        await page.waitForSelector('#ca-nome-modal[open]');
        await page.locator('[data-nome-fechar]').click();
        await page.locator('[data-modo="colar"]').click();
        assert.equal(await page.locator('#ca-lista').isVisible(), true);
        await page.locator('[data-modo="digitar"]').click();
        await page.locator('[data-seg="atencao"]').click();
        assert.equal(await page.locator('#ca-tbody tr[data-ref]').count(), 2);
        assert.match(await row(2).textContent(), /Indica débito trabalhista/);
        await page.locator('[data-seg="clientes"]').click();
        await row(1).focus(); await page.keyboard.press('Space');
        await row(2).click();
        assert.equal(await page.locator('#ca-rel-lista > li').count(), 2);
        await shot('alvos');
        await page.locator('#ca-mob-ver').click();
        assert.equal(await page.locator('#ca-relacao').isVisible(), true);
        await page.locator('#ca-limpar').click();
        assert.equal(await page.locator('#ca-desfazer-btn').isVisible(), true, 'Desfazer ficou inacessível sem alvos');
        await page.locator('#ca-desfazer-btn').click();
        assert.equal(await page.locator('#ca-rel-lista > li').count(), 2);
        await page.reload();
        await row(1).waitFor();
        assert.equal(await page.locator('#ca-rel-lista > li').count(), 2, 'F5 perdeu os alvos');
        await page.locator('#ca-mob-continuar').click();
        await page.waitForFunction(() => document.querySelector('#consulta-fontes-container')?.dataset.initialized === '1');
        assert.equal(new URL(page.url()).pathname, '/app/consultas');
        assert.match(new URL(page.url()).searchParams.get('alvo'), /cliente:1/);
        assert.equal(await page.locator('#catalogo-categorias').count(), 1);
        await page.locator('.modo-aba[data-modo="kits"]').click();
        assert.equal(await page.locator('#kits-bloco').isVisible(), true);
        assert.equal(await page.locator('#meus-planos-bloco').isVisible(), false);
        await page.locator('.modo-aba[data-modo="planos"]').click();
        assert.equal(await page.locator('#meus-planos-bloco').isVisible(), true);
        assert.equal(await page.locator('#kits-bloco').isVisible(), false);
        await page.locator('.cat-chip[data-grupo="fiscal"]').click();
        assert.equal(await page.locator('#painel-modo-catalogo').isVisible(), true, 'Categoria não voltou ao catálogo');
        assert.equal(await page.locator('#consulta-filtro-grupo').inputValue(), 'fiscal');
        assert.equal(await page.locator('#catalogo-categorias .cat-chip[aria-pressed="true"]').count(), 1);
        await page.locator('#consulta-filtro-busca').fill('CNDT');
        await page.waitForTimeout(250);
        assert.equal(await page.locator('label.fonte-opt:visible').count(), 1);
        const fonte = page.locator('label.fonte-opt:visible');
        await fonte.click();
        await page.waitForTimeout(400);
        assert.equal(await page.locator('input[name="fontes[]"][value="cndt"]').isChecked(), true);
        assert.equal(await page.locator('#cfa-contagem').textContent(), '1');
        await page.locator('#cfa-ver-selecao').click();
        assert.equal(await page.locator('#cfa-lista').isVisible(), true);
        await page.keyboard.press('Escape');
        assert.equal(await page.locator('#cfa-relacao').isVisible(), false);
        await page.locator('#btn-salvar-plano').click();
        assert.equal(await page.locator('#salvar-plano-nome').isVisible(), true);
        await overflow();
        await page.locator('#salvar-plano-nome').fill('Seleção salva no teste');
        await page.locator('#salvar-plano-confirmar').click();
        await page.waitForSelector('#meus-planos-bloco:visible');
        assert.equal(await page.locator('.modo-aba[data-modo="planos"] .modo-aba-contagem').textContent(), '2');
        assert.match(await page.locator('#meus-planos-lista').textContent(), /Seleção salva no teste/);
        await page.locator('.modo-aba[data-modo="catalogo"]').click();
        quoteFailure = true;
        await fonte.click(); await fonte.click();
        await page.waitForSelector('#cfa-recotar:visible');
        assert.equal(await page.locator('#fontes-executar').isDisabled(), true);
        quoteFailure = false; quoteValue = 60;
        await page.locator('#cfa-recotar').click();
        await page.waitForFunction(() => !document.querySelector('#fontes-executar').disabled);
        await page.locator('#fontes-executar').click();
        await page.waitForSelector('#cfa-confirmar-modal:not(.hidden)');
        assert.match(await page.locator('#cfa-confirmar-total').textContent(), /60,00/);
        await overflow();
        await page.locator('#cfa-confirmar-voltar').click();
        await page.locator('#consulta-filtro-busca').fill('');
        await page.waitForTimeout(250);
        await shot('fontes');
        const selected = await page.locator('input[name="fontes[]"]:checked').count();
        await page.evaluate(() => document.documentElement.dataset.theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
        assert.equal(await page.locator('input[name="fontes[]"]:checked').count(), selected);
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
        await page.reload();
        await page.waitForFunction(() => document.querySelector('#consulta-fontes-container')?.dataset.initialized === '1');
        assert.equal(await page.locator('input[value="cndt"]').isChecked(), true, 'F5 perdeu a fonte');
        await page.locator('#cfa-editar-alvos').click();
        await row(1).waitFor();
        assert.equal(await page.locator('#ca-rel-lista > li').count(), 2, 'Retorno perdeu alvos');
        await page.goBack();
        await page.waitForSelector('#consulta-fontes-container');
        await page.waitForTimeout(400);
        await page.locator('.modo-aba[data-modo="planos"]').click();
        assert.equal(await page.locator('#meus-planos-bloco').isVisible(), true, 'SPA perdeu o controle das abas');
        assert.equal(await page.locator('input[value="cndt"]').isChecked(), true, 'SPA perdeu a fonte');
        await overflow();
        assert.deepEqual(executions, [], 'Navegação/seleção enviou execução');
        assert.deepEqual(errors, []);
        await page.goto('http://localhost/app/monitoramento/contratar');
        await page.waitForFunction(() => document.querySelector('#consulta-fontes-container')?.dataset.initialized === '1');
        assert.equal(await page.locator('.cfa-assuntos').count(), 0, 'Layout vazou para Monitoramento');
        assert.equal(await page.locator('.modo-aba').count(), 2);
        await page.locator('#catalogo-filtros-toggle').click();
        assert.equal(await page.locator('#catalogo-categorias').isVisible(), true);
        await overflow();
        assert.deepEqual(errors, []);
        console.log(`${width}px ${theme}: Blade/shell, carteira, teclado, limpar/desfazer, F5, handoff, categorias, três abas, seleção, cotação e SPA aprovados`);
        await page.close();
    }
} finally { await browser.close(); }
