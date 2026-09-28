import assert from 'node:assert/strict';
import test from 'node:test';

import { orgaosDisponiveis, ordemDasPaginas, regioesNoTexto, rejeitadoPeloWaf } from '../src/cjf/certidao.js';

/**
 * Helpers da Certidão Unificada do CJF contra o que foi MEDIDO em 2026-09-27.
 *
 * O que importa aqui é a lista de regiões: é ela que decide se o robô pede de novo só as que
 * faltaram. Errar para MAIS (achar região que não veio) entrega certidão parcial como completa;
 * errar para MENOS repede à toa numa origem que bloqueia o IP depois de poucas recusas.
 *
 *   docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test testes/cjf.test.js'
 */

// Recorte do texto real (pdftotext -layout) do pedido 4404996/2026 — cível, veio SÓ TRF1/3/5; o
// e-mail do CJF listou TRF2 e TRF4 como "não foi possível gerar".
const CIVEL_PARCIAL = `
 PODER JUDICIÁRIO
 JUSTIÇA FEDERAL
 CONSELHO DA JUSTIÇA FEDERAL
 TRIBUNAL REGIONAL FEDERAL DA 1ª REGIÃO
 CERTIDÃO JUDICIAL CÍVEL
 Nº 4404996/2026
 NÃO CONSTAM, até a presente data e hora, PROCESSOS de classes CÍVEIS em tramitação
 TRIBUNAL REGIONAL FEDERAL DA 3ª REGIÃO
 CERTIDÃO JUDICIAL CÍVEL
 TRIBUNAL REGIONAL FEDERAL DA 5ª REGIÃO
 CERTIDÃO JUDICIAL CÍVEL
`;

test('regiões: lê só as folhas presentes no PDF parcial', () => {
  assert.deepEqual(regioesNoTexto(CIVEL_PARCIAL), ['TRF-1', 'TRF-3', 'TRF-5']);
});

test('regiões: tolera extração sem acento e sem ordinal tipográfico', () => {
  assert.deepEqual(regioesNoTexto('TRIBUNAL REGIONAL FEDERAL DA 2a REGIAO\nTRIBUNAL REGIONAL FEDERAL DA 4 REGIAO'), ['TRF-2', 'TRF-4']);
});

test('regiões: texto vazio não inventa região', () => {
  assert.deepEqual(regioesNoTexto(''), []);
  assert.deepEqual(regioesNoTexto(null), []);
});

test('órgãos: só os UP e habilitados — o TRF-6 vem UNKNOWN e desabilitado', () => {
  const medido = [
    { sigla: 'TRF-1', status: 'UP', habilitado: true },
    { sigla: 'TRF-2', status: 'UP', habilitado: true },
    { sigla: 'TRF-3', status: 'DOWN', habilitado: true },
    { sigla: 'TRF-6', status: 'UNKNOWN', habilitado: false },
  ];
  assert.deepEqual(orgaosDisponiveis(medido), ['TRF-1', 'TRF-2']);
  assert.deepEqual(orgaosDisponiveis(null), []);
});

test('WAF: a recusa do F5 chega com 200 e HTML, e é reconhecida pelo corpo', () => {
  const recusa = "<html><head><title>Solicitação Rejeitada</title></head><body>A URL solicitada foi rejeitada.";
  assert.equal(rejeitadoPeloWaf(recusa), true);
  assert.equal(rejeitadoPeloWaf('{"id":"6ab9d1ad","dataHoraCriacao":"2026-09-27T23:32:10"}'), false);
});

test('ordem: PDF juntado na reconsulta sai TRF1 → TRF5, continuação acompanha a folha', () => {
  // Lote 782: o 1º pedido trouxe TRF1 e TRF5 (esta em 2 páginas), a reconsulta trouxe TRF3 no fim.
  const paginas = [
    'TRIBUNAL REGIONAL FEDERAL DA 1ª REGIÃO ...',
    'TRIBUNAL REGIONAL FEDERAL DA 5ª REGIÃO ...',
    '... bases de dados (continuação da folha do TRF5)',
    'TRIBUNAL REGIONAL FEDERAL DA 3ª REGIÃO ...',
  ];
  assert.deepEqual(ordemDasPaginas(paginas), [0, 3, 1, 2]);
});

test('ordem: já ordenado ou sem cabeçalho não mexe', () => {
  assert.deepEqual(ordemDasPaginas(['TRIBUNAL REGIONAL FEDERAL DA 1ª REGIÃO', 'TRIBUNAL REGIONAL FEDERAL DA 2ª REGIÃO']), [0, 1]);
  assert.deepEqual(ordemDasPaginas(['sem nada', 'nada também']), [0, 1]);
});
