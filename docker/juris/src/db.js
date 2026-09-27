import pg from 'pg';

/**
 * Pool do banco `juris`. O timeout de conexão curto é de propósito: `/saude` com banco fora do ar
 * tem de responder 503 em segundos, não pendurar o chamador.
 *
 * 🔴 O ouvinte de 'error' é obrigatório: quando o banco derruba uma conexão OCIOSA (restart, OOM,
 * pg_terminate_backend), o pg-pool reemite o erro no pool, e EventEmitter sem ouvinte mata o
 * processo inteiro. Com ele, a conexão morta sai do pool e a próxima consulta abre outra.
 */
export const criarPool = (url) => {
  const pool = new pg.Pool({ connectionString: url, max: 5, connectionTimeoutMillis: 3000 });
  pool.on('error', (e) => console.error(JSON.stringify({ evento: 'pool-erro', erro: e.code ?? e.message })));
  return pool;
};
