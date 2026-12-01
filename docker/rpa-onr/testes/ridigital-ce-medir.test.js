import assert from 'node:assert/strict';
import test from 'node:test';

import { REQUISICOES_PAGAS, URL_CE, executarPasso, medirCE, passoProibido, requisicaoPaga, travarAtoPago } from '../src/onr/ridigital/ce-medir.js';

test('URL da qualificada por UF', () => {
  assert.equal(URL_CE('sp'), 'https://ridigital.org.br/CE/NewPesquisaPreviaCE.aspx?UF=SP');
  assert.throws(() => URL_CE('S1'), /UF/);
});

test('as três chamadas que cobram ou levam ao débito são reconhecidas', () => {
  for (const u of ['https://ridigital.org.br/CE/WS_CadastraPesquisaCartorio.aspx',
    'https://x/api/BuscarDadosWsCentralSAEC', 'https://ridigital.org.br/ajax/sitearisp.NewPesquisaPreviaCE,sitearisp.ashx?GetNomePessoa']) {
    assert.ok(REQUISICOES_PAGAS.test(u), u);
  }
  assert.ok(!REQUISICOES_PAGAS.test('https://ridigital.org.br/CE/NewPesquisaPreviaCE.aspx?UF=SP'));
});

test('o AjaxPro diz o método no cabeçalho, não na URL: a trava olha os dois', () => {
  const ajax = 'https://ridigital.org.br/ajax/sitearisp.NewPesquisaPreviaCE,sitearisp.ashx';
  assert.equal(requisicaoPaga({ url: ajax, headers: { 'x-ajaxpro-method': 'GetNomePessoa' }, postData: '{}' }), true);
  assert.equal(requisicaoPaga({ url: ajax, headers: {}, postData: '{"metodo":"GetNomePessoa"}' }), true);
  assert.equal(requisicaoPaga({ url: ajax, headers: { 'x-ajaxpro-method': 'GetCidades' }, postData: '' }), false);
  assert.equal(requisicaoPaga({ url: URL_CE('SP'), headers: {}, postData: null }), false);
});

test('passo que mexe no CPF, no protocolo ou no WS é proibido', () => {
  for (const p of [{ acao: 'clicar', seletor: '#btnProsseguirCPFCNPJ' }, { acao: 'postback', alvo: 'btnConcluirPesquisa' },
    { acao: 'clicar', seletor: '#btnConcluirPesquisa' }, { acao: 'clicar', seletor: 'input[onclick*="GetNomePessoa"]' },
    { acao: 'postback', alvo: 'WS_Cadastra' }, { acao: 'clicar', seletor: '#btnOkCPF' }, { acao: 'postback', alvo: 'btnOkCPF' },
    { acao: 'clicar', seletor: 'input[value=" Finalizar "]' }]) {
    assert.equal(passoProibido(p), true, JSON.stringify(p));
  }
  assert.equal(passoProibido({ acao: 'postback', alvo: 'aceiteTermo' }), false);
  assert.equal(passoProibido({ acao: 'clicar', seletor: '#btnProsseguirCidades' }), false);
});

test('ação desconhecida também é proibida', () => {
  assert.equal(passoProibido({ acao: 'avaliar', seletor: '#x' }), true);
});

test('passo proibido derruba a medição antes de qualquer navegação', async () => {
  const visitas = [];
  const page = { goto: async (u) => visitas.push(u) };
  await assert.rejects(medirCE(page, { uf: 'SP', passos: [{ acao: 'clicar', seletor: '#btnProsseguirCPFCNPJ' }] }), /PASSO_PROIBIDO/);
  assert.equal(visitas.length, 0);
});

test('marcar não espera navegação (checkbox não recarrega a página)', async () => {
  let navegacoes = 0;
  const page = { $eval: async () => false, click: async () => {}, waitForNavigation: async () => { navegacoes += 1; } };
  await executarPasso(page, { acao: 'marcar', seletor: '#x' });
  assert.equal(navegacoes, 0);
});

test('soltar a trava desliga a interceptação e tira o ouvinte', async () => {
  const ouvintes = new Set(); const intercepta = [];
  const page = { setRequestInterception: async (v) => intercepta.push(v), on: (_e, f) => ouvintes.add(f), off: (_e, f) => ouvintes.delete(f) };
  const trava = await travarAtoPago(page);
  assert.equal(ouvintes.size, 1);
  const aborta = []; const segue = [];
  for (const f of ouvintes) {
    f({ url: () => 'https://x/WS_CadastraPesquisaCartorio.aspx', headers: () => ({}), abort: async () => aborta.push(1), continue: async () => segue.push(1) });
    f({ url: () => 'https://x/CE/NewPesquisaPreviaCE.aspx', headers: () => ({}), abort: async () => aborta.push(1), continue: async () => segue.push(1) });
  }
  assert.deepEqual([aborta.length, segue.length, trava().length], [1, 1, 1]);
  await trava.soltar();
  assert.deepEqual([ouvintes.size, intercepta], [0, [true, false]]);
});
