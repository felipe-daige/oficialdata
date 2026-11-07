/**
 * Túnel `CONNECT` autenticado para a cadeia de SP — a peça que faltava para o A1 falar com o gov.br
 * por um IP que não seja o do datacenter.
 *
 * 🔴 Por que não dá para reusar o proxy do navegador: `ferramentas/sefaz-sp-autenticar-a1.mjs` é
 * cliente Node em HTTP puro com mTLS, e `--proxy-server` do Chrome não existe aqui. O túnel tem de
 * ser aberto ANTES do aperto de mão TLS, porque é o nosso certificado A1 que vai nesse handshake:
 * um proxy que terminasse TLS veria a chave. `CONNECT` não termina nada — ele só repassa bytes, e é
 * por isso que é o único jeito de atravessar um proxy levando o A1 ponta a ponta.
 *
 * 🔴 Configuração errada LEVANTA ERRO, nunca cai para `direto` em silêncio. Egresso é metade do par
 * origem × IP de saída (`docs/plataforma/egresso-e-proxies.md`): uma medição que sai pelo IP errado
 * e se diz medida pelo certo é pior que medição nenhuma — foi assim que a CRF FGTS passou 9 dias
 * "falhando" sem que ninguém soubesse que o IP tinha vencido.
 *
 * Vocabulário de egresso igual ao do Laravel (`App\Support\Egresso`): `direto` · `isp` ·
 * `residencial` · `mobile`. Quem escolhe é a env `RPA_SP_PROXY`; o endereço vem das variáveis que
 * já existem para aquele egresso, sem segunda cópia do segredo no `.env`.
 */
import net from 'node:net';
import tls from 'node:tls';
import { Agent, request as requisitar } from 'node:https';

/** Prefixo das variáveis de cada egresso. `direto` não tem endereço, por definição. */
const PREFIXOS = {
  isp: 'RPA_PROXY_ISP_',
  residencial: 'RPA_PROXY_RESIDENCIAL_',
  mobile: 'RPA_PROXY_MOBILE_',
};

/**
 * Qual proxy a cadeia de SP deve usar, lido do ambiente. `null` = sai direto, e isso é uma ESCOLHA
 * declarada (`RPA_SP_PROXY` ausente ou `direto`), não um acidente.
 */
export function lerProxySp(env = process.env) {
  const nome = String(env.RPA_SP_PROXY ?? '').trim().toLowerCase();
  if (!nome || nome === 'direto') return null;

  const prefixo = PREFIXOS[nome];
  if (!prefixo) throw Error('EGRESSO_SP_DESCONHECIDO:' + nome);

  const host = String(env[prefixo + 'HOST'] ?? '').trim();
  const porta = Number(env[prefixo + 'PORTA'] ?? 0);
  // 🔴 Sem endereço o certo é PARAR. Seguir direto produziria um artefato que diz "medido pelo ISP"
  // com os bytes do datacenter dentro.
  if (!host || !Number.isInteger(porta) || porta <= 0) throw Error('EGRESSO_SP_SEM_ENDERECO:' + nome);

  return { nome, host, porta,
    usuario: String(env[prefixo + 'USUARIO'] ?? ''), senha: String(env[prefixo + 'SENHA'] ?? '') };
}

/** O que pode ir para artefato e para o stdout: endereço sim, credencial nunca. */
export function resumoEgressoSp(proxy) {
  if (!proxy) return { nome: 'direto' };

  return { nome: proxy.nome, host: proxy.host, porta: proxy.porta, autenticado: Boolean(proxy.usuario) };
}

/**
 * Abre o túnel e devolve o soquete CRU, pronto para receber TLS por cima.
 *
 * 🔴 Dois detalhes que, errados, dão falha indistinguível de recusa da origem:
 *  - o ouvinte de `data` TEM de sair antes de entregar o soquete, senão ele rouba os primeiros
 *    bytes do handshake TLS e o TLS trava sem dizer por quê;
 *  - o proxy pode mandar bytes do servidor JUNTO com o fim do cabeçalho do `CONNECT`. Esses bytes
 *    já são do TLS e voltam para a fila com `unshift`.
 */
export function abrirTunelSp({ proxy, destino, conectar = net.connect, timeoutMs = 20000 } = {}) {
  if (!proxy?.host || !proxy?.porta) throw Error('TUNEL_SP_SEM_PROXY');
  const u = new URL(destino);
  const alvo = `${u.hostname}:${Number(u.port || 443)}`;

  return new Promise((resolve, reject) => {
    const soquete = conectar({ host: proxy.host, port: proxy.porta });
    let resolvido = false, cabecalho = Buffer.alloc(0);
    const falhar = e => {
      if (resolvido) return;
      resolvido = true;clearTimeout(cronometro);
      try { soquete.destroy(); } catch { /* já morto */ }
      reject(e);
    };
    const cronometro = setTimeout(() => falhar(Error('TEMPO_TUNEL_SP')), timeoutMs);

    const aoDado = b => {
      cabecalho = Buffer.concat([cabecalho, b]);
      if (cabecalho.length > 8192) return falhar(Error('TUNEL_SP_RESPOSTA_EXCESSIVA'));
      const corte = cabecalho.indexOf('\r\n\r\n');
      if (corte < 0) return;

      soquete.removeListener('data', aoDado);
      const linha = cabecalho.subarray(0, corte).toString('latin1');
      const status = Number(/^HTTP\/1\.[01] (\d{3})/.exec(linha)?.[1] ?? 0);
      if (status !== 200) {
        return falhar(Error((status === 407 ? 'TUNEL_SP_AUTENTICACAO_RECUSADA' : 'TUNEL_SP_RECUSADO')
          + ':' + (status || 'SEM_STATUS')));
      }

      const resto = cabecalho.subarray(corte + 4);
      if (resto.length) soquete.unshift(resto);
      resolvido = true;clearTimeout(cronometro);
      resolve(soquete);
    };

    soquete.on('error', falhar);
    soquete.on('data', aoDado);
    soquete.on('connect', () => {
      try { soquete.setNoDelay(true); } catch { /* soquete de teste */ }
      const linhas = [`CONNECT ${alvo} HTTP/1.1`, `host: ${alvo}`];
      if (proxy.usuario) {
        linhas.push('proxy-authorization: Basic '
          + Buffer.from(`${proxy.usuario}:${proxy.senha}`).toString('base64'));
      }
      soquete.write(linhas.join('\r\n') + '\r\n\r\n');
    });
  });
}

/**
 * Soquete TLS já apertado por cima do túnel, com o A1 dentro quando `opcoesTls` traz o par.
 *
 * Resolve só no `secureConnect` e marca `alpnJaNegociado`: quem leu o ALPN de um handshake que já
 * aconteceu não pode ficar esperando o evento que não vem mais.
 */
export function conectarTlsPorTunel({ proxy, url, opcoesTls = {}, alpn = ['h2', 'http/1.1'],
  abrir = abrirTunelSp, conectarTls = tls.connect, timeoutMs = 20000 } = {}) {
  const u = new URL(url);

  return abrir({ proxy, destino: u.origin, timeoutMs }).then(soquete => new Promise((resolve, reject) => {
    let pronto = false;
    const seguro = conectarTls({ ...opcoesTls, socket: soquete, servername: u.hostname, ALPNProtocols: alpn });
    const encerrar = e => {
      if (pronto) return;
      pronto = true;clearTimeout(cronometro);
      try { seguro.destroy(); } catch { /* já morto */ }
      reject(e);
    };
    const cronometro = setTimeout(() => encerrar(Error('TEMPO_TLS_TUNEL_SP')), timeoutMs);
    seguro.once('error', encerrar);
    seguro.once('secureConnect', () => {
      if (pronto) return;
      pronto = true;clearTimeout(cronometro);
      seguro.alpnJaNegociado = true;
      resolve(seguro);
    });
  }));
}

/**
 * Agente HTTP/1.1 que abre um túnel por conexão. `keepAlive: false` de propósito: a cadeia de SP é
 * de pedidos contados, e soquete reaproveitado esconderia qual pedido abriu qual túnel.
 */
export function agenteTunelSp({ proxy, opcoesTls = {}, conectar = conectarTlsPorTunel } = {}) {
  const agente = new Agent({ ...opcoesTls, keepAlive: false });
  agente.createConnection = (opcoes, retorno) => {
    const host = opcoes.servername || opcoes.host;
    conectar({ proxy, url: `https://${host}:${Number(opcoes.port || 443)}`,
      opcoesTls, alpn: ['http/1.1'] }).then(s => retorno(null, s), e => retorno(e));
  };

  return agente;
}

/**
 * GET de JSON por `node:https`, e NÃO pelo `fetch` global.
 *
 * 🔴 O `fetch` do Node (undici) **ignora `agent` em silêncio** — ele quer `dispatcher`. Usar `fetch`
 * aqui faria o controle neutro sair DIRETO enquanto a cadeia sai pelo túnel, e ele responderia
 * "confere: false" sempre, ou pior, mediria o IP errado sem ninguém notar. É o oposto do que esta
 * função existe para fazer.
 */
function pedirJsonSp(url, { agent = undefined, timeoutMs = 15000 } = {}) {
  return new Promise((resolve, reject) => {
    const q = requisitar(url, { method: 'GET', timeout: timeoutMs, ...(agent ? { agent } : {}),
      headers: { accept: 'application/json', 'user-agent': 'oficialdata-egresso-controle/1' } }, res => {
      const bs = [];let n = 0;
      res.on('data', b => { n += b.length;if (n > 64 * 1024) res.destroy(Error('CONTROLE_SP_EXCESSIVO'));else bs.push(b); });
      res.on('error', reject);
      res.on('end', () => resolve({ status: res.statusCode,
        json: async () => JSON.parse(Buffer.concat(bs).toString('utf8')) }));
    });
    q.on('error', reject);
    q.on('timeout', () => q.destroy(Error('TEMPO_CONTROLE_SP')));
    q.end();
  });
}

/**
 * Controle neutro pelo MESMO túnel, para o artefato provar de qual IP a cadeia saiu.
 *
 * 🔴 Não é enfeite: sem ele, um túnel que caísse no meio e deixasse o cliente sair direto produziria
 * uma medição atribuída ao IP errado — o erro que este arquivo inteiro existe para evitar.
 */
export function conferirEgressoSp({ proxy, url = 'https://ipinfo.io/json', buscar, timeoutMs = 15000 } = {}) {
  const agente = proxy ? agenteTunelSp({ proxy }) : null;
  const pedir = buscar ?? pedirJsonSp;

  return (async () => {
    try {
      const r = await pedir(url, { agent: agente ?? undefined, timeoutMs });
      const corpo = await r.json();

      return { http: r.status, ip: corpo?.ip ?? null, org: corpo?.org ?? null, pais: corpo?.country ?? null,
        esperado: proxy ? proxy.host : null,
        confere: proxy ? corpo?.ip === proxy.host : null };
    } catch (e) {
      return { erro: String(e?.message ?? e).slice(0, 160), esperado: proxy ? proxy.host : null, confere: false };
    } finally { agente?.destroy(); }
  })();
}
