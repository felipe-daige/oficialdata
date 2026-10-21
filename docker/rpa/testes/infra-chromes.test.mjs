import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, mkdir, writeFile, rm, symlink, stat } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { fileURLToPath } from 'node:url';
import { validarManifesto, validarCatalogo, decidirRecuperacao, sinalPublico } from '../infra/contrato.mjs';
import { GestorChrome } from '../infra/gestor.mjs';
import { observarLocal } from '../infra/saude.mjs';
const base = {
  versao: 1, id: 'ministerio', no: 'rpa-principal', identidade: 'conta-operacao',
  modo: 'persistente', sessao: 'sem_login', perfil: '/estado/chromes/ministerio',
  raiz_perfis: '/estado/chromes', executavel: '/usr/bin/google-chrome', display: ':99',
  cdp: 'loopback', limite_tarefas: 1, reinicio_automatico: true,
};
test('sonda não conecta no Chrome consentido ou ausente e rejeita porta reciclada', async () => {
  const deps = { processos: async () => [{ pid: 123 }], ler: async () => '9222\n/devtools/browser/correto',
    requisitar: async () => ({ ok: true, json: async () => ({ webSocketDebuggerUrl: 'ws://127.0.0.1:9222/devtools/browser/outro' }) }) };
  assert.equal((await observarLocal(base, deps)).cdp, 'falha');
  assert.equal((await observarLocal({ ...base, cdp: 'consentido' }, {
    ...deps, requisitar: () => assert.fail('não pedir consentimento'),
  })).cdp, 'desconhecido');
  assert.equal((await observarLocal(base, {
    ...deps, processos: async () => [], ler: () => assert.fail('perfil fechado'),
  })).processo, 'ausente');
  assert.equal((await observarLocal(base, { ...deps, requisitar: async () => ({
    ok: true, json: async () => ({ webSocketDebuggerUrl: 'ws://127.0.0.1:9222/devtools/browser/correto' }),
  }) })).cdp, 'ok');
});
test('contrato recusa escape de perfil, duplicação, CDP remoto e reinício externo', () => {
  assert.equal(validarManifesto(base).id, base.id);
  for (const patch of [
    { perfil: '/estado/chromes/../roubado' }, { perfil: '/tmp/perfil' },
    { cdp: 'publico' }, { modo: 'externo' }, { limite_tarefas: 0 },
  ]) assert.throws(() => validarManifesto({ ...base, ...patch }));
  assert.throws(() => validarCatalogo([base, { ...base, id: 'outro' }]), /compartilhado/);
});
test('processo e CDP vivos não viram prova funcional; prova vencida e futura recusadas', () => {
  const agora = Date.now(), s = { processo: 'vivo', cdp: 'ok', sessao: 'ativa', cookie: 'segredo' };
  for (const p of [null,
    { nivel: 'consulta', estado: 'ok', aferido_em: new Date(agora - 2000), valido_ate: new Date(agora - 1) },
    { nivel: 'consulta', estado: 'ok', aferido_em: new Date(agora + 2000), valido_ate: new Date(agora + 4000) },
  ]) assert.equal(sinalPublico(base, s, p, agora).funcional.estado, 'desconhecido');
  const sinal = sinalPublico(base, s, {
    nivel: 'formulario', estado: 'ok', aferido_em: new Date(agora - 1).toISOString(),
    valido_ate: new Date(agora + 10000).toISOString(), token: 'segredo',
  }, agora);
  assert.equal(sinal.funcional.nivel, 'formulario');
  assert.ok(!JSON.stringify(sinal).includes('segredo'));
});
test('recuperação respeita tarefas, humano, cooldown e circuito', () => {
  const agora = Date.now();
  for (const [estado, esperado] of [
    [{ leases: 1 }, 'EM_USO'], [{ sessao: 'expirada' }, 'AGUARDANDO_INTERVENCAO_HUMANA'],
    [{ duplicado: true }, 'CONFLITO_DE_PERFIL'],
    [{ falhas: 6, ultima_tentativa: agora - 3600000 }, 'COOLDOWN'],
    [{ falhas: 6, ultima_tentativa: agora - 22000000 }, 'INICIAR'],
    [{ processo: 'vivo', cdp: 'ok' }, 'OBSERVAR_PROVA_FUNCIONAL'],
  ]) assert.equal(decidirRecuperacao(base, { processo: 'ausente', ...estado }, agora), esperado);
  assert.equal(decidirRecuperacao(base, {}, agora), 'ESTADO_DESCONHECIDO');
});
test('perfis privados, leases por processo e recusa de symlink', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'infra-chrome-'));
  try {
    const m = { ...base, raiz_perfis: join(dir, 'perfis'), perfil: join(dir, 'perfis', 'ministerio') };
    const g = new GestorChrome(m, join(dir, 'estado'));
    await g.preparar();
    assert.equal((await stat(m.perfil)).mode & 0o777, 0o700);
    const { lease } = await g.adquirir(process.pid);
    await assert.rejects(g.adquirir(process.pid), /CAPACIDADE/);
    await assert.rejects(g.parar(), /em uso/);
    assert.deepEqual(await g.liberar(lease, process.pid), { liberada: true });
    assert.deepEqual(await g.leases(), {});
    await mkdir(join(dir, 'outro'));
    await symlink(join(dir, 'outro'), join(m.raiz_perfis, 'symlink'));
    await assert.rejects(new GestorChrome({ ...m, perfil: join(m.raiz_perfis, 'symlink') }, g.estado).preparar(), /Perfil/);
  } finally { await rm(dir, { recursive: true, force: true }); }
});
test('Chrome humano ou externo nunca é encerrado pelo gestor comum', async () => {
  await assert.rejects(new GestorChrome({ ...base, sessao: 'humana' }, '/nao-usado').parar(), /coordenada/);
  const externo = new GestorChrome({ ...base, modo: 'externo', reinicio_automatico: false }, '/nao-usado');
  await assert.rejects(externo.iniciar(), /somente observação/);
  await assert.rejects(externo.parar(), /coordenada/);
});

test('CLI/flock: concorrência, lease, parada e perfil sobrevivendo a relançamento', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'infra-cli-'));
  const cli = fileURLToPath(new URL('../infra/cli.mjs', import.meta.url));
  const exec = promisify(execFile);
  let pid;
  try {
    const fake = join(dir, 'browser');
    await writeFile(fake, `#!${process.execPath}
process.on('SIGTERM', () => process.exit(0));
setInterval(() => {}, 1000);
`, { mode: 0o700 });
    const m = { ...base, executavel: fake, raiz_perfis: join(dir, 'perfis'), perfil: join(dir, 'perfis', 'ministerio') };
    const catalogo = join(dir, 'catalogo.json');
    const outro = { ...m, id: 'outro', perfil: join(m.raiz_perfis, 'outro') };
    await writeFile(catalogo, JSON.stringify({ no: m.no, limite_instancias: 1, estado: join(dir, 'estado'), instancias: [m, outro] }));
    const chamar = async (acao, lease = '') => {
      const { stdout } = await exec(process.execPath, [cli, catalogo, m.id, acao, lease, '', String(process.pid)], { timeout: 15000 });
      return JSON.parse(stdout);
    };
    const inicios = await Promise.all([chamar('iniciar'), chamar('iniciar')]);
    assert.equal(inicios.filter(x => x.iniciado).length, 1);
    pid = inicios.find(x => x.iniciado).pid;
    const concorrente = await exec(process.execPath, [cli, catalogo, 'outro', 'iniciar'], { timeout: 15000 });
    assert.equal(JSON.parse(concorrente.stdout).motivo, 'CAPACIDADE_DO_NO');
    await writeFile(join(m.perfil, 'marca-persistencia'), 'preservar');
    assert.equal((await chamar('observar')).funcional.estado, 'desconhecido');
    const { lease } = await chamar('adquirir');
    await assert.rejects(chamar('parar'), /em uso/);
    assert.deepEqual(await chamar('pausar-humano'), { estado: 'DRENANDO', tarefas: 1 });
    await assert.rejects(chamar('adquirir'), /INTERVENCAO_HUMANA/);
    await assert.rejects(chamar('retomar-humano'), /TAREFAS_EM_ANDAMENTO/);
    await chamar('liberar', lease);
    assert.deepEqual(await chamar('pausar-humano'), { estado: 'PRONTO_PARA_HUMANO', tarefas: 0 });
    assert.equal((await chamar('supervisionar')).decisao, 'AGUARDANDO_INTERVENCAO_HUMANA');
    await assert.rejects(chamar('iniciar'), /INTERVENCAO_HUMANA/);
    await assert.rejects(chamar('parar'), /INTERVENCAO_HUMANA/);
    assert.deepEqual(await chamar('retomar-humano'), { retomado: true });
    assert.equal((await chamar('parar')).parado, true);
    pid = null;
    assert.equal((await stat(join(m.perfil, 'marca-persistencia'))).isFile(), true);
    const novo = await chamar('iniciar'); pid = novo.pid;
    assert.equal(novo.iniciado, true);
    assert.equal((await chamar('parar')).parado, true); pid = null;
    const supervisao = await chamar('supervisionar');
    assert.equal(supervisao.decisao, 'INICIAR');
    pid = supervisao.resultado.pid;
    assert.equal((await chamar('parar')).parado, true); pid = null;
    assert.equal((await chamar('supervisionar')).decisao, 'COOLDOWN');
  } finally {
    if (pid) { try { process.kill(pid, 'SIGTERM'); } catch {} }
    await rm(dir, { recursive: true, force: true });
  }
});
