/**
 * TRÊS ESTADOS, NUNCA DOIS — a invariante 1 da camada.
 *
 * `SUCESSO` exige marcador POSITIVO na página. `VAZIO` exige o texto EXPLÍCITO de "nenhuma
 * ocorrência". Qualquer outra coisa é `FALHA`.
 *
 * O default é FALHA de propósito: tela quebrada virando "nada consta" é o defeito mais caro deste
 * produto — sai num laudo patrimonial que o advogado leva para execução.
 */
export const ESTADO = Object.freeze({
  SUCESSO: 'SUCESSO',
  VAZIO: 'VAZIO',
  FALHA: 'FALHA',
});

/** Códigos de falha. Nomeados porque o Laravel decide o que fazer a partir deles, não da mensagem. */
export const CODIGO = Object.freeze({
  CREDENCIAL_AUSENTE: 'CREDENCIAL_AUSENTE',
  CREDENCIAL_INCOMPATIVEL: 'CREDENCIAL_INCOMPATIVEL',
  CREDENCIAL_RECUSADA: 'CREDENCIAL_RECUSADA',
  CAPTCHA_VISIVEL: 'CAPTCHA_VISIVEL',
  // A origem RECUSOU a resposta do captcha (OCR errou). É recuperável: pega um desafio novo e
  // tenta de novo. Separado de CAPTCHA_VISIVEL de propósito — aquele exige humano e repetir piora;
  // este é o caminho normal de um OCR que às vezes erra, e o provider tem um teto de tentativas.
  CAPTCHA_RECUSADO: 'CAPTCHA_RECUSADO',
  // Desafio anti-bot da BORDA (F5 BIG-IP no TJMG), que o navegador resolve sozinho com JavaScript.
  // Separado de CAPTCHA_VISIVEL de propósito: aquele exige um humano e repetir piora; este é
  // recuperável e repetir normalmente passa. Confundir os dois manda parar o produto por um
  // desafio que se resolve sozinho.
  DESAFIO_ANTIBOT: 'DESAFIO_ANTIBOT',
  SELETOR_AUSENTE: 'SELETOR_AUSENTE',
  FORMA_INESPERADA: 'FORMA_INESPERADA',
  SESSAO_EXPIRADA: 'SESSAO_EXPIRADA',
  // Portal fora do ar por decisão DELES (página de manutenção). É recuperável e não é defeito
  // nosso — sem este código, a queda chega como 'seletor sumiu' e manda caçar bug que não existe.
  FONTE_EM_MANUTENCAO: 'FONTE_EM_MANUTENCAO',
  TIMEOUT: 'TIMEOUT',
  NAVEGADOR: 'NAVEGADOR',
  DESCONHECIDO: 'DESCONHECIDO',
});

/**
 * Falha classificada. `recuperavel = false` significa "não tente de novo sozinho" — é o caso do
 * captcha e da credencial incompatível: repetir só piora (mais falha de senha, mais captcha).
 */
export class FalhaRpa extends Error {
  constructor(codigo, mensagem, { recuperavel = false, contexto = {} } = {}) {
    super(mensagem);
    this.name = 'FalhaRpa';
    this.codigo = codigo;
    this.estado = ESTADO.FALHA;
    this.recuperavel = recuperavel;
    this.contexto = contexto;
  }

  paraJson() {
    return {
      estado: ESTADO.FALHA,
      codigo: this.codigo,
      mensagem: this.message,
      recuperavel: this.recuperavel,
      contexto: this.contexto,
    };
  }
}

export const comoFalha = (erro) => {
  if (erro instanceof FalhaRpa) return erro;

  const timeout = /timeout|TimeoutError|Navigation timeout/i.test(erro?.message ?? '');
  return new FalhaRpa(
    timeout ? CODIGO.TIMEOUT : CODIGO.DESCONHECIDO,
    erro?.message ?? 'falha sem mensagem',
    { recuperavel: timeout },
  );
};
