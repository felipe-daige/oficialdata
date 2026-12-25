import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const context = {};
vm.runInNewContext(readFileSync(new URL('../../public/js/estudio-titulos.js', import.meta.url), 'utf8'), context);
const { tituloEstudio } = context;

for (const [entrada, esperado] of [
    [' MARIA DA CONCEIÇÃO DE SÁ ', 'Maria da Conceição de Sá'],
    ['joão-pedro DOS santos e silva', 'João-Pedro dos Santos e Silva'],
    ["ANA D'ÁVILA E LUÍS D’ALMEIDA", "Ana D'Ávila e Luís D’Almeida"],
    ['de souza e filhos ltda', 'De Souza e Filhos LTDA'],
    ['comércio e SERVIÇOS s.a.', 'Comércio e Serviços S.A.'],
    ['M. A. DE ANDRADE S/A', 'M. A. de Andrade S/A'],
    ['OficialData e eSocial', 'OficialData e eSocial'],
    ['pessoa ou empresa', 'Pessoa ou Empresa'],
    ['tipo de documento', 'Tipo de Documento'],
    ['cpf ou cnpj da parte', 'CPF ou CNPJ da Parte'],
    ['CERTIDÃO DE INTEIRO TEOR (ONR)', 'Certidão de Inteiro Teor (ONR)'],
    ['OAB/MS 027481A · diário do TJMS', 'OAB/MS 027481A · Diário do TJMS'],
    ['MARIA DO CARMO × BANCO DO BRASIL S.A.', 'Maria do Carmo × Banco do Brasil S.A.'],
    ['Consulta #12 · cpf', 'Consulta #12 · CPF'],
    // SE e ME também são palavras: só ficam em maiúsculas quando vieram assim, fecham o texto ou vêm depois da barra.
    ['confira se a matrícula', 'Confira se a Matrícula'],
    ['se o imóvel tiver dívida', 'Se o Imóvel Tiver Dívida'],
    ['avise-me quando sair', 'Avise-me Quando Sair'],
    ['padaria do zé ME', 'Padaria do Zé ME'],
    ['aracaju/se', 'Aracaju/SE'],
    ['CONFIRA SE A MATRÍCULA', 'Confira se a Matrícula'],
    ['PADARIA DO ZÉ ME', 'Padaria do Zé ME'],
    [null, ''],
]) {
    test('Estúdio exibe ' + esperado, () => {
        assert.equal(tituloEstudio(entrada), esperado);
        assert.equal(tituloEstudio(esperado), esperado);
    });
}

test('Estúdio preserva os identificadores e os endereços, inclusive no meio de títulos', () => {
    for (const texto of [
        '012.345.678-90', '***.123.456-**', '12.ABC.345/01DE-35', '00ABC34501DE35',
        '1234567-89.2026.8.26.0001', 'ABC1D23', 'Dados 12.ABC.345/01DE-35',
        'Joao.SILVA@exemplo.test', 'https://exemplo.test/Api/verItem', 'prova ORIGINAL_v2.PDF',
    ]) assert.equal(tituloEstudio(texto), texto);
});
