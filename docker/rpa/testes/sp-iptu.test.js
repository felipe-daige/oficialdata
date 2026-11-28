import assert from 'node:assert/strict';
import test from 'node:test';

import { classificarDialogo, prazoVencido, resumoTela, sqlDigitos } from '../src/sp-iptu/leitura.js';

/**
 * Certidão de IPTU de SP (certidão anônima do DUC), contra o que foi MEDIDO em 27/11/2026.
 *
 * O campo do SQL aceita os 11 dígitos e aplica a máscara sozinho; o captcha errado do formulário
 * volta como diálogo "Código da imagem inválido." e é recuperável (imagem nova na mesma aba).
 *
 *   docker exec oficialdata-rpa-1 sh -c 'cd /tmp/sp-iptu-teste && node --test testes/sp-iptu.test.js'
 */

test('SQL com pontuação vira os 11 dígitos do campo', () => {
  assert.equal(sqlDigitos('001.071.0393-1'), '00107103931');
  assert.equal(sqlDigitos('00107103931'), '00107103931');
});

test('SQL de outro tamanho é recusado antes de abrir o navegador', () => {
  assert.throws(() => sqlDigitos('123'), (e) => e.codigo === 'FORMA_INESPERADA');
  assert.throws(() => sqlDigitos(''), (e) => e.codigo === 'FORMA_INESPERADA');
});

test('diálogo do captcha do formulário é reconhecido', () => {
  assert.equal(classificarDialogo('Código da imagem inválido.'), 'CAPTCHA_FORM');
  assert.equal(classificarDialogo('Codigo da imagem invalido'), 'CAPTCHA_FORM');
});

test('outro diálogo segue para o Laravel decidir', () => {
  assert.equal(classificarDialogo('SQL inexistente'), 'OUTRO');
  assert.equal(classificarDialogo(''), 'OUTRO');
});

test('pedido que esperou na fila além do prazo do Laravel não abre navegador', () => {
  assert.equal(prazoVencido(1000, 2000), true);
  assert.equal(prazoVencido(3000, 2000), false);
  assert.equal(prazoVencido(undefined, 2000), false);
  assert.equal(prazoVencido('abc', 2000), false);
});

test('trecho da tela que vai no erro: espaços colapsados e tamanho limitado', () => {
  assert.equal(resumoTela('  SQL\n\n  inexistente  '), 'SQL inexistente');
  assert.equal(resumoTela('x'.repeat(500)).length, 300);
  assert.equal(resumoTela(null), '');
});
