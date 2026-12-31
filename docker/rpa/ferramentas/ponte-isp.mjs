// Ponte local (127.0.0.1) na frente do proxy ISP com autenticação: o Chrome não manda credencial no 1º CONNECT.
// Nasceu no Chrome do CIB (24/12/2026) e serve todo Chrome com `"proxy": "isp"` no `docker/rpa/chromes.json`
// (SIGEF desde 25/12/2026: o portal do Incra recusava as buscas do IP da VPS). Credencial em arquivo 0600, nunca na
// linha de comando. Uso: node ponte-isp.mjs <porta> <arquivo-da-credencial>
import { createServer } from 'node:http';
import { connect } from 'node:net';
import { readFileSync, appendFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
const credencial = process.argv[3] || '/estado/ponte-isp/isp.json';
const c = JSON.parse(readFileSync(credencial, 'utf8'));
const auth = 'Basic ' + Buffer.from(`${c.usuario}:${c.senha}`).toString('base64');
const porta = Number(process.argv[2] || 18098);
const arquivoLog = join(dirname(credencial), 'ponte-isp.log');
const log = (m) => { try { appendFileSync(arquivoLog, `${new Date().toISOString()} ${m}\n`); } catch {} };
const srv = createServer((req, res) => {
  const up = connect(c.porta, c.host, () => {
    const h = { ...req.headers, 'proxy-authorization': auth, connection: 'close' };
    up.write(`${req.method} ${req.url} HTTP/1.1\r\n${Object.entries(h).map(([k, v]) => `${k}: ${v}`).join('\r\n')}\r\n\r\n`);
    req.pipe(up);
  });
  up.on('error', () => res.destroy());
  up.pipe(res.socket);
});
srv.on('connect', (req, cli, cabeca) => {
  const up = connect(c.porta, c.host, () => {
    up.write(`CONNECT ${req.url} HTTP/1.1\r\nHost: ${req.url}\r\nProxy-Authorization: ${auth}\r\n\r\n`);
  });
  let pronto = false;
  up.once('data', (d) => {
    const linha = d.toString().split('\r\n')[0];
    if (!/ 200 /.test(linha + ' ')) { log(`recusa ${req.url} ${linha}`); cli.end('HTTP/1.1 502 Bad Gateway\r\n\r\n'); up.destroy(); return; }
    pronto = true;
    cli.write('HTTP/1.1 200 Connection Established\r\n\r\n');
    if (cabeca?.length) up.write(cabeca);
    up.pipe(cli); cli.pipe(up);
  });
  const fim = () => { up.destroy(); cli.destroy(); };
  up.on('error', (e) => { if (!pronto) log(`erro ${req.url} ${e.message}`); fim(); });
  cli.on('error', fim);
});
srv.listen(porta, '127.0.0.1', () => log(`ponte em 127.0.0.1:${porta}`));
