import { config } from './config.js';
import { log } from './log.js';

/**
 * Execução SERIAL global + mutex POR CONTA — mais uma LANE própria para a CNDT.
 *
 * Os dois primeiros existem de propósito, e não é redundância:
 *
 *  - a fila serial global é a trava de RECURSO (1 browser, 1 aba, 1 g de memória numa VPS que já
 *    travou por pressão de chromium);
 *  - o mutex por conta é a trava de CORREÇÃO (a sessão ASPX é única por conta; dois fluxos na mesma
 *    conta se atropelam mesmo que a máquina aguentasse).
 *
 * Hoje a serial global cobre o mutex por acidente, porque a concorrência é 1. No dia em que a
 * concorrência subir — outra conta, outro alvo — a serial deixa de proteger e o mutex passa a ser a
 * única coisa entre nós e uma sessão atropelada no meio de um pedido pago.
 *
 * 🔴 **A CNDT não passa por nenhum dos dois.** Ela é a única origem STATELESS por request: cada
 * emissão roda em contexto isolado, com `JSESSIONID`/`INSTANCIA`/`ViewState` próprios, num portal
 * público sem login (Lei 12.440/2011). Nada a atropelar. Serializá-la contra ONR/TJMG/JUCER só
 * desperdiça janela — e é o gargalo quando a CNDT for vendida por API. Ela roda numa `laneCndt`
 * própria, com `config.cndt.concorrencia` vagas, e uma guarda de RSS que segura a 2ª+ execução
 * simultânea quando a memória do contêiner aperta (o cgroup de 1 g é o backstop, isto é o aviso).
 */
class Mutex {
  #fila = Promise.resolve();

  executar(tarefa) {
    const resultado = this.#fila.then(tarefa, tarefa);
    // A corrente não pode morrer numa rejeição, senão o mutex trava para sempre.
    this.#fila = resultado.then(
      () => undefined,
      () => undefined,
    );
    return resultado;
  }
}

const mutexPorConta = new Map();

/** Semáforo de contagem simples: `n` vagas, FIFO na espera. */
const criarSemaforo = (n) => {
  let livres = n;
  const espera = [];

  return {
    capacidade: () => n,
    livres: () => livres,
    emUso: () => n - livres,
    aguardando: () => espera.length,
    async adquirir() {
      if (livres > 0) {
        livres -= 1;
        return;
      }
      await new Promise((resolve) => espera.push(resolve));
    },
    liberar() {
      const proximo = espera.shift();
      if (proximo) {
        proximo();
        return;
      }
      livres += 1;
    },
  };
};

/** Trava de recurso de sempre: 1 vaga. Todo alvo COM sessão (ONR, TJMG, JUCER, PJe) passa por aqui. */
const serial = criarSemaforo(config.navegador.concorrencia);

/** Lane exclusiva da CNDT: `config.cndt.concorrencia` vagas (default 2), fora do semáforo serial. */
const laneCndt = criarSemaforo(Math.max(1, config.cndt.concorrencia));

const LANE_CNDT = 'cndt';

const rssMb = () => Math.round(process.memoryUsage.rss() / (1024 * 1024));

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * Adquire uma vaga da lane CNDT com backpressure de memória.
 *
 * A 1ª execução é sempre concedida — sem ela a CNDT não roda. Da 2ª simultânea em diante, se o RSS
 * do contêiner passou do teto, espera a execução anterior sair (a lane degrada para serial) em vez
 * de arriscar o OOM killer dentro do cap de 1 g. O `esperaMaxMs` impede o deadlock se a execução
 * presa nunca liberar: passado o teto de espera, segue assim mesmo (o semáforo ainda limita a
 * `config.cndt.concorrencia`, e o cgroup + swap é o backstop real).
 */
const adquirirVagaCndt = async (rotulo) => {
  const tetoMb = config.cndt.rssTetoMb;
  const limite = Date.now() + 20_000;

  while (laneCndt.emUso() >= 1 && laneCndt.livres() >= 1 && rssMb() >= tetoMb && Date.now() < limite) {
    log.aviso('cndt: 2ª vaga da lane segurada por pressão de memória', {
      rotulo,
      rssMb: rssMb(),
      tetoMb,
      emUso: laneCndt.emUso(),
    });
    await dormir(700);
  }

  await laneCndt.adquirir();
};

/**
 * Enfileira `tarefa` para uma `conta`.
 *
 * `conta === 'cndt'` → lane própria, sem mutex por conta (é stateless por request).
 * Qualquer outra conta → mutex por conta + semáforo serial, exatamente como antes.
 */
export const emFila = async (conta, rotulo, tarefa) => {
  if (conta === LANE_CNDT) {
    const entrouEm = Date.now();
    await adquirirVagaCndt(rotulo);
    const esperou = Date.now() - entrouEm;

    try {
      log.info('execução iniciada', { conta, rotulo, esperouMs: esperou, lane: 'cndt', emUso: laneCndt.emUso() });
      return await tarefa();
    } finally {
      laneCndt.liberar();
      log.info('execução encerrada', { conta, rotulo, duracaoMs: Date.now() - entrouEm, lane: 'cndt' });
    }
  }

  if (!mutexPorConta.has(conta)) {
    mutexPorConta.set(conta, new Mutex());
  }

  return mutexPorConta.get(conta).executar(async () => {
    const entrouEm = Date.now();
    await serial.adquirir();
    const esperou = Date.now() - entrouEm;

    try {
      log.info('execução iniciada', { conta, rotulo, esperouMs: esperou });
      return await tarefa();
    } finally {
      serial.liberar();
      log.info('execução encerrada', { conta, rotulo, duracaoMs: Date.now() - entrouEm });
    }
  });
};

/** Execuções vivas no semáforo serial (ONR/TJMG/JUCER/PJe). Usado pela reciclagem do browser. */
export const serialEmUso = () => serial.emUso();

/** Execuções vivas na lane CNDT. Reciclar o browser com isto > 0 mataria um contexto em voo. */
export const laneCndtEmUso = () => laneCndt.emUso();

export const filaEstado = () => ({
  concorrencia: config.navegador.concorrencia,
  vagasLivres: serial.livres(),
  aguardando: serial.aguardando(),
  contasComMutex: mutexPorConta.size,
  cndtLane: {
    capacidade: laneCndt.capacidade(),
    emUso: laneCndt.emUso(),
    aguardando: laneCndt.aguardando(),
    rssMb: rssMb(),
    rssTetoMb: config.cndt.rssTetoMb,
  },
});
