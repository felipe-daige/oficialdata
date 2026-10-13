import { test } from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import { readFileSync } from 'node:fs';

const codigo = readFileSync(new URL('../../public/js/calculo-assistente.js', import.meta.url), 'utf8');
const contexto = { window: {}, document: { readyState: 'loading', addEventListener() {} } };
vm.runInNewContext(codigo.replace('    function csrf()', '    window.vencimentoMensal = vencimentoMensal;\n    function csrf()'), contexto);
const gerar = contexto.window.vencimentoMensal;

test('sugestões mensais mantêm o dia original depois de fevereiro e cruzam o ano', () => {
    assert.deepEqual([0, 1, 2].map(i => gerar('2027-01-31', i)), ['2027-01-31', '2027-02-28', '2027-03-31']);
    assert.equal(gerar('2028-01-31', 1), '2028-02-29');
    assert.equal(gerar('2026-10-15', 4), '2027-02-15');
});

test('sem primeiro vencimento não inventa uma data', () => {
    assert.equal(gerar('', 0), '');
    assert.equal(gerar(null, 0), '');
});
