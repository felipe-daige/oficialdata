import assert from 'node:assert/strict';
import { test } from 'node:test';

const {
  normalizarCib, formatarCib, normalizarInscricao, validarPedido, escolherMunicipio, escolherInscricao,
  interpretarImovel, freioConsultas,
} = await import('../ferramentas/cib-atendente.mjs');

test('CIB com hífen, minúscula e espaço normaliza', () => {
  assert.equal(normalizarCib(' vq9gcfq-1 '), 'VQ9GCFQ1');
  assert.equal(normalizarCib('VQ9GCFQ'), null);
  assert.equal(normalizarCib('VQ9GCFQ12'), null);
  assert.equal(formatarCib('VQ9GCFQ1'), 'VQ9GCFQ-1');
});

test('cidade homônima: escolhe pela UF', () => {
  const lista = [
    { codigoIbge: 5203500, nome: 'Bom Jesus de Goiás', siglaUf: 'GO' },
    { codigoIbge: 2201903, nome: 'Bom Jesus', siglaUf: 'PI' },
    { codigoIbge: 4302352, nome: 'Bom Jesus', siglaUf: 'RS' },
  ];
  assert.equal(escolherMunicipio(lista, 'bom jesus', 'RS').codigoIbge, 4302352);
  assert.equal(escolherMunicipio(lista, 'Bom Jesus', 'SP'), null);
  assert.equal(escolherMunicipio(lista, 'Bom Jesus', 'go'), null, 'nome diferente na mesma UF não casa');
  assert.equal(escolherMunicipio([{ codigoIbge: 5003702, nome: 'Dourados', siglaUf: 'MS' }], 'DOURADOS', 'ms').codigoIbge, 5003702);
  assert.equal(escolherMunicipio([{ codigoIbge: 3550308, nome: 'São Paulo', siglaUf: 'SP' }], 'sao  paulo', 'SP').codigoIbge, 3550308);
});

test('inscrição casa só igual, nunca por prefixo', () => {
  const lista = [{ codigoIbge: 5003702, inscricao: '1000', cib: 'EPHDJ1JP' }, { codigoIbge: 5003702, inscricao: '10001', cib: 'XXXXXXX1' }];
  assert.equal(escolherInscricao(lista, '1000').cib, 'EPHDJ1JP');
  assert.equal(escolherInscricao(lista, '100'), null);
  assert.equal(escolherInscricao([{ codigoIbge: 3304557, inscricao: '17212853', cib: 'VQ9GCFQ1' }], '1721285-3').cib, 'VQ9GCFQ1');
  assert.equal(normalizarInscricao(' 01.234.567-8 '), '012345678');
});

test('pedido sem CIB e sem cidade é recusado', () => {
  assert.ok(validarPedido({ id: 'a1b2c3d4e5' }).erro);
  assert.ok(validarPedido({ id: 'curto', cib: 'VQ9GCFQ1' }).erro);
  assert.deepEqual(validarPedido({ id: 'a1b2c3d4e5', cib: 'vq9gcfq-1', municipio: 'Rio' }), { id: 'a1b2c3d4e5', cib: 'VQ9GCFQ1' });
  assert.deepEqual(validarPedido({ id: 'a1b2c3d4e5', municipio: ' Dourados ', uf: 'ms', inscricao: '1000' }),
    { id: 'a1b2c3d4e5', municipio: 'Dourados', uf: 'MS', inscricao: '1000' });
  assert.ok(validarPedido({ id: 'a1b2c3d4e5', municipio: 'Dourados', uf: 'MSX', inscricao: '1000' }).erro);
  assert.ok(validarPedido({ id: 'a1b2c3d4e5', municipio: 'Dourados', uf: 'MS', inscricao: '-' }).erro);
});

test('interpretarImovel guarda só as chaves do contrato', () => {
  const rio = {
    sinter2: true, cib: 'VQ9GCFQ1', ibge: 3304557, inscricaoImobiliaria: '17212853', situacaoCadastral: 'Ativa',
    areaTerreno: 0.0, areaConstruida: 100.0, areaPrivativa: 100.0, areaComum: null, fracaoIdeal: null, tipoImovel: 'Predial',
    tipologiaArquitetonica: 'Apartamento', anoConstrucao: 1985, bice: null, tipoLogradouro: 'Rua', nomeLogradouro: 'CONDE DE BONFIM',
    numeroImovel: '1349', complementoImovel: null, complementoEndereco: 'APT 603 BLC 2', bairro: 'TIJUCA', municipio: 'Rio de Janeiro',
    uf: 'RJ', cep: '20530001', codigoCartograficoLote: null, areaLote: null, idLote: null, dadosRestritos: null,
  };
  const r = interpretarImovel(rio);
  assert.equal(r.situacao, 'Ativa');
  assert.equal(r.imovel.inscricaoImobiliaria, '17212853');
  assert.equal(r.imovel.areaTerreno, 0);
  assert.equal('sinter2' in r.imovel, false);
  assert.equal('dadosRestritos' in r.imovel, false);
  assert.equal(interpretarImovel(null), null);
  assert.equal(interpretarImovel({ sinter2: true }), null, 'sem CIB não é cadastro');
});

test('freio por hora', () => {
  const agora = Date.now();
  assert.equal(freioConsultas(Array(120).fill(agora - 1000), agora), false);
  assert.equal(freioConsultas(Array(119).fill(agora - 1000), agora), true);
  assert.equal(freioConsultas(Array(120).fill(agora - 3_700_000), agora), true);
  assert.equal(freioConsultas(Array(5).fill(agora - 1000), agora, { porHora: 5 }), false);
});
