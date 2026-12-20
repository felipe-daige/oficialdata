import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import assert from 'node:assert/strict';

const fixture = JSON.parse(readFileSync(process.env.VARREDURA_FIXTURE || '/tmp/varredura-visual.json'));
const pessoa = fixture.pessoa || 'PJ';
const out = '/var/www/html/oficialdata/assets-privados/varredura-judicial-visual' + (pessoa === 'PF' ? '/cpf' : '');
mkdirSync(out, { recursive: true });
const browser = await chromium.launch({ args: ['--no-sandbox'] });
const results = [];
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        const errors = [], calls = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await page.route('**/*', async route => {
            const p = new URL(route.request().url()).pathname;
            calls.push(p);
            if (/^\/(build|js|css|images)\//.test(p)) {
                const mime = p.endsWith('.js') ? 'application/javascript' : p.endsWith('.css') ? 'text/css' : p.endsWith('.woff2') ? 'font/woff2' : p.endsWith('.svg') ? 'image/svg+xml' : 'image/png';
                try { return route.fulfill({ body: readFileSync('/var/www/html/oficialdata/public' + p), contentType: mime }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (p.endsWith('/fontes/calcular-custo')) return route.fulfill({ json: { success: true, custo_total_reais: 1, preco_estimado: false, franquia_celulas_cobertas: 0 } });
            if (p.endsWith('/alvo/resolver')) return route.fulfill({ json: { success: true, status: 'existente', nome: fixture.nome || 'Empresa de teste', tipo: 'cliente', id: fixture.cliente } });
            if (p === '/app/processos') return route.fulfill({ body: fixture.home, contentType: 'text/html' });
            if (p === '/app/processos/busca/visual') return route.fulfill({ body: fixture.final, contentType: 'text/html' });
            return route.fulfill({ json: { data: [], clientes: [], participantes: [] } });
        });
        await page.goto('https://processos.test/app/processos');
        await page.locator('#input-buscar-processos').fill(fixture.documento || '00000000000191');
        await page.locator('#btn-continuar-buscar-processos').click();
        const kit = page.locator('#selecionar-kit-judicial');
        await kit.scrollIntoViewIfNeeded();
        await kit.click();
        await page.waitForTimeout(250);
        const esperadas = await page.locator('[data-fonte-linha]').evaluateAll((rows, tipo) => rows
            .filter(r => r.dataset.kitPessoas.split(',').includes(tipo) && !r.classList.contains('hidden'))
            .map(r => r.dataset.fonteLinha).sort(), pessoa);
        if (pessoa === 'PF') {
            assert.deepEqual(esperadas, ['tjgo_projudi_processos', 'tjmt_processos', 'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'trf1_pje_processos'].sort());
            assert.match(await page.locator('#caixa-fontes-busca').innerText(), /Pesquisa de CPF e CNPJ/);
        } else if ((await kit.getAttribute('data-pessoas-lancamento')).split(',').includes('PF')) {
            assert.match(await page.locator('#caixa-fontes-busca').innerText(), /Pesquisa de CPF e CNPJ/);
        } else {
            assert.match(await page.locator('#caixa-fontes-busca').innerText(), /Pesquisa de CNPJ/);
        }
        const selecionadas = await page.locator('[data-fonte-busca]:checked').evaluateAll(rows => rows.map(r => r.dataset.fonteBusca).sort());
        assert.ok(esperadas.length > 0);
        assert.deepEqual(selecionadas, esperadas);
        assert.match(await page.locator('#estado-kit-judicial').innerText(), /fonte(s)? selecionada(s)?/);
        await kit.focus();
        await kit.hover();
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        assert.equal(calls.some(p => p.endsWith('/fontes/executar')), false);
        assert.deepEqual(errors, []);
        await page.screenshot({ path: `${out}/${width}-${theme}.png`, fullPage: true });
        const linhasSelecionadas = page.locator('[data-fonte-linha]').filter({ has: page.locator('[data-fonte-busca]:checked') });
        for (const [rotulo, linha] of [['inicio', linhasSelecionadas.first()], ['fim', linhasSelecionadas.last()]]) {
            await linha.scrollIntoViewIfNeeded();
            await page.screenshot({ path: `${out}/fontes-${rotulo}-${width}-${theme}.png` });
        }
        await page.goto('https://processos.test/app/processos/busca/visual');
        const cobertura = page.locator('[data-cobertura-executada]');
        await cobertura.locator('summary').click();
        await cobertura.scrollIntoViewIfNeeded();
        assert.match(await cobertura.innerText(), /Data da consulta não informada/);
        assert.match(await cobertura.innerText(), /Atualização registrada pelo sistema/);
        assert.match(await cobertura.innerText(), /não atesta ausência de antecedentes/);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.evaluate(() => document.fonts.ready);
        if (width >= 768) {
            assert.ok((await page.locator('.sidebar__panel').boundingBox()).width <= 320);
        }
        // Capturar a viewport real após a rolagem, sem redimensionar a página inteira.
        await page.screenshot({ path: `${out}/cobertura-${width}-${theme}.png` });
        const complemento = page.getByRole('link', { name: 'Escolher certidões e outros complementos' });
        const relatorio = page.getByRole('link', { name: 'Baixar relatório desta busca (PDF)' });
        assert.match(await relatorio.getAttribute('href'), /busca=\d+/);
        assert.equal(await relatorio.getAttribute('target'), '_blank');
        assert.match(await complemento.getAttribute('href'), /alvo=cliente%3A/);
        await complemento.scrollIntoViewIfNeeded();
        await complemento.focus();
        await complemento.hover();
        await page.screenshot({ path: `${out}/complementos-${width}-${theme}.png` });
        const toggle = page.locator('[data-theme-toggle]:visible').first();
        await toggle.click();
        assert.equal(await page.locator('html').getAttribute('data-theme'), theme === 'dark' ? 'light' : 'dark');
        await toggle.click();
        assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
        assert.deepEqual(errors, []);
        results.push({ pessoa, width, theme, selected: esperadas.length, noExecution: true, coverage: true, themeToggle: true });
        await page.close();
    }
} finally { await browser.close(); }
writeFileSync(`${out}/report.json`, JSON.stringify(results, null, 2));
console.log(JSON.stringify(results));
