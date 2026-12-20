import { chromium } from '../Browser/Admin/playwright.mjs';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Blade/layout e grafos reais, somente leitura. Todo transporte do navegador é interceptado.
const evidence = '/var/www/html/oficialdata/assets-privados/investigacao-canvas-validacao';
mkdirSync(evidence, { recursive: true });
const browser = await chromium.launch({ headless: true, executablePath: '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome', args: ['--no-sandbox'] });
const results = [];
try {
    for (const id of [20, 4]) {
        const fixture = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', `INV_CANVAS_ID=${id}`, 'oficialdata-app-1', 'php'], {
            input: readFileSync(new URL('./fixtures/investigacao-canvas.php', import.meta.url)), maxBuffer: 20 * 1024 * 1024,
        }));
        // Câmera sem posição salva para que as capturas mostrem o alvo. Não grava o quadro.
        fixture.grafo.viewport = {};
        for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
            const page = await browser.newPage({ viewport: { width, height: 960 }, colorScheme: theme, isMobile: width < 620, hasTouch: width < 620 });
            const errors = [], writes = [], savedBodies = [];
            let duplicateGraph = false, availableTools = false, graphRequests = 0;
            let delayInfo = null, releaseInfo, delayActions = null, releaseActions;
            const heldInfo = new Promise(resolve => { releaseInfo = resolve; });
            const heldActions = new Promise(resolve => { releaseActions = resolve; });
            page.on('pageerror', e => errors.push(e.message));
            await page.addInitScript(theme => {
                localStorage.setItem('oficialdata-theme', theme);
                window.EventSource = class { close() {} addEventListener() {} };
            }, theme);
            await page.route('**/*', async route => {
                const req = route.request(), url = new URL(req.url()), path = url.pathname;
                if (req.method() !== 'GET') {
                    writes.push(path);
                    if (path.endsWith('/salvar')) savedBodies.push(req.postDataJSON());
                    return route.fulfill({ json: { success: true } });
                }
                if (path.endsWith('/grafo')) {
                    graphRequests++;
                    const graph = structuredClone(fixture.grafo);
                    if (duplicateGraph) {
                        const edge = graph.arestas.find(a => graph.nos.some(no => no.id === a.para && no.estado === 'grupo'));
                        if (edge) graph.arestas.push({ ...edge, id: 'edge-duplicada-teste', confianca: 'INDICIO' });
                    }
                    return route.fulfill({ json: graph });
                }
                if (path.endsWith('/informacoes')) {
                    const doc = url.searchParams.get('documento');
                    if (doc === delayInfo) await heldInfo;
                    return route.fulfill({ json: { success: true, ficha_cadastral: { status: 'sucesso',
                        itens: [{ label: 'Origem', valor: 'Local' }], observacao: 'RESPOSTA-' + doc } } });
                }
                if (path.endsWith('/acoes')) {
                    const doc = url.searchParams.get('documento');
                    if (doc === delayActions) await heldActions;
                    return route.fulfill({ json: { success: true, guardavel: false, alvo: { tipo: 'participante', id: 1 },
                        expansoes: [{ titulo: 'Consulta de teste ' + doc, descricao: 'Transporte interceptado.',
                            chaves: ['sigef_detalhes_parcela'], preco: 0, preco_cheio: 1, disponivel: true,
                            requisitos_faltantes: ['parcela_codigo'], exige_finalidade_sensivel: true }] } });
                }
                if (path === `/app/investigacao/${id}`) return route.fulfill({ body: availableTools ? fixture.htmlDossie : fixture.html, contentType: 'text/html' });
                if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                    try { return route.fulfill({ body: readFileSync('/var/www/html/oficialdata/public' + path), contentType:
                        path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'application/octet-stream' }); }
                    catch { return route.fulfill({ status: 404, body: '' }); }
                }
                if (req.resourceType() === 'script') return route.fulfill({ body: '', contentType: 'application/javascript' });
                return route.fulfill({ json: { success: true, csrf_token: 'teste', data: [], total: 0 } });
            });
            await page.goto(`https://canvas.oficialdata.test/app/investigacao/${id}`);
            await page.waitForSelector('.inv-no', { state: 'attached' });
            await page.evaluate(() => document.fonts.ready);
            await page.waitForTimeout(150);
            assert.match(await page.locator('#inv-resumo-caso').innerText(), new RegExp(`${fixture.grafo.resumo_caso.consultas} consultas feitas`));
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            const bar = await page.locator('.inv-casebar').boundingBox();
            const toolbar = await page.locator('.inv-toolbar').boundingBox();
            assert.ok(toolbar.y >= bar.y + bar.height, 'Ferramentas abaixo da faixa.');
            await page.screenshot({ path: `${evidence}/${id}-${width}-${theme}.png` });
            const rootNode = fixture.grafo.nos.find(no => no.estado === 'raiz');
            assert.equal(await page.locator('[data-inv-vista="lista"]').getAttribute('aria-pressed'), String(width <= 620));
            await page.locator('[data-inv-vista="lista"]').click();
            assert.equal(await page.locator('#inv-lista').isVisible(), true);
            assert.equal(await page.locator('#inv-lista [data-inv-lista-grupo]').count() >= 5, true);
            const listingIds = await page.locator('[data-inv-lista-item]').evaluateAll(buttons => buttons.map(b => b.dataset.invListaItem));
            assert.equal(new Set(listingIds).size, listingIds.length, 'A lista deduplica pasta e folha aberta.');
            await page.locator(`[data-inv-lista-no="${rootNode.id}"]`).click();
            await page.getByRole('tab', { name: 'Ficha', exact: true }).waitFor();
            await page.keyboard.press('Escape');
            assert.equal(await page.locator('[data-inv-lista-no]:focus').count(), 1);
            const contactsBefore = await page.locator('[data-inv-lista-grupo="contatos"] [data-inv-lista-item]').count();
            await page.locator('[data-inv-filtro="cadastro"]').click();
            const contactsAfter = await page.locator('[data-inv-lista-grupo="contatos"] [data-inv-lista-item]').count();
            assert.ok(contactsAfter > contactsBefore, 'Filtro de contato inclui folhas das pastas na lista.');
            await page.locator('[data-inv-filtro="cadastro"]').click();
            assert.equal(await page.locator('[data-inv-lista-grupo="contatos"] [data-inv-lista-item]').count(), contactsBefore);
            const folder = fixture.grafo.nos.find(no => no.estado === 'grupo' && no.grupo.familia === 'imoveis');
            if (folder) {
                const leaf = page.locator(`[data-inv-lista-no="${folder.id}"]`).first();
                if (await leaf.count()) {
                    const leafId = await leaf.getAttribute('data-inv-lista-item');
                    await leaf.click();
                    assert.equal(await page.locator(`[data-inv-grupo-item="${leafId}"]:focus`).count(), 1, 'Folha recolhida abre o item exato no mesmo inspetor da pasta.');
                    await page.keyboard.press('Escape');
                }
            }
            await page.locator('#inv-lista').evaluate(el => { el.scrollTop = 0; });
            await page.screenshot({ path: `${evidence}/${id}-${width}-${theme}-lista.png` });
            await page.locator('[data-inv-vista="quadro"]').click();
            await page.mouse.move(0, 0);
            for (const edge of fixture.grafo.arestas.filter(edge => !edge.manual)) {
                const path = page.locator(`.inv-aresta-grupo[data-aresta="${edge.id}"] > .inv-aresta`);
                if (!await path.count()) continue;
                if (edge.confianca === 'INDICIO') assert.match(await path.getAttribute('class'), /is-tracejada/);
                if (edge.confianca === 'REGISTRO_OFICIAL' && !edge.hipotese && !edge.proveniencia) assert.doesNotMatch(await path.getAttribute('class'), /is-tracejada/);
            }
            assert.equal(await page.locator('.inv-aresta-legenda:not(.is-contagem):not(.is-rotulo-recolhido)').count(), 0, 'Rótulos recolhidos em todos os níveis sem seleção.');
            const positions = await page.locator('.inv-no').evaluateAll(nodes => nodes.map(no => no.style.transform));
            const performanceSamples = await page.evaluate(async () => {
                const plus = document.getElementById('inv-zoom-mais'), minus = document.getElementById('inv-zoom-menos');
                for (let i = 0; i < 3; i++) plus.click();
                const samples = [];
                for (let i = 0; i < 20; i++) {
                    await new Promise(resolve => requestAnimationFrame(resolve));
                    const start = performance.now();
                    (i % 2 ? plus : minus).click();
                    samples.push(performance.now() - start);
                }
                return samples.sort((a, b) => a - b);
            });
            assert.deepEqual(await page.locator('.inv-no').evaluateAll(nodes => nodes.map(no => no.style.transform)), positions, 'Troca de nível preserva posições.');
            assert.ok(performanceSamples[10] <= 10, 'Mediana da troca de nível ≤10 ms: ' + JSON.stringify(performanceSamples));
            const labeled = fixture.grafo.arestas.find(edge => edge.rotulo && !edge.manual && !edge.proveniencia);
            if (labeled) {
                const line = page.locator(`.inv-aresta-grupo[role="button"][data-aresta="${labeled.id}"]`);
                await line.evaluate(el => el.focus());
                assert.equal(await page.locator(`.inv-aresta-legenda[data-aresta="${labeled.id}"]`).evaluate(el => !el.classList.contains('is-rotulo-recolhido')), true);
                await page.locator('[data-inv-vista="quadro"]').focus();
            }
            await page.screenshot({ path: `${evidence}/${id}-${width}-${theme}-arestas.png` });
            const secondNode = fixture.grafo.nos.find(no => no.documento && no.id !== rootNode.id && no.estado === 'consultavel');
            const openNode = async no => page.locator(`.inv-no[data-no="${no.id}"]`).evaluate(el =>
                el.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true })));
            delayInfo = rootNode.documento;
            await openNode(rootNode);
            await page.getByRole('tab', { name: 'Notas', exact: true }).click();
            const note = page.locator('[data-inv-nota]');
            await note.fill('Nota de validação temporária');
            await page.keyboard.press('ArrowLeft');
            await page.getByRole('tab', { name: 'Ficha', exact: true }).focus();
            await page.keyboard.press('End');
            await page.keyboard.press('ArrowLeft');
            assert.equal(await page.locator('#inv-aba-notas').getAttribute('aria-selected'), 'true');
            assert.equal(await note.inputValue(), 'Nota de validação temporária');
            await page.screenshot({ path: `${evidence}/${id}-${width}-${theme}-notas.png` });
            await page.getByRole('tab', { name: 'Próximos passos', exact: true }).click();
            await page.locator('#inv-acoes [data-acao="0"]').click();
            const param = page.locator('[data-inv-param="parcela_codigo"]');
            await param.fill('CODIGO-DE-TESTE');
            await page.getByRole('tab', { name: 'Notas', exact: true }).click();
            await page.getByRole('tab', { name: 'Próximos passos', exact: true }).click();
            assert.equal(await param.inputValue(), 'CODIGO-DE-TESTE', 'Parâmetro preservado ao alternar abas.');
            await page.locator('[data-inv-finalidade]').fill('Finalidade de validação do formulário sem execução.');
            await page.locator('[data-inv-fase-avancar]').click();
            await page.locator('[data-inv-confirmar-execucao]').waitFor();
            assert.match(await page.locator('#inv-acoes').innerText(), /Incluso/);
            assert.match(await page.locator('#inv-acoes').innerText(), /CODIGO-DE-TESTE/);
            await page.screenshot({ path: `${evidence}/${id}-${width}-${theme}-passos.png` });
            if (secondNode) {
                delayActions = secondNode.documento;
                await openNode(secondNode);
                await page.getByRole('tab', { name: 'Próximos passos', exact: true }).click();
                await page.getByRole('tab', { name: 'Acervo', exact: true }).click();
                await page.getByText('RESPOSTA-' + secondNode.documento, { exact: true }).waitFor();
                releaseInfo();
                await page.waitForTimeout(100);
                assert.equal(await page.getByText('RESPOSTA-' + rootNode.documento, { exact: true }).count(), 0, 'Resposta atrasada não contamina outro nó.');
            } else releaseInfo();
            await page.screenshot({ path: `${evidence}/${id}-${width}-${theme}-inspetor.png` });
            await page.keyboard.press('Escape');
            releaseActions();
            await page.waitForTimeout(50);
            assert.equal(await page.locator('#inv-drawer').isVisible(), false);
            assert.equal(await page.locator('.inv-no:focus').count(), 1, 'Escape devolve o foco ao nó.');
            const toggle = page.locator('[data-theme-toggle]:visible').first();
            if (await toggle.count()) {
                await toggle.click();
                assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), theme === 'light' ? 'dark' : 'light');
                await toggle.click();
            }
            assert.deepEqual(errors, []);
            assert.ok(writes.every(path => path.endsWith('/salvar')), 'Nenhuma execução paga.');
            await page.locator('[data-inv-vista="lista"]').click();
            await page.reload();
            await page.waitForSelector('.inv-no', { state: 'attached' });
            assert.equal(await page.locator('[data-inv-vista="lista"]').getAttribute('aria-pressed'), 'true', 'Vista escolhida persiste na recarga.');
            duplicateGraph = true;
            await page.reload();
            await page.waitForSelector('.inv-no', { state: 'attached' });
            await page.locator('[data-inv-vista="quadro"]').click();
            assert.equal(await page.locator('.inv-aresta-grupo[role="button"][data-aresta="edge-duplicada-teste"]').isVisible(), false, 'Uma linha por origem/pasta e filtro de relação.');
            assert.equal(await page.locator('.inv-toolbar [role="group"]').count(), 3);
            assert.doesNotMatch(await page.locator('.inv-toolbar').innerText(), /breve/i);
            const tool = page.locator('#inv-add-item');
            await tool.focus();
            await page.locator('#inv-tool-tooltip').waitFor();
            assert.equal(await tool.getAttribute('aria-describedby'), 'inv-tool-tooltip');
            assert.match(await page.locator('#inv-tool-tooltip').innerText(), /item manual/);
            await page.screenshot({ path: `${evidence}/${id}-${width}-${theme}-ferramentas.png` });
            await page.keyboard.press('Escape');
            assert.equal(await page.locator('#inv-tool-tooltip').isVisible(), false);
            await tool.hover();
            assert.equal(await page.locator('#inv-tool-tooltip').isVisible(), true);
            const tipBox = await page.locator('#inv-tool-tooltip').boundingBox();
            assert.ok(tipBox.x >= 0 && tipBox.x + tipBox.width <= width, 'Tooltip cabe na tela.');
            await page.screenshot({ path: `${evidence}/${id}-${width}-${theme}-hover.png` });
            const manualCount = await page.locator('.inv-no[data-no^="man_"]').count();
            if (width < 620) await page.locator('#inv-add-nota').tap(); else await page.locator('#inv-add-nota').click();
            assert.equal(await page.locator('.inv-no[data-no^="man_"]').count(), manualCount + 1);
            assert.equal(await page.locator('#inv-aba-notas').getAttribute('aria-selected'), 'true');
            assert.equal(await page.locator('[data-inv-nota]:focus').count(), 1);
            await page.locator('[data-inv-nota]').fill('Nota manual temporária, sem gravar produção.');
            await page.keyboard.press('Escape');
            await page.locator('#inv-add-item').click();
            assert.equal(await page.locator('.inv-no[data-no^="man_"]').count(), manualCount + 2);
            assert.equal(await page.locator('[data-inv-man-rotulo]:focus').inputValue(), 'Item manual');
            await page.locator('[data-inv-man-rotulo]').fill('Item temporário');
            await page.keyboard.press('Escape');
            // SPA: um save da instância antiga não pode ler o nome da nova página.
            await page.evaluate(() => {
                const host = document.getElementById('app');
                window.__invRetorno = host.innerHTML;
                window.__invAntigo = host.firstElementChild;
                window._cleanupFunctions.investigacaoCanvas();
                host.innerHTML = '<main><input id="inv-nome" value="NOME-DE-OUTRA-PAGINA"></main>';
            });
            await page.waitForTimeout(900);
            assert.equal(await page.evaluate(() => document.documentElement.classList.contains('inv-view-fixa')), false);
            assert.ok(savedBodies.every(body => body.nome === fixture.grafo.nome), 'Autosave não lê o nome de outro quadro após sair pelo SPA.');
            await page.evaluate(() => { document.getElementById('app').innerHTML = window.__invRetorno; window.initInvestigacao(); });
            await page.waitForSelector('.inv-no', { state: 'attached' });
            await page.waitForFunction(() => document.getElementById('inv-carregando').hidden);
            const requestsBefore = graphRequests;
            await page.evaluate(() => { window.initInvestigacao(); window.initInvestigacao(); });
            await page.waitForTimeout(50);
            assert.equal(graphRequests, requestsBefore, 'Init sobre o mesmo DOM não duplica requisições/listeners.');
            await page.locator('#inv-add-item').click();
            assert.equal(await page.locator('.inv-no[data-no^="man_"]').count(), manualCount + 1, 'Um clique após voltar pelo SPA cria um único item.');
            availableTools = true;
            await page.reload();
            await page.waitForSelector('.inv-no', { state: 'attached' });
            assert.equal(await page.locator('#inv-dossie').count(), 1, 'Dossiê disponível permanece na barra com o mesmo fluxo.');
            assert.doesNotMatch(await page.locator('.inv-toolbar').innerText(), /breve/i);
            assert.deepEqual(errors, []);
            assert.ok(writes.every(path => path.endsWith('/salvar')));
            results.push({ id, width, theme, nos: fixture.grafo.nos.length, resumo: fixture.grafo.resumo_caso, performance: { median: performanceSamples[10], p95: performanceSamples[18], max: performanceSamples[19] }, errors });
            console.log(`OK canvas ${id} ${width}/${theme}`);
            await page.close();
        }
    }
} finally {
    await browser.close();
    writeFileSync(`${evidence}/resultados.json`, JSON.stringify(results, null, 2));
}
