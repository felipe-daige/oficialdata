import test from 'node:test';import assert from 'node:assert/strict';
import { conferirRecuperadorJobSe } from '../ferramentas/sefaz-se-recuperador-job.mjs';
const p = { documento: '63112970000107', responsavel_id: '9390000000031', pedido_id: '12345678-1234-4234-8234-123456789012' };
test('recuperador SE não converte configuração emissora, outro destino ou alvo em permissão de recuperação', () => {
  const c = { intencao: p, base: '/estado/sefaz-se-api/recuperacoes-job-20261105-1', porta: 3037,
    origem: '/estado/sefaz-se-api/atos/' + 'a'.repeat(64), max_emissoes: 0 };
  assert.deepEqual(conferirRecuperadorJobSe(c), p);
  for (const d of [{ max_emissoes: 1 }, { base: '/estado/sefaz-se-api/atos' }, { porta: 3035 }, { origem: '/tmp/qualquer' },
    { intencao: { ...p, documento: '44230464000160' } }]) assert.throws(() => conferirRecuperadorJobSe({ ...c, ...d }));
});
