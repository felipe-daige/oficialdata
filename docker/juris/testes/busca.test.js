import assert from 'node:assert/strict';
import { test } from 'node:test';

import { validarBusca } from '../src/busca.js';

test('corpo mínimo ganha os padrões: mérito ligado, limite 20', () => {
  assert.deepEqual(validarBusca({ texto: '  dano moral voo  ' }), {
    consulta: { texto: 'dano moral voo', tribunais: [], de: null, ate: null, julgouMerito: true, limite: 20 },
  });
});

test('filtros completos passam intactos', () => {
  const { consulta } = validarBusca({
    texto: 'x',
    filtros: { tribunais: ['stj', 'tjsp'], de: '2024-01-01', ate: '2024-12-31', julgou_merito: false },
    limite: 50,
  });
  assert.deepEqual(consulta, {
    texto: 'x', tribunais: ['stj', 'tjsp'], de: '2024-01-01', ate: '2024-12-31', julgouMerito: false, limite: 50,
  });
});

test('modo filtros: texto vazio é permitido', () => {
  assert.equal(validarBusca({ filtros: { tribunais: ['stj'] } }).consulta.texto, '');
});

test('entradas inválidas devolvem erro legível, nunca exceção', () => {
  const casos = [
    [null, /objeto/],
    [[], /objeto/],
    [{ texto: 42 }, /texto/],
    [{ texto: 'a'.repeat(20001) }, /20000/],
    [{ filtros: [] }, /filtros/],
    [{ filtros: { tribunais: ["stj'--"] } }, /tribunais/],
    [{ filtros: { de: '01/01/2024' } }, /AAAA-MM-DD/],
    [{ filtros: { de: '2024-12-31', ate: '2024-01-01' } }, /maior/],
    [{ filtros: { julgou_merito: 'sim' } }, /booleano/],
    [{ limite: 0 }, /1 a 50/],
    [{ limite: 51 }, /1 a 50/],
    [{ limite: 2.5 }, /1 a 50/],
  ];
  for (const [corpo, msg] of casos) {
    const r = validarBusca(corpo);
    assert.match(r.erro ?? '', msg, JSON.stringify(corpo)?.slice(0, 60));
  }
});
