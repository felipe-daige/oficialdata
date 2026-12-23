/** Relatório local, somente leitura. Não importar config.js nem abrir navegador. */
import { lerResumosAl } from '../src/sefaz-al/arquivos.mjs';
import { tabularRecusasAl } from '../src/sefaz-al/enunciados.mjs';

const base = process.env.RPA_SEFAZ_AL_ATOS_DIR ?? '/estado/sefaz-al-api/atos';
function meiaNoiteSP(dia) {
  const ms = Date.parse(dia + 'T00:00:00-03:00');
  if (!Number.isFinite(ms) || new Date(ms).toISOString().slice(0, 10) !== dia) throw Error('DATA_AL_INVALIDA');
  return ms;
}
try {
  const [desde = '2026-12-09', ate, ...extras] = process.argv.slice(2);
  if (extras.length) throw Error('PARAMETROS_AL_INVALIDOS');
  const inicio = meiaNoiteSP(desde);
  const fim = ate === undefined ? Infinity : meiaNoiteSP(ate) + 86400000;
  const sessoes = await lerResumosAl(base, process.env.RPA_TOKEN, { inicio, fim });
  console.log(JSON.stringify({ desde, ate, resumos: sessoes.length, ...tabularRecusasAl(sessoes) }, null, 2));
} catch {
  console.error('RESUMOS_AL_NAO_CONFERIDOS');
  process.exitCode = 1;
}
