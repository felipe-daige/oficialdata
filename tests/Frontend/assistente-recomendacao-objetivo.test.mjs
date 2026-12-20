import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {readFileSync, mkdirSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';

// Conversa 37 (20/11/2026): o grupo do catálogo recomendava veículo por PLACA sem placa nenhuma na
// conversa e repetia "não cobrado" duas vezes no mesmo cartão. Agora a fonte que parte de um dado não
// citado sai da lista e uma linha de rodapé diz que ela existe; o cartão com cesta fica com um aviso só.
// Rede simulada. `JS_DIR` troca a pasta do JS (para ver o teste falhar contra a versão anterior).
const tela = execFileSync('docker', ['exec', '-e', 'SESSION_DRIVER=array', '-e', 'CACHE_STORE=array',
    'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/assistente-gaveta.php'], {encoding: 'utf8', maxBuffer: 16 * 1024 * 1024});
const css = JSON.parse(readFileSync('/var/www/html/oficialdata/public/build/manifest.json', 'utf8'))['resources/css/app.css'].file;
const html = `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="csrf-token" content="t">
<link rel="stylesheet" href="/build/${css}"></head><body>${tela}</body></html>`;
const publico = '/var/www/html/oficialdata/public';
const pastaJs = process.env.JS_DIR || publico + '/js';
const out = '/var/www/html/oficialdata/storage/app/evidencias-frontend/assistente-recomendacao-objetivo-20261120';
mkdirSync(out, {recursive: true});

const NAO_COBRADO = 'Nada foi consultado nem cobrado.';
const catalogo = {tipo: 'catalogo_fontes', tipo_pessoa: 'PF', grupo: 'patrimonio', label: 'Patrimônio e ativos', fontes_no_grupo: 2,
    por_identificador: [{campo: 'placa', rotulo: 'placa', fontes: 1}], observacao: NAO_COBRADO, fontes: [
        {chave: 'bcb_valores_receber', nome: 'Banco Central — Valores a Receber', estado: 'disponivel', preco: 2.99, requisitos_pf: ['birthdate']},
        {chave: 'participacao_societaria', nome: 'Participação societária (Receita Federal, base nacional)', estado: 'disponivel', preco: 0},
    ]};
const roteiros = {tipo: 'roteiro_consulta', tipo_pessoa: 'PF', observacao: NAO_COBRADO, ja_consultado: ['CNDT (débitos trabalhistas)'], pautas: [
    {chave: 'vendedor_imovel', rotulo: 'Vendedor de imóvel', texto: 'Certidões do vendedor antes da escritura.', usa_o_ja_consultado: true},
    {chave: 'imovel_rural', rotulo: 'Imóvel rural', texto: 'CAR, CCIR e passivo ambiental.'},
]};
const fim = (mensagem, resultados) => `event: fim\ndata: ${JSON.stringify({mensagem, resultados})}\n\n`;

const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    for (const [width, theme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']]) {
        const page = await browser.newPage({viewport: {width, height: 1100}, reducedMotion: 'reduce'});
        const erros = [];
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
                const arquivo = path.startsWith('/js/') ? pastaJs + path.slice(3) : publico + path;
                try {
                    return route.fulfill({body: readFileSync(arquivo), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : 'application/octet-stream'});
                } catch { return route.fulfill({status: 404, body: ''}); }
            }
            if (path === '/app/assistente') return route.fulfill({body: html, contentType: 'text/html'});
            if (path === '/app/assistente/conversas') return route.fulfill({json: {itens: [], proxima_pagina: null}});
            if (path === '/app/assistente/mensagem') {
                const texto = JSON.parse(req.postData()).mensagem;
                return route.fulfill({json: {conversa_id: 11, turno_id: texto === 'primeiro' ? 'a' : 'b', titulo: 'primeiro'}});
            }
            if (path === '/app/assistente/stream/11/a') return route.fulfill({body: fim('A CNDT costuma entrar em venda de imóvel. Qual é o caso?', [{ferramenta: 'roteiro_consulta', resultado: roteiros}]), contentType: 'text/event-stream'});
            if (path === '/app/assistente/stream/11/b') return route.fulfill({body: fim('Abri o grupo de patrimônio.', [{ferramenta: 'catalogo_fontes', resultado: catalogo}]), contentType: 'text/event-stream'});
            return route.fulfill({json: {}});
        });
        await page.goto('https://clara.test/app/assistente');
        const ocioso = () => page.waitForFunction(() => !document.querySelector('[data-assistente]').classList.contains('assistente--ocupado'));
        for (const texto of ['primeiro', 'segundo']) {
            await page.locator('#assistente-mensagem').fill(texto);
            await page.locator('.assistente__enviar').click();
            await ocioso();
        }
        const cartao = page.locator('[data-conversa] .assistente__resultado--fontes').filter({hasText: 'Patrimônio e ativos'}).first();
        await cartao.waitFor();
        const texto = await cartao.innerText();
        assert.ok(texto.includes('Tem placa? 1 consulta parte desse dado: informe-o na conversa.'), 'rodapé avisa da fonte que parte da placa');
        assert.ok(!texto.includes('Proprietário do veículo'), 'a fonte por placa não aparece na lista');
        assert.ok(!texto.includes(NAO_COBRADO), 'cartão com cesta não repete o aviso de não cobrado');
        assert.equal((texto.match(/O clique não cobra/g) || []).length, 1, 'um aviso só, o da cesta');

        // A lista de roteiros (sem cesta) mantém o aviso de que nada foi consultado.
        const menu = page.locator('[data-conversa] .assistente__resultado--fontes').filter({hasText: 'Qual destes casos é o seu?'}).first();
        assert.ok((await menu.innerText()).includes(NAO_COBRADO), 'menu de roteiros segue dizendo que nada foi cobrado');

        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'sem rolagem horizontal');
        assert.deepEqual(erros, []);
        await cartao.scrollIntoViewIfNeeded();
        await page.screenshot({path: `${out}/${width}-${theme}.png`});
        await page.close();
    }
    console.log('Recomendação: fonte por placa não citada vira linha de rodapé e o cartão com cesta tem um aviso só.');
} finally {
    await browser.close();
}
