import { caminhoPublico, evidencias, pastaFixtures } from './support/caminhos.mjs';
import { chromium } from '../Browser/Admin/playwright.mjs';
import { readFileSync, existsSync, writeFileSync } from 'node:fs';
import assert from 'node:assert/strict';

const fx = JSON.parse(readFileSync(process.env.ACERVO_FIXTURE || pastaFixtures + '/acervo-canonico-fixture.json'));
const out = evidencias('acervo-canonico-20261025');
const browser = await chromium.launch({ args: ['--no-sandbox'] });
const report = [];
try {
    for (const width of (process.env.ACERVO_LARGURA ? [Number(process.env.ACERVO_LARGURA)] : [1440, 1024, 390, 320])) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 980 }, reducedMotion: 'reduce' });
        page.setDefaultTimeout(5000);
        const errors = [], documents = [], writes = [];
        let optionsDelay = 0, optionsRequests = 0;
        page.on('pageerror', e => errors.push(e.message));
        page.on('console', m => { if (m.type() === 'error') errors.push(m.text()); });
        await page.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url());
            if (req.method() === 'GET' && url.pathname === '/js/analista-eventos.js') return route.fulfill({ contentType: 'application/javascript', body: '' });
            if (req.resourceType() === 'document') documents.push(url.pathname);
            if (req.method() !== 'GET') writes.push(req.url());
            if (/^\/(css|js|build|images|binary_files)\//.test(url.pathname)) {
                const path = caminhoPublico(url.pathname);
                return existsSync(path) ? route.fulfill({ path }) : route.fulfill({ body: '' });
            }
            if (url.pathname === '/app/processos/acervo') {
                // Sem `modo`, a conta com pasta abre por pasta (27/10/2026).
                const mode = url.searchParams.get('modo') || (url.searchParams.has('alvo') ? 'clientes' : 'pastas');
                let key = mode === 'pastas' ? 'pastas' : mode === 'lista' ? 'lista' : 'acervo';
                if (key === 'pastas' && url.searchParams.has('pasta')) key = 'pasta';
                return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? fx[key === 'acervo' ? 'fragment' : key + 'Fragment'] : fx[key] });
            }
            if (url.pathname === '/app/processos/grupo') return route.fulfill({ contentType: 'text/html', body: fx.grupo });
            if (url.pathname.endsWith('/opcoes-acervo')) {
                optionsRequests++;
                if (optionsDelay) await new Promise(resolve => setTimeout(resolve, optionsDelay));
                return route.fulfill({ json: fx.opcoes });
            }
            if (url.pathname === '/app/acervo-saida') return route.fulfill({ contentType: 'text/html', body: '<h1 data-saida>Outra tela</h1>' });
            return route.fulfill({ json: {} });
        });
        await page.goto('https://processos.test/app/processos/acervo?modo=clientes');
        await page.waitForFunction(() => typeof window.navigateTo === 'function');
        await page.mouse.move(width - 20, 100);
        await page.waitForTimeout(350);
        const tabs = page.locator('[aria-label="Como listar o acervo"]');
        const navigate = async path => {
            await page.evaluate(path => window.navigateTo(path), path);
            await page.waitForTimeout(180);
        };
        for (const [label, mode] of [['Por pasta', 'pastas'], ['Por processo', 'lista'], ['Por cliente', 'clientes']]) {
            await tabs.getByRole('link', { name: label, exact: true }).click();
            await tabs.locator('[aria-current=true]').filter({ hasText: label }).waitFor();
            assert.equal(new URL(page.url()).searchParams.get('modo') || '', mode);
            const active = tabs.locator('[aria-current=true]');
            const appearance = await active.evaluate(e => ({ color: getComputedStyle(e).color, height: e.getBoundingClientRect().height }));
            assert.equal(appearance.color, 'rgb(255, 255, 255)', 'a sidebar não pode repintar a visão ativa');
            assert.ok(appearance.height >= 44);
            await active.focus();
            await page.keyboard.press('Tab');
            await page.keyboard.press('Shift+Tab');
            assert.equal(await active.evaluate(e => getComputedStyle(e).outlineStyle), 'solid');
            await tabs.getByRole('link', { name: 'Por pasta', exact: true }).hover();
            await page.screenshot({ path: `${out}/${mode}-${width}-${theme}.png`, fullPage: true });
            const overflow = await page.locator('#processos-page').evaluate(e => ({ width: e.clientWidth, scroll: e.scrollWidth }));
            assert.ok(overflow.scroll <= overflow.width + 1, `${width}/${theme}/${mode}: ${JSON.stringify(overflow)}`);
        }
        // A escolha local de uma parte muda o endereço sem buscar outra página.
        await page.locator(`[data-acervo-resumo] [data-abrir-grupo="cliente:${fx.cliente}"]`).click();
        await page.locator('[data-grupo-slot] .acervo-linha').waitFor();
        for (const href of await tabs.locator('a').evaluateAll(links => links.map(a => a.href))) {
            assert.equal(new URL(href).searchParams.get('alvo'), `cliente:${fx.cliente}`, 'trocar a visão preserva a parte escolhida');
        }
        if (width <= 1100) await page.locator('[data-carteira-seletor]').selectOption('');
        else await page.locator('[data-voltar-clientes]:visible').first().click();
        for (const href of await tabs.locator('a').evaluateAll(links => links.map(a => a.href))) {
            assert.equal(new URL(href).searchParams.has('alvo'), false);
        }
        const cliente = `cliente:${fx.cliente}`;
        const abrirCadastro = async () => {
            await page.locator(`[data-acervo-resumo] [data-abrir-grupo="${cliente}"]`).click();
            await page.locator(`[data-monitorar-parte="${cliente}"]`).click();
        };
        // Snapshot atualizado não tem scripts executáveis: o retorno precisa religar o híbrido.
        await page.evaluate(() => document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado', { detail: { prefixo: '/app/processos' } })));
        await navigate('/app/acervo-saida');
        await page.locator('[data-saida]').waitFor();
        await page.goBack();
        await page.locator('.acervo-hibrido').waitFor();
        await abrirCadastro();
        const parte = page.locator(`[data-acervo-cadastro] input[name=acervo-parte][value="${cliente}"]`);
        await parte.waitFor();
        assert.equal(await parte.isChecked(), true, 'o cadastro deve abrir com o cliente escolhido');
        await page.screenshot({ path: `${out}/historico-${width}-${theme}.png`, fullPage: true });
        await navigate('/app/acervo-saida');
        await page.goBack();
        await page.locator('.acervo-hibrido').waitFor();
        await page.goForward();
        await page.locator('[data-saida]').waitFor();
        await navigate('/app/processos/acervo?modo=clientes');
        optionsDelay = 300;
        const before = optionsRequests;
        await abrirCadastro();
        await page.waitForFunction(() => document.querySelector('[data-acervo-cadastro]')?.hidden === false);
        await navigate('/app/acervo-saida');
        await page.waitForTimeout(400);
        assert.ok(optionsRequests > before);
        assert.equal(new URL(page.url()).pathname, '/app/acervo-saida');
        assert.equal(new URL(page.url()).searchParams.has('cadastro'), false, 'resposta abandonada não altera o histórico');
        optionsDelay = 0;
        await navigate('/app/processos/acervo?modo=pastas&pasta=' + fx.pastaId);
        await page.locator('[data-pasta-cabecalho]').waitFor();
        await tabs.getByRole('link', { name: 'Por processo', exact: true }).click();
        await tabs.locator('[aria-current=true]').filter({ hasText: 'Por processo' }).waitFor();
        assert.equal(new URL(page.url()).searchParams.get('pasta'), String(fx.pastaId));
        const toggle = page.locator('[data-theme-toggle]:visible').first();
        await toggle.click();
        assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), theme === 'light' ? 'dark' : 'light');
        await toggle.click();
        assert.equal(documents.length, 1, 'uma única navegação de documento');
        assert.deepEqual(writes, [], 'nenhuma consulta ou contratação');
        assert.deepEqual(errors, [], `erros JS ${width}/${theme}`);
        report.push({ width, theme, documents: documents.length, checks: 'troca das três visões, foco/hover/tema, parte e pasta preservadas, snapshot sem scripts, cadastro funcional, voltar/avançar, sem escritas ou erros JS' });
        await page.close();
    }
    writeFileSync(`${out}/validacao.json`, JSON.stringify(report, null, 2));
    console.log(`OK: ${report.length} cenários; evidências em ${out}`);
} finally {
    await browser.close();
}
