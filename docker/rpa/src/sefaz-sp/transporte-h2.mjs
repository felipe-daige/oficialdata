/**
 * Transporte HTTP/2 da cadeia de SP — a peça que faltava para a autenticação por A1 chegar ao
 * gov.br sem navegador.
 *
 * 🔴 Por que existe, medido em 06/11,06h02: a cadeia em HTTP/1.1 morreu com **431** no
 * `idp.sp.gov.br`, e a causa está nos artefatos. O Keycloak emite `KC_RESTART` com **5.888 bytes**,
 * o header `Cookie` fecha em **6.036 bytes** e o `location` do mesmo 303 traz URL de **3.422
 * bytes**: ~9,5 KB de bloco de cabeçalho num protocolo em que a borda corta bem antes disso. O
 * navegador atravessa a MESMA camada porque negocia HTTP/2, onde o bloco vai comprimido por HPACK
 * e o limite é outro. Não era recusa da origem nem captcha: era o nosso transporte.
 *
 * 🔴 O que esta peça NUNCA faz: seguir redirect (quem decide o salto é `percorrerCadeiaSp`, com
 * lista de hosts), reenviar um POST em outro protocolo, nem baixar de protocolo um host que já
 * respondeu em h2. Reenviar o POST do certificado seria autenticar duas vezes na origem — o erro
 * pode ter vindo DEPOIS de a origem receber o pedido, e o cliente não sabe distinguir.
 *
 * A resposta sai no mesmo formato do cliente HTTP/1.1 (`{ http, headers, bytes }`), então a máquina
 * da cadeia não sabe por qual protocolo andou e os marcos de tempo seguem comparáveis.
 */
import http2 from 'node:http2';
import tls from 'node:tls';
import { gunzipSync, inflateSync, brotliDecompressSync, zstdDecompressSync } from 'node:zlib';

export const LIMITE_RETORNO_SP = 2 * 1024 * 1024;

/** Cabeçalhos de conexão do HTTP/1.1 que o HTTP/2 proíbe: o `host` vira `:authority`. */
const PROIBIDOS_H2 = new Set(['connection', 'keep-alive', 'transfer-encoding', 'upgrade',
  'proxy-connection', 'host', 'http2-settings']);

/** Erros que significam "este host não fala h2", separados de falha real da nossa parte. */
const CODIGOS_SEM_H2 = new Set(['ERR_HTTP2_ERROR', 'ERR_HTTP2_SESSION_ERROR', 'ERR_HTTP2_STREAM_ERROR',
  'ERR_HTTP2_GOAWAY_SESSION', 'ERR_HTTP2_INVALID_SESSION', 'EPROTO', 'ERR_SSL_WRONG_VERSION_NUMBER']);

export function semSuporteH2(erro) {
  if (CODIGOS_SEM_H2.has(erro?.code)) return true;

  return /ALPN|h2|HTTP\/2/i.test(String(erro?.message ?? '')) && !/TEMPO_A1_SP|EXCESSIVO/.test(String(erro?.message));
}

/**
 * UM pedido por HTTP/2. `conectar` é injetado para o teste ligar num servidor de loopback h2c; a
 * execução real usa `http2.connect` com as opções de TLS (o PFX do A1, no POST do certificado).
 *
 * 🔴 O retorno de `conectar` é AGUARDADO. Sai de graça para `http2.connect`, que devolve a sessão
 * na hora, e é o que permite injetar um conector que primeiro abre um túnel `CONNECT` (assíncrono
 * por natureza) e só então monta a sessão h2 sobre o soquete pronto — ver `tunel-proxy.mjs`.
 */
export async function enviarPorH2({
  url, metodo = 'GET', headers = {}, corpo = null, opcoesTls = {},
  conectar = http2.connect, timeoutMs = 20000, limiteBytes = LIMITE_RETORNO_SP,
} = {}) {
  const u = new URL(url);
  const limpos = {};
  for (const [nome, valor] of Object.entries(headers ?? {})) {
    const chave = nome.toLowerCase();
    if (!PROIBIDOS_H2.has(chave) && !chave.startsWith(':') && valor != null) limpos[chave] = valor;
  }

  const cliente = await conectar(u.origin, opcoesTls);
  try {
    return await new Promise((resolve, reject) => {
      let fechado = false;
      const encerrar = e => { if (!fechado) { fechado = true;clearTimeout(cronometro);e ? reject(e) : null; } };
      const cronometro = setTimeout(() => { encerrar(Error('TEMPO_A1_SP'));cliente.destroy(); }, timeoutMs);

      cliente.on('error', e => { encerrar(e);clearTimeout(cronometro); });
      const fluxo = cliente.request({
        ':method': metodo, ':path': (u.pathname || '/') + u.search, ...limpos,
        ...(corpo ? { 'content-length': Buffer.byteLength(corpo) } : {}),
      });
      fluxo.on('error', e => { encerrar(e);clearTimeout(cronometro); });
      fluxo.on('response', cabecalhos => {
        const bs = [];let n = 0;
        fluxo.on('data', b => {
          n += b.length;
          if (n > limiteBytes) { fluxo.destroy();encerrar(Error('RETORNO_A1_SP_EXCESSIVO')); } else bs.push(b);
        });
        fluxo.on('end', () => {
          if (fechado) return;
          fechado = true;clearTimeout(cronometro);
          const { ':status': http, ...resto } = cabecalhos;
          try {
            resolve({ http, headers: resto, bytes: descomprimirSp(Buffer.concat(bs), resto['content-encoding']) });
          } catch (e) { reject(e); }
        });
      });
      if (corpo) fluxo.end(corpo);else fluxo.end();
    });
  } finally { cliente.close(); }
}

/**
 * Envio da cadeia: tenta h2 e guarda o protocolo que deu certo por host.
 *
 * A queda para HTTP/1.1 é uma sonda ÚNICA por host, e só para pedido sem efeito na origem. Host que
 * já respondeu em h2 nunca baixa de protocolo: depois disso, erro é erro.
 */
export function criarEnvioSp({ enviarH2, enviarH1, registrarProtocolo = () => {} } = {}) {
  if (typeof enviarH2 !== 'function' || typeof enviarH1 !== 'function') throw Error('TRANSPORTE_SP_AUSENTE');
  const protocolo = new Map();

  return async pedido => {
    const host = new URL(pedido.url).hostname;
    const escolhido = protocolo.get(host);
    if (escolhido === 'http/1.1') return enviarH1(pedido);

    try {
      const r = await enviarH2(pedido);
      if (!escolhido) { protocolo.set(host, 'h2');registrarProtocolo(host, 'h2'); }

      return r;
    } catch (e) {
      const seguroRepetir = (pedido.metodo ?? 'GET').toUpperCase() === 'GET';
      if (escolhido === 'h2' || !seguroRepetir || !semSuporteH2(e)) throw e;
      protocolo.set(host, 'http/1.1');registrarProtocolo(host, 'http/1.1');

      return enviarH1(pedido);
    }
  };
}

/**
 * Qual protocolo o host fala, lido do ALPN num aperto de mão TLS e nada mais.
 *
 * 🔴 Existe por causa do POST do certificado: ele vai a um host que a cadeia nunca visita por GET,
 * e `criarEnvioSp` se recusa — de propósito — a repetir POST em outro protocolo. Então o protocolo
 * tem de ser decidido ANTES, e a única sonda aceitável é esta: handshake TLS, leitura do ALPN,
 * desconexão. Zero pedido HTTP, zero autenticação, zero ato na origem.
 */
export function alpnDoHost(origem, { conectar = tls.connect, timeoutMs = 10000 } = {}) {
  const u = new URL(origem);

  return new Promise((resolve, reject) => {
    let fechado = false, soquete = null;
    const encerrar = () => {
      fechado = true;clearTimeout(cronometro);
      try { soquete?.destroy(); } catch { /* já morto */ }
    };
    const cronometro = setTimeout(() => { if (!fechado) { encerrar();reject(Error('TEMPO_ALPN_SP')); } }, timeoutMs);
    const falhar = e => { if (!fechado) { encerrar();reject(e); } };
    const ler = () => {
      if (fechado) return;
      const negociado = soquete.alpnProtocol;
      encerrar();
      resolve(negociado === 'h2' ? 'h2' : 'http/1.1');
    };

    // O conector pode ser síncrono (`tls.connect`) ou devolver promessa (túnel `CONNECT`).
    Promise.resolve()
      .then(() => conectar({ host: u.hostname, port: Number(u.port || 443), servername: u.hostname,
        ALPNProtocols: ['h2', 'http/1.1'] }))
      .then(s => {
        if (fechado) { try { s?.destroy(); } catch { /* já morto */ } return; }
        soquete = s;
        s.on('error', falhar);
        // 🔴 Conector por túnel resolve DEPOIS do `secureConnect`: esperar o evento aqui travaria
        // até o timeout. A marca é posta por quem já apertou a mão, nunca inferida do soquete —
        // `alpnProtocol` vale `null` antes do handshake e `false` quando não houve ALPN, e
        // confundir os dois daria "http/1.1 presumido" num host que fala h2.
        if (s.alpnJaNegociado) return ler();
        s.on('secureConnect', ler);
      }, falhar);
  });
}

/**
 * Identidade de navegador honesto, igual à do Google Chrome instalado neste contêiner.
 *
 * 🔴 Não é disfarce — é a receita que já venceu no `cnd_federal`: identidade REAL da versão
 * instalada, sem stealth. Aqui existe por medida: com cabeçalho mínimo (só `accept` e
 * `accept-language`, sem `user-agent`), o login do gov.br devolveu **500** duas vezes seguidas em
 * 06/11,16h15 e 16h16, já com a afinidade de pod preservada. Cliente HTTP sem `user-agent` não é
 * cliente que aquela aplicação saiba atender.
 */
export function cabecalhosNavegadorSp(versaoChrome = '153.0.0.0') {
  const marca = versaoChrome.split('.')[0];

  return {
    'user-agent': `Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) `
      + `Chrome/${versaoChrome} Safari/537.36`,
    accept: 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
    'accept-language': 'pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
    'accept-encoding': 'gzip, deflate, br',
    'sec-ch-ua': `"Google Chrome";v="${marca}", "Chromium";v="${marca}", "Not=A?Brand";v="24"`,
    'sec-ch-ua-mobile': '?0',
    'sec-ch-ua-platform': '"Linux"',
    'sec-fetch-dest': 'document',
    'sec-fetch-mode': 'navigate',
    'sec-fetch-site': 'none',
    'sec-fetch-user': '?1',
    'upgrade-insecure-requests': '1',
  };
}

/**
 * Descompressão do corpo — consequência de pedir `accept-encoding` como um navegador pede. Sem
 * isto o HTML viria em bytes comprimidos e o extrator do formulário não acharia nada, o que é
 * indistinguível de "a origem não serviu o formulário".
 */
export function descomprimirSp(bytes, codificacao) {
  const como = String(codificacao ?? '').trim().toLowerCase();
  if (!como || como === 'identity') return bytes;
  if (como === 'gzip' || como === 'x-gzip') return gunzipSync(bytes);
  if (como === 'deflate') return inflateSync(bytes);
  if (como === 'br') return brotliDecompressSync(bytes);
  if (como === 'zstd' && typeof zstdDecompressSync === 'function') return zstdDecompressSync(bytes);
  throw Error('CODIFICACAO_SP_DESCONHECIDA:' + como);
}
