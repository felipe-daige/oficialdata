import {chromium} from '/var/www/html/oficialdata/video/node_modules/playwright/index.mjs';
import {readFileSync, mkdirSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import assert from 'node:assert/strict';

// Conversa 51 (27/11/2026, Felipe): quem queria achar o CPF e mandou o CPF inteiro recebe o cartão "Conferir o
// CPF pelo nome"; o resultado diz se confere. Depois do objetivo, o roteiro oferece o KIT da intenção ao lado do
// relatório, cada um no seu painel, com preço e botão. Rede simulada; CPF sintético.
const tela = execFileSync('docker', ['exec', '-e', 'SESSION_DRIVER=array', '-e', 'CACHE_STORE=array',
    'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/assistente-gaveta.php'], {encoding: 'utf8', maxBuffer: 16 * 1024 * 1024});
const css = JSON.parse(readFileSync('/var/www/html/oficialdata/public/build/manifest.json', 'utf8'))['resources/css/app.css'].file;
const publico = fileURLToPath(new URL('../../public', import.meta.url));
const out = '/var/www/html/oficialdata/storage/app/evidencias-frontend/assistente-conferir-cpf-e-kit-20261127';
mkdirSync(out, {recursive: true});

const TOKEN = 'k'.repeat(48);
const NOME = 'NOEMIA DE ARAUJO SILVA';
const PRONTA = {tipo: 'descoberta_cpf', estado: 'pronta', nome: NOME, mascara: '***.964.921-**', cpf_informado: '111.964.921-82',
    preco: 1.98, finalidade_min: 10, confirmacao: TOKEN, observacao: 'Nada foi consultado nem cobrado ainda. A busca só sai com o seu clique em Confirmar.'};
const CONFERE = {tipo: 'descoberta_cpf', estado: 'concluida', nome: NOME, mascara: '***.964.921-**', cpf_informado: '111.964.921-82', confere: true,
    candidatos: [{documento: '11196492182', documento_formatado: '111.964.921-82', nome: NOME, nascimento: '18/11/1966', sexo: 'F'}],
    total_homonimos: 2, total_origem: 2, cobrado: 1.98,
    texto: `Confere: o CPF 111.964.921-82 é de ${NOME}, nascimento em 18/11/1966. Siga com este CPF e me diga o objetivo, para eu indicar a consulta, o kit ou o relatório mais adequado.`};
const ROTEIRO = {tipo: 'roteiro_consulta', pauta: 'processos_do_alvo', rotulo: 'Processos e ações contra alguém', tipo_pessoa: 'PF', uf: 'SP',
    texto: 'Saber se uma pessoa tem processo.', observacao: 'Nada foi consultado nem cobrado.', sem_entrega: [], nao_se_aplica: [], pendente_de_uf: [],
    perguntas: [{pergunta: 'processos_tjsp', rotulo: 'Processos no TJSP', texto: 'Tem processo no TJSP?', fontes_entregam: 1,
        fontes: [{chave: 'tjsp_esaj_primeiro_grau', nome: 'TJSP: processos de 1º grau', estado: 'disponivel', preco: 1.5, marcada: true}]}],
    kit: {rotulo: 'Kit de consultas', nome: 'Kit Contencioso', texto: 'Panorama pré-petição: certidões judiciais, ações trabalhistas, protestos e falência.',
        url: '/app/consultas?kit=contencioso', preco: 29.9, preco_bruto: 35.0, fontes: 7},
    relatorio: {rotulo: 'Relatório de pessoa ou empresa', texto: 'Identificação, certidões federais, protestos e a justiça do estado num pedido só.',
        url: '/app/relatorios', precos: [{nome: 'Essencial', preco: 49}, {nome: 'Completo', preco: 99}]}};

const comHistorico = tela.replace(' assistente--vazia ', ' ').replace('data-intro >', 'data-intro hidden>').replace('data-intro>', 'data-intro hidden>');
const pagina = historico => `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="csrf-token" content="t">
<link rel="stylesheet" href="/build/${css}"><link rel="stylesheet" href="/css/finalidade-contador.css">
<script src="/js/finalidade-contador.js"></script></head><body>${(historico.length ? comHistorico : tela).replace('data-historico>[]<', `data-historico>${JSON.stringify(historico)}<`)}</body></html>`;
const sse = (nome, dados) => `event: ${nome}\ndata: ${JSON.stringify(dados)}\n\n`;

async function abrir(browser, width, theme) {
    const page = await browser.newPage({viewport: {width, height: 900}, reducedMotion: 'reduce'});
    const erros = [], envios = [];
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
        if (path === '/app/assistente') return route.fulfill({body: pagina([]), contentType: 'text/html'});
        if (path === '/app/assistente/conversas') return route.fulfill({json: {itens: [], proxima_pagina: null}});
        if (path === '/app/assistente/mensagem') {
            envios.push(JSON.parse(req.postData() || '{}'));
            return route.fulfill({json: {conversa_id: 11, turno_id: 'turno-' + envios.length, titulo: 'cpf'}});
        }
        if (path === '/app/assistente/stream/11/turno-1') {
            return route.fulfill({contentType: 'text/event-stream', body: sse('fim', {mensagem: 'O CPF veio inteiro: a busca pelo nome confere se ele é dela.',
                resultados: [{ferramenta: 'descobrir_cpf', resultado: PRONTA}]})});
        }
        if (path === '/app/assistente/stream/11/turno-2') {
            return route.fulfill({contentType: 'text/event-stream', body: sse('fim', {mensagem: 'Qual é o objetivo?', resultados: []})});
        }
        if (path === '/app/assistente/stream/11/turno-3') {
            return route.fulfill({contentType: 'text/event-stream', body: sse('fim', {mensagem: 'Recomendo o Kit Contencioso.',
                resultados: [{ferramenta: 'roteiro_consulta', resultado: ROTEIRO}]})});
        }
        if (path === '/app/assistente/descoberta/confirmar') return route.fulfill({json: CONFERE});
        return route.fulfill({json: {}});
    });
    await page.goto('https://clara.test/app/assistente');
    return {page, erros, envios};
}

const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    for (const [width, theme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']]) {
        const {page, erros, envios} = await abrir(browser, width, theme);
        const enviar = async texto => {
            await page.locator('#assistente-mensagem').fill(texto);
            await page.locator('#assistente-mensagem').press('Enter');
        };
        // 1) CPF inteiro: o cartão é de CONFERÊNCIA, com o CPF dito à vista.
        await enviar(`Quero consultar a pessoa do CPF 111.964.921-82 (${NOME}).`);
        const cartao = page.locator('.assistente__resultado--descoberta').first();
        await cartao.waitFor();
        assert.match(await cartao.innerText(), /Conferir o CPF pelo nome/);
        assert.match(await cartao.innerText(), /CPF 111\.964\.921-82/);
        assert.match(await cartao.innerText(), /Confirmar e conferir o CPF/);
        await cartao.locator('textarea').fill('Localizar a parte para citação no processo');
        await cartao.screenshot({path: `${out}/conferir-${width}-${theme}.png`});
        await cartao.locator('[data-confirmar-descoberta]').click();
        // 2) Resultado: "CPF confere", com o seguir.
        const resultado = page.locator('.assistente__resultado--descoberta', {hasText: 'CPF confere'});
        await resultado.waitFor();
        assert.match(await page.locator('[data-conversa]').innerText(), /Confere: o CPF 111\.964\.921-82/);
        await resultado.screenshot({path: `${out}/confere-${width}-${theme}.png`});
        await resultado.locator('[data-seguir-cpf]').click();
        await page.waitForFunction(() => document.querySelectorAll('.assistente__turno').length >= 5);
        assert.match(envios[1].mensagem, /111\.964\.921-82/);
        // 3) Objetivo dito: o roteiro traz kit e relatório, cada um com preço e botão.
        await enviar('Saber se ela tem processos');
        const kit = page.locator('.assistente__oferta', {hasText: 'Kit Contencioso'});
        await kit.waitFor();
        assert.match(await kit.innerText(), /7 fontes/);
        assert.match(await kit.innerText(), /R\$\s?29,90/);
        assert.equal(await kit.locator('a', {hasText: 'Usar o kit'}).getAttribute('href'), '/app/consultas?kit=contencioso');
        const rel = page.locator('.assistente__oferta', {hasText: 'Relatório de pessoa ou empresa'});
        assert.equal(await rel.count(), 1, 'o relatório continua ao lado do kit');
        assert.equal(await rel.locator('a', {hasText: 'Pedir relatório'}).getAttribute('href'), '/app/relatorios');
        await page.locator('.assistente__ofertas').screenshot({path: `${out}/ofertas-${width}-${theme}.png`});
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'sem rolagem horizontal');
        assert.deepEqual(erros, []);
        await page.close();
    }
    console.log('ok: conferir o CPF pelo nome e oferta de kit + relatório no roteiro. 1440/390 claro/escuro. Evidências em', out);
} finally {
    await browser.close();
}
