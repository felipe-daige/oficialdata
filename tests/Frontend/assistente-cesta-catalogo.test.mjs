import {chromium} from '../Browser/Admin/playwright.mjs';
import {readFileSync, mkdirSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';

// "Consultar 1 fonte" na cesta do catálogo (20/11/2026): o cartão pronto nascia no FIM do log, longe do
// clique (parecia que o botão não fazia nada), e cada clique empilhava mais um. Agora ele nasce logo
// abaixo do catálogo, e clicar de novo troca o anterior ainda não confirmado. Rede simulada.
const tela = process.env.ASSISTENTE_FIXTURE ? readFileSync(process.env.ASSISTENTE_FIXTURE, 'utf8') : execFileSync('docker', ['exec', '-e', 'SESSION_DRIVER=array', '-e', 'CACHE_STORE=array',
    'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/assistente-gaveta.php'], {encoding: 'utf8', maxBuffer: 16 * 1024 * 1024});
const publico = new URL('../../public', import.meta.url).pathname;
const css = JSON.parse(readFileSync(publico + '/build/manifest.json', 'utf8'))['resources/css/app.css'].file;
const html = `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="csrf-token" content="t">
<link rel="stylesheet" href="/build/${css}"><link rel="stylesheet" href="/css/consulta-cota.css"></head><body>${tela}</body></html>`;
const out = process.env.ASSISTENTE_CAPTURAS || new URL('../../storage/app/evidencias-frontend/assistente-cesta-catalogo', import.meta.url).pathname;
mkdirSync(out, {recursive: true});

const catalogo = {tipo: 'catalogo_fontes', tipo_pessoa: 'PF', grupo: 'fiscal', label: 'Fiscal', fontes_no_grupo: 3, fontes: [
    {chave: 'pausada', nome: 'Fonte pausada', estado: 'indisponivel', preco: 1},
    {chave: 'cndt', nome: 'CNDT (débitos trabalhistas)', estado: 'disponivel', preco: 0.5, destaque: true, marcada: true,
        cota: {eixo: 'consultas', usado: 12, limite: 75, diaria: true, cheia: false, valor: 0.5, restante: 63}},
    {chave: 'cnd_federal', nome: 'CND Federal', estado: 'disponivel', preco: 0.4,
        cota: {usado: 20, limite: 20, diaria: false, quando: 'no mês', cheia: true, valor: 0.4}},
]};
const fim = (mensagem, resultados) => `event: fim\ndata: ${JSON.stringify({mensagem, resultados})}\n\n`;

const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    for (const [width, theme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']]) {
        const page = await browser.newPage({viewport: {width, height: 900}, reducedMotion: 'reduce'});
        const erros = [];
        let preparos = 0;
        page.on('pageerror', e => erros.push(e.message));
        await page.addInitScript(t => {
            const aplicar = () => { if (document.documentElement) document.documentElement.dataset.theme = t; };
            aplicar();
            document.addEventListener('DOMContentLoaded', aplicar);
        }, theme);
        await page.route('**/*', route => {
            const req = route.request();
            const path = new URL(req.url()).pathname;
            if (/^\/(build|js|css|images|binary_files)\//.test(path)) {
                try {
                    return route.fulfill({body: readFileSync(publico + path), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : 'application/octet-stream'});
                } catch { return route.fulfill({status: 404, body: ''}); }
            }
            if (path === '/app/assistente') return route.fulfill({body: html, contentType: 'text/html'});
            if (path === '/app/assistente/conversas') return route.fulfill({json: {itens: [], proxima_pagina: null}});
            if (path === '/app/assistente/mensagem') {
                const texto = JSON.parse(req.postData()).mensagem;
                return route.fulfill({json: {conversa_id: 11, turno_id: texto === 'primeiro' ? 'a' : 'b', titulo: 'primeiro'}});
            }
            if (path === '/app/assistente/stream/11/a') return route.fulfill({body: fim('Abri o grupo fiscal.', [{ferramenta: 'catalogo_fontes', resultado: catalogo}]), contentType: 'text/event-stream'});
            if (path === '/app/assistente/stream/11/b') return route.fulfill({body: fim('Outra resposta depois do catálogo.', []), contentType: 'text/event-stream'});
            if (path === '/app/assistente/consulta/preparar') {
                preparos++;
                return route.fulfill({json: {tipo: 'cesta_consulta', estado: 'pronta', confirmacao: 'tok-' + preparos, pedido: 'p' + preparos,
                    alvo: {nome: 'FELIPE DEVECCHI DAIGE', documento: '084.036.521-78', tipo: 'cliente'},
                    fontes: [{chave: 'cndt', nome: 'CNDT (débitos trabalhistas)'}], url_tela: '/app/consultas?fonte=cndt'}});
            }
            if (path === '/app/assistente/consulta/cotar') return route.fulfill({json: {saldo_suficiente: true, custo_total_reais: 0, na_cota: 1, saldo_disponivel_reais: 303.66, fontes: []}});
            return route.fulfill({json: {}});
        });
        await page.goto('https://clara.test/app/assistente');
        const ocioso = () => page.waitForFunction(() => !document.querySelector('[data-assistente]').classList.contains('assistente--ocupado'));
        for (const texto of ['primeiro', 'segundo']) {
            await page.locator('#assistente-mensagem').fill(texto);
            await page.locator('.assistente__enviar').click();
            await ocioso();
        }
        const cartaoCatalogo = page.locator('[data-conversa] > .assistente__resultado--fontes').first();
        await cartaoCatalogo.waitFor();
        const linhas = cartaoCatalogo.locator('.assistente__fonte');
        // O selo da plataforma: usadas sobre o total; cheia, o cinza e o preço que a linha paga.
        assert.equal(await linhas.first().locator('.seloConsumo').textContent(), 'Na Cota12/75');
        assert.equal(await linhas.first().locator('.seloConsumo').getAttribute('title'), '12 de 75 Usadas Hoje');
        assert.equal(await linhas.nth(1).locator('.seloAcabou').textContent(), 'Cota do Mês Acabou');
        assert.match(await linhas.nth(1).locator('.seloPago').textContent(), /R\$\s0,40/);
        assert.equal(await linhas.last().locator('input').isDisabled(), true);
        await linhas.first().locator('input').focus();
        await linhas.first().hover();
        await cartaoCatalogo.screenshot({path: `${out}/fontes-${width}-${theme}.png`});
        const cta = cartaoCatalogo.locator('.assistente__cesta-cta');
        assert.equal(await cta.innerText(), 'Consultar 1 fonte');

        const vizinhoDoCatalogo = () => cartaoCatalogo.evaluate(n => {
            const prox = n.nextElementSibling;
            return {pronto: !!prox?.classList.contains('assistente__resultado--cesta'), titulo: prox?.querySelector('.assistente__rhead strong')?.textContent};
        });

        await cta.click();
        await page.waitForFunction(() => document.querySelectorAll('.assistente__resultado--cesta').length === 1);
        assert.deepEqual(await vizinhoDoCatalogo(), {pronto: true, titulo: 'Consulta pronta para confirmar'}, 'nasce logo abaixo do catálogo, não no fim do log');
        const pronto = page.locator('.assistente__resultado--cesta');
        await page.waitForFunction(() => !document.querySelector('[data-confirmar-consulta]').disabled);
        assert.equal(await pronto.isVisible(), true);
        assert.ok(await pronto.evaluate(n => { const r = n.getBoundingClientRect(); return r.top < innerHeight && r.bottom > 0; }), 'rolado para a vista');

        // Segundo clique: troca o cartão pronto anterior em vez de empilhar outro.
        await cta.click();
        await page.waitForTimeout(400);
        assert.equal(preparos, 2);
        assert.equal(await page.locator('.assistente__resultado--cesta').count(), 1, 'um cartão pronto só');
        assert.equal((await vizinhoDoCatalogo()).pronto, true);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'sem rolagem horizontal');
        assert.deepEqual(erros, []);
        await page.locator('.assistente__resultado--cesta').scrollIntoViewIfNeeded();
        await page.screenshot({path: `${out}/${width}-${theme}.png`});
        await page.close();
    }
    console.log('Cesta do catálogo: cartão pronto nasce logo abaixo do catálogo e não empilha a cada clique.');
} finally {
    await browser.close();
}
