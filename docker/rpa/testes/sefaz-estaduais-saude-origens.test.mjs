import test from 'node:test';
import assert from 'node:assert/strict';
import { amostrarOrigens, provaHistorica, lerOrigem } from '../src/sefaz-estaduais/saude-origens.mjs';

test('processo, alcance e prova histórica independentes não são emissão funcional atual', async () => {
  const chamadas = [];
  const r = await amostrarOrigens({ token: 'token-interno-local', agora: () => Date.parse('2026-11-03T07:00:00Z'),
    fetchImpl: async (url, opts) => {
      chamadas.push([url, opts.method]);
      return { ok: true, json: async () => ({ revisao: 'b61ed178-6bb4de450248', gate_aberto: false,
        df: { estado: 'SEM_SESSAO' }, segredo: 'NAO_EXPORTAR' }) };
    }, origemGet: async uf => { chamadas.push([uf, 'GET']);return uf === 'DF' ? 200 : 503; },
    lerProvas: async () => JSON.stringify({ DF: { ambiente: 'HOMOLOGACAO_PRIVADA',
      conferido_em: '2026-11-03T06:10:00Z', sha256: 'a'.repeat(64), cookie: 'NAO_EXPORTAR' } }) });
  assert.deepEqual(chamadas, [['http://rpa-cjf:3020/estado', 'GET'], ['http://rpa-cjf:3023/estado', 'GET'], ['DF', 'GET'], ['MA', 'GET'], ['CE', 'GET']]);
  assert.equal(r.df.processo.estado, 'ATENDENTE_RESPONDE');
  assert.equal(r.df.origem.estado, 'HTTP_ACESSIVEL');
  assert.equal(r.df.funcional.disponibilidade_atual, 'NAO_MEDIDA');
  assert.equal(r.df.funcional.idade_segundos, 3000);
  assert.equal(r.ma.origem.estado, 'HTTP_SEM_SUCESSO');
  assert.equal(r.ma.funcional.estado, 'SEM_PROVA_REGISTRADA');
  assert.equal(r.ma.processo.estado, 'PROVIDER_HTTP_SEM_ATENDENTE_PROPRIO');
  assert.equal(r.emissao, false);assert.equal(r.captcha, false);
  assert.doesNotMatch(JSON.stringify(r), /NAO_EXPORTAR|Bearer|token-interno/);
});

test('falhas técnicas não acionam repetição, login ou mudança de gate', async () => {
  let tentativas = 0;
  const r = await amostrarOrigens({ token: 'token-interno-local',
    fetchImpl: async () => { throw Error('NAO_EXPORTAR'); },
    origemGet: async () => { tentativas++;throw Error('NAO_EXPORTAR'); },
    lerProvas: async () => 'JSON invalido' });
  assert.equal(tentativas, 3);assert.equal(r.df.processo.estado, 'SEM_RESPOSTA');
  assert.equal(r.ma.origem.estado, 'FALHA_DE_TRANSPORTE');
  assert.equal(r.gate_aberto, false);assert.doesNotMatch(JSON.stringify(r), /NAO_EXPORTAR/);
});

test('prova futura, sem hash ou ambiente conferido não vira entrega funcional', async () => {
  const agora = Date.parse('2026-11-03T07:00:00Z');
  for (const p of [null, {}, { conferido_em: '2099-01-01', sha256: 'a'.repeat(64), ambiente: 'HOMOLOGACAO_PRIVADA' },
    { conferido_em: '2026-11-03', sha256: 'curto', ambiente: 'HOMOLOGACAO_PRIVADA' },
    { conferido_em: '2026-11-03', sha256: 'a'.repeat(64), ambiente: 'INDEFINIDO' }])
    assert.equal(provaHistorica(p, agora).estado, 'SEM_PROVA_REGISTRADA');
  await assert.rejects(lerOrigem('SP'), /ORIGEM_FORA_DA_SONDA/);
});
