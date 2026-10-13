import { test } from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import { readFileSync } from 'node:fs';

const codigo = readFileSync(new URL('../../public/js/calculo-assistente.js', import.meta.url), 'utf8');
const contexto = { window: {}, document: { readyState: 'loading', addEventListener() {} } };
// Expõe somente no sandbox a conversão usada pelos eventos input/change do assistente.
vm.runInNewContext(codigo.replace('    function num(v)', '    window.converterMoeda = centsDoTexto;\n    function num(v)'), contexto);
const converter = contexto.window.converterMoeda;
const formato = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

for (const [entrada, centavos] of [
    ['1', 100], ['10', 1000], ['100', 10000], ['1000', 100000], ['10000', 1000000],
    ['10000,50', 1000050], ['10000,5', 1000050], ['10000,', 1000000],
    ['1000.50', 100050], ['1000.5', 100050], ['1000.', 100000], ['0.01', 1],
    ['10.000', 1000000], ['10.000,00', 1000000], ['R$ 10.000,50', 1000050],
    ['0,01', 1], ['', 0], ['0', 0],
]) {
    test(`entrada ${JSON.stringify(entrada)} é interpretada em reais`, () => {
        assert.equal(converter(entrada), centavos);
        assert.equal(converter(formato.format(centavos / 100)), centavos, 'formatar e reler não muda o valor');
    });
}

test('apagar ou substituir um valor formatado não reaproveita centavos anteriores', () => {
    assert.equal(converter('10.000,00'), 1000000);
    assert.equal(converter(''), 0);
    assert.equal(converter('250'), 25000);
    assert.equal(converter('250,75'), 25075);
});

test('texto inválido não vira outro valor silenciosamente', () => {
    for (const entrada of ['-100', 'abc100', '10,000,00', '1,234', '9007199254740992']) {
        assert.equal(converter(entrada), 0);
    }
});

test('formatar ao sair do campo preserva texto inválido, zero e exclusão', () => {
    const sandbox = { window: {}, document: { readyState: 'loading', addEventListener() {} } };
    vm.runInNewContext(codigo.replace('    function num(v)', '    window.formatarCampo = formatarCampoMoeda;\n    function num(v)'), sandbox);
    for (const entrada of ['abc100', '10,000,00', '0', '', '9007199254740992']) {
        const campo = { value: entrada };
        sandbox.window.formatarCampo(campo, converter(entrada));
        assert.equal(campo.value, entrada);
    }
    const campo = { value: '1000.50' };
    sandbox.window.formatarCampo(campo, converter(campo.value));
    assert.equal(campo.value, '1.000,50');
});
