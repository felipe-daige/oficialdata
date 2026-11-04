/** Encerrar somente o processo AL identificado; docker exec não encaminha SIGTERM ao Node. */
import { readFile, readdir, access } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';
import { adquirirTravaAl } from './trava.mjs';
export async function pararAl({ base = '/estado/sefaz-al-api', ler = readFile, listar = readdir, existe = access, sinalizar = process.kill, travar = adquirirTravaAl } = {}) {
  const p = JSON.parse(await ler(base + '/processo/atendente-processo.json', 'utf8'));
  if (!Number.isInteger(p.pid) || p.pid < 2 || !/^\d+$/.test(p.inicio_ticks ?? '')
    || !/^\/estado\/sefaz-al-api\/releases\/[a-f0-9]{20}\/src\/sefaz-estaduais\/servidor\.mjs$/.test(p.arquivo ?? '')) throw Error('PROCESSO_AL_INVALIDO');
  const args = (await ler(`/proc/${p.pid}/cmdline`, 'utf8')).split('\0');
  const ticks = (await ler(`/proc/${p.pid}/stat`, 'utf8')).split(') ')[1].split(' ')[19];
  if (!args.includes(p.arquivo) || ticks !== p.inicio_ticks) throw Error('PROCESSO_AL_DIVERGENTE');
  const liberar = [];
  try {
    liberar.push(await travar(base + '/atos/navegador.lock'));
    for (const n of await listar(base + '/atos')) {
      if (!/^[a-f0-9]{64}$/.test(n)) continue;const lock = base + '/atos/' + n + '/operacao.lock';
      try { await existe(lock); } catch (e) { if (e.code === 'ENOENT') continue;throw e; }
      liberar.push(await travar(lock));
    }
    sinalizar(p.pid, 'SIGTERM');return { processo_al_encerrando: true, perfis_humanos_preservados: true };
  } finally { for (const f of liberar.reverse()) await f(); }
}
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) pararAl().then(r => console.log(JSON.stringify(r))).catch(e => {
  if (!['ESRCH', 'ENOENT'].includes(e.code)) { console.error('PARADA_AL_RECUSADA');process.exitCode = 2; }
});
