import test from 'node:test';import assert from 'node:assert/strict';
import { admissaoMonitorDedicadoSp, rodadaMonitorDedicadoSp } from '../src/sefaz-sp/monitor-dedicado.mjs';
const agora = new Date('2026-11-05T20:10:00Z');
const r = { estado: 'APLICACAO_ATIVA', conteudo_autenticado: { mesma_rota: true, formulario: true, sair: true, erro: false } };
test('monitor SP exige leitura recente do servidor; cookies/processo/HTTP200 não admitem sozinhos', async () => {
  const s = await rodadaMonitorDedicadoSp({ agora, verificar: async () => r });
  assert(admissaoMonitorDedicadoSp(s, agora));assert(!admissaoMonitorDedicadoSp(s, new Date(+agora + 361000)));
  assert(!admissaoMonitorDedicadoSp(s, new Date(+agora - 1)));
  assert(!admissaoMonitorDedicadoSp({ ...s, servidor_confirmado: false }, agora));
  const ruim = await rodadaMonitorDedicadoSp({ agora, verificar: async () => ({ ...r, conteudo_autenticado: { formulario: false } }) });
  assert.equal(ruim.admissao, false);assert.equal(ruim.pausado, true);
});
test('monitor SP pausa perda de sessão e não faz login repetido; fora da janela aguarda sem rede', async () => {
  const s = await rodadaMonitorDedicadoSp({ agora, verificar: async () => ({ estado: 'AGUARDANDO_INTERVENCAO_HUMANA' }) });
  assert.equal(s.pausado, true);
  assert.equal((await rodadaMonitorDedicadoSp({ anterior: s, agora, verificar: () => assert.fail() })).rede_nesta_rodada, false);
  const fora = await rodadaMonitorDedicadoSp({ agora: new Date('2026-11-06T02:00:00Z'), verificar: () => assert.fail() });
  assert.equal(fora.estado, 'AGUARDANDO_JANELA_BRT');assert.equal(fora.admissao, false);
});
test('falha da leitura invalida a sessão imediatamente e não expõe erro privado', async () => {
  const s = await rodadaMonitorDedicadoSp({ agora, verificar: async () => { throw Error('url-com-token-privado'); } });
  assert.equal(s.admissao, false);assert.equal(s.pausado, true);assert.equal(s.estado, 'VERIFICACAO_INDETERMINADA');
  assert(!JSON.stringify(s).includes('token-privado'));
});
