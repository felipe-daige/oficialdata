import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {readFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';

// Sair da Clara e VOLTAR pelo histórico (20/11/2026). O SPA (`resources/js/spa.js`) restaura o `#app` do
// snapshot de HTML (sem os <script>, que ele remove depois de rodar, e com as marcas `data-*` de init) e
// só religa os inits declarados em `[data-spa-init]:not(script)`. Este teste reproduz exatamente esses
// dois passos sobre a tela real. Antes: tela com cara de viva e morta (formulário fazia submit nativo,
// gaveta sem clique), e uma ilha `data-historico` da carga antiga que perderia as mensagens novas.
const tela = execFileSync('docker', ['exec', '-e', 'SESSION_DRIVER=array', '-e', 'CACHE_STORE=array',
    'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/assistente-gaveta.php'], {encoding: 'utf8', maxBuffer: 16 * 1024 * 1024});
const css = JSON.parse(readFileSync('/var/www/html/oficialdata/public/build/manifest.json', 'utf8'))['resources/css/app.css'].file;
const html = `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="csrf-token" content="t">
<link rel="stylesheet" href="/build/${css}"></head><body><main id="app">${tela}</main></body></html>`;
const publico = '/var/www/html/oficialdata/public';

const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    const page = await browser.newPage({viewport: {width: 1440, height: 900}});
    const erros = [];
    const chamadas = {mensagem: 0, parcial: 0, listas: 0, navegacoes: 0};
    page.on('pageerror', e => erros.push(e.message));
    page.on('framenavigated', f => { if (f === page.mainFrame()) chamadas.navegacoes++; });
    await page.route('**/*', route => {
        const req = route.request();
        const path = new URL(req.url()).pathname;
        if (/^\/(build|js|css|images|binary_files)\//.test(path)) {
            try {
                return route.fulfill({body: readFileSync(publico + path), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : 'application/octet-stream'});
            } catch { return route.fulfill({status: 404, body: ''}); }
        }
        if (path === '/app/assistente') {
            // A mesma URL devolve a página inteira ou, em XHR, só a tela (`$request->ajax()` no controller).
            if (req.headers()['x-requested-with'] === 'XMLHttpRequest') { chamadas.parcial++; return route.fulfill({body: tela, contentType: 'text/html'}); }
            return route.fulfill({body: html, contentType: 'text/html'});
        }
        if (path === '/app/assistente/conversas') {
            chamadas.listas++;
            return route.fulfill({json: {itens: [{id: 10, titulo: 'Conversa antiga', atualizada_em: new Date(Date.now() - 86400000).toISOString()}], proxima_pagina: null}});
        }
        if (path === '/app/assistente/mensagem') { chamadas.mensagem++; return route.fulfill({json: {conversa_id: 11, turno_id: 't' + chamadas.mensagem, titulo: 'Pedido'}}); }
        if (path.startsWith('/app/assistente/stream/')) return route.fulfill({body: 'event: fim\ndata: {"mensagem":"Pronto.","resultados":[]}\n\n', contentType: 'text/event-stream'});
        return route.fulfill({json: {}});
    });
    await page.goto('https://clara.test/app/assistente');
    await page.locator('.assistente__item').first().waitFor();
    const ocioso = () => page.waitForFunction(() => !document.querySelector('[data-assistente]').classList.contains('assistente--ocupado'));
    await page.locator('#assistente-mensagem').fill('primeiro pedido');
    await page.locator('.assistente__enviar').click();
    await ocioso();
    assert.equal(chamadas.mensagem, 1);

    // Sai para outra tela e volta pelo histórico, como o SPA faz.
    const navegacoes = chamadas.navegacoes;
    await page.evaluate(() => {
        const app = document.getElementById('app');
        Object.values(window._cleanupFunctions || {}).forEach(f => { try { f(); } catch (e) { /* o SPA ignora */ } });
        window._cleanupFunctions = {};
        app.querySelectorAll('script').forEach(s => { if (!s.type || s.type === 'text/javascript') s.remove(); });
        const snapshot = app.innerHTML;
        app.innerHTML = '<p>outra tela</p>';
        app.innerHTML = snapshot;
        new Set([...app.querySelectorAll('[data-spa-init]:not(script)')].map(e => e.dataset.spaInit))
            .forEach(nome => { if (typeof window[nome] === 'function') window[nome](); });
    });

    // A tela tem de VOLTAR viva: a Clara pede a si mesma de novo ao servidor (a ilha do snapshot é velha).
    await page.waitForFunction(() => document.querySelector('[data-assistente]') && !document.querySelector('[data-assistente][data-renovando]')
        && document.querySelectorAll('.assistente__item').length > 0, null, {timeout: 5000});
    assert.equal(chamadas.parcial, 1, 'busca a tela de novo, uma vez');
    assert.equal(await page.locator('[data-assistente]').count(), 1);
    assert.equal(await page.locator('.assistente__turno').count(), 0, 'nada da conversa velha duplicado por cima');

    // Formulário vivo: envia por XHR, sem navegar a página (antes: submit nativo em GET).
    await page.locator('#assistente-mensagem').fill('segundo pedido depois de voltar');
    await page.locator('.assistente__enviar').click();
    await ocioso();
    assert.equal(chamadas.mensagem, 2, 'o pedido saiu pelo XHR');
    assert.equal(chamadas.navegacoes, navegacoes, 'a página não navegou');
    // Gaveta viva: o recolher responde ao clique.
    await page.locator('[data-gaveta-recolher]').click();
    assert.equal(await page.locator('[data-assistente]').evaluate(n => n.classList.contains('assistente--gaveta-recolhida')), true);
    await page.locator('[data-gaveta-abrir]').click();

    // Segunda chamada do init no MESMO carregamento (a carga inicial também religa por `data-spa-init`)
    // não pode buscar a tela outra vez.
    await page.evaluate(() => window.initAssistente());
    await page.waitForTimeout(300);
    assert.equal(chamadas.parcial, 1, 'init repetido na tela viva não refaz a busca');
    assert.deepEqual(erros, []);
    await page.evaluate(() => { try { localStorage.removeItem('assistente:gaveta-recolhida'); } catch (e) {} });
    console.log('Voltar à Clara pelo histórico do SPA: a tela é buscada de novo e volta viva, sem duplicar.');
} finally {
    await browser.close();
}
