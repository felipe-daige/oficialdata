import assert from 'node:assert/strict';
import { test } from 'node:test';

// Só a lógica pura: nenhum navegador, nenhum pedido na junta.
const { extrairPix, extrairValor, escolherAto } = await import('../ferramentas/jucees-pedido.mjs');

// Payload montado campo a campo (id + tamanho + valor), com espaço no nome do recebedor — como o real.
const campo = (id, v) => `${id}${String(v.length).padStart(2, '0')}${v}`;
const PIX = campo('00', '01') + campo('01', '12')
  + campo('26', campo('00', 'br.gov.bcb.pix') + campo('25', 'qrpix.exemplo.com.br/qr/v2/cobv/abc'))
  + campo('52', '0000') + campo('53', '986') + campo('54', '16.74') + campo('58', 'BR')
  + campo('59', 'SEFAZ ES DUA') + campo('60', 'VITORIA') + campo('62', campo('05', '***')) + '6304A1B2';

test('Pix: acha o copia-e-cola no meio do texto, até o CRC', () => {
  assert.equal(extrairPix(`Pague com o código: ${PIX} Valido ate 10/10`), PIX);
});

test('Pix: quebra de linha no meio do código não corta o payload', () => {
  assert.equal(extrairPix(`${PIX.slice(0, 40)}\n${PIX.slice(40)}`), PIX);
});

test('Pix: "6304" dentro de outro campo não corta o payload antes do CRC', () => {
  const comArmadilha = PIX.replace(campo('60', 'VITORIA'), campo('60', 'VIT6304ABCD'));
  assert.equal(extrairPix(`x ${comArmadilha} y`), comArmadilha);
});

test('Pix: sem código, null (não inventa)', () => {
  assert.equal(extrairPix('DUA gerado. Imprima o boleto.'), null);
});

test('valor: o maior R$ da tela é o total da guia', () => {
  assert.equal(extrairValor('Taxa R$ 16,74 · Total R$ 16,74'), 16.74);
  assert.equal(extrairValor('R$ 16,74 + R$ 1.016,00'), 1016);
  assert.equal(extrairValor('sem valor'), null);
});

const atos = [
  { arquivamento: '20261766392', data: '14/09/2026' },
  { arquivamento: '20261679511', data: '09/09/2026' },
];

test('ato: sem pedido, o mais recente (1º da lista)', () => {
  assert.equal(escolherAto(atos, null).arquivamento, '20261766392');
});

test('ato: o pedido, ou null se não existe (nunca outro no lugar)', () => {
  assert.equal(escolherAto(atos, '20261679511').arquivamento, '20261679511');
  assert.equal(escolherAto(atos, '999'), null);
  assert.equal(escolherAto([], null), null);
});
