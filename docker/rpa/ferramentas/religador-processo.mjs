/** Recuperação local: nunca mata Chrome, nunca chama origem; SIGTERM só em atendente ocioso.
 * Revalida fila e identidade imediatamente antes do sinal. Não usa SIGKILL.
 */
import { readFile, readdir } from 'node:fs/promises';
import { dirname, join } from 'node:path';

export const ATENDENTES = {
  tjto: { script: '/app/tjto-atendente.mjs', status: '/dados/app/private/rpa/tjto/status.json', max: 360 },
  sigef: { script: '/estado/sigef-atendente/src/sigef/atendente.mjs', status: '/dados/app/rpa/sigef/fila/status.json', max: 120 },
  eproc_transporte: { script: '/app/ferramentas/eproc-transporte-atendente.mjs', status: '/dados/app/private/rpa/eproc-transporte/status.json', max: 180 },
  pje_transporte: { script: '/app/ferramentas/pje-transporte-atendente.mjs', status: '/dados/app/private/rpa/pje-transporte/status.json', max: 180 },
  ccc: { script: '/estado/ccc-atendente/ccc-atendente.mjs', status: '/dados/app/private/rpa/ccc/status.json', max: 120 },
  // PDPJ (18/11/2026): busca de processos por documento pela sessão gov.br do :90.
  // `argv` separa as duas instâncias do MESMO script (19/11/2026): sem ele, principal e reserva
  // vivas contavam como `duplicado` e nenhuma das duas era recuperada.
  pdpj: { script: '/app/pdpj-atendente.mjs', argv: ['--executar'], status: '/dados/app/private/rpa/pdpj/status.json', max: 360 },
  pdpjreserva: { script: '/app/pdpj-atendente.mjs', argv: ['--executar', '--instancia', 'reserva'], status: '/dados/app/private/rpa/pdpj/status-reserva.json', max: 360 },
  // Vigia do relogin das certidões eproc TJSP/TJSC (19/11/2026): sem fila de pedidos (`semFila`).
  // Certidão do MTE (19/11/2026): e-CNPJ no Chrome :93, modo perfil.
  mte: { script: '/estado/mte-atendente/atendente.mjs', status: '/dados/app/private/rpa/mte/status.json', max: 120 },
  cib: { script: '/estado/cib-atendente/atendente.mjs', status: '/dados/app/private/rpa/cib/status.json', max: 120 },
  // CCIR do Incra (25/12/2026): sem esta linha o religador do host adiava com `erro_inspecao` (28/12).
  ccir: { script: '/estado/ccir-atendente/atendente.mjs', status: '/dados/app/private/rpa/ccir/status.json', max: 120 },
  eproc_relogin: { script: '/estado/eproc-relogin/eproc-certidoes-relogar.mjs', argv: ['--vigiar'], status: '/dados/app/private/rpa/eproc-relogin/status.json', max: 900, semFila: true },
};

/** O processo é DESTE atendente: mesmo script e, quando a spec fixa, exatamente os mesmos argumentos. */
export const ehDoAtendente = (args, spec) => /(^|\/)node$/.test(args[0] ?? '') && args[1] === spec.script
  && (!spec.argv || args.slice(2).filter((a) => a !== '').join('\0') === spec.argv.join('\0'));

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
    if (ehDoAtendente(args, spec)) pids.push(Number(pid));
  }
  // Diretório inacessível não é fila vazia. Arquivos em atendimento também impedem reinício.
  const pedidos = spec.semFila ? [] : await readdir(join(dirname(spec.status), 'pedidos')).catch(e => {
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
