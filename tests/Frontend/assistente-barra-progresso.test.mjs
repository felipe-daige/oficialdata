import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {readFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';

// Barra da linha do tempo da consulta no chat (20/11/2026). Reclamação do Felipe: "começa meio que
// andando e depois zera". O servidor SEMPRE manda `iniciado_em` (cai em `updated_at` do lote antes do
// job), então a faixa indeterminada (30% deslizando) acabava na 1ª busca e a barra caía para 4%, parada
// até a fonte responder — numa consulta de 1 fonte (o caso típico da Clara), 4% do clique ao fim.
// Regra: enquanto nenhuma fonte concluiu, a barra é indeterminada; nunca recua para o "vazio".
const tela = execFileSync('docker', ['exec', '-e', 'SESSION_DRIVER=array', '-e', 'CACHE_STORE=array',
    'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/assistente-gaveta.php'], {encoding: 'utf8', maxBuffer: 16 * 1024 * 1024});
const css = JSON.parse(readFileSync('/var/www/html/oficialdata/public/build/manifest.json', 'utf8'))['resources/css/app.css'].file;
const pagina = `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="csrf-token" content="t">
<link rel="stylesheet" href="/build/${css}"></head><body>${tela}</body></html>`;
const publico = '/var/www/html/oficialdata/public';

const SERVIDOR = Date.parse('2026-11-20T22:47:49Z');
const iso = ms => new Date(ms).toISOString();
const base = {lote_id: 1153, status: 'processando', em_andamento: true, url: '/app/consulta/lote/1153',
    iniciado_em: iso(SERVIDOR), encerrado_em: null, alvo: {nome: 'EMPRESA TESTE', documento: '63.112.970/0001-07'}};
const cndt = (estado, extra = {}) => ({chave: 'cndt', nome: 'CNDT', estado, label: '', em: null, aviso: '', leitura: null, selo: null, pdf_url: null, ...extra});
// Sequência real do lote #1153: fila → consultando → respondeu (16 s).
const respostas = [
    {...base, agora: iso(SERVIDOR + 1000), fontes: [cndt('espera')]},
    {...base, agora: iso(SERVIDOR + 5000), fontes: [cndt('processando')]},
    {...base, status: 'finalizado', em_andamento: false, encerrado_em: iso(SERVIDOR + 16000), agora: iso(SERVIDOR + 17000),
        fontes: [cndt('recebida', {em: iso(SERVIDOR + 16000), leitura: 'NEGATIVA', selo: {label: 'Regular', hex: '#047857'}})]},
];

const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    for (const reducedMotion of ['no-preference', 'reduce']) {
        const page = await browser.newPage({viewport: {width: 1440, height: 900}, reducedMotion});
        const erros = [];
        let buscas = 0;
        page.on('pageerror', e => erros.push(e.message));
        await page.route('**/*', route => {
            const path = new URL(route.request().url()).pathname;
            if (/^\/(build|js|css|images|binary_files)\//.test(path)) {
                try {
                    return route.fulfill({body: readFileSync(publico + path), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : 'application/octet-stream'});
                } catch { return route.fulfill({status: 404, body: ''}); }
            }
            if (path === '/app/assistente') return route.fulfill({body: pagina, contentType: 'text/html'});
            if (path === '/app/assistente/conversas') return route.fulfill({json: {itens: [], proxima_pagina: null}});
            if (path === '/app/assistente/mensagem') return route.fulfill({json: {conversa_id: 11, turno_id: 't', titulo: 'CNDT'}});
            if (path === '/app/assistente/stream/11/t') {
                const corpo = {mensagem: 'Pedido pronto.', resultados: [{ferramenta: 'preparar_consulta', resultado: {tipo: 'cesta_consulta', estado: 'pronta', pedido: 'p1',
                    confirmacao: 'tok', alvo: {nome: 'EMPRESA TESTE', documento: '63.112.970/0001-07', tipo: 'cliente'}, fontes: [{chave: 'cndt', nome: 'CNDT'}], url_tela: '/app/consultas?fonte=cndt'}}]};
                return route.fulfill({body: `event: fim\ndata: ${JSON.stringify(corpo)}\n\n`, contentType: 'text/event-stream'});
            }
            if (path === '/app/assistente/consulta/cotar') return route.fulfill({json: {saldo_suficiente: true, custo_total_reais: 0, na_cota: 1, saldo_disponivel_reais: 10, fontes: []}});
            if (path === '/app/assistente/consulta/confirmar') return route.fulfill({json: {lote_id: 1153, url: '/app/consulta/lote/1153', pedido: 'p1', valor_cobrado_reais: 0, novo_saldo_reais: 10}});
            if (path.startsWith('/app/assistente/consulta/pedido/')) return route.fulfill({json: respostas[Math.min(buscas++, respostas.length - 1)]});
            return route.fulfill({json: {}});
        });
        await page.goto('https://clara.test/app/assistente');
        await page.locator('#assistente-mensagem').fill('CNDT da empresa');
        await page.locator('.assistente__enviar').click();
        await page.waitForFunction(() => document.querySelector('[data-confirmar-consulta]') && !document.querySelector('[data-confirmar-consulta]').disabled);
        await page.clock.install();
        await page.clock.pauseAt(Date.now() + 1000);
        await page.locator('[data-confirmar-consulta]').click();

        const cartao = page.locator('.assistente__resultado--cesta');
        const tempo = cartao.locator('.assistente__tempo');
        // Largura PINTADA da barra (a regra indeterminada vence o `style.width` com !important), com a
        // transição de largura (.4 s, relógio real) terminada: medir no meio dela esconderia o recuo.
        const pintada = () => cartao.locator('.assistente__tempo-barra span').evaluate(n => {
            n.getAnimations().filter(a => a instanceof CSSTransition).forEach(a => a.finish());
            return n.getBoundingClientRect().width / n.parentElement.getBoundingClientRect().width;
        });
        const indeterminada = () => tempo.evaluate(n => n.classList.contains('assistente__tempo--indeterminada'));

        await page.waitForFunction(() => document.querySelector('.assistente__rhead strong')?.textContent.includes('#1153'));
        // 1ª resposta: lote existe, `iniciado_em` preenchido, fonte na fila. Nada concluiu → ainda indeterminada.
        assert.ok(await pintada() >= 0.25, `[${reducedMotion}] fila: barra não recua para o vazio (pintada ${await pintada()})`);
        assert.equal(await indeterminada(), true, `[${reducedMotion}] fila: barra indeterminada, não "0%"`);

        await page.clock.runFor(4000);
        await page.waitForFunction(() => document.querySelector('.assistente__tempo-fonte')?.dataset.estado === 'processando');
        assert.equal(await indeterminada(), true, `[${reducedMotion}] consultando: segue indeterminada`);
        assert.ok(await pintada() >= 0.25, `[${reducedMotion}] consultando: barra não recua`);

        await page.clock.runFor(4000);
        await page.waitForFunction(() => document.querySelector('.assistente__tempo-fonte')?.dataset.estado === 'recebida');
        assert.equal(await indeterminada(), false, `[${reducedMotion}] fim: barra determinada`);
        assert.equal(await cartao.locator('.assistente__tempo-barra span').evaluate(n => n.style.width), '100%');
        assert.deepEqual(erros, []);
        await page.close();
    }
    console.log('Barra da consulta: indeterminada até a 1ª fonte concluir, nunca recua para o vazio.');
} finally {
    await browser.close();
}
