import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, existsSync, mkdirSync, writeFileSync } from 'node:fs';
import assert from 'node:assert/strict';

const fx = JSON.parse(readFileSync(process.env.ACERVO_FIXTURE || '/tmp/acervo-visoes-fixture.json', 'utf8'));
const out = process.env.ACERVO_EVIDENCIAS || '/var/www/html/oficialdata/assets-privados/acervo-pastas-20261025';
mkdirSync(out, { recursive: true });
const browser = await chromium.launch({ args: ['--no-sandbox'] });
const report = [];
try {
    for (const width of [1440, 1024, 390, 320]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 980 }, reducedMotion: 'reduce' });
        page.setDefaultTimeout(5000);
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url());
            if (url.pathname.startsWith('/css/') || url.pathname.startsWith('/js/') || url.pathname.startsWith('/build/') || url.pathname.startsWith('/images/') || url.pathname.startsWith('/binary_files/')) {
                const path = '/var/www/html/oficialdata/public' + url.pathname;
                return existsSync(path) ? route.fulfill({ path }) : route.fulfill({ status: 404, body: '' });
            }
            if (url.pathname === '/app/processos/acervo') {
                // Sem `modo`, a conta com pasta abre por pasta (27/10/2026).
                const modo = url.searchParams.get('modo') || (url.searchParams.has('alvo') ? 'clientes' : 'pastas');
                let key = modo === 'pastas' ? 'pastas' : modo === 'lista' ? 'lista' : 'acervo';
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
        // Sem modo na URL: abre por pasta.
        await page.goto('https://processos.test/app/processos/acervo');
        await page.locator('.acervo-pastas').waitFor();
        await page.evaluate(() => document.fonts.ready);
        const tabs = page.locator('[aria-label="Como listar o acervo"]');
        assert.equal(await tabs.locator('a').count(), 3);
        assert.equal(await tabs.locator('a[aria-current=true]').innerText(), 'Por pasta');
        const overflow = await page.locator('#processos-page').evaluate(e => ({ w: e.scrollWidth, c: e.clientWidth }));
        assert.ok(overflow.w <= overflow.c + 1, `overflow no acervo ${width}/${theme}: ${JSON.stringify(overflow)}`);
        assert.equal(await page.locator('.acervo-pasta').count(), 3);
        assert.equal(/gaveta/i.test(await page.locator('#processos-page').innerText()), false);
        const folder = page.locator('[data-pasta-item][data-pasta-nome^="Carteira de outubro"]');
        const folderLink = folder.locator('.acervo-pasta__link');
        await folder.hover();
        await folderLink.focus();
        assert.equal(await folderLink.evaluate(e => getComputedStyle(e, '::after').outlineStyle), 'solid');
        await page.screenshot({ path: `${out}/pastas-${width}-${theme}.png`, fullPage: true });
        // Renomear e excluir na própria linha (27/10/2026), sem abrir a pasta.
        const renameRow = folder.getByRole('button', { name: /^Renomear a pasta Carteira/ });
        const removeRow = folder.getByRole('button', { name: /^Excluir a pasta Carteira/ });
        for (const b of [renameRow, removeRow]) {
            const box = await b.boundingBox();
            assert.ok(box.height >= 44 && box.width >= 44, `alvo de toque ${width}`);
        }
        await renameRow.hover();
        await renameRow.click();
        const rowName = folder.getByRole('textbox', { name: 'Novo nome da pasta' });
        await rowName.waitFor();
        assert.equal(await rowName.evaluate(e => e === document.activeElement), true);
        assert.equal(await rowName.inputValue(), 'Carteira de outubro — processos da Aurora');
        await page.screenshot({ path: `${out}/lista-renomear-${width}-${theme}.png`, fullPage: true });
        await rowName.fill('Nome existente');
        const rowSave = folder.getByRole('button', { name: 'Salvar', exact: true });
        await rowSave.click();
        assert.equal(await rowSave.isDisabled(), true);
        await folder.getByRole('alert').filter({ hasText: 'Já existe uma pasta' }).waitFor();
        assert.equal(await rowSave.isEnabled(), true);
        await page.screenshot({ path: `${out}/lista-renomear-erro-${width}-${theme}.png`, fullPage: true });
        await rowName.press('Escape');
        assert.equal(await rowName.count(), 0);
        assert.equal(await renameRow.evaluate(e => e === document.activeElement), true, 'foco volta ao Renomear');
        await removeRow.click();
        const confirmRow = folder.getByRole('button', { name: 'Excluir pasta', exact: true });
        await confirmRow.waitFor();
        assert.equal(await confirmRow.evaluate(e => e === document.activeElement), true);
        assert.match(await folder.innerText(), /processos continuam no acervo e seguem monitorados/);
        const listOverflow = await page.locator('.acervo-pastas').evaluate(e => ({ w: e.scrollWidth, c: e.clientWidth }));
        assert.ok(listOverflow.w <= listOverflow.c + 1, `lista de pastas sem overflow ${width}/${theme}`);
        await page.screenshot({ path: `${out}/lista-excluir-${width}-${theme}.png`, fullPage: true });
        await folder.getByRole('button', { name: 'Cancelar', exact: true }).click();
        assert.equal(await confirmRow.count(), 0);
        assert.equal(await removeRow.evaluate(e => e === document.activeElement), true, 'foco volta ao Excluir');
        await folderLink.click();
        await page.locator('[data-pasta-cabecalho]').waitFor();
        await page.locator('.acervo-linha').waitFor();
        assert.ok((await page.locator('.acervo-pasta-atual').innerText()).includes('Carteira de outubro'));
        assert.equal(await tabs.locator('a[aria-current=true]').innerText(), 'Por pasta');
        // Mora no ⋯ fechado: oculto até abrir o menu.
        const search = page.getByRole('link', { name: 'Ver última busca', includeHidden: true });
        assert.match(await search.getAttribute('href'), /\/app\/processos\/listas\/\d+/);
        assert.equal(await search.locator('xpath=ancestor::*[@data-pasta-cabecalho]').count(), 1);
        // Fileira única (27/10/2026): as ações da pasta moram no ⋯ do chip ativo.
        const more = page.locator('summary[aria-label="Ações da pasta"]');
        const remove = page.getByRole('button', { name: 'Excluir pasta', exact: true });
        assert.equal(await remove.isVisible(), false);
        await more.click();
        await remove.focus();
        const menuBox = await page.locator('.acervo-pasta-menu__conteudo').boundingBox();
        assert.ok(menuBox.x >= 0 && menuBox.x + menuBox.width <= width, 'menu cabe na tela');
        await page.screenshot({ path: `${out}/menu-${width}-${theme}.png`, fullPage: true });
        await page.keyboard.press('Escape');
        assert.equal(await remove.isVisible(), false);
        assert.equal(await more.evaluate(e => e === document.activeElement), true);
        await more.click();
        await page.locator('.acervo-pastas-faixa__rotulo').click();
        assert.equal(await remove.isVisible(), false);
        await more.click();
        let confirmation;
        page.once('dialog', async dialog => { confirmation = dialog.message(); await dialog.dismiss(); });
        await remove.click();
        assert.match(confirmation, /processos continuam no acervo e seguem monitorados/);
        assert.equal(await remove.isVisible(), false);
        await more.click();
        await page.locator('#btn-renomear-pasta').click();
        const name = page.getByRole('textbox', { name: 'Novo nome da pasta' });
        await name.waitFor();
        await name.press('Escape');
        assert.equal(await name.count(), 0);
        assert.equal(await more.evaluate(e => e === document.activeElement), true);
        await more.click();
        await page.locator('#btn-renomear-pasta').click();
        await page.screenshot({ path: `${out}/renomear-${width}-${theme}.png`, fullPage: true });
        await name.fill('Nome existente');
        const save = page.getByRole('button', { name: 'Salvar', exact: true });
        await save.click();
        assert.equal(await save.isDisabled(), true);
        await page.getByRole('alert').filter({ hasText: 'Já existe uma pasta' }).waitFor();
        assert.equal(await save.isEnabled(), true);
        await name.press('Escape');
        const headerOverflow = await page.locator('[data-pasta-cabecalho]').evaluate(e => ({ w: e.scrollWidth, c: e.clientWidth }));
        assert.ok(headerOverflow.w <= headerOverflow.c + 1, 'ações da pasta sem overflow');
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
        for (const [mode, key] of [['clientes', 'clientes'], ['lista', 'processos']]) {
            await page.goto('https://processos.test/app/processos/acervo?modo=' + mode);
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
