import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { atoAutorizado } from '../src/onr/ridigital/ato-autorizado.js';

// 20/10/2026: a suíte de testes pagou R$ 177,04 no ONR só com o RPA_TOKEN. O ato pago agora exige o
// arquivo que só a produção escreve.
const CHAVE = '2d0a6852-47d7-4727-af84-3947a31cc786';
const agora = new Date('2026-10-20T12:00:00Z');

async function comRaiz(fn) {
  const raiz = await mkdtemp(join(tmpdir(), 'ato-autorizado-'));
  try { await fn(raiz); } finally { await rm(raiz, { recursive: true, force: true }); }
}

const gravar = (raiz, dados) => writeFile(join(raiz, `${CHAVE}.json`), JSON.stringify({
  chave: CHAVE, rota: 'certidao', valor_maximo: 76.98, expira_em: '2026-10-20T12:30:00Z', ...dados,
}));

test('🔴 sem arquivo da produção o ato é recusado — foi o caso dos testes de 20/10', () => comRaiz(async (raiz) => {
  const r = await atoAutorizado({ rota: 'certidao', chave: CHAVE, valor: 76.98 }, { raiz, agora, exigir: true });
  assert.deepEqual(r, { ok: false, motivo: 'sem autorização da produção' });
}));

test('autorização da produção, na rota e no valor certos, libera o ato', () => comRaiz(async (raiz) => {
  await gravar(raiz, {});
  const r = await atoAutorizado({ rota: 'certidao', chave: CHAVE, valor: 76.98 }, { raiz, agora, exigir: true });
  assert.equal(r.ok, true);
}));

test('autorização de outra rota, vencida ou abaixo do valor não serve', () => comRaiz(async (raiz) => {
  await gravar(raiz, { rota: 'vm' });
  assert.equal((await atoAutorizado({ rota: 'certidao', chave: CHAVE }, { raiz, agora, exigir: true })).motivo, 'autorização de outro ato');

  await gravar(raiz, { expira_em: '2026-10-20T11:59:59Z' });
  assert.equal((await atoAutorizado({ rota: 'certidao', chave: CHAVE }, { raiz, agora, exigir: true })).motivo, 'autorização vencida');

  await gravar(raiz, {});
  assert.equal((await atoAutorizado({ rota: 'certidao', chave: CHAVE, valor: 80 }, { raiz, agora, exigir: true })).motivo, 'valor acima do autorizado');
}));

test('chave ausente ou com caminho é recusada antes de ler disco', () => comRaiz(async (raiz) => {
  assert.equal((await atoAutorizado({ rota: 'certidao', chave: undefined }, { raiz, agora, exigir: true })).ok, false);
  assert.equal((await atoAutorizado({ rota: 'certidao', chave: '../../etc/passwd' }, { raiz, agora, exigir: true })).ok, false);
}));
