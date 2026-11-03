import test from 'node:test';
import assert from 'node:assert/strict';
import { amostrar, monitorar, resumirManutencaoSp } from '../src/sefaz-estaduais/monitor.mjs';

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
test('manutenção SP antiga ou pausada não é autenticação atual; valores privados não saem', () => {
  const agora = Date.parse('2026-11-03T22:30:00Z');
  const e = { estado: 'APLICACAO_ATIVA', observado_em: '2026-11-03T22:25:00Z', cookies_aplicacao: [{ value: 'SEGREDO' }], token: 'SEGREDO' };
  const vivo = resumirManutencaoSp(e, agora);
  assert.equal(vivo.autenticacao_atual, 'GET_AUTENTICADO_OBSERVADO');assert.equal(vivo.nivel_prova, 'FORMULARIO_SEM_EMISSAO');
  assert.equal(resumirManutencaoSp({ ...e, observado_em: '2026-11-03T22:00:00Z' }, agora).autenticacao_atual, 'NAO_CONFIRMADA');
  assert.equal(resumirManutencaoSp({ ...e, estado: 'AGUARDANDO_INTERVENCAO_HUMANA', pausado: true }, agora).autenticacao_atual, 'NAO_CONFIRMADA');
  assert.equal(resumirManutencaoSp(null, agora).estado, 'SEM_MANTENEDOR_CONFIGURADO');
  assert.doesNotMatch(JSON.stringify(vivo), /SEGREDO|token|cookies/);
});
