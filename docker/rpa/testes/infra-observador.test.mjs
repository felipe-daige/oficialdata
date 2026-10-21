import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { coletar } from '../infra/observador.mjs';

const config = JSON.parse(await readFile(new URL('../infra/catalogo-observacao.json', import.meta.url)));
test('observador isola falha de uma instância e não publica dados privados', async () => {
  let chamadas = 0;
  const d = await coletar(config, async m => {
    chamadas++;
    if (m.id === 'mte') throw Error('detalhe privado');
    return { processo: 'vivo', cdp: 'ok', cookie: 'segredo' };
  });
  assert.equal(chamadas, 3);
  assert.equal(d.sinais.length, 3);
  assert.equal(d.sinais[1].processo, 'desconhecido');
  assert.ok(d.sinais.every(s => s.funcional.estado === 'desconhecido'));
  assert.ok(!JSON.stringify(d).includes('segredo'));
  assert.ok(!JSON.stringify(d).includes('privado'));
});
test('observador rejeita nó errado antes de sondar', async () => {
  await assert.rejects(coletar({ ...config, no: 'outro-no' }, () => assert.fail('não sondar')), /próprio nó/);
});
