import test from 'node:test';
import assert from 'node:assert/strict';
import { selecionarCidadeVm } from '../src/onr/ridigital/vm-clique.js';

test('Barra do Garças duplicada pelo portal mantém o mesmo município, sem falsa ambiguidade', () => {
  const opcoes = [
    { value: '2930', textContent: 'BARRA DO GARÇAS' },
    { value: '2929', textContent: 'BARRA DO BUGRES' },
    { value: '2930', textContent: 'BARRA DO GARÇAS' },
  ];
  assert.equal(selecionarCidadeVm(opcoes, 'Barra do Garças'), '2930');
  assert.equal(selecionarCidadeVm(opcoes, '  barra do  garcas '), '2930');
});

test('municípios homônimos com códigos distintos continuam ambíguos', () => {
  assert.equal(selecionarCidadeVm([
    { value: '2930', textContent: 'BARRA DO GARÇAS' },
    { value: '9999', textContent: 'Barra do Garças' },
  ], 'Barra do Garças'), null);
});

test('ausência, opção vazia e sentinela não escolhem outro município', () => {
  assert.equal(selecionarCidadeVm([
    { value: '', textContent: 'BARRA DO GARÇAS' },
    { value: '0', textContent: 'BARRA DO GARÇAS' },
    { value: '2929', textContent: 'BARRA DO BUGRES' },
  ], 'Barra do Garças'), null);
});

// Lote #1176 (25/11/2026): capital paulista listada como "SÃO PAULO - CAPITAL".
test('capital com sufixo é escolhida quando não há o nome exato; nome exato tem prioridade', () => {
  const sp = [
    { value: '0', textContent: 'Selecione' },
    { value: '5270', textContent: 'SÃO PAULO - CAPITAL' },
    { value: '5271', textContent: 'SÃO PEDRO' },
  ];
  assert.equal(selecionarCidadeVm(sp, 'São Paulo'), '5270');
  assert.equal(selecionarCidadeVm(sp, 'SÃO PAULO - CAPITAL'), '5270');
  assert.equal(selecionarCidadeVm([...sp, { value: '9000', textContent: 'SÃO PAULO' }], 'São Paulo'), '9000');
  assert.equal(selecionarCidadeVm(sp, 'São Paulo do Potengi'), null);
});
