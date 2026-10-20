import assert from 'node:assert/strict';
import { test } from 'node:test';

const { validarPedido, interpretar, deveSondar, sessaoAposFalhaDeConexao } = await import('../ferramentas/mte-atendente.mjs');

test('pedido: CNPJ vira tipo 0, CPF vira tipo 1; o resto e recusado antes da origem', () => {
  assert.deepEqual(validarPedido({ id: 'abcd-1234', documento: '02.558.157/0001-62' }), { id: 'abcd-1234', documento: '02558157000162', tipo: '0' });
  assert.deepEqual(validarPedido({ id: 'abcd-1234', documento: '084.036.521-78' }), { id: 'abcd-1234', documento: '08403652178', tipo: '1' });
  assert.ok(validarPedido({ id: 'abcd-1234', documento: '123' }).erro);
  assert.ok(validarPedido({ id: '../x', documento: '08403652178' }).erro);
});

test('fora de /Certidao/Emitir e sessao expirada, nunca veredito', () => {
  assert.equal(interpretar({ caminho: '/Entrar' }).status, 'sessao_expirada');
  assert.equal(interpretar({ caminho: '/login' , resposta: { status: 200, corpo: '{"docPdfBase64":"JVBERi0x"}' } }).status, 'sessao_expirada');
});

test('200 com PDF em base64 e sucesso', () => {
  const r = interpretar({ caminho: '/Certidao/Emitir', resposta: { status: 200, corpo: '{"docPdfBase64":"JVBERi0xLjQ","nrInscricao":"63112970000107"}' } });
  assert.equal(r.status, 'sucesso');
  assert.equal(r.pdfBase64, 'JVBERi0xLjQ');
});

test('200 sem PDF nao e sucesso (nunca inventar certidao)', () => {
  assert.equal(interpretar({ caminho: '/Certidao/Emitir', resposta: { status: 200, corpo: '{}' } }).status, 'erro');
});

test('4xx com recado da origem = documento recusado; 5xx = erro', () => {
  const r = interpretar({ caminho: '/Certidao/Emitir', resposta: { status: 400, corpo: '{"erro":"O número do CPF/CNPJ informado não é válido ou não foi encontrado."}' } });
  assert.equal(r.status, 'documento_recusado');
  assert.match(r.mensagem, /não é válido/);
  assert.equal(interpretar({ caminho: '/Certidao/Emitir', resposta: { status: 500, corpo: 'x' } }).status, 'erro');
  assert.equal(interpretar({ caminho: '/Certidao/Emitir', resposta: { status: 401, corpo: '' } }).status, 'sessao_expirada');
});

test('sem XHR: recado de validacao da tela = recusado; silencio = erro', () => {
  assert.equal(interpretar({ caminho: '/Certidao/Emitir', erroTela: 'O número do CPF/CNPJ informado não é válido ou não foi encontrado.' }).status, 'documento_recusado');
  assert.equal(interpretar({ caminho: '/Certidao/Emitir' }).status, 'erro');
});

test('sessao viva tambem e sondada periodicamente: sem isto ela expira ociosa (19/10, 14:42)', () => {
  const agora = 10_000_000;
  // Fora de VIVA: a cada 60 s, como antes.
  assert.equal(deveSondar({ sessao: 'EXPIRADA', agora, ultimaSonda: agora - 61_000, renovarMs: 600_000 }), true);
  assert.equal(deveSondar({ sessao: 'DESCONHECIDA', agora, ultimaSonda: agora - 30_000, renovarMs: 600_000 }), false);
  // VIVA: renova no intervalo de keep-alive, e não antes.
  assert.equal(deveSondar({ sessao: 'VIVA', agora, ultimaSonda: agora - 599_000, renovarMs: 600_000 }), false);
  assert.equal(deveSondar({ sessao: 'VIVA', agora, ultimaSonda: agora - 600_001, renovarMs: 600_000 }), true);
});

test('falha de conexao ao Chrome vira SEM_CONEXAO, nunca segue VIVA, e volta a tentar em 60 s', () => {
  // 19/10: com a conexão caída o status seguia VIVA e a próxima tentativa só saía em 600 s,
  // enquanto cada tentativa deixava um "Permitir" na tela do Chrome do e-CNPJ.
  assert.equal(sessaoAposFalhaDeConexao(), 'SEM_CONEXAO');
  assert.equal(deveSondar({ sessao: sessaoAposFalhaDeConexao(), agora: 61000, ultimaSonda: 0, renovarMs: 600000 }), true);
  assert.equal(deveSondar({ sessao: 'VIVA', agora: 61000, ultimaSonda: 0, renovarMs: 600000 }), false);
});
