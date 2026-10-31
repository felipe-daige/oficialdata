/** Piloto manual local no nó RPA: HTTP loopback, sem origem/credencial/emissão real. */
import { createServer } from 'node:http';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { vigiarDocumento } from '../../src/sefaz-ap/documento.mjs';

const { comChromeHonesto } = await import(process.env.RPA_CHROME_MODULO ?? '../../src/navegador-honesto.js');
const bytes = Buffer.from('%PDF-1.4\nfixture de transporte local, não certidão\n%%EOF');
let posts = 0;
const servidor = createServer((req, res) => {
  if (req.method === 'POST' && req.url === '/emitir') {
    posts++;
    res.writeHead(200, { 'content-type': 'application/pdf', 'content-length': bytes.length });
    res.end(bytes);
  } else if (req.method === 'GET' && req.url === '/') {
    res.setHeader('content-type', 'text/html; charset=utf-8');
    res.end('<form action="/emitir" method="post" target="blank"><button>Enviar fixture local</button></form>');
  } else { res.writeHead(404); res.end(); }
});
await new Promise(resolve => servidor.listen(0, '127.0.0.1', resolve));
try {
  const url = `http://127.0.0.1:${servidor.address().port}`;
  await comChromeHonesto('ap-piloto-cdp-local', async page => {
    await page.goto(url);
    await page.waitForSelector('button', { timeout: 5000 });
    const novo = new Promise(resolve => page.once('popup', resolve));
    await page.evaluate(() => window.open('about:blank', 'blank'));
    const popup = await novo;
    const captura = await vigiarDocumento(popup, { url: `${url}/emitir`, timeout: 10000 });
    try {
      await page.bringToFront();
      await page.$eval('button', botao => botao.click());
      const r = await captura.esperar();
      assert.equal(r.pdf, true);
      assert.deepEqual(r.bytes, bytes);
      assert.equal(posts, 1);
      assert.equal(r.submissoes, 1);
      console.log(JSON.stringify({ rede_externa: false, posts, pdf_original: true,
        bytes: r.bytes.length, sha256: createHash('sha256').update(r.bytes).digest('hex') }));
    } finally { await captura.fechar(); }
  });
} finally { await new Promise(resolve => servidor.close(resolve)); }
