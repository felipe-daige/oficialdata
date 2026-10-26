import { chromium } from '../Browser/Admin/playwright.mjs';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Blade/layout e grafos reais, somente leitura. Todo transporte do navegador é interceptado.
const evidence = '/var/www/html/assets-privados/investigacao-canvas-validacao';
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
            const errors = [], writes = [];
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
                if (req.method() !== 'GET') { writes.push(path); return route.fulfill({ json: { success: true } }); }
                if (path.endsWith('/grafo')) return route.fulfill({ json: fixture.grafo });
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
                if (path === `/app/investigacao/${id}`) return route.fulfill({ body: fixture.html, contentType: 'text/html' });
                if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                    try { return route.fulfill({ body: readFileSync('/var/www/html/public' + path), contentType:
                        path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'application/octet-stream' }); }
                    catch { return route.fulfill({ status: 404, body: '' }); }
                }
                if (req.resourceType() === 'script') return route.fulfill({ body: '', contentType: 'application/javascript' });
                return route.fulfill({ json: { success: true, csrf_token: 'teste', data: [], total: 0 } });
            });
            await page.goto(`https://canvas.oficialdata.test/app/investigacao/${id}`);
            await page.waitForSelector('.inv-no');
            await page.evaluate(() => document.fonts.ready);
            await page.waitForTimeout(150);
            assert.match(await page.locator('#inv-resumo-caso').innerText(), new RegExp(`${fixture.grafo.resumo_caso.consultas} consultas feitas`));
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            const bar = await page.locator('.inv-casebar').boundingBox();
            const toolbar = await page.locator('.inv-toolbar').boundingBox();
            assert.ok(toolbar.y >= bar.y + bar.height, 'Ferramentas abaixo da faixa.');
            await page.screenshot({ path: `${evidence}/${id}-${width}-${theme}.png` });
            const rootNode = fixture.grafo.nos.find(no => no.estado === 'raiz');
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
            results.push({ id, width, theme, nos: fixture.grafo.nos.length, resumo: fixture.grafo.resumo_caso, errors });
            console.log(`OK canvas ${id} ${width}/${theme}`);
            await page.close();
        }
    }
} finally {
    await browser.close();
    writeFileSync(`${evidence}/resultados.json`, JSON.stringify(results, null, 2));
}
