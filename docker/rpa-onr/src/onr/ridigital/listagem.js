import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { log } from '../../log.js';
import { caiuNoLogin, urlDaPagina, urlDoDetalhe } from './paginas.js';
import { extrairTabelas } from './tabelas.js';

/**
 * Listagem dos anexos de UM pedido de certidão do RI Digital, em DOIS passos.
 * docs/provedores/onr/robos-matricula-certidao.md §3.1 (medido na F0, 2026-10-09)
 *
 * 1. LISTA `CertidaoDigital/lstPedidos.aspx`: uma linha por PEDIDO (Protocolo `P…`, Número Registral,
 *    Data, Status…). Nenhum anexo aqui. A linha só carrega o `IDPedido` interno
 *    (`javascript:fncDetalhes("45468045")` e `lstConsultaPedidos.aspx?IDPedido=45468045`).
 * 2. DETALHE `CertidaoDigital/lstConsultaPedidos.aspx?IDPedido=…`: o "Nº Pedido" está em
 *    `span#lblNumeroPedido` (fora das tabelas) e a grade tem uma linha por ANEXO.
 *
 * 🔴 O anexo é identificado por uma CHAVE alfanumérica opaca — o parâmetro `c` do link de Download
 * (`../Downloads/DownloadAnexosPedidos.aspx?c=<chave>`). Os números `52444573`/`52444574` do #85
 * NÃO estão na página: são o nome do arquivo que o download devolve. Procurar `\d{7,}` aqui nunca acha.
 * 🔴 A ordem das linhas na tela não diz qual anexo é o recibo e qual é a certidão: quem decide é a
 * prova no PDF (`prova.js`), por isso `anexosDoPedido` devolve as chaves ORDENADAS, nunca "a 1ª".
 * 🔴 A coluna "Documentos Fiscais" da lista abre a NFe e o recibo de custas: nunca é a certidão.
 * 🔴 "Pedido não existe" (VAZIO) e "pedido sem anexo" (`itens: []`, "em aberto" para o provider) só se
 * concluem sobre a grade LIDA INTEIRA. Linha com 2+ células que o robô não reconhece (mais estreita que
 * o cabeçalho, ou sem protocolo) e link de Download com chave RECUSADA são `FORMA_INESPERADA`: uma
 * linha engolida em silêncio vira "vazio" e o pedido pago some sem alarme. Linha de 1 célula é aviso
 * ou espaçador ("Nenhum registro") e continua tolerada; `c=` vazio é "ainda sem chave".
 *
 * É LEITURA pura (R$ 0): navega, filtra pelo número da própria tela e lê. Não pede e não paga.
 */

const limpo = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();
const semAcento = (s) => limpo(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
// "Status *": o asterisco remete a uma nota de rodapé da tela e não faz parte do nome da coluna.
const rotuloDe = (s) => semAcento(s).replace(/[\s*:.]+$/, '');

/**
 * Rótulos das colunas do DETALHE, sem acento e minúsculos: Detalhes · Protocolo · Cartório · Tipo de
 * Pesquisa · Status · Visualizar · Download · Mensagem (colados do portal em 2026-10-08 e confirmados
 * no detalhe de 2026-10-09). Só a certidão tem detalhe mapeado.
 */
export const CABECALHOS = {
  certidao: {
    protocolo: 'protocolo',
    cartorio: 'cartorio',
    tipo: 'tipo de pesquisa',
    status: 'status',
    download: 'download',
    mensagem: 'mensagem',
  },
};

/**
 * Rótulos das colunas da LISTA: Visualizar Certidão · Protocolo · Número Registral · Data · Status * ·
 * Pagamento · Documentos Fiscais · Mensagem. "Número Registral" é o que separa a lista do detalhe
 * (que também tem Protocolo e Status).
 */
const COLUNAS_DA_LISTA = {
  protocolo: 'protocolo',
  registral: 'numero registral',
  data: 'data',
  status: 'status',
};

/** Posição de cada coluna pelo cabeçalho (1ª linha). `null` se a tabela não tem as `exigidas`. */
const colunasDe = (tabela, rotulos, exigidas) => {
  const cabecalho = tabela?.linhas?.[0];
  if (!cabecalho) return null;

  const nomes = (cabecalho.celulas ?? []).map((c) => rotuloDe(c.texto));
  const col = Object.fromEntries(Object.entries(rotulos).map(([campo, rotulo]) => [campo, nomes.indexOf(rotulo)]));
  return exigidas.every((campo) => col[campo] >= 0) ? { col, largura: nomes.length } : null;
};

const temGrade = (tabelas, rotulos, exigidas) => (tabelas ?? []).some((t) => colunasDe(t, rotulos, exigidas) !== null);

const rotulosDe = (servico) => {
  // Chave PRÓPRIA: `CABECALHOS['constructor']` existe (herdado de Object) e não é serviço nenhum.
  if (!Object.hasOwn(CABECALHOS, servico)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `serviço sem listagem em dois passos: ${String(servico)}`);
  }
  return CABECALHOS[servico];
};

const campoDe = (celulas, indice) => (indice >= 0 ? limpo(celulas[indice]?.texto) || null : null);

/**
 * Linhas de dados (depois do cabeçalho) com 2+ células. Linha de 1 célula é aviso ou espaçador
 * ("Nenhum registro encontrado", colspan) e não é dado: é a única que se pode ignorar sem leitura.
 */
const linhasDeDados = (tabela) => (tabela?.linhas ?? []).slice(1).filter((l) => (l?.celulas?.length ?? 0) >= 2);

// ---------------------------------------------------------------------------------------------
// Passo 1 — a lista de pedidos
// ---------------------------------------------------------------------------------------------

// Só estes dois atalhos da linha levam ao detalhe (6 a 10 dígitos, como `urlDoDetalhe` exige). O
// `fncDetalhes("S…")` do DETALHE leva o protocolo da solicitação, e o `doc('P…,0,,<id>')` dos
// Documentos Fiscais abre o recibo de custas: nenhum dos dois é fonte de IDPedido.
const ID_NO_FNCDETALHES = /fncDetalhes\(\s*["'](\d{6,10})["']\s*\)/g;
const ID_NO_LINK = /[?&]IDPedido=(\d{6,10})(?![0-9A-Za-z])/gi;

const idsDoPedido = (celulas) => {
  const ids = new Set();
  for (const celula of celulas) {
    for (const acao of celula?.acoes ?? []) {
      for (const atributo of [acao?.atributos?.href, acao?.atributos?.onclick]) {
        for (const padrao of [ID_NO_FNCDETALHES, ID_NO_LINK]) {
          for (const m of String(atributo ?? '').matchAll(padrao)) ids.add(m[1]);
        }
      }
    }
  }
  return ids;
};

/**
 * Uma linha da grade da lista = um pedido: `[{ numero_pedido, id_pedido, data, status_origem }]`.
 * `id_pedido` só quando a linha dá UMA resposta (0 ou 2 ids diferentes = null): linha com protocolo e
 * sem IDPedido legível continua sendo linha, para quem a achou poder falar alto em vez de dizer
 * "não existe". Tabela sem as colunas da lista (menu, detalhe, devolução) é ignorada.
 */
export const normalizarPedidos = (tabelas) => {
  const pedidos = [];
  for (const tabela of tabelas ?? []) {
    const colunas = colunasDe(tabela, COLUNAS_DA_LISTA, ['protocolo', 'registral']);
    if (!colunas) continue;

    const { col, largura } = colunas;
    for (const { celulas: c = [] } of tabela.linhas.slice(1)) {
      if (c.length < largura) continue;

      const numero = limpo(c[col.protocolo]?.texto);
      if (!numero) continue;

      const ids = idsDoPedido(c);
      pedidos.push({
        numero_pedido: numero,
        id_pedido: ids.size === 1 ? [...ids][0] : null,
        data: campoDe(c, col.data),
        status_origem: campoDe(c, col.status),
      });
    }
  }
  return pedidos;
};

/**
 * Quantas linhas de dados (2+ células) a grade da lista tem — o que `normalizarPedidos` TEM de ter
 * reconhecido. Se ele devolve menos, alguma linha foi engolida (mais estreita que o cabeçalho, ou sem
 * protocolo), e ausência do pedido não se prova sobre linha que ninguém leu.
 */
export const contarLinhasDaLista = (tabelas) =>
  (tabelas ?? []).reduce(
    (n, tabela) => n + (colunasDe(tabela, COLUNAS_DA_LISTA, ['protocolo', 'registral']) ? linhasDeDados(tabela).length : 0),
    0,
  );

// ---------------------------------------------------------------------------------------------
// Passo 2 — o detalhe do pedido: um item por anexo
// ---------------------------------------------------------------------------------------------

/** A chave do anexo: opaca, 10 caracteres hoje, e nunca algo que entre em caminho ou em URL sem filtro. */
export const CHAVE_ANEXO = /^[A-Za-z0-9]{6,20}$/;
const ARQUIVO_DE_DOWNLOAD = /^downloadanexospedidos\.aspx$/i;

/**
 * Lê um link de download por ANÁLISE da URL, não por busca de trecho. `null` se não é um link para
 * `DownloadAnexosPedidos.aspx` (outro arquivo, `javascript:`, href ilegível). Senão devolve os valores
 * CRUS de cada `c=` e a `chave`, que só existe com UM `c=` cujo valor cru é uma chave válida.
 */
const analisarLinkDeDownload = (href) => {
  if (typeof href !== 'string') return null;

  let url;
  try {
    // A base só resolve os `../Downloads/…` relativos; a chave não depende do domínio.
    url = new URL(href, 'https://ridigital.org.br/CertidaoDigital/lstConsultaPedidos.aspx');
  } catch {
    return null;
  }
  if (!/^https?:$/.test(url.protocol)) return null;
  if (!ARQUIVO_DE_DOWNLOAD.test(url.pathname.split('/').pop())) return null;

  const valores = url.search
    .slice(1)
    .split('&')
    .flatMap((par) => {
      const igual = par.indexOf('=');
      const nome = igual < 0 ? par : par.slice(0, igual);
      return /^c$/i.test(nome) ? [igual < 0 ? '' : par.slice(igual + 1)] : [];
    });

  return { valores, chave: valores.length === 1 && CHAVE_ANEXO.test(valores[0]) ? valores[0] : null };
};

/**
 * A chave de um link de download: o arquivo tem de ser `DownloadAnexosPedidos.aspx` e a consulta tem
 * de ter UM `c=` cujo valor CRU é uma chave válida. Percent-encoding, valor vazio, `c` repetido, outro
 * parâmetro que só termina em c (`abc=`) e o link `javascript:alertaMatricula("<chave>", "")` do
 * Visualizar não são chave.
 */
export const chaveDoLink = (href) => analisarLinkDeDownload(href)?.chave ?? null;

/** Por que o `c=` foi recusado, SEM o valor: a chave pode valer como link de acesso e não vai para log. */
const motivoDaRecusa = (valores) => {
  if (valores.length > 1) return 'c= repetido no mesmo link';
  if (!/^[A-Za-z0-9]*$/.test(valores[0])) return 'c= com caractere fora de [A-Za-z0-9]';
  return `c= com ${valores[0].length} caractere(s), fora de 6 a 20`;
};

/**
 * Uma linha da grade do DETALHE = um anexo. `anexo_ids_candidatos` são as chaves válidas dos links da
 * coluna Download; `anexo_id` só quando há exatamente uma (duas na mesma célula não se escolhe). Chave
 * só no Visualizar, sem link de Download, não vira anexo. O `numero_pedido` é o do `#lblNumeroPedido`
 * (passado por quem leu a tela), nunca deduzido da tabela.
 *
 * Devolve `[]` quando nenhuma linha serve (pedido ainda sem anexo, tela de outro assunto).
 */
export const normalizarListagem = (servico, tabelas, numeroPedido = null) => {
  const rotulos = rotulosDe(servico);

  const itens = [];
  for (const tabela of tabelas ?? []) {
    const colunas = colunasDe(tabela, rotulos, ['protocolo', 'download']);
    if (!colunas) continue;

    const { col, largura } = colunas;
    for (const { celulas: c = [] } of tabela.linhas.slice(1)) {
      if (c.length < largura) continue;

      const candidatos = [
        ...new Set((c[col.download]?.acoes ?? []).map((a) => chaveDoLink(a?.atributos?.href)).filter(Boolean)),
      ];
      const item = {
        protocolo: campoDe(c, col.protocolo),
        cartorio: campoDe(c, col.cartorio),
        tipo: campoDe(c, col.tipo),
        status_origem: campoDe(c, col.status),
        mensagem: campoDe(c, col.mensagem),
        anexo_id: candidatos.length === 1 ? candidatos[0] : null,
        anexo_ids_candidatos: candidatos,
      };
      // Linha que não diz protocolo nem tem chave não é item (espaçador, rodapé).
      if (item.protocolo === null && candidatos.length === 0) continue;
      itens.push(item);
    }
  }

  return itens.length ? [{ numero_pedido: limpo(numeroPedido) || null, itens }] : [];
};

/**
 * Links de Download que o portal OFERECEU e cuja chave `normalizarListagem` não aceitou: link para
 * `DownloadAnexosPedidos.aspx` na coluna Download com um `c=` NÃO vazio que `chaveDoLink` recusa
 * (caractere fora de [A-Za-z0-9], tamanho fora de 6 a 20, percent-encoding, `c` repetido). Sem isto a
 * linha sai com `anexo_id: null` e `anexo_ids_candidatos: []`, igual a "ainda sem link", e o provider
 * deixa o pedido "em aberto" para sempre. Fora daqui, de propósito: `c=` vazio (ou sem `c`), que é
 * "ainda sem chave"; link para outro arquivo ou `javascript:`; qualquer link fora da coluna Download.
 *
 * Devolve `[{ protocolo, motivo }]` (o `motivo` nunca traz o valor recusado). Linha mais estreita que o
 * cabeçalho não é examinada aqui: `contarLinhasDoDetalhe` a acusa.
 */
export const linksDeDownloadRecusados = (servico, tabelas) => {
  const rotulos = rotulosDe(servico);

  const recusados = [];
  for (const tabela of tabelas ?? []) {
    const colunas = colunasDe(tabela, rotulos, ['protocolo', 'download']);
    if (!colunas) continue;

    const { col, largura } = colunas;
    for (const { celulas: c = [] } of tabela.linhas.slice(1)) {
      if (c.length < largura) continue;

      for (const acao of c[col.download]?.acoes ?? []) {
        const analise = analisarLinkDeDownload(acao?.atributos?.href);
        if (analise && analise.chave === null && analise.valores.some((v) => v !== '')) {
          recusados.push({ protocolo: campoDe(c, col.protocolo), motivo: motivoDaRecusa(analise.valores) });
        }
      }
    }
  }
  return recusados;
};

/**
 * Quantas linhas de dados (2+ células) a grade de anexos do detalhe tem — o que `normalizarListagem`
 * TEM de ter reconhecido como item. Menos que isso = linha engolida (mais estreita que o cabeçalho, ou
 * sem protocolo e sem chave), e "pedido sem anexo" não se afirma sobre linha que ninguém leu.
 */
export const contarLinhasDoDetalhe = (servico, tabelas) => {
  const rotulos = rotulosDe(servico);
  return (tabelas ?? []).reduce(
    (n, tabela) => n + (colunasDe(tabela, rotulos, ['protocolo', 'download']) ? linhasDeDados(tabela).length : 0),
    0,
  );
};

const mesmoProtocolo = (a, b) => {
  const x = limpo(a).toUpperCase();
  return x !== '' && x === limpo(b).toUpperCase();
};

/** Chaves dos anexos de UM pedido, únicas e ORDENADAS: a ordem da tela não significa nada. */
export const anexosDoPedido = (pedidos, numeroPedido) => {
  const chaves = (pedidos ?? [])
    .filter((p) => mesmoProtocolo(p?.numero_pedido, numeroPedido))
    .flatMap((p) => (p.itens ?? []).map((i) => i.anexo_id));
  return [...new Set(chaves.filter(Boolean))].sort();
};

/**
 * Roda DENTRO da página (`page.evaluate(lerNumeroDoPedido)`): o "Nº Pedido" do cabeçalho do detalhe
 * (`span#lblNumeroPedido`), ou `null` se o elemento não existe. Não pode referenciar nada de fora.
 */
export function lerNumeroDoPedido() {
  const el = document.querySelector('#lblNumeroPedido');
  return el ? String(el.textContent ?? '').replace(/\s+/g, ' ').trim() : null;
}

/**
 * Roda DENTRO da página (`campo.evaluate(limparCampo)`): zera o texto do campo de busca, sem disparar
 * evento. Não pode referenciar nada de fora.
 */
export function limparCampo(el) {
  el.value = '';
}

// ---------------------------------------------------------------------------------------------
// Navegação
// ---------------------------------------------------------------------------------------------

const PROTOCOLO = /^[A-Z]{1,2}\d{6,}[A-Z]?$/i;
const INVALIDACAO_DA_LISTA = /InvalidateMyLastListCache/i;

// Tempo. O orçamento TOTAL de uma leitura fica abaixo dos 90 s que o Laravel espera pela listagem
// (`rpa.onr.ri_listagem_timeout`): o nó não segura a fila serial da conta depois de o Laravel desistir.
// Quem tem mais a fazer depois (o download ainda baixa e lê o PDF) passa um `orcamentoMs` menor.
const ORCAMENTO_MS = 75000;
const PASSO_MAX_MS = 60000;
const FILTRO_MAX_MS = 30000;
const ESPERA_DA_INVALIDACAO_MS = 4000;

const exigirProtocolo = (protocolo) => {
  const p = String(protocolo ?? '');
  if (!PROTOCOLO.test(p)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `protocolo inválido: ${JSON.stringify(p.slice(0, 24))}`);
  }
  return p;
};

/** Sem `orcamentoMs` vale o de sempre. Informado, tem de ser um número de ms maior que zero. */
const orcamentoDe = (orcamentoMs) => {
  if (orcamentoMs === undefined || orcamentoMs === null) return ORCAMENTO_MS;
  if (typeof orcamentoMs !== 'number' || !Number.isFinite(orcamentoMs) || orcamentoMs <= 0) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `orcamentoMs inválido (milissegundos, maior que zero): ${String(orcamentoMs).slice(0, 24)}`,
    );
  }
  return orcamentoMs;
};

/** Orçamento esgotado falha antes do próximo passo; timeout zero desabilitaria o limite no Puppeteer. */
const prazo = (relogio, teto = PASSO_MAX_MS) => {
  const restante = relogio.orcamento - (Date.now() - relogio.inicio);
  if (restante <= 0) throw new FalhaRpa(CODIGO.TIMEOUT, 'orçamento da leitura da certidão esgotado', { recuperavel: true });
  return Math.min(teto, restante);
};

/**
 * Login primeiro (o portal manda para `Acesso.aspx` com 200, então só a URL denuncia), depois a
 * resposta HTTP. Sem resposta (`null`) não se julga aqui: a grade e o `#lblNumeroPedido` é que provam.
 */
const conferirTela = (page, resposta, tela) => {
  if (caiuNoLogin(page.url())) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, `${tela} do RI Digital mandou para o login`);
  }
  if (resposta && typeof resposta.ok === 'function' && !resposta.ok()) {
    const status = typeof resposta.status === 'function' ? resposta.status() : '?';
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `${tela} do RI Digital respondeu HTTP ${status}`);
  }
};

const navegar = async (page, url, tela, relogio) => {
  const resposta = await page.goto(url, { waitUntil: 'networkidle2', timeout: prazo(relogio) });
  conferirTela(page, resposta, tela);
};

/**
 * Pedidos da lista que está na tela (`etapa` diz qual: "página padrão" ou "depois do filtro", para a
 * mensagem). Sem a grade (cabeçalho) não há o que concluir: SELETOR_AUSENTE. Com a grade, TODA linha de
 * dados (2+ células) tem de ter sido reconhecida: linha engolida (mais estreita que o cabeçalho, ou
 * sem protocolo) é FORMA_INESPERADA, porque "o pedido não existe" não se prova sobre linha não lida.
 */
const lerPedidos = async (page, etapa) => {
  const tabelas = await page.evaluate(extrairTabelas);
  if (!temGrade(tabelas, COLUNAS_DA_LISTA, ['protocolo', 'registral'])) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `a grade de pedidos não apareceu na listagem do RI Digital (${etapa})`);
  }

  const pedidos = normalizarPedidos(tabelas);
  const linhas = contarLinhasDaLista(tabelas);
  if (linhas > pedidos.length) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `a grade de pedidos (${etapa}) tem ${linhas} linha(s) de dados e só ${pedidos.length} foi(ram) lida(s): o layout da lista mudou, e isso não prova que o pedido não existe`,
    );
  }
  return pedidos;
};

/**
 * Busca pelo número da própria tela ("Protocolo P:", `#txtNumero`, e `#btnFiltrar`, um postback do
 * `Form1`), para o pedido que a página padrão não mostra. Limpa o campo (a tela pode trazer o texto de
 * uma busca anterior) e digita de verdade o protocolo em maiúsculas, como o portal o escreve, e espera a
 * tela invalidar o cache da lista (`lstPedidos.aspx/InvalidateMyLastListCache`, disparado 700 ms depois
 * da última tecla): clicar logo em seguida mataria a requisição no descarregamento da página e o filtro
 * poderia ler a lista antiga. A espera não é condição — se a invalidação não vier, a conferência do
 * RESULTADO (em `abrirDetalhe`) é que não deixa um filtro não aplicado virar "pedido inexistente".
 *
 * Não medido ao vivo (a F0 só leu a tela): a mecânica foi exercitada num portal simulado, o
 * comportamento do filtro no portal real não. O `log.info` de `listar` registra `via` e os tempos para a
 * primeira leitura ao vivo medir.
 */
export const filtrarPorNumero = async (page, protocolo, relogio) => {
  const campo = await page.$('#txtNumero');
  const botao = await page.$('#btnFiltrar');
  if (!campo || !botao) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a listagem do RI Digital não tem o filtro por número (#txtNumero, #btnFiltrar)');
  }

  await campo.evaluate(limparCampo);

  const invalidou = page
    .waitForResponse((r) => INVALIDACAO_DA_LISTA.test(r.url()), { timeout: prazo(relogio, ESPERA_DA_INVALIDACAO_MS) })
    .catch(() => null);
  await campo.type(protocolo.toUpperCase());
  await invalidou;

  const [resposta] = await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: prazo(relogio, FILTRO_MAX_MS) }),
    botao.click(),
  ]);
  conferirTela(page, resposta, 'a listagem filtrada');
};

/**
 * O detalhe só vale se TODA linha da grade de anexos foi lida e TODO link de download oferecido tem
 * chave aceita. Sem isto, linha engolida ou chave recusada saem iguais a "ainda sem anexo" e o provider
 * deixa o pedido "em aberto" em silêncio. Mensagens sem o valor da chave (pode valer como link de acesso).
 */
const conferirAnexosLidos = (servico, tabelas, numero) => {
  // ASP.NET publica navegação de páginas na própria grade. Sem percorrê-la, não há lista completa.
  const paginada = (tabelas ?? []).some((tabela) =>
    colunasDe(tabela, rotulosDe(servico), ['protocolo', 'download']) &&
    (tabela.linhas ?? []).some((linha) => (linha.celulas ?? []).some((celula) =>
      (celula.acoes ?? []).some((acao) => /(?:Page\$|Page%24|PageIndex\s*=)/i.test(
        `${acao.atributos?.href ?? ''} ${acao.atributos?.onclick ?? ''}`,
      )),
    )),
  );
  if (paginada) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'a grade de anexos tem paginação: leitura incompleta');

  const recusados = linksDeDownloadRecusados(servico, tabelas);
  if (recusados.length > 0) {
    const quais = recusados.map((r) => `${r.protocolo ?? 'linha sem protocolo'}: ${r.motivo}`).join('; ');
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `o detalhe tem link de download com chave que o robô não aceita (${quais}); isso não é "pedido sem anexo"`,
    );
  }

  const itens = normalizarListagem(servico, tabelas, numero)[0]?.itens.length ?? 0;
  const linhas = contarLinhasDoDetalhe(servico, tabelas);
  if (linhas > itens) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `a grade de anexos tem ${linhas} linha(s) de dados e só ${itens} foi(ram) lida(s): o layout do detalhe mudou, e isso não prova que o pedido está sem anexo`,
    );
  }
};

/**
 * Lista → linha do protocolo → `IDPedido` → detalhe daquele pedido, conferindo que o `#lblNumeroPedido`
 * é o protocolo pedido. Reaproveitada pelo download (um anexo só se procura no detalhe do pedido certo).
 *
 * - Achou: `{ estado: SUCESSO, id_pedido, numero_pedido, tabelas, via, linhas_padrao, linhas_filtro,
 *   passos_ms }` — `numero_pedido` é o da tela e `tabelas` são as do detalhe, que SEMPRE tem a grade de
 *   anexos (senão falha). `via` é `'padrao'` (a linha estava na lista aberta) ou `'filtro'`;
 *   `passos_ms` é `{ lista, filtro, detalhe }` (`null` no passo que não rodou).
 * - Pedido fora da página padrão: tenta o filtro por número antes de concluir que não existe.
 * - `{ estado: VAZIO, motivo, via, linhas_padrao, linhas_filtro, passos_ms }` só com PROVA POSITIVA: a
 *   grade da lista carregou (cabeçalho presente), TODA linha dela foi lida, e depois do filtro ela não
 *   tem linha nenhuma — se ainda traz outros pedidos, o filtro não foi aplicado e isso NÃO prova
 *   ausência (falha). Qualquer outra dúvida é falha, nunca VAZIO: tela quebrada virando "pedido
 *   inexistente" some sem alarme.
 *   - grade ausente (lista, depois do filtro ou detalhe), `#lblNumeroPedido` ausente, filtro ausente,
 *     resposta HTTP não-ok: `SELETOR_AUSENTE`;
 *   - `#lblNumeroPedido` de outro pedido, linha sem IDPedido legível (ou com dois), filtro não
 *     aplicado, linha de dados que o robô não leu (lista ou detalhe), link de download com chave
 *     recusada: `FORMA_INESPERADA`;
 *   - login: `SESSAO_EXPIRADA`.
 * - `orcamentoMs` (opcional): tempo TOTAL, em ms, que a leitura pode levar; limita o timeout de cada
 *   navegação e espera. Sem ele vale o de sempre (75 s). Informado, tem de ser um número maior que zero.
 * - Entrada inválida (serviço sem detalhe, protocolo fora do formato, orçamento) falha ANTES de navegar.
 */
export const abrirDetalhe = async (page, { servico, protocolo, orcamentoMs }) => {
  const rotulos = rotulosDe(servico);
  const alvo = exigirProtocolo(protocolo);
  const relogio = { inicio: Date.now(), orcamento: orcamentoDe(orcamentoMs) };

  const passosMs = { lista: null, filtro: null, detalhe: null };
  let passoDesde = Date.now();
  const fecharPasso = (nome) => {
    const agora = Date.now();
    passosMs[nome] = agora - passoDesde;
    passoDesde = agora;
  };

  await navegar(page, urlDaPagina(servico), 'a listagem', relogio);
  let pedidos = await lerPedidos(page, 'página padrão');
  let achados = pedidos.filter((p) => mesmoProtocolo(p.numero_pedido, alvo));
  const linhasPadrao = pedidos.length;
  let linhasFiltro = null;
  let via = 'padrao';
  fecharPasso('lista');

  if (achados.length === 0) {
    via = 'filtro';
    await filtrarPorNumero(page, alvo, relogio);
    pedidos = await lerPedidos(page, 'depois do filtro');
    achados = pedidos.filter((p) => mesmoProtocolo(p.numero_pedido, alvo));
    linhasFiltro = pedidos.length;
    fecharPasso('filtro');

    if (achados.length === 0) {
      if (pedidos.length > 0) {
        throw new FalhaRpa(
          CODIGO.FORMA_INESPERADA,
          `a listagem filtrada pelo protocolo ainda traz ${pedidos.length} pedido(s) e nenhum é ele: o filtro por número não foi aplicado`,
        );
      }
      return {
        estado: ESTADO.VAZIO,
        motivo: 'pedido fora da listagem, mesmo com o filtro por número',
        via,
        linhas_padrao: linhasPadrao,
        linhas_filtro: linhasFiltro,
        passos_ms: passosMs,
      };
    }
  }

  const ids = [...new Set(achados.map((p) => p.id_pedido))];
  if (ids.length !== 1 || ids[0] === null) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `a linha do protocolo ${alvo} não tem um IDPedido legível e único (${ids.length} resposta(s))`,
    );
  }
  const idPedido = ids[0];

  await navegar(page, urlDoDetalhe(servico, idPedido), 'o detalhe do pedido', relogio);

  const numero = await page.evaluate(lerNumeroDoPedido);
  if (numero === null) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o detalhe do pedido não mostrou o número do pedido (#lblNumeroPedido)');
  }
  if (!mesmoProtocolo(numero, alvo)) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `o detalhe aberto é do pedido ${JSON.stringify(numero.slice(0, 24))}, não de ${alvo}`,
    );
  }

  const tabelas = await page.evaluate(extrairTabelas);
  if (!temGrade(tabelas, rotulos, ['protocolo', 'download'])) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a grade de anexos não apareceu no detalhe do pedido');
  }
  conferirAnexosLidos(servico, tabelas, numero);
  fecharPasso('detalhe');

  return {
    estado: ESTADO.SUCESSO,
    id_pedido: idPedido,
    numero_pedido: numero,
    tabelas,
    via,
    linhas_padrao: linhasPadrao,
    linhas_filtro: linhasFiltro,
    passos_ms: passosMs,
  };
};

/**
 * `POST /onr/certidao/listagem {protocolo}`. Saída: `{ estado, servico, pedidos, duracao_ms }` com
 * `pedidos: [{ numero_pedido, id_pedido, itens: [{ protocolo, cartorio, tipo, status_origem,
 * mensagem, anexo_id, anexo_ids_candidatos }] }]`.
 *
 * - Pedido achado sem nenhum anexo: `SUCESSO` com `itens: []` (o provider trata como "em aberto").
 * - Pedido fora da lista, mesmo com o filtro: `VAZIO` com `pedidos: []`.
 * - `protocolo` é obrigatório (nunca "tudo"): fora do formato é `FORMA_INESPERADA` antes de navegar.
 * - `orcamentoMs`: ver `abrirDetalhe`.
 *
 * Cada listagem concluída (SUCESSO ou VAZIO) deixa UMA linha `log.info` com `via` (`padrao`|`filtro`),
 * as linhas vistas em cada tela e os milissegundos de cada passo: é com ela que a primeira leitura ao
 * vivo mede o filtro de verdade. Nunca leva a chave do anexo.
 */
export const listar = async (page, { servico, protocolo, orcamentoMs }) => {
  const inicio = Date.now();
  const aberto = await abrirDetalhe(page, { servico, protocolo, orcamentoMs });
  const rastro = {
    via: aberto.via,
    linhas_padrao: aberto.linhas_padrao,
    linhas_filtro: aberto.linhas_filtro,
    passos_ms: aberto.passos_ms,
  };

  if (aberto.estado === ESTADO.VAZIO) {
    const duracao = Date.now() - inicio;
    log.info('listagem da certidão', { protocolo, estado: ESTADO.VAZIO, ...rastro, total_ms: duracao });
    return { estado: ESTADO.VAZIO, servico, pedidos: [], duracao_ms: duracao };
  }

  const [achado] = normalizarListagem(servico, aberto.tabelas, aberto.numero_pedido);
  const pedidos = [{ numero_pedido: aberto.numero_pedido, id_pedido: aberto.id_pedido, itens: achado?.itens ?? [] }];
  const duracao = Date.now() - inicio;
  log.info('listagem da certidão', {
    protocolo,
    estado: ESTADO.SUCESSO,
    id_pedido: aberto.id_pedido,
    itens: pedidos[0].itens.length,
    anexos: anexosDoPedido(pedidos, aberto.numero_pedido).length,
    ...rastro,
    total_ms: duracao,
  });
  return { estado: ESTADO.SUCESSO, servico, pedidos, duracao_ms: duracao };
};
