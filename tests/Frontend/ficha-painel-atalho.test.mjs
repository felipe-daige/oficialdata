import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { after, afterEach, before, test } from 'node:test';
import { chromium } from '/var/www/html/video/node_modules/playwright/index.mjs';

// O atalho "Só quer ler? Matrícula" troca o resumo. Quem usa teclado não pode cair no começo da página:
// no computador o foco vai ao nome do documento novo, na gaveta do celular ao título dela.
const resumo = (slug, nome, outro, outroNome) => `
<template id="resumo-${slug}">
    <div class="a-doc-resumo">
        <h2 class="a-doc-nome">${nome}</h2>
        <a class="a-doc-atalho" data-atalho="resumo-${outro}" href="/app/certidoes/${outro}/pedir">Ver ${outroNome}</a>
        <button type="button" class="a-btn" data-solicitar>Solicitar</button>
    </div>
</template>`;

const html = `<!doctype html><meta charset="utf-8">
<main>
    <div class="a-docs">
        <a id="c-matricula" href="/app/certidoes/matricula/pedir" data-resumo="resumo-matricula"><strong>Matrícula do imóvel</strong><span class="a-doc-tile__curto">Para ler.</span></a>
        <a id="c-inteiro" href="/app/certidoes/inteiro-teor/pedir" data-resumo="resumo-inteiro-teor"><strong>Certidão de inteiro teor</strong><span class="a-doc-tile__curto">Com fé pública.</span></a>
    </div>
    ${resumo('matricula', 'Matrícula do imóvel', 'inteiro-teor', 'Certidão de inteiro teor')}
    ${resumo('inteiro-teor', 'Certidão de inteiro teor', 'matricula', 'Matrícula do imóvel')}
    <div class="a-doc-detalhe" data-doc-detalhe></div>
</main>
<dialog data-form-painel class="pedido-painel" aria-labelledby="pedido-titulo">
    <header class="pedido-painel__topo">
        <button type="button" data-painel-voltar hidden>Voltar</button>
        <span data-painel-selo></span>
        <div><h2 id="pedido-titulo"></h2><p data-painel-apoio></p></div>
        <button type="button" data-painel-fechar autofocus>Fechar</button>
    </header>
    <div data-painel-corpo></div>
</dialog>
<script src="/js/ficha-painel.js"></script>`;

const servidor = createServer((req, res) => {
    const caminho = new URL(req.url, 'http://x').pathname;
    if (caminho.startsWith('/js/')) {
        res.setHeader('Content-Type', 'text/javascript');
        res.end(readFileSync(new URL('../../public' + caminho, import.meta.url)));
    } else {
        res.setHeader('Content-Type', 'text/html; charset=utf-8');
        res.end(html);
    }
});

let base;
let browser;
let page;

before(async () => {
    await new Promise(resolve => servidor.listen(0, '127.0.0.1', resolve));
    base = 'http://127.0.0.1:' + servidor.address().port;
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium' });
});
after(async () => {
    await browser?.close();
    await new Promise(resolve => servidor.close(resolve));
});
afterEach(async () => { await page?.close(); });

const focado = () => page.evaluate(() => {
    const el = document.activeElement;
    return { tag: el.tagName, id: el.id, texto: el.textContent.trim(), naGaveta: Boolean(el.closest('dialog')) };
});

test('no computador, o atalho pelo teclado leva o foco ao nome do documento novo', async () => {
    page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    await page.goto(base + '/app/certidoes');
    // O resumo começa no inteiro teor; o atalho dele leva à matrícula.
    await page.locator('[data-doc-detalhe] [data-atalho]').focus();
    await page.keyboard.press('Enter');
    assert.equal(await page.locator('[data-doc-detalhe] .a-doc-nome').textContent(), 'Matrícula do imóvel');
    assert.deepEqual(await focado(), { tag: 'H2', id: '', texto: 'Matrícula do imóvel', naGaveta: false });
});

test('na gaveta do celular, o atalho pelo teclado leva o foco ao título da gaveta', async () => {
    page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    await page.goto(base + '/app/certidoes');
    await page.locator('#c-matricula').click();
    await page.locator('dialog [data-atalho]').focus();
    await page.keyboard.press('Enter');
    assert.equal(await page.locator('#pedido-titulo').textContent(), 'Certidão de inteiro teor');
    assert.equal(await page.evaluate(() => document.querySelector('dialog').open), true);
    assert.deepEqual(await focado(), { tag: 'H2', id: 'pedido-titulo', texto: 'Certidão de inteiro teor', naGaveta: true });
});

test('clicar num cartão no computador não tira o foco do cartão', async () => {
    page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    await page.goto(base + '/app/certidoes');
    await page.locator('#c-matricula').focus();
    await page.keyboard.press('Enter');
    assert.equal(await page.locator('[data-doc-detalhe] .a-doc-nome').textContent(), 'Matrícula do imóvel');
    assert.equal((await focado()).id, 'c-matricula');
});
