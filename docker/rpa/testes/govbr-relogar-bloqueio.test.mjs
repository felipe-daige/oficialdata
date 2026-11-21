import { test } from 'node:test';
import assert from 'node:assert/strict';
import { relogar } from '../ferramentas/govbr-relogar.mjs';
import { executar, perfilTemChrome } from '../ferramentas/govbr-manter.mjs';
import { mkdtemp, mkdir, writeFile, rm } from 'node:fs/promises';
import { join } from 'node:path';
import { tmpdir } from 'node:os';

test('relogin exige humano sem rede, navegador ou gasto', async () => {
  const original = globalThis.fetch;
  globalThis.fetch = () => assert.fail('não pode acessar rede');
  try {
    const r = await relogar({ porta: 9222, alvo: 'jucees', chave2c: 'chave-falsa' });
    assert.equal(r.estado, 'AGUARDANDO_INTERVENCAO_HUMANA');
    assert.equal(r.ok, false);
    assert.equal(r.custo, 0);
    assert.equal(r.rodadas, 0);
    await assert.rejects(executar(['--relogar', 'jucees']), /desativado/);
  } finally { globalThis.fetch = original; }
});

test('perfil sem processo principal não reutiliza porta de outra conta', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'govbr-proc-'));
  try {
    await mkdir(join(dir, '123'));
    await writeFile(join(dir, '123', 'cmdline'), '/opt/google/chrome/chrome\0--user-data-dir=/outro/perfil\0');
    assert.equal(await perfilTemChrome('/perfil', dir), false);
    await writeFile(join(dir, '123', 'cmdline'), '/opt/google/chrome/chrome\0--user-data-dir=/perfil\0');
    assert.equal(await perfilTemChrome('/perfil', dir), true);
    await writeFile(join(dir, '123', 'cmdline'), '/opt/google/chrome/chrome\0--user-data-dir=/perfil\0--type=renderer\0');
    assert.equal(await perfilTemChrome('/perfil', dir), false);
  } finally { await rm(dir, { recursive: true, force: true }); }
});
