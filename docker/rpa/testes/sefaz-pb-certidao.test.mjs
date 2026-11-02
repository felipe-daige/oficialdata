import test from 'node:test';
import assert from 'node:assert/strict';
import { capturarPb } from '../src/sefaz-pb/certidao.mjs';
import { FORMULARIO_PB } from '../src/sefaz-pb/formulario.mjs';

function fixture({ desafio = false, mascara = true, marcadorFalha = false } = {}) {
  let cliques = 0, marcadores = 0, fechamentos = 0;
  const bytes = Buffer.from('%PDF-1.4\nPB fixture\n%%EOF');
  const campos = ['hidAcao', 'hidHistorico', 'hidLimpar', 'hidMostrarCamposCPF', 'edtNrDocumento',
    'g-recaptcha-response'].map(nome => ({ nome }));
  const frame = { waitForSelector: async () => {}, evaluate: async () => ({ url: FORMULARIO_PB,
    action: FORMULARIO_PB, method: 'post', target: '', visitante: true, recaptcha: true,
    callback: true, callbackSubmete: true, campos: [...campos,
      ...['1', '2', '3'].map(opcao => ({ nome: 'rdbTpDocumento', opcao }))] }),
  $eval: async (selector, _fn, doc) => {
    if (selector.includes('rdbTpDocumento')) return true;
    if (selector.includes('edtNrDocumento')) return mascara ? doc : 'OUTRO';
    assert.equal(marcadores, 1);cliques++;return undefined;
  } };
  const page = { goto: async () => {}, waitForFrame: async () => frame,
    bringToFront: async () => {}, frames: () => [{ url: () => FORMULARIO_PB, evaluate: async () => desafio }] };
  const opts = { timeout: 0, esperar: async () => {},
    marcarClique: async () => { if (marcadorFalha) throw Error('EEXIST');marcadores++; },
    marcarPost: async () => {},
    vigiar: async () => ({ estado: () => desafio ? { posts: 0 } : { posts: 1,
      resposta: { pdf: true, http: 200, bytes, sha256: 'hash-local' } },
    fechar: async () => { fechamentos++; } }) };
  return { page, opts, contagem: () => ({ cliques, marcadores, fechamentos }), bytes };
}

test('PB usa um clique após marker e devolve somente original da captura', async () => {
  const f = fixture();const r = await capturarPb(f.page, '63112970000107', f.opts);
  assert.deepEqual(r.bytes, f.bytes);assert.equal(r.posts_atf, 1);
  assert.deepEqual(f.contagem(), { cliques: 1, marcadores: 1, fechamentos: 1 });
});
test('captcha interativo para sem repetir e máscara ou marker divergente impedem clique', async () => {
  const f = fixture({ desafio: true });
  const r = await capturarPb(f.page, '44230464000160', f.opts);
  assert.equal(r.codigo, 'CAPTCHA_HUMANO_NECESSARIO');assert.equal(r.posts_atf, 0);
  assert.equal(f.contagem().cliques, 1);
  for (const opts of [{ mascara: false }, { marcadorFalha: true }]) {
    const x = fixture(opts);await assert.rejects(capturarPb(x.page, '63112970000107', x.opts));
    assert.equal(x.contagem().cliques, 0);assert.equal(x.contagem().fechamentos, 1);
  }
});
