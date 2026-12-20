import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {readFileSync, mkdirSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';

// Linha do tempo da consulta no cartão do chat (20/11/2026, ideia A aprovada pelo Felipe). Rede simulada:
// `consulta/pedido/*` responde em sequência (sem lote → andamento → fim) e o relógio da página é falso,
// para o polling andar sem esperar de verdade. O servidor fica 1 h à frente do aparelho de propósito.
const tela = execFileSync('docker', ['exec', '-e', 'SESSION_DRIVER=array', '-e', 'CACHE_STORE=array',
    'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/assistente-gaveta.php'], {encoding: 'utf8', maxBuffer: 16 * 1024 * 1024});
const css = JSON.parse(readFileSync('/var/www/html/oficialdata/public/build/manifest.json', 'utf8'))['resources/css/app.css'].file;
const pagina = historico => `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="csrf-token" content="t">
<link rel="stylesheet" href="/build/${css}"></head><body>${tela.replace('data-historico>[]<', `data-historico>${JSON.stringify(historico)}<`)}</body></html>`;
const publico = '/var/www/html/oficialdata/public';
const out = '/var/www/html/oficialdata/storage/app/evidencias-frontend/assistente-progresso-consulta-20261120';
mkdirSync(out, {recursive: true});

const SERVIDOR = Date.parse('2026-11-20T15:00:00Z');
const iso = ms => new Date(ms).toISOString();
const fonte = (chave, nome, estado, extra = {}) => ({chave, nome, estado, label: '', em: null, aviso: '', leitura: null, selo: null, pdf_url: null, ...extra});
const andamento = {lote_id: 812, status: 'processando', em_andamento: true, url: '/app/consulta/lote/812',
    iniciado_em: iso(SERVIDOR - 42000), encerrado_em: null, agora: iso(SERVIDOR), alvo: {nome: 'MARIA DE TESTE', documento: '123.456.789-09'},
    fontes: [
        fonte('cndt', 'CNDT (débitos trabalhistas)', 'recebida', {em: iso(SERVIDOR - 24000), leitura: 'NEGATIVA', selo: {label: 'Regular', hex: '#047857'}, pdf_url: '/app/consulta/resultado/90/comprovante/cndt',
            previa: {mensagem: 'Certidão Negativa de Débitos Trabalhistas emitida.', listas: [], itens: [{label: 'Situação informada', valor: 'Negativa'},
                {label: 'Certidão nº', valor: '12345678/2026'}, {label: 'Conferir autenticidade', valor: 'https://cndt-certidao.tst.jus.br/consultarCertidao'},
                {label: 'Emissão', valor: '20/11/2026'}, {label: 'Validade', valor: '19/05/2027'}]}}),
        fonte('cnd_federal', 'CND Federal', 'processando', {aviso: 'Origem lenta agora: a Receita pode levar alguns minutos.'}),
        fonte('crf_fgts', 'CRF FGTS', 'espera'),
        fonte('cnd_estadual', 'CND Estadual', 'espera'),
    ]};
const fim = {...andamento, status: 'finalizado', em_andamento: false, encerrado_em: iso(SERVIDOR + 55000), agora: iso(SERVIDOR + 60000),
    fontes: [
        andamento.fontes[0],
        fonte('cnd_federal', 'CND Federal', 'recebida', {em: iso(SERVIDOR + 50000), leitura: 'Positiva com efeitos de negativa', selo: {label: 'Regular', hex: '#047857'}, pdf_url: '/app/consulta/resultado/90/comprovante/cnd_federal',
            previa: {mensagem: null, itens: [{label: 'Validade', valor: '19/05/2027'}], listas: [{titulo: 'Débitos com exigibilidade suspensa', total: 4, amostra: ['Parcelamento 1', 'Parcelamento 2', 'Parcelamento 3']}]}}),
        fonte('crf_fgts', 'CRF FGTS', 'em_emissao', {espera: {rotulo: '2 etapas', texto: 'Sai em 2 etapas: o pedido é protocolado e o documento é emitido depois. Pode levar alguns dias úteis — avisamos quando ficar pronto.'}}),
        fonte('cnd_estadual', 'CND Estadual', 'falha'),
    ]};
// O documento da etapa 2 chega depois: a busca lenta (60 s) do cartão fechado o encontra.
const fimTotal = {...fim, agora: iso(SERVIDOR + 3600000), fontes: fim.fontes.map(f => f.chave === 'crf_fgts'
    ? fonte('crf_fgts', 'CRF FGTS', 'recebida', {em: iso(SERVIDOR + 3500000), leitura: 'Regular', selo: {label: 'Regular', hex: '#047857'}}) : f)};
const cartaoPronto = pedido => ({tipo: 'cesta_consulta', estado: 'pronta', pedido, alvo: {nome: 'MARIA DE TESTE', documento: '123.456.789-09', tipo: 'cliente'},
    fontes: andamento.fontes.map(f => ({chave: f.chave, nome: f.nome})), url_tela: '/app/consultas?fonte=cndt'});

async function abrir(browser, width, theme, historico = []) {
    const page = await browser.newPage({viewport: {width, height: 900}, reducedMotion: 'reduce'});
    const erros = [];
    const pedidos = [];
    const miniaturas = [];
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
        if (path === '/app/assistente') return route.fulfill({body: pagina(historico), contentType: 'text/html'});
        if (path === '/app/assistente/conversas') return route.fulfill({json: {itens: [], proxima_pagina: null}});
        if (path === '/app/assistente/mensagem') return route.fulfill({json: {conversa_id: 11, turno_id: 't', titulo: 'CNDT'}});
        if (path === '/app/assistente/stream/11/t') {
            const corpo = {mensagem: 'Pedido pronto. Confira e confirme.', resultados: [{ferramenta: 'preparar_consulta', resultado: {...cartaoPronto('p1'), confirmacao: 'tok'}}]};
            return route.fulfill({body: `event: fim\ndata: ${JSON.stringify(corpo)}\n\n`, contentType: 'text/event-stream'});
        }
        if (path.endsWith('/comprovante/cndt') || path.endsWith('/comprovante/cnd_federal')) {
            // Miniatura da 1ª página (o servidor devolve JPEG em `?miniatura=1`): aqui, um PNG de 1 px.
            miniaturas.push(req.url());
            return route.fulfill({body: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64'), contentType: 'image/png'});
        }
        if (path === '/app/assistente/consulta/cotar') return route.fulfill({json: {saldo_suficiente: true, custo_total_reais: 0, na_cota: 4, saldo_disponivel_reais: 303.66, fontes: []}});
        if (path === '/app/assistente/consulta/confirmar') return route.fulfill({json: {lote_id: 812, url: '/app/consulta/lote/812', pedido: 'p1', valor_cobrado_reais: 0, novo_saldo_reais: 303.66}});
        if (path.startsWith('/app/assistente/consulta/pedido/')) {
            pedidos.push(path);
            if (path.endsWith('/p2')) return route.fulfill({json: fim});
            return route.fulfill({json: [null, {lote_id: null}, andamento, fim][pedidos.length] || fimTotal});
        }
        return route.fulfill({json: {}});
    });
    await page.goto('https://clara.test/app/assistente');
    return {page, erros, pedidos, miniaturas};
}

const linhas = page => page.locator('.assistente__tempo-fonte').evaluateAll(ns => ns.map(n => ({
    estado: n.dataset.estado,
    nome: n.querySelector('.assistente__tempo-nome')?.textContent,
    chip: n.querySelector('.assistente__tempo-chip, .assistente__tempo-selo')?.textContent,
    cor: n.querySelector('.assistente__tempo-selo')?.style.backgroundColor || null,
    pdf: n.querySelector('a.assistente__tempo-pdf')?.getAttribute('href') || null,
    aviso: n.querySelector('.assistente__tempo-aviso')?.textContent || null,
})));
const semRolagem = page => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth);

const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    for (const [width, theme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']]) {
        const {page, erros, pedidos, miniaturas} = await abrir(browser, width, theme);
        await page.locator('#assistente-mensagem').fill('Quero consultar a CNDT da Maria');
        await page.locator('.assistente__enviar').click();
        const confirmar = page.locator('[data-confirmar-consulta]');
        await page.waitForFunction(() => document.querySelector('[data-confirmar-consulta]') && !document.querySelector('[data-confirmar-consulta]').disabled);
        // Relógio falso só daqui em diante: o turno acima digita por timers de verdade.
        await page.clock.install();
        await page.clock.pauseAt(Date.now() + 1000);
        await confirmar.click();

        const cartao = page.locator('.assistente__resultado--cesta');
        const resumo = cartao.locator('.assistente__tempo-resumo');
        await resumo.waitFor();
        assert.match(await resumo.innerText(), /Iniciando/, 'sem lote ainda: diz que está iniciando');
        assert.deepEqual(await cartao.locator('.assistente__tempo-fonte').evaluateAll(ns => ns.map(n => n.dataset.estado)), ['espera', 'espera', 'espera', 'espera'],
            'as fontes aparecem na fila no instante do clique, antes da 1ª resposta');
        assert.equal(pedidos.length, 1, 'primeira busca é imediata');

        await page.clock.runFor(4000);
        await page.waitForFunction(() => document.querySelectorAll('.assistente__tempo-fonte').length === 4);
        assert.equal(await cartao.locator('.assistente__rhead strong').innerText(), 'Consulta #812 em andamento');
        assert.equal(await resumo.innerText(), '1 de 4 fontes concluídas');
        assert.equal(await resumo.getAttribute('role'), 'status');
        assert.equal(await cartao.locator('.assistente__fonte--fixa').count(), 0, 'a linha do tempo substitui a lista estática do pedido');
        assert.equal(await cartao.locator('.assistente__tempo-relogio').innerText(), '0:42', 'servidor 1 h à frente não estraga o relógio');
        let agora = await linhas(page);
        assert.deepEqual(agora.map(l => l.estado), ['recebida', 'processando', 'espera', 'espera']);
        assert.equal(agora[0].chip, 'Negativa');
        assert.equal(agora[0].cor, 'rgb(4, 120, 87)');
        assert.equal(agora[0].pdf, '/app/consulta/resultado/90/comprovante/cndt');
        assert.match(agora[1].aviso, /Origem lenta/);
        assert.equal(agora[2].chip, 'Na fila');
        const barra = await cartao.locator('.assistente__tempo-barra span').evaluate(n => n.style.width);
        assert.equal(barra, '25%');
        // A linha de quem já respondeu é a MESMA nas buscas seguintes (a miniatura não recarrega nem pisca).
        await page.evaluate(() => { window.__linhaCndt = document.querySelector('.assistente__tempo-fonte'); });
        await page.clock.runFor(2000);
        assert.equal(await cartao.locator('.assistente__tempo-relogio').innerText(), '0:44', 'o relógio anda entre as buscas');
        assert.equal(await semRolagem(page), true);
        await cartao.scrollIntoViewIfNeeded();
        await page.screenshot({path: `${out}/andamento-${width}-${theme}.png`});

        await page.clock.runFor(4000);
        await page.waitForFunction(() => document.querySelector('.assistente__resultado--cesta .assistente__rhead strong').textContent.includes('aguardando emissão'));
        agora = await linhas(page);
        assert.deepEqual(agora.map(l => [l.estado, l.chip]), [['recebida', 'Negativa'], ['recebida', 'Positiva com efeitos de negativa'],
            ['em_emissao', 'Aguardando emissão'], ['falha', 'Não concluída']]);
        assert.equal(agora[1].pdf, '/app/consulta/resultado/90/comprovante/cnd_federal');
        assert.equal(await page.evaluate(() => window.__linhaCndt === document.querySelector('.assistente__tempo-fonte')), true, 'linha reaproveitada');
        assert.equal(miniaturas.filter(u => u.includes('/cndt')).length, 1, 'miniatura da CNDT buscada uma vez só');
        const previa = cartao.locator('.assistente__tempo-fonte').first().locator('.assistente__tempo-previa');
        assert.equal(await previa.locator('.assistente__tempo-msg').innerText(), 'Certidão Negativa de Débitos Trabalhistas emitida.');
        assert.deepEqual(await previa.locator('dt').allInnerTexts(), ['Certidão nº', 'Conferir autenticidade', 'Emissão', 'Validade'], 'situação repetida do selo não entra');
        assert.equal(await previa.locator('dd a').getAttribute('href'), 'https://cndt-certidao.tst.jus.br/consultarCertidao');
        const doc = previa.locator('a.assistente__tempo-doc');
        assert.equal(await doc.getAttribute('href'), '/app/consulta/resultado/90/comprovante/cndt?preview=1');
        assert.equal(await doc.getAttribute('data-preview-url'), '/app/consulta/resultado/90/comprovante/cndt?preview=1');
        assert.equal(await doc.getAttribute('data-download-url'), '/app/consulta/resultado/90/comprovante/cndt');
        assert.match(await doc.locator('img').getAttribute('src'), /\/comprovante\/cndt\?miniatura=1$/);
        const lista = cartao.locator('.assistente__tempo-fonte').nth(1).locator('.assistente__tempo-lista-previa');
        assert.match(await lista.innerText(), /Débitos com exigibilidade suspensa · 4 registros/);
        assert.equal(await lista.locator('li').count(), 3);
        assert.equal(await cartao.locator('.assistente__tempo-barra span').evaluate(n => n.style.width), '100%');
        assert.equal(await cartao.locator('.assistente__tempo-relogio').innerText(), '1:37', 'fim: duração total (encerrado − início), parada');
        assert.equal(await cartao.getByRole('link', {name: 'Ver resultado completo'}).getAttribute('href'), '/app/consulta/lote/812');
        const espera = cartao.locator('.assistente__tempo-fonte[data-estado="em_emissao"] .assistente__tempo-espera');
        assert.match(await espera.innerText(), /2 etapas/);
        assert.match(await espera.innerText(), /avisamos quando ficar pronto/);
        assert.match(await resumo.innerText(), /1 documento a caminho/);
        assert.equal(await cartao.locator('.assistente__tempo-pe').isVisible(), true, 'com documento a caminho, o rodapé explica a espera');
        await cartao.scrollIntoViewIfNeeded();
        await page.screenshot({path: `${out}/espera-${width}-${theme}.png`});
        const buscas = pedidos.length;
        await page.clock.runFor(20000);
        assert.equal(pedidos.length, buscas, 'fechado com documento a caminho: busca lenta, nada em 20 s');
        assert.equal(await cartao.locator('.assistente__tempo-relogio').innerText(), '1:37');
        await page.clock.runFor(45000);
        await page.waitForFunction(() => document.querySelector('.assistente__resultado--cesta .assistente__rhead strong').textContent.endsWith('concluída'));
        assert.equal(pedidos.length, buscas + 1, 'a busca de 60 s trouxe o documento');
        assert.equal(await cartao.locator('.assistente__tempo-fonte[data-estado="em_emissao"]').count(), 0);
        await page.clock.runFor(180000);
        assert.equal(pedidos.length, buscas + 1, 'tudo entregue: não busca mais');
        assert.equal(await semRolagem(page), true);
        assert.deepEqual(erros, []);
        await cartao.scrollIntoViewIfNeeded();
        await page.screenshot({path: `${out}/fim-${width}-${theme}.png`});
        await page.close();
    }

    // Conversa reaberta com a consulta já encerrada: monta o estado final de uma vez e não fica buscando.
    const historico = [{id: 1, papel: 'usuario', texto: 'Quero consultar a CNDT da Maria', resultados: null, incompleta: false},
        {id: 2, papel: 'assistente', texto: 'Pedido pronto.', resultados: [{ferramenta: 'preparar_consulta', resultado: cartaoPronto('p2')}], incompleta: false}];
    const {page, erros, pedidos} = await abrir(browser, 1440, 'light', historico);
    await page.waitForFunction(() => document.querySelectorAll('.assistente__tempo-fonte').length === 4);
    await page.waitForTimeout(500);
    assert.equal(pedidos.length, 1);
    assert.match(await page.locator('.assistente__resultado--cesta .assistente__rhead strong').innerText(), /aguardando emissão/);
    assert.deepEqual(erros, []);
    await page.close();
    console.log('Linha do tempo da consulta: iniciando → andamento → fim, relógio imune ao aparelho, polling para no fim.');
} finally {
    await browser.close();
}
