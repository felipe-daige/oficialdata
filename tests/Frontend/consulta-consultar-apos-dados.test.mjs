// Janela de dados aberta pelo "Consultar agora" (Felipe, 15/12/2026): escrever o motivo e clicar no
// botão final da janela consulta, sem segundo clique no botão da tela (lote 1567). Voltar não
// consulta, valor alto ainda passa pela confirmação e nada sai antes da cotação nova.
import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// A fixture só renderiza (nenhuma escrita), então usa o banco de teste padrão, como consulta-categorias.
const php = readFileSync(new URL('./fixtures/consulta-categorias.php', import.meta.url), 'utf8')
    .replace("$fontes = $render('autenticado.consulta.fontes', $dadosFontes);", "$dadosFontes['prefill']['alvos'] = [$dadosFontes['prefill']['alvos'][0]];\n$fontes = $render('autenticado.consulta.fontes', $dadosFontes);");
const fixture = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'DB_DATABASE=oficialdata_test', '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'], { input: php, maxBuffer: 20 * 1024 * 1024 }));
const root = new URL('../../public/', import.meta.url);
const executablePath = '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome';
const browser = await chromium.launch({ headless: true, ...(existsSync(executablePath) ? { executablePath } : {}), args: ['--no-sandbox'] });

async function abrir(width, theme, valor, atalho = null) {
    const page = await browser.newPage({ viewport: { width, height: 900 } });
    page.setDefaultTimeout(12000);
    const estado = { errors: [], executions: [], quotes: [] };
    page.on('pageerror', e => estado.errors.push(e.message));
    await page.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
    await page.route('**/*', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
            try { return route.fulfill({ body: readFileSync(new URL(path.slice(1), root)), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'image/png' }); }
            catch { return route.fulfill({ status: 404, body: '' }); }
        }
        if (req.resourceType() === 'script') return route.fulfill({ contentType: 'application/javascript', body: '' });
        if (path.includes('calcular-custo')) {
            estado.quotes.push(req.postDataJSON());
            return route.fulfill({ json: { success: true, custo_total_reais: valor, preco_por_alvo_reais: valor, saldo_suficiente: true, saldo_disponivel_reais: 200, fontes_resumo: [] } });
        }
        if (path.endsWith('/executar')) { estado.executions.push(req.postDataJSON()); return route.fulfill({ status: 422, json: { success: false, error: 'Execução simulada, nenhum débito.' } }); }
        if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'teste' } });
        if (path === '/app/conta/resumo-plano') return route.fulfill({ contentType: 'text/html', body: fixture.resumoPlano });
        if (path === '/app/consultas') return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? fixture.fontes : fixture.layout.replace(fixture.alvos, fixture.fontes) });
        return route.fulfill({ json: { success: true, data: [], atalhos: {}, grupos: [] } });
    });
    await page.goto('https://oficialdata.test/app/consultas?alvo=cliente:1');
    await page.waitForFunction(() => document.querySelector('#consulta-fontes-container')?.dataset.initialized === '1');

    // Uma fonte que só pede o motivo: sensível, de PJ e sem outro dado do alvo.
    const fonte = await page.evaluate(() => {
        const json = (el, k) => { try { return JSON.parse(el.dataset[k] || '[]'); } catch { return []; } };
        const cb = [...document.querySelectorAll('input[name="fontes[]"][data-sensivel="1"]')].find(el => !el.disabled
            && json(el, 'tiposPessoa').includes('PJ') && !json(el, 'requisitosAlvo').length);
        return cb ? { valor: cb.value, nome: cb.dataset.nome || cb.value } : null;
    });
    assert(fonte, 'Nenhuma fonte sensível de PJ sem requisito no catálogo do teste');
    await page.locator('#consulta-filtro-busca').fill(fonte.nome);
    await page.waitForTimeout(250);
    await page.locator(`input[name="fontes[]"][value="${fonte.valor}"]`).locator('xpath=..').click();
    await page.waitForFunction(() => /Preencher dados/.test(document.querySelector('#fontes-executar').textContent));
    await page.locator('#fontes-executar').click();
    const modal = page.locator('#modal-alvo-dados');
    await modal.waitFor({ state: 'visible' });
    assert.equal((await page.locator('#alvo-dados-proximo').textContent()).trim(), 'Preencha os dados');
    if (atalho) await page.locator('#cfa-finalidade-modal [data-motivo-atalhos] button', { hasText: atalho }).click();
    else await page.locator('#fontes-sensivel-finalidade').fill('Due diligence de fornecedor');
    await page.waitForFunction(() => document.querySelector('#alvo-dados-proximo').textContent.trim() === 'Consultar agora');
    return { page, modal, estado };
}

try {
    for (const [width, theme] of [[1440, 'light'], [390, 'dark']]) {
        // 0. Motivo por atalho (15/12/2026): dois cliques, sem digitar nada, e um contador só na janela.
        {
            const { page, modal, estado } = await abrir(width, theme, 9.9, 'Compliance');
            assert.equal(await modal.locator('[data-contador-finalidade]').count(), 1);
            assert.equal(await modal.locator('[data-motivo-atalhos]').count(), 1);
            await page.locator('#alvo-dados-proximo').click();
            await modal.waitFor({ state: 'hidden' });
            await page.waitForTimeout(900);
            assert.equal(estado.executions.length, 1, 'O motivo do atalho não consultou');
            assert.equal(estado.executions[0].finalidade_sensivel, 'Compliance de cliente ou fornecedor antes de contratar');
            assert.deepEqual(estado.errors, []);
            await page.close();
        }
        // 1. Um clique: o botão da janela consulta, com o valor na própria janela.
        let { page, modal, estado } = await abrir(width, theme, 9.9);
        await page.waitForFunction(() => /Total R\$\s*9,90/.test(document.querySelector('#alvo-dados-motivo').textContent));
        assert.equal(estado.executions.length, 0, 'Digitar o motivo enviou a consulta');
        await page.locator('#alvo-dados-proximo').click();
        await modal.waitFor({ state: 'hidden' });
        await page.waitForTimeout(900);
        assert.equal(estado.executions.length, 1, 'O Consultar agora da janela não consultou');
        assert.equal(estado.executions[0].finalidade_sensivel, 'Due diligence de fornecedor');
        assert.deepEqual(estado.executions[0].cliente_ids, [1]);
        assert.deepEqual(estado.errors, []);
        await page.close();

        // 2. Voltar às fontes desiste: nada sai, e o botão da tela volta a esperar o clique.
        ({ page, modal, estado } = await abrir(width, theme, 9.9));
        await page.locator('#alvo-dados-pular').click();
        await modal.waitFor({ state: 'hidden' });
        await page.waitForTimeout(900);
        assert.equal(estado.executions.length, 0, 'Voltar às fontes consultou');
        assert.equal((await page.locator('#fontes-executar').textContent()).trim(), 'Consultar agora');
        await page.close();

        // 3. Valor alto: o clique da janela leva à confirmação, nunca direto ao débito.
        ({ page, modal, estado } = await abrir(width, theme, 60));
        await page.locator('#alvo-dados-proximo').click();
        await page.locator('#cfa-confirmar-modal').waitFor({ state: 'visible' });
        assert.equal(estado.executions.length, 0, 'Valor alto pulou a confirmação');
        await page.locator('#cfa-confirmar-ok').click();
        await page.waitForTimeout(500);
        assert.equal(estado.executions.length, 1);
        assert.deepEqual(estado.errors, []);
        await page.close();
    }
    console.log('consulta-consultar-apos-dados: ok');
} finally {
    await browser.close();
}
