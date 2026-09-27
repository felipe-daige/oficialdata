import { lerConfig } from './config.js';
import { criarPool } from './db.js';
import { aplicarSchema, garantirParticao, TRIBUNAIS_INICIAIS } from './schema.js';
import { criarServidor } from './servidor-app.js';

/**
 * Boot do nó: config → schema (com espera pelo banco) → partições iniciais → porta.
 * O banco sobe junto no compose e demora alguns segundos a aceitar conexão.
 */
const log = (evento, extra = {}) => console.log(JSON.stringify({ evento, ...extra }));
const dorme = (ms) => new Promise((ok) => setTimeout(ok, ms));

const config = lerConfig();
const pool = criarPool(config.dbUrl);

for (let tentativa = 1; ; tentativa++) {
  try {
    await aplicarSchema(pool);
    break;
  } catch (e) {
    if (tentativa >= 30) throw e;
    log('banco-indisponivel', { tentativa, erro: e.code ?? e.message });
    await dorme(2000);
  }
}
for (const tribunal of TRIBUNAIS_INICIAIS) await garantirParticao(pool, tribunal);

criarServidor({ pool, token: config.token }).listen(config.porta, () =>
  log('juris-api-no-ar', { porta: config.porta, particoes: TRIBUNAIS_INICIAIS.length }),
);
