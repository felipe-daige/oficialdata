import assert from 'node:assert/strict';
import test from 'node:test';
import { mkdtemp, readFile, readdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createHash } from 'node:crypto';
import { baixarAnexo, buscarPdf, nomeDoArquivo } from '../src/onr/ridigital/download.js';
const fixture = async (nome) => JSON.parse(await readFile(new URL(`fixtures/${nome}.json`, import.meta.url)));
const lista = await fixture('ridigital-certidao-listagem');
const detalhe = await fixture('ridigital-certidao-detalhe-85');
const entrada = { servico: 'certidao', protocolo: 'p26100250427d', anexoId: 'RedigidoB2' };
const pdf = Buffer.from('%PDF-1.4\n%%EOF');
const respostaPdf = { tipo: 'application/pdf', ok: true, status: 200, url: 'https://ridigital.org.br/Downloads/DownloadAnexosPedidos.aspx', disposicao: 'attachment; filename="S26100270024D_52444574.pdf"', base64: pdf.toString('base64') };
function pagina(resposta = respostaPdf, numero = 'P26100250427D') {
  let url;
  const chamadas = [];
  const page = new Proxy({
    goto: async (u) => { url = u; return { ok: () => true }; },
    url: () => url,
    evaluate: async (fn, arg) => {
      if (fn.name === 'extrairTabelas') return structuredClone(url.includes('lstConsultaPedidos') ? detalhe : lista);
      if (fn.name === 'lerNumeroDoPedido') return numero;
      if (fn === buscarPdf) { chamadas.push(arg); return resposta; }
      throw new Error(`evaluate inesperado: ${fn.name}`);
    },
  }, { get(target, prop) { if (!(prop in target)) throw new Error(`page.${String(prop)} inesperado`); return target[prop]; } });
  return { page, chamadas };
}
test('nome do Content-Disposition é metadado saneado, não caminho', () => {
  assert.equal(nomeDoArquivo('attachment; filename="../../certidao.pdf"'), 'certidao.pdf');
  assert.equal(nomeDoArquivo("attachment; filename*=UTF-8''certid%C3%A3o.pdf"), 'certid_o.pdf');
  assert.equal(nomeDoArquivo(null), null);
  assert.equal(nomeDoArquivo('filename=".."'), null);
});
test('PDF arquivado por chave exata no pedido confirmado, URL de origem fixa e hash', async () => {
  const diretorioBase = await mkdtemp(join(tmpdir(), 'certidao-test-'));
  try {
    const { page, chamadas } = pagina();
    const r = await baixarAnexo(page, entrada, { diretorioBase });
    assert.equal(r.estado, 'SUCESSO');
    assert.equal(r.protocolo, 'P26100250427D');
    assert.equal(r.id_pedido, '45468045');
    assert.equal(r.nome_arquivo, 'S26100270024D_52444574.pdf');
    assert.equal(r.sha256, createHash('sha256').update(pdf).digest('hex'));
    assert.equal(r.prova.achado, false);
    assert.deepEqual(await readFile(join(diretorioBase, r.arquivo)), pdf);
    assert.deepEqual(await readdir(join(diretorioBase, 'rpa/ridigital/certidao/P26100250427D')), ['RedigidoB2.pdf']);
    assert.equal(chamadas[0].url, 'https://ridigital.org.br/Downloads/DownloadAnexosPedidos.aspx?c=RedigidoB2');
    assert.equal(chamadas[0].timeout, 60000);
  } finally { await rm(diretorioBase, { recursive: true, force: true }); }
});
test('chave parcial não corresponde ao anexo, sem fetch', async () => {
  const { page, chamadas } = pagina();
  assert.equal((await baixarAnexo(page, { ...entrada, anexoId: 'RedigidoB' })).estado, 'VAZIO');
  assert.equal(chamadas.length, 0);
});
test('pedido diferente é recusado antes do fetch', async () => {
  const { page, chamadas } = pagina(respostaPdf, 'P26100278497D');
  await assert.rejects(baixarAnexo(page, entrada), (e) => e.codigo === 'FORMA_INESPERADA');
  assert.equal(chamadas.length, 0);
});
for (const [nome, resposta, codigo] of [
  ['Content-Type HTML com bytes PDF', { ...respostaPdf, tipo: 'text/html' }, 'FORMA_INESPERADA'],
  ['Content-Type ausente', { ...respostaPdf, tipo: null }, 'FORMA_INESPERADA'],
  ['octet-stream inline', { ...respostaPdf, tipo: 'application/octet-stream', disposicao: 'inline' }, 'FORMA_INESPERADA'],
  ['redirecionamento externo', { ...respostaPdf, url: 'https://exemplo.org/documento.pdf' }, 'FORMA_INESPERADA'],
  ['origem HTTP', { ...respostaPdf, url: 'http://ridigital.org.br/documento.pdf' }, 'FORMA_INESPERADA'],
  ['HTML', { ...respostaPdf, base64: Buffer.from('<html>erro</html>').toString('base64') }, 'FORMA_INESPERADA'],
  ['login redirecionado', { ...respostaPdf, url: 'https://ridigital.org.br/Acesso.aspx' }, 'SESSAO_EXPIRADA'],
  ['HTML login', { ...respostaPdf, base64: Buffer.from('<form action="Acesso.aspx">').toString('base64') }, 'SESSAO_EXPIRADA'],
  ['HTTP erro', { ...respostaPdf, ok: false, status: 503 }, 'FORMA_INESPERADA'],
  ['tamanho', { ...respostaPdf, excesso: true }, 'FORMA_INESPERADA'],
  ['timeout', { timeout: true }, 'TIMEOUT'],
]) test(`${nome} não grava arquivo`, async () => {
  const diretorioBase = await mkdtemp(join(tmpdir(), 'certidao-test-'));
  try {
    await assert.rejects(baixarAnexo(pagina(resposta).page, entrada, { diretorioBase }), (e) => e.codigo === codigo && (codigo !== 'TIMEOUT' || e.recuperavel));
    assert.deepEqual(await readdir(diretorioBase), []);
  } finally { await rm(diretorioBase, { recursive: true, force: true }); }
});

test('fetch na página usa credenciais e interrompe corpo maior que o teto sem Content-Length', async () => {
  const { runInNewContext } = await import('node:vm');
  let opcoes;
  let cancelou = false;
  const resultado = await runInNewContext(`(${buscarPdf.toString()})({url: 'https://ridigital.org.br/teste', limite: 2, timeout: 100})`, {
    AbortController, setTimeout, clearTimeout, Uint8Array, btoa,
    fetch: async (_url, opts) => {
      opcoes = opts;
      return { status: 200, ok: true, url: 'https://ridigital.org.br/teste', headers: { get: () => null }, body: {
        getReader: () => ({ read: async () => ({ done: false, value: new Uint8Array([1, 2, 3]) }), cancel: async () => { cancelou = true; } }),
      } };
    },
  });
  assert.equal(opcoes.credentials, 'include');
  assert.equal(resultado.excesso, true);
  assert.equal(cancelou, true);
});

test('fetch na página serializa PDF e metadados e distingue aborto por timeout', async () => {
  const { runInNewContext } = await import('node:vm');
  const contexto = { AbortController, setTimeout, clearTimeout, Uint8Array, btoa };
  const resultado = await runInNewContext(`(${buscarPdf.toString()})({url: 'https://ridigital.org.br/teste', limite: 100, timeout: 100})`, {
    ...contexto,
    fetch: async () => new Response(pdf, { headers: { 'Content-Disposition': 'filename=teste.pdf', 'Content-Type': 'application/pdf' } }),
  });
  assert.equal(resultado.base64, pdf.toString('base64'));
  assert.equal(resultado.disposicao, 'filename=teste.pdf');
  const abortado = await runInNewContext(`(${buscarPdf.toString()})({url: 'https://ridigital.org.br/teste', limite: 100, timeout: 1})`, {
    ...contexto,
    fetch: (_url, { signal }) => new Promise((_resolve, reject) => signal.addEventListener('abort', () => reject(new Error('AbortError')))),
  });
  assert.equal(abortado.timeout, true);
});


test('octet-stream attachment com cabeçalho PDF é aceito', async () => {
  const diretorioBase = await mkdtemp(join(tmpdir(), 'certidao-test-'));
  try {
    const r = await baixarAnexo(pagina({ ...respostaPdf, tipo: 'application/octet-stream' }).page, entrada, { diretorioBase });
    assert.equal(r.estado, 'SUCESSO');
  } finally { await rm(diretorioBase, { recursive: true, force: true }); }
});


test('grade de anexos paginada não vira lista parcial nem baixa documento', async () => {
  const grade = detalhe.find((t) => t.id === 'Grid');
  grade.linhas.push({ celulas: [{ texto: '1 2', acoes: [{ atributos: { href: "javascript:__doPostBack('Grid','Page$2')" } }] }] });
  try {
    const { page, chamadas } = pagina();
    await assert.rejects(baixarAnexo(page, entrada), (e) => e.codigo === 'FORMA_INESPERADA' && /paginação/.test(e.message));
    assert.equal(chamadas.length, 0);
  } finally { grade.linhas.pop(); }
});
