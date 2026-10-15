import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const codigo = readFileSync(new URL('../../public/js/processos.js', import.meta.url), 'utf8');

async function abrirDetalhe(respostas, emConsulta = true, memoria = new Map()) {
    const chamadas = [], atualizacoes = [], timers = [];
    let recargas = 0;
    const page = { dataset: {}, addEventListener() {}, querySelector: () => null };
    const card = { dataset: emConsulta ? { ids: '2712' } : {}, classList: { remove() {} } };
    const handle = {
        nos: { card },
        atualizar: (dados) => atualizacoes.push(dados),
        concluir: (dados) => atualizacoes.push(dados),
        falhar: (dados) => atualizacoes.push(dados),
    };
    vm.runInNewContext(codigo, {
        document: {
            readyState: 'complete',
            getElementById: (id) => id === 'processos-page' ? page : null,
            querySelector: (s) => s === '[data-processos-timeline]' ? null : card,
            querySelectorAll: () => [],
            addEventListener() {},
            body: { contains: () => true },
        },
        window: {
            location: { reload() { recargas++; } },
            ProgressoCard: { ligar: () => handle },
        },
        sessionStorage: {
            getItem: (chave) => memoria.get(chave),
            setItem: (chave, valor) => memoria.set(chave, valor),
            removeItem: (chave) => memoria.delete(chave),
        },
        fetch: async (url) => {
            chamadas.push(url);
            const resposta = respostas.shift();
            assert.ok(resposta, 'poll inesperado');
            return { json: async () => resposta };
        },
        setTimeout: (fn) => timers.push(fn),
    });
    const drenar = () => new Promise((resolve) => setImmediate(resolve));
    await drenar();
    return {
        chamadas, atualizacoes,
        get recargas() { return recargas; },
        async proximoPoll() { timers.shift()?.(); await drenar(); },
    };
}

function status(estado, coletado = false, atualizadoEm = 1789035643) {
    return {
        etapas: ['Assinatura confirmada', 'Consultando o tribunal', 'Registrando movimentações'],
        processos: [{
            coletado,
            progresso: { atualizado_em: atualizadoEm, estado, concluido: estado !== 'andamento', etapa: 2, pct: 45 },
        }],
    };
}

test('consulta sem movimentacoes mostra andamento e atualiza a ficha ao concluir', async () => {
    const tela = await abrirDetalhe([status('andamento'), status('concluido')]);
    assert.equal(tela.recargas, 0);
    assert.ok(tela.atualizacoes.some((dados) => dados.estado === 'Em andamento'));
    await tela.proximoPoll();
    assert.equal(tela.recargas, 1);
    assert.ok(tela.chamadas.every((url) => url === '/app/processos/status?ids=2712'));
});

test('dados parciais nao encerram uma consulta ainda em andamento', async () => {
    const tela = await abrirDetalhe([status('andamento', true), status('concluido', true)]);
    assert.equal(tela.recargas, 0);
    await tela.proximoPoll();
    assert.equal(tela.recargas, 1);
});

test('falha nao recarrega nem apresenta sucesso mesmo com dados anteriores', async () => {
    const tela = await abrirDetalhe([status('erro', true)]);
    assert.equal(tela.recargas, 0);
    assert.ok(tela.atualizacoes.some((dados) => dados.estado === 'Sem resposta'));
});

test('processo pronto no acervo nao inicia consulta nem polling', async () => {
    const tela = await abrirDetalhe([], false);
    assert.equal(tela.chamadas.length, 0);
    assert.equal(tela.recargas, 0);
});

test('marca antiga da sessao nao bloqueia a atualizacao da ficha', async () => {
    const memoria = new Map([['proc-base-2712', '1']]);
    const tela = await abrirDetalhe([status('concluido')], true, memoria);
    assert.equal(tela.recargas, 1);
});

test('nova consulta do mesmo processo atualiza novamente sem repetir a mesma conclusao', async () => {
    const memoria = new Map();
    const primeira = await abrirDetalhe([status('concluido')], true, memoria);
    assert.equal(primeira.recargas, 1);
    const repetida = await abrirDetalhe([status('concluido')], true, memoria);
    assert.equal(repetida.recargas, 0);
    const nova = await abrirDetalhe([status('andamento', false, 1789036230), status('concluido', false, 1789036234)], true, memoria);
    assert.equal(nova.recargas, 0);
    await nova.proximoPoll();
    assert.equal(nova.recargas, 1);
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// Busca por documento: quem está em curso é a fonte que o job NOMEIA, não a posição dela.
//
// A strip lista `fontes_selecionadas` (o que foi cobrado) e o job conta a SUA própria lista, que
// não é a mesma: em alvo PJ o `cadastro` grátis é injetado na frente (`fontesExecutaveisPara`) e
// a lista é reordenada por etapa. Com índice, o tribunal da vez aparecia como ✓ concluído
// enquanto a chamada dele ainda estava no ar.
// ─────────────────────────────────────────────────────────────────────────────────────────────

async function abrirBusca(respostas) {
    const chamadas = [], atualizacoes = [], timers = [];
    let recargas = 0;
    const page = { dataset: {}, addEventListener() {}, querySelector: () => null };
    const card = {
        dataset: { lote: '987', alvo: 'cliente:12', tab: 'abc' },
        classList: { remove() {} },
    };
    const handle = {
        nos: { card },
        atualizar: (dados) => atualizacoes.push(dados),
        concluir: (dados) => atualizacoes.push(dados),
        falhar: (dados) => atualizacoes.push(dados),
        semMedida: () => atualizacoes.push({ semMedida: true }),
    };
    vm.runInNewContext(codigo, {
        document: {
            readyState: 'complete',
            getElementById: (id) => id === 'processos-page' ? page : null,
            querySelector: (s) => s === '[data-processos-timeline]' ? null : card,
            querySelectorAll: () => [],
            addEventListener() {},
            body: { contains: () => true },
        },
        window: {
            location: { reload() { recargas++; } },
            ProgressoCard: { ligar: () => handle },
        },
        sessionStorage: { getItem: () => null, setItem() {}, removeItem() {} },
        fetch: async (url) => {
            chamadas.push(url);
            const resposta = respostas.shift();
            assert.ok(resposta, 'poll inesperado');
            return { json: async () => resposta };
        },
        setTimeout: (fn) => timers.push(fn),
    });
    const drenar = () => new Promise((resolve) => setImmediate(resolve));
    await drenar();

    return {
        chamadas, atualizacoes,
        get recargas() { return recargas; },
        get unidades() {
            const com = atualizacoes.filter((d) => Array.isArray(d.unidades));
            return com.length ? com[com.length - 1].unidades : null;
        },
        get contador() {
            const com = atualizacoes.filter((d) => d.contador !== undefined);
            return com.length ? com[com.length - 1].contador : undefined;
        },
        async proximoPoll() { timers.shift()?.(); await drenar(); },
    };
}

const TRIBUNAIS = [
    { chave: 'tjmg_eproc_primeiro_grau', nome: 'TJMG — Processos do 1º grau', curto: 'TJMG 1G' },
    { chave: 'tjmg_eproc_segundo_grau', nome: 'TJMG — Processos do 2º grau', curto: 'TJMG 2G' },
];

function statusBusca(progresso, extra = {}) {
    return Object.assign({
        concluido: false,
        erro: false,
        encontrados: 0,
        tem_mais_paginas: false,
        fontes: TRIBUNAIS,
        progresso,
        decorrido_segundos: 12,
    }, extra);
}

test('o tribunal em curso fica "agora", nao "pronto", mesmo com o indice do job adiantado', async () => {
    // O job está no 2º item da lista DELE (cadastro, tjmg 1g, tjmg 2g) — e o 2º item dele é o
    // PRIMEIRO tribunal da strip.
    const tela = await abrirBusca([statusBusca({
        fonte_chave: 'tjmg_eproc_primeiro_grau',
        fonte_nome: 'TJMG — Processos do 1º grau',
        fonte_indice: 2,
        fonte_total: 3,
        pct: 33,
        mensagem: 'Consultando TJMG — Processos do 1º grau (2 de 3)',
    })]);

    assert.deepEqual(
        tela.unidades.map((u) => u.estado),
        ['agora', 'espera'],
        'o tribunal cuja chamada está no ar não pode aparecer como consultado',
    );
    // `{...}` do vm: outro realm, outro Object.prototype — comparar o conteúdo, não a referência.
    assert.deepEqual({ ...tela.contador }, { feitos: 0, total: 2, decorrido: 12 });
});

test('fonte fora da strip (cadastro injetado) nao acende tribunal nenhum', async () => {
    const tela = await abrirBusca([statusBusca({
        fonte_chave: 'cadastro',
        fonte_nome: 'Dados cadastrais',
        fonte_indice: 1,
        fonte_total: 3,
        pct: 11,
        mensagem: 'Consultando Dados cadastrais (1 de 3)',
    })]);

    assert.deepEqual(tela.unidades.map((u) => u.estado), ['espera', 'espera']);
});

test('sem fonte_chave no cache o indice continua mandando', async () => {
    const tela = await abrirBusca([statusBusca({
        fonte_nome: 'TJMG — Processos do 2º grau',
        fonte_indice: 2,
        fonte_total: 2,
        pct: 50,
        mensagem: 'Consultando TJMG — Processos do 2º grau (2 de 2)',
    })]);

    assert.deepEqual(tela.unidades.map((u) => u.estado), ['pronto', 'agora']);
});

test('desfecho bom fecha a strip com todos prontos', async () => {
    const tela = await abrirBusca([
        statusBusca({ fonte_chave: 'tjmg_eproc_segundo_grau', fonte_indice: 3, fonte_total: 3, pct: 90 }),
        statusBusca(null, { concluido: true, encontrados: 4 }),
    ]);

    await tela.proximoPoll();
    assert.deepEqual(tela.unidades.map((u) => u.estado), ['pronto', 'pronto']);
});
