import assert from 'node:assert/strict';
import test from 'node:test';

import { PARES, ROTULO_TIPO, camposDoPortal, identidadeTipo, validarAlvoTipo } from '../src/onr/ridigital/certidao-tipos.js';

const base = { uf: 'ms', municipio: 'Dourados', cartorio: '1', finalidade: '2', chave_idempotencia: '00000000-0000-4000-8000-000000000001' };
const alvo = (tipo, pedido_por, campos, mais = {}) => ({ ...base, tipo, pedido_por, campos, ...mais });

test('par fora do catálogo é recusado', () => {
  assert.equal(validarAlvoTipo(alvo('3', '4', { matricula: '19097' })), null); // inteiro teor tem robô próprio
  assert.equal(validarAlvoTipo(alvo('18', '4', { matricula: '19097' })), null); // cadeia tem robô próprio
  assert.equal(validarAlvoTipo(alvo('6', '9', { endereco: 'x' })), null); // endereço fora desta leva
  assert.equal(validarAlvoTipo(alvo('99', '4', { matricula: '1' })), null);
});

test('campo que o par não conhece é recusado, nunca repassado ao portal', () => {
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19097', 'Confirmacao:btnSaldoCreditos': 'x' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19097', ato: '1' })), null);
});

test('obrigatório vazio, documento inválido, UF, cartório ou finalidade ruins são recusados', () => {
  assert.equal(validarAlvoTipo(alvo('7', '4', { matricula: '19097' })), null); // ato obrigatório
  assert.equal(validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'PF', nome: 'FULANO', documento: '111.111.111-11' })), null);
  assert.equal(validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'XX', nome: 'FULANO', documento: '529.982.247-25' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19097' }, { uf: 'S1' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19097' }, { cartorio: '0' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19097' }, { finalidade: '9' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: 'abc' })), null);
  assert.equal(validarAlvoTipo(alvo('22', '15', { documento: '52998224725', nome: 'FULANO', produto: 'Arroz', safra: '2026' })), null);
  // Livro 3 auxiliar por nome: a tela medida só tem CPF (PJ não foi medida).
  assert.equal(validarAlvoTipo(alvo('10', '6', { nome: 'EMPRESA', documento: '63112970000107' })), null);
  assert.ok(validarAlvoTipo(alvo('10', '6', { nome: 'FULANO', documento: '52998224725' })));
});

test('normaliza o alvo: UF, documento e matrícula só com dígitos', () => {
  const v = validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'pf', nome: ' Fulano  de Tal ', documento: '529.982.247-25' }));
  assert.deepEqual(v.campos, { tipo_pessoa: 'PF', nome: 'FULANO DE TAL', documento: '52998224725' });
  assert.equal(v.uf, 'MS');
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '019.097' })).campos.matricula, '19097');
});

test('campos do portal saem do catálogo, nunca do corpo', () => {
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('2', '4', { matricula: '19097' }))), { 'PorMatriculaVintenaria:txtMatricula': '19097' });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('6', '4', { matricula: '19097' }))), { hdnTags: '19097' });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('7', '4', { matricula: '19097', ato: '3' }))),
    { 'PorMatriculaAto:txtMatricula': '19097', 'PorMatriculaAto:txtAto': '3' });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'PF', nome: 'FULANO', documento: '52998224725' }))),
    { 'PorTipoPessoa:ddlTipoPessoa': '1', 'PorTipoPessoa:txtNome': 'FULANO', 'PorTipoPessoa:txtCpf': '529.982.247-25' });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'PJ', nome: 'EMPRESA', documento: '63112970000107' }))),
    { 'PorTipoPessoa:ddlTipoPessoa': '2', 'PorTipoPessoa:txtRazao': 'EMPRESA', 'PorTipoPessoa:txtCNPJ': '63.112.970/0001-07' });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('22', '15', { documento: '52998224725', nome: 'FULANO', produto: 'Arroz', safra: '2025/2026' }))),
    { 'PorBuscaDeGarantias:txtCPFCNPJDevedor': '529.982.247-25', 'PorBuscaDeGarantias:txtNomeDevedor': 'FULANO',
      'PorBuscaDeGarantias:ddlProduto': 'Arroz', 'PorBuscaDeGarantias:txtSafraAno': '2025/2026' });
});

test('PJ por nome exige o postback do tipo de pessoa antes dos campos', () => {
  assert.deepEqual(PARES['1/6'].postback, { evento: 'PorTipoPessoa$ddlTipoPessoa', campo: 'PorTipoPessoa:ddlTipoPessoa', quando: { tipo_pessoa: 'PJ' } });
});

test('só o que chegou à confirmação em 01/12 pode ser pedido pago', () => {
  const medidos = Object.entries(PARES).filter(([, p]) => p.medido).map(([k]) => k).sort();
  assert.deepEqual(medidos, ['1/6', '10/6', '2/4', '21/4', '22/15', '4/5', '5/7', '6/4', '7/4', '8/12'].sort());
  assert.ok(Object.keys(PARES).every((k) => ROTULO_TIPO[k.split('/')[0]]));
});

test('identidade ignora máscara e muda com o que muda o pedido', () => {
  const a = validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'PF', nome: 'Fulano', documento: '529.982.247-25' }));
  const b = validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'pf', nome: 'FULANO', documento: '52998224725' }));
  assert.equal(identidadeTipo(a), identidadeTipo(b));
  assert.notEqual(identidadeTipo(a), identidadeTipo({ ...a, finalidade: '1' }));
  assert.notEqual(identidadeTipo(a), identidadeTipo({ ...a, cartorio: 2 }));
  assert.notEqual(identidadeTipo(a), identidadeTipo({ ...a, campos: { ...a.campos, documento: '11144477735' } }));
});

// ---- Task 2: confirmação nos dois modos (telas reais de 01/12/2026, Dourados, redigidas) ----
import { readFileSync } from 'node:fs';
import { lerConfirmacaoTipo, validarConfirmacaoTipo } from '../src/onr/ridigital/certidao-tipos.js';

const fixture = (n) => readFileSync(new URL(`./fixtures/ridigital-certidao-tipo-${n}.html`, import.meta.url), 'utf8');
const v = (tipo, pp, campos, mais = {}) => validarAlvoTipo(alvo(tipo, pp, campos, mais));
const conf = (n, alvoV, opc) => validarConfirmacaoTipo(lerConfirmacaoTipo(fixture(n)), alvoV, opc);

test('tabelado: valor, prazo, saldo e crédito da tela', () => {
  const r = conf('6-4', v('6', '4', { matricula: '19097' }), { cartorioEscolhido: '01º - DOURADOS' });
  assert.deepEqual({ ...r, finalidades: r.finalidades.length },
    { modo: 'tabelado', emolumento: 57.57, prazo: '5 Dia(s) útel(eis)', saldo: 222.4, credito_disponivel: true, finalidades: 5 });
  assert.equal(conf('21-4', v('21', '4', { matricula: '19097' })).emolumento, 87.05);
  assert.equal(conf('5-7', v('5', '7', { registro: '1234' })).modo, 'tabelado');
});

test('orçamento: R$ 0,00, aviso de custas e concluir', () => {
  for (const [n, a] of [['2-4', v('2', '4', { matricula: '19097' })],
    ['1-6', v('1', '6', { tipo_pessoa: 'PF', nome: 'FULANO DE TAL', documento: '52998224725' })],
    ['22-15', v('22', '15', { documento: '52998224725', nome: 'FULANO DE TAL', produto: 'Arroz', safra: '2025/2026' })]]) {
    const r = conf(n, a);
    assert.equal(r.modo, 'orcamento', n);
    assert.equal(r.emolumento, 0, n);
  }
});

test('confirmação que não é do pedido para tudo', () => {
  const onus = v('6', '4', { matricula: '19097' });
  assert.throws(() => conf('6-4', { ...onus, cartorio: 2 }), /cartório divergente/);
  assert.throws(() => conf('6-4', { ...onus, municipio: 'CAMPO GRANDE' }), /cartório divergente/);
  assert.throws(() => conf('6-4', v('21', '4', { matricula: '19097' })), /tipo de certidão divergente/);
  assert.throws(() => conf('6-4', v('6', '4', { matricula: '19098' })), /pedido divergente/);
  assert.throws(() => conf('2-4', v('2', '4', { matricula: '19098' })), /pedido divergente/);
  assert.throws(() => conf('1-6', v('8', '12', { condominio: 'EDIFICIO X' })), /pedido divergente/);
  assert.throws(() => conf('6-4', onus, { cartorioEscolhido: '02º - DOURADOS' }), /cartório divergente/);
});

test('dois itens no carrinho, orçamento sem custas ou sem concluir: para', () => {
  const h = fixture('6-4');
  const ini = h.indexOf('<tr>', h.indexOf('id="Confirmacao_gdvConfirmacao"'));
  const fim = h.indexOf('</tr>', ini) + 5;
  const dois = h.slice(0, fim) + h.slice(ini, fim) + h.slice(fim);
  assert.throws(() => validarConfirmacaoTipo(lerConfirmacaoTipo(dois), v('6', '4', { matricula: '19097' })), /itens/);
  const semCustas = fixture('2-4').replace('id="Confirmacao_pnlInformarCustas"', 'id="x"');
  assert.throws(() => validarConfirmacaoTipo(lerConfirmacaoTipo(semCustas), v('2', '4', { matricula: '19097' })), /custas/);
  const semConcluir = fixture('2-4').replaceAll('Confirmacao:btnConcluirPedido', 'x');
  assert.throws(() => validarConfirmacaoTipo(lerConfirmacaoTipo(semConcluir), v('2', '4', { matricula: '19097' })), /concluir/);
});
