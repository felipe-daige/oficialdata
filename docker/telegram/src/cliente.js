import { chmodSync, existsSync, readFileSync, writeFileSync } from 'node:fs';

import { TelegramClient } from 'telegram';
import { NewMessage } from 'telegram/events/index.js';
import { StringSession } from 'telegram/sessions/index.js';

import { config } from './config.js';
import { congelar, descongelar, ler as lerEstado, pausar } from './estado.js';
import { FalhaFila, filaEstado, naFila } from './fila.js';
import { log } from './log.js';

/**
 * A conexão MTProto — uma só, viva, compartilhada.
 *
 * 🔴 Nunca uma conexão por requisição. Cada conexão nova refaz handshake e re-autoriza a sessão, e
 * um cliente que conecta/desconecta a cada mensagem parece, do lado do Telegram, com uma conta
 * sendo usada por vários lugares ao mesmo tempo. Cliente de verdade fica conectado.
 */
let cliente = null;
let conectando = null;

export class FalhaPonte extends Error {
  constructor(codigo, mensagem, status = 500, extra = {}) {
    super(mensagem);
    this.codigo = codigo;
    this.status = status;
    Object.assign(this, extra);
  }
}

/**
 * Erros que NÃO são ritmo: são o Telegram dizendo que o comportamento passou do ponto. Nenhum
 * deles se resolve esperando, e todos escalam se a gente insistir.
 */
const CONGELANTES = {
  PEER_FLOOD:
    'O Telegram marcou a conta como remetente de spam. É o aviso que vem ANTES da limitação dura — insistir agora é o que transforma limitação em banimento.',
  USER_DEACTIVATED_BAN: 'A conta foi banida.',
  USER_DEACTIVATED: 'A conta foi desativada.',
  AUTH_KEY_UNREGISTERED: 'A sessão foi revogada (derrubada em "Dispositivos ativos" ou pelo servidor).',
  SESSION_REVOKED: 'A sessão foi revogada.',
  PHONE_NUMBER_BANNED: 'O número foi banido.',
};

export const lerSessao = () =>
  existsSync(config.sessaoArquivo) ? readFileSync(config.sessaoArquivo, 'utf8').trim() : '';

export const gravarSessao = (sessao) => {
  writeFileSync(config.sessaoArquivo, sessao, { mode: 0o600 });
  chmodSync(config.sessaoArquivo, 0o600);
};

/**
 * Conecta com a sessão já autorizada. NUNCA faz login aqui.
 *
 * 🔴 Login pede código por SMS/app — ato humano e raro. Servidor que loga sozinho transforma cada
 * reinício num pedido de código, e conta que pede código repetidamente é conta que o Telegram passa
 * a tratar como comprometida. Login é `src/login.js`, à mão, uma vez.
 */
export const obterCliente = async () => {
  if (cliente?.connected) return cliente;
  if (conectando) return conectando;

  conectando = (async () => {
    const sessao = lerSessao();

    if (sessao === '') {
      throw new FalhaPonte(
        'SESSAO_AUSENTE',
        'Nenhuma sessão gravada. Login interativo, uma vez: docker exec -it oficialdata-telegram-1 node src/login.js',
        409,
      );
    }

    const c = new TelegramClient(new StringSession(sessao), config.apiId, config.apiHash, {
      connectionRetries: 5,
      autoReconnect: true,
      // 🔴 Zero de propósito: com o default, o gramjs DORME sozinho no FLOOD_WAIT curto e nós nunca
      // ficamos sabendo. Um flood wait silencioso é a informação mais valiosa que existe aqui — é o
      // Telegram avisando que o ritmo está no limite, antes da punição séria. Queremos vê-lo,
      // contá-lo e persistir o prazo.
      floodSleepThreshold: 0,
    });

    await c.connect();

    if (!(await c.checkAuthorization())) {
      congelar('AUTH_KEY_UNREGISTERED');
      throw new FalhaPonte('SESSAO_INVALIDA', 'A sessão gravada não autoriza mais. Refaça o login.', 409);
    }

    cliente = c;
    conectando = null;
    log('info', 'ponte conectada');

    return c;
  })();

  try {
    return await conectando;
  } catch (e) {
    conectando = null;
    throw e;
  }
};

/**
 * Traduz a falha do MTProto na reação certa — e a reação certa quase nunca é "tentar de novo".
 */
const tratarFalha = (e) => {
  const msg = String(e?.errorMessage ?? e?.message ?? '');

  const flood = /FLOOD_WAIT_(\d+)/.exec(msg) ?? (e?.seconds ? [null, String(e.seconds)] : null);

  if (flood) {
    const segundos = Number(flood[1]);

    pausar(segundos + config.floodMargemSegundos, `FLOOD_WAIT_${segundos}`);

    // Flood wait gigante não é ritmo, é punição: o Telegram já decidiu que o padrão é abusivo, e
    // continuar mandando quando ele liberar é o que fecha a conta.
    if (segundos >= config.floodCongelaAcimaDe) {
      congelar(`FLOOD_WAIT_${segundos}`);
    }

    return new FalhaPonte(
      'FLOOD_WAIT',
      `O Telegram mandou esperar ${segundos}s. A pausa foi PERSISTIDA — reiniciar o container não a encurta.`,
      429,
      { segundos },
    );
  }

  for (const [chave, explicacao] of Object.entries(CONGELANTES)) {
    if (msg.includes(chave)) {
      congelar(chave);

      return new FalhaPonte('CONGELADA', `${chave}: ${explicacao}`, 423);
    }
  }

  if (e instanceof FalhaFila || e instanceof FalhaPonte) return e;

  return new FalhaPonte('ERRO_MTPROTO', msg || 'Falha no MTProto', 502);
};

/**
 * Peer permitido? Lista vazia = ninguém, de propósito.
 *
 * 🔴 A lista branca é a trava anti-banimento mais barata que existe. O que o Telegram pune não é
 * automação — é padrão de spam: muitos destinos, pouca reciprocidade, muita iniciativa de conversa.
 * Com um peer só, o pior bug possível incomoda UM chat, que rende bloqueio daquele chat. Sem ela, o
 * mesmo bug percorre a agenda e custa a conta.
 */
export const peerPermitido = (peer) => {
  const alvo = String(peer).replace(/^@/, '').toLowerCase();

  return config.peersPermitidos.some((p) => p.replace(/^@/, '').toLowerCase() === alvo);
};

const exigirPeer = (peer) => {
  if (!peerPermitido(peer)) {
    throw new FalhaPonte(
      'PEER_NAO_PERMITIDO',
      `"${peer}" não está em PONTE_PEERS. Destino novo é decisão, não parâmetro.`,
      403,
    );
  }
};

export const comoMensagem = (m) => {
  const documento = m.document ?? null;
  const atributoNome = documento?.attributes?.find((a) => typeof a.fileName === 'string');

  return {
    id: Number(m.id),
    texto: m.message ?? m.text ?? '',
    minha: Boolean(m.out),
    em: m.date ? new Date(Number(m.date) * 1000).toISOString() : null,
    // Bot responde muito com teclado; o rótulo dos botões é conteúdo. Sem isso a resposta parece
    // vazia justamente quando o bot ofereceu as opções que interessam.
    botoes: (m.replyMarkup?.rows ?? []).flatMap((r) => (r.buttons ?? []).map((b) => b.text)),
    arquivo: documento
      ? {
          nome: atributoNome?.fileName ?? null,
          mime: documento.mimeType ?? null,
          tamanho: Number(documento.size ?? 0),
        }
      : null,
  };
};

/**
 * Resposta muito grande do bot chega como `.txt`, não como texto da mensagem. Baixamos SOMENTE
 * texto simples e até 512 KiB: arquivo arbitrário nunca atravessa a ponte como payload JSON.
 */
const comoMensagemComTextoAnexo = async (c, m) => {
  const mensagem = comoMensagem(m);
  const arquivo = mensagem.arquivo;

  if (!arquivo || arquivo.mime !== 'text/plain' || arquivo.tamanho <= 0 || arquivo.tamanho > 512 * 1024) {
    return mensagem;
  }

  const bytes = await c.downloadMedia(m, {});
  mensagem.arquivo.conteudo = Buffer.isBuffer(bytes) ? bytes.toString('utf8') : String(bytes ?? '');

  return mensagem;
};

export const enviar = async (peer, texto) => {
  exigirPeer(peer);

  return naFila(
    'enviar',
    async () => {
      const c = await obterCliente();

      try {
        const msg = await c.sendMessage(peer, { message: texto });

        return { id: Number(msg.id), enviado_em: new Date().toISOString() };
      } catch (e) {
        throw tratarFalha(e);
      }
    },
    { conta: true },
  );
};

/** Leitura não gasta cota de envio: ler não é o que irrita o Telegram, mandar é. */
export const historico = async (peer, limite = 20) => {
  exigirPeer(peer);

  return naFila('historico', async () => {
    const c = await obterCliente();

    try {
      const msgs = await c.getMessages(peer, { limit: Math.min(Math.max(limite, 1), 100) });

      return msgs.map(comoMensagem);
    } catch (e) {
      throw tratarFalha(e);
    }
  });
};

/**
 * Pergunta e espera a resposta — o modo "usar o bot como API".
 *
 * Escuta ANTES de enviar de propósito: bot responde em milissegundos, e handler registrado depois
 * do envio perde a resposta e devolve timeout num caminho que na verdade funcionou.
 */
export const perguntar = async (peer, texto, timeoutSegundos = 30) => {
  exigirPeer(peer);

  const c = await obterCliente();
  const respostas = [];
  const filtro = new NewMessage({ chats: [peer], incoming: true });
  let resolver = null;

  let ultimaRespostaEm = 0;

  const handler = async (evento) => {
    if (evento.message?.out) return;

    respostas.push(await comoMensagemComTextoAnexo(c, evento.message));
    ultimaRespostaEm = Date.now();
    resolver?.();
  };

  c.addEventHandler(handler, filtro);

  try {
    const enviada = await enviar(peer, texto);

    const limite = Date.now() + Math.min(Math.max(timeoutSegundos, 1), 120) * 1000;

    await new Promise((resolve) => {
      resolver = resolve;
      setTimeout(resolve, Math.max(1, limite - Date.now()));
    });

    // Alguns comandos respondem em partes (aviso curto + arquivo). Depois da primeira mensagem,
    // espera uma janela de silêncio de 1,5 s para recolher o restante sem ocupar os 90 s inteiros.
    while (respostas.length > 0 && Date.now() < limite && Date.now() - ultimaRespostaEm < 1500) {
      await new Promise((resolve) => setTimeout(resolve, 150));
    }

    // Silêncio não é erro: comando ignorado, "não entendi" mudo, bot fora do ar — tudo isso é
    // resposta. Quem chama decide o que fazer com a lista vazia; inventar erro aqui faria o
    // Laravel retentar um envio que JÁ chegou.
    return { enviada, respostas, respondeu: respostas.length > 0 };
  } finally {
    c.removeEventHandler(handler, filtro);
  }
};

export const situacao = async () => {
  const estado = lerEstado();
  const base = { fila: filaEstado(), peers_permitidos: config.peersPermitidos };

  if (lerSessao() === '') return { ...base, conectado: false, sessao: false, motivo: 'SESSAO_AUSENTE' };

  // Congelada não conecta: "conferir se está tudo bem" também é tráfego, e tráfego é o que não se
  // deve fazer enquanto o Telegram está irritado.
  if (estado.congelado) {
    return { ...base, conectado: false, sessao: true, motivo: 'CONGELADA', detalhe: estado.congelado_motivo };
  }

  try {
    const c = await obterCliente();
    const eu = await c.getMe();

    return {
      ...base,
      conectado: true,
      sessao: true,
      conta: {
        id: Number(eu.id),
        usuario: eu.username ?? null,
        nome: [eu.firstName, eu.lastName].filter(Boolean).join(' '),
        telefone: eu.phone ? `***${String(eu.phone).slice(-4)}` : null,
      },
    };
  } catch (e) {
    return { ...base, conectado: false, sessao: true, motivo: e.codigo ?? 'ERRO', detalhe: e.message };
  }
};

export const liberar = () => {
  descongelar();
  log('warn', 'ponte descongelada por decisão humana');

  return filaEstado();
};

/** Empurra pro Laravel o que CHEGA sem ter sido pedido — o peer trazendo comando. */
export const escutarEntrada = async () => {
  if (config.webhook === '' || config.peersPermitidos.length === 0) return;

  const c = await obterCliente();

  c.addEventHandler(async (evento) => {
    if (evento.message?.out) return;

    try {
      const r = await fetch(config.webhook, {
        method: 'POST',
        headers: { 'content-type': 'application/json', authorization: `Bearer ${config.webhookToken}` },
        body: JSON.stringify({ mensagem: comoMensagem(evento.message) }),
      });

      if (!r.ok) log('warn', 'webhook recusou', { status: r.status });
    } catch (e) {
      // 🔴 Nunca lança: exceção dentro de handler de evento derruba a conexão MTProto inteira e a
      // ponte fica muda até alguém reiniciar o container.
      log('warn', 'webhook falhou', { erro: e.message });
    }
  }, new NewMessage({ chats: config.peersPermitidos, incoming: true }));

  log('info', 'escuta de entrada ligada', { peers: config.peersPermitidos });
};
