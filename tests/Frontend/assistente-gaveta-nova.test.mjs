import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {readFileSync, mkdirSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';

// A conversa nova entra na gaveta assim que o pedido é aceito (20/11/2026): antes, ela só aparecia
// depois de recarregar a página, e a conversa antiga continuava marcada como a aberta. Rede simulada.
const tela = execFileSync('docker', ['exec', '-e', 'SESSION_DRIVER=array', '-e', 'CACHE_STORE=array',
    'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/assistente-gaveta.php'], {encoding: 'utf8', maxBuffer: 16 * 1024 * 1024});
// CSS compilado de verdade (manifest do Vite): sem ele o modal oculto aparece e o tema escuro não pega.
const css = JSON.parse(readFileSync('/var/www/html/oficialdata/public/build/manifest.json', 'utf8'))['resources/css/app.css'].file;
const html = `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="csrf-token" content="t">
<link rel="stylesheet" href="/build/${css}"></head><body>${tela}</body></html>`;
const publico = '/var/www/html/oficialdata/public';
const out = '/var/www/html/oficialdata/storage/app/evidencias-frontend/assistente-gaveta-nova-20261120';
mkdirSync(out, {recursive: true});
const ontem = new Date(Date.now() - 86400000).toISOString();

async function abrir(browser, width, theme) {
    const page = await browser.newPage({viewport: {width, height: 900}, reducedMotion: 'reduce'});
    const erros = [];
    const listas = [];
    const turnos = {};
    let proximo = 77;
    const nomes = {};
    page.on('pageerror', e => erros.push(e.message));
    // Sem o layout, ninguém lê o tema salvo: o teste aplica direto (o script de init roda antes do <html> existir).
    await page.addInitScript(t => {
        const aplicar = () => { if (document.documentElement) document.documentElement.dataset.theme = t; };
        aplicar();
        document.addEventListener('DOMContentLoaded', aplicar);
    }, theme);
    await page.route('**/*', async route => {
        const req = route.request();
        const url = new URL(req.url());
        const path = url.pathname;
        if (/^\/(build|js|css|images|binary_files)\//.test(path)) {
            try {
                return route.fulfill({body: readFileSync(publico + path), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : 'application/octet-stream'});
            } catch { return route.fulfill({status: 404, body: ''}); }
        }
        if (path === '/app/assistente') return route.fulfill({body: html, contentType: 'text/html'});
        if (path === '/app/assistente/conversas') {
            listas.push(path);
            return route.fulfill({json: {itens: [{id: 10, titulo: 'Conversa antiga', atualizada_em: ontem, corrente: true}], proxima_pagina: null}});
        }
        if (path === '/app/assistente/mensagem' && req.method() === 'POST') {
            const corpo = JSON.parse(req.postData() || '{}');
            const id = corpo.conversa_id || proximo++;
            // Como `nomearSeNecessario`: o primeiro pedido dá o nome, os seguintes não mudam.
            nomes[id] ??= corpo.mensagem;
            return route.fulfill({json: {conversa_id: id, turno_id: 'turno-' + id, titulo: nomes[id]}});
        }
        if (path === '/app/assistente/reiniciar') return route.fulfill({json: {}});
        if (path.startsWith('/app/assistente/stream/')) {
            // O turno só termina quando o teste manda: a gaveta tem de mudar ANTES da resposta chegar.
            const id = path.split('/')[4];
            await new Promise(r => { turnos[id] = r; });
            return route.fulfill({body: 'event: fim\ndata: {"mensagem":"Pronto.","resultados":[]}\n\n', contentType: 'text/event-stream'});
        }
        return route.fulfill({json: {}});
    });
    await page.goto('https://clara.test/app/assistente');
    return {page, erros, listas, turnos};
}

const itens = page => page.locator('.assistente__item').evaluateAll(ns => ns.map(n => ({
    id: Number(n.dataset.id),
    ativo: n.classList.contains('assistente__item--ativo'),
    atual: n.querySelector('.assistente__item-link')?.getAttribute('aria-current'),
    titulo: n.querySelector('.assistente__item-link')?.textContent,
    grupo: (() => { let p = n.previousElementSibling; while (p && !p.dataset.grupo) p = p.previousElementSibling; return p?.dataset.grupo; })(),
})));

async function enviar(page, texto) {
    await page.locator('#assistente-mensagem').fill(texto);
    await page.locator('.assistente__enviar').click();
}

const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    for (const theme of ['light', 'dark']) {
        // Desktop: a gaveta é faixa fixa e já carregou a lista.
        const {page, erros, listas, turnos} = await abrir(browser, 1440, theme);
        await page.locator('.assistente__item[data-id="10"]').waitFor();
        assert.deepEqual((await itens(page)).map(i => [i.id, i.ativo]), [[10, false]], 'a aberta (11) ainda não tem nome');

        await enviar(page, 'Quero consultar a CNDT do Felipe Daige');
        await page.locator('.assistente__item[data-id="11"]').waitFor({timeout: 3000});
        let agora = await itens(page);
        assert.deepEqual(agora.map(i => i.id), [11, 10], 'conversa nova no topo, antes da resposta chegar');
        assert.equal(agora[0].ativo, true);
        assert.equal(agora[0].atual, 'page');
        assert.equal(agora[0].titulo, 'Quero consultar a CNDT do Felipe Daige');
        assert.equal(agora[0].grupo, 'Hoje');
        assert.equal(agora[1].ativo, false);
        assert.equal(agora[1].atual, null);
        assert.equal(listas.length, 1, 'a gaveta não busca a lista de novo');
        await page.screenshot({path: `${out}/desktop-${theme}.png`});

        // Segunda mensagem na MESMA conversa: não duplica, continua no topo.
        turnos['11']();
        await page.waitForFunction(() => !document.querySelector('[data-assistente]').classList.contains('assistente--ocupado'));
        await enviar(page, 'E a CND federal?');
        await page.waitForTimeout(300);
        assert.deepEqual((await itens(page)).map(i => [i.id, i.titulo]), [[11, 'Quero consultar a CNDT do Felipe Daige'], [10, 'Conversa antiga']]);
        turnos['11']();
        await page.waitForFunction(() => !document.querySelector('[data-assistente]').classList.contains('assistente--ocupado'));

        // Nova conversa: nenhuma fica marcada; o primeiro pedido dela entra no topo, sob o MESMO "Hoje".
        await page.locator('[data-reiniciar]').click();
        await page.waitForFunction(() => document.querySelector('[data-titulo-atual]').textContent === 'Nova conversa');
        assert.equal((await itens(page)).some(i => i.ativo), false);
        await enviar(page, 'Outro assunto');
        await page.locator('.assistente__item[data-id="77"]').waitFor({timeout: 3000});
        agora = await itens(page);
        assert.deepEqual(agora.map(i => [i.id, i.ativo]), [[77, true], [11, false], [10, false]]);
        assert.equal(await page.locator('[data-grupo="Hoje"]').count(), 1);
        assert.deepEqual(erros, []);
        await page.close();
    }

    // Celular com a gaveta nunca aberta: nada é pintado às cegas (uma linha só esconderia o resto da
    // lista); ao abrir, a gaveta busca a lista do servidor, que já traz a conversa nomeada no POST.
    const {page, erros, listas} = await abrir(browser, 390, 'light');
    await page.locator('#assistente-mensagem').waitFor();
    await enviar(page, 'Pedido no celular');
    await page.waitForTimeout(300);
    assert.equal(await page.locator('.assistente__item').count(), 0);
    assert.equal(listas.length, 0);
    await page.locator('[data-gaveta-abrir]').click();
    await page.locator('.assistente__item').first().waitFor();
    assert.equal(listas.length, 1);
    assert.deepEqual(erros, []);
    await page.screenshot({path: `${out}/celular-light.png`});
    await page.close();
    console.log('Conversa nova aparece no topo da gaveta e marcada como aberta assim que o pedido é aceito.');
} finally {
    await browser.close();
}
