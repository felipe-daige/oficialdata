import assert from 'node:assert/strict';
import test from 'node:test';
import { createHash } from 'node:crypto';
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { enviarAnexos, validarAnexos } from '../src/onr/ridigital/anexos-onr.js';

const PDF = Buffer.from('%PDF-1.4\nteste\n%%EOF\n');
const JPG = Buffer.from([0xff, 0xd8, 0xff, 0xe0, 1, 2, 3]);
const sha = (b) => createHash('sha256').update(b).digest('hex');
const UUID = '0b6f2c1e-4c3a-4f7e-9a2b-1c2d3e4f5a6b';
const arquivo = (ext = 'pdf', conta = 1) => `anexos-onr/${conta}/${UUID}.${ext}`;

test('anexos: só as dez caixas da tela, caminho da nossa pasta e hash; nenhum é inválido', () => {
  const ok = validarAnexos({ requerimento: { arquivo: arquivo(), sha256: sha(PDF) }, planta: { arquivo: arquivo('jpg'), sha256: sha(JPG) } });
  assert.deepEqual(Object.keys(ok), ['requerimento', 'planta']);
  assert.equal(validarAnexos({}), null);
  assert.equal(validarAnexos('x'), null);
  assert.equal(validarAnexos({ outro: { arquivo: arquivo(), sha256: sha(PDF) } }), null);
  assert.equal(validarAnexos({ requerimento: { arquivo: '../segredo.pdf', sha256: sha(PDF) } }), null);
  assert.equal(validarAnexos({ requerimento: { arquivo: `anexos-onr/1/../../x/${UUID}.pdf`, sha256: sha(PDF) } }), null);
  assert.equal(validarAnexos({ requerimento: { arquivo: arquivo('exe'), sha256: sha(PDF) } }), null);
  assert.equal(validarAnexos({ requerimento: { arquivo: arquivo(), sha256: 'abc' } }), null);
});

const pasta = async (arquivos) => {
  const base = await mkdtemp(join(tmpdir(), 'anexos-'));
  for (const [rel, bytes] of Object.entries(arquivos)) {
    await mkdir(join(base, rel, '..'), { recursive: true });
    await writeFile(join(base, rel), bytes);
  }
  return base;
};

test('envia cada anexo ao ONR com a sessão e devolve o id no campo da tela', async () => {
  const base = await pasta({ [arquivo()]: PDF, [arquivo('jpg', 2)]: JPG });
  try {
    const chamadas = [];
    const ids = await enviarAnexos({ requerimento: { arquivo: arquivo(), sha256: sha(PDF) }, planta: { arquivo: arquivo('jpg', 2), sha256: sha(JPG) } },
      { cookie: 'ASP.NET_SessionId=abc', userAgent: 'UA', diretorioBase: base, fetchImpl: async (url, opcoes) => {
        chamadas.push({ url, opcoes });
        return new Response(chamadas.length === 1 ? '115440261' : '115440262', { status: 200 });
      } });
    assert.deepEqual(ids, { 'PorFinsDeUsucapiao:idRequerimento': '115440261', 'PorFinsDeUsucapiao:idPlanta': '115440262' });
    assert.equal(chamadas[0].url, 'https://ridigital.org.br/FlashUpload/Uploadify.aspx');
    assert.equal(chamadas[0].opcoes.method, 'POST');
    assert.equal(chamadas[0].opcoes.redirect, 'manual');
    assert.equal(chamadas[0].opcoes.headers.Cookie, 'ASP.NET_SessionId=abc');
    const arquivoEnviado = chamadas[0].opcoes.body.get('Filedata');
    assert.equal(arquivoEnviado.type, 'application/pdf');
    assert.deepEqual(Buffer.from(await arquivoEnviado.arrayBuffer()), PDF);
    assert.equal(chamadas[1].opcoes.body.get('Filedata').type, 'image/jpeg');
  } finally { await rm(base, { recursive: true, force: true }); }
});

test('arquivo trocado, ausente ou que não é PDF/JPG para antes de enviar', async () => {
  const base = await pasta({ [arquivo()]: PDF, [arquivo('jpg')]: Buffer.from('<html>') });
  try {
    let enviou = 0;
    const fetchImpl = async () => { enviou += 1; return new Response('1', { status: 200 }); };
    const op = { cookie: 'c', diretorioBase: base, fetchImpl };
    await assert.rejects(enviarAnexos({ requerimento: { arquivo: arquivo(), sha256: sha(JPG) } }, op), { codigo: 'FORMA_INESPERADA' });
    await assert.rejects(enviarAnexos({ requerimento: { arquivo: arquivo('pdf', 9), sha256: sha(PDF) } }, op), { codigo: 'FORMA_INESPERADA' });
    await assert.rejects(enviarAnexos({ requerimento: { arquivo: arquivo('jpg'), sha256: sha(Buffer.from('<html>')) } }, op), { codigo: 'FORMA_INESPERADA' });
    assert.equal(enviou, 0);
  } finally { await rm(base, { recursive: true, force: true }); }
});

test('recusa do ONR e ida ao login viram falha, nunca um id inventado', async () => {
  const base = await pasta({ [arquivo()]: PDF });
  try {
    const anexos = { requerimento: { arquivo: arquivo(), sha256: sha(PDF) } };
    await assert.rejects(enviarAnexos(anexos, { cookie: 'c', diretorioBase: base, fetchImpl: async () => new Response('erro=Arquivo inválido', { status: 200 }) }),
      { codigo: 'FORMA_INESPERADA' });
    await assert.rejects(enviarAnexos(anexos, { cookie: 'c', diretorioBase: base,
      fetchImpl: async () => new Response(null, { status: 302, headers: { location: '/Acesso.aspx' } }) }), { codigo: 'SESSAO_EXPIRADA' });
    await assert.rejects(enviarAnexos(anexos, { cookie: 'c', diretorioBase: base, fetchImpl: async () => new Response('x', { status: 500 }) }),
      (e) => e.codigo === 'FORMA_INESPERADA' && e.recuperavel === true);
  } finally { await rm(base, { recursive: true, force: true }); }
});
