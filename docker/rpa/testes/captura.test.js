import assert from 'node:assert/strict';
import test from 'node:test';

import { caminhoSeguro, comBase, linhasDoCarimbo } from '../src/captura.js';

/**
 * Captura de tela de origem pública. Rodar:
 *   docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'
 *
 * Nenhum deles abre browser: o que se prova aqui é o contrato do arquivo, que é onde mora o risco.
 */
test('caminho recusa escapar do volume compartilhado', () => {
  assert.equal(caminhoSeguro('app/private/comprovantes/1/x.html'), '/dados/app/private/comprovantes/1/x.html');
  // Barra inicial é tolerada (o Laravel manda relativo, mas um dia pode mandar com barra).
  assert.equal(caminhoSeguro('/app/private/x.html'), '/dados/app/private/x.html');

  // 🔴 O container roda como www-data e enxerga o storage INTEIRO. Sem esta trava, um caminho com
  // `..` leria arquivo de outro usuário — ou o `.env`, se ele um dia entrar no volume.
  assert.throws(() => caminhoSeguro('../etc/passwd'), /volume compartilhado/);
  assert.throws(() => caminhoSeguro('app/../../etc/passwd'), /volume compartilhado/);
});

test('base href entra sem alterar os outros bytes da página', () => {
  // Byte 0xE1 é "á" em ISO-8859-1 — como o SIAM responde, sem declarar charset. Decodificar como
  // UTF-8 aqui quebraria todo acento antes de a página virar imagem.
  const original = Buffer.from('<html><head><title>a\xE1</title></head><body>x</body></html>', 'latin1');
  const comTag = comBase(original, 'https://www.siam.mg.gov.br/siam/processo/index.jsp');

  const texto = comTag.toString('latin1');
  assert.ok(texto.includes('<base href="https://www.siam.mg.gov.br/siam/processo/index.jsp">'));
  assert.ok(texto.includes('<title>a\xE1</title>'));
  // O acréscimo é EXATAMENTE a tag: nada mais foi reescrito no caminho.
  const tag = '<base href="https://www.siam.mg.gov.br/siam/processo/index.jsp">';
  assert.equal(comTag.length - original.length, tag.length);
});

test('página sem <head> ainda recebe a base', () => {
  const comTag = comBase(Buffer.from('<table>x</table>', 'latin1'), 'https://siam.test/p/x.jsp').toString('latin1');

  assert.ok(comTag.startsWith('<base href="https://siam.test/p/x.jsp">'));
});

test('carimbo leva endereço, hora, alvo e hash — e omite o que não veio', () => {
  const linhas = linhasDoCarimbo({
    url: 'https://www.siam.mg.gov.br/siam/processo/index.jsp',
    recebido_em: '25/08/2026 14:03',
    sha256: 'a'.repeat(64),
    documento: '33.041.260/0652-90',
    alvo: 'VALE S.A.',
  });

  assert.deepEqual(linhas.map(([r]) => r), ['Endereço', 'Recebido em', 'Consulta de', 'SHA-256 dos bytes']);
  // O alvo entra JUNTO do documento: a imagem recortada precisa dizer de quem é a tela, e uma
  // linha a menos na faixa é altura que sobra para o conteúdo da origem.
  assert.equal(linhas[2][1], '33.041.260/0652-90 — VALE S.A.');

  // 🔴 Campo vazio SOME em vez de imprimir rótulo pelado: "SHA-256 dos bytes: " numa peça de prova
  // sugere hash que não existe.
  const magra = linhasDoCarimbo({ url: 'https://x.test/a', documento: '' });
  assert.deepEqual(magra, [['Endereço', 'https://x.test/a']]);
  assert.deepEqual(linhasDoCarimbo({}), []);
});

test('documento sem nome do alvo não inventa travessão', () => {
  const linhas = linhasDoCarimbo({ documento: '33041260065290' });

  assert.deepEqual(linhas, [['Consulta de', '33041260065290']]);
});
