import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

const fixtures = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'RELATORIOS_TESTAR_LAYOUT=1', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/consultas-relatorios.php', import.meta.url)), maxBuffer: 8 * 1024 * 1024,
}));
const publicRoot = new URL('../../public/', import.meta.url);
const evidence = new URL('../../storage/app/evidencias-frontend/relatorios-cobertura-20261011/', import.meta.url);
mkdirSync(evidence, { recursive: true });
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) for (const tipo of ['PJ', 'PF']) {
        const page = await browser.newPage({ viewport: { width, height: 1000 } });
        await page.clock.install();
        const documento = tipo === 'PJ' ? '00000000000191' : '52998224725';
        const cobertura = Object.fromEntries(['AC','AL','AM','AP','BA','CE','DF','ES','GO','MA','MG','MS','MT','PA','PB','PE','PI','PR','RJ','RN','RO','RR','RS','SC','SE','SP','TO']
            .map(uf => [uf, { PF: { certidoes: false, processos: false }, PJ: { certidoes: false, processos: false } }]));
        cobertura.MS[tipo] = { certidoes: tipo === 'PJ', processos: true };
        let leituras = 0, orcamentos = 0, pagamentos = 0;
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url()), path = url.pathname;
            if (url.hostname !== 'oficialdata.com.br') return route.fulfill({ body: '', contentType: req.resourceType() === 'script' ? 'application/javascript' : 'text/plain' });
            if (/^\/(build|css|js|images)\//.test(path)) {
                try { return await route.fulfill({ path: new URL(path.slice(1), publicRoot).pathname }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            if (path === '/app/relatorios/cobertura') {
                assert.equal(req.method(), 'GET'); leituras++;
                return route.fulfill({ json: { cobertura, observacoes: fixtures.observacoesCobertura, precos_bens: {} }, headers: { 'cache-control': 'no-store, private' } });
            }
            if (path === '/app/relatorios/alvos') return route.fulfill({ json: { success: true, data: [{ documento, documento_formatado: documento, nome: 'Alvo de demonstração', tipo_pessoa: tipo, origem: 'Cliente', uf: 'MS' }] } });
            if (path === '/app/relatorios/orcamento') {
                orcamentos++;
                const ufs = req.postDataJSON().ufs ?? ['MS'];
                return route.fulfill({ json: { success: true, tipo_pessoa: tipo, documento, cobertura, ufs, identificacao: { nome: 'Alvo de demonstração', uf: 'MS' },
                    campos_tjms: tipo === 'PF' && cobertura.MS[tipo].certidoes ? ['nome', 'rg', 'rg_digito', 'cin_expedicao', 'genero', 'nome_mae', 'nome_pai', 'nascimento_iso'] : [],
                    ufs_sem_cobertura: cobertura.MS[tipo].certidoes || cobertura.MS[tipo].processos ? [] : ['MS'],
                    preco: { total: 39, ufs: 1 }, preco_label: 'R$ 39,00' } });
            }
            if (path === '/app/relatorios' && req.method() === 'POST') { pagamentos++; return route.fulfill({ status: 500, json: {} }); }
            if (path === '/app/relatorios') return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? fixtures.relatorios : fixtures.relatoriosLayout });
            if (path === '/app/dashboard') return route.fulfill({ contentType: 'text/html', body: '<h1>Dashboard</h1>' });
            return route.fulfill({ json: { success: true, data: [], total: 0 } });
        });
        await page.goto('https://oficialdata.com.br/app/relatorios');
        await page.waitForFunction(() => typeof window.navigateTo === 'function');
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
        await page.locator('#rel-novo').click();
        await page.locator('#rel-documento').fill(documento);
        await page.clock.fastForward(1000);
        await page.locator('[data-indice="0"]').click();
        await page.waitForFunction(() => !document.getElementById('rel-continuar').disabled, null, { timeout: 10000 }).catch(async e => {
            console.log({ errors, orcamentos, estado: await page.evaluate(() => ({ doc: document.getElementById('rel-documento').value, btn: document.getElementById('rel-pagar').disabled, resumo: document.getElementById('rel-resumo-escolhas').textContent, preco: document.getElementById('rel-preco').textContent })), erro: await page.locator('#rel-erro').textContent() }); throw e;
        });
        await page.locator('#rel-continuar').click();
        const estado = page.locator('[data-mapa-uf="MS"]');
        await page.waitForFunction(t => document.querySelector('[data-mapa-uf="MS"]').dataset.categoria === t, tipo === 'PJ' ? 'completo' : 'processos');
        assert.equal(await page.locator('#rel-ufs input[value="MS"]').isChecked(), true);
        assert.match(await page.locator('#rel-cobertura-detalhes').textContent(), /oferece certidões cíveis e criminais para CPF/);
        await page.locator('#rel-etapa2').screenshot({ path: new URL(`disponivel-${tipo}-${width}-${theme}.png`, evidence).pathname });
        const antes = orcamentos;
        cobertura.MS[tipo] = { certidoes: false, processos: false };
        await page.clock.fastForward(30000);
        await page.waitForFunction(() => document.querySelector('[data-mapa-uf="MS"]').dataset.categoria === 'sem' && !document.getElementById('rel-pagar').disabled);
        await page.waitForFunction(() => !document.getElementById('rel-sem-cobertura').hidden);
        assert.ok(orcamentos > antes);
        assert.equal(await page.locator('#rel-ufs input[value="MS"]').isChecked(), true);
        assert.match(await page.locator('#rel-ufs-selecionadas').textContent(), /sem cobertura online/);
        await page.locator('#rel-etapa2').screenshot({ path: new URL(`fora-${tipo}-${width}-${theme}.png`, evidence).pathname });
        cobertura.MS[tipo] = { certidoes: tipo === 'PJ', processos: true };
        await page.evaluate(() => window.dispatchEvent(new Event('focus')));
        await page.waitForFunction(t => document.querySelector('[data-mapa-uf="MS"]').dataset.categoria === t && !document.getElementById('rel-pagar').disabled, tipo === 'PJ' ? 'completo' : 'processos');
        assert.equal(await page.locator('#rel-sem-cobertura').isVisible(), false);
        assert.match(await estado.getAttribute('aria-label'), /processos/);
        if (tipo === 'PF') {
            cobertura.MS[tipo].certidoes = true;
            await page.clock.fastForward(30000);
            await page.waitForFunction(() => document.querySelector('[data-mapa-uf="MS"]').dataset.categoria === 'completo' && !document.getElementById('rel-pagar').disabled);
            assert.match(await page.locator('#rel-ufs-selecionadas').textContent(), /certidões e processos/);
            await page.locator('#rel-dados-tjms').waitFor({ state: 'visible' });
            await page.locator('#rel-tjms-rg').fill('1234567');
            await page.locator('#rel-tjms-genero').selectOption('F');
            await page.locator('#rel-tjms-nome_mae').fill('Mãe de demonstração');
            await page.locator('#rel-tjms-nome_pai').fill('Pai de demonstração');
            await page.locator('#rel-tjms-nascimento_iso').fill('1990-01-10');
            await page.locator('#rel-tjms-cin_expedicao').focus();
            await page.locator('#rel-dados-tjms').screenshot({ path: new URL(`dados-tjms-${width}-${theme}.png`, evidence).pathname });
        }
        await page.locator('#rel-etapa2').screenshot({ path: new URL(`retorno-${tipo}-${width}-${theme}.png`, evidence).pathname });
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme === 'light' ? 'dark' : 'light');
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.evaluate(() => window.navigateTo('/app/dashboard'));
        await page.waitForSelector('#app > h1');
        const parou = leituras;
        await page.clock.fastForward(65000);
        await page.evaluate(() => window.dispatchEvent(new Event('focus')));
        assert.equal(leituras, parou);
        await page.goBack(); await page.waitForSelector('#rel-novo', { state: 'attached' });
        await page.waitForFunction(() => document.getElementById('relatorios-container') !== null);
        assert.ok(leituras > parou);
        if (tipo === 'PF') assert.equal(await page.locator('#rel-tjms-rg').inputValue(), '1234567');
        assert.equal(pagamentos, 0); assert.deepEqual(errors, []);
        await page.close(); console.log(`OK: cobertura cai/volta/orçamento/SPA ${tipo} ${width}px/${theme}`);
    }
} finally { await browser.close(); }
