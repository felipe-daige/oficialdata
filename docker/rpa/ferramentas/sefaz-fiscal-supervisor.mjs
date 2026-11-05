/** Infraestrutura apenas: não autentica, consulta, emite ou mantém sessão da origem. */
import { spawn } from 'node:child_process';
import { readFile, writeFile, stat, readdir } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';
const estado = '/tmp/sefaz-fiscal-runtime.json';
const pausa = ms => new Promise(r => setTimeout(r, ms));
export function chromeFiscalProprio(argv) {
  if (argv.some(x => x.startsWith('--type='))) return false;
  return argv.some(x => /^--user-data-dir=\/estado\/sefaz-sp\/autonomia-\d{8}(?:-\d+)?\/perfil$/.test(x)
    || /^--user-data-dir=\/tmp\/sefaz-se-[a-z-]+-perfil-[a-zA-Z0-9.-]+$/.test(x));
}
async function processo(pid) {
  try { return { inicio: (await readFile('/proc/' + pid + '/stat', 'utf8')).split(') ')[1].split(' ')[19],
    argv: (await readFile('/proc/' + pid + '/cmdline', 'utf8')).split('\0') }; } catch { return null; }
}
async function main() {
  if (process.argv.includes('--saude')) {
    const meta = JSON.parse(await readFile(estado)), p = await processo(meta.pid);
    if (!p || p.inicio !== meta.inicio || !p.argv.includes(':99') || !p.argv[0].endsWith('Xvfb')) throw Error('DISPLAY_FISCAL_INVALIDO');
    await stat('/tmp/.X11-unix/X99');return;
  }
  const x = spawn('Xvfb', [':99', '-screen', '0', '1440x1000x24', '-nolisten', 'tcp'], { stdio: 'ignore' });
  let encerrando = false, saiu = false;x.on('error', () => { saiu = true; });x.on('exit', () => { saiu = true;if (!encerrando) process.exit(1); });
  const parar = async () => {
    if (encerrando) return;encerrando = true;const chromes = [];
    for (const pid of await readdir('/proc')) {
      if (!/^\d+$/.test(pid)) continue;const p = await processo(pid);
      if (p && chromeFiscalProprio(p.argv)) { chromes.push([Number(pid), p.inicio]);try { process.kill(Number(pid), 'SIGTERM'); } catch {} }
    }
    for (let i = 0; i < 12; i++) {
      if (!(await Promise.all(chromes.map(async ([pid, inicio]) => (await processo(pid))?.inicio === inicio))).some(Boolean)) break;
      await pausa(250);
    }
    x.kill('SIGTERM');await pausa(150);process.exit(0);
  };
  process.on('SIGTERM', parar);process.on('SIGINT', parar);
  for (let i = 0; i < 40; i++) {
    if (saiu) throw Error('DISPLAY_FISCAL_NAO_INICIOU');
    try {
      await stat('/tmp/.X11-unix/X99');const p = await processo(x.pid);
      if (p) { await writeFile(estado, JSON.stringify({ pid: x.pid, inicio: p.inicio, pronto_em: new Date().toISOString(),
        natureza: 'PROCESSO_E_DISPLAY_NAO_AUTENTICACAO' }), { mode: 0o600 });return; }
    } catch {}
    await pausa(100);
  }
  throw Error('DISPLAY_FISCAL_TEMPO');
}
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href)
  main().catch(() => { console.error('INFRA_FISCAL_INDISPONIVEL');process.exit(1); });
