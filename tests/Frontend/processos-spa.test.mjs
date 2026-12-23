import { evidencias, pastaFixtures, publico } from './support/caminhos.mjs';
import { conferirFontes } from './support/fontes-processos.mjs';
import { chromium } from '../Browser/Admin/playwright.mjs';
import { readFileSync, writeFileSync } from 'node:fs';
import assert from 'node:assert/strict';

// Generate with tests/Frontend/fixtures/processos-redesign.php in the isolated test database.
const fixture = JSON.parse(readFileSync(process.env.PROCESSOS_FIXTURE || pastaFixtures + '/processos-spa-fixture-20261018.json'));
const out = evidencias('processos-spa-20261018');
const browser = await chromium.launch({ args: ['--no-sandbox'] });
const report = [];
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 }, reducedMotion: 'reduce' });
        page.setDefaultTimeout(5000);
        const errors = [], documents = [], polls = [];
        let cnjFragment;
        page.on('pageerror', error => errors.push(error.message));
        await page.addInitScript(theme => localStorage.setItem('oficialdata-theme', theme), theme);
        await page.route('**/*', route => {
            const request = route.request(), url = new URL(request.url()), path = url.pathname;
            if (request.resourceType() === 'document') documents.push(path);
            if (/^\/(build|js|css|images|binary_files)\//.test(path)) {
                const type = path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : 'image/svg+xml';
                try { return route.fulfill({ body: publico(path), contentType: type }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path.endsWith('/verificar-cobertura')) return route.fulfill({ json: { coberto: true, numero_formatado: '1000744-04.2026.8.26.0022' } });
            if (path.endsWith('/alvo/resolver')) return route.fulfill({ json: { success: true, status: 'existente', nome: 'Aurora', tipo: 'cliente', id: fixture.cliente } });
            if (path.endsWith('/fontes/calcular-custo')) return route.fulfill({ json: { success: true, custo_total_reais: 0, franquia_celulas_cobertas: 3, preco_estimado: false } });
            if (path.endsWith('/status') && path.includes('/busca/')) { polls.push(path); return route.fulfill({ json: fixture.status }); }
            if (url.searchParams.get('fragmento') === 'processos') return route.fulfill({ json: fixture.fragmento });
            if (path === '/app/processos') return route.fulfill({ body: request.resourceType() === 'document' ? fixture.home : fixture.home_fragment, contentType: 'text/html' });
            if (path === '/app/processos/busca/' + fixture.id) return route.fulfill({ body: fixture.busca_fragment, contentType: 'text/html' });
            if (path === '/app/processos/1') return route.fulfill({ body: cnjFragment, contentType: 'text/html' });
            if (path === '/app/spa-saida') return route.fulfill({ body: '<h1 data-saida>Outra tela</h1>', contentType: 'text/html' });
            return route.fulfill({ json: {} });
        });
        await page.goto('https://processos.test/app/processos');
        await page.waitForFunction(() => typeof window.navigateTo === 'function');
        cnjFragment = await page.evaluate(html => new DOMParser().parseFromString(html, 'text/html').querySelector('#app').innerHTML, fixture.cnj);
        const navigate = async path => {
            await page.evaluate(path => window.navigateTo(path), path);
            await page.waitForTimeout(180);
        };
        const checkSearch = async () => {
            await page.locator('#input-buscar-processos').fill('00000000000191');
            await page.locator('#btn-continuar-buscar-processos').click({ timeout: 2500 });
            await page.locator('#modal-busca-documento').waitFor({ state: 'visible', timeout: 2500 });
            await page.locator('#btn-fechar-busca').focus();
            await page.keyboard.press('Escape');
            await page.locator('#modal-busca-documento').waitFor({ state: 'hidden' });
        };
        await checkSearch();
        await navigate('/app/spa-saida');
        await navigate('/app/processos');
        await checkSearch();
        await page.evaluate(() => document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado', { detail: { prefixo: '/app/processos' } })));
        // The second snapshot has no executable script tags: SPA removed them after the swap.
        await navigate('/app/spa-saida');
        await page.goBack();
        await page.locator('#processos-page').waitFor();
        await checkSearch();
        await page.screenshot({ path: `${out}/historico-${width}-${theme}.png`, fullPage: true });
        await page.goForward();
        await page.locator('[data-saida]').waitFor();
        await navigate('/app/processos/busca/' + fixture.id);
        await page.waitForTimeout(200);
        await page.evaluate(() => document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado', { detail: { prefixo: '/app/processos' } })));
        await navigate('/app/spa-saida');
        const stopped = polls.length;
        await page.waitForTimeout(1700);
        assert.equal(polls.length, stopped, 'polling deve parar fora da tela');
        const retomada = page.waitForResponse(r => new URL(r.url()).pathname === '/app/processos/busca/' + fixture.id + '/status');
        await page.goBack();
        await page.locator('[data-processos-timeline]').waitFor();
        await retomada;
        assert.ok(polls.length > stopped, 'histórico sem scripts deve reiniciar o polling');
        await conferirFontes(page, fixture.status.fontes);
        assert.equal(documents.length, 1, 'histórico não recarrega o documento');
        assert.deepEqual(errors, []);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.screenshot({ path: `${out}/progresso-${width}-${theme}.png`, fullPage: true });
        await navigate('/app/processos/1');
        await page.evaluate(() => {
            window.__oldEprocInput = document.getElementById('input-chave-eproc');
            window.__oldEprocInput.value = 'instancia anterior';
        });
        await navigate('/app/spa-saida');
        await navigate('/app/processos/1');
        await page.evaluate(() => {
            const button = document.createElement('button');
            button.dataset.chaveEproc = '1';
            button.dataset.numero = '1000744-04.2026.8.26.0022';
            button.textContent = 'Informar chave';
            document.getElementById('processos-page').prepend(button);
            window.__eprocOpenings = 0;
            const original = window.modalPainel;
            window.modalPainel = (id, open) => { if (id === 'modal-chave-eproc' && open) window.__eprocOpenings++; original(id, open); };
        });
        await page.getByRole('button', { name: 'Informar chave', exact: true }).click();
        assert.equal(await page.evaluate(() => window.__eprocOpenings), 1, 'visitas anteriores não deixam listeners globais');
        assert.equal(await page.evaluate(() => window.__oldEprocInput.value), 'instancia anterior', 'nó desmontado não recebe clique da nova tela');
        await page.locator('#btn-fechar-chave').click();
        assert.deepEqual(errors, []);
        report.push({ width, theme, checks: 'entrada, reentrada, Back/Forward sem scripts, busca, modais, polling e expansão' });
        await page.close();
    }
    writeFileSync(`${out}/validacao.json`, JSON.stringify(report, null, 2));
    console.log(JSON.stringify(report));
} finally { await browser.close(); }
