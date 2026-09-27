import { readFile } from 'node:fs/promises';

const ARQUIVO_SCHEMA = new URL('../sql/schema.sql', import.meta.url);

/** Os sete tribunais da fase inicial da spec. */
export const TRIBUNAIS_INICIAIS = ['stj', 'stf', 'tjsp', 'tjrj', 'tjmg', 'tjrs', 'tjpr'];

// O slug vira NOME de tabela interpolado (identificador não aceita parâmetro $1), então a lista
// branca é a única defesa contra injeção aqui.
const SLUG = /^[a-z][a-z0-9]{1,11}$/;

export const aplicarSchema = async (pool) => {
  await pool.query(await readFile(ARQUIVO_SCHEMA, 'utf8'));
};

export const garantirParticao = async (pool, tribunal) => {
  if (typeof tribunal !== 'string' || !SLUG.test(tribunal)) {
    throw new Error(`tribunal inválido: ${JSON.stringify(tribunal)}`);
  }
  await pool.query(
    `CREATE TABLE IF NOT EXISTS decisoes_${tribunal} PARTITION OF decisoes FOR VALUES IN ('${tribunal}')`,
  );
};

export const particoes = async (pool) => {
  const { rows } = await pool.query(`
    SELECT filha.relname AS nome
      FROM pg_inherits h
      JOIN pg_class filha ON filha.oid = h.inhrelid
      JOIN pg_class pai   ON pai.oid   = h.inhparent
     WHERE pai.relname = 'decisoes'
     ORDER BY 1`);
  return rows.map((r) => r.nome.replace(/^decisoes_/, ''));
};
