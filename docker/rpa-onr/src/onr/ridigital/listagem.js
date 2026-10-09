import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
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
 *
 * É LEITURA pura (R$ 0): navega, filtra pelo número da própria tela e lê. Não pede e não paga.
 */

const limpo = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();
const semAcento = (s) => limpo(s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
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

// ---------------------------------------------------------------------------------------------
// Passo 2 — o detalhe do pedido: um item por anexo
// ---------------------------------------------------------------------------------------------

/** A chave do anexo: opaca, 10 caracteres hoje, e nunca algo que entre em caminho ou em URL sem filtro. */
export const CHAVE_ANEXO = /^[A-Za-z0-9]{6,20}$/;
const ARQUIVO_DE_DOWNLOAD = /^downloadanexospedidos\.aspx$/i;

/**
 * A chave de um link de download, por ANÁLISE da URL e não por busca de trecho: o arquivo tem de ser
 * `DownloadAnexosPedidos.aspx` e a consulta tem de ter UM `c=` cujo valor CRU é uma chave válida.
 * Percent-encoding, valor vazio, `c` repetido, outro parâmetro que só termina em c (`abc=`) e o link
 * `javascript:alertaMatricula("<chave>", "")` do Visualizar não são chave.
 */
export const chaveDoLink = (href) => {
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

  return valores.length === 1 && CHAVE_ANEXO.test(valores[0]) ? valores[0] : null;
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

// ---------------------------------------------------------------------------------------------
// Navegação
// ---------------------------------------------------------------------------------------------

const PROTOCOLO = /^[A-Z]{1,2}\d{6,}[A-Z]?$/i;
const ORCAMENTO_MS = 75000; // abaixo dos 90 s que o Laravel espera pela listagem
const PASSO_MAX_MS = 60000;
const FILTRO_MAX_MS = 30000;
const INVALIDACAO_DA_LISTA = /InvalidateMyLastListCache/i;

const exigirProtocolo = (protocolo) => {
  const p = String(protocolo ?? '');
  if (!PROTOCOLO.test(p)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `protocolo inválido: ${JSON.stringify(p.slice(0, 24))}`);
  }
  return p;
};

/** Cada passo cabe no que sobrou do orçamento: o nó não segue trabalhando depois de o Laravel desistir. */
const prazo = (inicio) => Math.max(5000, Math.min(PASSO_MAX_MS, ORCAMENTO_MS - (Date.now() - inicio)));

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

const navegar = async (page, url, tela, inicio) => {
  const resposta = await page.goto(url, { waitUntil: 'networkidle2', timeout: prazo(inicio) });
  conferirTela(page, resposta, tela);
};

/** Pedidos da lista que está na tela. Sem a grade (cabeçalho) não há o que concluir: SELETOR_AUSENTE. */
const lerPedidos = async (page) => {
  const tabelas = await page.evaluate(extrairTabelas);
  if (!temGrade(tabelas, COLUNAS_DA_LISTA, ['protocolo', 'registral'])) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a grade de pedidos não apareceu na listagem do RI Digital');
  }
  return normalizarPedidos(tabelas);
};

/**
 * Busca pelo número da própria tela ("Protocolo P:", `#txtNumero`, e `#btnFiltrar`, um postback do
 * `Form1`), para o pedido que a página padrão não mostra. Digita de verdade, e espera a tela invalidar
 * o cache da lista (`lstPedidos.aspx/InvalidateMyLastListCache`, disparado 700 ms depois da última
 * tecla): clicar logo em seguida mataria a requisição no descarregamento da página e o filtro poderia
 * ler a lista antiga. A espera não é condição — se a invalidação não vier, a conferência do RESULTADO
 * (em `abrirDetalhe`) é que não deixa um filtro não aplicado virar "pedido inexistente".
 *
 * Não medido ao vivo (a F0 só leu a tela): a mecânica foi exercitada num portal simulado, o
 * comportamento do filtro no portal real não.
 */
const filtrarPorNumero = async (page, protocolo, inicio) => {
  const campo = await page.$('#txtNumero');
  const botao = await page.$('#btnFiltrar');
  if (!campo || !botao) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a listagem do RI Digital não tem o filtro por número (#txtNumero, #btnFiltrar)');
  }

  const invalidou = page.waitForResponse((r) => INVALIDACAO_DA_LISTA.test(r.url()), { timeout: 4000 }).catch(() => null);
  await campo.type(protocolo);
  await invalidou;

  const [resposta] = await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: Math.min(FILTRO_MAX_MS, prazo(inicio)) }),
    botao.click(),
  ]);
  conferirTela(page, resposta, 'a listagem filtrada');
};

/**
 * Lista → linha do protocolo → `IDPedido` → detalhe daquele pedido, conferindo que o `#lblNumeroPedido`
 * é o protocolo pedido. Reaproveitada pelo download (um anexo só se procura no detalhe do pedido certo).
 *
 * - Achou: `{ estado: SUCESSO, id_pedido, numero_pedido, tabelas }` — `numero_pedido` é o da tela e
 *   `tabelas` são as do detalhe, que SEMPRE tem a grade de anexos (senão falha).
 * - Pedido fora da página padrão: tenta o filtro por número antes de concluir que não existe.
 * - `{ estado: VAZIO, motivo }` só com PROVA POSITIVA: a grade da lista carregou (cabeçalho presente)
 *   e, depois do filtro, ela não tem linha nenhuma — se ainda traz outros pedidos, o filtro não foi
 *   aplicado e isso NÃO prova ausência (falha). Qualquer outra dúvida é falha, nunca VAZIO: tela
 *   quebrada virando "pedido inexistente" some sem alarme.
 *   - grade ausente (lista, depois do filtro ou detalhe), `#lblNumeroPedido` ausente, filtro ausente,
 *     resposta HTTP não-ok: `SELETOR_AUSENTE`;
 *   - `#lblNumeroPedido` de outro pedido, linha sem IDPedido legível (ou com dois), filtro não
 *     aplicado: `FORMA_INESPERADA`;
 *   - login: `SESSAO_EXPIRADA`.
 * - Entrada inválida (serviço sem detalhe, protocolo fora do formato) falha ANTES de navegar.
 */
export const abrirDetalhe = async (page, { servico, protocolo }) => {
  const inicio = Date.now();
  const rotulos = rotulosDe(servico);
  const alvo = exigirProtocolo(protocolo);

  await navegar(page, urlDaPagina(servico), 'a listagem', inicio);
  let pedidos = await lerPedidos(page);
  let achados = pedidos.filter((p) => mesmoProtocolo(p.numero_pedido, alvo));

  if (achados.length === 0) {
    await filtrarPorNumero(page, alvo, inicio);
    pedidos = await lerPedidos(page);
    achados = pedidos.filter((p) => mesmoProtocolo(p.numero_pedido, alvo));

    if (achados.length === 0) {
      if (pedidos.length > 0) {
        throw new FalhaRpa(
          CODIGO.FORMA_INESPERADA,
          `a listagem filtrada pelo protocolo ainda traz ${pedidos.length} pedido(s) e nenhum é ele: o filtro por número não foi aplicado`,
        );
      }
      return { estado: ESTADO.VAZIO, motivo: 'pedido fora da listagem, mesmo com o filtro por número' };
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

  await navegar(page, urlDoDetalhe(servico, idPedido), 'o detalhe do pedido', inicio);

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

  return { estado: ESTADO.SUCESSO, id_pedido: idPedido, numero_pedido: numero, tabelas };
};

/**
 * `POST /onr/certidao/listagem {protocolo}`. Saída: `{ estado, servico, pedidos, duracao_ms }` com
 * `pedidos: [{ numero_pedido, id_pedido, itens: [{ protocolo, cartorio, tipo, status_origem,
 * mensagem, anexo_id, anexo_ids_candidatos }] }]`.
 *
 * - Pedido achado sem nenhum anexo: `SUCESSO` com `itens: []` (o provider trata como "em aberto").
 * - Pedido fora da lista, mesmo com o filtro: `VAZIO` com `pedidos: []`.
 * - `protocolo` é obrigatório (nunca "tudo"): fora do formato é `FORMA_INESPERADA` antes de navegar.
 */
export const listar = async (page, { servico, protocolo }) => {
  const inicio = Date.now();
  const aberto = await abrirDetalhe(page, { servico, protocolo });

  if (aberto.estado === ESTADO.VAZIO) {
    return { estado: ESTADO.VAZIO, servico, pedidos: [], duracao_ms: Date.now() - inicio };
  }

  const [achado] = normalizarListagem(servico, aberto.tabelas, aberto.numero_pedido);
  return {
    estado: ESTADO.SUCESSO,
    servico,
    pedidos: [{ numero_pedido: aberto.numero_pedido, id_pedido: aberto.id_pedido, itens: achado?.itens ?? [] }],
    duracao_ms: Date.now() - inicio,
  };
};
