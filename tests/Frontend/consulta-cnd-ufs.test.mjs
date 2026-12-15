import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

const database = 'oficialdata_test_cndufs_20261018';
let php = readFileSync(new URL('./fixtures/consulta-categorias.php', import.meta.url), 'utf8')
    .replaceAll("'oficialdata_test'", `'${database}'`)
    .replace('$catalogo = app(', "config(['consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'teste', 'advocacia.fontes_publicas_liberadas' => array_merge(config('advocacia.fontes_publicas_liberadas', []), ['ibama_autuacoes'])]);\n$catalogo = app(")
    .replace("$fontes = $render('autenticado.consulta.fontes', $dadosFontes);", "$fontesVarios = $render('autenticado.consulta.fontes', $dadosFontes);\n$dadosFontes['prefill']['alvos'] = [$dadosFontes['prefill']['alvos'][0]];\n$fontes = $render('autenticado.consulta.fontes', $dadosFontes);")
    .replace("compact('alvos', 'fontes',", "compact('fontesVarios', 'alvos', 'fontes',");
const fixture = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', `DB_DATABASE=${database}`, '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'], { input: php, maxBuffer: 20 * 1024 * 1024 }));
const evidence = process.env.CND_UFS_EVIDENCIAS || '/tmp/cnd-ufs-integrada-20261018';
mkdirSync(evidence, { recursive: true });
const root = new URL('../../public/', import.meta.url);
const executablePath = '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome';
const browser = await chromium.launch({ headless: true, ...(existsSync(executablePath) ? { executablePath } : {}), args: ['--no-sandbox'] });
try {
    for (const width of [1440, 390, 320]) for (const theme of ['light', 'dark']) for (const modo of ['cnd', 'parametros']) {
        const page = await browser.newPage({ viewport: { width, height: 1000 } });
        page.setDefaultTimeout(12000);
        const errors = [], executions = [], quotes = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await page.route('**/*', async route => {
            const req = route.request(), path = new URL(req.url()).pathname;
            if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                try { return route.fulfill({ body: readFileSync(new URL(path.slice(1), root)), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'image/png' }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (req.resourceType() === 'script') return route.fulfill({ contentType: 'application/javascript', body: '' });
            if (path.includes('calcular-custo')) {
                const pedido = req.postDataJSON(); quotes.push(pedido);
                const ufs = pedido.dados_pf?.[0]?.cnd_estadual_ufs || [];
                return route.fulfill({ json: { success: true, custo_total_reais: Math.round(ufs.length * 40) / 100, saldo_suficiente: true, saldo_disponivel_reais: 200, fontes_resumo: [], cnd_estadual_resumo: ufs.map(uf => ({ uf, total: .4, cota: 0, executa: true, exclusoes: [] })) } });
            }
            if (path.endsWith('/executar')) { executions.push(req.postDataJSON()); return route.fulfill({ status: 422, json: { success: false, error: 'Execução simulada, nenhum débito.' } }); }
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'teste' } });
            if (path === '/app/conta/resumo-plano') return route.fulfill({ contentType: 'text/html', body: fixture.resumoPlano });
            if (path === '/app/consultas') {
                const html = modo === 'parametros' ? fixture.fontesVarios : fixture.fontes;
                return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? html : fixture.layout.replace(fixture.alvos, html) });
            }
            return route.fulfill({ json: { success: true, data: [], atalhos: {}, grupos: [] } });
        });
        await page.goto('https://oficialdata.test/app/consultas?alvo=cliente:1');
        await page.waitForFunction(() => document.querySelector('#consulta-fontes-container')?.dataset.initialized === '1');
        if (modo === 'parametros') {
            await page.locator('#consulta-filtro-busca').fill('IBAMA');
            await page.waitForTimeout(250);
            await page.locator('input[name="fontes[]"][value="ibama_autuacoes"]').locator('xpath=..').click();
            await page.locator('#fontes-executar').click();
            const modal = page.locator('#modal-alvo-dados');
            await modal.waitFor({ state: 'visible' });
            await modal.locator('input[type="number"]').fill('2024');
            await page.locator('#alvo-dados-selecionar').selectOption('cliente:2');
            await modal.locator('input[type="number"]').fill('2025');
            // Aberta pelo botão de consultar, a janela consulta ao terminar (15/12/2026). As edições
            // seguintes abrem pelo lápis e só fecham: nenhuma execução a mais até o fim do caso.
            await page.waitForFunction(() => document.querySelector('#alvo-dados-proximo').textContent.trim() === 'Consultar agora');
            await page.locator('#alvo-dados-proximo').click();
            await modal.waitFor({ state: 'hidden' });
            await page.waitForTimeout(900);
            assert.equal(executions.length, 1);
            // A execução simulada volta 422 e a tela avisa; fechar o aviso devolve a seleção.
            await page.locator('#modal-aviso-ok').click();
            await page.locator('#modal-aviso').waitFor({ state: 'hidden' });
            await page.locator('#cfa-ver-selecao').click();
            const editar = page.locator('#cfa-lista .cfa-editar[data-fonte="ibama_autuacoes"]');
            assert.equal(await editar.isVisible(), true);
            assert(await editar.evaluate(el => el.nextElementSibling?.classList.contains('cfa-remover')
                && el.nextElementSibling.getAttribute('aria-label').startsWith('Remover ')));
            await page.screenshot({ path: `${evidence}/${width}-${theme}-editar-selecionados.png` });
            await editar.click();
            await modal.waitFor({ state: 'visible' });
            assert.equal(await modal.locator('input[type="number"]').inputValue(), '2024');
            await modal.locator('input[type="number"]').fill('2023');
            await page.locator('#alvo-dados-selecionar').selectOption('cliente:2');
            assert.equal(await modal.locator('input[type="number"]').inputValue(), '2025');
            await page.locator('#alvo-dados-proximo').click();
            await modal.waitFor({ state: 'hidden' });
            await editar.waitFor({ state: 'visible' });
            await page.keyboard.press('Escape');
            await page.locator('#cfa-revisao > summary').click();
            const revisarEditar = page.locator('#revisao-lista .revisao-editar[data-alvo="cliente:1"]');
            await revisarEditar.click();
            await modal.waitFor({ state: 'visible' });
            assert.equal(await modal.locator('input[type="number"]').inputValue(), '2023');
            await modal.locator('input[type="number"]').fill('2022');
            await page.locator('#alvo-dados-proximo').click();
            await modal.waitFor({ state: 'hidden' });
            await page.screenshot({ path: `${evidence}/${width}-${theme}-editar-revisao.png` });
            await page.waitForTimeout(500);
            assert(quotes.some(q => q.dados_pf?.[0]?.ano === '2022' && q.dados_pf?.[1]?.ano === '2025'));
            assert.equal(executions.length, 1);
            assert.deepEqual(errors, []);
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await page.close();
            continue;
        }
        await page.locator('#consulta-filtro-busca').fill('CND Estadual');
        const cb = page.locator('input[name="fontes[]"][value="cnd_estadual"]');
        await page.waitForTimeout(250);
        await cb.locator('xpath=..').click();
        await page.locator('#fontes-executar').click();
        const modal = page.locator('#modal-alvo-dados');
        await modal.waitFor({ state: 'visible' });
        assert.equal(await modal.locator('.cnd-ufs__opcao').count(), 27);
        assert.equal(await modal.locator('.cnd-ufs__marca img').count(), 27);
        await modal.locator('.cnd-ufs__marca img').evaluateAll(imgs => Promise.all(imgs.map(img => { img.loading = 'eager'; return img.decode(); })));
        await modal.getByRole('button', { name: 'Selecionar todas as 27 UFs', exact: true }).click();
        assert.equal(await modal.locator('.cnd-ufs input:checked').count(), 27);
        await modal.getByRole('button', { name: 'Limpar', exact: true }).click();
        assert.equal(await modal.locator('.cnd-ufs input:checked').count(), 0);
        await modal.getByRole('button', { name: 'Usar UF da sede', exact: true }).click();
        assert.equal(await modal.locator('.cnd-ufs input[value="DF"]').isChecked(), true);
        await modal.getByRole('button', { name: 'Limpar', exact: true }).click();
        for (const uf of ['PR', 'SC', 'SP']) await modal.locator(`.cnd-ufs input[value="${uf}"]`).check();
        const pr = modal.locator('.cnd-ufs input[value="PR"]');
        await pr.focus(); await page.keyboard.press('Space');
        assert.equal(await pr.isChecked(), false);
        await page.keyboard.press('Space');
        assert.equal(await pr.isChecked(), true);
        await page.evaluate(() => document.querySelector('[data-theme-toggle]').click());
        assert.equal(await page.locator('html').getAttribute('data-theme'), theme === 'light' ? 'dark' : 'light');
        await page.evaluate(() => document.querySelector('[data-theme-toggle]').click());
        assert.equal(await modal.locator('.cnd-ufs input:checked').count(), 3);
        await modal.getByRole('searchbox').fill('sao paulo');
        assert.equal(await modal.locator('.cnd-ufs__opcao:visible').count(), 1);
        await modal.getByRole('searchbox').fill('');
        await modal.locator('.cnd-ufs').evaluate(el => el.scrollIntoView({ block: 'start' }));
        await page.screenshot({ path: `${evidence}/${width}-${theme}-selecao.png` });
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        // Janela aberta pelo botão de consultar: o "Consultar agora" dela leva direto à confirmação
        // das UFs, sem segundo clique no botão da tela (15/12/2026).
        assert.equal((await page.locator('#alvo-dados-proximo').textContent()).trim(), 'Consultar agora');
        await page.locator('#alvo-dados-proximo').click();
        await modal.waitFor({ state: 'hidden' });
        await page.locator('#cfa-confirmar-modal').waitFor({ state: 'visible' });
        assert.equal(executions.length, 0);
        await page.screenshot({ path: `${evidence}/${width}-${theme}-revisao.png` });
        await page.locator('#cfa-confirmar-ok').click();
        await page.waitForTimeout(300);
        assert.equal(executions.length, 1);
        assert.deepEqual(executions[0].dados_pf[0].cnd_estadual_ufs, ['PR', 'SC', 'SP']);
        assert.equal(executions[0].total_confirmado, 1.2);
        assert.deepEqual(errors, []);
        assert(quotes.some(q => q.dados_pf?.[0]?.cnd_estadual_ufs?.length === 3));
        await page.close();
    }
    console.log('12 cenários Chromium: CND multi-UF e edição persistente por fonte/alvo; Blade e JS reais, transporte simulado.');
} finally { await browser.close(); }
