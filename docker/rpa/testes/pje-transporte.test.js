import {test} from 'node:test';
import {EventEmitter} from 'node:events';
import assert from 'node:assert/strict';
import {validar, entradaDe, camposDoCorpo, ehPesquisa, paginaPronta, tipoDocumento, credenciaisDe, contextoDestruido, ehDesafio, observarFormularioTjpb} from '../ferramentas/pje-transporte-atendente.mjs';

const pedido = {
 id: '11111111-1111-4111-8111-111111111111', sessao: 'Abc1234567', metodo: 'GET',
 url: 'https://pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam',
};

test('a ponte PJe aceita só a consulta pública do TRF3, nos dois graus', () => {
 assert.ok(validar(pedido));
 assert.ok(validar({...pedido, url: 'https://pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam;jsessionid2=ZqB_3-DRte.svlpje1gcp02'}));
 assert.ok(validar({...pedido, url: 'https://pje1g.trf3.jus.br/pje/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam?ca=dbb08a9b2f5c'}));
 assert.ok(validar({...pedido, metodo: 'POST', corpo: 'a=1', url: 'https://pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam'}));
 assert.ok(validar({...pedido, url: 'https://pje2g-consultapublica.trf3.jus.br/v1/processos?page=0&size=300&documento=63112970000107'}));
 assert.ok(validar({...pedido, url: 'https://pje2g-consultapublica.trf3.jus.br/v1/processos/abc123'}));
 assert.ok(validar({...pedido, metodo: 'FECHAR'}));
});

test('a ponte PJe recusa destino, credencial, caminho e método fora do contrato', () => {
 for (const url of [
  'https://evil.test/pje/ConsultaPublica/listView.seam',
  'http://pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam',
  'https://user:pass@pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam',
  'https://pje1g.trf3.jus.br:8443/pje/ConsultaPublica/listView.seam',
  'https://pje1g.trf3.jus.br/pje/login.seam',
  'https://pje1g.trf3.jus.br/pje/Processo/ConsultaProcesso/listView.seam',
  'https://pje2g-consultapublica.trf3.jus.br/admin',
  'https://pje1g.trf5.jus.br/pjeconsulta/ConsultaPublica/listView.seam',
 ]) assert.throws(() => validar({...pedido, url}), undefined, url);
 assert.throws(() => validar({...pedido, metodo: 'DELETE'}));
 assert.throws(() => validar({...pedido, sessao: '../../bad'}));
 assert.throws(() => validar({...pedido, id: 'x'}));
 // A API do 2º grau é leitura: POST nela não sai.
 assert.throws(() => validar({...pedido, metodo: 'POST', corpo: 'a=1', url: 'https://pje2g-consultapublica.trf3.jus.br/v1/processos'}));
 assert.throws(() => validar({...pedido, metodo: 'POST', corpo: 'x'.repeat(300_000)}));
});

test('a entrada de cada origem é a página que planta os cookies do Akamai', () => {
 assert.equal(entradaDe('https://pje1g.trf3.jus.br/pje/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam?ca=1'),
  'https://pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam');
 assert.equal(entradaDe('https://pje2g-consultapublica.trf3.jus.br/v1/processos?documento=1'),
  'https://pje2g-consultapublica.trf3.jus.br/');
});

// 15/11/2026: POST por `fetch` em rajada levou o Akamai a recusar a aba depois de ~3 pesquisas. A
// pesquisa passa a sair como a de um usuário: campos preenchidos no formulário e clique no botão.
test('do corpo do POST só vão para o formulário os campos do fPP — nunca o botão nem os do AJAX', () => {
 const corpo = new URLSearchParams({
  'fPP:dpDec:documentoParte': '00.000.000/0001-91',
  'fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate': '01/01/2020',
  'javax.faces.ViewState': 'j_id9',
  AJAXREQUEST: '_viewRoot', 'AJAX:EVENTS_COUNT': '1', 'fPP:j_id247': 'fPP:j_id247',
 }).toString();
 assert.deepEqual(camposDoCorpo(corpo), {
  'fPP:dpDec:documentoParte': '00.000.000/0001-91',
  'fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate': '01/01/2020',
 });
});

// O clique só enviava no roteiro do usuário: o rádio do tipo antes (o onclick dele limpa o campo) e
// só os campos com valor — preencher o formulário inteiro com o que o Laravel leu não enviou nada.
test('campos vazios ficam como a página os trouxe, e o tipo do documento sai da máscara', () => {
 const corpo = new URLSearchParams({'fPP:dpDec:documentoParte': '000.000.001-91', 'fPP:j_idcl': '', 'fPP:dnp:nomeParte': ''}).toString();
 assert.deepEqual(camposDoCorpo(corpo), {'fPP:dpDec:documentoParte': '000.000.001-91'});
 assert.equal(tipoDocumento({'fPP:dpDec:documentoParte': '00.000.000/0001-91'}), 1);
 assert.equal(tipoDocumento({'fPP:dpDec:documentoParte': '000.000.001-91'}), 0);
 assert.equal(tipoDocumento({'fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso': '1'}), null);
});

test('só o POST no formulário da consulta vira pesquisa por clique; o resto segue por fetch', () => {
 assert.equal(ehPesquisa('https://pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam;jsessionid2=x.y'), true);
 assert.equal(ehPesquisa('https://pje1g.trf3.jus.br/pje/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam'), false);
});

// 15/11/2026: o clique logo após `domcontentloaded` caía antes do JS do RichFaces existir — o botão
// não enviava nada e a ponte esperava a resposta até estourar. A página só serve para clique pronta.
test('a pesquisa só clica com o A4J e o executarPesquisa carregados', () => {
 assert.equal(paginaPronta.call(null, {A4J: {}, executarPesquisa() {}}), true);
 assert.equal(paginaPronta.call(null, {executarPesquisa() {}}), false);
 assert.equal(paginaPronta.call(null, {A4J: {}}), false);
});

// 16/11/2026: TJRN PJe 2.x — a SPA mora num host e a API noutro, os dois no Akamai. A aba entra pela
// SPA e chama a API como o próprio site: fetch cross-origin SEM credenciais (com elas, o CORS recusa).
test('TJRN: API dos dois graus aceita, entrada pela SPA e fetch sem credenciais', () => {
 for (const g of ['1', '2']) {
  const api = `https://pje${g}gconsulta-api.tjrn.jus.br/v1/processos?page=0&size=2000&documento=00000000000191`;
  assert.ok(validar({...pedido, url: api}));
  assert.ok(validar({...pedido, url: `https://pje${g}gconsulta-api.tjrn.jus.br/v1/processos/D-U5vHIZ_x/dados`}));
  assert.throws(() => validar({...pedido, metodo: 'POST', corpo: 'a=1', url: api}));
  assert.equal(entradaDe(api), `https://pje${g}gconsulta.tjrn.jus.br/`);
  assert.equal(credenciaisDe(api), 'omit');
 }
 assert.equal(credenciaisDe('https://pje2g-consultapublica.trf3.jus.br/v1/processos'), 'include');
 assert.throws(() => validar({...pedido, url: 'https://pje1gconsulta.tjrn.jus.br/assets/env.js'}));
});

// 16/11/2026: a SPA do TJRN navega sozinha logo depois de carregar; o fetch rodado no meio morre com
// "Execution context was destroyed". Esse erro (e só ele) merece uma segunda tentativa.
test('só contexto destruído por navegação é repetível', () => {
 assert.equal(contextoDestruido(new Error('Execution context was destroyed, most likely because of a navigation.')), true);
 assert.equal(contextoDestruido(new Error('Cannot find context with specified id')), true);
 assert.equal(contextoDestruido(new Error('Failed to fetch')), false);
 assert.equal(contextoDestruido(null), false);
});

// 16/11/2026: TJPB atrás do desafio do Cloudflare. A ponte devolve o desafio ao Laravel e recebe o
// token num pedido TOKEN — que só vale para host que declara desafio e com token de forma sã.
test('TJPB: hosts dos dois graus, desafio detectado pelo título e TOKEN validado', () => {
 const g1 = 'https://consultapublica.tjpb.jus.br/pje/ConsultaPublica/listView.seam';
 const g2 = 'https://consultapublica-pjesg.tjpb.jus.br/pje2g/ConsultaPublica/listView.seam';
 assert.ok(validar({...pedido, url: g1}));
 assert.ok(validar({...pedido, url: g2}));
 assert.ok(validar({...pedido, metodo: 'POST', corpo: 'a=1', url: g2}));
 assert.equal(entradaDe(g2), g2);
 assert.ok(validar({...pedido, metodo: 'TOKEN', url: g1, token: '0.AbC_d-e.f'}));
 assert.throws(() => validar({...pedido, metodo: 'TOKEN', url: g1, token: '<script>'}));
 assert.throws(() => validar({...pedido, metodo: 'TOKEN', url: g1}));
 assert.throws(() => validar({...pedido, metodo: 'TOKEN', url: 'https://pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam', token: 'abc'}));
 assert.equal(ehDesafio('Um momento…'), true);
 assert.equal(ehDesafio('Just a moment...'), true);
 assert.equal(ehDesafio('Consulta pública · TJPB - 1º Grau'), false);
});

// O formulário do TJPB pode carregar devagar mesmo depois de a página pública aparecer.
// Nenhuma navegação nova é necessária para ler o documento que a aba acabou de receber.
const entradaPb = 'https://consultapublica.tjpb.jus.br/pje/ConsultaPublica/listView.seam';
const abaPb = () => {
 const aba = new EventEmitter();
 const principal = {};
 aba.url = () => entradaPb;
 aba.title = async () => 'Consulta pública · TJPB - 1º Grau';
 aba.mainFrame = () => principal;
 aba.goto = () => assert.fail('não deve recarregar a página');
 aba.waitForFunction = async (pronta, opcoes) => {
  assert.ok(opcoes.timeout > 45000 && opcoes.timeout <= 75000);
  const w = {A4J: {}, document: {querySelector: () => ({})}};
  assert.equal(pronta(w), false);
  w.executarPesquisa = () => {};
  assert.equal(pronta(w), true);
  w.document.querySelector = () => null;
  assert.equal(pronta(w), false);
  return {dispose: async () => {}};
 };
 aba.responder = (corpo, {url = entradaPb, status = 200, frame = principal, navegacao = true} = {}) =>
  aba.emit('response', {url: () => url, status: () => status, frame: () => frame, request: () => ({isNavigationRequest: () => navegacao}), text: async () => corpo});
 return aba;
};

test('TJPB 1º grau aproveita a navegação autorizada da própria aba sem outro GET', async () => {
 const a = abaPb(), b = abaPb();
 const lerA = observarFormularioTjpb(a), lerB = observarFormularioTjpb(b);
 a.responder('inicial', {status: 429});
 a.responder('formulário A');
 b.responder('formulário B');
 a.responder('iframe', {frame: {}});
 a.responder('recurso', {navegacao: false});
 assert.deepEqual(await lerA(), {http: 200, corpo: 'formulário A', urlFinal: entradaPb});
 assert.deepEqual(await lerB(), {http: 200, corpo: 'formulário B', urlFinal: entradaPb});
});

test('TJPB não reaproveita erro, desafio, ficha, outra origem ou navegação sem resposta', async () => {
 for (const opcoes of [
  null, {status: 403}, {status: 429}, {status: 503},
  {url: entradaPb.replace('https:', 'http:')}, {url: entradaPb.replace('consultapublica.', 'outro.')},
  {url: entradaPb.replace('/listView', '/DetalheProcessoConsultaPublica/listView')},
  {url: entradaPb.replace('/listView.seam', '/login.seam')},
 ]) {
  const aba = abaPb(), ler = observarFormularioTjpb(aba);
  if (opcoes) aba.responder('inesperado', opcoes);
  await assert.rejects(ler());
 }
 const aba = abaPb(), ler = observarFormularioTjpb(aba);
 aba.responder('inesperado');
 aba.title = async () => 'Just a moment';
 await assert.rejects(ler());
 aba.title = async () => 'Consulta pública';
 aba.url = () => 'https://outro.tjpb.jus.br/pje/ConsultaPublica/listView.seam';
 await assert.rejects(ler());
});

test('TJPB não aceita resposta antiga durante a leitura nem repete a navegação ao esgotar a espera', async () => {
 const aba = abaPb(), ler = observarFormularioTjpb(aba);
 aba.responder('primeiro');
 aba.title = async () => { aba.responder('outro'); return 'Consulta pública'; };
 await assert.rejects(ler());
 aba.waitForFunction = async () => { throw Error('tempo esgotado'); };
 await assert.rejects(ler(), /tempo esgotado/);
});
