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
