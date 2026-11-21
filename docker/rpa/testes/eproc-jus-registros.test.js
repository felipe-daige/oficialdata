import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, readFile, rm, stat } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { criarRegistro, resumir } from '../src/tjsp-eproc/registros-jus.mjs';
test('batimentos concorrentes atômicos, ledger privado e resumo de queda/relogin', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'jus-registros-'));
  try {
    const status = join(dir, 'status.json'), espelho = join(dir, 'espelho.json'), medicoes = join(dir, 'medicoes.jsonl');
    const r = criarRegistro({ status, espelho, medicoes });
    const s = { ts: '2026-10-20T12:00:00Z', sessao: 'VIVA', logada_desde: '2026-10-20T12:00:00Z', ultima_visita: '2026-10-20T12:00:00Z', visitas: 1, reentrou: false, cookie: 'segredo' };
    await Promise.all([r.publicar(s), r.publicar({ ...s, visitas: 2 })]);
    assert.equal(JSON.parse(await readFile(status)).visitas, 2);
    assert.equal(await readFile(status, 'utf8'), await readFile(espelho, 'utf8'));
    await r.registrar(s);
    await r.registrar({ ...s, ts: '2026-10-20T13:00:00Z', sessao: 'EXPIRADA', logada_desde: null });
    await r.registrar({ ...s, ts: '2026-10-20T14:00:00Z', logada_desde: '2026-10-20T14:00:00Z' });
    const resumo = await resumir(medicoes);
    assert.equal(resumo.length, 2); assert.equal(resumo[0].motivo, 'EXPIRADA'); assert.equal(resumo[1].fim, null);
    assert.ok(!(await readFile(medicoes, 'utf8')).includes('segredo'));
    assert.equal((await stat(medicoes)).mode & 0o777, 0o600);
  } finally { await rm(dir, { recursive: true, force: true }); }
});
