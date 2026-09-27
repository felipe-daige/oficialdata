/**
 * Configuração do nó de jurisprudência, lida do ambiente uma vez no boot.
 * Falta de variável obrigatória derruba o boot com o NOME dela — melhor não subir do que subir aberto.
 */
const TOKEN_MINIMO = 32;

export const lerConfig = (env = process.env) => {
  const obrigatoria = (nome) => {
    const valor = (env[nome] ?? '').trim();
    if (!valor) throw new Error(`${nome} não definida`);
    return valor;
  };

  const token = obrigatoria('JURIS_API_TOKEN');
  if (token.length < TOKEN_MINIMO) {
    throw new Error(`JURIS_API_TOKEN precisa de pelo menos ${TOKEN_MINIMO} caracteres`);
  }

  return {
    dbUrl: obrigatoria('JURIS_DB_URL'),
    token,
    porta: Number(env.JURIS_PORTA ?? 8080),
    brutoDir: (env.JURIS_BRUTO_DIR ?? '/dados/bruto').trim(),
  };
};
