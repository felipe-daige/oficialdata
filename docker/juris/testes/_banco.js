import { criarPool } from '../src/db.js';

/**
 * Pool do banco de TESTE, com o schema zerado. Recusa qualquer banco que não seja `juris_test` —
 * o DROP abaixo no banco `juris` apagaria o acervo coletado.
 *
 * A guarda confere o banco CONECTADO (`current_database()`), não o texto da URL: um parâmetro como
 * `?application_name=/juris_test` enganaria um regex e o DROP cairia na produção, como superusuário.
 */
export const poolTeste = async () => {
  const url = process.env.JURIS_DB_URL_TESTE ?? '';
  if (!url) throw new Error('JURIS_DB_URL_TESTE ausente — recuso rodar fora do juris_test');
  const pool = criarPool(url);
  const { rows } = await pool.query('SELECT current_database() AS banco');
  if (rows[0].banco !== 'juris_test') {
    await pool.end();
    throw new Error(`conectado em ${rows[0].banco}, não em juris_test — recuso rodar`);
  }
  await pool.query('DROP SCHEMA IF EXISTS public CASCADE; CREATE SCHEMA public;');
  return pool;
};
