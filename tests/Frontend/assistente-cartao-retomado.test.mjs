import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {readFileSync, mkdirSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';

// Cartão de consulta REPINTADO (20/11/2026): o histórico salvo não guarda o token de confirmação, então
// recarregar a página, abrir a conversa pela gaveta ou voltar no navegador repintava o cartão sem botão
// ("Este pedido não foi confirmado"), mesmo com o pedido vivo. Agora a situação do pedido devolve o token
// enquanto ele vale, e o cartão volta com o botão; expirado, ganha o caminho da tela de Consultas.
const tela = execFileSync('docker', ['exec', '-e', 'SESSION_DRIVER=array', '-e', 'CACHE_STORE=array',
    'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/assistente-gaveta.php'], {encoding: 'utf8', maxBuffer: 16 * 1024 * 1024});
const css = JSON.parse(readFileSync('/var/www/html/oficialdata/public/build/manifest.json', 'utf8'))['resources/css/app.css'].file;
// A fixture é a conversa VAZIA; com histórico o servidor tira `assistente--vazia` e esconde a intro.
const comHistorico = tela.replace(' assistente--vazia ', ' ').replace('data-intro >', 'data-intro hidden>').replace('data-intro>', 'data-intro hidden>');
const pagina = historico => `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="csrf-token" content="t">
<link rel="stylesheet" href="/build/${css}"></head><body>${comHistorico.replace('data-historico>[]<', `data-historico>${JSON.stringify(historico)}<`)}</body></html>`;
const publico = '/var/www/html/oficialdata/public';
const out = '/var/www/html/oficialdata/storage/app/evidencias-frontend/assistente-cartao-retomado-20261120';
mkdirSync(out, {recursive: true});

const TOKEN = 'k'.repeat(48);
const cartao = pedido => ({tipo: 'cesta_consulta', estado: 'pronta', pedido, faixa: 2, exige_finalidade: false, finalidade_min: 10,
    alvo: {nome: 'MARIA DE TESTE', documento: '123.456.789-09', tipo: 'cliente', tipo_pessoa: 'PF', novo: false},
    fontes: [{chave: 'cndt', nome: 'CNDT (débitos trabalhistas)'}], fora: [], dados: [], url_tela: '/app/consultas?fonte=cndt&alvo=cliente:512'});
const historico = pedido => [
    {id: 1, papel: 'usuario', texto: 'Quero consultar a CNDT da Maria', resultados: []},
    {id: 2, papel: 'assistente', texto: 'Confira o cartão e clique em Confirmar.', resultados: [{ferramenta: 'preparar_consulta', resultado: cartao(pedido)}]},
];

async function abrir(browser, width, theme, pedido) {
    const page = await browser.newPage({viewport: {width, height: 900}, reducedMotion: 'reduce'});
    const erros = [];
    const cotacoes = [];
    const confirmacoes = [];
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
        if (path === '/app/assistente') return route.fulfill({body: pagina(historico(pedido)), contentType: 'text/html'});
        if (path === '/app/assistente/conversas') return route.fulfill({json: {itens: [], proxima_pagina: null}});
        // `vivo`: pedido ainda sem clique, na conversa aberta (11). `expirado`: nada a retomar.
        if (path === '/app/assistente/consulta/pedido/vivo') return route.fulfill({json: {lote_id: null, confirmacao: TOKEN, conversa_id: 11}});
        if (path === '/app/assistente/consulta/pedido/outra') return route.fulfill({json: {lote_id: null, confirmacao: TOKEN, conversa_id: 99}});
        if (path.startsWith('/app/assistente/consulta/pedido/')) return route.fulfill({json: {lote_id: null}});
        if (path === '/app/assistente/consulta/cotar') {
            cotacoes.push(JSON.parse(req.postData() || '{}'));
            return route.fulfill({json: {saldo_suficiente: true, custo_total_reais: 0, na_cota: 1, saldo_disponivel_reais: 303.66, fontes: []}});
        }
        if (path === '/app/assistente/consulta/confirmar') {
            confirmacoes.push(JSON.parse(req.postData() || '{}'));
            return route.fulfill({json: {lote_id: 812, url: '/app/consulta/lote/812', pedido, valor_cobrado_reais: 0, novo_saldo_reais: 303.66}});
        }
        return route.fulfill({json: {lote_id: 812, status: 'processando', em_andamento: true, fontes: []}});
    });
    await page.goto('https://clara.test/app/assistente');
    return {page, erros, cotacoes, confirmacoes};
}

const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    for (const [width, theme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']]) {
        // 1) Pedido vivo: o cartão repintado volta com preço e botão, e o clique usa o token retomado.
        {
            const {page, erros, cotacoes, confirmacoes} = await abrir(browser, width, theme, 'vivo');
            const card = page.locator('.assistente__resultado--cesta');
            await page.waitForFunction(() => document.querySelector('[data-confirmar-consulta]') && !document.querySelector('[data-confirmar-consulta]').disabled);
            assert.equal(await card.locator('text=não foi confirmado').count(), 0, 'pedido vivo não diz que não foi confirmado');
            assert.equal(cotacoes.length, 1, 'cota com o token retomado');
            assert.equal(cotacoes[0].confirmacao, TOKEN);
            assert.match(await card.locator('.assistente__cesta-preco').innerText(), /na cota/);
            const tela = card.locator('a.assistente__cesta-tela');
            assert.equal(await tela.getAttribute('href'), '/app/consultas?fonte=cndt&alvo=cliente:512');
            await card.screenshot({path: `${out}/vivo-${width}-${theme}.png`});
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'sem rolagem horizontal');
            await page.locator('[data-confirmar-consulta]').click();
            await page.waitForFunction(() => !document.querySelector('[data-confirmar-consulta]'));
            assert.equal(confirmacoes.length, 1);
            assert.equal(confirmacoes[0].confirmacao, TOKEN);
            assert.equal(confirmacoes[0].conversa_id, 11);
            assert.deepEqual(erros, []);
            await page.close();
        }
        // 2) Pedido expirado (ou de outra conversa): sem botão, mas com o caminho da tela de Consultas.
        for (const pedido of ['expirado', 'outra']) {
            const {page, erros, cotacoes} = await abrir(browser, width, theme, pedido);
            const card = page.locator('.assistente__resultado--cesta');
            const nota = card.locator('.assistente__nota', {hasText: 'expirou'});
            await nota.waitFor();
            assert.equal(await card.locator('[data-confirmar-consulta]').count(), 0, 'sem token não há botão de confirmar');
            assert.equal(cotacoes.length, 0, 'nada é cotado sem token');
            const link = card.locator('a', {hasText: 'Abrir na tela de Consultas'});
            assert.equal(await link.getAttribute('href'), '/app/consultas?fonte=cndt&alvo=cliente:512');
            if (pedido === 'expirado') await card.screenshot({path: `${out}/expirado-${width}-${theme}.png`});
            assert.deepEqual(erros, []);
            await page.close();
        }
    }
    console.log('ok — cartão retomado e cartão expirado, 1440/390 claro/escuro. Evidências em', out);
} finally {
    await browser.close();
}
