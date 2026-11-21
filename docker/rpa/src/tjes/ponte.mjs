/**
 * Saída residencial do nó TJES.
 *
 * 🔴 **O ES só abre com navegador real E IP residencial, juntos** (medido 2026-11-05): curl do
 * datacenter, curl do residencial e Chrome honesto do datacenter levam `403` do `awselb/2.0`.
 * Por isso este nó existe separado — o `rpa-1` não tem credencial de proxy no `environment`, e
 * recriá-lo para ganhar uma env custaria os Chromes de login gov.br.
 *
 * Mesma forma da ponte do `ceat` (`src/ceat/comum.js`), inclusive o filtro de tráfego de FUNDO do
 * Chrome: sem ele, 98% do GB pago vai para "optimization guide" e atualização de componentes, o que
 * já zerou o saldo do IPRoyal em 2 dias. Ponte própria em vez de `import` do `ceat` porque as duas
 * frentes têm credenciais e vidas distintas; o que elas compartilham é a lição, não o arquivo.
 */
import { createServer } from 'node:http';
import { connect as tcp } from 'node:net';
import { randomBytes } from 'node:crypto';

import { CODIGO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

const FUNDO_DO_CHROME = /(^|\.)(optimizationguide-pa\.googleapis\.com|update\.googleapis\.com|clientservices\.googleapis\.com|content-autofill\.googleapis\.com|safebrowsing\.googleapis\.com|safebrowsing\.google\.com|gvt1\.com|gvt2\.com|googleusercontent\.com|mtalk\.google\.com|android\.clients\.google\.com|accounts\.google\.com|clients[0-9]*\.google\.com)$/i;

export const ehFundoDoChrome = (host) => FUNDO_DO_CHROME.test(String(host ?? '').toLowerCase());

/**
 * Credencial residencial do nó. País e sessão são SUFIXOS DA SENHA no IPRoyal — a sessão fixa por
 * pedido mantém o mesmo IP do `GET` do formulário até o `POST` da emissão.
 *
 * `sessao` fixa o IP por fora: o token do AWS WAF (`aws-waf.mjs`) é preso ao IP, e o Laravel usa a
 * MESMA sessão nas chamadas HTTP que vêm depois. Sem ela, sessão aleatória por pedido.
 */
export const proxyResidencial = (sessao = null) => {
  const host = (process.env.RPA_TJES_PROXY_HOST ?? '').trim();
  const porta = Number(process.env.RPA_TJES_PROXY_PORTA ?? 0);
  const usuario = (process.env.RPA_TJES_PROXY_USUARIO ?? '').trim();
  const base = (process.env.RPA_TJES_PROXY_SENHA ?? '').trim();

  if (!host || !porta || !usuario || !base) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE,
      'Sem saída residencial para o TJES (RPA_TJES_PROXY_*) — o tribunal recusa o IP do contêiner.');
  }

  const sufixos = [
    (process.env.RPA_TJES_PROXY_PAIS ?? 'country-br').trim(),
    `session-${sessao ?? `tjes${randomBytes(4).toString('hex')}`}`,
    (process.env.RPA_TJES_PROXY_SESSAO_TTL ?? 'lifetime-30m').trim(),
  ].filter(Boolean);

  return { host, porta, usuario, senha: [base, ...sufixos].join('_'), tipo: 'residencial' };
};

/** Sobe a ponte local sem autenticação na frente do proxy que exige. Devolve `{ url, bytes, fechar, semSaldo }`. */
export const abrirPonte = async (proxy) => {
  const recusas = new Map();
  let bytes = 0;
  const cred = 'Basic ' + Buffer.from(`${proxy.usuario}:${proxy.senha}`).toString('base64');

  /*
   * 🔴 Todo socket que passa por aqui fica registrado, e `fechar()` destrói todos.
   *
   * Medido em 2026-11-05, no PRIMEIRO pedido real do nó: o Chrome morreu, o PDF foi salvo, e
   * `servidor.close()` NUNCA chamou o callback — um socket do túnel continuou de pé (o proxy
   * residencial mantém keep-alive e ninguém fechou). A promessa do `fechar()` não resolveu, o
   * `finally` do pedido não terminou e o nó ficou `TJES_OCUPADO` para sempre: toda consulta
   * seguinte recusada com o portal no ar. `close()` sozinho é "pare de aceitar", não "encerre".
   */
  const sockets = new Set();
  const registrar = (s) => {
    sockets.add(s);
    s.once('close', () => sockets.delete(s));
  };

  // Só CONNECT interessa: tudo no TJES é HTTPS.
  const servidor = createServer((_req, res) => { res.writeHead(405); res.end(); });

  servidor.on('connect', (req, cliente) => {
    const [host, porta] = String(req.url).split(':');
    registrar(cliente);

    if (ehFundoDoChrome(host)) {
      const direto = tcp({ host, port: Number(porta) || 443 }, () => {
        cliente.write('HTTP/1.1 200 Connection Established\r\n\r\n');
        direto.pipe(cliente);
        cliente.pipe(direto);
      });
      registrar(direto);
      direto.on('error', () => cliente.destroy());
      cliente.on('error', () => direto.destroy());
      return;
    }

    const acima = tcp({ host: proxy.host, port: proxy.porta }, () => {
      acima.write(`CONNECT ${req.url} HTTP/1.1\r\nHost: ${req.url}\r\nProxy-Authorization: ${cred}\r\n\r\n`);
    });
    registrar(acima);

    let lido = false;
    cliente.on('data', (b) => { bytes += b.length; });
    acima.on('data', (b) => {
      bytes += b.length;
      if (lido) return;
      lido = true;

      const status = Number(b.toString('latin1').split(' ')[1]);
      if (status !== 200) {
        // Recusa do proxy DE CIMA, não do tribunal. Distinguir evita caçar bug no TJES.
        recusas.set(status, (recusas.get(status) ?? 0) + 1);
        log.aviso('tjes: proxy residencial recusou o túnel', { alvo: req.url, status });
        cliente.end(`HTTP/1.1 ${status || 502} Proxy Refused\r\n\r\n`);
        acima.destroy();
        return;
      }

      cliente.write('HTTP/1.1 200 Connection Established\r\n\r\n');
      acima.pipe(cliente);
      cliente.pipe(acima);
    });

    acima.on('error', () => cliente.destroy());
    cliente.on('error', () => acima.destroy());
  });

  await new Promise((ok) => servidor.listen(0, '127.0.0.1', ok));
  // A ponte é infraestrutura: nunca deve ser o que mantém o processo vivo (mesma escolha do
  // `proxy-local.js`). Sem isto, socket pendurado de terceiro segura o nó inteiro.
  servidor.unref();

  return {
    url: `http://127.0.0.1:${servidor.address().port}`,
    bytes: () => bytes,
    /** `402` do IPRoyal = o NOSSO saldo acabou, não o tribunal fora do ar. */
    semSaldo: () => (recusas.get(402) ?? 0) > 0,
    /**
     * Encerra de verdade: destrói os sockets vivos, fecha o servidor e **desiste depois de 2 s**.
     * A corrida existe porque a ponte é detalhe de infraestrutura — nenhum pedido deve ficar preso
     * esperando um socket de terceiro, e o `ocupado` do servidor depende deste retorno.
     */
    fechar: async () => {
      for (const s of sockets) s.destroy();
      sockets.clear();
      servidor.closeAllConnections?.();

      await Promise.race([
        new Promise((ok) => servidor.close(() => ok())),
        new Promise((ok) => setTimeout(ok, 1000)),
      ]);
    },
  };
};

/** Roda `tarefa(argsDoChrome)` atrás de uma ponte nova e fecha a ponte no fim, com ou sem erro. */
export const comPonte = async (tarefa) => {
  const ponte = await abrirPonte(proxyResidencial());
  try {
    return await tarefa([`--proxy-server=${ponte.url}`, '--proxy-bypass-list=<-loopback>']);
  } catch (e) {
    if (ponte.semSaldo()) {
      throw new FalhaRpa(CODIGO.CREDENCIAL_RECUSADA,
        'O proxy residencial recusou por falta de saldo (402 do IPRoyal). Recarregar em /app/admin/provedores.',
        { recuperavel: true });
    }
    throw e;
  } finally {
    log.info('tjes: consumo do proxy no pedido', { kb: Math.round(ponte.bytes() / 1024) });
    await ponte.fechar();
  }
};
