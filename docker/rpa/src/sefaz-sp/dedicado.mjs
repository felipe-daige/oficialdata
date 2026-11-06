/** Chrome persistente exclusivo do laboratório SP. Não autentica nem acessa a origem por si. */
import { mkdir, readFile, rename, realpath, open, chmod } from 'node:fs/promises';
import { spawn } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { join } from 'node:path';
import { adquirirTravaAl } from '../sefaz-al/trava.mjs';
export function conferirBaseDedicadoSp(base, display) {
  if (!/^\/estado\/sefaz-sp\/autonomia-\d{8}(?:-\d+)?$/.test(base) || !/^:1[0-8]\d$/.test(display)) throw Error('DIRETORIO_OU_DISPLAY_SP_RECUSADO');
  return { perfil: join(base, 'perfil'), lock: join(base, 'executor.lock') };
}
export function conferirChromeDedicadoSp(argv, perfil) {
  return argv.includes('--user-data-dir=' + perfil) && argv.includes('--remote-debugging-port=0')
    && argv.includes('--remote-debugging-address=127.0.0.1') && !argv.some(x => x.startsWith('--type='));
}
export function conferirEndpointDedicadoSp(arquivo, versao) {
  const [numero, caminho] = arquivo.trim().split('\n'), porta = Number(numero);
  if (!Number.isInteger(porta) || porta < 1024 || porta > 65535 || !/^\/devtools\/browser\/[a-f0-9-]+$/.test(caminho ?? '')) return false;
  try {
    const u = new URL(versao.webSocketDebuggerUrl);
    return u.protocol === 'ws:' && ['127.0.0.1', 'localhost', '[::1]'].includes(u.hostname)
      && Number(u.port) === porta && u.pathname === caminho && !u.username && !u.password && !u.search && !u.hash;
  } catch { return false; }
}
/** PID com outro início é processo novo: nunca matá-lo ou tomar sua conexão. */
export function processoRegistradoSp(meta, atual, conferir) {
  if (!atual || ['Z', 'X'].includes(atual.estado) || atual.inicio !== meta.inicio) return false;
  if (!conferir(atual.argv)) throw Error('PROCESSO_SP_IDENTIDADE_DIVERGENTE');
  return true;
}
async function processo(pid) {
  try {
    const stat = await readFile(`/proc/${pid}/stat`, 'utf8');
    const campos = stat.split(') ')[1].split(' ');
    return { inicio: campos[19], estado: campos[0], argv: (await readFile(`/proc/${pid}/cmdline`, 'utf8')).split('\0') };
  } catch (e) { if (e.code === 'ENOENT' || e.code === 'ESRCH') return null;throw e; }
}
async function metadados(path) { try { return JSON.parse(await readFile(path, 'utf8')); } catch (e) { if (e.code === 'ENOENT') return null;throw e; } }
async function salvar(base, nome, valor) {
  const tmp = join(base, nome + '.' + randomUUID() + '.tmp'), f = await open(tmp, 'wx', 0o600);
  try { await f.writeFile(JSON.stringify(valor));await f.sync(); } finally { await f.close(); }
  await rename(tmp, join(base, nome));const d = await open(base, 'r');try { await d.sync(); } finally { await d.close(); }
}
const esperar = ms => new Promise(r => setTimeout(r, ms));
export async function comChromeDedicadoSp({ base, display = ':108', executar, conectar } = {}) {
  const { perfil, lock } = conferirBaseDedicadoSp(base, display);
  if (typeof executar !== 'function') throw Error('OPERACAO_SP_AUSENTE');
  await mkdir(base, { recursive: true, mode: 0o700 });
  if (await realpath(base) !== base) throw Error('BASE_SP_SYMLINK_RECUSADA');
  await chmod(base, 0o700);
  const liberar = await adquirirTravaAl(lock);let browser;
  try {
    await mkdir(perfil, { recursive: true, mode: 0o700 });if (await realpath(perfil) !== perfil) throw Error('PERFIL_SP_SYMLINK_RECUSADO');
    await chmod(perfil, 0o700);
    let x = await metadados(join(base, 'xvfb.json')), px = x ? await processo(x.pid) : null;
    if (px && !processoRegistradoSp(x, px, a => a[0].endsWith('Xvfb') && a.includes(display))) px = null;
    if (!px) {
      try { await readFile('/tmp/.X' + display.slice(1) + '-lock');throw Error('DISPLAY_SP_JA_OCUPADO'); } catch (e) { if (e.code !== 'ENOENT') throw e; }
      const fd = await open(join(base, 'xvfb.log'), 'a', 0o600);
      const p = spawn('Xvfb', [display, '-screen', '0', '1440x1000x24', '-nolisten', 'tcp'], { detached: true, stdio: ['ignore', fd.fd, fd.fd] });p.unref();await fd.close();
      await esperar(400);px = await processo(p.pid);if (!px) throw Error('DISPLAY_SP_NAO_INICIOU');
      x = { pid: p.pid, inicio: px.inicio, display };await salvar(base, 'xvfb.json', x);
    }
    let m = await metadados(join(base, 'chrome.json')), pc = m ? await processo(m.pid) : null;
    if (pc && !processoRegistradoSp(m, pc, a => conferirChromeDedicadoSp(a, perfil))) pc = null;
    if (!pc) {
      const fd = await open(join(base, 'chrome.log'), 'a', 0o600);
      const p = spawn('/usr/bin/google-chrome', ['--user-data-dir=' + perfil, '--remote-debugging-port=0', '--remote-debugging-address=127.0.0.1',
        '--no-sandbox', '--disable-dev-shm-usage', '--no-first-run', '--no-default-browser-check', '--window-size=1440,1000', '--lang=pt-BR', 'about:blank'],
      { env: { ...process.env, DISPLAY: display }, detached: true, stdio: ['ignore', fd.fd, fd.fd] });p.unref();await fd.close();
      await esperar(600);pc = await processo(p.pid);if (!pc) throw Error('CHROME_SP_NAO_INICIOU');
      m = { pid: p.pid, inicio: pc.inicio, perfil, criado_em: new Date().toISOString() };await salvar(base, 'chrome.json', m);
    }
    let porta;
    for (let i = 0; i < 60; i++) {
      try { const arquivo = await readFile(join(perfil, 'DevToolsActivePort'), 'utf8'), p = Number(arquivo.split('\n')[0]);
        if (Number.isInteger(p) && p >= 1024 && p <= 65535) {
          const r = await fetch(`http://127.0.0.1:${p}/json/version`, { signal: AbortSignal.timeout(1000) });
          if (r.ok && conferirEndpointDedicadoSp(arquivo, await r.json())) { porta = p;break; }
        } } catch {}
      await esperar(200);
    }
    if (!porta) throw Error('CDP_SP_INDISPONIVEL');
    const atual = await processo(m.pid);if (!atual || atual.inicio !== m.inicio || !conferirChromeDedicadoSp(atual.argv, perfil)) throw Error('CHROME_SP_MUDOU');
    const connect = conectar ?? (async url => (await import('puppeteer-core')).default.connect({ browserURL: url, defaultViewport: null, protocolTimeout: 30000 }));
    browser = await connect(`http://127.0.0.1:${porta}`);
    return await executar(browser, { ...m, display, porta, perfil_compartilhado: false });
  } finally { try { await browser?.disconnect(); } finally { await liberar(); } }
}
