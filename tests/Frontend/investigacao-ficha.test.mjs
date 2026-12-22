import { caminhoPublico, evidencias } from './support/caminhos.mjs';
import { chromium } from '../Browser/Admin/playwright.mjs';
import { readFileSync, existsSync } from 'node:fs';
import assert from 'node:assert/strict';

// Snapshot da investigação 81 exportado por leitura local em transação READ ONLY.
// Todas as requisições são interceptadas; este teste não acessa provedores ou grava produção.
const snapshot = process.env.INV_FICHA_FIXTURE || process.argv[2];
assert.ok(snapshot, 'Informe o snapshot local exportado por fixtures/investigacao-ficha.php.');
const fixture = JSON.parse(readFileSync(snapshot));
const rootNode = fixture.grafo.nos.find(no => no.documento === fixture.informacoes.ficha_pessoa.documento.replace(/\D/g, ''));
assert.ok(rootNode, 'Snapshot deve conter o CPF investigado.');
const evidence = evidencias('investigacao-ficha-20261011');
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
let scenario = 'real';
let savedNascimento = null;
let failNascimento = false;
function infoForScenario() {
    const data = structuredClone(fixture.informacoes);
    if (scenario === 'real') {
        if (savedNascimento) {
            data.ficha_editavel.uf_nascimento = savedNascimento.uf;
            data.ficha_editavel.uf_nascimento_registro = savedNascimento;
        }
        return { success: true, ...data };
    }
    const fp = data.ficha_pessoa;
    if (scenario === 'obito') {
        fp.obitos = [{ ...fp.cpf, dados: { falecido: true, ano_obito: 2019 } }];
    } else if (scenario === 'positivo' || scenario === 'negativo') {
        fp.cpf.situacao = null; fp.cpf.situacao_publicada = null; fp.cpf.resultado_rotulo = 'Situação do CPF não informada';
        fp.divergencia_cpf = false;
    } else if (scenario === 'nova') {
        fp.cpf.situacao = 'Regular'; fp.cpf.situacao_publicada = 'REGULAR'; fp.cpf.consultado_em = '12/10/2026 10:30 (Brasília)'; fp.divergencia_cpf = true;
    } else if (scenario === 'cadastro-ufs') {
        data.ficha_editavel.uf_nascimento = 'SP'; data.ficha_editavel.uf = 'MS';
    } else {
        fp.cpf.situacao = null; fp.cpf_investigativo.situacao = null;
        fp.cpf.situacao_publicada = null; fp.cpf_investigativo.situacao_publicada = null; fp.divergencia_cpf = false;
        fp.cpf_investigativo.dados = {}; fp.identidade = []; fp.resumo = {}; fp.localizacao = [];
        fp.cpf.estado = 'Não consultado'; fp.cpf.resultado_rotulo = null; fp.renda.resultado_rotulo = null; fp.renda.estado = scenario === 'vazio' ? 'Consultado' : 'Consulta indisponível';
        fp.renda.dados = {}; fp.historico = []; fp.obitos = [];
    }
    return { success: true, ...data };
}
async function contrast(page) {
    const failures = await page.locator('#inv-drawer-corpo').evaluate(root => {
        const lum = values => values.slice(0, 3).map(v => { v /= 255; return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }).reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);
        return [...root.querySelectorAll('p, h3, strong, a, button, summary, span, th, td')].filter(el => el.getClientRects().length && el.textContent.trim() && !el.children.length).map(el => {
            const style = getComputedStyle(el); const rgb = s => s.match(/[\d.]+/g).map(Number);
            let parent = el, bg;
            do { bg = rgb(getComputedStyle(parent).backgroundColor); parent = parent.parentElement; } while (bg[3] === 0 && parent);
            const a = lum(rgb(style.color)), b = lum(bg);
            return { text: el.textContent.trim().slice(0, 80), ratio: (Math.max(a, b) + .05) / (Math.min(a, b) + .05), size: parseFloat(style.fontSize) };
        }).filter(row => row.ratio < 4.5 || row.size < 14);
    });
    assert.deepEqual(failures, []);
}
try {
    for (const width of [320, 390, 1440]) for (const theme of ['light', 'dark']) {
        scenario = 'real';
        savedNascimento = null;
        failNascimento = false;
        const context = await browser.newContext({ viewport: { width, height: 900 }, colorScheme: theme, reducedMotion: 'reduce', isMobile: width < 640, hasTouch: width < 640 });
        const page = await context.newPage(), errors = [], mutations = [];
        page.on('pageerror', e => errors.push(e.message));
        await context.route('**/*', async route => {
            const req = route.request(), path = new URL(req.url()).pathname;
            if (req.method() === 'GET' && path === '/js/analista-eventos.js') return route.fulfill({ contentType: 'application/javascript', body: '' });
            if (req.method() !== 'GET') {
                mutations.push(path);
                if (path.endsWith('/ficha')) {
                    if (failNascimento) return route.fulfill({ status: 422, json: { success: false,
                        message: 'Confira a UF antes de salvar.', errors: { uf_nascimento: ['Confira a UF antes de salvar.'] } } });
                    const body = req.postDataJSON();
                    assert.deepEqual(Object.keys(body).sort(), ['documento', 'uf_nascimento', 'uf_nascimento_origem']);
                    assert.equal(body.documento, rootNode.documento);
                    savedNascimento = { uf: body.uf_nascimento, origem: body.uf_nascimento_origem,
                        informado_em_formatado: '11/10/2026 18:00 (Brasília)' };
                }
                return route.fulfill({ json: { success: true } });
            }
            if (path.endsWith('/informacoes')) {
                if (scenario === 'falha-ficha') return route.fulfill({ status: 503, json: { success: false, error: 'Falha ao carregar a ficha local.' } });
                return route.fulfill({ json: infoForScenario() });
            }
            if (path.endsWith('/grafo')) {
                const graph = structuredClone(fixture.grafo);
                if (scenario === 'obito') {
                    const root = graph.nos.find(n => n.id === rootNode.id);
                    root.falecido = true; root.obito_ano = 2019; root.meta.obito = 'Óbito registrado em 2019 · Receita Federal';
                }
                return route.fulfill({ json: graph });
            }
            if (path === '/app/investigacao/81') return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? fixture.html : fixture.fullHtml });
            if (path === '/app/dashboard') return route.fulfill({ contentType: 'text/html', body: '<h1>Dashboard de teste</h1>' });
            const local = caminhoPublico(path);
            if (existsSync(local) && /\.(css|js|woff2|svg|png|ico|webp)$/.test(path)) return route.fulfill({ path: local });
            if (req.resourceType() === 'script') return route.fulfill({ body: '', contentType: 'application/javascript' });
            if (path.includes('/api/csrf-token')) return route.fulfill({ json: { csrf_token: 'teste' } });
            return route.fulfill({ json: { success: true, data: [], total: 0 } });
        });
        await page.goto('https://oficialdata.com.br/app/investigacao/81');
        await page.waitForFunction(() => typeof window.initInvestigacao === 'function');
        const root = page.locator('.inv-no[data-no="' + rootNode.id + '"]');
        await root.waitFor({ state: 'attached' });
        const lista = page.locator('[data-inv-vista="lista"]');
        const quadro = page.locator('[data-inv-vista="quadro"]');
        if (width <= 620) {
            assert.equal(await lista.getAttribute('aria-pressed'), 'true');
            assert.equal(await page.locator('#inv-lista').isVisible(), true);
            assert.equal(await root.isVisible(), false);
            await quadro.click();
        }
        await root.waitFor();
        assert.equal(await quadro.getAttribute('aria-pressed'), 'true');
        assert.equal(await page.locator('#inv-lista').isVisible(), false);
        await page.evaluate(() => document.fonts.ready);
        // O quadro simplifica cartões distantes. Selecionar a pessoa revela a ficha no próprio nó.
        await root.click({ modifiers: ['Shift'] });
        await root.locator('.inv-no-chip').waitFor();
        await root.locator('.inv-no-sub').waitFor();
        assert.equal(await root.locator('.inv-no-chip').innerText(), 'CPF cancelado');
        const nameBox = await root.locator('.inv-no-rotulo').boundingBox();
        const cpfBox = await root.locator('.inv-no-sub').boundingBox();
        const badgeBox = await root.locator('.inv-no-chip').boundingBox();
        assert.ok(badgeBox.y >= nameBox.y + nameBox.height, 'Status não pode sobrepor o nome.');
        assert.ok(badgeBox.y >= cpfBox.y + cpfBox.height, 'Status deve ter sua própria linha abaixo do CPF.');
        assert.equal(await root.locator('.inv-no-chip').evaluate(el => el.scrollWidth <= el.clientWidth), true);
        await page.screenshot({ path: `${evidence}/mapa-${width}-${theme}.png` });
        assert.match(await root.innerText(), /Renda presumida[\s\S]*R\$ 2\.784,00/);
        await root.click({ position: { x: 45, y: 42 } });
        const panel = page.locator('#inv-drawer-corpo');
        await panel.locator('.inv-pessoa-grupos').waitFor();
        assert.match(await panel.innerText(), /74 anos/);
        assert.match(await panel.locator('.inv-pessoa-resumo').innerText(), /UF de nascimento[\s\S]*Não informada/);
        assert.match(await panel.locator('.inv-pessoa-resumo').innerText(), /UFs deduzidas dos endereços[\s\S]*PR · Paraná[\s\S]*Fonte privada · pista para buscar bens; não confirma UF de nascimento/);
        const identity = panel.locator('.inv-pessoa-grupos > details').first();
        assert.equal(await identity.evaluate(el => el.open), true);
        assert.equal(await identity.locator('.inv-pessoa-fonte').count(), 2);
        assert.match(await identity.innerText(), /Receita Federal · fonte oficial/);
        assert.match(await identity.innerText(), /Fonte privada/);
        assert.equal(await identity.locator('.inv-pessoa-fonte').nth(0).locator('.inv-pessoa-status strong').innerText(), 'CPF cancelado');
        assert.equal(await identity.locator('.inv-pessoa-fonte').nth(1).locator('.inv-pessoa-status strong').count(), 0);
        assert.doesNotMatch(await panel.textContent(), /Consulta positiva|Consulta negativa/);
        assert.match(await identity.innerText(), /UF deduzida do endereço[\s\S]*PR · Paraná[\s\S]*Janiopolis · Deduzida do endereço informado por esta fonte/);
        assert.doesNotMatch(await panel.textContent(), /skynet/i);
        assert.equal(await identity.locator('.inv-pessoa-fonte').filter({ hasText: fixture.informacoes.ficha_pessoa.resumo.nome }).count(), 2);
        const comparison = panel.locator('.inv-pessoa-grupos > details').nth(1);
        assert.match(await comparison.innerText(), /Comparativo por fonte/);
        assert.match(await comparison.innerText(), /CANCELADA/);
        assert.doesNotMatch(await comparison.innerText(), /suspens/i);
        assert.equal(await comparison.locator('thead th').count(), 3);
        const queried = comparison.locator('tbody tr').filter({ has: page.locator('th', { hasText: /^CPF consultado$/ }) });
        assert.equal(await queried.locator('td').count(), 2);
        assert.equal(await queried.locator('td').nth(0).innerText(), fixture.informacoes.ficha_pessoa.documento);
        assert.equal(await queried.locator('td').nth(1).innerText(), fixture.informacoes.ficha_pessoa.documento);
        const returned = comparison.locator('tbody tr').filter({ has: page.locator('th', { hasText: /^CPF retornado$/ }) });
        assert.equal(await returned.locator('td').nth(0).innerText(), fixture.informacoes.ficha_pessoa.documento);
        assert.equal(await returned.locator('td').nth(1).innerText(), 'Não informado pela fonte');
        assert.match(await comparison.innerText(), /CPF consultado[\s\S]*CPF retornado[\s\S]*Não informado pela fonte/);
        assert.equal(await panel.locator('.inv-pessoa-resumo .inv-aviso').count(), 0);
        assert.equal(await comparison.locator('.inv-aviso').count(), 0);
        assert.equal(await comparison.locator('table').evaluate(el => el.scrollWidth <= el.clientWidth), true, 'O comparativo deve caber no painel.');
        assert.equal(await comparison.locator('td.is-documento').evaluateAll(cells => cells.every(el =>
            getComputedStyle(el).whiteSpace === 'nowrap' && el.scrollWidth <= el.clientWidth)), true, 'CPFs devem aparecer completos e sem quebra.');
        assert.match(await panel.innerText(), /17:13 \(Brasília\)/);
        assert.match(await panel.innerText(), /17:12 \(Brasília\)/);
        assert.match(await panel.innerText(), /Cancelado não confirma falecimento/);
        assert.match(await panel.innerText(), /Ausência de registro de óbito não confirma/);
        assert.match(await panel.innerText(), /sem comprovação de renda/);
        // Desde o inspetor em abas (2026-10-26), a ficha guarda Identidade, Situação do CPF e Renda;
        // "Relações e patrimônio" mora na aba Relações e "Consultas e evidências" na aba Acervo.
        assert.equal(await panel.locator('.inv-pessoa-grupos > details').count(), 3);
        assert.match(await panel.locator('.inv-pessoa-grupos').evaluate(el => getComputedStyle(el).fontFamily), /Inter/);
        await page.waitForTimeout(200);
        await page.screenshot({ path: `${evidence}/resumo-${width}-${theme}.png` });
        await comparison.evaluate(el => el.scrollIntoView({ block: 'start' }));
        await page.screenshot({ path: `${evidence}/comparativo-${width}-${theme}.png` });
        const evidencesTab = panel.locator('[data-inv-painel="acervo"]');
        await page.locator('[data-inv-aba="acervo"]').click();
        const evidences = evidencesTab.locator('details').filter({ has: page.locator('summary', { hasText: /^Consultas e evidências/ }) }).first();
        await evidences.locator('summary').first().click();
        assert.equal(await evidences.locator('a').filter({ hasText: 'Ver comprovante' }).count(), 3);
        await page.locator('[data-inv-aba="relacoes"]').click();
        const relation = panel.locator('[data-inv-painel="relacoes"] details').filter({ has: page.locator('summary', { hasText: /^Relações e patrimônio/ }) }).first();
        await relation.locator('summary').first().click();
        const family = relation.locator('summary').filter({ hasText: /^Possíveis familiares/ });
        await family.click();
        assert.ok((await relation.innerText()).includes(fixture.informacoes.ficha_pessoa.cpf_investigativo.dados.parentes[0].nome));
        await contrast(page);
        assert.equal(await panel.evaluate(el => el.scrollWidth <= el.clientWidth), true);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.locator('[data-inv-aba="acervo"]').click();
        await evidences.locator('summary').first().scrollIntoViewIfNeeded();
        await page.screenshot({ path: `${evidence}/evidencias-${width}-${theme}.png` });
        const check = evidencesTab.locator('a').filter({ hasText: 'Abrir resultado completo' }).last();
        assert.match(await check.getAttribute('href'), /\/app\/consulta\/lote\/917\?fonte=investigativa_cpf/);
        assert.equal(await check.getAttribute('target'), '_blank');
        // Alternância pelo controle oficial, com persistência.
        await page.locator('[data-theme-toggle]:visible').first().click();
        assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), theme === 'light' ? 'dark' : 'light');
        await contrast(page);
        await page.locator('[data-theme-toggle]:visible').first().click();
        // UF de nascimento exige escolha explícita; salvar relê o valor com sua origem.
        await page.locator('[data-inv-aba="ficha"]').click();
        const birthSummary = panel.locator('.inv-pessoa-resumo summary');
        await birthSummary.click();
        const birthForm = panel.locator('[data-inv-nascimento-form]');
        assert.equal(await birthForm.locator('select').inputValue(), '');
        assert.equal(await birthForm.locator('select option').count(), 28);
        assert.equal(mutations.some(path => path.endsWith('/ficha')), false);
        await birthForm.locator('button[type=submit]').click();
        assert.match(await birthForm.locator('[role=alert]').innerText(), /Selecione uma UF/);
        assert.equal(mutations.some(path => path.endsWith('/ficha')), false);
        await birthForm.locator('[data-inv-uf-sugestao="PR"]').focus();
        await page.keyboard.press('Enter');
        assert.equal(await birthForm.locator('select').inputValue(), 'PR');
        assert.equal(await birthForm.locator('[role=alert]').isVisible(), false);
        await birthForm.locator('select').focus();
        await contrast(page);
        await page.screenshot({ path: `${evidence}/uf-nascimento-escolha-${width}-${theme}.png` });
        await birthForm.locator('button[type=submit]').click();
        await page.waitForFunction(() => document.querySelector('.inv-pessoa-resumo')?.textContent.includes('Selecionada pelo usuário a partir de um endereço.'));
        assert.equal(savedNascimento.uf, 'PR'); assert.equal(savedNascimento.origem, 'endereco_confirmado');
        await page.locator('#inv-drawer-fechar').click();
        await root.click({ position: { x: 45, y: 42 } });
        await panel.locator('.inv-pessoa-grupos').waitFor();
        assert.match(await panel.locator('.inv-pessoa-resumo').innerText(), /UF de nascimento[\s\S]*PR[\s\S]*Selecionada pelo usuário/);
        await birthSummary.click();
        await birthForm.locator('select').selectOption('SP');
        failNascimento = true;
        await birthForm.locator('button[type=submit]').click();
        await birthForm.locator('[role=alert]').waitFor();
        assert.match(await birthForm.locator('[role=alert]').innerText(), /Confira a UF/);
        assert.equal(await birthForm.locator('button[type=submit]').isEnabled(), true);
        failNascimento = false;
        await birthForm.locator('button[type=submit]').click();
        await page.waitForFunction(() => document.querySelector('.inv-pessoa-resumo')?.textContent.includes('Informada manualmente pelo usuário.'));
        assert.equal(savedNascimento.uf, 'SP'); assert.equal(savedNascimento.origem, 'manual');
        assert.match(await panel.locator('.inv-pessoa-resumo').innerText(), /UFs deduzidas dos endereços[\s\S]*PR · Paraná[\s\S]*UF de nascimento[\s\S]*SP/);
        await contrast(page);
        await page.screenshot({ path: `${evidence}/uf-nascimento-salva-${width}-${theme}.png` });
        // Expandir/recolher por teclado.
        const cpfSummary = panel.locator('summary').filter({ hasText: /^Situação do CPF/ });
        await cpfSummary.focus(); await page.keyboard.press('Enter');
        assert.equal(await cpfSummary.evaluate(el => el.parentElement.open), false);
        await page.keyboard.press('Enter');
        assert.equal(await cpfSummary.evaluate(el => el.parentElement.open), true);
        await page.locator('#inv-drawer-fechar').click();
        // Nova consulta aparece ao reabrir; nenhuma execução externa é feita.
        scenario = 'nova'; await root.click({ position: { x: 45, y: 42 } });
        await page.waitForFunction(() => document.querySelector('.inv-pessoa-resumo')?.textContent.includes('12/10/2026'));
        assert.match(await panel.locator('.inv-pessoa-resumo').innerText(), /CPF regular/);
        // Voltar pelo SPA conserva a ficha funcional.
        await page.evaluate(() => window.navigateTo('/app/dashboard')); await page.waitForSelector('#app > h1');
        await page.goBack(); await root.waitFor();
        await root.click({ position: { x: 45, y: 42 } }); await panel.locator('.inv-pessoa-grupos').waitFor();
        assert.match(await panel.innerText(), /12\/10\/2026/);
        scenario = 'falha-ficha'; await page.reload(); await root.waitFor();
        await root.click({ position: { x: 45, y: 42 } });
        // A falha dos dados remotos e a ação de tentar de novo ficam no Acervo.
        await page.locator('[data-inv-aba="acervo"]').click();
        const retry = evidencesTab.locator('[data-inv-reler-ficha]');
        await retry.waitFor();
        assert.match(await panel.innerText(), /Falha ao carregar a ficha local/);
        scenario = 'real';
        await retry.click();
        await page.locator('[data-inv-aba="ficha"]').click();
        await panel.locator('.inv-pessoa-grupos').waitFor();
        assert.match(await panel.innerText(), /CPF cancelado/);
        for (const state of ['vazio', 'indisponivel', 'positivo', 'negativo', 'obito', 'cadastro-ufs']) {
            scenario = state; await page.reload(); await root.waitFor();
            await root.click({ position: { x: 45, y: 42 } }); await panel.locator('.inv-pessoa-grupos').waitFor();
            if (state === 'obito') {
                assert.equal(await root.locator('.inv-no-chip').innerText(), 'Óbito 2019');
                assert.match(await panel.locator('.inv-pessoa-obito').innerText(), /2019/);
            } else if (state === 'cadastro-ufs') {
                const summary = await panel.locator('.inv-pessoa-resumo').innerText();
                assert.match(summary, /UF de nascimento[\s\S]*SP[\s\S]*Informada no cadastro/);
                assert.match(summary, /UF no cadastro[\s\S]*MS/);
                assert.match(summary, /UFs deduzidas dos endereços[\s\S]*PR · Paraná/);
            } else if (state === 'positivo' || state === 'negativo') {
                assert.equal(await panel.locator('.inv-pessoa-resumo .inv-pessoa-status strong').innerText(), 'Situação do CPF não informada');
                await page.waitForTimeout(200);
                await page.screenshot({ path: `${evidence}/status-${state}-${width}-${theme}.png` });
            } else {
                assert.match(await panel.innerText(), /Não consultado/);
                assert.match(await panel.innerText(), state === 'vazio' ? /Sem informação/ : /Consulta indisponível/);
                assert.doesNotMatch(await panel.innerText(), /R\$ 2\.784/);
            }
            await contrast(page);
        }
        assert.equal(mutations.some(path => !path.endsWith('/salvar') && !path.endsWith('/ficha')), false, JSON.stringify(mutations));
        assert.deepEqual(errors, []);
        console.log(`OK: ficha, evidências, estados, teclado, tema, contraste e SPA — ${width}px/${theme}`);
        await context.close();
    }
} finally { await browser.close(); }
