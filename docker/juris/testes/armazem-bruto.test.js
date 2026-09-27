import assert from 'node:assert/strict';
import { mkdtemp, readdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { test } from 'node:test';

import { chaveBruto, criarArmazemDisco } from '../src/armazem-bruto.js';

test('chaveBruto monta tribunal/ano/mês/id', () => {
  assert.equal(chaveBruto('stj', '2025-01-03', '289103092'), 'stj/2025/01/289103092');
});

test('chaveBruto recusa data fora de AAAA-MM-DD e id com barra', () => {
  assert.throws(() => chaveBruto('stj', '03/01/2025', '1'), /inválida/);
  assert.throws(() => chaveBruto('stj', '2025-01-03', 'a/b'), /inválida/);
});

test('guarda compactado e lê de volta idêntico, acentos inclusos', async () => {
  const raiz = await mkdtemp(path.join(tmpdir(), 'bruto-'));
  try {
    const armazem = criarArmazemDisco(raiz);
    const texto = 'ACÓRDÃO — Vistos, relatados e discutidos… negar provimento.';
    const caminho = await armazem.guardar('stj/2025/01/289103092', texto);
    assert.ok(caminho.endsWith('stj/2025/01/289103092.gz'));
    assert.equal(await armazem.ler('stj/2025/01/289103092'), texto);
  } finally {
    await rm(raiz, { recursive: true, force: true });
  }
});

test('chave com .. nunca escreve fora da raiz', async () => {
  const raiz = await mkdtemp(path.join(tmpdir(), 'bruto-'));
  try {
    const armazem = criarArmazemDisco(raiz);
    for (const ruim of ['stj/2025/01/..', '../2025/01/x', 'stj/2025/01/../../x', '/etc/2025/01/x']) {
      await assert.rejects(armazem.guardar(ruim, 'x'), /inválida/);
    }
    assert.deepEqual(await readdir(raiz), []);
  } finally {
    await rm(raiz, { recursive: true, force: true });
  }
});
