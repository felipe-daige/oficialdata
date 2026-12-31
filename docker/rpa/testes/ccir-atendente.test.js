import assert from 'node:assert/strict';
import { test } from 'node:test';

const carregar = () => import('../ferramentas/ccir-atendente.mjs');

test('validarPedido: código de 13 dígitos, UF conhecida, município e titular; CNPJ exige natureza', async () => {
  const { validarPedido } = await carregar();
  const base = { id: 'a1b2c3d4-0000', codigo: '908.070.000.175-6', uf: 'ms', municipio: ' Sonora ', documento: '123.456.789-09' };
  assert.deepEqual(validarPedido(base), {
    id: 'a1b2c3d4-0000', codigo: '9080700001756', uf: 'MS', ufNome: 'Mato Grosso Do Sul', municipio: 'Sonora', documento: '12345678909', natureza: null,
  });
  assert.equal(validarPedido({ ...base, codigo: '123' }).erro, 'o código do imóvel no SNCR tem 13 dígitos');
  assert.equal(validarPedido({ ...base, uf: 'XX' }).erro, 'UF inválida');
  assert.equal(validarPedido({ ...base, municipio: '' }).erro, 'município da sede ausente');
  assert.equal(validarPedido({ ...base, documento: '11222333000181' }).erro, 'CNPJ exige a natureza jurídica do titular');
  assert.equal(validarPedido({ ...base, documento: '11222333000181', natureza: 'Sociedade Anônima Fechada' }).natureza, 'Sociedade Anônima Fechada');
  assert.equal(validarPedido({ ...base, id: '../x' }).erro, 'id inválido');
});

test('escolherOpcao casa sem acento nem caixa', async () => {
  const { escolherOpcao } = await carregar();
  const opcoes = [{ valor: '1', texto: 'ÁGUA BOA' }, { valor: '2', texto: 'Mato Grosso Do Sul' }, { valor: '3', texto: 'Sociedade Anônima Fechada' }];
  assert.equal(escolherOpcao(opcoes, 'agua boa').valor, '1');
  assert.equal(escolherOpcao(opcoes, 'Mato Grosso do Sul').valor, '2');
  assert.equal(escolherOpcao(opcoes, 'SOCIEDADE ANONIMA FECHADA').valor, '3');
  assert.equal(escolherOpcao(opcoes, 'Sociedade Anônima'), null);
  assert.equal(escolherOpcao(opcoes, ''), null);
});

test('lerTela: rótulo seguido do valor, na grafia da página opcoesCcir', async () => {
  const { lerTela } = await carregar();
  const folhas = ['Governança Territorial', 'Código Imovel Rural', '908.070.000.175-6', 'Denominação imóvel rural', 'Fazenda Exemplo',
    'Número do CCIR', '78114270267', 'Data do vencimento', '-', 'Valor total', 'R$212,20', 'Situação do Pagamento', 'Quitado', 'Situação do CCIR', 'CCIR Quitado', 'Baixar CCIR'];
  assert.deepEqual(lerTela(folhas), {
    codigo_imovel: '908.070.000.175-6', denominacao: 'Fazenda Exemplo', numero_ccir: '78114270267', data_vencimento: '-',
    valor_total: 'R$212,20', situacao_pagamento: 'Quitado', situacao_ccir: 'CCIR Quitado',
  });
});

test('classificarRecado: só a origem falando vira recusa; silêncio é erro (retry)', async () => {
  const { classificarRecado } = await carregar();
  assert.equal(classificarRecado('Dados informados divergentes com o cadastro. Procure o posto do INCRA mais próximo.'), 'dados_divergentes');
  assert.equal(classificarRecado('O CCIR não poderá ser emitido. Imóvel não está ativo.'), 'imovel_inativo');
  assert.equal(classificarRecado('Imóvel rural não encontrado.'), 'nao_encontrado');
  assert.equal(classificarRecado('Algo novo que a origem disse'), 'recusado');
  assert.equal(classificarRecado(''), 'erro');
});

test('classificarNo2Captcha: grade pede índices, canvas pede pontos', async () => {
  const { classificarNo2Captcha } = await carregar();
  const chamadas = [];
  const respostas = [{ taskId: 7 }, { status: 'ready', solution: { click: [1, 5, 12] } }];
  const buscar = async (url, op) => { chamadas.push([url, JSON.parse(op.body)]); return { json: async () => respostas.shift() }; };
  const r = await classificarNo2Captcha('k', { forma: 'grade', imagem: 'B64' }, 'barcos', null, { buscar, dormir: async () => {} });
  assert.deepEqual(r, [1, 5]);
  assert.equal(chamadas[0][1].task.type, 'GridTask');
  const resp2 = [{ taskId: 8 }, { status: 'ready', solution: { coordinates: [{ x: '10', y: 20 }] } }];
  const buscar2 = async (url, op) => ({ json: async () => resp2.shift(), op });
  assert.deepEqual(await classificarNo2Captcha('k', { forma: 'canvas', imagem: 'B64' }, 'ícone', 1, { buscar: buscar2, dormir: async () => {} }), [{ x: 10, y: 20 }]);
});
