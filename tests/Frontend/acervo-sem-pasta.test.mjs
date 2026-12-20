import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, existsSync, mkdirSync, writeFileSync } from 'node:fs';
import assert from 'node:assert/strict';

// Sem pasta (27/10/2026): pôr na pasta um a um (botão da linha), os marcados (barra) e o recorte
// inteiro (faixa), com o mesmo seletor; Desfazer no aviso. HTML Blade real da fixture
// `fixtures/acervo-hibrido.php`, rede interceptada: nada é gravado.
const fx = JSON.parse(readFileSync(process.env.ACERVO_FIXTURE || '/tmp/acervo-visoes-fixture.json', 'utf8'));
const out = process.env.ACERVO_EVIDENCIAS || '/var/www/html/oficialdata/assets-privados/acervo-sem-pasta-20261027';
mkdirSync(out, { recursive: true });
const browser = await chromium.launch({ args: ['--no-sandbox'] });
const report = [];
try {
    for (const width of [1440, 1024, 390, 320]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 }, reducedMotion: 'reduce' });
        page.setDefaultTimeout(5000);
        const errors = [], adicionar = [], remover = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url());
            if (/^\/(css|js|build|images|binary_files)\//.test(url.pathname)) {
                const path = '/var/www/html/oficialdata/public' + url.pathname;
                return existsSync(path) ? route.fulfill({ path }) : route.fulfill({ status: 404, body: '' });
            }
            if (url.pathname === '/app/processos/acervo') {
                const ajax = req.headers()['x-requested-with'] === 'XMLHttpRequest';
                const chave = url.searchParams.get('modo') === 'lista' ? 'lista' : 'semPasta';
                return route.fulfill({ contentType: 'text/html', body: ajax ? fx[chave + 'Fragment'] : fx[chave] });
            }
            if (/^\/app\/processos\/\d+$/.test(url.pathname)) {
                return route.fulfill({ contentType: 'text/html', body: '<div id="processo-aberto">Processo aberto</div>' });
            }
            if (req.method() === 'POST' && url.pathname === '/app/processos/pastas/adicionar') {
                const body = JSON.parse(req.postData());
                adicionar.push(body);
                const n = body.ids ? body.ids.length : 2;
                return route.fulfill({ json: { ok: true, adicionados: n, ja_estavam: 0, ids: body.ids || [1, 2], criada: !!body.pasta_nome,
                    pasta: { id: fx.pastaId, nome: body.pasta_nome || 'Carteira de outubro — processos da Aurora', url: '/app/processos/acervo?pasta=' + fx.pastaId + '&modo=pastas' } } });
            }
            if (req.method() === 'POST' && /\/app\/processos\/pastas\/\d+\/remover$/.test(url.pathname)) {
                remover.push(JSON.parse(req.postData()));
                return route.fulfill({ json: { ok: true, removidos: 1, pasta_apagada: false } });
            }
            return route.fulfill({ json: {} });
        });
        await page.goto('https://processos.test/app/processos/acervo?modo=pastas&pasta=sem-pasta');
        await page.locator('.acervo-organizar').waitFor();
        await page.evaluate(() => document.fonts.ready);
        const faixa = page.locator('.acervo-organizar');
        assert.match(await faixa.innerText(), /2 processos ainda sem pasta/);
        assert.equal(await page.locator('.acervo-pastas-faixa .acervo-icone-sem-pasta').count(), 1, 'ícone tracejado no chip');
        const overflow = await page.locator('#processos-page').evaluate(e => ({ w: e.scrollWidth, c: e.clientWidth }));
        assert.ok(overflow.w <= overflow.c + 1, `overflow ${width}/${theme}: ${JSON.stringify(overflow)}`);
        await page.screenshot({ path: `${out}/tela-${width}-${theme}.png`, fullPage: true });

        // 1 · Um por um: o botão Pasta da linha.
        const linhaBtn = page.getByRole('button', { name: 'Adicionar 5001234-56.2020.8.13.0024 a uma pasta' });
        const box = await linhaBtn.boundingBox();
        assert.ok(box.height >= (width <= 640 ? 44 : 36), `alvo do botão Pasta ${width}`);
        await linhaBtn.hover();
        await linhaBtn.click();
        const dialogo = page.getByRole('dialog', { name: 'Adicionar 1 processo à pasta' });
        await dialogo.waitFor();
        const campo = dialogo.getByRole('combobox', { name: 'Buscar ou criar pasta' });
        assert.equal(await campo.evaluate(e => e === document.activeElement), true, 'foco no campo');
        assert.equal(await linhaBtn.getAttribute('aria-expanded'), 'true');
        const caixa = await dialogo.boundingBox();
        assert.ok(caixa.x >= 0 && caixa.x + caixa.width <= width + 1 && caixa.y >= 0 && caixa.y + caixa.height <= 901, `seletor na tela ${width}: ${JSON.stringify(caixa)}`);
        if (width <= 640) assert.ok(Math.abs(caixa.y + caixa.height - 900) <= 1, 'folha presa ao rodapé no celular');
        assert.equal(await campo.evaluate(e => getComputedStyle(e).outlineStyle), 'none', 'sem anel duplo no campo');
        assert.equal(await dialogo.getByRole('button', { name: 'Cancelar' }).isVisible(), width <= 640, 'Cancelar só na folha');
        assert.ok((await dialogo.innerText()).includes('Carteira de outubro'));
        assert.ok((await dialogo.innerText()).includes('Nova pasta'));
        await page.screenshot({ path: `${out}/linha-${width}-${theme}.png` });
        await campo.fill('Cível Aurora');
        const criar = dialogo.getByRole('option', { name: 'Criar pasta “Cível Aurora”' });
        assert.equal(await criar.getAttribute('aria-selected'), 'true', 'criar vem ativo quando nada casa');
        await page.screenshot({ path: `${out}/criar-${width}-${theme}.png` });
        await campo.press('Escape');
        assert.equal(await dialogo.count(), 0);
        assert.equal(await linhaBtn.evaluate(e => e === document.activeElement), true, 'foco volta ao botão');
        await linhaBtn.click();
        await dialogo.waitFor();
        await campo.fill('carteira');
        await campo.press('Enter');
        await page.locator('.pasta-aviso').waitFor();
        const ultimo = adicionar.at(-1);
        assert.equal(ultimo.pasta_id, fx.pastaId);
        assert.equal(ultimo.ids.length, 1);
        assert.match(await page.locator('.pasta-aviso').innerText(), /1 processo adicionado a Carteira de outubro/);
        await page.locator('.acervo-organizar').waitFor();
        await page.screenshot({ path: `${out}/aviso-${width}-${theme}.png` });
        await page.locator('.pasta-aviso').getByRole('button', { name: 'Desfazer' }).click();
        await page.locator('.pasta-aviso').filter({ hasText: 'Desfeito' }).waitFor();
        assert.deepEqual(remover.at(-1), { ids: ultimo.ids, apagar_se_vazia: false });

        // 2 · Seleção: "Selecionar todos" inclui o monitorado; o preço conta só o outro.
        await page.locator('#check-todos-processos').check();
        const barra = page.locator('#barra-lote');
        await barra.waitFor({ state: 'visible' });
        assert.match(await page.locator('#barra-lote-resumo').innerText(), /2 processos selecionados/);
        assert.match(await page.locator('#barra-lote-detalhe').innerText(), /^1 sem monitoramento/);
        assert.match(await page.locator('#barra-lote-confirmar').innerText(), /^Monitorar 1 · R\$/);
        const barraPasta = page.locator('#barra-lote-pasta');
        assert.ok((await barraPasta.boundingBox()).x + (await barraPasta.boundingBox()).width <= width + 1, 'botão da barra cabe');
        await barraPasta.click();
        const dialogoSel = page.getByRole('dialog', { name: 'Adicionar 2 processos à pasta' });
        await dialogoSel.waitFor();
        await page.screenshot({ path: `${out}/selecao-${width}-${theme}.png` });
        await dialogoSel.getByRole('combobox').fill('Nova lista');
        await dialogoSel.getByRole('combobox').press('Enter');
        await page.locator('.pasta-aviso').filter({ hasText: 'Nova lista' }).waitFor();
        assert.equal(adicionar.at(-1).pasta_nome, 'Nova lista');
        assert.equal(adicionar.at(-1).ids.length, 2);

        // 3 · Todos de uma vez: a faixa manda o recorte da tela.
        await page.locator('.acervo-organizar').waitFor();
        await page.getByRole('button', { name: 'Adicionar os 2 a uma pasta' }).click();
        const dialogoTodos = page.getByRole('dialog', { name: 'Adicionar 2 processos à pasta' });
        await dialogoTodos.waitFor();
        await dialogoTodos.getByRole('option').filter({ hasText: 'Carteira de outubro' }).click();
        await page.locator('.pasta-aviso').filter({ hasText: '2 processos adicionados' }).waitFor();
        assert.deepEqual(adicionar.at(-1).recorte, { pasta: 'sem-pasta' });
        assert.equal(adicionar.at(-1).ids, undefined);

        // 4 · Lista Por processo: atalhos canônicos; o processo que já está numa pasta aparece marcado.
        await page.goto('https://processos.test/app/processos/acervo?modo=lista');
        await page.locator('.acervo-tabela').waitFor();
        const linhas = page.locator('.acervo-linha');
        assert.equal(await page.locator('.acervo-linha [data-pasta-adicionar]').count(), await linhas.count(), 'Pasta em toda linha');
        assert.ok(await page.locator('.acervo-linha__cliente').count() >= 1, 'Cliente em quem não tem cliente');
        await page.screenshot({ path: `${out}/lista-${width}-${theme}.png`, fullPage: true });
        const naPasta = page.locator('.acervo-linha').filter({ hasText: '1000744-04.2026.8.26.0022' });
        await naPasta.locator('[data-pasta-adicionar]').click();
        const dialogoLista = page.getByRole('dialog', { name: 'Adicionar 1 processo à pasta' });
        await dialogoLista.waitFor();
        const ja = dialogoLista.getByRole('option').filter({ hasText: 'Carteira de outubro' });
        assert.match(await ja.innerText(), /Já está aqui/);
        assert.equal(await ja.getAttribute('aria-disabled'), 'true');
        await page.screenshot({ path: `${out}/ja-esta-${width}-${theme}.png` });
        await page.keyboard.press('Escape');

        // 5 · Linha inteira abre o processo; a coluna do checkbox marca em vez de abrir.
        const linhaSolta = page.locator('.acervo-linha').filter({ hasText: '5001234-56.2020.8.13.0024' });
        const marca = linhaSolta.locator('input[type=checkbox]');
        const antes = await marca.isChecked();
        await linhaSolta.locator('.acervo-linha__sel').click({ position: { x: 10, y: 2 } });
        assert.equal(await marca.isChecked(), !antes, 'coluna do checkbox marca');
        assert.equal(new URL(page.url()).pathname, '/app/processos/acervo', 'marcar não navega');
        await linhaSolta.locator('.acervo-linha__sel').click({ position: { x: 10, y: 2 } });
        await linhaSolta.locator('.acervo-linha__trib').click();
        await page.locator('#processo-aberto').waitFor();
        assert.match(new URL(page.url()).pathname, /^\/app\/processos\/\d+$/);

        assert.deepEqual(errors, [], `JS ${width}/${theme}`);
        report.push({ width, theme, overflow, checks: 'faixa, ícone, botão da linha, seletor na tela/folha, criar, Esc devolve foco, Enter adiciona, aviso, Desfazer, seleção com monitorado, preço só dos não monitorados, barra, recorte inteiro, atalhos canônicos na lista, já está aqui, linha clicável, coluna do checkbox' });
        await page.close();
    }
    writeFileSync(`${out}/validacao.json`, JSON.stringify(report, null, 2));
    console.log(`OK: ${report.length} cenários; capturas em ${out}`);
} finally {
    await browser.close();
}
