import {chromium} from '/var/www/html/oficialdata/video/node_modules/playwright/index.mjs';
import {readFileSync, mkdirSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import assert from 'node:assert/strict';

// Busca do CPF no chat (conversa 49, 26/11/2026): "não fez a consulta nem nada". O turno pinta o cartão
// "Descobrir o CPF" com preço, finalidade e Confirmar; o clique busca, e o resultado entra na conversa como
// fala da Clara, com o CPF e o botão "Seguir com este CPF", que manda o próximo pedido.
const tela = execFileSync('docker', ['exec', '-e', 'SESSION_DRIVER=array', '-e', 'CACHE_STORE=array',
    'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/assistente-gaveta.php'], {encoding: 'utf8', maxBuffer: 16 * 1024 * 1024});
const css = JSON.parse(readFileSync('/var/www/html/oficialdata/public/build/manifest.json', 'utf8'))['resources/css/app.css'].file;
const publico = fileURLToPath(new URL('../../public', import.meta.url));
const out = '/var/www/html/oficialdata/storage/app/evidencias-frontend/assistente-descoberta-cpf-20261126';
mkdirSync(out, {recursive: true});

const TOKEN = 'k'.repeat(48);
const PRONTA = {tipo: 'descoberta_cpf', estado: 'pronta', nome: 'NOEMIA DE ARAÚJO SILVA', mascara: '***.964.921-**', preco: 1.98,
    finalidade_min: 10, confirmacao: TOKEN, observacao: 'Nada foi consultado nem cobrado ainda. A busca só sai com o seu clique em Confirmar.'};
const CONCLUIDA = {tipo: 'descoberta_cpf', estado: 'concluida', nome: 'NOEMIA DE ARAÚJO SILVA', mascara: '***.964.921-**',
    candidatos: [{documento: '12396492152', documento_formatado: '123.964.921-52', nome: 'NOEMIA DE ARAUJO SILVA', nascimento: '01/02/1970', sexo: 'F'}],
    total_homonimos: 2, total_origem: 2, cobrado: 1.98,
    texto: 'O CPF que bate com ***.964.921-** é 123.964.921-52 (NOEMIA DE ARAUJO SILVA, nascimento em 01/02/1970). Posso seguir com as consultas deste CPF.'};
// Com histórico, o servidor tira `assistente--vazia` e esconde a intro (o estado vazio esconde o log).
const comHistorico = tela.replace(' assistente--vazia ', ' ').replace('data-intro >', 'data-intro hidden>').replace('data-intro>', 'data-intro hidden>');
const pagina = historico => `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="csrf-token" content="t">
<link rel="stylesheet" href="/build/${css}"><link rel="stylesheet" href="/css/finalidade-contador.css">
<script src="/js/finalidade-contador.js"></script></head><body>${(historico.length ? comHistorico : tela).replace('data-historico>[]<', `data-historico>${JSON.stringify(historico)}<`)}</body></html>`;
const sse = (nome, dados) => `event: ${nome}\ndata: ${JSON.stringify(dados)}\n\n`;

async function abrir(browser, width, theme, historico) {
    const page = await browser.newPage({viewport: {width, height: 900}, reducedMotion: 'reduce'});
    const erros = [], envios = [], confirmacoes = [];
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
        if (path === '/app/assistente') return route.fulfill({body: pagina(historico), contentType: 'text/html'});
        if (path === '/app/assistente/conversas') return route.fulfill({json: {itens: [], proxima_pagina: null}});
        if (path === '/app/assistente/mensagem') {
            envios.push(JSON.parse(req.postData() || '{}'));
            return route.fulfill({json: {conversa_id: 11, turno_id: 'turno-' + envios.length, titulo: 'cpf'}});
        }
        if (path === '/app/assistente/stream/11/turno-1') {
            return route.fulfill({contentType: 'text/event-stream', body: sse('fim', {mensagem: 'Confira o cartão, escreva a finalidade e confirme.',
                resultados: [{ferramenta: 'descobrir_cpf', resultado: PRONTA}]})});
        }
        if (path.startsWith('/app/assistente/stream/')) return; // turnos seguintes não interessam aqui
        if (path === '/app/assistente/descoberta/confirmar') {
            confirmacoes.push(JSON.parse(req.postData() || '{}'));
            return route.fulfill({json: CONCLUIDA});
        }
        return route.fulfill({json: {}});
    });
    await page.goto('https://clara.test/app/assistente');
    return {page, erros, envios, confirmacoes};
}

const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    for (const [width, theme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']]) {
        // 1) Turno vivo: cartão pronto, finalidade libera o botão, o clique busca e o resultado vira fala da Clara.
        {
            const {page, erros, envios, confirmacoes} = await abrir(browser, width, theme, []);
            await page.locator('#assistente-mensagem').fill('NOEMIA DE ARAÚJO SILVA, inscrita no CPF sob o nº ***.964.921-**');
            await page.locator('#assistente-mensagem').press('Enter');
            const cartao = page.locator('.assistente__resultado--descoberta').first();
            await cartao.waitFor();
            assert.match(await cartao.innerText(), /Descobrir o CPF/);
            assert.match(await cartao.innerText(), /\*\*\*\.964\.921-\*\*/);
            assert.match(await cartao.innerText(), /R\$\s?1,98/);
            const botao = cartao.locator('[data-confirmar-descoberta]');
            assert.equal(await botao.isDisabled(), true, 'sem finalidade, o botão espera');
            // Contador global do mínimo da finalidade (26/11/2026): aparece embaixo e acompanha a digitação.
            await cartao.locator('textarea').fill('curta');
            assert.equal(await cartao.locator('[data-contador-finalidade]').innerText(), '5/10 caracteres · faltam 5');
            await cartao.locator('textarea').fill('Localizar a parte para citação no processo');
            assert.equal(await cartao.locator('[data-contador-finalidade]').innerText(), '42/10 caracteres · mínimo atingido');
            assert.equal(await botao.isDisabled(), false, 'com finalidade, o botão libera');
            await cartao.screenshot({path: `${out}/pronta-${width}-${theme}.png`});
            await botao.click();
            await page.locator('.assistente__resultado--descoberta', {hasText: '123.964.921-52'}).waitFor();
            assert.equal(confirmacoes.length, 1);
            assert.deepEqual(confirmacoes[0], {confirmacao: TOKEN, finalidade: 'Localizar a parte para citação no processo', conversa_id: 11});
            assert.equal(await botao.count(), 0, 'o botão sai depois do clique');
            assert.match(await page.locator('[data-conversa]').innerText(), /O CPF que bate com/);
            const resultado = page.locator('.assistente__resultado--descoberta', {hasText: '123.964.921-52'});
            await resultado.screenshot({path: `${out}/concluida-${width}-${theme}.png`});
            // 2) "Seguir com este CPF" manda o próximo pedido, com o CPF.
            await resultado.locator('[data-seguir-cpf]').click();
            await page.waitForFunction(() => document.querySelectorAll('.assistente__turno').length >= 5);
            assert.equal(envios.length, 2, 'o segundo pedido saiu');
            assert.match(envios[1].mensagem, /123\.964\.921-52/);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'sem rolagem horizontal');
            assert.deepEqual(erros, []);
            await page.close();
        }
        // 3) Histórico reaberto: o cartão pronto não tem mais botão; o resultado continua com o CPF.
        {
            const historico = [
                {id: 1, papel: 'usuario', texto: 'NOEMIA DE ARAÚJO SILVA, ***.964.921-**', resultados: []},
                {id: 2, papel: 'assistente', texto: 'Confira e confirme.', resultados: [{ferramenta: 'descobrir_cpf', resultado: Object.assign({}, PRONTA, {confirmacao: undefined})}]},
                {id: 3, papel: 'assistente', texto: CONCLUIDA.texto, resultados: [{ferramenta: 'descobrir_cpf', resultado: CONCLUIDA}]},
            ];
            const {page, erros, confirmacoes} = await abrir(browser, width, theme, historico);
            await page.locator('.assistente__resultado--descoberta', {hasText: '123.964.921-52'}).waitFor();
            assert.equal(await page.locator('[data-confirmar-descoberta]').count(), 0, 'reaberto, sem botão de confirmar');
            assert.equal(await page.locator('[data-seguir-cpf]').count(), 1);
            assert.equal(confirmacoes.length, 0);
            assert.deepEqual(erros, []);
            await page.close();
        }
    }
    console.log('ok: busca do CPF no chat, do cartão ao resultado e ao próximo pedido; histórico reaberto. 1440/390 claro/escuro. Evidências em', out);
} finally {
    await browser.close();
}
