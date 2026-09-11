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
            querySelector: () => card,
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
