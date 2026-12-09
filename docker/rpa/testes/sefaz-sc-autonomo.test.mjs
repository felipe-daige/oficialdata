import test from 'node:test';
import assert from 'node:assert/strict';
import { criarAutorizacaoAutonomaSc } from '../src/sefaz-sc/certidao.mjs';
import { cnpjValidoSc } from '../src/sefaz-sc/medicao.mjs';
import { criarClassificadorSc } from '../src/sefaz-sc/classificador.mjs';

const pedido = id => ({ pedido_id: id, responsavel_id: '42', documento: '19131243000197' });

test('autorização autônoma: cada pedido ganha a sua até o teto do mês, e o livro guarda o pior caso', async () => {
  let livro = '';
  const aut = criarAutorizacaoAutonomaSc({ livro: '/x/livro.jsonl', tetoUsd: 0.03, agora: () => Date.parse('2026-12-09T13:00:00Z'),
    ler: async () => livro, anexar: async (_f, l) => { livro += l; } });
  const a = await aut(pedido('a'));
  assert.deepEqual(a, { pedido_id: 'a', responsavel_id: '42', documento: '19131243000197', max_posts: 2, solver_pago: true, emissao: true, maximo_tarefas: 2 });
  assert.ok(await aut(pedido('b')));
  assert.equal(await aut(pedido('c')), null);
  assert.equal(livro.trim().split('\n').length, 2);
});

test('teto conta só o mês corrente de Brasília', async () => {
  const livro = JSON.stringify({ mes: '2026-11', reserva_usd: 99 }) + '\n';
  const aut = criarAutorizacaoAutonomaSc({ livro: '/x', tetoUsd: 0.012, agora: () => Date.parse('2026-12-01T04:00:00Z'), ler: async () => livro, anexar: async () => {} });
  assert.ok(await aut(pedido('d')));
});

test('CNPJ do SC: qualquer CNPJ numérico com DV válido', () => {
  assert.equal(cnpjValidoSc('63112970000107'), true);
  assert.equal(cnpjValidoSc('19131243000197'), true);
  for (const x of ['63112970000108', '11111111111111', '1234567890123', '12345678909', null]) assert.equal(cnpjValidoSc(x), false);
});

test('leitor do 2Captcha segue esperando quando uma consulta vem ilegível', async () => {
  const respostas = [{ errorId: 0, taskId: 7 }, 'HTML', { status: 'processing' }, { status: 'ready', cost: '0.006', solution: { click: [1, 5] } }];
  const fetchImpl = async () => { const r = respostas.shift(); return r === 'HTML' ? { ok: true, json: async () => { throw SyntaxError('Unexpected token <'); } } : { ok: true, json: async () => r }; };
  let t = 0;
  const classificar = criarClassificadorSc({ chave: 'k'.repeat(32), autorizado: true, maximo: 2, fetchImpl, dormir: async () => {}, agora: () => (t += 1000) });
  const registros = [];
  const r = await classificar({ imagem: Buffer.from('png').toString('base64'), instrucao: 'bicicletas', n: 9 }, async (tipo, d) => registros.push(tipo));
  assert.equal(r.estado, 'CLASSIFICADO');assert.deepEqual(r.indices, [1, 5]);assert.equal(r.custo_tarefa_usd, '0.006');
  assert.ok(!registros.includes('GRID_INDETERMINADA'));
});
