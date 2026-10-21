/** Ensaio opt-in em container isolado sem rede ou credenciais. */
import assert from 'node:assert/strict';
import { mkdir, writeFile, readFile } from 'node:fs/promises';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
const exec = promisify(execFile);
if (!process.argv.includes('--piloto-isolado')) throw Error('Somente em container isolado');
const raiz = '/tmp/infra-piloto';
await mkdir(raiz, { recursive: true, mode: 0o700 });
const m = { versao: 1, id: 'piloto', no: 'isolado', identidade: 'sem-conta', modo: 'persistente',
  sessao: 'sem_login', perfil: `${raiz}/perfis/piloto`, raiz_perfis: `${raiz}/perfis`,
  executavel: '/usr/bin/google-chrome', display: ':98', cdp: 'loopback',
  limite_tarefas: 1, reinicio_automatico: true, sandbox: 'container' };
await writeFile(`${raiz}/catalogo.json`, JSON.stringify({ no: 'isolado', estado: `${raiz}/estado`, instancias: [m] }));
const chamar = async acao => JSON.parse((await exec(process.execPath,
  ['/infra/cli.mjs', `${raiz}/catalogo.json`, 'piloto', acao], { timeout: 20000 })).stdout);
const cdp = async () => {
  for (let i = 0; i < 60; i++) {
    try {
      const porta = Number((await readFile(`${m.perfil}/DevToolsActivePort`, 'utf8')).split('\n')[0]);
      const r = await fetch(`http://127.0.0.1:${porta}/json/version`, { signal: AbortSignal.timeout(1000) });
      if (r.ok) return (await r.json()).Browser;
    } catch {}
    await new Promise(r => setTimeout(r, 250));
  }
  throw Error('CDP não respondeu');
};
try {
  assert.equal((await chamar('iniciar')).iniciado, true);
  const versao = await cdp();
  assert.equal((await chamar('iniciar')).motivo, 'JA_ATIVO');
  assert.equal((await chamar('observar')).funcional.estado, 'desconhecido');
  await writeFile(`${m.perfil}/prova-persistencia`, 'preservado');
  assert.equal((await chamar('parar')).parado, true);
  assert.equal((await chamar('iniciar')).iniciado, true);
  await cdp();
  assert.equal(await readFile(`${m.perfil}/prova-persistencia`, 'utf8'), 'preservado');
  assert.equal((await chamar('parar')).parado, true);
  console.log(JSON.stringify({ piloto: 'aprovado', versao, perfil_preservado: true, chamadas_externas: 0 }));
} finally { await chamar('parar').catch(() => undefined); }
