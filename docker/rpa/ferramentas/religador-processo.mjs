/** Recuperação local: nunca mata Chrome, nunca chama origem; SIGTERM só em atendente ocioso.
 * Revalida fila e identidade imediatamente antes do sinal. Não usa SIGKILL.
 */
import { readFile, readdir } from 'node:fs/promises';
import { dirname, join } from 'node:path';

export const ATENDENTES = {
  tjto: { script: '/app/tjto-atendente.mjs', status: '/dados/app/private/rpa/tjto/status.json', max: 360 },
  sigef: { script: '/estado/sigef-atendente/src/sigef/atendente.mjs', status: '/dados/app/rpa/sigef/fila/status.json', max: 120 },
  eproc_transporte: { script: '/app/ferramentas/eproc-transporte-atendente.mjs', status: '/dados/app/private/rpa/eproc-transporte/status.json', max: 180 },
  ccc: { script: '/estado/ccc-atendente/atendente.mjs', status: '/dados/app/private/rpa/ccc/status.json', max: 120 },
};

export function decidirRecuperacao({ idade, max, pids, pendentes, ocupado }) {
  if (idade !== null && idade <= max) return 'recuperado';
  if (pids.length > 1) return 'duplicado';
  if (pids.length === 0) return 'ausente';
  if (pendentes || ocupado) return 'ocupado';
  return 'parar';
}

export async function inspecionar(spec, { proc = '/proc', agora = Date.now() } = {}) {
  let status = {};
  try { status = JSON.parse(await readFile(spec.status, 'utf8')); }
  catch (e) { if (e.code !== 'ENOENT' && !(e instanceof SyntaxError)) throw e; }
  const ts = typeof status.ts === 'number' ? status.ts : Date.parse(status.ts);
  const idade = Number.isFinite(ts) && ts > 0 && ts <= agora ? (agora - ts) / 1000 : null;
  const pids = [];
  for (const pid of await readdir(proc)) {
    if (!/^\d+$/.test(pid)) continue;
    const args = (await readFile(join(proc, pid, 'cmdline'), 'utf8').catch(() => '')).split('\0');
    if (/(^|\/)node$/.test(args[0]) && args[1] === spec.script) pids.push(Number(pid));
  }
  // Diretório inacessível não é fila vazia. Arquivos em atendimento também impedem reinício.
  const pedidos = await readdir(join(dirname(spec.status), 'pedidos')).catch(e => {
    if (e.code === 'ENOENT' && pids.length === 0) return [];
    throw e;
  });
  return { idade, max: spec.max, pids, pendentes: pedidos.length, ocupado: Boolean(status.ocupado || status.sessoes) };
}

export async function recuperar(spec, { ler = inspecionar, sinalizar = process.kill, dormir = ms => new Promise(r => setTimeout(r, ms)) } = {}) {
  let estado = await ler(spec);
  let decisao = decidirRecuperacao(estado);
  if (decisao !== 'parar') return decisao;
  const pid = estado.pids[0];
  // Uma consulta ou outro processo pode ter aparecido desde a primeira leitura.
  estado = await ler(spec);
  decisao = decidirRecuperacao(estado);
  if (decisao !== 'parar' || estado.pids[0] !== pid) return decisao === 'parar' ? 'mudou' : decisao;
  try { sinalizar(pid, 'SIGTERM'); } catch (e) { if (e.code !== 'ESRCH') throw e; }
  for (let i = 0; i < 20; i++) {
    await dormir(500);
    estado = await ler(spec);
    if (!estado.pids.length) return 'parado';
    if (estado.pids.some(p => p !== pid)) return 'mudou';
  }
  return 'nao_encerrou';
}

if (process.argv.includes('--recuperar')) {
  const nome = process.argv[process.argv.indexOf('--recuperar') + 1];
  if (!ATENDENTES[nome]) throw Error('Atendente desconhecido');
  console.log(await recuperar(ATENDENTES[nome]));
}
