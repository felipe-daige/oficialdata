import { createServer } from 'node:http';
import { connect as tcpConnect } from 'node:net';

import { config } from './config.js';
import { log } from './log.js';

/**
 * Ponte local sem autenticação, na frente de um proxy que EXIGE autenticação.
 *
 * 🔴 **Por que isto existe.** O chromium não consegue usar o proxy residencial direto. Medido em
 * 2026-09-14: com `--proxy-server=http://geo.iproyal.com:12321` + `page.authenticate`, toda
 * navegação morre em `net::ERR_TUNNEL_CONNECTION_FAILED`. As MESMAS credenciais passam por CONNECT
 * cru do mesmo container — logo não é credencial.
 *
 * A causa é a ordem do handshake: o Chrome manda o CONNECT **sem** credencial, espera um `407` e só
 * então repete com `Proxy-Authorization`. O IPRoyal **derruba a conexão** no CONNECT anônimo em vez
 * de devolver `407`, e o Chrome nunca chega à segunda tentativa. `--proxy-server` também não aceita
 * usuário e senha na URL: o chromium descarta o userinfo em silêncio (ver `navegador.js`).
 *
 * A ponte resolve mandando a credencial **já na primeira** ida: o Chrome fala com `127.0.0.1` sem
 * autenticação nenhuma, e quem carrega o `Proxy-Authorization` para cima somos nós.
 *
 * 🔴 Escuta SÓ em `127.0.0.1`. Um proxy aberto sem autenticação escutando em `0.0.0.0` dentro de uma
 * rede docker é um relay de graça para qualquer container vizinho.
 */
const credencial = () =>
  'Basic ' + Buffer.from(`${config.proxy.usuario}:${config.proxy.senha}`).toString('base64');

const upstream = () => {
  const u = new URL(config.proxy.servidor);
  return { host: u.hostname, port: Number(u.port || 80) };
};

let servidor = null;
let endereco = null;

/** Sobe a ponte (uma vez por processo) e devolve `http://127.0.0.1:<porta>` para o `--proxy-server`. */
export const garantirProxyLocal = async () => {
  if (endereco) return endereco;
  if (!config.proxy.ativo || !config.proxy.usuario) return null;

  const alvo = upstream();

  servidor = createServer((req, res) => {
    // Caminho HTTP simples (sem TLS). O Chrome manda URL absoluta ao proxy.
    const cliente = tcpConnect(alvo, () => {
      const cabecalhos = { ...req.headers, 'proxy-authorization': credencial(), connection: 'close' };
      const linhas = Object.entries(cabecalhos).map(([k, v]) => `${k}: ${v}`).join('\r\n');
      cliente.write(`${req.method} ${req.url} HTTP/1.1\r\n${linhas}\r\n\r\n`);
      req.pipe(cliente);
    });
    cliente.on('error', () => res.destroy());
    cliente.pipe(res.socket);
  });

  // O que importa para HTTPS: o túnel.
  servidor.on('connect', (req, socketCliente) => {
    const acima = tcpConnect(alvo, () => {
      acima.write(
        `CONNECT ${req.url} HTTP/1.1\r\nHost: ${req.url}\r\nProxy-Authorization: ${credencial()}\r\n\r\n`,
      );
    });

    let cabecalhoLido = false;

    acima.on('data', (bloco) => {
      if (cabecalhoLido) return;
      cabecalhoLido = true;

      const status = Number(bloco.toString('latin1').split(' ')[1]);

      if (status !== 200) {
        // Erro do proxy DE CIMA, não da origem. Distinguir importa: senão vira "o portal caiu".
        log.aviso('proxy de cima recusou o túnel', { alvo: req.url, status });
        socketCliente.end(`HTTP/1.1 ${status || 502} Proxy Refused\r\n\r\n`);
        return acima.destroy();
      }

      socketCliente.write('HTTP/1.1 200 Connection Established\r\n\r\n');
      acima.pipe(socketCliente);
      socketCliente.pipe(acima);
    });

    acima.on('error', (e) => {
      log.aviso('túnel para o proxy de cima falhou', { alvo: req.url, erro: e.message });
      socketCliente.destroy();
    });
    socketCliente.on('error', () => acima.destroy());
  });

  await new Promise((ok) => servidor.listen(0, '127.0.0.1', ok));
  servidor.unref();

  endereco = `http://127.0.0.1:${servidor.address().port}`;
  log.info('ponte de proxy local no ar', { escuta: endereco, acima: config.proxy.servidor });

  return endereco;
};
