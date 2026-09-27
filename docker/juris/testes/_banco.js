import { criarPool } from '../src/db.js';

/**
 * Pool do banco de TESTE, com o schema zerado. Recusa qualquer banco que não seja `juris_test` —
 * o DROP abaixo no banco `juris` apagaria o acervo coletado.
 */
export const poolTeste = async () => {
  const url = process.env.JURIS_DB_URL_TESTE ?? '';
  if (!/\/juris_test(\?|$)/.test(url)) {
    throw new Error('JURIS_DB_URL_TESTE ausente ou fora do banco juris_test — recuso rodar');
  }
  const pool = criarPool(url);
  await pool.query('DROP SCHEMA IF EXISTS public CASCADE; CREATE SCHEMA public;');
  return pool;
};
