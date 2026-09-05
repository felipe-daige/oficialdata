import { createServer } from 'node:http';
import { timingSafeEqual } from 'node:crypto';

import { enviar, escutarEntrada, FalhaPonte, historico, liberar, perguntar, situacao } from './cliente.js';
import { config, configurado } from './config.js';
import { log } from './log.js';

/**
 * Porta única da ponte MTProto. Interna: não é publicada no traefik, fala só pela rede
 * `postgres-internal` — e ainda assim exige token, porque rede interna é topologia, não
 * autenticação. Quem chama aqui fala COMO O DONO da conta.
 */
const tokenConfere = (recebido) => {
  const esperado = config.token;
  if (esperado === '' || typeof recebido !== 'string') return false;

  const a = Buffer.from(recebido);
  const b = Buffer.from(esperado);

  return a.length === b.length && timingSafeEqual(a, b);
};

const responder = (res, status, corpo) => {
  const json = JSON.stringify(corpo);
  res.writeHead(status, {
    'content-type': 'application/json; charset=utf-8',
    'content-length': Buffer.byteLength(json),
  });
  res.end(json);
};

const lerCorpo = (req) =>
  new Promise((resolve, reject) => {
    const partes = [];
    let bytes = 0;

    req.on('data', (p) => {
      bytes += p.length;
      if (bytes > 256 * 1024) return reject(new FalhaPonte('CORPO_GRANDE', 'Corpo acima de 256 KB.', 413));
      partes.push(p);
    });
    req.on('end', () => {
      const cru = Buffer.concat(partes).toString('utf8');
      if (cru.trim() === '') return resolve({});
      try {
        resolve(JSON.parse(cru));
      } catch {
        reject(new FalhaPonte('JSON_INVALIDO', 'Corpo não é JSON.', 400));
      }
    });
    req.on('error', reject);
  });

const rotas = {
  'POST /enviar': async (corpo) => {
    const { para, texto } = corpo;
    if (!para || typeof texto !== 'string' || texto.trim() === '') {
      throw new FalhaPonte('PARAMS', 'Informe `para` e `texto`.', 422);
    }

    return enviar(para, texto);
  },

  'POST /perguntar': async (corpo) => {
    const { para, texto, timeout } = corpo;
    if (!para || typeof texto !== 'string' || texto.trim() === '') {
      throw new FalhaPonte('PARAMS', 'Informe `para` e `texto`.', 422);
    }

    return perguntar(para, texto, Number(timeout || 30));
  },

  'POST /historico': async (corpo) => {
    const { para, limite } = corpo;
    if (!para) throw new FalhaPonte('PARAMS', 'Informe `para`.', 422);

    return { mensagens: await historico(para, Number(limite || 20)) };
  },

  'GET /saude': async () => situacao(),

  /**
   * Tira a ponte do congelamento. Só existe como ação EXPLÍCITA, nunca automática.
   *
   * 🔴 Congelamento vem de `PEER_FLOOD`, sessão revogada ou flood wait longo — coisas em que o
   * Telegram já disse que o problema é o comportamento. Descongelar sozinho depois de um tempo
   * transformaria a trava em atraso, e o padrão que causou o congelamento voltaria intacto. Quem
   * descongela é gente que olhou o motivo.
   */
  'POST /descongelar': async () => liberar(),
};

const servidor = createServer(async (req, res) => {
  const rota = `${req.method} ${req.url.split('?')[0]}`;

  // Healthcheck não leva token e não toca no MTProto: healthcheck que depende da sessão marca o
  // container como doente justamente quando ele precisa ficar de pé para o login ser refeito.
  if (rota === 'GET /vivo') return responder(res, 200, { vivo: true, configurado: configurado() });

  if (!tokenConfere((req.headers.authorization || '').replace(/^Bearer /, ''))) {
    return responder(res, 401, { erro: 'TOKEN', mensagem: 'Token ausente ou inválido.' });
  }

  const handler = rotas[rota];
  if (!handler) return responder(res, 404, { erro: 'ROTA', mensagem: `Sem rota para ${rota}.` });

  try {
    responder(res, 200, await handler(req.method === 'GET' ? {} : await lerCorpo(req)));
  } catch (e) {
    const falha = e instanceof FalhaPonte ? e : new FalhaPonte('ERRO', e.message ?? 'Falha interna');
    log('warn', 'rota falhou', { rota, codigo: falha.codigo, erro: falha.message });
    responder(res, falha.status, { erro: falha.codigo, mensagem: falha.message });
  }
});

servidor.listen(config.porta, () => {
  log('info', 'ponte ouvindo', { porta: config.porta, peers: config.peersPermitidos });

  // Conectar na subida é otimização, não requisito: sem sessão a ponte fica de pé e respondendo
  // 409 com a instrução do login, que é o estado correto antes do primeiro login.
  escutarEntrada().catch((e) => log('warn', 'escuta não subiu', { erro: e.message }));
});
