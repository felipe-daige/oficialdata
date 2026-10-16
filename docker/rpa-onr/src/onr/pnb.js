import { mkdir, readdir, readFile, rename, stat, unlink, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

import { config, contaOnr, seletores } from '../config.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';
import { recusarSeManutencao } from './login.js';
import { carregarSessao } from '../sessao.js';

const alvo = seletores.alvos.onr;
const API = process.env.RPA_ONR_API_BASE ?? 'https://api2.onr.org.br';

// Teto por chamada e número de tentativas. 25 s é folgado para a API respondendo normal (as boas
// voltam em ~1,5 s) e curto o bastante para caber 3 tentativas dentro do `protocolTimeout`.
// 🔴 Página QUIETA na origem do app (text/plain, sem SPA). A origem é tudo que o `fetch` precisa
// para o CORS passar — e sair da página do app importa: ela deixa XHR pendurado para o mesmo host
// (`verify_token`, `get_user_permissions` nunca respondem em headless) ocupando o pool de conexões
// do chromium, e a NOSSA chamada fica na fila atrás deles. Medido: primeira leitura logo após o
// handoff pendurava 3 vezes seguidas; da página quieta, responde em ~2 s.
const ORIGEM_APP = 'https://app.onr.org.br/robots.txt';
const LIMITE_FETCH_MS = 12000;
/**
 * Páginas do resultado baixadas ao mesmo tempo. Teto baixo de propósito: a API do PNB já pendura
 * sozinha (~1 em 2 chamadas de listagem em 2026-08-19), e martelar a origem piora isso.
 */
/**
 * Prazo de UMA página do resultado. Próprio, e maior que `LIMITE_FETCH_MS`: num resultado enorme a
 * origem leva mais de 12 s para montar cada página de 100 linhas — pedido 19 (Banco do Brasil, SP,
 * 2026-10-08) estava `Respondido` e o download estourava em TIMEOUT a cada minuto.
 */
export const LIMITE_PAGINA_RESULTADO_MS = Math.max(LIMITE_FETCH_MS, Number(process.env.RPA_ONR_LIMITE_PAGINA_MS ?? 60_000) || 60_000);

export const PAGINAS_PARALELAS = Math.max(1, Number(process.env.RPA_ONR_PAGINAS_PARALELAS ?? 4) || 4);
const TENTATIVAS = 3;
// Respiro entre tentativas: a pendura do ONR é uma JANELA, não um sorteio por requisição.
const BACKOFF_MS = 5000;

/**
 * Cliente da API do PNB (Pesquisa Nacional de Bens) do ONR — o miolo da F2.
 *
 * 🔴 A tela é dirigida por UM motivo só: **cunhar o token**. O portal `ridigital.org.br` faz o
 * handoff para o app `app.onr.org.br` via `__doPostBack('lnkSistemaAtual')`, e o app grava um JWT em
 * `localStorage.accessToken`. A partir daí tudo é `fetch` autenticado com `Authorization: Bearer` —
 * nada de clicar no wizard, que é frágil e quebra sem aviso.
 *
 * 🔌 **O plugue de credencial que o Felipe pediu vive na CAMADA DE SESSÃO, não aqui.** `pnb.js` só
 * exige um cookie jar de `ridigital` já autenticado no `page`. Quem o produz:
 *   - hoje: sessão gov.br importada pelo laço humano (`importarSessao`);
 *   - amanhã: login por certificado A1 (self-service) — nova função no módulo de sessão.
 * Trocar um pelo outro NÃO toca este arquivo: é o "desplugar e plugar" sem mexer no adapter.
 *
 * 🔴 Só login FORTE (gov.br/certificado) cria pedido. Com e-mail+senha o `accessToken` sai com
 * `autenticacaoVia: EmailSenha` e o backend recusa `incluir_pedido_pago`. Ler (saldo, listagem)
 * funciona com qualquer sessão.
 */

/** Dirige o handoff e devolve o bearer do `localStorage.accessToken`. */
export const cunharToken = async (page) => {
  // 🔴 Sem os cookies da sessão a página é anônima e o handoff nunca produz token. As rotas de
  // leitura (saldo/listagem) não passam pelo garantirSessao, então é AQUI que o jar entra.
  const jar = await carregarSessao(contaOnr());
  if (!jar?.cookies?.length) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'sem sessão importada — rode rpa:sessao-importar');
  }
  const ctx = page.browserContext();
  if (typeof ctx?.setCookie === 'function') {
    await ctx.setCookie(...jar.cookies);
  } else {
    await page.setCookie(...jar.cookies);
  }

  // 🔴 O handoff `lnkSistemaAtual` vive em PesquisaPrevia.aspx, NÃO em DefaultPO.aspx — na
  // página errada o postback não faz nada e o token nunca nasce. Bug medido em 2026-08-19.
  await page.goto(alvo.urls.pnbHandoff, { waitUntil: 'domcontentloaded' });

  // Portal caído chega aqui como página estática sem `__doPostBack`; nomear a causa evita
  // transformar a manutenção deles em caça a bug nosso.
  await recusarSeManutencao(page);

  // 🔴 NÃO pré-checar por `#txtEmail`: essa página carrega o formulário de login ESCONDIDO
  // (`.item--login.d-none`) mesmo autenticada, então o campo existe no DOM e enganaria a checagem.
  // A prova real de sessão viva é o handoff PRODUZIR o token — se não produzir, aí sim caiu.
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => undefined),
    page.evaluate(() => window.__doPostBack('lnkSistemaAtual', '')),
  ]);

  // 🔴 O app (`app.onr.org.br`) navega VÁRIAS vezes no handoff (external-auth -> protected) e
  // `localStorage` é POR ORIGEM. Um `waitForFunction` estoura com "context destroyed" no meio dessas
  // navegações. Então: poll resiliente — tenta ler o token, tolera o contexto morrer entre uma
  // navegação e outra, e só desiste depois de ~25 s. Foi o que o trace manual provou funcionar.
  let token = null;
  const limite = Date.now() + 25000;
  while (Date.now() < limite) {
    try {
      token = await page.evaluate(() =>
        location.host.includes('app.onr.org.br') ? window.localStorage.getItem('accessToken') : null,
      );
    } catch {
      // contexto destruído por uma navegação em curso — normal aqui, tenta de novo
      token = null;
    }
    if (token) break;
    await new Promise((r) => setTimeout(r, 1500));
  }

  if (!token) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'o handoff não produziu accessToken — sessão fraca ou layout mudou');
  }

  return String(token);
};

/**
 * O `perfil_id` que a API do PNB exige — e que ela quer no CABEÇALHO, não no corpo.
 *
 * 🔴 Sem ele toda leitura morre com `422 {"message":"Profile not found in header"}` (medido em
 * 2026-08-19). Quem o produz é o próprio app: depois do handoff ele chama
 * `POST /v1/sga/profile/get_profile_id_by_external_id` e guarda o resultado em
 * `localStorage.currentProfile`. Então não adianta chamar esse endpoint por fora — o parâmetro que
 * ele recebe (`external_group_id`) JÁ É o perfil. E a descoberta pelo navegador não é confiável: o
 * app pendura em `/external-auth` (reCAPTCHA invisível) e nunca grava `currentProfile`. Então a
 * fonte de verdade é a config, com o localStorage como plano B.
 */
const lerPerfil = async (page) => {
  // 1) config: caminho normal. Constante da conta, medida, e não custa uma navegação.
  if (config.onr.perfilId) return String(config.onr.perfilId);

  // 2) descoberta pelo app, quando o bootstrap dele completa (ver comentário em config.js).
  const limite = Date.now() + 15000;
  while (Date.now() < limite) {
    let achado = null;
    try {
      achado = await page.evaluate(() => {
        const ler = (k) => {
          try {
            return JSON.parse(window.localStorage.getItem(k) ?? 'null');
          } catch {
            return null;
          }
        };
        return ler('currentProfile')?.profile_id ?? ler('userPermissions')?.ridigital?.perfil_ativado ?? null;
      });
    } catch {
      // navegação em curso derrubou o contexto — normal no handoff, tenta de novo
      achado = null;
    }
    if (achado) return String(achado);
    await new Promise((r) => setTimeout(r, 1000));
  }

  throw new FalhaRpa(
    CODIGO.CREDENCIAL_AUSENTE,
    'sem perfil_id: defina RPA_ONR_PERFIL_ID (o app não completou o bootstrap para descobri-lo)',
  );
};

/** Payload do JWT, sem verificar assinatura — só leitura de campos que o próprio servidor emitiu. */
const payloadDoToken = (token) => {
  const partes = String(token).split('.');
  if (partes.length < 2) return null;
  try {
    return JSON.parse(Buffer.from(partes[1], 'base64url').toString('utf8'));
  } catch {
    return null;
  }
};

/** Vencimento do JWT em ms. Sem `exp` legível, assume 10 min — curto de propósito. */
export const vencimentoDoToken = (token) => {
  const exp = payloadDoToken(token)?.exp;
  return exp ? Number(exp) * 1000 : Date.now() + 10 * 60_000;
};

/** CPF do titular, lido do próprio JWT (`document`). A listagem o exige em `cpf_usuario`. */
export const cpfDoToken = (token) => {
  const doc = payloadDoToken(token)?.document;
  return doc ? String(doc) : null;
};

/**
 * Credencial completa de uma chamada ao PNB: token + perfil + CPF. É o que as rotas devem cunhar,
 * porque token sozinho não abre nada — o perfil vai no cabeçalho de TODA chamada.
 *
 * 🔴 **Com cache, e o cache não é otimização — é o que faz a leitura parar de pendurar.** Cada
 * `cunharSessao` sem cache dispara o handoff INTEIRO (ASPX de 160 KB + postback + redireção). Medido
 * em 2026-08-19: 4 handoffs em 2 min e a API do ONR começou a engolir requisição sem responder. Com
 * o token reaproveitado, uma leitura vira só o `fetch`.
 *
 * O JWT vale ~1 h (campo `exp`); a margem de 5 min evita usar um token que vence no meio da chamada.
 */
let cache = null;

/**
 * A sessão em cache ainda vale por pelo menos `margemMs`? A margem padrão (5 min) cobre uma chamada
 * curta; o download de um resultado grande pede mais. Lote 889 (2026-10-08): um download começou
 * com o token a 8 min de vencer e morreu no meio com `SESSAO_EXPIRADA`, depois de 470 s baixando.
 */
export const sessaoCobre = (cacheAtual, margemMs, agora = Date.now()) =>
  Boolean(cacheAtual) && cacheAtual.venceEm - agora > margemMs;

const MARGEM_PADRAO_MS = 5 * 60_000;

/** Margem para quem vai BAIXAR um resultado: o download grande dura minutos (ver `sessaoCobre`). */
export const MARGEM_DOWNLOAD_MS = 20 * 60_000;

const cacheVivo = (margemMs = MARGEM_PADRAO_MS) => sessaoCobre(cache, margemMs);

export const esquecerSessao = () => {
  cache = null;
};

export const cunharSessao = async (page, { margemMs = MARGEM_PADRAO_MS } = {}) => {
  if (cacheVivo(margemMs)) {
    // O `fetch` roda DENTRO da página e precisa da origem do app para o CORS passar — mas não
    // precisa do handoff. Uma navegação seca para a origem basta, e não gasta login.
    await page.goto(ORIGEM_APP, { waitUntil: 'domcontentloaded' }).catch(() => undefined);
    return cache.sessao;
  }

  const token = await cunharToken(page);
  // `lerPerfil` ainda pode precisar do localStorage do app — ler ANTES de sair da página dele.
  const sessao = { token, perfilId: await lerPerfil(page), cpf: cpfDoToken(token) };
  await page.goto(ORIGEM_APP, { waitUntil: 'domcontentloaded' }).catch(() => undefined);
  cache = { sessao, venceEm: vencimentoDoToken(token) };
  log.info('sessão do PNB cunhada', { perfilId: sessao.perfilId, venceEm: new Date(cache.venceEm).toISOString() });

  return sessao;
};

/**
 * Uma chamada à API do PNB. O `fetch` roda DENTRO da página (contexto do app), então herda a origem
 * e evita CORS — e é o mesmo caminho que o app usa, byte a byte.
 */
export const api = async (page, sessao, metodo, caminho, corpo = null, { limiteMs = LIMITE_FETCH_MS } = {}) => {
  const { token, perfilId } = sessao;

  const bater = () =>
    page.evaluate(
      async ({ base, metodo, caminho, corpo, token, perfilId, limiteMs }) => {
        try {
          const r = await fetch(base + caminho, {
            method: metodo,
            headers: {
              authorization: `Bearer ${token}`,
              // 🔴 O perfil é cabeçalho, não corpo. Sem ele: 422 "Profile not found in header".
              ...(perfilId ? { profile_id: perfilId } : {}),
              ...(corpo ? { 'content-type': 'application/json' } : {}),
            },
            body: corpo ? JSON.stringify(corpo) : undefined,
            // 🔴 Sem este teto o fetch pendurado da API do ONR só morre no `protocolTimeout` do
            // puppeteer — que derruba a CHAMADA CDP inteira e envenena a aba. Com ele, a pendura
            // vira um erro nosso, retentável, e a aba continua sã.
            signal: AbortSignal.timeout(limiteMs),
          });
          const texto = await r.text();
          let json = null;
          try {
            json = JSON.parse(texto);
          } catch {
            json = null;
          }
          return { status: r.status, json, texto: json ? null : texto.slice(0, 300) };
        } catch (e) {
          const pendurou = String(e).includes('TimeoutError') || e?.name === 'TimeoutError';
          return { status: 0, pendurou, json: null, texto: String(e).slice(0, 200) };
        }
      },
      { base: API, metodo, caminho, corpo, token, perfilId, limiteMs },
    );

  // 🔴 A API do ONR pendura de forma INTERMITENTE (medido em 2026-08-19: ~1 em 2 chamadas de
  // listagem simplesmente não responde). Retentar é o que faz a leitura ser confiável — e é barato,
  // porque leitura não cobra nada. Só a pendura é retentada; erro HTTP de verdade sobe na hora.
  let resposta = null;
  for (let tentativa = 1; tentativa <= TENTATIVAS; tentativa += 1) {
    resposta = await bater();
    if (!resposta.pendurou) break;
    log.aviso('PNB pendurou, retentando', { caminho, tentativa, limiteMs });
    // Uma espera só: a linha estava duplicada e cada pendura custava 2× o backoff.
    if (tentativa < TENTATIVAS) await new Promise((r) => setTimeout(r, BACKOFF_MS));
  }

  if (resposta.pendurou) {
    throw new FalhaRpa(CODIGO.TIMEOUT, `PNB ${metodo} ${caminho} não respondeu em ${TENTATIVAS} tentativas`, {
      recuperavel: true,
    });
  }

  if (resposta.status < 200 || resposta.status >= 300) {
    // Token recusado não pode ficar no cache envenenando as próximas chamadas.
    if (resposta.status === 401 || resposta.status === 403) esquecerSessao();
    throw new FalhaRpa(
      resposta.status === 401 || resposta.status === 403 ? CODIGO.SESSAO_EXPIRADA : CODIGO.FORMA_INESPERADA,
      `PNB ${metodo} ${caminho} devolveu ${resposta.status}`,
      // 🔴 O corpo do erro vai JUNTO, JSON ou texto. Descartar o JSON foi o que escondeu
      // "Profile not found in header" por horas: sem a mensagem, um 422 vira adivinhação.
      { contexto: { status: resposta.status, corpo: resposta.texto ?? resposta.json ?? null } },
    );
  }

  return resposta.json;
};

/** Saldo pré-pago da conta. Grátis. */
export const saldo = async (page, sessao) => {
  const r = await api(page, sessao, 'POST', '/v1/pnb/creditos-ridigital/saldo', { access_token: sessao.token });
  return { saldo: r?.result?.saldo ?? null };
};

/** Nome do titular a partir do CPF/CNPJ pesquisado. Grátis — é o que preenche o formulário. */
export const nomePorDocumento = async (page, sessao, documentoSolicitante, documentoPesquisado) => {
  const r = await api(page, sessao, 'POST', '/v1/pnb/pesquisa_previa/cnj/nome', {
    documento_solicitante: documentoSolicitante,
    documento_solicitado: documentoPesquisado,
  });
  return r?.result ?? r ?? null;
};

/**
 * Listagem de pedidos — a fonte de verdade da RECONCILIAÇÃO (F3). Grátis.
 * A janela é ampla de propósito: a reconciliação precisa ver o pendente antigo, não só o de hoje.
 */
export const listagem = async (page, sessao, { dataInicio, dataFim } = {}) => {
  const r = await api(page, sessao, 'POST', '/v1/pnb/pesquisa_previa/protocolos/usuario', {
    cidade_id: 0,
    cns: null,
    data_inicio: dataInicio,
    data_fim: dataFim,
    gerou_ocorrencia: null,
    texto: null,
    status_id: [],
    tipo_pesquisa: 0,
    uf: null,
    visualizado: null,
    pagina: 1,
    total_itens_pagina: 100,
    plataforma_id: 2,
    perfil_id: sessao.perfilId,
    // O app manda o CPF do titular junto; sem ele a listagem pendura em vez de responder.
    cpf_usuario: sessao.cpf,
  });
  return {
    total: r?.total_itens ?? 0,
    // Nomes conferidos contra o JSON REAL da listagem (2026-08-19): o documento pesquisado vem em
    // `cpf_cnpj`, a ocorrência é PLURAL (`gerou_ocorrencias`) e o valor é `valor_total`. Os nomes
    // no singular que estavam aqui davam `undefined` calado — pior que erro.
    pedidos: (r?.result ?? []).map((x) => ({
      pesquisaId: x.pesquisa_id,
      // O slug é a chave do resultado (`/pesquisa/{slug}/resultado`) — é ele que a reconciliação
      // precisa guardar, não o protocolo.
      slug: x.pesquisa_slug,
      protocolo: x.protocolo,
      status: x.status ?? x.descricao_status,
      documento: x.cpf_cnpj ?? x.documento_pesquisado ?? null,
      nome: x.nome_pesquisado,
      ocorrencia: x.gerou_ocorrencias ?? x.gerou_ocorrencia ?? null,
      valor: x.valor_total ?? x.valor ?? null,
      pedidoEm: x.data_pesquisa,
      modificadoEm: x.data_modificacao,
    })),
  };
};

/**
 * Cobertura por UF: quantos cartórios o PNB alcança em cada estado, quantos estão indisponíveis, e
 * o VALOR da pesquisa naquele estado. Grátis.
 *
 * É a fonte da verdade da vitrine — cobertura se mede, não se copia. `plataforma_id: 2` é o RI
 * Digital (o mesmo que a listagem usa).
 */
export const cobertura = async (page, sessao, plataformaId = 2) => {
  const r = await api(page, sessao, 'GET', `/v1/pnb/pesquisa_previa/estados/servicos/${plataformaId}`);
  const linhas = Array.isArray(r) ? r : (r?.result ?? []);
  return {
    ufs: linhas.map((x) => ({
      uf: x.uf,
      nome: x.nome,
      cartorios: x.total,
      indisponiveis: x.total_indisponivel,
      valor: x.valor === null || x.valor === undefined ? null : Number(x.valor),
    })),
  };
};

/**
 * Resultado estruturado de uma pesquisa já respondida. Grátis (o pedido já foi pago).
 *
 * Devolve o payload cru do PNB; a TRADUÇÃO para o DTO `ConsultaPesquisaPrevia_v4` acontece no
 * Laravel (`RpaPesquisaPreviaAdapter`), não aqui — parser não sobe para a regra de negócio.
 */
/**
 * Tamanhos de página, do maior para o menor. O gateway do PNB corta a requisição aos 30 s e devolve
 * `400 "TimeoutError: Timeout awaiting 'request' for 30000ms"` — e o custo de montar a página cresce
 * com as linhas que ela cobre (pedido 19, Banco do Brasil/SP: 1 linha em 0,6 s, 100 linhas sem
 * resposta). O caso comum fica nos 100; só o trecho pesado encolhe.
 *
 * 🔴 Cada tamanho DIVIDE o anterior: é o que deixa trocar uma página que estourou pelas sub-páginas
 * que cobrem exatamente as mesmas linhas (`inicio = (pagina − 1) × tamanho`). Um `10` depois do `25`
 * não fecharia a conta e pularia ou repetiria linha.
 */
const TAMANHOS_PAGINA = [100, 25, 5, 1];

/**
 * Quanto tempo UMA chamada de resultado pode segurar a fila da conta. Pedido 19 (BB/SP, 2026-10-08):
 * 200.631 linhas, ~13 h para baixar inteiro, e nenhuma outra Pesquisa Prévia andava enquanto isso.
 * Tem de caber, com folga para o trecho em voo (30 s do gateway), no `rpa.onr.resultado_timeout` do
 * Laravel (540 s).
 */
export const PRAZO_RESULTADO_MS = Math.max(30_000, Number(process.env.RPA_ONR_RESULTADO_PRAZO_MS ?? 420_000) || 420_000);

/** Linhas que podem sair como não lidas antes de o download inteiro ser dado como falho. */
export const LINHAS_NAO_LIDAS_MAX = Math.max(0, Number(process.env.RPA_ONR_LINHAS_NAO_LIDAS_MAX ?? 5) || 0);

const gatewayEstourou = (e) =>
  e?.contexto?.status === 400 && /Timeout awaiting/i.test(String(e?.contexto?.corpo ?? ''));

export const resultado = async (page, sessao, slug, { cache = null, prazoMs = PRAZO_RESULTADO_MS } = {}) => {
  // Resultado já baixado inteiro por uma chamada anterior: nada vai à origem.
  const salvo = cache ? await cache.ler() : null;
  if (salvo?.final) {
    log.info('resultado servido do cache em disco', { slug, itens: salvo.final.itens?.length ?? 0 });
    return salvo.final;
  }

  const comecou = Date.now();
  const prazoEsgotado = () => Date.now() - comecou >= prazoMs;
  let paginaMaisLentaMs = 0;
  let pedidas = 0;
  let divisoes = 0;
  const pedirUmaVez = async (pagina, tamanho) => {
    const inicio = Date.now();
    pedidas += 1;
    const r = await api(
      page,
      sessao,
      'POST',
      `/v1/pnb/pesquisa_previa/pesquisa/${slug}/resultado`,
      { pagina, total_itens_pagina: tamanho },
      { limiteMs: LIMITE_PAGINA_RESULTADO_MS },
    );
    paginaMaisLentaMs = Math.max(paginaMaisLentaMs, Date.now() - inicio);
    return r;
  };

  // 🔴 PAGINA, e ignorar isso é o defeito mais caro possível neste produto. Medido em 2026-08-19:
  // uma pesquisa em SP varre 328 cartórios e volta 100 por página — um achado na página 3 que não
  // fosse baixado simplesmente não existiria para nós, e o cliente leria "nada consta" depois de pagar.
  //
  // A unidade de trabalho é um TRECHO de linhas (`inicio` + nível de tamanho), não uma página. Trecho
  // que estoura o gateway vira os trechos do tamanho seguinte, que cobrem as mesmas linhas — em
  // qualquer ponto do download, não só na página 1 (pedido 19: a página 1 passava em 100 e as do
  // meio estouravam). Tamanho que estourou uma vez não é tentado de novo (`piso`): cada tentativa
  // perdida custa os 30 s do gateway. Só a página de 1 linha ganha uma segunda chance no mesmo tamanho.
  //
  // O piso GLOBAL para no 25 (`PISO_MAXIMO`): abaixo disso a divisão vale só para o trecho que
  // estourou. Uma linha excepcional não pode mandar o resto do resultado sair linha a linha — num
  // CNPJ grande seriam milhares de pedidos.
  //
  // Linha que estoura até SOZINHA (pedido 19: uma perto da 700) não derruba o download: volta para o
  // FIM da fila — o ONR pode terminar de montá-la nesse meio-tempo — e, se ainda não vier, sai
  // declarada em `linhas_nao_lidas`, com `total_itens` da origem maior que as linhas entregues
  // (o Laravel mostra LEITURA INCOMPLETA). Acima de `LINHAS_NAO_LIDAS_MAX` não é mais exceção, é
  // a origem fora do ar: o download falha inteiro, como antes.
  const ULTIMO = TAMANHOS_PAGINA.length - 1;
  const PISO_MAXIMO = 1;
  let piso = 0;
  const adiadas = [];
  const naoLidas = [];
  let ultimoEstouro = null;
  // Trechos já baixados — de uma chamada anterior que caiu ou foi abandonada, se houver. A chave é a
  // linha inicial; `cobertas` diz que linhas já temos, para a retomada não pedir nem duplicar nada.
  let meta = salvo?.meta ?? null;
  let metaTamanho = salvo?.metaTamanho ?? null;
  let limite = Number(meta?.total_itens) > 0 ? Number(meta.total_itens) : Infinity;
  const pedacos = new Map();
  const cobertas = new Set();
  const guardar = (inicio, tamanho, itens) => {
    // Defesa: um trecho nunca sobrepõe linha que já temos — sobreposição seria linha duplicada no
    // resultado. Se acontecer, guarda linha a linha só o que é novo.
    let sobrepoe = false;
    for (let l = inicio; l < inicio + tamanho && !sobrepoe; l += 1) sobrepoe = cobertas.has(l);
    if (sobrepoe) {
      itens.forEach((item, i) => {
        if (!cobertas.has(inicio + i)) guardar(inicio + i, 1, [item]);
      });
      return;
    }
    pedacos.set(inicio, { tamanho, itens });
    for (let l = inicio; l < inicio + tamanho; l += 1) cobertas.add(l);
  };
  for (const [inicio, { tamanho, itens }] of salvo?.pedacos ?? []) guardar(Number(inicio), Number(tamanho), itens);
  if (pedacos.size > 0) log.info('retomando download do resultado', { slug, trechos: pedacos.size, linhas: cobertas.size });

  // Gravação em disco em série e espaçada: um download de 10 min com centenas de trechos não pode
  // virar centenas de escritas do JSON inteiro, nem duas escritas cruzadas no mesmo arquivo.
  let gravando = Promise.resolve();
  let ultimaGravacao = Date.now();
  const gravar = (extra = {}) => {
    if (!cache) return gravando;
    ultimaGravacao = Date.now();
    const estado = extra.final
      ? { final: extra.final }
      : { meta: meta && { ...meta, itens: undefined }, metaTamanho, pedacos: [...pedacos.entries()] };
    gravando = gravando.then(() => cache.gravar(estado));
    return gravando;
  };
  const fila = [];

  const dividir = (tarefa, nivel) => {
    const fim = Math.min(tarefa.inicio + TAMANHOS_PAGINA[tarefa.nivel], limite);
    const subtarefas = [];
    for (let i = tarefa.inicio; i < fim; i += TAMANHOS_PAGINA[nivel]) subtarefas.push({ inicio: i, nivel });
    fila.unshift(...subtarefas);
  };

  const executar = async (tarefa) => {
    const tamanho = TAMANHOS_PAGINA[tarefa.nivel];
    const fim = Math.min(tarefa.inicio + tamanho, limite);
    let jaTemos = 0;
    for (let l = tarefa.inicio; l < fim; l += 1) if (cobertas.has(l)) jaTemos += 1;
    if (fim > tarefa.inicio && jaTemos === fim - tarefa.inicio) return;
    if (jaTemos > 0) {
      // Parte do trecho veio numa chamada anterior: refaz só o resto, em páginas menores.
      dividir(tarefa, tarefa.nivel + 1);
      return;
    }
    if (tarefa.nivel < piso) {
      dividir(tarefa, piso);
      return;
    }
    try {
      const r = (await pedirUmaVez(tarefa.inicio / tamanho + 1, tamanho))?.result ?? null;
      if (r !== null && meta === null) {
        meta = r;
        metaTamanho = tamanho;
        if (Number(r.total_itens) > 0) limite = Number(r.total_itens);
      }
      guardar(tarefa.inicio, tamanho, r?.itens ?? []);
      if (Date.now() - ultimaGravacao > 3_000) gravar();
    } catch (e) {
      if (!gatewayEstourou(e)) throw e;
      if (tarefa.nivel === ULTIMO) {
        ultimoEstouro = e;
        if (tarefa.segunda) {
          naoLidas.push(tarefa.inicio);
          log.aviso('linha não veio nem sozinha; segue declarada como não lida', { slug, linha: tarefa.inicio });
          if (naoLidas.length > LINHAS_NAO_LIDAS_MAX) throw e;
          return;
        }
        adiadas.push({ ...tarefa, segunda: true });
        return;
      }
      divisoes += 1;
      const proximo = Math.max(piso, tarefa.nivel + 1);
      piso = Math.max(piso, Math.min(proximo, PISO_MAXIMO));
      log.aviso('trecho pesado demais para o gateway do PNB; dividindo', {
        slug, inicio: tarefa.inicio, de: tamanho, para: TAMANHOS_PAGINA[proximo],
      });
      dividir(tarefa, proximo);
    }
  };

  // Primeiro trecho em série até a origem dizer o tamanho do resultado — é ele que diz quantas
  // páginas existem e onde o resultado acaba (sub-página além do fim não é pedida).
  // Primeiro trecho em série até a origem dizer o tamanho do resultado (numa retomada, o cache já
  // sabe) — é ele que diz quantas páginas existem e onde o resultado acaba (sub-página além do fim
  // não é pedida).
  let totalLinhas = 0;
  let paginas = 1;
  const baixarTudo = async () => {
    const retomada = pedacos.size > 0;
    if (meta === null) fila.push({ inicio: 0, nivel: 0 });
    while (meta === null && fila.length > 0) await executar(fila.shift());
    if (meta === null) return;
    for (let i = fila.length - 1; i >= 0; i -= 1) if (fila[i].inicio >= limite) fila.splice(i, 1);

    // 🔴 `total_paginas`/`total_itens` vêm DENTRO de `result`, não no envelope. Ler do envelope dava
    // sempre 1 página — e a correção da paginação não corrigia nada, em silêncio.
    // Sem `total_itens`, o tamanho do resultado sai de `total_paginas` × o tamanho em que ela foi lida.
    totalLinhas = Number.isFinite(limite) ? limite : (Number(meta.total_paginas ?? 1) || 1) * metaTamanho;
    paginas = metaTamanho === TAMANHOS_PAGINA[0]
      ? Number(meta.total_paginas ?? 1) || 1
      : Math.ceil(totalLinhas / TAMANHOS_PAGINA[0]);
    // Numa retomada a página 1 entra de novo (o que dela já veio é pulado); numa primeira chamada
    // o que sobrou dela já está na fila, e reenfileirar faria o mesmo trecho ser pedido duas vezes.
    for (let pagina = retomada ? 1 : 2; pagina <= paginas; pagina += 1) {
      fila.push({ inicio: (pagina - 1) * TAMANHOS_PAGINA[0], nivel: 0 });
    }

    // Trechos em PARALELO, com teto. Em série, um CNPJ com muitos imóveis levou 470–679 s (lote 889)
    // e o Laravel desistia antes de o download acabar. Trecho dividido volta para a frente da fila.
    // O prazo só impede trecho NOVO de começar: o que já está em voo termina (no pior caso, os 30 s
    // do gateway depois do prazo).
    const trabalhador = async () => {
      while (fila.length > 0 && !prazoEsgotado()) await executar(fila.shift());
    };
    await Promise.all(Array.from({ length: Math.min(PAGINAS_PARALELAS, Math.max(1, fila.length)) }, trabalhador));

    // Segunda chance das linhas que estouraram sozinhas: em série e só agora, depois de todo o resto.
    for (const tarefa of adiadas.splice(0)) {
      if (prazoEsgotado()) fila.push(tarefa);
      else await executar(tarefa);
    }
    if (naoLidas.length > LINHAS_NAO_LIDAS_MAX) throw ultimoEstouro;
  };

  try {
    await baixarTudo();
  } catch (e) {
    // Caiu no meio: o que já veio fica em disco para a próxima chamada retomar daí.
    await gravar();
    throw e;
  }
  if (meta === null) return null;

  // Prazo esgotado com trecho ainda na fila: o resultado sai PARCIAL (o total da origem denuncia) e
  // a fila da conta fica livre. O progresso fica no cache — a próxima chamada continua dali.
  const incompleto = fila.length > 0;
  if (incompleto) {
    log.aviso('prazo do download esgotado; devolvendo o que foi lido', {
      slug, linhasLidas: cobertas.size, totalNaOrigem: limite, trechosPendentes: fila.length, prazoMs,
    });
  }

  // Montadas na ORDEM das linhas, não na ordem em que chegaram.
  const itens = [...pedacos.keys()].sort((x, y) => x - y).flatMap((inicio) => pedacos.get(inicio).itens);

  log.info('resultado baixado', {
    slug, paginas, itensPorPagina: TAMANHOS_PAGINA[piso], itens: itens.length, pedidas, divisoes, naoLidas,
    ms: Date.now() - comecou, paginaMaisLentaMs,
  });

  // `paginas_lidas` viaja junto: se um dia a origem paginar diferente, a conferência de
  // `itens.length` contra `total_itens` denuncia — em vez de sumir um achado em silêncio.
  const { itens: _primeiras, ...base } = meta;
  const final = {
    ...base,
    itens,
    // O total da ORIGEM, nunca o lido: é a diferença entre os dois que acusa a leitura parcial.
    total_itens: meta.total_itens ?? totalLinhas,
    paginas_lidas: paginas,
    itens_por_pagina: TAMANHOS_PAGINA[piso],
    linhas_nao_lidas: naoLidas.sort((x, y) => x - y),
    incompleto,
  };

  // Completo vira DEFINITIVO (a próxima chamada nem vai à origem). Parcial fica só como trechos:
  // a próxima chamada tenta de novo apenas as linhas que faltaram.
  await gravar(naoLidas.length === 0 && !incompleto ? { final } : {});

  return final;
};

const RESULTADO_VALIDADE_MS = 7 * 24 * 3600 * 1000;

/**
 * Cache em disco do download do resultado, por pedido (`slug`), no volume de estado do nó.
 *
 * Existe pelo pedido 19 (BB/SP, 2026-10-08): mais de 2.800 linhas e mais de 9 min de download. O
 * Laravel desiste aos 9 min; o robô termina sozinho e grava aqui, e a próxima busca recebe tudo na
 * hora. Se o download cai no meio, a próxima chamada retoma dos trechos gravados.
 *
 * Vale 7 dias — a janela de entrega tardia do Laravel. Contém dado pessoal (matrículas e nomes):
 * nada além disso fica guardado, e o vencido é apagado na próxima gravação.
 */
export const cacheEmDisco = (slug, diretorio = join(config.estado.diretorio, 'onr', 'resultados')) => {
  const seguro = String(slug ?? '').replace(/[^a-zA-Z0-9-]/g, '');
  if (seguro === '') return null;
  const arquivo = join(diretorio, `${seguro}.json`);

  const apagarVencidos = async () => {
    for (const nome of await readdir(diretorio).catch(() => [])) {
      const caminho = join(diretorio, nome);
      const info = await stat(caminho).catch(() => null);
      if (info && Date.now() - info.mtimeMs > RESULTADO_VALIDADE_MS) await unlink(caminho).catch(() => {});
    }
  };

  return {
    arquivo,
    ler: async () => {
      try {
        const info = await stat(arquivo);
        if (Date.now() - info.mtimeMs > RESULTADO_VALIDADE_MS) return null;
        return JSON.parse(await readFile(arquivo, 'utf8'));
      } catch {
        return null;
      }
    },
    gravar: async (estado) => {
      try {
        await mkdir(diretorio, { recursive: true });
        const temporario = `${arquivo}.${process.pid}.tmp`;
        await writeFile(temporario, JSON.stringify(estado), { mode: 0o640 });
        await rename(temporario, arquivo);
        await apagarVencidos();
      } catch (e) {
        // Cache é otimização: falhar aqui não pode derrubar um download que deu certo.
        log.aviso('cache do resultado não gravou', { slug: seguro, erro: e.message });
      }
    },
  };
};

/**
 * ═══ O CAMINHO PAGO ═══
 *
 * Três chamadas, e a ordem importa porque **criar ≠ pagar**: `pedido/pago` cria em "Aguardando
 * pagamento" sem debitar nada; quem debita é o PATCH da forma de pagamento no SIPE. Um crash no
 * meio deixa pendente (recuperável, a reconciliação varre), nunca pago-órfão.
 *
 * O contrato do SIPE não foi adivinhado: veio do FONTE do app deles, que publica sourcemap
 * (`sipe.onr.org.br/assets/BalancePaymentPage-*.js.map`). Pagar com saldo é
 * `PATCH /v1/sipe/payment/payment_method/{id}` com `{payment_method: "Saldo"}`, e sucesso é
 * `result.status === "Efetivado"`.
 */

/**
 * Finalidade: o contrato oficial usa 1/2/3, o PNB usa 6/7/8/9. Medido em
 * `GET /v1/pnb/pesquisa_previa/pesquisa/motivos/plataforma/2` (2026-08-19):
 *
 *   6 — crédito, solvência ou responsabilidade civil
 *   7 — o IMÓVEL, sua titularidade ou limitações   ← foi a do smoke pago
 *   8 — contratação ou interposição de ações judiciais
 *   9 — o solicitante É titular de direito real
 *
 * 🔴 A finalidade é DECLARAÇÃO AO CARTÓRIO feita em nome do cliente, não preferência técnica. Por
 * isso o mapa é explícito e o `9` só sai quando o contrato oficial pediu `3`: marcar titularidade
 * numa due diligence de imóvel de terceiro seria declaração falsa. O `8` não tem equivalente no
 * contrato oficial — fica inalcançável de propósito, em vez de virar destino de um `??` distraído.
 */
export const FINALIDADE_PNB = Object.freeze({ 1: 6, 2: 7, 3: 9 });

export const finalidadePnb = (oficial) => {
  const id = FINALIDADE_PNB[Number(oficial)];
  if (!id) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `finalidade ${oficial} não existe no contrato (use 1, 2 ou 3)`);
  }

  return id;
};

/** Status do SIPE, como o app deles enumera (`status.enum`). */
export const STATUS_SIPE = Object.freeze({
  AGUARDANDO: 'Aguardando',
  EFETIVADO: 'Efetivado',
  RECUSADO: 'Recusado',
  VENCIDO: 'Vencido',
  EM_ABERTO: 'Pagamento em aberto',
  DESCONHECIDO: 'Desconhecido',
});

/** Cria o pedido. 🔴 NÃO cobra — deixa "Aguardando pagamento", vencimento +5 dias. */
export const criarPedido = async (page, sessao, pedido) => {
  const r = await api(page, sessao, 'POST', '/v1/pnb/pesquisa_previa/pedido/pago', {
    plataforma_id: 2,
    protocolo_processo: pedido.protocoloProcesso ?? '000000',
    finalidade_id: finalidadePnb(pedido.finalidadeId ?? 2),
    documento_pesquisado: pedido.documento,
    nome_pesquisado: pedido.nome,
    nome_pesquisado_digitado_manualmente: false,
    // O recibo sai no nome de quem PAGA — a nossa conta —, não do cliente final. O CPF vem do
    // token da sessão; o `CPFRequerente` do contrato oficial só entra se vier preenchido, e nunca
    // substitui o titular do saldo.
    recibo: {
      recibo_para_terceiro: false,
      documento: pedido.documentoSolicitante || sessao.cpf,
      nome: pedido.nomeSolicitante ?? '',
      celular: '',
      email: pedido.emailSolicitante ?? '',
    },
    ufs: (pedido.ufs ?? []).map((uf) => ({ uf })),
  });

  const res = r?.result ?? r;
  const slug = res?.protocolo_slug ?? res?.pesquisa_slug ?? null;
  if (!slug) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'pedido criado sem slug — não dá para pagar nem acompanhar', {
      contexto: { resposta: res },
    });
  }

  return { protocolo: res?.protocolo ?? null, slug };
};

/**
 * Acha o id da cobrança na resposta do SIPE — a parte frágil do caminho pago, e por isso PURA e
 * testada: o id pode vir no corpo (com quatro nomes possíveis) ou só embutido na URL do checkout.
 *
 * Devolver `null` em vez de chutar é deliberado: id errado pagaria a cobrança de OUTRO pedido.
 */
export const idDaCobranca = (res = {}) => {
  const url = String(res.url ?? res.url_checkout ?? res.checkout_url ?? res.link ?? '');
  // `cobranca_uuid` é o nome REAL, medido no smoke de 2026-08-19 — os outros ficam porque o
  // portal já mostrou trocar vocabulário entre telas, e errar aqui deixa pedido criado sem pagar.
  const doCorpo =
    res.cobranca_uuid ?? res.pagamento_uuid ?? res.id ?? res.payment_id ?? res.pagamento_id ?? res.cobranca_id ?? null;
  const daUrl = url.match(/[?&]id=([0-9a-f-]{16,})/i)?.[1] ?? null;

  return { pagamentoId: doCorpo ? String(doCorpo) : (daUrl ?? null), url };
};

/**
 * Abre o pagamento no SIPE e devolve o ID da cobrança — é ele que o PATCH da forma de pagamento usa.
 *
 * O id pode vir no corpo ou embutido na URL de checkout (`?id=<uuid>`), então procura nos dois. Não
 * achar é erro DURO: sem id não há como pagar, e seguir em frente deixaria pendente calado.
 */
export const abrirPagamentoSipe = async (page, sessao, slug, urlDeRetorno = 'https://app.onr.org.br/pesquisa-previa/protected') => {
  const r = await api(page, sessao, 'POST', `/v1/pnb/pesquisa_previa/pesquisa/${slug}/pagamento/sipe`, {
    url_de_retorno: urlDeRetorno,
  });

  const res = r?.result ?? r ?? {};
  const { pagamentoId, url } = idDaCobranca(res);

  if (!pagamentoId) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'SIPE não devolveu id de cobrança — pedido fica pendente', {
      contexto: { resposta: res, url },
    });
  }

  return { pagamentoId: String(pagamentoId), url };
};

/**
 * 🔴 AQUI DEBITA. Forma "Saldo", do crédito pré-pago da conta.
 *
 * Só `Efetivado` é sucesso. Qualquer outro status sobe como falha com o status junto: pagamento
 * recusado que o código tratasse como pago viraria pedido eternamente "aguardando" com o cliente
 * já cobrado do outro lado.
 */
export const pagarComSaldo = async (page, sessao, pagamentoId) => {
  // 🔴 Saldo ANTES e DEPOIS, sempre. Medido em 2026-08-19: o PATCH devolveu
  // `422 {"msg":"Falha ao atualizar saldo."}` e MESMO ASSIM o saldo caiu R$ 7,62. Erro do portal não
  // é prova de que o dinheiro ficou — quem retenta às cegas paga duas vezes.
  const antes = (await saldo(page, sessao)).saldo;

  let r;
  try {
    r = await api(page, sessao, 'PATCH', `/v1/sipe/payment/payment_method/${pagamentoId}`, {
      payment_method: 'Saldo',
    });
  } catch (e) {
    const depois = (await saldo(page, sessao).catch(() => ({ saldo: null }))).saldo;
    const debitou = antes !== null && depois !== null && depois < antes;
    e.contexto = { ...(e.contexto ?? {}), saldoAntes: antes, saldoDepois: depois, debitouMesmoComErro: debitou };
    // Debitou e falhou = inconsistência do portal. NÃO é retentável: retentar cobra de novo.
    e.recuperavel = false;
    throw e;
  }

  const res = r?.result ?? r ?? {};
  const status = String(res.status ?? STATUS_SIPE.DESCONHECIDO);

  if (status !== STATUS_SIPE.EFETIVADO) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `pagamento por saldo não efetivou (status "${status}")`, {
      recuperavel: false,
      contexto: { pagamentoId, status },
    });
  }

  // O saldo DEPOIS também no sucesso: a prova de débito é a diferença, e ter isso só no caminho de
  // erro deixaria o caso normal sem lastro — justo o dado que a reconciliação usa para não repagar.
  const depois = (await saldo(page, sessao).catch(() => ({ saldo: null }))).saldo;

  return { pagamentoId, status, valor: res.order_amount ?? res.valor ?? null, saldoAntes: antes, saldoDepois: depois };
};

/**
 * Poll do resultado. O PNB responde em ~1 min (medido: 17 s Processando, 62 s Respondido) — é
 * assíncrono RÁPIDO, nada a ver com o expediente cartorário das certidões.
 *
 * Estourar o teto NÃO é falha do pedido: ele foi pago e vai responder. Devolve o estado como
 * PENDENTE para a reconciliação buscar depois, em vez de fingir erro.
 */
/**
 * Sonda BARATA de status: pede UM item em vez dos 328.
 *
 * 🔴 `status_pesquisa` vem no envelope do `result`, não dentro de `itens[]` — então
 * `total_itens_pagina: 1` responde a pergunta "já respondeu?" sem que a origem monte o resultado
 * inteiro. É a mesma rota, o mesmo custo em dinheiro (zero), e uma fração do trabalho dos dois
 * lados.
 */
export const sondarStatus = async (page, sessao, slug) => {
  const r = await api(page, sessao, 'POST', `/v1/pnb/pesquisa_previa/pesquisa/${slug}/resultado`, {
    pagina: 1,
    total_itens_pagina: 1,
  });

  return r?.result?.status_pesquisa ?? null;
};

/**
 * O resultado SÓ se a origem já respondeu: sonda o status (1 item, ~0,6 s) e só então baixa as
 * páginas. Pedido em processamento devolve o status com `resultado: null` — tentar montar a página
 * cheia de um resultado ainda aberto é o que pendurava a origem (pedido 19, 2026-10-08).
 */
export const resultadoSeRespondido = async (page, sessao, slug, opcoes = {}) => {
  const status = await sondarStatus(page, sessao, slug);

  if (!status || /processando|aguardando/i.test(status)) {
    return { status, resultado: null };
  }

  const r = await resultado(page, sessao, slug, opcoes);

  return { status: r?.status_pesquisa ?? status, resultado: r };
};

/**
 * Espera a origem fechar a pesquisa. Grátis — o pedido já foi pago; isto só pergunta.
 *
 * 🔴 DUAS CORREÇÕES sobre a versão anterior, medidas no lote 351 (72 s do clique ao comprovante,
 * dos quais 54,6 s eram esta espera):
 *
 * 1. **Sondar barato.** A versão anterior chamava `resultado()` a cada volta — e `resultado()`
 *    PAGINA as 4 páginas dos 328 cartórios. Pagávamos 4 chamadas de API por sondagem para ler um
 *    único campo de status, e o custo crescia com o tamanho do resultado: quanto mais cartórios,
 *    mais cara ficava a pergunta "já respondeu?". Agora a sonda pede 1 item, e o payload cheio é
 *    puxado UMA vez, quando o status vira.
 *
 * 2. **Intervalo em escada.** 15 s fixos significavam até 15 s de atraso entre a origem responder
 *    e nós percebermos — com o cliente parado na tela de processamento. A escada (3 s → 5 s → 8 s
 *    → 15 s) dá granularidade fina no começo, que é quando a resposta costuma chegar, e afrouxa
 *    depois para não martelar a origem numa espera longa.
 *
 * O teto continua em 180 s: é o mesmo da espera de tela, e quem decide o que fazer ao estourar é o
 * Laravel (`degradarParaAcompanhamento`), não este laço.
 */
const ESCADA_MS = [3000, 3000, 5000, 5000, 8000, 8000];
const INTERVALO_LONGO_MS = 15000;

export const aguardarResposta = async (page, sessao, slug, { tetoMs = 180000, escada = ESCADA_MS } = {}) => {
  const limite = Date.now() + tetoMs;
  const comecou = Date.now();
  let ultimo = null;
  let volta = 0;

  while (Date.now() < limite) {
    ultimo = await sondarStatus(page, sessao, slug);

    if (ultimo && !/processando|aguardando/i.test(ultimo)) {
      // Só aqui o payload inteiro é buscado — uma vez, com a paginação completa.
      const r = await resultado(page, sessao, slug);
      log.info('pesquisa respondeu', { slug, status: ultimo, esperaMs: Date.now() - comecou, sondagens: volta + 1 });

      return { respondido: true, status: ultimo, resultado: r };
    }

    const espera = escada[volta] ?? INTERVALO_LONGO_MS;
    volta += 1;

    // Dormir além do teto é tempo morto puro: o laço acordaria só para desistir.
    if (Date.now() + espera >= limite) break;
    await new Promise((x) => setTimeout(x, espera));
  }

  log.aviso('pesquisa não respondeu dentro do teto', { slug, status: ultimo, tetoMs, sondagens: volta });

  return { respondido: false, status: ultimo, resultado: null };
};

/**
 * Ficha da cobrança no SIPE. Grátis, e é a ÚNICA fonte que responde "o dinheiro saiu?" —
 * independente do PNB, que é o lado que costuma cair.
 *
 * 🔴 `vendor_status`/`vendor_protocol` são o que fecha o diagnóstico: `status: "Efetivado"` com
 * `vendor_status: null` significa **pago e o PNB ainda não foi acionado** — foi exatamente o estado
 * do pedido `PB260800065219` em 2026-08-19, com o portal deles em manutenção. Sem esta chamada, esse
 * caso parece "sumiu o pedido"; com ela, é "eles nos devem o serviço", que é outra conversa.
 */
export const cobrancaSipe = async (page, sessao, cobrancaId) => {
  const r = await api(page, sessao, 'GET', `/v1/sipe/payment/${cobrancaId}/get_by_id`);
  const c = r?.result ?? r ?? {};

  return {
    cobrancaId: c.id ?? cobrancaId,
    protocolo: c.protocol ?? null,
    status: c.status ?? null,
    formaPagamento: c.payment_method ?? null,
    valor: c.order_amount === undefined ? null : Number(c.order_amount),
    pagoEm: c.status_date ?? null,
    venceEm: c.due_date ?? null,
    // Null aqui com status Efetivado = pagamos e o serviço não começou.
    vendorStatus: c.vendor_status ?? null,
    vendorProtocolo: c.vendor_protocol ?? null,
    vendorPedidoEm: c.vendor_request_date ?? null,
  };
};

/**
 * 🔴 Retoma o pagamento de um pedido que JÁ existe — o caso "criar-sem-pagar", que é o risco real
 * medido (e aconteceu no primeiro smoke desta rota, por nome de campo desconhecido).
 *
 * Reaproveita o pedido em vez de criar outro: pedido pendente vence em 5 dias e não custa nada,
 * mas criar um segundo para o mesmo alvo é dinheiro em dobro quando os dois forem pagos.
 */
export const pagarPendente = async (page, { slug, cobrancaId, esperar = true }) => {
  if (!config.onr.permitirProtocolo) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, 'pagamento BLOQUEADO: RPA_ONR_PERMITIR_PROTOCOLO=false');
  }

  const sessao = await cunharSessao(page, { margemMs: MARGEM_DOWNLOAD_MS });

  // Sem o uuid da cobrança, pergunta ao portal qual é a do pedido. A reconciliação sempre terá o
  // slug (vem da listagem) e quase nunca terá o uuid — guardar só o slug é o que o F3 consegue.
  const alvo = cobrancaId || (await abrirPagamentoSipe(page, sessao, slug)).pagamentoId;
  const pago = await pagarComSaldo(page, sessao, alvo);

  // 🔴 Vazão (2026-10-08): a espera pela origem (até 180 s) rodava DENTRO da trava da conta e era
  // ~97% do tempo dela — ~20 pedidos/hora. Com `esperar: false` o pagamento volta logo depois do
  // débito e quem pergunta pelo resultado é o Laravel (`AcompanharPesquisaPreviaJob`), em sondas
  // curtas que não seguram a fila. Status nulo: não se inventa "Processando" que ninguém leu.
  if (esperar === false) {
    return { slug, cobrancaId: alvo, pagamento: pago, respondido: false, status: null, resultado: null };
  }

  const espera = await aguardarResposta(page, sessao, slug);

  return {
    slug,
    cobrancaId: alvo,
    pagamento: pago,
    respondido: espera.respondido,
    status: espera.status,
    resultado: espera.resultado,
  };
};

/**
 * Orçamento por UF + as três defesas de dinheiro, ANTES de qualquer efeito no portal: preço
 * conhecido, teto por pedido e saldo suficiente.
 *
 * 🔴 Preço não é uniforme (SP R$ 7,62 × RJ R$ 122,39) e busca em N UFs é N cobranças — orçar não é
 * zelo, é requisito de margem. UF sem preço confiável PARA o fluxo em vez de virar surpresa.
 */
export const orcar = async (page, sessao, ufs) => {
  if (!Array.isArray(ufs) || ufs.length === 0) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'pedido sem UF — cada UF é uma cobrança, não dá para adivinhar');
  }

  const tabela = (await cobertura(page, sessao)).ufs;
  const orcamento = ufs.map((uf) => ({ uf, valor: tabela.find((x) => x.uf === uf)?.valor ?? null }));

  const semPreco = orcamento.filter((x) => x.valor === null || x.valor <= 0);
  if (semPreco.length > 0) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `sem preço confiável para ${semPreco.map((x) => x.uf).join(', ')}`, {
      contexto: { orcamento },
    });
  }

  const total = orcamento.reduce((soma, x) => soma + x.valor, 0);
  if (total > config.onr.tetoEmolumento) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `orçamento R$ ${total.toFixed(2)} acima do teto de R$ ${config.onr.tetoEmolumento.toFixed(2)}`, {
      recuperavel: false,
      contexto: { orcamento, total },
    });
  }

  const disponivel = (await saldo(page, sessao)).saldo;
  if (disponivel !== null && disponivel < total) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, `saldo R$ ${disponivel} insuficiente para R$ ${total.toFixed(2)}`, {
      recuperavel: false,
      contexto: { saldo: disponivel, total },
    });
  }

  return { orcamento, total, saldo: disponivel };
};

/**
 * Cria o pedido e a cobrança — e PARA. Não debita nada.
 *
 * 🔴 Existe para o Laravel gravar `protocolo`, `slug` e `cobranca_uuid` ANTES de qualquer dinheiro
 * sair. Sem isso, um erro no pagamento deixa um pedido no portal que o nosso lado nem sabe que
 * existe — foi exatamente o que aconteceu em 2026-08-19, duas vezes.
 *
 * A cobrança nasce aqui porque `pagamento/sipe` NÃO é idempotente: chamada duas vezes devolve
 * `400 "Já existe um pagamento para esta pesquisa"`. Uma vez só, cedo, e o uuid guardado.
 */
export const criarPedidoComCobranca = async (page, pedido) => {
  const sessao = await cunharSessao(page);
  const orcado = await orcar(page, sessao, pedido.ufs ?? []);
  const criado = await criarPedido(page, sessao, pedido);

  try {
    const cobranca = await abrirPagamentoSipe(page, sessao, criado.slug);

    return { ...criado, cobrancaId: cobranca.pagamentoId, ...orcado };
  } catch (e) {
    // Pedido existe e a cobrança não: o contexto tem de levar os ids, senão o pendente vira órfão.
    e.contexto = { ...(e.contexto ?? {}), protocolo: criado.protocolo, slug: criado.slug };
    throw e;
  }
};

/**
 * 🔴🔴 O FLUXO PAGO INTEIRO. Só roda com `RPA_ONR_PERMITIR_PROTOCOLO=true`.
 *
 * A trava é conferida AQUI e não só no Laravel de propósito: são duas travas, e esta é a que sobra
 * se alguém chamar o container direto. O teto por pedido é a terceira defesa — vale mesmo com a
 * trava aberta, contra a origem mudar de preço.
 */
export const pesquisa = async (page, pedido) => {
  if (!config.onr.permitirProtocolo) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, 'protocolo BLOQUEADO: RPA_ONR_PERMITIR_PROTOCOLO=false', {
      recuperavel: false,
    });
  }

  const sessao = await cunharSessao(page);
  const { orcamento, total, saldo: disponivel } = await orcar(page, sessao, pedido.ufs ?? []);

  log.info('protocolando pesquisa prévia', { ufs: pedido.ufs, total, saldo: disponivel });

  const criado = await criarPedido(page, sessao, pedido);
  // Daqui para baixo existe pedido no portal: toda falha tem de dizer o protocolo, senão vira
  // pendente órfão que ninguém acha.
  try {
    const cobranca = await abrirPagamentoSipe(page, sessao, criado.slug);
    const pago = await pagarComSaldo(page, sessao, cobranca.pagamentoId);
    const espera = await aguardarResposta(page, sessao, criado.slug);

    return {
      ...criado,
      pagamento: pago,
      orcamento,
      total,
      respondido: espera.respondido,
      status: espera.status,
      resultado: espera.resultado,
    };
  } catch (e) {
    e.contexto = { ...(e.contexto ?? {}), protocolo: criado.protocolo, slug: criado.slug, pago: false };
    throw e;
  }
};

/**
 * Status de um pedido, sem trazer o resultado.
 *
 * 🔴 Delega para `sondarStatus`. A versão anterior chamava `resultado()` e paginava os 328
 * cartórios para devolver uma string — o nome prometia leveza e a implementação fazia o contrário.
 * Não tinha chamador, então nunca custou nada; corrigido antes que passasse a ter.
 */
export const statusDoPedido = async (page, sessao, slug) => sondarStatus(page, sessao, slug);

log.info('pnb client carregado', { api: API });

/**
 * ═══ COMPROVANTE OFICIAL ═══
 *
 * 🔴 O PNB NÃO SERVE DOCUMENTO. Medido em 2026-08-20 lendo o bundle do microfrontend
 * (`pesquisaprevia.onr.org.br/assets/search.service-*.js`): nenhum método da camada de API pede
 * `responseType: blob/arraybuffer`, todos devolvem `.data` JSON. "Relatório Impresso" e "Recibo"
 * são páginas Vue (`RelatorioPesquisaPage`, `SearchReceiptPage`) montadas no cliente.
 *
 * Não há rota de PDF para adivinhar — e as dez sondagens da F3 procuravam no host errado:
 * `app.onr.org.br` é só o LANÇADOR (o bundle dele traz a Pesquisa Prévia como item de menu e mais
 * nada); a tela vive em `pesquisaprevia.onr.org.br`, deploy separado. O 401 era rota inexistente,
 * como o handoff suspeitava.
 *
 * Então o comprovante é a TELA DA ORIGEM impressa. Não é contorno: é exatamente o que o
 * `site_receipt` da InfoSimples é — a página do órgão capturada, não peça autorada por nós.
 */
const APP_PESQUISA_PREVIA = process.env.RPA_ONR_PP_BASE ?? 'https://pesquisaprevia.onr.org.br';
// Gate de sessão do `ProtectedLayout`. Fora de `/v1/pnb/` — por isso a rota `leitura` do
// servidor, que confina o caminho, nunca conseguiu alcançá-lo.
const VERIFY_TOKEN = '/v2/sga/user/verify_token';

/** Estatísticas oficiais da pesquisa: o ALCANCE da busca, assinado pela origem. Grátis. */
export const estatisticas = async (page, sessao, slug) =>
  (await api(page, sessao, 'GET', `/v1/pnb/pesquisa_previa/pesquisa/${slug}/estatisticas`))?.result ?? null;

/** Recibo do pagamento do emolumento. Grátis. */
export const reciboPagamento = async (page, sessao, slug) =>
  (await api(page, sessao, 'GET', `/v1/pnb/pesquisa_previa/pesquisa/${slug}/pagamento/recibo`))?.result ?? null;

/** Leituras independentes do mesmo pedido pago, sem somar as duas latências. */
export const leiturasOficiais = async (page, sessao, slug) => {
  const leituras = await Promise.allSettled([
    estatisticas(page, sessao, slug),
    reciboPagamento(page, sessao, slug),
  ]);
  // Aguarda ambas mesmo na falha: comPagina não pode fechar a página com fetch ainda em voo.
  const falha = leituras.find((leitura) => leitura.status === 'rejected');
  if (falha) throw falha.reason;

  return { estatisticas: leituras[0].value, recibo: leituras[1].value };
};

/**
 * Imprime a tela oficial do relatório em PDF.
 *
 * 🔴 O app standalone lê a credencial do `localStorage` (`accessToken` e
 * `currentProfile.profile_id` — conferido no interceptor do `auth.service`). A semente vai por
 * `evaluateOnNewDocument` para o valor JÁ ESTAR LÁ quando o SPA bootar: gravar depois do boot chega
 * tarde, o interceptor sai sem token e a tela cai em login.
 */
export const comprovanteOficial = async (page, slug, { forcar = false, somenteLeituras = false } = {}) => {
  const rede = [];
  page.on('response', (r) => {
    const url = r.url();
    if (url.includes('/pnb/')) rede.push({ status: r.status(), url: url.slice(0, 180) });
  });

  const sessao = await cunharSessao(page);

  // 🔴 As leituras vêm ANTES de sair da origem do app: `api()` roda `fetch` DENTRO da página e
  // depende da origem para o CORS passar. Buscar depois de navegar para o outro host seria apostar
  // que a api2 libera a origem nova — aposta desnecessária, os dados são os mesmos.
  const oficiais = await leiturasOficiais(page, sessao, slug);

  // 🔴 `somenteLeituras`: os números SEM a impressão, em ~1 s em vez de ~10 s.
  //
  // Existe porque as duas coisas têm urgências diferentes. Os números alimentam o card e o
  // comprovante sintético — que na busca NEGATIVA é o documento final, já que o ONR não emite
  // relatório sem achado — então eles precisam estar prontos quando o cliente vê o resultado.
  // A impressão é peça de arquivo: chegar alguns segundos depois não muda nada para ele, e tirá-la
  // do caminho crítico devolve ~10 s de tela.
  if (somenteLeituras) {
    return { slug, estado_tela: 'somente-leituras', caminho: null, caminhoLaravel: null, oficiais, rede };
  }

  // 🔴 REEMISSÃO É O MESMO ARQUIVO, não uma impressão nova.
  //
  // O relatório de um pedido respondido não muda: o pedido está fechado e pago. Reimprimir a cada
  // pedido de download gastaria uma corrida de browser para produzir bytes diferentes do MESMO
  // documento — e comprovante que muda a cada download não serve para auditoria, porque duas
  // cópias do mesmo ato não batem. `forcar` existe para o caso de o arquivo em disco estar
  // corrompido, e só.
  const pasta = join(config.comprovante.diretorio, 'pesquisa-previa');
  const arquivo = `relatorio__${slug}.pdf`;
  const destino = join(pasta, arquivo);
  const caminhoLaravel = `rpa/pesquisa-previa/${arquivo}`;

  if (!forcar) {
    const jaExiste = await stat(destino).catch(() => null);
    if (jaExiste?.size > 0) {
      log.info('comprovante oficial reaproveitado do volume', { slug, bytes: jaExiste.size });

      return {
        slug,
        // 🔴 `estado_tela`, NUNCA `estado`: o servidor devolve `estado: SUCESSO|FALHA` no envelope e
        // o spread desta função vem DEPOIS — reusar o nome sobrescrevia o envelope e fazia toda
        // impressão bem-sucedida chegar no Laravel marcada como FALHA, com o payload certo embaixo.
        estado_tela: 'reaproveitado',
        bytes: jaExiste.size,
        caminho: destino,
        caminhoLaravel,
        oficiais,
        rede,
      };
    }
  }

  // 🔴 O GATE DO APP TEM ORÇAMENTO MENOR QUE O NOSSO — e é só isso que separa o comprovante do
  // "Sessão não autenticada".
  //
  // `ProtectedLayout` chama `GET /v2/sga/user/verify_token` com `AbortSignal.timeout(10000)`, uma
  // vez, sem retry. A API do ONR pendura de forma intermitente (é o motivo do laço em `api()`,
  // medido: ~1 em 2 chamadas). Passando de 10 s, o gate aborta e a tela morre — com o token
  // perfeitamente válido, as leituras acima respondendo 200 na mesma corrida.
  //
  // Então buscamos a MESMA resposta, do MESMO endpoint, com a MESMA credencial, usando o nosso
  // orçamento (12 s × 3), e a servimos ao gate.
  //
  // 🔴 Só o SUCESSO é replicado. Se `verify_token` falhar de verdade, `verificacao` fica null,
  // nada é interceptado e a tela mostra "Sessão não autenticada" como deve. Nunca fabricamos
  // autenticação: no máximo entregamos, com mais paciência, a resposta que a origem já deu.
  const verificacao = await api(page, sessao, 'GET', VERIFY_TOKEN).catch((e) => {
    log.aviso('verify_token não respondeu nem com o nosso orçamento', { erro: e.message });

    return null;
  });

  if (verificacao) {
    await page.setRequestInterception(true);
    page.on('request', (req) => {
      const url = req.url();

      if (!url.includes(VERIFY_TOKEN)) return req.continue().catch(() => undefined);

      // O preflight precisa passar liberado, senão o navegador nem chega a fazer o GET.
      if (req.method() === 'OPTIONS') {
        return req
          .respond({
            status: 204,
            headers: {
              'access-control-allow-origin': APP_PESQUISA_PREVIA,
              'access-control-allow-headers': '*',
              'access-control-allow-methods': 'GET,POST,OPTIONS',
            },
          })
          .catch(() => undefined);
      }

      return req
        .respond({
          status: 200,
          contentType: 'application/json',
          headers: { 'access-control-allow-origin': APP_PESQUISA_PREVIA },
          body: JSON.stringify(verificacao),
        })
        .catch(() => undefined);
    });
  }

  await page.evaluateOnNewDocument(
    ({ token, perfilId }) => {
      try {
        window.localStorage.setItem('accessToken', token);
        window.localStorage.setItem('currentProfile', JSON.stringify({ profile_id: perfilId }));
      } catch {
        // origem sem storage: a espera do seletor abaixo denuncia, não mascara
      }
    },
    { token: sessao.token, perfilId: sessao.perfilId },
  );

  // 🔴 `/protected` NÃO é enfeite: é a rota RAIZ do router (`/` redireciona para ela) e as telas
  // são filhas dela. Sem o prefixo o SPA monta e não casa rota nenhuma — tela branca, sem erro.
  // 🔴 A NAVEGAÇÃO É RETENTADA, e o motivo é o mesmo do laço em `api()`: a API do ONR pendura de
  // forma INTERMITENTE. O `ProtectedLayout` do app chama `verifyToken` com
  // `AbortSignal.timeout(10000)` — se aquela chamada passar de 10 s, o gate aborta e a tela morre
  // em "Sessão não autenticada", com o token perfeitamente válido (as leituras da API acima
  // respondem 200 na mesma corrida). É falha de janela, não de credencial, e uma tentativa só
  // transforma lentidão da origem em comprovante perdido.
  // 🔴 A TELA MONTA PROGRESSIVAMENTE — esperar por relógio é errado aqui.
  //
  // O relatório de SP varre 328 cartórios e a página os pagina, mostrando "Carregando
  // relatório... N%". Um teto fixo de 30 s cortava a corrida em 46%: não era falha da origem, era
  // impaciência nossa. E aumentar o número fixo só troca um chute por outro maior.
  //
  // Então esperamos o PROGRESSO, não o relógio: enquanto a porcentagem sobe, seguimos esperando;
  // quando ela para de subir por `PARADA_MS`, desistimos. Uma tela que avança devagar termina;
  // uma tela travada é detectada em segundos, em vez de consumir o teto inteiro.
  const TETO_TELA_MS = 300_000;
  const PARADA_MS = 45_000;
  const TENTATIVAS_TELA = 2;

  let estado = 'sem-container';

  for (let tentativa = 1; tentativa <= TENTATIVAS_TELA; tentativa += 1) {
    await page.goto(`${APP_PESQUISA_PREVIA}/protected/relatorio/${slug}`, { waitUntil: 'domcontentloaded' });

    const limite = Date.now() + TETO_TELA_MS;
    let ultimoAvanco = Date.now();
    let progresso = -1;

    while (Date.now() < limite) {
      const visao = await page
        .evaluate(() => {
          for (const classe of ['ready-container', 'error-container', 'empty-container']) {
            if (document.querySelector(`.${classe}`)) return { estado: classe, progresso: null };
          }
          const texto = document.body?.innerText ?? '';
          const casado = texto.match(/(\d+)\s*%/);

          return { estado: null, progresso: casado ? Number(casado[1]) : null };
        })
        .catch(() => null);

      if (visao?.estado) {
        estado = visao.estado;
        break;
      }

      if (visao?.progresso !== null && visao?.progresso !== undefined && visao.progresso > progresso) {
        progresso = visao.progresso;
        ultimoAvanco = Date.now();
      }

      if (Date.now() - ultimoAvanco > PARADA_MS) {
        estado = progresso >= 0 ? `parada-em-${progresso}%` : 'sem-container';
        break;
      }

      await new Promise((r) => setTimeout(r, 1000));
    }

    if (String(estado).includes('ready') || String(estado).includes('empty')) break;

    log.aviso('tela do relatório não ficou pronta, retentando', { slug, tentativa, estado, progresso });
    if (tentativa < TENTATIVAS_TELA) await new Promise((r) => setTimeout(r, BACKOFF_MS));
  }

  // 🔴 TELA VAZIA NÃO É FALHA — é a origem dizendo que não tem o que documentar.
  //
  // A página monta a lista com `itens.filter((n) => !n.indisponivel && n.gerou_ocorrencias)`: SÓ
  // cartório com ocorrência. Busca sem achado dá lista vazia e a tela cai em "Nenhum dado
  // encontrado para este relatório" — o ONR simplesmente não emite relatório para negativa.
  //
  // Tratar isso como erro seria mentir duas vezes: marcaria defeito nosso onde não há, e faria o
  // chamador retentar uma impressão que nunca vai existir. Devolvemos o desfecho, e o Laravel cai
  // no comprovante sintético — que no negativo é o ÚNICO documento que o cliente vai ter.
  if (String(estado).includes('empty')) {
    log.info('origem não emite relatório para esta pesquisa', { slug, estado });

    return { slug, estado_tela: estado, caminho: null, caminhoLaravel: null, motivo: 'origem-nao-emite', oficiais, rede };
  }

  if (!String(estado).includes('ready')) {
    // O diagnóstico vai JUNTO da falha: sem a URL final e o texto da tela, "não ficou pronta" é
    // indistinguível de rota errada, sessão recusada e layout novo — três consertos diferentes.
    const visto = await page
      .evaluate(() => ({
        url: location.href,
        titulo: document.title,
        texto: (document.body?.innerText ?? '').replace(/\s+/g, ' ').slice(0, 300),
      }))
      .catch(() => null);

    // 🔴 NÃO LEVANTA — devolve o desfecho COM os números oficiais.
    //
    // `estatisticas` e `recibo` já foram buscados no começo desta função. Levantar aqui jogava fora
    // dado que já está na mão, e o Laravel caía no comprovante sintético SEM o alcance da busca da
    // origem — exatamente o que dá valor ao documento. Perder a impressão é ruim; perder a
    // impressão E os números é pior, e era evitável.
    //
    // `motivo` separa o que é da origem do que é nosso: `origem-nao-emite` acima é desfecho
    // legítimo, `tela-nao-montou` aqui é defeito a investigar. O log sai como erro para não virar
    // falha silenciosa só porque a resposta é 200.
    log.erro('tela do relatório não ficou pronta', { slug, estado, visto });

    return {
      slug,
      estado_tela: estado,
      caminho: null,
      caminhoLaravel: null,
      motivo: 'tela-nao-montou',
      visto,
      oficiais,
      rede,
    };
  }

  // 🔴 `.ready-container` é ANTESSALA, não o relatório: a tela diz "Relatório pronto. Clique no
  // botão abaixo para imprimir." Imprimir a página aqui rende um PDF de 12 KB com essa frase — o
  // primeiro resultado desta rota, e um comprovante que não comprova nada.
  //
  // O documento de verdade é montado em JS como STRING e injetado num iframe escondido via
  // `srcdoc`, e só então o app chama `contentWindow.print()`. Então clicamos, capturamos o
  // `srcdoc` — que É o HTML oficial do ONR — e imprimimos ELE.
  await page.evaluate(() => {
    const botao = [...document.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Imprimir');
    if (!botao) throw new Error('botão Imprimir não encontrado na tela pronta');
    botao.click();
  });

  const html = await page
    .waitForFunction(
      () => {
        const frame = document.querySelector('iframe[srcdoc]');
        const doc = frame?.srcdoc ?? '';
        return doc.length > 500 ? doc : null;
      },
      { timeout: 60_000, polling: 250 },
    )
    .then((h) => h.jsonValue());

  // `<base>` porque o HTML do relatório sai do iframe com URLs relativas ao host do app; servido
  // como conteúdo desta aba, sem base, o logo e a folha de estilo dele viram 404 silencioso.
  await page.setContent(html.replace(/<head>/i, `<head><base href="${APP_PESQUISA_PREVIA}/">`), {
    waitUntil: 'networkidle0',
  });

  const pdf = await page.pdf({ format: 'A4', printBackground: true, preferCSSPageSize: true });

  // 🔴 O PDF vai para DISCO, não para o corpo da resposta. `app_storage` é o mesmo volume que o
  // Laravel monta, então `ComprovanteArquivador::adotar()` pega o arquivo sem transferência — e um
  // relatório de 328 cartórios em base64 dentro de um JSON é megabytes atravessando a rede interna
  // por nada. `caminhoLaravel` é relativo ao disco `local` (storage/app), que é o que o adotador
  // espera receber.
  await mkdir(pasta, { recursive: true });
  await writeFile(destino, pdf, { mode: 0o640 });

  log.info('comprovante oficial impresso', { slug, bytes: pdf.length });

  return {
    slug,
    estado_tela: estado,
    bytes: pdf.length,
    caminho: destino,
    caminhoLaravel,
    oficiais,
    rede,
  };
};
