import assert from 'node:assert/strict';
import test from 'node:test';

import { lerEmissao, tipoPessoa } from '../src/mpf/certidao.js';

/**
 * Leitura da resposta do `emitir` do MPF contra o que foi MEDIDO em 2026-09-28.
 *
 * O que importa: token recusado é recuperável (o próximo passa), documento recusado é DESFECHO da
 * origem (não se cobra e não se repete), e só selo de verdade vira sucesso.
 *
 *   docker exec oficialdata-rpa-cjf-1 sh -c 'cd /app && node --test testes/mpf.test.js'
 */

test('tipo de pessoa pelo tamanho do documento', () => {
  assert.equal(tipoPessoa('084.036.521-78'), 'F');
  assert.equal(tipoPessoa('33.000.167/0001-01'), 'J');
  assert.throws(() => tipoPessoa('123'), /CPF \(11\) ou CNPJ/);
});

test('sucesso devolve o selo (é o código do download)', () => {
  const r = lerEmissao(200, '{"total":null,"success":true,"messages":["Certidão gerada com sucesso, clique em download para baixá-la"],"error":null,"data":"fcfcba99c5e6b5ef7a664a9b3dbb6e5c"}');
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.selo, 'fcfcba99c5e6b5ef7a664a9b3dbb6e5c');
});

test('captcha recusado é recuperável', () => {
  assert.throws(
    () => lerEmissao(400, '{"success":false,"error":{"errorCode":400,"message":"Captcha incorreto! Por favor atualize a página e tente novamente!"},"data":null}'),
    (e) => e.codigo === 'CAPTCHA_RECUSADO' && e.recuperavel === true,
  );
});

test('documento recusado pela origem é desfecho, não falha', () => {
  const r = lerEmissao(400, '{"success":false,"error":{"errorCode":400,"message":"CNPJ inválido!"},"data":null}');
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.selo, null);
  assert.equal(r.documento_recusado, true);
});

test('sucesso sem selo válido NÃO vira sucesso', () => {
  assert.throws(() => lerEmissao(200, '{"success":true,"data":"<html>"}'), (e) => e.codigo === 'FORMA_INESPERADA');
});

test('5xx ou corpo não-JSON = origem fora', () => {
  assert.throws(() => lerEmissao(502, '<html>Bad gateway</html>'), (e) => e.codigo === 'FONTE_EM_MANUTENCAO');
});

test('DV errado volta "Parametros inválidos." — também é recusa do documento', () => {
  const r = lerEmissao(400, '{"success":false,"error":{"errorCode":400,"message":"Parametros inválidos."},"data":null}');
  assert.equal(r.documento_recusado, true);
});

test('documento com DV certo que a Receita não tem — recusa do documento', () => {
  const r = lerEmissao(400, '{"success":false,"error":{"errorCode":400,"message":"CPF/CNPJ inexistente/inválido"},"data":null}');
  assert.equal(r.documento_recusado, true);
});
