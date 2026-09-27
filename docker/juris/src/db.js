import pg from 'pg';

/**
 * Pool do banco `juris`. O timeout de conexão curto é de propósito: `/saude` com banco fora do ar
 * tem de responder 503 em segundos, não pendurar o chamador.
 */
export const criarPool = (url) =>
  new pg.Pool({ connectionString: url, max: 5, connectionTimeoutMillis: 3000 });
