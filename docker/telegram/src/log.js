/**
 * Log de linha única, com REDAÇÃO. Espelha `docker/rpa/src/log.js` no princípio: o que passa por
 * aqui inclui a string de sessão e o hash da API, e log é o lugar mais fácil de vazar credencial.
 */
const SEGREDOS = ['apiHash', 'senha', 'senha2fa', 'sessao', 'token', 'webhookToken', 'codigo'];

const redigir = (valor) => {
  if (valor === null || typeof valor !== 'object') return valor;
  if (Array.isArray(valor)) return valor.map(redigir);

  return Object.fromEntries(
    Object.entries(valor).map(([k, v]) => [
      k,
      SEGREDOS.some((s) => k.toLowerCase().includes(s.toLowerCase())) ? '[redigido]' : redigir(v),
    ]),
  );
};

export const log = (nivel, mensagem, dados = {}) => {
  process.stdout.write(
    `${JSON.stringify({ ts: new Date().toISOString(), nivel, mensagem, ...redigir(dados) })}\n`,
  );
};
