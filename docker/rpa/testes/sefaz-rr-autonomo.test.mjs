import test from 'node:test';
import assert from 'node:assert/strict';
import { criarAutorizacaoAutonomaRr } from '../src/sefaz-rr/certidao.mjs';
import { conferirIntencaoRr } from '../src/sefaz-rr/entrega.mjs';
import { cnpjValidoRr } from '../src/sefaz-rr/medicao.mjs';

const id = '3655862b-5c4c-4e87-8f6f-f572c557dc6e';

test('intenção RR: qualquer CNPJ válido, nome opcional e saneado', () => {
  assert.deepEqual(conferirIntencaoRr({ documento: '19131243000197', pedido_id: id.toUpperCase(), responsavel_id: 42, nome: '  ACME   LTDA ' }),
    { documento: '19131243000197', pedido_id: id, responsavel_id: '42', nome: 'ACME LTDA' });
  assert.deepEqual(conferirIntencaoRr({ documento: '63112970000107', pedido_id: id, responsavel_id: '1' }),
    { documento: '63112970000107', pedido_id: id, responsavel_id: '1' });
  for (const c of [{ documento: '19131243000198', pedido_id: id, responsavel_id: '1' },
    { documento: '19131243000197', pedido_id: 'x', responsavel_id: '1' },
    { documento: '19131243000197', pedido_id: id, responsavel_id: '1', nome: '<script>' },
    { documento: '19131243000197', pedido_id: id, responsavel_id: '1', extra: 1 }]) assert.throws(() => conferirIntencaoRr(c));
});

test('autorização autônoma RR: uma emissão e um OCR por pedido até o teto do mês', async () => {
  let livro = '';
  const aut = criarAutorizacaoAutonomaRr({ livro: '/x', tetoUsd: 0.02, agora: () => Date.parse('2026-12-09T15:00:00Z'), ler: async () => livro, anexar: async (_f, l) => { livro += l; } });
  const p = { documento: '19131243000197', pedido_id: id, responsavel_id: '1' };
  assert.deepEqual(await aut(p), { ...p, max_emissoes: 1, solver_pago: true, fornecedor: '2captcha', max_tarefas: 1 });
  assert.ok(await aut({ ...p, pedido_id: 'b' }));
  assert.equal(await aut({ ...p, pedido_id: 'c' }), null);
});

test('CNPJ do RR com DV', () => {
  assert.equal(cnpjValidoRr('63112970000107'), true);
  for (const x of ['63112970000108', '11111111111111', '123', null]) assert.equal(cnpjValidoRr(x), false);
});

import { criarOcrPagoRr } from '../src/sefaz-rr/ocr-pago.mjs';
test('OCR pago do RR pede só letras e desfaz 1→l e 0→o', async () => {
  const png = Buffer.alloc(64);Buffer.from('89504e470d0a1a0a', 'hex').copy(png);png.writeUInt32BE(140, 16);png.writeUInt32BE(39, 20);
  let tarefa;const seq = [{ errorId: 0, taskId: 3 }, { status: 'ready', cost: '0.0055', solution: { text: 'TAI1' } }];
  const fetchImpl = async (url, o) => { if (url.endsWith('createTask')) tarefa = JSON.parse(o.body).task;return { ok: true, json: async () => seq.shift() }; };
  const ler = criarOcrPagoRr({ chave: 'k'.repeat(32), autorizado: true, fetchImpl, dormir: async () => {} });
  const r = await ler(png, async () => {});
  assert.equal(tarefa.numeric, 2);assert.equal(r.texto, 'tail');assert.equal(r.estado, 'LEITURA_AUTOMATICA');
});
