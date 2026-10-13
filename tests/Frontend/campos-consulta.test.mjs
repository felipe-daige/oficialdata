import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const context = { window: {} };
vm.runInNewContext(fs.readFileSync('public/js/campos-consulta.js', 'utf8'), context);
const campos = context.window.CamposConsulta;

test('máscaras preservam o formato contratado e aceitam colagem', () => {
    for (const [chave, entrada, esperado] of [
        ['nome_mae', "Maria D'Ávila 123", "Maria D'Ávila "],
        ['uf_rg', 'sp', 'SP'],
        ['titulo_eleitoral', '1234 5678 9012', '123456789012'],
        ['rg', '12.345.678', '12.345.678'],
        ['orgao_expedidor', 'ssp/sp', 'SSP/SP'],
        ['email', ' nome+consulta@dominio.com ', 'nome+consulta@dominio.com'],
        ['telefone', '(11) 99999-1234', '11999991234'],
        ['sql', '12345678901', '123.456.7890-1'],
        ['cno', '123456789012', '12.345.67890/12'],
        ['placa', 'abc-1d23', 'ABC1D23'],
    ]) {
        assert.equal(campos.mascaraDe(chave)(entrada), esperado, chave);
        assert.equal(campos.mascaraDe(chave)(esperado), esperado, chave + ' idempotente');
    }
});

test('datas civis rejeitam dias impossíveis e respeitam ano bissexto', () => {
    assert.equal(campos.dataCivilValida('2024-02-29'), true);
    assert.equal(campos.dataCivilValida('2025-02-29'), false);
    assert.equal(campos.dataCivilValida('2025-04-31'), false);
    assert.equal(campos.dataCivilValida('1899-12-31'), false);
});

test('entradas de alvos formatam documentos, telefone, placa e matrícula', () => {
    for (const [chave, valor, esperado] of [
        ['documento', '12345678909', '123.456.789-09'],
        ['documento', '12345678000190', '12.345.678/0001-90'],
        ['documento', '1234', '123.4'],
        ['documento', 'Empresa 123 Ltda.', 'Empresa 123 Ltda.'],
        ['telefone', '11999991234', '(11) 99999-1234'],
        ['telefone', '1133331234', '(11) 3333-1234'],
        ['telefone', '+55 (11) 99999-1234', '+55 (11) 99999-1234'],
        ['telefone', '5511999991234', '+55 (11) 99999-1234'],
        ['telefone', '55999991234', '(55) 99999-1234'],
        ['placa', 'abc-1d23', 'ABC1D23'],
        ['placa', 'abc-1234', 'ABC1234'],
        ['imovel_matricula', 'ab 12.345/6!', 'AB12.345/6'],
    ]) {
        assert.equal(campos.mascaraEntrada(chave, valor), esperado);
        assert.equal(campos.mascaraEntrada(chave, esperado), esperado);
    }
});

test('máscara preserva cursor ao editar no meio do telefone', () => {
    const input = { value: '(11) 999991234', selectionStart: 7,
        setSelectionRange(inicio, fim) { this.cursor = [inicio, fim]; } };
    campos.aplicarMascaraEntrada(input, 'telefone');
    assert.equal(input.value, '(11) 99999-1234');
    assert.deepEqual(input.cursor, [7, 7]);
});
