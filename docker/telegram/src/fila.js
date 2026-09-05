import { config } from './config.js';
import { contagens, ler, pausaRestante, registrarEnvio } from './estado.js';
import { log } from './log.js';

/**
 * Fila SERIAL da conta — uma ação por vez, sempre, e com espaçamento.
 *
 * 🔴 Serial não é conservadorismo: é o único jeito de o teto valer. Do lado do Laravel são 3
 * workers, e ritmo aplicado por quem CHAMA é ritmo que 3 chamadores simultâneos furam. Este é o
 * último portão antes do MTProto, então é aqui que a conta é protegida — não lá em cima.
 *
 * Espelha `docker/rpa/src/fila.js` no princípio (mutex por conta), com uma diferença: lá o recurso
 * escasso é o browser, aqui é a REPUTAÇÃO da conta, que não se recupera reiniciando nada.
 */
export class FalhaFila extends Error {
  constructor(codigo, mensagem, status, extra = {}) {
    super(mensagem);
    this.codigo = codigo;
    this.status = status;
    Object.assign(this, extra);
  }
}

let corrente = Promise.resolve();
let ultimoEnvio = 0;

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * Espaçamento com JITTER.
 *
 * O intervalo perfeitamente regular é a assinatura mais barata de detectar num cliente: gente não
 * manda mensagem exatamente de 5 em 5 segundos. O jitter custa nada e apaga esse rastro.
 */
const esperarVez = async () => {
  const base = config.intervaloMinimoMs;
  const jitter = Math.floor(Math.random() * config.jitterMs);
  const alvo = ultimoEnvio + base + jitter;
  const falta = alvo - Date.now();

  if (falta > 0) await dormir(falta);

  ultimoEnvio = Date.now();
};

/** Portões que valem ANTES de qualquer chamada de rede. */
export const conferirPortoes = () => {
  const estado = ler();

  if (estado.congelado) {
    throw new FalhaFila(
      'CONGELADA',
      `Ponte congelada: ${estado.congelado_motivo}. Só sai por decisão humana (POST /descongelar). Isto NÃO é falha de rede — é o Telegram dizendo que o padrão de uso passou do limite.`,
      423,
      { congelado_em: estado.congelado_em },
    );
  }

  const restante = pausaRestante();

  if (restante > 0) {
    throw new FalhaFila(
      'EM_PAUSA',
      `Em pausa por ${restante}s (${estado.pausa_motivo}). O prazo é do servidor do Telegram; reiniciar o container não o encurta.`,
      429,
      { segundos_restantes: restante },
    );
  }

  const c = contagens();
  const tetos = [
    ['minuto', c.minuto, config.tetoMinuto],
    ['hora', c.hora, config.tetoHora],
    ['dia', c.dia, config.tetoDia],
  ];

  for (const [janela, usado, teto] of tetos) {
    if (usado >= teto) {
      throw new FalhaFila(
        'TETO_ATINGIDO',
        `Teto de ${teto} mensagens por ${janela} atingido (${usado}). Três janelas de propósito: só o teto por minuto deixaria passar ${config.tetoMinuto * 60} por hora.`,
        429,
        { janela, usado, teto },
      );
    }
  }
};

/** Enfileira. Nada toca o MTProto fora daqui. */
export const naFila = (rotulo, fn, { conta = false } = {}) => {
  const resultado = corrente.then(async () => {
    conferirPortoes();

    if (conta) await esperarVez();

    const inicio = Date.now();

    try {
      const r = await fn();
      if (conta) registrarEnvio();

      return r;
    } finally {
      log('info', 'fila executou', { rotulo, ms: Date.now() - inicio, ...contagens() });
    }
  });

  // A corrente não pode quebrar por causa de UM erro: sem isto, a primeira falha deixa a fila
  // rejeitada para sempre e a ponte fica muda até reiniciar.
  corrente = resultado.then(
    () => undefined,
    () => undefined,
  );

  return resultado;
};

export const filaEstado = () => ({
  ...contagens(),
  tetos: { minuto: config.tetoMinuto, hora: config.tetoHora, dia: config.tetoDia },
  pausa_segundos: pausaRestante(),
  congelada: ler().congelado,
  congelada_motivo: ler().congelado_motivo,
  flood_waits: ler().flood_waits,
});
