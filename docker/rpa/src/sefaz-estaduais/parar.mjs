/** Para só o atendente estadual desta release; nunca o Chrome ou o RPA principal. */
import { readFile } from 'node:fs/promises';
const dir = process.env.RPA_ESTADUAIS_ESTADO_DIR ?? '/estado/sefaz-estaduais';
try {
  const p = JSON.parse(await readFile(`${dir}/atendente-processo.json`, 'utf8'));
  if (!Number.isInteger(p.pid) || p.pid < 2 || typeof p.arquivo !== 'string'
    || !p.arquivo.includes('/sefaz-estaduais/') || !p.arquivo.endsWith('/src/sefaz-estaduais/servidor.mjs'))
    throw Error('IDENTIDADE_INVALIDA');
  const a = (await readFile(`/proc/${p.pid}/cmdline`, 'utf8')).split('\0');
  const inicio = (await readFile(`/proc/${p.pid}/stat`, 'utf8')).split(') ')[1].split(' ')[19];
  if (inicio !== p.inicio_ticks || !a.includes(p.arquivo)) throw Error('IDENTIDADE_DIVERGENTE');
  process.kill(p.pid, 'SIGTERM');
  console.log(JSON.stringify({ atendente_encerrando: true, chrome_preservado: true }));
} catch (e) {
  if (e.code !== 'ENOENT' && e.code !== 'ESRCH') {
    console.error('ENCERRAMENTO_RECUSADO_IDENTIDADE_NAO_CONFERIDA');process.exitCode = 2;
  }
}
