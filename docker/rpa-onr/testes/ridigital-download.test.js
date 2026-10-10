import assert from 'node:assert/strict';
import test from 'node:test';
import { mkdtemp, readFile, readdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createHash } from 'node:crypto';
import { baixarAnexo as baixarReal, buscarPdf, nomeDoArquivo } from '../src/onr/ridigital/download.js';
const baixarAnexo = (page, entrada, opcoes = {}) => baixarReal(page, entrada, { ...opcoes, obterPdf: page.obterPdf });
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
    cookies: async () => [{ name: 'sessao', value: 'segredo' }],
    goto: async (u) => { url = u; return { ok: () => true }; },
    url: () => url,
    evaluate: async (fn, arg) => {
      if (fn.name === 'extrairTabelas') return structuredClone(url.includes('lstConsultaPedidos') ? detalhe : lista);
      if (fn.name === 'lerNumeroDoPedido') return numero;
      if (fn === buscarPdf) { chamadas.push(arg); return resposta; }
      throw new Error(`evaluate inesperado: ${fn.name}`);
    },
  }, { get(target, prop) { if (!(prop in target)) throw new Error(`page.${String(prop)} inesperado`); return target[prop]; } });
  page.obterPdf = async (arg) => { chamadas.push(arg); return resposta; };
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

const urlInicial = 'https://ridigital.org.br/Downloads/DownloadAnexosPedidos.aspx?c=RedigidoB2';
const urlAssinada = 'https://assinador-web.onr.org.br/api/documents/12345678-abcd-abcd-abcd-123456789abc/signed-file?token=segredo';
const argsFetch = { url: urlInicial, limite: 100, timeout: 100, cookie: 'sessao=segredo' };
test('redirect medido para assinador leva somente URL assinada, nunca cookies', async () => {
  const chamadas = [];
  const r = await buscarPdf(argsFetch, async (url, opcoes) => {
    chamadas.push({ url, opcoes });
    return chamadas.length === 1 ? new Response(null, { status: 302, headers: { location: urlAssinada } }) : new Response(pdf, { headers: { 'Content-Type': 'application/pdf' } });
  });
  assert.equal(chamadas[0].opcoes.headers.Cookie, 'sessao=segredo');
  assert.deepEqual(chamadas[1].opcoes.headers, {});
  assert.equal(chamadas[1].opcoes.redirect, 'manual');
  assert.equal(chamadas[0].opcoes.signal, chamadas[1].opcoes.signal);
  assert.equal(r.url, urlAssinada);
  assert.equal(r.base64, pdf.toString('base64'));
});
for (const destino of ['https://malicioso.example/pdf', 'http://assinador-web.onr.org.br/api/documents/12345678-abcd-abcd-abcd-123456789abc/signed-file', 'https://assinador-web.onr.org.br/outro', urlAssinada.replace('https://', 'https://usuario:senha@')]) {
  test('redirecionamento fora da allowlist não é solicitado: ' + destino.split('?')[0], async () => {
    let chamadas = 0;
    await assert.rejects(buscarPdf(argsFetch, async () => { chamadas++; return new Response(null, { status: 302, headers: { location: destino } }); }), (e) => e.codigo === 'FORMA_INESPERADA');
    assert.equal(chamadas, 1);
  });
}
test('assinador não pode redirecionar novamente', async () => {
  let chamadas = 0;
  await assert.rejects(buscarPdf(argsFetch, async () => { chamadas++; return new Response(null, { status: 302, headers: { location: urlAssinada } }); }), (e) => e.codigo === 'FORMA_INESPERADA');
  assert.equal(chamadas, 2);
});
test('redirect para login continua sessão expirada sem segunda chamada', async () => {
  await assert.rejects(buscarPdf(argsFetch, async () => new Response(null, { status: 302, headers: { location: '/Acesso.aspx' } })), (e) => e.codigo === 'SESSAO_EXPIRADA');
});
test('timeout compartilhado interrompe fetch e não divulga segredo', async () => {
  const r = await buscarPdf({ ...argsFetch, timeout: 1 }, (_url, { signal }) => new Promise((_resolve, reject) => signal.addEventListener('abort', () => reject(new Error('segredo')))));
  assert.equal(r.timeout, true);
  await assert.rejects(buscarPdf(argsFetch, async () => { throw new Error(urlAssinada); }), (e) => e.codigo === 'NAVEGADOR' && !e.message.includes('segredo'));
});
test('stream sem Content-Length para no teto', async () => {
  let cancelou = false;
  const r = await buscarPdf({ ...argsFetch, limite: 2 }, async () => ({ status: 200, ok: true, headers: new Headers(), body: { getReader: () => ({ read: async () => ({ value: new Uint8Array([1, 2, 3]), done: false }), cancel: async () => { cancelou = true; } }) } }));
  assert.equal(r.excesso, true);
  assert.equal(cancelou, true);
});
