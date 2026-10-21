import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, mkdir, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { decidirRecuperacao, recuperar, inspecionar } from '../ferramentas/religador-processo.mjs';

const parado = { idade: 900, max: 360, pids: [123], pendentes: 0, ocupado: false };
test('não interrompe processo saudável, sessão em uso, fila ou duplicação', () => {
  for (const [mudanca, esperado] of [
    [{ idade: 10 }, 'recuperado'], [{ pendentes: 1 }, 'ocupado'],
    [{ ocupado: true }, 'ocupado'], [{ pids: [123, 124] }, 'duplicado'],
    [{ pids: [] }, 'ausente'],
  ]) assert.equal(decidirRecuperacao({ ...parado, ...mudanca }), esperado);
});
test('SIGTERM em processo vencido e ocioso; só libera relançamento depois de sair', async () => {
  let leituras = 0;
  const sinais = [];
  const resultado = await recuperar({}, {
    ler: async () => ++leituras < 3 ? parado : { ...parado, pids: [] },
    sinalizar: (...args) => sinais.push(args), dormir: async () => {},
  });
  assert.equal(resultado, 'parado');
  assert.deepEqual(sinais, [[123, 'SIGTERM']]);
});
test('pedido que chega entre leituras impede o sinal', async () => {
  let leituras = 0;
  assert.equal(await recuperar({}, {
    ler: async () => ({ ...parado, pendentes: leituras++ }),
    sinalizar: () => assert.fail('consulta em voo'), dormir: async () => {},
  }), 'ocupado');
});
test('processo que não encerra nunca recebe SIGKILL nem autoriza duplicação', async () => {
  const sinais = [];
  assert.equal(await recuperar({}, {
    ler: async () => parado, sinalizar: (...args) => sinais.push(args), dormir: async () => {},
  }), 'nao_encerrou');
  assert.deepEqual(sinais, [[123, 'SIGTERM']]);
});
test('ensaio real encerra apenas o Node descartável identificado no /proc', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'religador-teste-'));
  let filho;
  try {
    const script = join(dir, 'atendente.mjs');
    const status = join(dir, 'status.json');
    await mkdir(join(dir, 'pedidos'));
    await writeFile(status, JSON.stringify({ ts: Date.now() - 900000 }));
    await writeFile(script, 'process.on("SIGTERM", () => process.exit(0)); setInterval(() => {}, 1000); process.stdout.write("pronto\\n");');
    filho = spawn(process.execPath, [script], { stdio: ['ignore', 'pipe', 'inherit'] });
    await once(filho.stdout, 'data', { signal: AbortSignal.timeout(5000) });
    const spec = { script, status, max: 360 };
    assert.deepEqual((await inspecionar(spec)).pids, [filho.pid]);
    assert.equal(await recuperar(spec), 'parado');
    assert.deepEqual((await inspecionar(spec)).pids, []);
  } finally {
    filho?.kill('SIGTERM');
    await rm(dir, { recursive: true, force: true });
  }
});
