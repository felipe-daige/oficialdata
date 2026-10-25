import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, existsSync, mkdirSync, writeFileSync } from 'node:fs';
import assert from 'node:assert/strict';

const fx = JSON.parse(readFileSync(process.env.ACERVO_FIXTURE || '/tmp/acervo-visoes-fixture.json', 'utf8'));
const out = '/var/www/html/assets-privados/acervo-pastas-20261025';
mkdirSync(out, { recursive: true });
const browser = await chromium.launch({ args: ['--no-sandbox'] });
const report = [];
try {
    for (const width of [1440, 1024, 390, 320]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 980 }, reducedMotion: 'reduce' });
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url());
            if (url.pathname.startsWith('/css/') || url.pathname.startsWith('/js/') || url.pathname.startsWith('/build/') || url.pathname.startsWith('/images/') || url.pathname.startsWith('/binary_files/')) {
                const path = '/var/www/html/public' + url.pathname;
                return existsSync(path) ? route.fulfill({ path }) : route.fulfill({ status: 404, body: '' });
            }
            if (url.pathname === '/app/processos/acervo') {
                let key = url.searchParams.get('modo') === 'pastas' ? 'pastas' : url.searchParams.get('modo') === 'lista' ? 'lista' : 'acervo';
                if (key === 'pastas' && url.searchParams.get('pasta')) key = url.searchParams.get('pasta') === 'sem-pasta' ? 'semPasta' : Number(url.searchParams.get('pasta')) === fx.vaziaId ? 'pastaVazia' : 'pasta';
                const ajax = req.headers()['x-requested-with'] === 'XMLHttpRequest';
                return route.fulfill({ contentType: 'text/html', body: ajax ? fx[key === 'acervo' ? 'fragment' : key + 'Fragment'] : fx[key] });
            }
            if (url.pathname === '/app/processos/grupo') return route.fulfill({ contentType: 'text/html', body: fx.grupo });
            if (req.method() === 'PATCH' && url.pathname.startsWith('/app/processos/pastas/')) {
                await new Promise(resolve => setTimeout(resolve, 250));
                return route.fulfill({ status: 422, json: { errors: { nome: ['Já existe uma pasta com esse nome.'] } } });
            }
            return route.fulfill({ json: {} });
        });
        await page.goto('https://processos.test/app/processos/acervo?modo=pastas');
        await page.locator('.acervo-pastas').waitFor();
        await page.evaluate(() => document.fonts.ready);
        const tabs = page.locator('[aria-label="Como listar o acervo"]');
        assert.equal(await tabs.locator('a').count(), 3);
        assert.equal(await tabs.locator('a[aria-current=true]').innerText(), 'Por pasta');
        const overflow = await page.locator('#processos-page').evaluate(e => ({ w: e.scrollWidth, c: e.clientWidth }));
        assert.ok(overflow.w <= overflow.c + 1, `overflow no acervo ${width}/${theme}: ${JSON.stringify(overflow)}`);
        assert.equal(await page.locator('.acervo-pasta').count(), 3);
        assert.equal(/gaveta/i.test(await page.locator('#processos-page').innerText()), false);
        const folder = page.locator('.acervo-pasta').filter({ hasText: 'Carteira de outubro' });
        await folder.hover();
        await folder.focus();
        assert.equal(await folder.evaluate(e => getComputedStyle(e).outlineStyle), 'solid');
        await page.screenshot({ path: `${out}/pastas-${width}-${theme}.png`, fullPage: true });
        await folder.click();
        await page.locator('[data-pasta-cabecalho]').waitFor();
        await page.locator('.acervo-linha').waitFor();
        assert.ok((await page.locator('.acervo-pasta-atual').innerText()).includes('Carteira de outubro'));
        assert.equal(await tabs.locator('a[aria-current=true]').innerText(), 'Por pasta');
        await page.locator('#btn-renomear-pasta').click();
        const name = page.getByRole('textbox', { name: 'Novo nome da pasta' });
        await name.waitFor();
        await name.press('Escape');
        assert.equal(await name.count(), 0);
        await page.locator('#btn-renomear-pasta').click();
        await name.fill('Nome existente');
        const save = page.getByRole('button', { name: 'Salvar', exact: true });
        await save.click();
        assert.equal(await save.isDisabled(), true);
        await page.getByRole('alert').filter({ hasText: 'Já existe uma pasta' }).waitFor();
        assert.equal(await save.isEnabled(), true);
        await name.press('Escape');
        await page.screenshot({ path: `${out}/pasta-${width}-${theme}.png`, fullPage: true });
        const exit = page.getByRole('link', { name: 'Sair da pasta' });
        assert.equal(new URL(await exit.getAttribute('href')).searchParams.has('pasta'), false);
        assert.ok((await exit.boundingBox()).height >= 44);
        await exit.hover();
        await exit.focus();
        assert.equal(await exit.evaluate(e => getComputedStyle(e).outlineStyle), 'solid');
        await exit.click();
        await page.locator('.acervo-pastas').waitFor();
        assert.equal(await page.locator('.acervo-pasta-atual').count(), 0);
        await page.locator('.acervo-pasta').filter({ hasText: 'Sem pasta' }).click();
        await page.locator('.acervo-pasta-atual').filter({ hasText: 'Sem pasta' }).waitFor();
        assert.ok((await page.locator('#processos-page').innerText()).includes('Processo sem pasta'));
        await page.screenshot({ path: `${out}/sem-pasta-${width}-${theme}.png`, fullPage: true });
        // Cada modo também abre diretamente por URL, sem depender de estado salvo.
        for (const [mode, key] of [['', 'clientes'], ['lista', 'processos']]) {
            await page.goto('https://processos.test/app/processos/acervo' + (mode ? '?modo=' + mode : ''));
            await page.locator('#processos-page').waitFor();
            assert.equal(await page.locator('[aria-label="Como listar o acervo"] a[aria-current=true]').innerText(), key === 'clientes' ? 'Por cliente' : 'Por processo');
            await page.screenshot({ path: `${out}/${key}-${width}-${theme}.png`, fullPage: true });
        }
        await page.goto(`https://processos.test/app/processos/acervo?modo=pastas&pasta=${fx.vaziaId}`);
        await page.locator('.acervo-pasta-atual').waitFor();
        assert.ok((await page.locator('#processos-page').innerText()).includes('Nenhum processo com esses filtros'));
        const toggle = page.locator('[data-theme-toggle]:visible').first();
        await toggle.click();
        assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), theme === 'light' ? 'dark' : 'light');
        await toggle.click();
        await page.goBack();
        await page.locator('[aria-label="Como listar o acervo"] a[aria-current=true]').filter({ hasText: 'Por processo' }).waitFor();
        assert.deepEqual(errors, [], `JS ${width}/${theme}`);
        report.push({ width, theme, overflow, checks: 'três visões, pasta aberta, sem pasta, vazio, nomes, foco, hover, desabilitado no envio, erro 422 recuperável, cancelar renomeação, navegação SPA, voltar, tema' });
        await page.close();
    }
    writeFileSync(`${out}/validacao.json`, JSON.stringify(report, null, 2));
    console.log(`OK: ${report.length} cenários; capturas em ${out}`);
} finally {
    await browser.close();
}
