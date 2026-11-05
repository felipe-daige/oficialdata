import test from 'node:test';import assert from 'node:assert/strict';
import { conferirPilotoA1Se, limitarIntencaoPilotoSe } from '../ferramentas/sefaz-se-piloto-a1.mjs';
const p = { documento: '63112970000107', responsavel_id: '9390000000011', pedido_id: '12345678-1234-4234-8234-123456789012' };
test('piloto SE limita a base, porta, alvo e um único ato nominal', () => {
  const c = { base: '/estado/sefaz-se-api/atos', porta: 3035, autorizacao: { ...p, max_emissoes: 1 } };
  assert.deepEqual(conferirPilotoA1Se(c), { ...p, max_emissoes: 1 });
  for (const invalido of [{ ...c, porta: 3018 }, { ...c, base: '/estado/outro' },
    { ...c, autorizacao: { ...p, max_emissoes: 2 } }, { ...c, autorizacao: { ...p, documento: '44230464000160', max_emissoes: 1 } }])
    assert.throws(() => conferirPilotoA1Se(invalido));
});
test('piloto SE recusa outro dono/intenção antes do executor e mantém replay com a mesma identidade', async () => {
  let chamadas = 0;const f = limitarIntencaoPilotoSe(p, async c => { chamadas++;assert.deepEqual(c, p);return { estado: 'SUCESSO' }; });
  assert.equal((await f({ ...p, responsavel_id: '9390000000012' })).estado, 'FALHA');
  assert.equal((await f({ ...p, pedido_id: '22345678-1234-4234-8234-123456789012' })).estado, 'FALHA');
  assert.equal((await f(null)).estado, 'FALHA');assert.equal(chamadas, 0);
  assert.equal((await f(p)).estado, 'SUCESSO');assert.equal((await f(p)).estado, 'SUCESSO');assert.equal(chamadas, 2);
});
