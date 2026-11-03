import test from 'node:test';
import assert from 'node:assert/strict';
import { amostrar, monitorar } from '../src/sefaz-estaduais/monitor.mjs';

test('monitor só usa estado técnico e DOM PE, sem navegação SP, preparar ou emitir', async () => {
  const chamadas = [];
  const r = await amostrar({ token: 'token-interno-de-teste', coletaOrigens: async () => ({ emissao: false }), fetchImpl: async (url, opts) => {
    chamadas.push([new URL(url).pathname, opts.method]);
    return { ok: true, json: async () => url.endsWith('/estado')
      ? { revisao: '234120f3-123456789abc', sp: { estado: 'CONEXAO_EXISTENTE' },
        pe: { estado: 'CONEXAO_EXISTENTE' }, segredo: 'NAO_EXPORTAR' }
      : { estados: [{ estado: 'CONTA_RECONHECIDA', url: '?token=NAO_EXPORTAR' }, { estado: 'DESCONHECIDO' }] } };
  } });
  assert.deepEqual(chamadas, [['/estado', 'GET'], ['/sefaz-pe/sondar', 'POST']]);
  assert.equal(r.prova_autenticacao_servidor, false);
  assert.equal(r.navegacao_solicitada, false);
  assert.equal(r.emissao, false);
  assert.deepEqual(r.pe.dom, ['CONTA_RECONHECIDA']);
  assert.doesNotMatch(JSON.stringify(r), /NAO_EXPORTAR|token=/);
});

test('falha de transporte não aciona login, emissão ou retry nem declara saúde', async () => {
  let chamadas = 0;
  const r = await amostrar({ token: 'token-interno-de-teste', coletaOrigens: async () => ({ emissao: false }), fetchImpl: async () => {
    chamadas++;throw Error('erro com credenciais NAO_EXPORTAR');
  } });
  assert.equal(chamadas, 2);assert.equal(r.sp.conexao, 'INDETERMINADA');
  assert.equal(r.prova_autenticacao_servidor, false);
  assert.doesNotMatch(JSON.stringify(r), /NAO_EXPORTAR/);
});

test('monitor recusa laço ilimitado, frequência excessiva e diretório não privado', async () => {
  for (const opts of [{ amostras: Infinity }, { amostras: 14 }, { intervaloMs: 1 },
    { diretorio: '/tmp/publico' }]) {
    await assert.rejects(monitorar({ diretorio: '/estado/sefaz-estaduais/evidencias/teste', ...opts,
      coleta: () => assert.fail('Configuração recusada não coleta') }), /MONITOR_INVALIDO/);
  }
});
