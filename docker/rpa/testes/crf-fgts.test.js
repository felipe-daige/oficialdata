import assert from 'node:assert/strict';
import test from 'node:test';

import { fraseDaSituacao, interpretarSituacao, lerCertificado, lerEmpregador } from '../src/crf-fgts/consulta.js';

/**
 * Leitura da tela do CRF FGTS contra textos MEDIDOS em 2026-09-28 (innerText da página real).
 *
 * O que importa: `REGULAR` só com a frase positiva da CAIXA, `NAO_VERIFICADA` só sem PGFN, e
 * qualquer coisa fora disso vira `null` — tela quebrada nunca pode sair como regular.
 *
 *   docker exec oficialdata-rpa-crf-1 sh -c 'cd /app && node --test testes/crf-fgts.test.js'
 */

const REGULAR = 'Dúvidas mais Frequentes | Início | V - 2.3 Situação de Regularidade do Empregador '
  + 'A empresa abaixo identificada esta REGULAR no FGTS. Inscrição: 00.360.305/0001-04 Razão social: '
  + 'CAIXA ECONOMICA FEDERAL Resultado da consulta em 28/09/2026 00:22:05 Obtenha o Certificado de '
  + 'Regularidade do FGTS - CRF Consulte o Histórico do Empregador';

const SEM_EMPREGADOR = 'V - 2.3 Situação de Regularidade do Empregador Inscrição: 98.765.432/0001-98 '
  + 'Não foi possível verificar a regularidade junto à CAIXA. Solicitamos tentar mais tarde. Caso '
  + 'persista solicitamos comparecer a uma das Agências da CAIXA para obter esclarecimentos adicionais. '
  + 'O uso destas informações para os fins previstos em lei deve ser precedido de verificação';

const IMPRESSO = 'Certificado de Regularidade do FGTS - CRF Inscrição: 00.360.305/0001-04 Razão social: '
  + 'CAIXA ECONOMICA FEDERAL Endereço: Q SBS QUADRA 4 BLOCO A LOTES 3/4 S/N QUADRA4/ ASA SUL / BRASILIA / '
  + 'DF / 70092-900 A Caixa Econômica Federal, no uso da atribuição ... Validade: 04/09/2026 a '
  + '03/10/2026 Certificação Número: 2026090402220022635496 Informação obtida em 28/09/2026 00:23:18';

test('situação: frase positiva da CAIXA é REGULAR', () => {
  assert.equal(interpretarSituacao(REGULAR), 'REGULAR');
});

test('situação: "não foi possível verificar" sem PGFN é NAO_VERIFICADA', () => {
  assert.equal(interpretarSituacao(SEM_EMPREGADOR), 'NAO_VERIFICADA');
});

test('situação: a mesma frase COM PGFN não é "sem empregador"', () => {
  const comPgfn = `${SEM_EMPREGADOR} Situação IRREGULAR perante a Procuradoria-Geral da Fazenda Nacional`;
  assert.equal(interpretarSituacao(comPgfn), 'IRREGULAR');
});

test('situação: "IRREGULAR" não passa por REGULAR', () => {
  assert.equal(interpretarSituacao('A empresa abaixo identificada esta IRREGULAR no FGTS.'), 'IRREGULAR');
});

test('situação: tela desconhecida ou vazia é null, nunca regular', () => {
  assert.equal(interpretarSituacao('Consulta Regularidade do Empregador Inscrição: Consultar'), null);
  assert.equal(interpretarSituacao(''), null);
  assert.equal(interpretarSituacao(undefined), null);
});

test('frase: recorta o feedback entre o título e a inscrição', () => {
  assert.equal(fraseDaSituacao(REGULAR), 'A empresa abaixo identificada esta REGULAR no FGTS.');
});

test('frase: no "não foi possível" a inscrição vem ANTES e não entra na frase', () => {
  assert.equal(
    fraseDaSituacao(SEM_EMPREGADOR),
    'Não foi possível verificar a regularidade junto à CAIXA. Solicitamos tentar mais tarde. Caso '
      + 'persista solicitamos comparecer a uma das Agências da CAIXA para obter esclarecimentos adicionais.',
  );
});

test('frase: página sem o título de situação não inventa', () => {
  assert.equal(fraseDaSituacao('Consulta Regularidade do Empregador'), null);
});

test('empregador: inscrição e razão social da tela de situação', () => {
  assert.deepEqual(lerEmpregador(REGULAR), { inscricao: '00.360.305/0001-04', razao_social: 'CAIXA ECONOMICA FEDERAL' });
});

test('empregador: sem razão social quando a CAIXA não imprime', () => {
  assert.deepEqual(lerEmpregador(SEM_EMPREGADOR), { inscricao: '98.765.432/0001-98', razao_social: null });
});

test('certificado: número, validade e hora da versão impressa', () => {
  assert.deepEqual(lerCertificado(IMPRESSO), {
    numero: '2026090402220022635496',
    validade_inicio: '04/09/2026',
    validade_fim: '03/10/2026',
    obtido_em: '28/09/2026 00:23:18',
  });
});

test('certificado: a tela usa "Certificado Número", a impressão "Certificação Número"', () => {
  assert.equal(lerCertificado('Certificado Número: 123 Validade: 01/01/2026 a 30/01/2026').numero, '123');
});

test('certificado: sem número não inventa', () => {
  assert.equal(lerCertificado(REGULAR).numero, null);
});
