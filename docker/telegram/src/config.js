/**
 * Configuração da ponte MTProto. Tudo por env: nada de credencial em arquivo de código.
 *
 * `TELEGRAM_API_ID`/`TELEGRAM_API_HASH` saem de https://my.telegram.org → "API development tools".
 * São da CONTA, não do bot, e identificam o aplicativo cliente — o mesmo par que qualquer cliente
 * de terceiro usa.
 */
export const config = {
  porta: Number(process.env.PONTE_PORTA || 3100),
  token: process.env.PONTE_TOKEN || '',

  apiId: Number(process.env.TELEGRAM_API_ID || 0),
  apiHash: process.env.TELEGRAM_API_HASH || '',
  telefone: process.env.TELEGRAM_TELEFONE || '',
  senha2fa: process.env.TELEGRAM_SENHA_2FA || '',

  // Arquivo da StringSession. Volume próprio e 700: este arquivo entra na conta sem senha nem
  // código de SMS — vale mais que a senha, e não pode morar junto do storage que o app inteiro vê.
  sessaoArquivo: process.env.PONTE_SESSAO_ARQUIVO || '/estado/sessao.txt',

  /**
   * Lista branca de peers com quem esta conta pode falar, separada por vírgula (`@usuario` ou id).
   *
   * 🔴 Não é zelo, é a trava anti-banimento. O que faz uma conta ser limitada no Telegram não é
   * automação — é padrão de spam: muitos destinos, muitas mensagens, pouca reciprocidade. Com a
   * lista fechada num peer, o pior bug possível manda mensagem demais para UM chat, o que rende
   * bloqueio daquele chat e não a perda da conta.
   */
  peersPermitidos: (process.env.PONTE_PEERS || '')
    .split(',')
    .map((p) => p.trim())
    .filter((p) => p !== ''),

  /**
   * Tetos em TRÊS janelas. Só o teto por minuto deixaria vazar 20×60 = 1.200 por hora — que é
   * volume de spam com cara de moderação. Cada janela pega um formato de abuso diferente: o
   * minuto pega a rajada, a hora pega o laço quebrado, o dia pega o vazamento lento.
   */
  tetoMinuto: Number(process.env.PONTE_TETO_MINUTO || 10),
  tetoHora: Number(process.env.PONTE_TETO_HORA || 120),
  tetoDia: Number(process.env.PONTE_TETO_DIA || 600),

  // Espaçamento mínimo entre envios + jitter. Gente não manda mensagem de 5 em 5 segundos exatos;
  // intervalo regular é a assinatura mais barata de detectar num cliente automatizado.
  intervaloMinimoMs: Number(process.env.PONTE_INTERVALO_MS || 3000),
  jitterMs: Number(process.env.PONTE_JITTER_MS || 2500),

  // Folga somada ao FLOOD_WAIT do servidor. Voltar no segundo exato do fim da punição é o
  // comportamento de um robô esperando o sinal verde; e relógio nosso adiantado em 1s reincide.
  floodMargemSegundos: Number(process.env.PONTE_FLOOD_MARGEM || 15),

  // Acima disto, o FLOOD_WAIT deixa de ser "ritmo" e vira punição: o Telegram já concluiu que o
  // padrão é abusivo. Continuar quando liberar é o que fecha a conta — então congela e chama gente.
  floodCongelaAcimaDe: Number(process.env.PONTE_FLOOD_CONGELA_ACIMA || 300),

  // Para onde a ponte empurra o que CHEGA (o Skynet trazendo comando). Vazio = não empurra,
  // e o Laravel só enxerga resposta de pergunta que ele mesmo fez.
  webhook: process.env.PONTE_WEBHOOK || '',
  webhookToken: process.env.PONTE_WEBHOOK_TOKEN || '',
};

export const configurado = () =>
  config.apiId > 0 && config.apiHash !== '' && config.token !== '';
