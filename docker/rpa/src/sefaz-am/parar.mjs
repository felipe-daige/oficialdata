/** Docker exec nao encaminha necessariamente SIGTERM: parar apenas o Node AM identificado. */
import { readFile, readdir, access } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';
export async function pararAm({ raiz = '/estado/sefaz-am-api', ler = readFile, listar = readdir,
  existe = access, sinalizar = process.kill } = {}) {
  const p = JSON.parse(await ler(raiz + '/atendente/atendente-processo.json', 'utf8'));
  if (!Number.isInteger(p.pid) || p.pid < 2 || !/^\d+$/.test(p.inicio_ticks ?? '')
    || !/^\/estado\/sefaz-am-api\/releases\/[a-f0-9]{16}\/src\/sefaz-estaduais\/servidor\.mjs$/.test(p.arquivo ?? '')) throw Error('IDENTIDADE_AM_INVALIDA');
  const a = (await ler(`/proc/${p.pid}/cmdline`, 'utf8')).split('\0');
  const ticks = (await ler(`/proc/${p.pid}/stat`, 'utf8')).split(') ')[1].split(' ')[19];
  if (ticks !== p.inicio_ticks || !a.includes(p.arquivo)) throw Error('IDENTIDADE_AM_DIVERGENTE');
  const arquivos = async dir => { try { return await listar(dir); } catch (e) { if (e.code === 'ENOENT') return [];throw e; } };
  for (const n of await arquivos(raiz + '/atendente/pedidos')) {
    if (!n.endsWith('.json')) continue;
    if (JSON.parse(await ler(raiz + '/atendente/pedidos/' + n, 'utf8')).estado === 'RESERVADO') throw Error('ATO_AM_EM_ANDAMENTO');
  }
  for (const n of await arquivos(raiz + '/atos')) {
    if (!/^[a-f0-9]{64}$/.test(n)) continue;
    try { await existe(raiz + '/atos/' + n + '/recuperacao.lock');throw Error('RECUPERACAO_AM_EM_ANDAMENTO'); }
    catch (e) { if (e.code !== 'ENOENT') throw e; }
  }
  sinalizar(p.pid, 'SIGTERM');
  return { atendente_am_encerrando: true, perfis_humanos_preservados: true };
}
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  pararAm().then(r => console.log(JSON.stringify(r))).catch(e => {
    if (!['ENOENT', 'ESRCH'].includes(e.code)) { console.error('PARADA_AM_RECUSADA_IDENTIDADE_OU_OPERACAO');process.exitCode = 2; }
  });
}
