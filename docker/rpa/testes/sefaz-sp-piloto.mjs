/** Chrome real + servidor local. Não acessa origem, perfil humano ou endpoint comercial. */
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { readFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import assert from 'node:assert/strict';
import { capturarSp, RAIZ, CNPJ } from '../src/sefaz-sp/ato.mjs';
const require = createRequire('/app/package.json');const puppeteer = require('puppeteer-core');
const bytes = await readFile(new URL('../../../tests/Fixtures/SefazSp/negativa-original.pdf', import.meta.url));
let posts = 0, downloads = 0, modo = 'pdf';
const form = `<button>Sair</button><form id="formEmitir" method="post" action="${RAIZ}/EmitirECND">
<select id="tipoDocumento" name="tipoDocumento" onchange="document.querySelector('#cnpjBase').style.display='';document.querySelector('#btnEmitir').disabled=false"><option value="">Selecione</option><option value="CNPJ">CNPJ Base</option></select>
<input id="cnpjBase" name="cnpjBase" maxlength="8" style="display:none"><input type="hidden" name="__RequestVerificationToken" value="fixture-local"><button id="btnEmitir" disabled>Emitir</button></form>`;
const server = createServer(async (req, res) => {
  const u = new URL(req.url, 'http://localhost');
  if (u.pathname.endsWith('/BaixarCertidao')) {
    downloads++;res.writeHead(200, { 'Content-Type': modo === 'pdf' ? 'application/pdf' : 'text/html', 'Content-Disposition': 'attachment; filename="original.pdf"' });
    res.end(modo === 'pdf' ? bytes : Buffer.from('<html>Erro na origem</html>'));return;
  }
  if (req.method === 'POST') {
    posts++;let b = '';for await (const x of req) b += x;
    assert.equal(new URLSearchParams(b).get('cnpjBase'), '63112970');
    res.writeHead(302, { Location: `${RAIZ}/EmitirECND/CertidaoEmitida` });res.end();return;
  }
  res.setHeader('Content-Type', 'text/html; charset=utf-8');
  if (u.pathname.endsWith('/CertidaoEmitida')) {
    const q = new URLSearchParams({ numeroDocumento: '63112970', tipoCertidao: 'Negativa', dataEmissao: '02/11/2026 01:24:10', idConsultaPGE: 'fixture' });
    res.end(`<button>Sair</button><p>Certidão emitida com sucesso para o CNPJ 63112970</p><button onclick="document.querySelector('#mais').hidden=false">Clique aqui para ver mais informações</button><div id="mais" hidden><a href="${RAIZ}/EmitirECND/BaixarCertidao?${q}">Baixar eCND</a></div>`);
  } else res.end(form);
});
await new Promise(r => server.listen(0, '127.0.0.1', r));
const origem = `http://127.0.0.1:${server.address().port}`;
const browser = await puppeteer.launch({ executablePath: '/usr/bin/google-chrome', headless: true,
  args: ['--no-sandbox', '--disable-dev-shm-usage'] });
try {
  for (const caso of ['pdf', 'html']) {
    modo = caso;posts = 0;downloads = 0;let marcadores = 0;
    const page = await browser.newPage();const urls = [];
    page.on('request', r => urls.push(r.url()));
    try {
      const r = await capturarSp(page, CNPJ, { origem, timeout: 5000, marcarInicio: async () => { marcadores++; } });
      assert.equal(caso, 'pdf');assert.deepEqual(r.bytes, bytes);
      assert.equal(r.sha256, createHash('sha256').update(bytes).digest('hex'));
      assert.equal(r.data_emissao_origem, '02/11/2026 01:24:10');
    } catch (e) { assert.equal(caso, 'html');assert.equal(e.message, 'DOCUMENTO_NAO_CAPTURADO_SEM_REPETICAO'); }
    assert.equal(marcadores, 1);assert.equal(posts, 1);assert.equal(downloads, 1);
    assert(urls.every(u => u.startsWith(origem)));
    await page.close();
  }
  console.log(JSON.stringify({ resultado: 'PASS', casos: 2, chrome: await browser.version(), requests_origem: 0,
    fluxo: 'POST local único → resultado → download local único; PDF original preservado e HTML recusado' }));
} finally { await browser.close();await new Promise(r => server.close(r)); }
