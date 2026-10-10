import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

import { CODIGO, ESTADO, FalhaRpa } from '../src/erros.js';
import { log } from '../src/log.js';
import {
  abrirDetalhe,
  anexosDoPedido,
  chaveDoLink,
  contarLinhasDaLista,
  contarLinhasDoDetalhe,
  lerNumeroDoPedido,
  limparCampo,
  linksDeDownloadRecusados,
  listar,
  normalizarListagem,
  normalizarPedidos,
} from '../src/onr/ridigital/listagem.js';
import { extrairTabelas } from '../src/onr/ridigital/tabelas.js';

/**
 * Listagem da certidão em DOIS passos (docs/provedores/onr/robos-matricula-certidao.md §3.1):
 * a lista `lstPedidos.aspx` tem uma linha por PEDIDO e só carrega o IDPedido; os anexos ficam no
 * detalhe `lstConsultaPedidos.aspx?IDPedido=`, uma linha por ANEXO, cada um identificado por uma
 * CHAVE alfanumérica opaca (`c=` do link de download). Os números `52444573`/`52444574` do #85 são
 * nomes de arquivo baixado e NÃO existem na página.
 *
 * As partes puras rodam sobre as três fixtures reais (redigidas) colhidas na F0; a navegação roda
 * numa página falsa que só aceita o que `abrirDetalhe` tem direito de fazer.
 */

const fixture = (nome) => JSON.parse(readFileSync(new URL(`./fixtures/${nome}`, import.meta.url), 'utf8'));
const lista = fixture('ridigital-certidao-listagem.json');
const detalhe85 = fixture('ridigital-certidao-detalhe-85.json');
const detalhe87 = fixture('ridigital-certidao-detalhe-87.json');

const P85 = 'P26100250427D';
const P87 = 'P26100278497D';
const ID85 = '45468045';
const ID87 = '45496115';

const formaInesperada = (e) => e instanceof FalhaRpa && e.codigo === CODIGO.FORMA_INESPERADA;
const seletorAusente = (e) => e instanceof FalhaRpa && e.codigo === CODIGO.SELETOR_AUSENTE;
const sessaoExpirada = (e) => e instanceof FalhaRpa && e.codigo === CODIGO.SESSAO_EXPIRADA;

// `listar` deixa uma linha de log por listagem; aqui ela é capturada (e não suja a saída do TAP).
const registros = [];
log.info = (mensagem, contexto) => {
  registros.push({ mensagem, contexto });
};

// ---------------------------------------------------------------------------------------------
// Construtores de tabela (mesma forma que `extrairTabelas()` devolve)
// ---------------------------------------------------------------------------------------------

const celula = (texto = '', acoes = []) => ({ texto, acoes });
const link = (href) => ({ tag: 'a', texto: '', atributos: { href } });

const CABECALHO_DETALHE = ['Detalhes', 'Protocolo', 'Cartório', 'Tipo de Pesquisa', 'Status', 'Visualizar', 'Download', 'Mensagem'];
const DL = (c) => `../Downloads/DownloadAnexosPedidos.aspx?c=${c}`;

const linhaDeAnexo = ({ protocolo = 'S26100270024D', status = 'Respondido', visualizar = [], download = [] } = {}) => ({
  celulas: [
    celula(),
    celula(protocolo),
    celula('01º DOURADOS - MS'),
    celula('Nº de Matrícula/CNM'),
    celula(status),
    celula('', visualizar.map(link)),
    celula('', download.map(link)),
    celula(),
  ],
});
const gradeDeAnexos = (...linhas) => [
  { indice: 0, id: 'Grid', contexto: '', linhas: [{ celulas: CABECALHO_DETALHE.map((t) => celula(t)) }, ...linhas] },
];

const CABECALHO_LISTA = ['Visualizar Certidão', 'Protocolo', 'Número Registral', 'Data', 'Status *', 'Pagamento', 'Documentos Fiscais', 'Mensagem'];
const linhaDePedido = ({ protocolo = P85, status = 'Respondido', abrir = [], mensagem = [], fiscais = [] } = {}) => ({
  celulas: [
    celula('', abrir.map(link)),
    celula(protocolo),
    celula('20261008-1-062661-4220581-97'),
    celula('08/10/2026'),
    celula(status),
    celula(),
    celula('', fiscais),
    celula('', mensagem.map(link)),
  ],
});
const gradeDePedidos = (...linhas) => [
  { indice: 0, id: 'Grid', contexto: '', linhas: [{ celulas: CABECALHO_LISTA.map((t) => celula(t)) }, ...linhas] },
];

const invertida = (tabelas) =>
  structuredClone(tabelas).map((t) => ({ ...t, linhas: [t.linhas[0], ...t.linhas.slice(1).reverse()] }));
const semPedido = (tabelas, protocolo) =>
  structuredClone(tabelas).map((t) => ({
    ...t,
    linhas: t.linhas.filter((l, i) => i === 0 || !l.celulas.some((c) => c.texto === protocolo)),
  }));
const soPedido = (tabelas, protocolo) =>
  structuredClone(tabelas).map((t) => ({
    ...t,
    linhas: t.linhas.filter((l, i) => i === 0 || l.celulas.some((c) => c.texto === protocolo)),
  }));
const soCabecalho = (tabelas) => structuredClone(tabelas).map((t) => ({ ...t, linhas: t.linhas.slice(0, 1) }));
const MENU = [{ indice: 0, id: null, contexto: '', linhas: [{ celulas: [{ texto: 'Menu', acoes: [] }] }] }];

// ---------------------------------------------------------------------------------------------
// Lista: um pedido por linha, com o IDPedido
// ---------------------------------------------------------------------------------------------

test('a lista de pedidos dá o número e o IDPedido de cada linha (#85 e #87)', () => {
  const pedidos = normalizarPedidos(lista);

  assert.equal(pedidos.length, 2);
  assert.deepEqual(pedidos.find((p) => p.numero_pedido === P85), {
    numero_pedido: P85,
    id_pedido: ID85,
    data: '08/10/2026',
    status_origem: 'Respondido',
  });
  assert.deepEqual(pedidos.find((p) => p.numero_pedido === P87), {
    numero_pedido: P87,
    id_pedido: ID87,
    data: '08/10/2026',
    status_origem: 'Respondido',
  });
});

test('a ordem das linhas da lista não muda o conjunto de pedidos', () => {
  const numeros = (tabelas) => normalizarPedidos(tabelas).map((p) => p.numero_pedido);
  // Pré-condição: se a inversão não mudasse a ordem, o teste não provaria nada.
  assert.notDeepEqual(numeros(invertida(lista)), numeros(lista));

  const porNumero = (a, b) => a.numero_pedido.localeCompare(b.numero_pedido);
  assert.deepEqual([...normalizarPedidos(invertida(lista))].sort(porNumero), [...normalizarPedidos(lista)].sort(porNumero));
});

test('só a grade da lista vale como lista de pedidos', () => {
  assert.deepEqual(normalizarPedidos(MENU), []);
  assert.deepEqual(normalizarPedidos([]), []);
  assert.deepEqual(normalizarPedidos(null), []);
  assert.deepEqual(normalizarPedidos(undefined), []);
  // A grade do DETALHE também tem Protocolo e um `fncDetalhes("S…")`, mas é outra tela: nunca vira pedido.
  assert.deepEqual(normalizarPedidos(detalhe85), []);
  assert.deepEqual(normalizarPedidos(detalhe87), []);
});

test('o IDPedido sai do fncDetalhes("<dígitos>") ou do IDPedido= da linha, e de mais nada', () => {
  const idsDe = (...linhas) => normalizarPedidos(gradeDePedidos(...linhas)).map((p) => p.id_pedido);
  const detalhes = (id, aspas = '"') => `javascript:fncDetalhes(${aspas}${id}${aspas})`;

  assert.deepEqual(idsDe(linhaDePedido({ abrir: [detalhes('45468045')] })), ['45468045']);
  assert.deepEqual(idsDe(linhaDePedido({ abrir: [detalhes('45468045', "'")] })), ['45468045']);
  assert.deepEqual(idsDe(linhaDePedido({ mensagem: ['lstConsultaPedidos.aspx?IDPedido=45468045'] })), ['45468045']);
  assert.deepEqual(idsDe(linhaDePedido({ mensagem: ['lstConsultaPedidos.aspx?void=2026&IDPedido=45468045&x=1'] })), ['45468045']);
  assert.deepEqual(
    idsDe(linhaDePedido({ abrir: [detalhes('45468045')], mensagem: ['lstConsultaPedidos.aspx?IDPedido=45468045'] })),
    ['45468045'],
    'as duas fontes concordando é uma só resposta',
  );

  // Linha achada com IDPedido ilegível continua sendo uma linha (para o robô falar alto), só sem id.
  const semId = [
    // "Documentos Fiscais" também carrega o número, mas abre o recibo de custas: nunca é fonte.
    linhaDePedido({
      fiscais: [{ tag: 'input', texto: '', atributos: { onclick: "return doc('P26100250427D,0,,45468045');" } }],
    }),
    // O fncDetalhes do DETALHE leva o protocolo S…, não o IDPedido.
    linhaDePedido({ abrir: [detalhes('S26100270024D')] }),
    // 5 e 11 dígitos: fora de 6–10.
    linhaDePedido({ abrir: [detalhes('12345')] }),
    linhaDePedido({ abrir: [detalhes('12345678901')] }),
    linhaDePedido({ mensagem: ['lstConsultaPedidos.aspx?IDPedido=12345678901'] }),
    linhaDePedido({ mensagem: ['lstConsultaPedidos.aspx?IDPedido=45468045abc'] }),
    // Duas respostas diferentes na mesma linha: não se escolhe.
    linhaDePedido({ abrir: [detalhes('45468045')], mensagem: ['lstConsultaPedidos.aspx?IDPedido=45496115'] }),
    linhaDePedido(),
  ];
  for (const linha of semId) {
    assert.deepEqual(idsDe(linha), [null], JSON.stringify(linha.celulas.map((c) => c.acoes)));
  }
});

test('linha da lista sem protocolo, ou mais estreita que o cabeçalho, não é pedido', () => {
  const estreita = { celulas: [celula('', [link('javascript:fncDetalhes("45468045")')]), celula(P85)] };
  const semProtocolo = linhaDePedido({ protocolo: '', abrir: ['javascript:fncDetalhes("45468045")'] });
  assert.deepEqual(normalizarPedidos(gradeDePedidos(estreita, semProtocolo)), []);
  // Pré-condição: com protocolo e largura certos a mesma linha é pedido, então o `[]` acima é mérito do filtro.
  assert.equal(normalizarPedidos(gradeDePedidos(linhaDePedido({ abrir: ['javascript:fncDetalhes("45468045")'] }))).length, 1);
});

// ---------------------------------------------------------------------------------------------
// Detalhe: um item por anexo, com a chave
// ---------------------------------------------------------------------------------------------

test('o detalhe do #85 traz os DOIS anexos, cada um com a sua chave', () => {
  const pedidos = normalizarListagem('certidao', detalhe85, P85);

  assert.equal(pedidos.length, 1);
  assert.equal(pedidos[0].numero_pedido, P85);
  assert.deepEqual(pedidos[0].itens, [
    {
      protocolo: 'S26100270024D',
      cartorio: '01º DOURADOS - MS',
      tipo: 'Nº de Matrícula/CNM',
      status_origem: 'Respondido',
      mensagem: null,
      anexo_id: 'RedigidoA1',
      anexo_ids_candidatos: ['RedigidoA1'],
    },
    {
      protocolo: 'S26100270024D',
      cartorio: '01º DOURADOS - MS',
      tipo: 'Nº de Matrícula/CNM',
      status_origem: 'Respondido',
      mensagem: null,
      anexo_id: 'RedigidoB2',
      anexo_ids_candidatos: ['RedigidoB2'],
    },
  ]);
  for (const item of pedidos[0].itens) {
    assert.equal(item.protocolo, 'S26100270024D');
    assert.match(item.cartorio, /DOURADOS/);
    assert.equal(item.status_origem, 'Respondido');
  }
  assert.deepEqual(anexosDoPedido(pedidos, P85), ['RedigidoA1', 'RedigidoB2']);
});

test('a ordem da tela não muda os anexos do pedido, e a tabela de devolução é ignorada', () => {
  const idsNaTela = (tabelas) => normalizarListagem('certidao', tabelas, P85)[0].itens.map((i) => i.anexo_id);
  // Pré-condição: a inversão tem de mudar a ordem na tela, senão o teste não prova nada.
  assert.deepEqual(idsNaTela(detalhe85), ['RedigidoA1', 'RedigidoB2']);
  assert.deepEqual(idsNaTela(invertida(detalhe85)), ['RedigidoB2', 'RedigidoA1']);

  const pedidos = normalizarListagem('certidao', invertida(detalhe85), P85);
  assert.deepEqual(anexosDoPedido(pedidos, P85), ['RedigidoA1', 'RedigidoB2']);
  // A 2ª tabela (`rdTipoContaDev`: Conta Corrente · Poupança) não pode virar item.
  assert.equal(pedidos[0].itens.length, 2);
});

test('o detalhe do #87 tem um anexo só', () => {
  const pedidos = normalizarListagem('certidao', detalhe87, P87);

  assert.equal(pedidos.length, 1);
  assert.equal(pedidos[0].itens.length, 1);
  assert.equal(pedidos[0].itens[0].protocolo, 'S26100302294D');
  assert.match(pedidos[0].itens[0].cartorio, /^02º DOURADOS/);
  assert.deepEqual(anexosDoPedido(pedidos, P87), ['RedigidoC3']);
});

test('pedido que não está na listagem não tem anexos (vira "em aberto", nunca falha)', () => {
  const pedidos = normalizarListagem('certidao', detalhe85, P85);

  assert.deepEqual(anexosDoPedido(pedidos, 'P00000000000X'), []);
  assert.deepEqual(anexosDoPedido(pedidos, P87), [], 'o anexo de um pedido nunca é entregue em nome de outro');
  assert.deepEqual(anexosDoPedido(pedidos, ''), []);
  assert.deepEqual(anexosDoPedido(pedidos, null), []);
  assert.deepEqual(anexosDoPedido(null, P85), []);
  assert.deepEqual(normalizarListagem('certidao', [], P85), []);
  assert.deepEqual(normalizarListagem('certidao', null, P85), []);
  assert.deepEqual(normalizarListagem('certidao', MENU, P85), []);
  // A grade da LISTA não tem coluna Download: não é fonte de anexo.
  assert.deepEqual(normalizarListagem('certidao', lista, P85), []);
});

test('o número do pedido vem do parâmetro; sem ele nenhum protocolo recebe os anexos', () => {
  assert.equal(normalizarListagem('certidao', detalhe85, `  ${P85} \n`)[0].numero_pedido, P85);

  const semNumero = normalizarListagem('certidao', detalhe85);
  assert.equal(semNumero.length, 1);
  assert.equal(semNumero[0].numero_pedido, null);
  assert.deepEqual(anexosDoPedido(semNumero, P85), []);
});

test('o protocolo do pedido compara sem diferenciar maiúscula', () => {
  const pedidos = normalizarListagem('certidao', detalhe85, P85);
  assert.deepEqual(anexosDoPedido(pedidos, P85.toLowerCase()), ['RedigidoA1', 'RedigidoB2']);
});

test('serviço sem cabeçalho mapeado é recusado, inclusive nome herdado de Object', () => {
  for (const servico of ['vm', 'constructor', '__proto__', 'toString', '', null, undefined]) {
    assert.throws(() => normalizarListagem(servico, detalhe85, P85), formaInesperada, String(servico));
  }
});

// ---------------------------------------------------------------------------------------------
// A chave do anexo
// ---------------------------------------------------------------------------------------------

test('a chave sai do parâmetro c= do link de download, e só dele', () => {
  const valida = [
    ['../Downloads/DownloadAnexosPedidos.aspx?c=RedigidoA1', 'RedigidoA1'],
    ['../Downloads/DownloadAnexosPedidos.aspx?x=1&c=Abc123Def4&Convert=1', 'Abc123Def4'],
    ['../Downloads/DownloadAnexosPedidos.aspx?c=Abc123Def4&', 'Abc123Def4'],
    ['../Downloads/DownloadAnexosPedidos.aspx?C=Abc123Def4', 'Abc123Def4'],
    ['../Downloads/DownloadAnexosPedidos.aspx?c=Abc123Def4#topo', 'Abc123Def4'],
    ['https://ridigital.org.br/Downloads/DownloadAnexosPedidos.aspx?c=Abc123Def4', 'Abc123Def4'],
    ['../downloads/downloadanexospedidos.ASPX?c=Abc123Def4', 'Abc123Def4'],
    ['DownloadAnexosPedidos.aspx?c=abcdef', 'abcdef'], // 6 caracteres: o piso
    ['DownloadAnexosPedidos.aspx?c=ABCDEFGHIJKLMNOPQRST', 'ABCDEFGHIJKLMNOPQRST'], // 20: o teto
  ];
  for (const [href, esperado] of valida) assert.equal(chaveDoLink(href), esperado, href);

  const invalida = [
    '../Downloads/DownloadAnexosPedidos.aspx?c=Abc$123Def', // caractere fora de [A-Za-z0-9]
    '../Downloads/DownloadAnexosPedidos.aspx?c=Abc%20123Def', // percent-encoding: não é a chave crua
    '../Downloads/DownloadAnexosPedidos.aspx?c=Abc123Def4/../x',
    '../Downloads/DownloadAnexosPedidos.aspx?c=Abc123Def4%00',
    '../Downloads/DownloadAnexosPedidos.aspx?c=',
    '../Downloads/DownloadAnexosPedidos.aspx?c',
    '../Downloads/DownloadAnexosPedidos.aspx?c=abcde', // 5: curta demais
    '../Downloads/DownloadAnexosPedidos.aspx?c=ABCDEFGHIJKLMNOPQRSTU', // 21: longa demais
    '../Downloads/DownloadAnexosPedidos.aspx?abc=Abc123Def4', // outro parâmetro que termina em c
    '../Downloads/DownloadAnexosPedidos.aspx?cc=Abc123Def4',
    '../Downloads/DownloadAnexosPedidos.aspx?c=Abc123Def4&c=Xyz789Uvw0', // duas respostas: não se escolhe
    '../Downloads/DownloadAnexosPedidos.aspx?id=1', // sem c=
    '../Downloads/DownloadAnexosPedidos.aspx',
    '../Downloads/OutraCoisa.aspx?c=Abc123Def4', // outro arquivo
    '../Downloads/DownloadAnexosPedidos.aspx.bak?c=Abc123Def4',
    '../Downloads/XDownloadAnexosPedidos.aspx?c=Abc123Def4',
    'javascript:alertaMatricula("Abc123Def4", "");', // o Visualizar: não é link de download
    'javascript:DownloadAnexosPedidos.aspx?c=Abc123Def4',
    'ftp://ridigital.org.br/Downloads/DownloadAnexosPedidos.aspx?c=Abc123Def4',
    'http://[invalido/DownloadAnexosPedidos.aspx?c=Abc123Def4',
    '',
    null,
    undefined,
    42,
  ];
  for (const href of invalida) assert.equal(chaveDoLink(href), null, String(href));
});

test('linha do detalhe: só vira anexo o link de Download com chave válida', () => {
  const grade = gradeDeAnexos(
    // 1. outros parâmetros na URL
    linhaDeAnexo({ download: [DL('Abc123Def4') + '&Convert=1'], visualizar: ['javascript:alertaMatricula("Abc123Def4", "");'] }),
    // 2. caractere inválido na chave: o item existe, mas sem anexo
    linhaDeAnexo({ download: [DL('Abc$123Def')], visualizar: ['javascript:alertaMatricula("Xyz789Uvw0", "");'] }),
    // 3. chave só no Visualizar, célula de Download vazia: não vira anexo
    linhaDeAnexo({ download: [], visualizar: ['javascript:alertaMatricula("OnlyView12", "");'] }),
    // 4. dois links diferentes na mesma célula: dois candidatos e nenhum escolhido
    linhaDeAnexo({ download: [DL('Dup1Aaaaaa'), DL('Dup2Bbbbbb')] }),
    // 5. o mesmo link duas vezes é um candidato só
    linhaDeAnexo({ download: [DL('Same123456'), DL('Same123456')] }),
  );
  const itens = normalizarListagem('certidao', grade, P85)[0].itens;

  assert.equal(itens.length, 5);
  assert.deepEqual(
    itens.map((i) => [i.anexo_id, i.anexo_ids_candidatos]),
    [
      ['Abc123Def4', ['Abc123Def4']],
      [null, []],
      [null, []],
      [null, ['Dup1Aaaaaa', 'Dup2Bbbbbb']],
      ['Same123456', ['Same123456']],
    ],
  );
  assert.deepEqual(anexosDoPedido(normalizarListagem('certidao', grade, P85), P85), ['Abc123Def4', 'Same123456']);
});

test('duas linhas com a mesma chave valem um anexo só', () => {
  const grade = gradeDeAnexos(linhaDeAnexo({ download: [DL('Same123456')] }), linhaDeAnexo({ download: [DL('Same123456')] }));
  const pedidos = normalizarListagem('certidao', grade, P85);

  assert.equal(pedidos[0].itens.length, 2);
  assert.deepEqual(anexosDoPedido(pedidos, P85), ['Same123456']);
});

test('linha mais estreita que o cabeçalho e linha vazia não são itens', () => {
  const estreita = { celulas: [celula(), celula('S26100270024D')] };
  const vazia = linhaDeAnexo({ protocolo: '' });
  const boa = linhaDeAnexo({ download: [DL('Abc123Def4')] });
  const itens = normalizarListagem('certidao', gradeDeAnexos(estreita, vazia, boa), P85)[0].itens;

  assert.deepEqual(itens.map((i) => i.anexo_id), ['Abc123Def4']);
});

test('grade só com o cabeçalho (pedido ainda sem anexo) dá lista vazia, não erro', () => {
  assert.deepEqual(normalizarListagem('certidao', gradeDeAnexos(), P85), []);
  assert.deepEqual(normalizarListagem('certidao', soCabecalho(detalhe85), P85), []);
});

// ---------------------------------------------------------------------------------------------
// Roda DENTRO da página: tem de ser autocontida
// ---------------------------------------------------------------------------------------------

test('lerNumeroDoPedido não depende de nada fora dela (roda serializada, dentro da página)', () => {
  // `page.evaluate(fn)` manda só o TEXTO da função: qualquer helper do módulo vira ReferenceError lá.
  const naPagina = (elemento) =>
    runInNewContext(`(${lerNumeroDoPedido.toString()})()`, {
      document: { querySelector: (seletor) => (seletor === '#lblNumeroPedido' ? elemento : null) },
    });

  assert.equal(naPagina({ textContent: '  P26100250427D \n' }), P85);
  assert.equal(naPagina({ textContent: 'P26100250427D' }), P85);
  assert.equal(naPagina(null), null);
  assert.equal(naPagina({ textContent: '   ' }), '');
});

// ---------------------------------------------------------------------------------------------
// Navegação, sobre um portal falso
// ---------------------------------------------------------------------------------------------

const URL_LISTA = 'https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx';
const URL_LOGIN = 'https://ridigital.org.br/Acesso.aspx?ReturnUrl=%2fCertidaoDigital%2flstPedidos.aspx';
const urlDetalhe = (id) => `https://ridigital.org.br/CertidaoDigital/lstConsultaPedidos.aspx?IDPedido=${id}`;

const DETALHES = Object.freeze({
  [ID85]: { numero: P85, tabelas: detalhe85 },
  [ID87]: { numero: P87, tabelas: detalhe87 },
});

const resposta = (status = 200) => ({ ok: () => status >= 200 && status < 300, status: () => status });

/**
 * Portal falso, só até onde `abrirDetalhe` pode ir: abrir a lista, filtrar por número (digitar em
 * #txtNumero e clicar em #btnFiltrar) e abrir o detalhe de um pedido. Qualquer outra chamada à
 * página derruba o teste, e nada aqui toca rede, disco ou navegador.
 */
const portalFalso = ({
  padrao = lista, // tabelas da lista que o goto abre
  filtrada = null, // tabelas da lista depois do Filtrar
  detalhes = DETALHES, // IDPedido -> { numero, tabelas }
  campo = true, // existe #txtNumero?
  botao = true, // existe #btnFiltrar?
  invalidacao = true, // a tela dispara a invalidação do cache da lista ao digitar?
  textoNoCampo = '', // o que o <input id="txtNumero"> já trazia (busca anterior)
  latenciaMs = 0, // quanto cada goto demora (para estourar um orçamento pequeno de verdade)
  status = {}, // url -> status HTTP devolvido pelo goto
  statusDoFiltro = 200,
  login = {}, // { lista, filtro, detalhe }: mandar para o login naquele passo
} = {}) => {
  const rastro = {
    visitas: [],
    opcoes: [],
    digitado: '',
    cliques: [],
    esperasDaInvalidacao: 0,
    opcoesDaInvalidacao: [],
    navegacoesDoFiltro: [],
    operacoes: [],
  };
  const elemento = { value: textoNoCampo }; // o <input> falso: `evaluate` roda a função DE VERDADE sobre ele
  let tela = null; // { tipo: 'lista' | 'filtrada' | 'detalhe', id? }
  let urlAtual = 'about:blank';

  const goto = async (url, opcoes) => {
    rastro.visitas.push(url);
    rastro.opcoes.push(opcoes);
    if (latenciaMs > 0) await new Promise((resolver) => setTimeout(resolver, latenciaMs));
    if (url === URL_LISTA) {
      tela = { tipo: 'lista' };
      urlAtual = login.lista ? URL_LOGIN : URL_LISTA;
    } else {
      const id = Object.keys(detalhes).find((i) => url === urlDetalhe(i));
      if (id === undefined) throw new Error(`goto inesperado: ${url}`);
      tela = { tipo: 'detalhe', id };
      urlAtual = login.detalhe ? URL_LOGIN : url;
    }
    return resposta(status[url] ?? 200);
  };

  const evaluate = async (funcao) => {
    if (funcao === extrairTabelas) {
      if (tela?.tipo === 'lista') return padrao;
      if (tela?.tipo === 'filtrada') return filtrada;
      if (tela?.tipo === 'detalhe') return detalhes[tela.id].tabelas;
    }
    if (funcao === lerNumeroDoPedido && tela?.tipo === 'detalhe') return detalhes[tela.id].numero;
    throw new Error('evaluate inesperado');
  };

  const campoDeTexto = {
    evaluate: async (funcao) => {
      rastro.operacoes.push('limpar');
      return funcao(elemento);
    },
    type: async (texto) => {
      rastro.operacoes.push(`digitar:${texto}`);
      rastro.digitado += texto;
      elemento.value += texto;
    },
  };
  const botaoFiltrar = {
    click: async () => {
      rastro.operacoes.push('clicar');
      rastro.cliques.push('#btnFiltrar');
      tela = { tipo: 'filtrada' };
      urlAtual = login.filtro ? URL_LOGIN : URL_LISTA;
    },
  };

  const permitido = {
    goto,
    url: () => urlAtual,
    evaluate,
    $: async (seletor) => {
      if (seletor === '#txtNumero') return campo ? campoDeTexto : null;
      if (seletor === '#btnFiltrar') return botao ? botaoFiltrar : null;
      throw new Error(`seletor inesperado: ${seletor}`);
    },
    waitForResponse: async (_predicado, opcoes) => {
      rastro.operacoes.push('esperar-invalidacao');
      rastro.esperasDaInvalidacao += 1;
      rastro.opcoesDaInvalidacao.push(opcoes);
      if (!invalidacao) throw new Error('TimeoutError: a invalidação não veio');
      return resposta();
    },
    waitForNavigation: async (opcoes) => {
      rastro.navegacoesDoFiltro.push(opcoes);
      return resposta(statusDoFiltro);
    },
  };

  const page = new Proxy(permitido, {
    get(alvo, prop) {
      if (prop in alvo) return alvo[prop];
      if (typeof prop === 'symbol' || prop === 'then') return undefined;
      throw new Error(`abrirDetalhe tocou em page.${String(prop)}`);
    },
  });

  return { page, rastro, elemento };
};

test('pedido na página padrão: abre o detalhe direto, sem filtrar', async () => {
  const { page, rastro } = portalFalso();

  const aberto = await abrirDetalhe(page, { servico: 'certidao', protocolo: P85 });

  assert.equal(aberto.estado, ESTADO.SUCESSO);
  assert.equal(aberto.id_pedido, ID85);
  assert.equal(aberto.numero_pedido, P85);
  assert.equal(aberto.tabelas, detalhe85);
  assert.deepEqual(rastro.visitas, [URL_LISTA, urlDetalhe(ID85)]);
  assert.equal(rastro.digitado, '');
  assert.deepEqual(rastro.cliques, []);
});

test('o outro pedido da mesma lista abre o detalhe dele, não o do vizinho', async () => {
  const { page, rastro } = portalFalso();

  const aberto = await abrirDetalhe(page, { servico: 'certidao', protocolo: P87 });

  assert.equal(aberto.id_pedido, ID87);
  assert.equal(aberto.tabelas, detalhe87);
  assert.deepEqual(rastro.visitas, [URL_LISTA, urlDetalhe(ID87)]);
});

test('pedido fora da página padrão: acha pelo filtro por número da própria tela', async () => {
  const { page, rastro } = portalFalso({ padrao: semPedido(lista, P85), filtrada: soPedido(lista, P85) });

  const aberto = await abrirDetalhe(page, { servico: 'certidao', protocolo: P85 });

  assert.equal(aberto.estado, ESTADO.SUCESSO);
  assert.equal(aberto.id_pedido, ID85);
  assert.equal(rastro.digitado, P85);
  assert.deepEqual(rastro.cliques, ['#btnFiltrar']);
  assert.deepEqual(rastro.visitas, [URL_LISTA, urlDetalhe(ID85)]);
  assert.equal(rastro.esperasDaInvalidacao, 1, 'espera a tela invalidar o cache da lista antes de filtrar');
  assert.equal(rastro.navegacoesDoFiltro.length, 1);
});

test('a invalidação do cache da lista é esperada, mas não é condição: se não vier, filtra mesmo assim', async () => {
  const { page, rastro } = portalFalso({
    padrao: semPedido(lista, P85),
    filtrada: soPedido(lista, P85),
    invalidacao: false,
  });

  const aberto = await abrirDetalhe(page, { servico: 'certidao', protocolo: P85 });

  assert.equal(aberto.id_pedido, ID85);
  assert.deepEqual(rastro.cliques, ['#btnFiltrar']);
});

test('pedido ausente com a grade presente, mesmo depois do filtro: VAZIO (e o filtro foi usado)', async () => {
  const { page, rastro } = portalFalso({ padrao: semPedido(lista, P85), filtrada: soCabecalho(lista) });

  const aberto = await abrirDetalhe(page, { servico: 'certidao', protocolo: P85 });

  assert.equal(aberto.estado, ESTADO.VAZIO);
  assert.equal(aberto.id_pedido, undefined);
  assert.equal(aberto.tabelas, undefined);
  assert.equal(rastro.digitado, P85);
  assert.deepEqual(rastro.cliques, ['#btnFiltrar']);
  assert.deepEqual(rastro.visitas, [URL_LISTA], 'sem pedido não há detalhe para abrir');
});

test('filtro que não foi aplicado (a lista segue com outros pedidos) NÃO prova ausência: falha alto', async () => {
  const { page } = portalFalso({ padrao: semPedido(lista, P85), filtrada: semPedido(lista, P85) });

  await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), formaInesperada);
});

test('grade ausente na lista: SELETOR_AUSENTE, sem filtrar e sem abrir detalhe', async () => {
  for (const padrao of [MENU, [], detalhe85]) {
    const { page, rastro } = portalFalso({ padrao });

    await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), seletorAusente);
    assert.deepEqual(rastro.visitas, [URL_LISTA]);
    assert.equal(rastro.digitado, '');
    assert.deepEqual(rastro.cliques, []);
  }
});

test('grade ausente depois do filtro: SELETOR_AUSENTE, nunca VAZIO', async () => {
  const { page } = portalFalso({ padrao: semPedido(lista, P85), filtrada: MENU });

  await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), seletorAusente);
});

test('sem o filtro por número na tela, não dá para provar ausência: SELETOR_AUSENTE', async () => {
  for (const faltando of [{ campo: false }, { botao: false }]) {
    const { page, rastro } = portalFalso({ padrao: semPedido(lista, P85), filtrada: soCabecalho(lista), ...faltando });

    await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), seletorAusente, JSON.stringify(faltando));
    assert.equal(rastro.digitado, '', 'não digita se não pode submeter');
    assert.deepEqual(rastro.cliques, []);
  }
});

test('#lblNumeroPedido ausente: SELETOR_AUSENTE', async () => {
  const { page } = portalFalso({ detalhes: { [ID85]: { numero: null, tabelas: detalhe85 } } });

  await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), seletorAusente);
});

test('#lblNumeroPedido de OUTRO pedido: FORMA_INESPERADA, e os anexos dele não saem', async () => {
  const { page } = portalFalso({ detalhes: { [ID85]: { numero: P87, tabelas: detalhe87 } } });

  await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), formaInesperada);
  await assert.rejects(listar(page, { servico: 'certidao', protocolo: P85 }), formaInesperada);
});

test('o protocolo confere com o #lblNumeroPedido sem diferenciar maiúscula, e a resposta traz o da tela', async () => {
  const { page } = portalFalso();

  const aberto = await abrirDetalhe(page, { servico: 'certidao', protocolo: P85.toLowerCase() });

  assert.equal(aberto.id_pedido, ID85);
  assert.equal(aberto.numero_pedido, P85);
});

test('detalhe sem a grade de anexos: SELETOR_AUSENTE (tela mudou), nunca "sem anexo"', async () => {
  for (const tabelas of [[], MENU, detalhe85.slice(1), lista]) {
    const { page } = portalFalso({ detalhes: { [ID85]: { numero: P85, tabelas } } });

    await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), seletorAusente);
  }
});

test('sessão caída em qualquer passo (lista, filtro, detalhe) é SESSAO_EXPIRADA', async () => {
  const casos = [
    { login: { lista: true } },
    { login: { filtro: true }, padrao: semPedido(lista, P85), filtrada: soPedido(lista, P85) },
    { login: { detalhe: true } },
  ];
  for (const caso of casos) {
    const { page } = portalFalso(caso);

    await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), sessaoExpirada, JSON.stringify(caso.login));
  }
});

test('login na lista para antes de ler a grade ou filtrar', async () => {
  const { page, rastro } = portalFalso({ login: { lista: true }, padrao: semPedido(lista, P85) });

  await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), sessaoExpirada);
  assert.deepEqual(rastro.visitas, [URL_LISTA]);
  assert.deepEqual(rastro.cliques, []);
});

test('resposta HTTP não-ok em qualquer navegação: SELETOR_AUSENTE', async () => {
  const casos = [
    { status: { [URL_LISTA]: 500 } },
    { status: { [urlDetalhe(ID85)]: 503 } },
    { statusDoFiltro: 500, padrao: semPedido(lista, P85), filtrada: soPedido(lista, P85) },
  ];
  for (const caso of casos) {
    const { page } = portalFalso(caso);

    await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), seletorAusente, JSON.stringify(caso));
  }
});

test('cada navegação leva espera até networkidle2 e um teto de tempo finito', async () => {
  const { page, rastro } = portalFalso({ padrao: semPedido(lista, P85), filtrada: soPedido(lista, P85) });

  await abrirDetalhe(page, { servico: 'certidao', protocolo: P85 });

  for (const opcoes of [...rastro.opcoes, ...rastro.navegacoesDoFiltro]) {
    assert.equal(opcoes.waitUntil, 'networkidle2');
    assert.ok(Number.isFinite(opcoes.timeout) && opcoes.timeout > 0 && opcoes.timeout <= 60000, JSON.stringify(opcoes));
  }
  assert.equal(rastro.opcoes.length, 2);
});

test('protocolo fora do formato do portal, ou serviço sem detalhe mapeado, nem abre a página', async () => {
  const recusados = [
    ['certidao', ''],
    ['certidao', '   '],
    ['certidao', null],
    ['certidao', undefined],
    ['certidao', 42],
    ['certidao', 'P123'],
    ['certidao', 'PPP26100250427D'],
    ['certidao', '26100250427D'],
    ['certidao', 'P26100250427DD'],
    ['certidao', '../../etc/passwd'],
    ['certidao', `${P85}/../x`],
    ['certidao', `${P85}\n`],
    ['certidao', ` ${P85}`],
    ['certidao', `${P85}&x=1`],
    ['vm', P85], // a VM não tem detalhe mapeado: de outro robô
    ['constructor', P85],
    ['__proto__', P85],
    [undefined, P85],
  ];
  for (const [servico, protocolo] of recusados) {
    const { page, rastro } = portalFalso();

    await assert.rejects(abrirDetalhe(page, { servico, protocolo }), formaInesperada, `${servico} / ${JSON.stringify(protocolo)}`);
    await assert.rejects(listar(page, { servico, protocolo }), formaInesperada, `listar ${servico} / ${JSON.stringify(protocolo)}`);
    assert.deepEqual(rastro.visitas, [], `${servico} / ${JSON.stringify(protocolo)}`);
  }
});

test('protocolo com formatos reais do portal passa na validação (P…, S…, 1 ou 2 letras)', async () => {
  for (const protocolo of ['P26100250427D', 'S26100270024D', 'P2610025042', 'AB26100250427']) {
    const { page, rastro } = portalFalso({ padrao: MENU });

    await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo }), seletorAusente, protocolo);
    assert.deepEqual(rastro.visitas, [URL_LISTA], protocolo); // passou da validação e foi até a lista
  }
});

test('linha do protocolo sem IDPedido legível, ou com dois ids: falha alto, não vira VAZIO nem chuta', async () => {
  const semId = gradeDePedidos(linhaDePedido({ protocolo: P85 }));
  const doisIds = gradeDePedidos(
    linhaDePedido({ protocolo: P85, abrir: ['javascript:fncDetalhes("45468045")'] }),
    linhaDePedido({ protocolo: P85, abrir: ['javascript:fncDetalhes("45496115")'] }),
  );
  for (const padrao of [semId, doisIds]) {
    const { page, rastro } = portalFalso({ padrao });

    await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), formaInesperada);
    assert.deepEqual(rastro.visitas, [URL_LISTA], 'não abre detalhe nenhum');
    assert.deepEqual(rastro.cliques, [], 'o pedido está na tela: filtrar não ajudaria');
  }
});

test('a mesma linha repetida na lista (mesmo id) não é ambiguidade', async () => {
  const repetida = gradeDePedidos(
    linhaDePedido({ protocolo: P85, abrir: ['javascript:fncDetalhes("45468045")'] }),
    linhaDePedido({ protocolo: P85, abrir: ['javascript:fncDetalhes("45468045")'] }),
  );
  const { page } = portalFalso({ padrao: repetida });

  assert.equal((await abrirDetalhe(page, { servico: 'certidao', protocolo: P85 })).id_pedido, ID85);
});

// ---------------------------------------------------------------------------------------------
// listar: o contrato que o provider consome
// ---------------------------------------------------------------------------------------------

test('listar o #85: pedido, id_pedido e os DOIS anexos com a chave de cada um', async () => {
  const { page } = portalFalso();

  const r = await listar(page, { servico: 'certidao', protocolo: P85 });

  assert.equal(r.estado, ESTADO.SUCESSO);
  assert.equal(r.servico, 'certidao');
  assert.ok(Number.isInteger(r.duracao_ms) && r.duracao_ms >= 0);
  assert.equal(r.pedidos.length, 1);
  assert.equal(r.pedidos[0].numero_pedido, P85);
  assert.equal(r.pedidos[0].id_pedido, ID85);
  assert.deepEqual(r.pedidos[0].itens, normalizarListagem('certidao', detalhe85, P85)[0].itens);
  assert.deepEqual(anexosDoPedido(r.pedidos, P85), ['RedigidoA1', 'RedigidoB2']);
  assert.deepEqual(Object.keys(r).sort(), ['duracao_ms', 'estado', 'pedidos', 'servico']);
  assert.deepEqual(Object.keys(r.pedidos[0]).sort(), ['id_pedido', 'itens', 'numero_pedido']);
});

test('listar o #87 traz só o anexo do #87', async () => {
  const { page } = portalFalso();

  const r = await listar(page, { servico: 'certidao', protocolo: P87 });

  assert.equal(r.pedidos[0].id_pedido, ID87);
  assert.deepEqual(anexosDoPedido(r.pedidos, P87), ['RedigidoC3']);
  assert.deepEqual(anexosDoPedido(r.pedidos, P85), []);
});

test('listar na ordem invertida da tela entrega os mesmos anexos', async () => {
  const { page } = portalFalso({ detalhes: { [ID85]: { numero: P85, tabelas: invertida(detalhe85) } } });

  const r = await listar(page, { servico: 'certidao', protocolo: P85 });

  assert.deepEqual(anexosDoPedido(r.pedidos, P85), ['RedigidoA1', 'RedigidoB2']);
});

test('pedido achado sem nenhum anexo: SUCESSO com itens vazios ("em aberto" para o provider)', async () => {
  const { page } = portalFalso({ detalhes: { [ID85]: { numero: P85, tabelas: soCabecalho(detalhe85) } } });

  const r = await listar(page, { servico: 'certidao', protocolo: P85 });

  assert.equal(r.estado, ESTADO.SUCESSO);
  assert.deepEqual(r.pedidos, [{ numero_pedido: P85, id_pedido: ID85, itens: [] }]);
});

test('pedido que a lista (e o filtro) não têm: VAZIO com pedidos vazio', async () => {
  const { page } = portalFalso({ padrao: semPedido(lista, P85), filtrada: soCabecalho(lista) });

  const r = await listar(page, { servico: 'certidao', protocolo: P85 });

  assert.equal(r.estado, ESTADO.VAZIO);
  assert.equal(r.servico, 'certidao');
  assert.deepEqual(r.pedidos, []);
  assert.ok(Number.isInteger(r.duracao_ms) && r.duracao_ms >= 0);
});

test('listar achando o pedido pelo filtro devolve o mesmo que pela página padrão', async () => {
  const pelaPadrao = await listar(portalFalso().page, { servico: 'certidao', protocolo: P85 });
  const pelaBusca = await listar(portalFalso({ padrao: semPedido(lista, P85), filtrada: soPedido(lista, P85) }).page, {
    servico: 'certidao',
    protocolo: P85,
  });

  assert.deepEqual(pelaBusca.pedidos, pelaPadrao.pedidos);
});

// ---------------------------------------------------------------------------------------------
// Rodada de correção 1: "vazio" e "sem anexo" só com prova
//
// Linha que o robô não leu (grade da lista ou do detalhe) e link de download com chave recusada
// saíam iguais a "pedido inexistente" / "ainda sem anexo". Aqui cada um vira FORMA_INESPERADA.
// ---------------------------------------------------------------------------------------------

const fncDetalhes = (id) => `javascript:fncDetalhes("${id}")`;
// 7 células sob o cabeçalho de 8: o robô não a lê, e não pode concluir nada sobre ela.
const linhaEstreita = (protocolo = P85) => ({
  celulas: linhaDePedido({ protocolo, abrir: [fncDetalhes(ID85)] }).celulas.slice(0, -1),
});
// 8 células, mas o Protocolo vazio.
const linhaSemProtocolo = () => linhaDePedido({ protocolo: '', abrir: [fncDetalhes(ID85)] });
// 1 célula (colspan): aviso ou espaçador, a única que se ignora sem leitura.
const linhaDeAviso = (texto = 'Nenhum registro encontrado') => ({ celulas: [celula(texto)] });

test('contarLinhasDaLista conta as linhas de dados (2+ células) da grade da lista, e só dela', () => {
  assert.equal(contarLinhasDaLista(lista), 2);
  assert.equal(contarLinhasDaLista(gradeDePedidos(linhaEstreita())), 1);
  assert.equal(contarLinhasDaLista(gradeDePedidos(linhaSemProtocolo())), 1);
  assert.equal(contarLinhasDaLista(gradeDePedidos(linhaEstreita(), linhaDeAviso())), 1, 'linha de 1 célula não conta');
  assert.equal(contarLinhasDaLista(soCabecalho(lista)), 0);
  assert.equal(contarLinhasDaLista(MENU), 0);
  assert.equal(contarLinhasDaLista(null), 0);
  assert.equal(contarLinhasDaLista(detalhe85), 0, 'a grade do detalhe não é a da lista');

  // O que `normalizarPedidos` reconhece nunca passa do contado; quando fica abaixo, há linha engolida.
  assert.equal(normalizarPedidos(lista).length, contarLinhasDaLista(lista));
  for (const tabelas of [gradeDePedidos(linhaEstreita()), gradeDePedidos(linhaSemProtocolo(), linhaDePedido())]) {
    assert.ok(normalizarPedidos(tabelas).length < contarLinhasDaLista(tabelas));
  }
});

test('lista com linha ilegível (7 células sob o cabeçalho de 8, ou Protocolo vazio): FORMA_INESPERADA na página padrão, nunca VAZIO', async () => {
  for (const linha of [linhaEstreita(), linhaSemProtocolo()]) {
    for (const executar of [abrirDetalhe, listar]) {
      const { page, rastro } = portalFalso({ padrao: gradeDePedidos(linha), filtrada: soCabecalho(lista) });

      await assert.rejects(
        executar(page, { servico: 'certidao', protocolo: P85 }),
        (e) => formaInesperada(e) && /página padrão/.test(e.message) && /1 linha\(s\) de dados e só 0 /.test(e.message),
        executar.name,
      );
      assert.deepEqual(rastro.visitas, [URL_LISTA], 'não filtra nem abre detalhe sobre uma lista que não leu');
      assert.deepEqual(rastro.cliques, []);
    }
  }
});

test('lista filtrada com linha ilegível: FORMA_INESPERADA, nunca VAZIO (e o filtro chegou a rodar)', async () => {
  for (const linha of [linhaEstreita(), linhaSemProtocolo()]) {
    for (const executar of [abrirDetalhe, listar]) {
      const { page, rastro } = portalFalso({ padrao: semPedido(lista, P85), filtrada: gradeDePedidos(linha) });

      await assert.rejects(
        executar(page, { servico: 'certidao', protocolo: P85 }),
        (e) => formaInesperada(e) && /depois do filtro/.test(e.message),
        executar.name,
      );
      assert.deepEqual(rastro.cliques, ['#btnFiltrar']);
      assert.deepEqual(rastro.visitas, [URL_LISTA], 'sem prova de ausência nem pedido: não abre detalhe');
    }
  }
});

test('linha ilegível bloqueia mesmo com o protocolo entre as linhas legíveis: o layout mudou, falha alto', async () => {
  const padrao = gradeDePedidos(linhaDePedido({ protocolo: P85, abrir: [fncDetalhes(ID85)] }), linhaEstreita(P87));
  const { page, rastro } = portalFalso({ padrao });

  await assert.rejects(abrirDetalhe(page, { servico: 'certidao', protocolo: P85 }), formaInesperada);
  assert.deepEqual(rastro.visitas, [URL_LISTA], 'não abre detalhe nenhum');
});

test('linha de 1 célula (aviso, espaçador) é tolerada: a lista filtrada só com ela segue sendo VAZIO', async () => {
  const vazia = portalFalso({ padrao: semPedido(lista, P85), filtrada: gradeDePedidos(linhaDeAviso()) });
  const aberto = await abrirDetalhe(vazia.page, { servico: 'certidao', protocolo: P85 });
  assert.equal(aberto.estado, ESTADO.VAZIO);
  assert.equal(aberto.linhas_filtro, 0);

  const comAviso = portalFalso({
    padrao: gradeDePedidos(linhaDeAviso(), linhaDePedido({ protocolo: P85, abrir: [fncDetalhes(ID85)] })),
  });
  assert.equal((await abrirDetalhe(comAviso.page, { servico: 'certidao', protocolo: P85 })).id_pedido, ID85);
});

test('grade só com o cabeçalho continua sendo a prova do VAZIO (na página padrão e depois do filtro)', async () => {
  const { page, rastro } = portalFalso({ padrao: soCabecalho(lista), filtrada: soCabecalho(lista) });

  const r = await listar(page, { servico: 'certidao', protocolo: P85 });

  assert.equal(r.estado, ESTADO.VAZIO);
  assert.deepEqual(r.pedidos, []);
  assert.deepEqual(rastro.cliques, ['#btnFiltrar']);
});

// ---- link de download com chave recusada ----

const BASE_DOWNLOAD = '../Downloads/DownloadAnexosPedidos.aspx';
const gradeComDownload = (...hrefs) => gradeDeAnexos(...hrefs.map((href) => linhaDeAnexo({ download: [href] })));
const detalheCom = (tabelas) => ({ [ID85]: { numero: P85, tabelas } });
// [href, ...valores que NÃO podem aparecer em mensagem nem em motivo]
const RECUSADAS = [
  [`${BASE_DOWNLOAD}?c=Abc$123Def`, 'Abc$123Def'],
  [`${BASE_DOWNLOAD}?c=Abc%20123Def`, 'Abc%20123Def'],
  [`${BASE_DOWNLOAD}?c=abcde`, 'abcde'],
  [`${BASE_DOWNLOAD}?c=ABCDEFGHIJKLMNOPQRSTU`, 'ABCDEFGHIJKLMNOPQRSTU'],
  [`${BASE_DOWNLOAD}?c=Abc123Def4/../x`, 'Abc123Def4/../x'],
  [`${BASE_DOWNLOAD}?c=Abc123Def4&c=Xyz789Uvw0`, 'Abc123Def4', 'Xyz789Uvw0'],
  [`${BASE_DOWNLOAD}?c=&c=Abc123Def4`, 'Abc123Def4'],
];

test('linksDeDownloadRecusados acusa o link de download com c= não vazio que a chave recusa, sem o valor', () => {
  assert.deepEqual(linksDeDownloadRecusados('certidao', detalhe85), []);
  assert.deepEqual(linksDeDownloadRecusados('certidao', detalhe87), []);

  for (const [href, ...valores] of RECUSADAS) {
    const recusados = linksDeDownloadRecusados('certidao', gradeComDownload(href));
    assert.equal(recusados.length, 1, href);
    assert.equal(recusados[0].protocolo, 'S26100270024D');
    assert.equal(typeof recusados[0].motivo, 'string');
    for (const valor of valores) assert.ok(!JSON.stringify(recusados).includes(valor), `${href}: o motivo vazou o valor`);
  }

  const motivo = (href) => linksDeDownloadRecusados('certidao', gradeComDownload(href))[0].motivo;
  assert.match(motivo(`${BASE_DOWNLOAD}?c=Abc$123Def`), /caractere fora de \[A-Za-z0-9\]/);
  assert.match(motivo(`${BASE_DOWNLOAD}?c=abcde`), /5 caractere\(s\), fora de 6 a 20/);
  assert.match(motivo(`${BASE_DOWNLOAD}?c=Abc123Def4&c=Xyz789Uvw0`), /repetido/);
});

test('linksDeDownloadRecusados deixa passar o que é "ainda sem chave" ou não é link de download', () => {
  const toleradas = [
    `${BASE_DOWNLOAD}?c=`, // c= vazio
    `${BASE_DOWNLOAD}?c`,
    BASE_DOWNLOAD,
    `${BASE_DOWNLOAD}?id=1`, // sem c
    '../Downloads/OutraCoisa.aspx?c=Abc$123Def', // outro arquivo
    'javascript:alertaMatricula("Abc$123Def", "");',
    '#',
    `${BASE_DOWNLOAD}?c=Abc123Def4`, // chave boa
  ];
  for (const href of toleradas) assert.deepEqual(linksDeDownloadRecusados('certidao', gradeComDownload(href)), [], href);

  // Só a coluna Download conta.
  const naVisualizar = linhaDeAnexo({ visualizar: [`${BASE_DOWNLOAD}?c=Abc$123Def`], download: [`${BASE_DOWNLOAD}?c=Abc123Def4`] });
  assert.deepEqual(linksDeDownloadRecusados('certidao', gradeDeAnexos(naVisualizar)), []);

  assert.deepEqual(linksDeDownloadRecusados('certidao', null), []);
  assert.deepEqual(linksDeDownloadRecusados('certidao', MENU), []);
  assert.throws(() => linksDeDownloadRecusados('vm', detalhe85), formaInesperada);
});

test('link de download com chave recusada: FORMA_INESPERADA (não é "pedido sem anexo"), sem vazar o valor', async () => {
  for (const [href, ...valores] of RECUSADAS) {
    for (const executar of [abrirDetalhe, listar]) {
      const { page } = portalFalso({ detalhes: detalheCom(gradeComDownload(href)) });

      await assert.rejects(
        executar(page, { servico: 'certidao', protocolo: P85 }),
        (e) => {
          assert.ok(formaInesperada(e), `${executar.name} ${href}: ${e.codigo} ${e.message}`);
          assert.match(e.message, /S26100270024D/);
          for (const valor of valores) assert.ok(!e.message.includes(valor), `${href}: a mensagem vazou o valor`);
          return true;
        },
        `${executar.name} ${href}`,
      );
    }
  }
});

test('uma chave boa ao lado de um link recusado (mesma célula, ou outra linha) também falha', async () => {
  const mesmaCelula = gradeDeAnexos(
    linhaDeAnexo({ download: [`${BASE_DOWNLOAD}?c=Abc123Def4`, `${BASE_DOWNLOAD}?c=Abc$123Def`] }),
  );
  const outraLinha = gradeDeAnexos(
    linhaDeAnexo({ download: [`${BASE_DOWNLOAD}?c=Abc123Def4`] }),
    linhaDeAnexo({ download: [`${BASE_DOWNLOAD}?c=abcde`] }),
  );
  for (const tabelas of [mesmaCelula, outraLinha]) {
    const { page } = portalFalso({ detalhes: detalheCom(tabelas) });

    await assert.rejects(listar(page, { servico: 'certidao', protocolo: P85 }), formaInesperada);
  }
});

test('c= vazio (ou sem c) é "ainda sem chave": o item sai sem anexo e nada falha', async () => {
  for (const href of [`${BASE_DOWNLOAD}?c=`, `${BASE_DOWNLOAD}?c`, `${BASE_DOWNLOAD}?id=1`]) {
    const { page } = portalFalso({ detalhes: detalheCom(gradeComDownload(href)) });

    const r = await listar(page, { servico: 'certidao', protocolo: P85 });

    assert.equal(r.estado, ESTADO.SUCESSO, href);
    assert.equal(r.pedidos[0].itens.length, 1, href);
    assert.deepEqual([r.pedidos[0].itens[0].anexo_id, r.pedidos[0].itens[0].anexo_ids_candidatos], [null, []], href);
    assert.deepEqual(anexosDoPedido(r.pedidos, P85), [], href);
  }
});

// ---- o mesmo vale para a grade de anexos do detalhe ----

const linhaEstreitaDoDetalhe = () => ({
  celulas: linhaDeAnexo({ download: [`${BASE_DOWNLOAD}?c=Abc123Def4`] }).celulas.slice(0, -1),
});
const linhaBoaDoDetalhe = () => linhaDeAnexo({ download: [`${BASE_DOWNLOAD}?c=Abc123Def4`] });

test('contarLinhasDoDetalhe conta as linhas de dados (2+ células) da grade de anexos, e só dela', () => {
  assert.equal(contarLinhasDoDetalhe('certidao', detalhe85), 2);
  assert.equal(contarLinhasDoDetalhe('certidao', detalhe87), 1);
  assert.equal(contarLinhasDoDetalhe('certidao', soCabecalho(detalhe85)), 0);
  assert.equal(contarLinhasDoDetalhe('certidao', gradeDeAnexos(linhaBoaDoDetalhe(), linhaEstreitaDoDetalhe())), 2);
  assert.equal(contarLinhasDoDetalhe('certidao', gradeDeAnexos(linhaBoaDoDetalhe(), { celulas: [celula('Sem anexos')] })), 1);
  assert.equal(contarLinhasDoDetalhe('certidao', MENU), 0);
  assert.equal(contarLinhasDoDetalhe('certidao', null), 0);
  assert.equal(contarLinhasDoDetalhe('certidao', lista), 0, 'a grade da lista não é a do detalhe');
  assert.throws(() => contarLinhasDoDetalhe('vm', detalhe85), formaInesperada);

  // O que `normalizarListagem` reconhece nas fixtures reais é exatamente o que foi contado.
  assert.equal(normalizarListagem('certidao', detalhe85, P85)[0].itens.length, contarLinhasDoDetalhe('certidao', detalhe85));
  assert.equal(normalizarListagem('certidao', detalhe87, P87)[0].itens.length, contarLinhasDoDetalhe('certidao', detalhe87));
});

test('detalhe com linha que o robô não leu (7 células, ou 8 sem protocolo nem chave): FORMA_INESPERADA, não "sem anexo"', async () => {
  const casos = [
    gradeDeAnexos(linhaBoaDoDetalhe(), linhaEstreitaDoDetalhe()),
    gradeDeAnexos(linhaEstreitaDoDetalhe()),
    gradeDeAnexos(linhaBoaDoDetalhe(), linhaDeAnexo({ protocolo: '' })),
    gradeDeAnexos(linhaDeAnexo({ protocolo: '' })),
  ];
  for (const tabelas of casos) {
    for (const executar of [abrirDetalhe, listar]) {
      const { page } = portalFalso({ detalhes: detalheCom(tabelas) });

      await assert.rejects(
        executar(page, { servico: 'certidao', protocolo: P85 }),
        (e) => formaInesperada(e) && /grade de anexos tem \d+ linha\(s\) de dados e só \d+ /.test(e.message),
        executar.name,
      );
    }
  }
});

test('detalhe: linha de 1 célula (aviso) é tolerada, e a grade só com o cabeçalho segue sendo "sem anexo"', async () => {
  const aviso = { celulas: [celula('Nenhum anexo disponível')] };

  const comBoa = portalFalso({ detalhes: detalheCom(gradeDeAnexos(linhaBoaDoDetalhe(), aviso)) });
  assert.deepEqual(anexosDoPedido((await listar(comBoa.page, { servico: 'certidao', protocolo: P85 })).pedidos, P85), ['Abc123Def4']);

  const soAviso = portalFalso({ detalhes: detalheCom(gradeDeAnexos(aviso)) });
  const r = await listar(soAviso.page, { servico: 'certidao', protocolo: P85 });
  assert.equal(r.estado, ESTADO.SUCESSO);
  assert.deepEqual(r.pedidos, [{ numero_pedido: P85, id_pedido: ID85, itens: [] }]);
});

// ---- orçamento de tempo ----

const prazosDe = (rastro) => ({
  gotos: rastro.opcoes.map((o) => o.timeout),
  navegacoes: rastro.navegacoesDoFiltro.map((o) => o.timeout),
  invalidacoes: rastro.opcoesDaInvalidacao.map((o) => o.timeout),
});
const todos = (prazos) => [...prazos.gotos, ...prazos.navegacoes, ...prazos.invalidacoes];
const pelaBusca = () => portalFalso({ padrao: semPedido(lista, P85), filtrada: soPedido(lista, P85) });

test('sem orcamentoMs valem os tetos de sempre (60 s por página, 30 s no filtro, 4 s na invalidação)', async () => {
  for (const orcamentoMs of [undefined, null]) {
    const { page, rastro } = pelaBusca();

    await abrirDetalhe(page, { servico: 'certidao', protocolo: P85, orcamentoMs });

    assert.deepEqual(prazosDe(rastro), { gotos: [60000, 60000], navegacoes: [30000], invalidacoes: [4000] }, String(orcamentoMs));
  }
});

test('orcamentoMs limita o timeout de toda navegação e espera', async () => {
  const { page, rastro } = pelaBusca();

  await abrirDetalhe(page, { servico: 'certidao', protocolo: P85, orcamentoMs: 20000 });

  const prazos = prazosDe(rastro);
  assert.equal(todos(prazos).length, 4, 'duas páginas, a navegação do filtro e a espera da invalidação');
  for (const p of todos(prazos)) assert.ok(p > 0 && p <= 20000, `prazo ${p} fora de (0, 20000]`);
  // Encurtou de verdade (era 60 s) e não caiu para o piso: sobra quase tudo do orçamento no 1º passo.
  assert.ok(prazos.gotos[0] > 15000 && prazos.gotos[0] <= 20000, `1º goto: ${prazos.gotos[0]}`);
  assert.equal(prazos.invalidacoes[0], 4000, 'o teto da invalidação continua valendo quando cabe no orçamento');
});

test('orçamento menor que o piso de 5 s: o piso nunca passa do orçamento, e nenhum prazo é zero', async () => {
  const { page, rastro } = pelaBusca();

  await abrirDetalhe(page, { servico: 'certidao', protocolo: P85, orcamentoMs: 3000 });

  for (const p of todos(prazosDe(rastro))) assert.ok(p > 0 && p <= 3000, `prazo ${p} fora de (0, 3000]`);
});

test('orçamento esgotado impede a próxima navegação com TIMEOUT recuperável', async () => {
  const { page, rastro } = portalFalso({ latenciaMs: 15 });
  await assert.rejects(
    abrirDetalhe(page, { servico: 'certidao', protocolo: P85, orcamentoMs: 1 }),
    (e) => e.codigo === CODIGO.TIMEOUT && e.recuperavel,
  );
  assert.equal(todos(prazosDe(rastro)).length, 1, 'não abre o detalhe depois de esgotar o orçamento');
});

test('orçamento maior que o padrão não passa dos tetos de cada passo', async () => {
  const { page, rastro } = pelaBusca();

  await abrirDetalhe(page, { servico: 'certidao', protocolo: P85, orcamentoMs: 600000 });

  assert.deepEqual(prazosDe(rastro), { gotos: [60000, 60000], navegacoes: [30000], invalidacoes: [4000] });
});

test('listar repassa o orcamentoMs ao abrirDetalhe', async () => {
  const { page, rastro } = pelaBusca();

  await listar(page, { servico: 'certidao', protocolo: P85, orcamentoMs: 20000 });

  for (const p of todos(prazosDe(rastro))) assert.ok(p > 0 && p <= 20000, `prazo ${p} fora de (0, 20000]`);
});

test('orcamentoMs que não é um número maior que zero nem abre a página', async () => {
  for (const orcamentoMs of [0, -1, Number.NaN, Infinity, -Infinity, '30000', {}, [], true]) {
    for (const executar of [abrirDetalhe, listar]) {
      const { page, rastro } = portalFalso();

      await assert.rejects(
        executar(page, { servico: 'certidao', protocolo: P85, orcamentoMs }),
        formaInesperada,
        `${executar.name} ${String(orcamentoMs)}`,
      );
      assert.deepEqual(rastro.visitas, [], `${executar.name} ${String(orcamentoMs)}`);
    }
  }
});

// ---- higiene do filtro ----

test('o filtro limpa o campo antes de digitar e digita o protocolo em maiúsculas', async () => {
  const { page, rastro, elemento } = portalFalso({
    padrao: semPedido(lista, P85),
    filtrada: soPedido(lista, P85),
    textoNoCampo: 'P99999999999X', // busca anterior que a tela trouxe de volta
  });

  const aberto = await abrirDetalhe(page, { servico: 'certidao', protocolo: P85.toLowerCase() });

  assert.equal(aberto.id_pedido, ID85);
  assert.deepEqual(rastro.operacoes, ['limpar', 'esperar-invalidacao', `digitar:${P85}`, 'clicar']);
  assert.equal(elemento.value, P85, 'o campo leva SÓ o protocolo pedido, em maiúsculas');
});

test('limparCampo não depende de nada fora dela (roda serializada, dentro da página)', () => {
  const el = { value: 'sobra de uma busca anterior' };

  runInNewContext(`(${limparCampo.toString()})(el)`, { el });

  assert.equal(el.value, '');
});

// ---- rastro e log ----

test('abrirDetalhe devolve a via e o tempo de cada passo (null no passo que não rodou)', async () => {
  const padrao = await abrirDetalhe(portalFalso().page, { servico: 'certidao', protocolo: P85 });
  assert.equal(padrao.via, 'padrao');
  assert.equal(padrao.linhas_padrao, 2);
  assert.equal(padrao.linhas_filtro, null);
  assert.deepEqual(Object.keys(padrao.passos_ms), ['lista', 'filtro', 'detalhe']);
  assert.ok(Number.isInteger(padrao.passos_ms.lista) && padrao.passos_ms.lista >= 0);
  assert.equal(padrao.passos_ms.filtro, null);
  assert.ok(Number.isInteger(padrao.passos_ms.detalhe) && padrao.passos_ms.detalhe >= 0);

  const filtro = await abrirDetalhe(pelaBusca().page, { servico: 'certidao', protocolo: P85 });
  assert.equal(filtro.via, 'filtro');
  assert.equal(filtro.linhas_padrao, 1);
  assert.equal(filtro.linhas_filtro, 1);
  assert.ok(Number.isInteger(filtro.passos_ms.filtro) && filtro.passos_ms.filtro >= 0);

  const vazio = await abrirDetalhe(portalFalso({ padrao: semPedido(lista, P85), filtrada: soCabecalho(lista) }).page, {
    servico: 'certidao',
    protocolo: P85,
  });
  assert.equal(vazio.estado, ESTADO.VAZIO);
  assert.equal(vazio.via, 'filtro');
  assert.equal(vazio.linhas_filtro, 0);
  assert.equal(vazio.passos_ms.detalhe, null);
});

test('listar deixa UMA linha de log com a via e os milissegundos de cada passo', async () => {
  registros.length = 0;
  const { page } = portalFalso();

  const r = await listar(page, { servico: 'certidao', protocolo: P85 });

  assert.equal(registros.length, 1);
  const { mensagem, contexto } = registros[0];
  assert.equal(mensagem, 'listagem da certidão');
  assert.equal(contexto.protocolo, P85);
  assert.equal(contexto.estado, ESTADO.SUCESSO);
  assert.equal(contexto.via, 'padrao');
  assert.equal(contexto.id_pedido, ID85);
  assert.equal(contexto.itens, 2);
  assert.equal(contexto.anexos, 2);
  assert.equal(contexto.linhas_padrao, 2);
  assert.equal(contexto.linhas_filtro, null);
  assert.deepEqual(Object.keys(contexto.passos_ms), ['lista', 'filtro', 'detalhe']);
  assert.equal(contexto.passos_ms.filtro, null);
  assert.ok(Number.isInteger(contexto.passos_ms.lista) && Number.isInteger(contexto.passos_ms.detalhe));
  assert.equal(contexto.total_ms, r.duracao_ms);
  // A chave do anexo pode valer como link de acesso: nunca vai para o log.
  assert.doesNotMatch(JSON.stringify(registros), /Redigido/);
});

test('pelo filtro o log diz via filtro, quantas linhas cada tela mostrou e quanto durou o filtro', async () => {
  registros.length = 0;
  const { page } = pelaBusca();

  await listar(page, { servico: 'certidao', protocolo: P85 });

  assert.equal(registros.length, 1);
  const { contexto } = registros[0];
  assert.equal(contexto.via, 'filtro');
  assert.equal(contexto.linhas_padrao, 1);
  assert.equal(contexto.linhas_filtro, 1);
  assert.ok(Number.isInteger(contexto.passos_ms.filtro) && contexto.passos_ms.filtro >= 0);
});

test('VAZIO também deixa a linha de log: via filtro, grade filtrada sem linha, sem passo de detalhe', async () => {
  registros.length = 0;
  const { page } = portalFalso({ padrao: semPedido(lista, P85), filtrada: soCabecalho(lista) });

  const r = await listar(page, { servico: 'certidao', protocolo: P85 });

  assert.equal(r.estado, ESTADO.VAZIO);
  assert.equal(registros.length, 1);
  const { contexto } = registros[0];
  assert.equal(contexto.estado, ESTADO.VAZIO);
  assert.equal(contexto.via, 'filtro');
  assert.equal(contexto.linhas_filtro, 0);
  assert.equal(contexto.passos_ms.detalhe, null);
  assert.equal(contexto.total_ms, r.duracao_ms);
});

test('listagem que falha não deixa a linha de "concluída", e abrirDetalhe sozinho não registra nada', async () => {
  registros.length = 0;
  const { page } = portalFalso({ login: { lista: true } });
  await assert.rejects(listar(page, { servico: 'certidao', protocolo: P85 }), sessaoExpirada);
  assert.equal(registros.length, 0);

  await abrirDetalhe(portalFalso().page, { servico: 'certidao', protocolo: P85 });
  assert.equal(registros.length, 0);
});

// ---------------------------------------------------------------------------------------------
// A rota
// ---------------------------------------------------------------------------------------------

test('a rota da listagem restaura a sessão guardada, não passa pelo login e pode ser abandonada', async () => {
  const fonte = await readFile(new URL('../src/servidor.js', import.meta.url), 'utf8');
  const rota = fonte.match(/'POST \/onr\/certidao\/listagem': async \(corpo, req\) => \{[\s\S]*?\n {2}\},\n/);
  assert.ok(rota, 'a rota de listagem da certidão não foi encontrada em servidor.js');

  const codigo = rota[0]
    .split('\n')
    .filter((linha) => !linha.trim().startsWith('//'))
    .join('\n');

  assert.match(codigo, /await restaurarSessao\(page\)/);
  assert.doesNotMatch(codigo, /garantirSessao|importarSessao|manterSessao|conferirSessao/);
  assert.match(codigo, /emFila\(conta, 'ri-listagem'/);
  assert.match(codigo, /seNaoAbandonada\(req, 'ri-listagem'/);
  // O protocolo é obrigatório: vazio vai até a validação do robô e é recusado lá, nunca vira "tudo".
  assert.match(codigo, /listarRiDigital\(page, \{ servico: 'certidao', protocolo: String\(corpo\.protocolo \?\? ''\)\.trim\(\) \}\)/);
  assert.doesNotMatch(codigo, /\|\| null/);
  assert.match(fonte, /import \{ listar as listarRiDigital \} from '\.\/onr\/ridigital\/listagem\.js';/);
});
