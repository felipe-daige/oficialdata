import assert from 'node:assert/strict';
import test from 'node:test';

import { alvoDoPortal, barradoPeloWaf } from '../src/portal-transparencia.js';

/**
 * Rotas do Portal da Transparência. Rodar:
 *   docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'
 *
 * Nenhum abre browser: o que se prova aqui é onde mora o risco — o confinamento por host (senão a
 * API do RPA vira navegador de uso geral com a nossa saída de rede) e a classificação do WAF.
 */
test('confinamento: só o Portal da Transparência, e só por https', () => {
  assert.equal(
    alvoDoPortal('https://portaldatransparencia.gov.br/sancoes/consulta/272075').host,
    'portaldatransparencia.gov.br',
  );
  // Subdomínio do próprio portal passa; qualquer outro host, não.
  assert.equal(alvoDoPortal('https://www.portaldatransparencia.gov.br/x').host, 'www.portaldatransparencia.gov.br');

  assert.throws(() => alvoDoPortal('https://exemplo.com/x'), /fora do Portal/);
  // 🔴 O sufixo tem de ser de DOMÍNIO, não de string: `portaldatransparencia.gov.br.mal.com` casaria
  // num `endsWith` ingênuo.
  assert.throws(() => alvoDoPortal('https://portaldatransparencia.gov.br.mal.com/x'), /fora do Portal/);
  assert.throws(() => alvoDoPortal('http://portaldatransparencia.gov.br/x'), /fora do Portal/);
  assert.throws(() => alvoDoPortal('file:///etc/passwd'), /fora do Portal/);
  assert.throws(() => alvoDoPortal(''), /url inválida/);
});

test('as três caras do AWS WAF são o mesmo bloqueio', () => {
  // `202` na navegação, `405` no fetch de dentro da página, e o título quando ele renderiza.
  assert.equal(barradoPeloWaf(202, ''), true);
  assert.equal(barradoPeloWaf(405, ''), true);
  assert.equal(barradoPeloWaf(200, 'Human Verification'), true);
  assert.equal(barradoPeloWaf(200, 'Vamos confirmar que você é humano'), true);

  // A página de verdade não é bloqueio — e um 404 do portal também não: aquilo é a origem
  // respondendo, e tratar como WAF gastaria um token novo por uma URL que não existe.
  assert.equal(barradoPeloWaf(200, 'Sanção Aplicada'), false);
  assert.equal(barradoPeloWaf(404, ''), false);
});
