import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const context = {};
vm.runInNewContext(readFileSync(new URL('../../public/js/estudio-identidade.js', import.meta.url), 'utf8'), context);
const { tipo, avatar, icone } = context.identidadeEstudio;

test('fichas com e sem nome usam a mesma silhueta ou prédio em qualquer tamanho', () => {
    for (const [id, indicacoes] of [
        ['PF', ['PF', 'pessoa', 'cpf', 'OAB']],
        ['PJ', ['PJ', 'empresa', 'cnpj']],
    ]) {
        for (const indicacao of indicacoes) {
            assert.equal(icone(indicacao), icone(id));
            for (const tamanho of ['avatar', 'vAvatar', 'person', 'ico']) {
                const html = avatar(indicacao, tamanho);
                assert.ok(html.includes('class="' + tamanho + ' odAvatar"'));
                assert.ok(html.includes('data-avatar="' + id + '" aria-hidden="true"'));
                assert.ok(html.includes(icone(id)));
                assert.equal(html.replace(/<[^>]*>/g, ''), '');
            }
        }
    }
    assert.notEqual(icone('PF').match(/path d="([^"]+)"/)[1], icone('PJ').match(/path d="([^"]+)"/)[1]);
});

test('o documento completo da ficha prevalece sobre o tipo do nó e nunca aparece no avatar', () => {
    for (const [documento, id] of [
        ['00000023648', 'PF'], ['000.000.236-48', 'PF'],
        ['04252011000110', 'PJ'], ['04.252.011/0001-10', 'PJ'],
        ['12.abc.345/01de-35', 'PJ'], ['12345678ABC135', 'PJ'],
    ]) {
        const resultado = tipo(id === 'PJ' ? 'PF' : 'PJ', documento);
        assert.equal(resultado, id);
        assert.ok(!avatar(resultado).includes(documento));
    }
});

test('o nome, o sufixo, o grupo ou o número de um processo não identificam PF ou PJ', () => {
    for (const valor of ['Nome', 'LTDA', 'users', 'grupo', '***.123.456-**', '236-48', '0001-76',
        '1234567-89.2026.8.26.0001', 'constructor', '<img src=x>', null, undefined]) {
        assert.equal(tipo(valor, valor), '');
        assert.equal(avatar(valor), '');
        assert.equal(icone(valor), '');
    }
    assert.equal(tipo('CNPJ', '0001-76'), 'PJ');
    assert.equal(avatar('PF', '" onclick="injetado'), avatar('PF'));
});

test('pessoa usa o primeiro e o último nome, empresa as duas primeiras palavras', () => {
    const { iniciais, letras } = context.identidadeEstudio;
    assert.equal(iniciais('Marina de Souza Lima'), 'ML');
    assert.equal(iniciais('José dos Santos e Silva'), 'JS');
    assert.equal(iniciais('Marina'), 'M');
    assert.equal(iniciais('Horizonte Sul Participações LTDA', 'PJ'), 'HS');
    assert.equal(iniciais('', 'PF'), '');
    assert.equal(iniciais(null), '');
    assert.equal(letras('Ana Dias', 'PF', 'mini'), '<span class="odAvatar mini" data-avatar="PF" aria-hidden="true">AD</span>');
    assert.ok(letras('', 'PJ').includes(icone('PJ')));
    assert.ok(!letras('<b>"x"</b>').includes('<b>'));
});

test('a data de lista diz Hoje e Ontem, e a de documento é inteira', () => {
    const { dia, quando } = context.dataEstudio;
    vm.runInContext('Date.now = () => Date.parse("2026-12-26T18:00:00-03:00")', context);
    assert.equal(quando('2026-12-26T14:30:00-03:00'), 'Hoje às 14:30');
    assert.equal(quando('2026-12-26T01:30:00Z'), 'Ontem às 22:30');
    assert.equal(quando('2026-11-03T09:05:00-03:00'), '03/11 às 09:05');
    assert.equal(quando('2026-11-03T09:05:00-03:00', true), '03/11');
    assert.equal(quando('2025-11-03T09:05:00-03:00'), '03/11/2025');
    assert.equal(quando('2025-11-03T09:05:00-03:00', true), '11/2025');
    assert.equal(quando('2026-11-03'), '03/11');
    assert.equal(dia('2026-12-26'), '26/12/2026');
    assert.equal(quando(''), '');
    assert.equal(quando('sem data'), '');
});

test('o nome e o CPF têm desenhos diferentes na mesma gaveta', () => {
    const { icone: categoria } = context.categoriasEstudio;
    assert.notEqual(categoria('nome'), categoria('cpf'));
    assert.equal(categoria('cpf'), categoria('identidade'));
});
