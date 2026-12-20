import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { after, afterEach, before, test } from 'node:test';
import { chromium } from '/var/www/html/oficialdata/video/node_modules/playwright/index.mjs';

// Em Consultas, a folha abre a gaveta com o resumo, em qualquer largura. O atalho "Só quer ler? Matrícula" troca o resumo,
// e quem usa teclado não pode cair no começo da página: o foco vai ao título da gaveta.
const resumo = (slug, nome, outro, outroNome) => `
<template id="resumo-${slug}">
    <div class="a-doc-resumo">
        <h2 class="a-doc-nome">${nome}</h2>
        <a class="a-doc-atalho" data-atalho="resumo-${outro}" href="/app/certidoes/${outro}/pedir">Ver ${outroNome}</a>
        <button type="button" class="a-btn" data-solicitar>Pedir certidão</button>
    </div>
</template>`;

const html = `<!doctype html><meta charset="utf-8">
<main>
    <a id="c-matricula" href="/app/certidoes/matricula/pedir" data-relatorio data-resumo="resumo-matricula" data-titulo="Matrícula do imóvel" data-apoio="Para ler."><strong>Matrícula</strong></a>
    <a id="c-inteiro" href="/app/certidoes/inteiro-teor/pedir" data-relatorio data-resumo="resumo-inteiro-teor" data-titulo="Certidão de inteiro teor" data-apoio="Com fé pública."><strong>Inteiro teor</strong></a>
    ${resumo('matricula', 'Matrícula do imóvel', 'inteiro-teor', 'Certidão de inteiro teor')}
    ${resumo('inteiro-teor', 'Certidão de inteiro teor', 'matricula', 'Matrícula do imóvel')}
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

for (const [onde, viewport] of [['no computador', { width: 1280, height: 900 }], ['no celular', { width: 390, height: 844 }]]) {
    test(onde + ', a folha abre a gaveta no resumo, com o nome inteiro e a frase do card', async () => {
        page = await browser.newPage({ viewport });
        await page.goto(base + '/app/consultas');
        await page.locator('#c-matricula').click();
        assert.equal(await page.evaluate(() => document.querySelector('dialog').open), true);
        assert.equal(await page.locator('#pedido-titulo').textContent(), 'Matrícula do imóvel');
        assert.equal(await page.locator('[data-painel-apoio]').textContent(), 'Para ler.');
        assert.equal(await page.locator('dialog [data-solicitar]').count(), 1);
        assert.equal(await page.locator('dialog iframe').count(), 0);
    });

    test(onde + ', o atalho pelo teclado leva o foco ao título da gaveta', async () => {
        page = await browser.newPage({ viewport });
        await page.goto(base + '/app/consultas');
        await page.locator('#c-matricula').click();
        await page.locator('dialog [data-atalho]').focus();
        await page.keyboard.press('Enter');
        assert.equal(await page.locator('#pedido-titulo').textContent(), 'Certidão de inteiro teor');
        assert.equal(await page.evaluate(() => document.querySelector('dialog').open), true);
        assert.deepEqual(await focado(), { tag: 'H2', id: 'pedido-titulo', texto: 'Certidão de inteiro teor', naGaveta: true });
    });
}
