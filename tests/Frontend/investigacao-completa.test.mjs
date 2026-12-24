import { chromium } from '../Browser/Admin/playwright.mjs';
import { readFileSync, mkdirSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Valida o atalho "Investigação completa" (Raio-X): o botão do nó alvo busca o plano em
// `/completa`, mostra bases + total, coleta a finalidade quando exigida e dispara TODAS as chaves
// num único POST ao executor canônico. Blade/grafo reais; todo transporte interceptado.
const evidence = process.env.INV_CANVAS_CAPTURAS || new URL('../../storage/app/evidencias-frontend/investigacao-completa/', import.meta.url).pathname;
mkdirSync(evidence, { recursive: true });
const executable = process.env.CHROMIUM_PATH || '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome';
const browser = await chromium.launch({ headless: true, ...(existsSync(executable) ? { executablePath: executable } : {}), args: ['--no-sandbox'] });
const mock = process.env.INV_CANVAS_FIXTURE && JSON.parse(readFileSync(process.env.INV_CANVAS_FIXTURE));
const id = mock?.id || 20;
const results = [];

const PLANO = {
    success: true,
    alvo: { documento_formatado: '191.313.243-00', tipo_pessoa: 'PF', nome: 'Alvo de Teste' },
    fontes: [
        { chave: 'investigativa_cpf', titulo: 'Contatos, endereços e parentes', preco: 19.9, incluso_no_plano: false, sensivel: false,
            cota: { eixo: 'especiais', usado: 27, limite: 150, quando: 'no mês', rotulo: '27/150 especiais usadas no mês', valor: 19.9, cheia: false } },
        { chave: 'serasa', titulo: 'Serasa', preco: 4.0, incluso_no_plano: false, sensivel: true },
    ],
    fontes_opcionais: [
        { chave: 'busca_processual_nacional', titulo: 'Busca processual nacional', descricao: 'Processos em todos os tribunais pelo CPF ou CNPJ.', preco: 3.9, incluso_no_plano: false, sensivel: true, especial: true },
        { chave: 'processos_cpf', titulo: 'Processos judiciais pelo CPF', preco: 2.0, incluso_no_plano: false, sensivel: false },
    ],
    total_estimado: 4.0,
    exige_finalidade: true,
    finalidade_declarada: false,
};

try {
    const fixture = mock || JSON.parse(execFileSync('docker', ['exec', '-i', '-e', `INV_CANVAS_ID=${id}`, 'oficialdata-app-1', 'php'], {
        input: readFileSync(new URL('./fixtures/investigacao-canvas.php', import.meta.url)), maxBuffer: 20 * 1024 * 1024,
    }));
    fixture.grafo.viewport = {};
    const rootNode = fixture.grafo.nos.find(no => no.estado === 'raiz');

    for (const [width, theme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']]) {
        const page = await browser.newPage({ viewport: { width, height: 960 }, colorScheme: theme, isMobile: width < 620, hasTouch: width < 620 });
        page.setDefaultTimeout(10000);
        const errors = [], executarBodies = [], buscaNacionalBodies = [];
        let orcamentos = 0;
        page.on('pageerror', e => errors.push(e.message));
        await page.addInitScript(theme => {
            localStorage.setItem('oficialdata-theme', theme);
            window.EventSource = class { close() {} addEventListener() {} };
        }, theme);
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url()), path = url.pathname;
            if (req.method() !== 'GET') {
                if (path.endsWith('/fontes/calcular-custo')) {
                    const { fontes, dados_pf } = req.postDataJSON();
                    assert.equal(dados_pf[0].tipo_pessoa, 'PF');
                    if (++orcamentos === 1) return route.fulfill({ status: 503, json: { success: false } });
                    const lote = 4 + (fontes.includes('processos_cpf') ? 2 : 0);
                    return route.fulfill({ json: {
                        success: true, total_lote_reais: lote,
                        custo_total_reais: lote + (fontes.includes('busca_processual_nacional') ? 3.9 : 0),
                        franquia_por_eixo: { especiais: 1 },
                        franquia_por_fonte: [{ chave: 'investigativa_cpf', alvos: 1, onr: false }],
                    } });
                }
                if (path.endsWith('/busca-nacional')) {
                    buscaNacionalBodies.push(req.postDataJSON() || {});
                    return route.fulfill({ json: { success: true, lote_id: 555 } });
                }
                if (path.endsWith('/fontes/executar')) {
                    executarBodies.push(req.postDataJSON());
                    return route.fulfill({ json: { success: true, consulta_lote_id: 999, valor_cobrado_reais: 0 } });
                }
                return route.fulfill({ json: { success: true } });
            }
            if (path.endsWith('/grafo')) return route.fulfill({ json: structuredClone(fixture.grafo) });
            if (path.endsWith('/completa')) return route.fulfill({ json: PLANO });
            if (path.endsWith('/acoes')) {
                return route.fulfill({ json: { success: true, guardavel: false, documento: rootNode.documento,
                    alvo: { tipo: 'participante', id: 1 }, expansoes: [
                        { titulo: 'Fonte indisponível', disponivel: false, chaves: ['pausada'], preco: 0 },
                        { titulo: 'Fonte com cota', disponivel: true, chaves: ['investigativa_cpf'], cota: PLANO.fontes[0].cota },
                    ] } });
            }
            if (path.endsWith('/informacoes')) return route.fulfill({ json: { success: true, ficha_cadastral: { status: 'sucesso', itens: [] } } });
            if (path.endsWith('/pedidos')) return route.fulfill({ json: { success: true, pedidos: [] } });
            if (path === `/app/investigacao/${id}`) return route.fulfill({ body: fixture.html, contentType: 'text/html' });
            if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                try { return route.fulfill({ body: readFileSync(new URL('../../public' + path, import.meta.url)), contentType:
                    path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'application/octet-stream' }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (req.resourceType() === 'script') return route.fulfill({ body: '', contentType: 'application/javascript' });
            return route.fulfill({ json: { success: true, csrf_token: 'teste', data: [], total: 0 } });
        });

        await page.goto(`https://canvas.oficialdata.test/app/investigacao/${id}`);
        await page.waitForSelector('.inv-no', { state: 'attached' });
        await page.evaluate(() => document.fonts.ready);

        // Abre o nó raiz e vai para "Próximos passos" (onde mora `#inv-acoes`).
        await page.locator(`.inv-no[data-no="${rootNode.id}"]`).evaluate(el =>
            el.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true })));
        await page.getByRole('tab', { name: 'Próximos passos', exact: true }).click();

        const botao = page.locator('#inv-acoes [data-inv-completa]');
        await botao.waitFor();
        const acoes = page.locator('#inv-acoes .inv-acao');
        assert.equal(await acoes.first().locator('.seloConsumo').textContent(), 'Na Cota27/150');
        assert.equal(await acoes.first().locator('[data-acao]').getAttribute('data-acao'), '1', 'O botão conserva o índice original da fonte.');
        assert.match(await acoes.last().getAttribute('class'), /is-indisponivel/);
        await botao.click();

        // O plano mostra as bases (checkbox), as extras e o total — nada executado ainda.
        await page.getByRole('button', { name: 'Tentar cotar de novo' }).click();
        await page.locator('[data-inv-completa-confirmar]:enabled').waitFor();
        const texto = await page.locator('#inv-acoes').innerText();
        const selo = page.locator('#inv-acoes .inv-completa-item .seloConsumo');
        assert.equal(await selo.textContent(), 'Na Cota27/150');
        assert.equal(await selo.getAttribute('aria-label'), 'Na Cota, 27 de 150 Usadas no Mês');
        assert.ok(await selo.evaluate(el => el.getBoundingClientRect().right <= el.closest('label').getBoundingClientRect().right));
        assert.match(texto, /Serasa/, 'Lista o nome de cada base.');
        assert.match(texto, /Processos judiciais/, 'Lista as fontes opcionais para complementar.');
        assert.match(texto, /Total estimado/, 'Mostra o total estimado.');

        // Base pré-marcada, extra desmarcada; total parte só da base (R$ 4,00).
        const checks = page.locator('[data-inv-completa-fonte]');
        assert.equal(await checks.count(), 4, 'Uma caixa por fonte (2 base + 2 extras).');
        assert.equal(await page.locator('[data-inv-completa-fonte][value="investigativa_cpf"]').isChecked(), true, 'Base vem marcada.');
        assert.equal(await page.locator('[data-inv-completa-fonte][value="processos_cpf"]').isChecked(), false, 'Extra vem desmarcada.');
        assert.match(await page.locator('[data-inv-completa-total]').innerText(), /4,00/, 'Total inicial = só a base.');
        assert.equal(executarBodies.length, 0, 'Nada é executado antes de confirmar.');
        await page.screenshot({ path: `${evidence}/${id}-${width}-${theme}-plano.png` });

        // Marca a extra → total ao vivo sobe para R$ 6,00.
        await page.locator('[data-inv-completa-fonte][value="processos_cpf"]').check();
        await page.locator('[data-inv-completa-confirmar]:enabled').waitFor();
        assert.match(await page.locator('[data-inv-completa-total]').innerText(), /6,00/, 'Total recalcula ao marcar extra.');

        // Marca a Busca processual nacional (especial, sensível) → dispara endpoint próprio, fora do blast.
        await page.locator('[data-inv-completa-fonte][value="busca_processual_nacional"]').check();

        // Confirmar sem finalidade é barrado (seleção tem fonte sensível).
        await page.locator('[data-inv-completa-confirmar]').click();
        assert.equal(executarBodies.length, 0, 'Fonte sensível sem finalidade não dispara.');

        // Com a finalidade declarada, UM POST com as chaves marcadas (base + extra).
        await page.locator('[data-inv-completa-finalidade]').fill('Localização de parte em execução trabalhista.');
        await page.locator('[data-inv-completa-confirmar]').click();
        await page.waitForTimeout(150);

        assert.equal(executarBodies.length, 1, 'Dispara um único lote.');
        assert.equal(executarBodies[0].total_confirmado, 6, 'O total do lote não contém o preço da busca nacional.');
        assert.deepEqual(executarBodies[0].fontes, ['investigativa_cpf', 'serasa', 'processos_cpf'], 'Blast NÃO leva a chave especial.');
        assert.ok(!executarBodies[0].fontes.includes('busca_processual_nacional'), 'Chave sintética nunca entra no fontes[].');
        assert.equal(executarBodies[0].finalidade_sensivel, 'Localização de parte em execução trabalhista.');
        assert.equal(buscaNacionalBodies.length, 1, 'A busca nacional dispara seu endpoint próprio uma vez.');
        assert.equal(buscaNacionalBodies[0].total_confirmado, 3.9, 'A busca confirma apenas o seu preço.');
        assert.equal(errors.length, 0, 'Sem erro de página: ' + errors.join(' | '));

        results.push(`${width}-${theme}: ok`);
        await page.close();
    }
    console.log('PASS investigacao-completa: ' + results.join(' · '));
} finally {
    await browser.close();
}
