import {chromium} from '/var/www/html/oficialdata/video/node_modules/playwright/index.mjs';
import {readFileSync, mkdirSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import assert from 'node:assert/strict';

// Pedido da home (Felipe, 26/11/2026): o campo do dashboard levava à ÚLTIMA conversa, com o texto parado na
// caixa. Agora o servidor abre conversa nova e marca a tela com `data-enviar-ao-abrir`; a tela envia o pedido
// sozinha, UMA vez, para a conversa da própria tela. Sem a marca (recarga, voltar do SPA), nada é enviado.
const tela = execFileSync('docker', ['exec', '-e', 'SESSION_DRIVER=array', '-e', 'CACHE_STORE=array',
    'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/assistente-gaveta.php'], {encoding: 'utf8', maxBuffer: 16 * 1024 * 1024});
const css = JSON.parse(readFileSync('/var/www/html/oficialdata/public/build/manifest.json', 'utf8'))['resources/css/app.css'].file;
const PEDIDO = 'quero encontrar o cpf de uma pessoa, só tenho uma parte';
// A fixture é a conversa 11 vazia, como a home a deixa. A marca e o texto são o que o `index` põe com o flash.
const daHome = tela.replace('data-assistente ', 'data-assistente data-enviar-ao-abrir ')
    .replace('placeholder="Pergunte à Clara…"></textarea>', `placeholder="Pergunte à Clara…">${PEDIDO}</textarea>`);
assert.notEqual(daHome, tela, 'a fixture recebeu a marca de envio');
const pagina = corpo => `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="csrf-token" content="t">
<link rel="stylesheet" href="/build/${css}"></head><body>${corpo}</body></html>`;
// O JS testado é o DESTA árvore (worktree ou produção); o build do CSS mora só na produção.
const publico = fileURLToPath(new URL('../../public', import.meta.url));
const out = '/var/www/html/oficialdata/storage/app/evidencias-frontend/assistente-envio-da-home-20261126';
mkdirSync(out, {recursive: true});

async function abrir(browser, width, theme, corpo) {
    const page = await browser.newPage({viewport: {width, height: 900}, reducedMotion: 'reduce'});
    const erros = [];
    const envios = [];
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
            const raiz = path.startsWith('/build/') ? '/var/www/html/oficialdata/public' : publico;
            try {
                return route.fulfill({body: readFileSync(raiz + path), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : 'application/octet-stream'});
            } catch { return route.fulfill({status: 404, body: ''}); }
        }
        if (path === '/app/assistente') return route.fulfill({body: pagina(corpo), contentType: 'text/html'});
        if (path === '/app/assistente/conversas') return route.fulfill({json: {itens: [], proxima_pagina: null}});
        if (path === '/app/assistente/mensagem') {
            envios.push(JSON.parse(req.postData() || '{}'));
            return route.fulfill({json: {conversa_id: 11, turno_id: 'turno-1', titulo: 'quero encontrar o cpf de uma pessoa'}});
        }
        // O turno em si não interessa aqui: o stream fica sem resposta e a bolha segue "pensando".
        if (path.startsWith('/app/assistente/stream/')) return;
        return route.fulfill({json: {}});
    });
    await page.goto('https://clara.test/app/assistente');
    return {page, erros, envios};
}

const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    for (const [width, theme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']]) {
        // 1) Vindo da home: envia sozinha, uma vez, para a conversa da tela, e a marca sai do DOM.
        {
            const {page, erros, envios} = await abrir(browser, width, theme, daHome);
            await page.waitForFunction(() => document.querySelector('.assistente__turno'));
            await page.waitForTimeout(600);
            assert.equal(envios.length, 1, 'um envio só');
            assert.deepEqual(envios[0], {mensagem: PEDIDO, conversa_id: 11});
            assert.equal(await page.locator('[data-enviar-ao-abrir]').count(), 0, 'a marca sai depois do envio');
            assert.equal(await page.locator('#assistente-mensagem').inputValue(), '', 'a caixa esvazia');
            assert.match(await page.locator('[data-conversa]').innerText(), /só tenho uma parte/);
            // Religar a tela (SPA chama o init de novo) não reenvia.
            await page.evaluate(() => window.initAssistente());
            await page.waitForTimeout(400);
            assert.equal(envios.length, 1, 'religar não reenvia');
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'sem rolagem horizontal');
            await page.screenshot({path: `${out}/enviado-${width}-${theme}.png`});
            assert.deepEqual(erros, []);
            await page.close();
        }
        // 2) Sem a marca (recarga, conversa aberta pela gaveta): texto na caixa não sai sozinho.
        {
            const semMarca = daHome.replace('data-enviar-ao-abrir ', '');
            const {page, erros, envios} = await abrir(browser, width, theme, semMarca);
            await page.waitForTimeout(800);
            assert.equal(envios.length, 0, 'sem a marca, nada é enviado');
            assert.equal(await page.locator('#assistente-mensagem').inputValue(), PEDIDO);
            assert.deepEqual(erros, []);
            await page.close();
        }
    }
    console.log('ok: pedido da home enviado uma vez na conversa nova; sem a marca, nada sai. 1440/390 claro/escuro. Evidências em', out);
} finally {
    await browser.close();
}
