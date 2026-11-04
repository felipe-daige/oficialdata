/** Ensaio opt-in: mede o que a pref de depuração remota consentida faz num Chrome REAL.
 *
 * Reproduz o contraste de 04/11/2026 que isolou a causa: mesmo binário, mesmos argumentos,
 * SEM `--remote-debugging-port`; a única variável é a pref no `Local State`.
 * Esperado — sem pref: nenhum `DevToolsActivePort`, nenhuma porta. Com pref: arquivo com
 * porta + GUID, porta em LISTEN, `/json/*` ainda 404 e o WebSocket aguardando consentimento
 * humano (sem humano no display descartável, ele estoura o teto — e isso é o certo).
 *
 * Não usa rede externa, credencial, solver nem perfil de produção.
 * Uso: node testes/cdp-consentir-real.mjs --piloto-isolado [--display :77]
 */
import assert from 'node:assert/strict';
import { mkdir, readFile, rm } from 'node:fs/promises';
import { spawn } from 'node:child_process';
import { consentirPerfil } from '../ferramentas/cdp-consentir-perfil.mjs';

if (!process.argv.includes('--piloto-isolado')) throw Error('Somente em container isolado');
const display = process.argv[process.argv.indexOf('--display') + 1]?.startsWith(':')
  ? process.argv[process.argv.indexOf('--display') + 1] : ':77';
const raiz = '/tmp/cdp-consentir-piloto';
const EXECUTAVEL = '/usr/bin/google-chrome';

const dormir = ms => new Promise(r => setTimeout(r, ms));
const xvfb = spawn('Xvfb', [display, '-screen', '0', '1280x900x24'], { stdio: 'ignore', detached: true });
await dormir(2000);

const abrir = async (perfil) => {
  const filho = spawn(EXECUTAVEL, [
    '--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage',
    '--no-first-run', '--no-default-browser-check', `--user-data-dir=${perfil}`,
    '--window-size=1280,900', '--lang=pt-BR', 'about:blank',
  ], { env: { ...process.env, DISPLAY: display }, detached: true, stdio: 'ignore' });
  filho.unref();
  for (let i = 0; i < 24; i++) {
    try { return { filho, endpoint: (await readFile(`${perfil}/DevToolsActivePort`, 'utf8')).trim().split('\n') }; }
    catch (e) { if (e.code !== 'ENOENT') throw e; }
    await dormir(500);
  }
  return { filho, endpoint: null };
};
const escutando = async (porta) => {
  const hex = porta.toString(16).toUpperCase().padStart(4, '0');
  return (await readFile('/proc/net/tcp', 'utf8')).split('\n')
    .some(l => l.includes(`:${hex} 00000000:0000 0A`));
};

const braco = async (nome, comPref) => {
  const perfil = `${raiz}/${nome}/perfil`;
  await rm(`${raiz}/${nome}`, { recursive: true, force: true });
  await mkdir(perfil, { recursive: true, mode: 0o700 });
  if (comPref) {
    const r = await consentirPerfil({ perfil });
    assert.equal(r.alterado, true, 'a pref precisa ter sido gravada antes do Chrome subir');
  }
  const { filho, endpoint } = await abrir(perfil);
  try { return { endpoint, listen: endpoint ? await escutando(Number(endpoint[0])) : false }; }
  finally { try { process.kill(-filho.pid, 'SIGTERM'); } catch { try { process.kill(filho.pid, 'SIGTERM'); } catch {} } await dormir(2000); }
};

try {
  const sem = await braco('sem-pref', false);
  assert.equal(sem.endpoint, null, 'sem a pref o Chrome NÃO pode escrever DevToolsActivePort');

  const com = await braco('com-pref', true);
  assert.ok(com.endpoint, 'com a pref o Chrome precisa escrever DevToolsActivePort');
  const [porta, caminho] = com.endpoint;
  assert.match(caminho, /^\/devtools\/browser\/[A-Za-z0-9-]+$/, 'endpoint WebSocket malformado');
  assert.ok(Number(porta) >= 1024, 'porta fora da faixa');
  assert.equal(com.listen, true, `porta ${porta} deveria estar em LISTEN`);
  console.log(JSON.stringify({ sem_pref: 'sem porta', com_pref: { porta: Number(porta), listen: true } }));
} finally {
  try { process.kill(-xvfb.pid, 'SIGTERM'); } catch { try { process.kill(xvfb.pid, 'SIGTERM'); } catch {} }
  await rm(raiz, { recursive: true, force: true });
}
