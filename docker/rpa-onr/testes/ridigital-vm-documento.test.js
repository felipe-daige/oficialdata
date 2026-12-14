import assert from 'node:assert/strict';
import test from 'node:test';
import { createHash } from 'node:crypto';
import { mkdir, mkdtemp, readFile, readdir, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { buscarPdfVm, documentoVm, pdfVmCompleto } from '../src/onr/ridigital/vm-documento.js';

const URL_PDF = 'https://ridigital.org.br/VisualizarMatricula/VMPDF.aspx';
const entrada = { url: URL_PDF, cookie: 'ASP.NET_SessionId=abc', userAgent: 'UA real', referer: 'https://ridigital.org.br/x', limite: 30 * 1024 * 1024, timeout: 60000 };

// PDF grande e inteiro, como a matrícula 40.037 de Barra do Garças/MT (6,8 MB, 8 páginas, 03/12/2026).
const pdfGrande = Buffer.concat([Buffer.from('%PDF-1.4\n'), Buffer.alloc(7 * 1024 * 1024, 0x41), Buffer.from('\nstartxref\n123\n%%EOF\n')]);
// O que o caminho antigo arquivou três vezes: começa como PDF e para no meio de uma imagem.
const pdfCortado = pdfGrande.subarray(0, 3 * 1024 * 1024);

const corpoEmPartes = (bytes, tamanho = 512 * 1024) => (async function* () {
  for (let i = 0; i < bytes.length; i += tamanho) yield bytes.subarray(i, i + tamanho);
})();
const resposta = ({ status = 200, headers = {}, corpo = pdfGrande } = {}) => ({
  status, ok: status >= 200 && status < 300,
  headers: new Headers({ 'content-type': 'application/octet-stream', ...headers }),
  body: corpoEmPartes(corpo),
});

test('PDF da visualização sem %%EOF no fim é incompleto', () => {
  assert.equal(pdfVmCompleto(pdfGrande), true);
  assert.equal(pdfVmCompleto(pdfCortado), false);
  assert.equal(pdfVmCompleto(Buffer.from('<html>login</html>')), false);
});

test('download grande vem inteiro pelo Node, com cookie da sessão e sem seguir redirecionamento', async () => {
  const chamadas = [];
  const bytes = await buscarPdfVm(entrada, async (url, opcoes) => { chamadas.push({ url, opcoes }); return resposta(); });
  assert.equal(bytes.length, pdfGrande.length);
  assert.ok(bytes.equals(pdfGrande));
  assert.equal(chamadas.length, 1);
  assert.equal(chamadas[0].url, URL_PDF);
  assert.equal(chamadas[0].opcoes.redirect, 'manual');
  assert.equal(chamadas[0].opcoes.headers.Cookie, 'ASP.NET_SessionId=abc');
  assert.equal(chamadas[0].opcoes.headers['User-Agent'], 'UA real');
});

test('endereço fora do VMPDF do RI Digital é recusado antes do fetch', async () => {
  let chamou = false;
  for (const url of ['https://evil.example/VisualizarMatricula/VMPDF.aspx', 'https://ridigital.org.br/Outra.aspx', 'https://u:p@ridigital.org.br/VisualizarMatricula/VMPDF.aspx']) {
    await assert.rejects(buscarPdfVm({ ...entrada, url }, async () => { chamou = true; }), { codigo: 'FORMA_INESPERADA' });
  }
  assert.equal(chamou, false);
});

test('redirecionamento para o login é sessão expirada; outro destino é recusado', async () => {
  await assert.rejects(buscarPdfVm(entrada, async () => resposta({ status: 302, headers: { location: '/Acesso.aspx?ReturnUrl=x' } })), { codigo: 'SESSAO_EXPIRADA' });
  await assert.rejects(buscarPdfVm(entrada, async () => resposta({ status: 302, headers: { location: 'https://outro.example/a.pdf' } })), { codigo: 'FORMA_INESPERADA' });
});

test('HTTP de erro e arquivo acima do limite são recusados', async () => {
  await assert.rejects(buscarPdfVm(entrada, async () => resposta({ status: 500 })), { codigo: 'FORMA_INESPERADA' });
  await assert.rejects(buscarPdfVm({ ...entrada, limite: 1024 * 1024 }, async () => resposta()), { codigo: 'FORMA_INESPERADA' });
  await assert.rejects(buscarPdfVm({ ...entrada, limite: 1024 * 1024 }, async () => resposta({ headers: { 'content-length': String(pdfGrande.length) } })), { codigo: 'FORMA_INESPERADA' });
});

test('download que não termina no prazo é TIMEOUT recuperável', async () => {
  const pendurado = async (_url, { signal }) => new Promise((_, rejeitar) => signal.addEventListener('abort', () => rejeitar(Object.assign(new Error('abortado'), { name: 'AbortError' }))));
  await assert.rejects(buscarPdfVm({ ...entrada, timeout: 50 }, pendurado), e => e.codigo === 'TIMEOUT' && e.recuperavel === true);
});

function pagina({ protocolo = 'VM032202627', semBotao = false, aviso = null } = {}) {
  let url;
  const ouvintes = new Map();
  const cliques = [];
  const page = new Proxy({
    on: (evento, fn) => { ouvintes.set(evento, fn); },
    off: (evento) => { ouvintes.delete(evento); },
    goto: async (u) => { url = u; },
    url: () => url,
    $eval: async (sel) => { assert.equal(sel, '#lblProtocolo2'); return protocolo; },
    $: async (sel) => (sel === '#btnPDF' && !semBotao ? {} : null),
    // Com `aviso`, o portal responde ao clique só com o alert (prazo de 24 h vencido) e o VMPDF nunca chega.
    waitForResponse: (filtro) => {
      const r = { url: () => `${URL_PDF}`, headers: () => ({}) };
      assert.equal(filtro(r), true);
      return aviso ? new Promise(() => {}) : Promise.resolve(r);
    },
    click: async (sel) => {
      assert.equal(sel, '#btnPDF');
      cliques.push(sel);
      if (aviso) await ouvintes.get('dialog')?.({ message: () => aviso, dismiss: async () => {} });
    },
    cookies: async (u) => { assert.equal(u, URL_PDF); return [{ name: 'ASP.NET_SessionId', value: 'abc' }, { name: 'aut', value: 'x' }]; },
    // Só o userAgent passa pela página. O PDF nunca: era o caminho que cortava e estourava o protocolTimeout.
    evaluate: async (fn) => {
      if (String(fn).includes('navigator.userAgent')) return 'UA real';
      throw new Error('o PDF não pode atravessar page.evaluate');
    },
  }, { get(alvo, prop) { if (prop === 'cliques') return cliques; if (!(prop in alvo)) throw new Error(`page.${String(prop)} inesperado`); return alvo[prop]; } });
  return page;
}
const listar = async () => ({ pedidos: [{ numero_pedido: 'VM032202627', itens: [{ anexo_id: '32202627' }] }] });
const pedido = { protocolo: 'VM032202627', anexoId: '32202627' };

test('visualização grande é arquivada inteira, com hash, sem passar pela página', async () => {
  const diretorioBase = await mkdtemp(join(tmpdir(), 'vm-doc-'));
  try {
    const chamadas = [];
    const r = await documentoVm(pagina(), pedido, {
      diretorioBase, listar, texto: async () => 'Visualização disponibilizada pelo RI Digital (ridigital.org.br)',
      obterPdf: async (arg) => { chamadas.push(arg); return pdfGrande; },
    });
    const sha = createHash('sha256').update(pdfGrande).digest('hex');
    assert.equal(r.estado, 'SUCESSO');
    assert.equal(r.bytes, pdfGrande.length);
    assert.equal(r.sha256, sha);
    assert.equal(r.arquivo, `rpa/ridigital/vm/VM032202627/32202627-${sha}.pdf`);
    assert.equal(r.prova.achado, true);
    assert.ok((await readFile(join(diretorioBase, r.arquivo))).equals(pdfGrande));
    assert.equal(chamadas[0].url, URL_PDF);
    assert.equal(chamadas[0].cookie, 'ASP.NET_SessionId=abc; aut=x');
    assert.equal(chamadas[0].userAgent, 'UA real');
    assert.equal(chamadas[0].limite, 30 * 1024 * 1024);
  } finally { await rm(diretorioBase, { recursive: true, force: true }); }
});

test('PDF cortado não é arquivado e volta como falha recuperável', async () => {
  const diretorioBase = await mkdtemp(join(tmpdir(), 'vm-doc-'));
  try {
    await assert.rejects(
      documentoVm(pagina(), pedido, { diretorioBase, listar, texto: async () => '', obterPdf: async () => pdfCortado }),
      e => e.codigo === 'FORMA_INESPERADA' && e.recuperavel === true,
    );
    await assert.rejects(readdir(join(diretorioBase, 'rpa/ridigital/vm/VM032202627')));
  } finally { await rm(diretorioBase, { recursive: true, force: true }); }
});

test('sem botão de PDF continua VAZIO, sem download', async () => {
  let baixou = false;
  const r = await documentoVm(pagina({ semBotao: true }), pedido, { listar, obterPdf: async () => { baixou = true; } });
  assert.equal(r.estado, 'VAZIO');
  assert.equal(baixou, false);
});

const guardar = async (diretorioBase, bytes) => {
  const sha = createHash('sha256').update(bytes).digest('hex');
  await mkdir(join(diretorioBase, 'rpa/ridigital/vm/VM032202627'), { recursive: true });
  await writeFile(join(diretorioBase, `rpa/ridigital/vm/VM032202627/32202627-${sha}.pdf`), bytes);
  return sha;
};
const prova = async () => 'Visualização disponibilizada pelo RI Digital (ridigital.org.br)';

test('cópia inteira já guardada é devolvida sem clicar no portal (o PDF some 24 h depois)', async () => {
  const diretorioBase = await mkdtemp(join(tmpdir(), 'vm-doc-'));
  try {
    await guardar(diretorioBase, pdfCortado);
    const sha = await guardar(diretorioBase, pdfGrande);
    const page = pagina();
    const r = await documentoVm(page, pedido, { diretorioBase, listar, texto: prova, obterPdf: async () => { throw new Error('não baixa de novo'); } });
    assert.equal(r.estado, 'SUCESSO');
    assert.equal(r.arquivo, `rpa/ridigital/vm/VM032202627/32202627-${sha}.pdf`);
    assert.equal(r.sha256, sha);
    assert.equal(r.bytes, pdfGrande.length);
    assert.equal(r.prova.achado, true);
    assert.deepEqual(page.cliques, []);
  } finally { await rm(diretorioBase, { recursive: true, force: true }); }
});

test('cópia cortada ou sem o carimbo não serve: baixa de novo', async () => {
  const diretorioBase = await mkdtemp(join(tmpdir(), 'vm-doc-'));
  try {
    await guardar(diretorioBase, pdfCortado);
    let baixou = 0;
    const r = await documentoVm(pagina(), pedido, { diretorioBase, listar, texto: prova, obterPdf: async () => { baixou++; return pdfGrande; } });
    assert.equal(r.estado, 'SUCESSO');
    assert.equal(baixou, 1);
    const semCarimbo = await mkdtemp(join(tmpdir(), 'vm-doc-'));
    try {
      await guardar(semCarimbo, pdfGrande);
      let baixou2 = 0;
      await documentoVm(pagina(), pedido, { diretorioBase: semCarimbo, listar, texto: async () => '', obterPdf: async () => { baixou2++; return pdfGrande; } });
      assert.equal(baixou2, 1);
    } finally { await rm(semCarimbo, { recursive: true, force: true }); }
  } finally { await rm(diretorioBase, { recursive: true, force: true }); }
});

test('prazo de 24 h vencido sem cópia vira EXPIRADO na hora, sem esperar o VMPDF', async () => {
  const diretorioBase = await mkdtemp(join(tmpdir(), 'vm-doc-'));
  try {
    const aviso = 'Esse pedido não pode mais ser visualizado. O prazo para visualização expirou em 03/12/2026';
    const r = await documentoVm(pagina({ aviso }), pedido, { diretorioBase, listar, texto: prova, obterPdf: async () => { throw new Error('não chega aqui'); } });
    assert.equal(r.estado, 'EXPIRADO');
    assert.equal(r.protocolo, 'VM032202627');
    assert.match(r.motivo, /expirou em 03\/12\/2026/);
  } finally { await rm(diretorioBase, { recursive: true, force: true }); }
});
