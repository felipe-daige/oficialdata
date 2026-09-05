import { config } from './config.js';

/**
 * Log com redação obrigatória.
 *
 * Nunca sai daqui: a senha, nem URL que carregue credencial em query string. A regra é dura porque
 * o log vai para `storage/logs`, que é lido, copiado e colado em conversa de suporte.
 */
const segredos = () => [config.onr.senha, config.token].filter((s) => typeof s === 'string' && s.length >= 4);

export const redigir = (valor) => {
  if (valor == null) return valor;

  if (typeof valor === 'string') {
    let saida = valor;
    for (const segredo of segredos()) {
      saida = saida.split(segredo).join('***');
    }
    // Credencial em query string some antes de virar linha. `accessTokenRIDigital` está na lista
    // por um motivo concreto: o portal passa a sessão para o app novo (`app.onr.org.br`) por um JWT
    // na URL, e esse JWT carrega nome, e-mail e **CPF** do titular da conta. Uma URL dessas colada
    // num chamado de suporte vaza dado pessoal e credencial na mesma linha.
    return saida.replace(
      /([?&](?:senha|password|pwd|token|hash|chave|accessToken[A-Za-z]*|access_token|jwt)=)[^&#\s]*/gi,
      '$1***',
    );
  }

  if (Array.isArray(valor)) return valor.map(redigir);

  if (typeof valor === 'object') {
    const saida = {};
    for (const [chave, v] of Object.entries(valor)) {
      saida[chave] = /senha|password|pwd|token|cookie|hash/i.test(chave) ? '***' : redigir(v);
    }
    return saida;
  }

  return valor;
};

const escrever = (nivel, mensagem, contexto = {}) => {
  const linha = {
    ts: new Date().toISOString(),
    nivel,
    msg: redigir(mensagem),
    ...redigir(contexto),
  };
  process.stdout.write(`${JSON.stringify(linha)}\n`);
};

export const log = {
  info: (m, c) => escrever('info', m, c),
  aviso: (m, c) => escrever('warning', m, c),
  erro: (m, c) => escrever('error', m, c),
};
