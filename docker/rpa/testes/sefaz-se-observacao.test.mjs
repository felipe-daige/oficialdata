import test from 'node:test';
import assert from 'node:assert/strict';
import { conferirObservacaoSe, observarRecuperacaoSe } from '../src/sefaz-se/observacao.mjs';
const p = { documento: '63112970000107', responsavel_id: '9390000000001', pedido_id: '12345678-1234-4234-8234-123456789012' };
const c = { intencao: p, origem: '/estado/sefaz-se-api/atos/' + 'a'.repeat(64), base: '/estado/sefaz-se-api/observacoes/noite-20261106',
  credencial: 'CHECKPOINT_DOWNLOAD_REAUTENTICADO', nao_antes: '2026-11-06T06:10:00-03:00', ate: '2026-11-06T06:25:00-03:00', min_ocioso_ms: 8 * 3600000 };
const agora = Date.parse('2026-11-06T06:11:00-03:00');
test('observação recusa janela antiga/futura, paths ambíguos e credencial não prevista antes de rede', async () => {
  for (const errado of [{ nao_antes: '2026-11-07T06:10:00-03:00' }, { ate: '2026-11-06T06:10:00-03:00' },
    { origem: '/estado/sefaz-se-api/atos/../' + 'a'.repeat(64) }, { base: '/tmp/teste' }, { credencial: 'OUTRA' },
    { intencao: { ...p, documento: '44230464000200' } }, { min_ocioso_ms: -1 }]) {
    assert.throws(() => conferirObservacaoSe({ ...c, ...errado }, agora));
    await assert.rejects(() => observarRecuperacaoSe({ ...c, ...errado }, { agora, criarAtendimento: () => assert.fail('não pode abrir Chrome') }));
  }
});
test('plano noturno exige intervalo ocioso e janela limitada, sem conversão em autorização emissora', () => {
  const r = conferirObservacaoSe(c, agora);assert.equal(r.min_ocioso_ms, 28800000);
  assert.throws(() => conferirObservacaoSe({ ...c, ate: '2026-11-06T07:10:00-03:00' }, agora));
});
