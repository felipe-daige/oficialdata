import test from 'node:test';
import assert from 'node:assert/strict';
import { avaliarBatimento, ponteEDomObservados } from '../src/sefaz-estaduais/sonda-passiva.mjs';
import { amostrar } from '../src/sefaz-estaduais/monitor.mjs';

test('batimento ausente antigo e futuro não são disponibilidade funcional', () => {
  const agora = Date.parse('2026-11-03T01:00:00Z');
  assert.equal(avaliarBatimento(null, agora), 'SEM_BATIMENTO');
  assert.equal(avaliarBatimento({ observado_em: '2026-11-03T00:40:00Z' }, agora), 'ATRASADO');
  assert.equal(avaliarBatimento({ observado_em: '2026-11-03T01:02:00Z' }, agora), 'RELOGIO_A_CONFERIR');
  assert.equal(avaliarBatimento({ observado_em: '2026-11-03T00:55:00Z' }, agora), 'RECENTE');
});

test('login ou erro visível exige diagnóstico mesmo com ponte conectada', () => {
  const estado = { sp: { conexao: 'CONEXAO_EXISTENTE' }, pe: { conexao: 'CONEXAO_EXISTENTE', dom: ['FORMULARIO_PORTAL_NEGATIVA'] } };
  assert.equal(ponteEDomObservados(estado), true);
  for (const sinal of ['AGUARDANDO_LOGIN_HUMANO', 'AGUARDANDO_CADASTRO_HUMANO', 'ERRO_AUTENTICACAO', 'ERRO_APLICACAO', 'ERRO_RETORNO_LOGOUT']) {
    assert.equal(ponteEDomObservados({ ...estado, pe: { ...estado.pe, dom: [sinal] } }), false);
  }
  assert.equal(ponteEDomObservados({ ...estado, pe: { ...estado.pe, dom: [] } }), false);
});

test('erro de logout antigo não anula formulário reconhecido nem mascara outros erros', () => {
  const base = { sp: { conexao: 'CONEXAO_EXISTENTE' }, pe: { conexao: 'CONEXAO_EXISTENTE',
    dom: ['FORMULARIO_PORTAL_NEGATIVA', 'ERRO_RETORNO_LOGOUT'] } };
  assert.equal(ponteEDomObservados(base), true);
  assert.equal(ponteEDomObservados({ ...base, pe: { ...base.pe,
    dom: [...base.pe.dom, 'ERRO_AUTENTICACAO'] } }), false);
  assert.equal(ponteEDomObservados({ ...base, pe: { ...base.pe,
    dom: ['CONTA_RECONHECIDA', 'ERRO_RETORNO_LOGOUT'] } }), false);
  assert.equal(ponteEDomObservados({ ...base, sp: { conexao: 'AGUARDANDO_HUMANO' } }), false);
});

test('coleta real continua limitada a ponte e DOM mesmo após falha', async () => {
  const paths = [];
  const r = await amostrar({ token: 'token-local-sem-segredo', coletaOrigens: async () => ({ emissao: false }), fetchImpl: async (url, opts) => {
    paths.push([new URL(url).pathname, opts.method]);
    return { ok: false };
  } });
  assert.deepEqual(paths, [['/estado', 'GET'], ['/sefaz-pe/sondar', 'POST']]);
  assert.equal(r.emissao, false);assert.equal(r.prova_autenticacao_servidor, false);
  assert.equal(r.sp.conexao, 'INDETERMINADA');assert.deepEqual(r.pe.dom, []);
});
