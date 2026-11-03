/** Carga LOCAL do transporte/fila/reserva reais. Nenhum Chrome ou acesso à SEFAZ. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { randomUUID, createHash } from 'node:crypto';
import { mkdtemp, rm, readdir } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { criarServidorEstadual } from '../src/sefaz-estaduais/servidor.mjs';
import { criarRegistroPedidos } from '../src/sefaz-estaduais/pedidos.mjs';
import { emFila, filaEstado } from '../src/fila.js';

for (const uf of ['AP', 'PB']) test(`${uf}: lote local 100 intenções, replay concorrente, conflito e recuperação`, async t => {
  const dir = await mkdtemp(join(tmpdir(), 'sefaz-lote-local-'));
  t.after(() => rm(dir, { recursive: true, force: true }));
  const token = 'token-local-sem-acesso-externo';
  let ativos = 0, pico = 0, chamadas = 0;
  const entradas = new Map(), ordem = [];
  const operacao = async corpo => {
    chamadas++; ativos++; pico = Math.max(pico, ativos); ordem.push(corpo.pedido_id);
    try {
      await new Promise(r => setTimeout(r, 3));
      const entrada = entradas.get(corpo.pedido_id);
      if (entrada.indice % 10 === 0) throw Error('FALHA_LOCAL_INJETADA_SEM_REPETICAO');
      // Marcador de isolamento por intenção/alvo; não é um PDF de certidão.
      const bytes = Buffer.from(`${uf}:${corpo.pedido_id}:${corpo.documento}`);
      return { estado: 'SUCESSO', marcador: bytes.toString('base64'),
        sha256: createHash('sha256').update(bytes).digest('hex') };
    } finally { ativos--; }
  };
  const registro = criarRegistroPedidos(dir);
  const s = criarServidorEstadual({ token, ufs: [uf], ap: operacao, pb: operacao,
    registrar: registro, fila: emFila, revisao: 'LOTE_LOCAL_NAO_HOMOLOGA_VAZAO_ORIGEM' });
  await new Promise(r => s.listen(0, '127.0.0.1', r));
  t.after(async () => { s.closeAllConnections(); await new Promise(r => s.close(r)); });
  const url = `http://127.0.0.1:${s.address().port}/sefaz-${uf.toLowerCase()}/certidao`;
  const enviar = async corpo => {
    const resposta = await fetch(url, { method: 'POST', headers: { Authorization: `Bearer ${token}` },
      body: JSON.stringify(corpo) });
    return { http: resposta.status, corpo: await resposta.json() };
  };
  const pedidos = Array.from({ length: 100 }, (_, indice) => {
    const corpo = { pedido_id: randomUUID(), documento: indice % 2 ? '63112970000107' : '44230464000160' };
    entradas.set(corpo.pedido_id, { indice }); return corpo;
  });
  const inicio = performance.now();
  const resultados = await Promise.all(pedidos.flatMap(corpo => [enviar(corpo), enviar(corpo)]));
  assert.equal(chamadas, 100); assert.equal(pico, 1); assert.equal(ativos, 0);
  assert.equal(resultados.filter(r => r.corpo.estado === 'SUCESSO').length, 90);
  assert.equal(resultados.filter(r => r.http === 500).length, 10);
  // EEXIST pode ser observado antes de terminar a gravação: ambas as respostas fecham o ato.
  const bloqueados = resultados.filter(r => ['PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO', 'REGISTRO_PEDIDO_A_CONFERIR'].includes(r.corpo.codigo));
  assert.equal(bloqueados.length, 100);
  const entregues = resultados.filter(r => r.corpo.estado === 'SUCESSO');
  assert.equal(new Set(entregues.map(r => r.corpo.sha256)).size, 90);
  for (const { corpo } of entregues) {
    const [estado, id, documento] = Buffer.from(corpo.marcador, 'base64').toString().split(':');
    assert.equal(estado, uf); assert.equal(pedidos.find(p => p.pedido_id === id).documento, documento);
  }
  // FIFO pela ordem de entrada efetiva, não pela ordem teórica do cliente HTTP.
  assert.equal(new Set(ordem).size, 100);
  assert.equal((await readdir(dir)).length, 100);
  const recriado = criarRegistroPedidos(dir);
  for (const pedido of pedidos) {
    const replay = await recriado(uf, pedido, () => assert.fail('Replay não pode executar'));
    assert.equal(replay.codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
    const conflito = await registro(uf, { ...pedido, documento: pedido.documento === '63112970000107' ? '44230464000160' : '63112970000107' },
      () => assert.fail('Conflito não pode executar'));
    assert.equal(conflito.codigo, 'PEDIDO_ID_CONFLITANTE');
  }
  assert.equal(filaEstado().vagasLivres, 1);
  t.diagnostic(JSON.stringify({ uf, intenções: 100, requisicoes_http: 200, sucesso_local: 90,
    falha_injetada: 10, replays_concorrentes_recusados: bloqueados.length,
    reserva_ainda_em_gravacao: bloqueados.filter(r => r.corpo.codigo === 'REGISTRO_PEDIDO_A_CONFERIR').length,
    replays_apos_recriar: 100,
    conflitos_recusados: 100, pico_execucao: pico, duracao_local_ms: Math.round(performance.now() - inicio),
    atos_reais: 0, limite: 'Sem navegador/rede externa/semáforo entre processos; não mede vazão SEFAZ.' }));
});
