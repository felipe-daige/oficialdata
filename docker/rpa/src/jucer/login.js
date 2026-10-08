import { randomUUID } from 'node:crypto';

import { config } from '../config.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';
import { armarDesafio, lerDesafio, recarregarDesafio, responderDesafio } from './desafio.js';

/**
 * Login no Empresa Fácil de Rondônia (Sigfácil) pelo **Login Único do gov.br**, com certificado
 * digital A1.
 *
 * Contrato medido e as armadilhas: docs/provedores/jucer/junta-comercial-ro.md
 *
 * O caminho tem quatro obstáculos, e nenhum deles dá erro legível quando você erra:
 *
 * 1. 🔴 **O `www.` não é decoração.** Sem ele o SPA quebra no boot (`match()` do hostname devolve
 *    `null`) e o redirect de login aponta para `empresafacil-auth.ro.gov.br`, que é **NXDOMAIN**
 *    no DNS público. Com `www.`, o destino é `auth.empresafacil.ro.gov.br`, que existe.
 * 2. 🔴 **Clique no botão do certificado não faz nada** — ele é `type=submit` num formulário cujo
 *    campo de CPF é `required`, e a validação HTML5 barra o envio em silêncio. Daí o
 *    `formnovalidate` + a remoção do `required`.
 * 3. 🔴 **O envio sem token de hCaptcha chega ao host de mTLS e volta `ERL0033600`** — e o token
 *    NÃO pode vir pronto de fora. Farm devolve `h-captcha-response` bem formado que o gov.br
 *    recusa (`ERL0033800` pelo certificado, `ERL0000900` pelo CPF; medido em 2026-08-29 nos dois
 *    modos do 2Captcha, com e sem proxy). O token tem de NASCER nesta aba: quem resolve o desafio
 *    visual aqui é `./desafio.js`, e o serviço externo só diz quais ladrilhos clicar.
 * 4. 🔴 **A origem barra IP estrangeiro.** Chromium sai pelo proxy BR (`RPA_PROXY_*`) — sem ele
 *    nem a tela abre.
 *
 * Quem apresenta o certificado é o próprio chromium, pelo banco NSS montado no boot
 * (`src/certificado.js`) mais a política `AutoSelectCertificateForUrls` da imagem. Se o modal de
 * escolha aparecer, a corrida trava até o timeout: é invisível ao puppeteer.
 */

const PAGINA_LOGIN = '/certidao-online/login';

/**
 * 🔴 O User-Agent é PARTE do token do hCaptcha.
 *
 * Quem resolve o desafio declara um UA; se o navegador que ENVIA o token anuncia outro, a origem
 * responde "Captcha inválido" — foi o `ERL0033800` de 2026-08-29, com o certificado e o proxy
 * corretos. O chromium headless ainda por cima anuncia `HeadlessChrome`, que muitos anti-robô
 * recusam sozinho.
 *
 * Então há UM valor só: ele é aplicado na aba, viaja na resposta do `abrir` e vai junto na tarefa
 * do 2Captcha.
 *
 * 🔴 **E ele é DERIVADO do chromium da imagem, não escrito à mão.** Um UA fixo envelhece sozinho:
 * em 2026-08-29 a constante declarava `Chrome/126` contra um chromium **151**, e as client hints
 * (`Sec-CH-UA`, que o hCaptcha lê) continuavam entregando a versão real — UA e hints se
 * contradizendo é sinal de automação de graça. Derivando, o único ajuste é trocar `HeadlessChrome`
 * por `Chrome`, que é justamente a marca que muitos anti-robô recusam sozinha.
 */
let uaCache = null;

export const uaDoNavegador = async (page) => {
  if (uaCache) return uaCache;

  const bruto = await page.browser().userAgent();
  uaCache = bruto.replace('HeadlessChrome/', 'Chrome/');

  return uaCache;
};
const HOST_MTLS = 'certificado.sso.acesso.gov.br';
const HOST_SSO = 'sso.acesso.gov.br';

/**
 * Espião PERMANENTE da aba: registra todo POST de login e toda resposta do gov.br.
 *
 * 🔴 Tem de ser instalado na ABERTURA, não no `entrar`. Desde que a página passou a enviar o
 * formulário sozinha (assim que o captcha cai), o POST acontece ANTES de qualquer chamada nossa —
 * um espião montado no `entrar` chega depois do fato e não registra nada. Foi o que deixou a
 * corrida de 2026-08-29 sem o tamanho do `h-captcha-response`, que é justamente o número que separa
 * "o gov.br recusou um token bom" de "a página enviou o campo vazio".
 */
const espionar = (page) => {
  page.on('request', (req) => {
    if (req.method() !== 'POST') return;

    const u = req.url();
    if (!u.includes(HOST_MTLS) && !u.includes(HOST_SSO)) return;

    const corpo = req.postData() ?? '';
    const campos = corpo.split('&').map((par) => {
      const [k, v = ''] = par.split('=');

      return `${k}(${v.length})`;
    });

    log.info('jucer: POST de login', {
      destino: u.slice(0, 90),
      campos: campos.slice(0, 12).join(' '),
      bytes: corpo.length,
    });
  });

  page.on('response', (res) => {
    const u = res.url();
    if (!u.includes(HOST_MTLS) && !u.includes(HOST_SSO)) return;
    if (/\.(js|css|png|jpg|svg|woff2?|ico)(\?|$)/.test(u)) return;

    log.info('jucer: resposta do login', {
      status: res.status(),
      url: u.slice(0, 130),
      location: (res.headers()?.location ?? '').slice(0, 160),
    });
  });
};

/** Espera a tela do Login Único e devolve a URL exata, com o `authorization_id` efêmero. */
export const abrirTelaGovBr = async (page) => {
  const alvo = `${config.jucer.portal}${PAGINA_LOGIN}`;

  await page.setUserAgent(await uaDoNavegador(page));
  espionar(page);
  await page.goto(alvo, { waitUntil: 'networkidle2' });

  const url = page.url();

  if (!url.includes(HOST_SSO)) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `esperava cair no Login Único e caí em ${url.slice(0, 120)}`,
      { recuperavel: true },
    );
  }

  // `networkidle2` não serve de sinal aqui: o badge do hCaptcha mantém tráfego e a rede nunca
  // assenta de verdade. Quem diz que a tela está pronta é o próprio botão.
  const temBotao = await page.waitForSelector('#login-certificate', { timeout: 20000 }).catch(() => null);

  if (!temBotao) {
    throw new FalhaRpa(
      CODIGO.SELETOR_AUSENTE,
      'a tela do gov.br não trouxe a opção de certificado digital',
    );
  }

  return url;
};

/**
 * Injeta o token, arma o formulário e envia para o host de mTLS.
 *
 * `form.submit()` (e não o clique) é deliberado: o clique passa pelo JS da página, que dispara o
 * hCaptcha de novo e descarta o token que acabamos de pagar.
 */
export const aguardarEntrada = async (page) => {
  // 🔴 **Nós não enviamos mais nada.** Quem enviou foi o JavaScript do gov.br, no instante em que o
  // captcha caiu — pelo botão que clicamos em `armarDesafio` e pelo caminho que ele mesmo monta
  // (`submitOperationForm` renomeia `operation-field` para `operation` e aponta o formulário para o
  // host de mTLS). Montar esse envio à mão foi o que produziu `Captcha inválido` a corrida inteira
  // de 2026-08-29, com token bom e certificado bom.
  //
  // Sobra esperar a navegação assentar e ler a tela. O `Location` e o `ERL…` são a evidência, e o
  // espião existe porque "recusou o certificado" e "recusou o captcha" chegam iguais sem ele.
  // A navegação pode já ter acontecido enquanto o Laravel voltava do classificador — por isso o
  // `catch`: ausência de navegação NOVA não é falha, é chegada adiantada.
  await page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 20000 }).catch(() => null);

  // O gov.br encadeia 302s; sem uma pausa, a leitura pega a tela do meio do caminho.
  await new Promise((r) => setTimeout(r, 1500));

  return diagnosticar(page);
};

/**
 * Traduz o estado final da tela num veredito. A origem não devolve código: o que existe é a URL de
 * destino e, quando dá errado, uma frase com identificador (`ERL…`) dentro da própria tela do
 * gov.br — é ela que separa "certificado recusado" de "captcha inválido".
 */
/**
 * Print + texto da tela no ponto exato da recusa. Vive junto do diagnóstico porque é dele que a
 * evidência serve: o `authorization_id` morre com a sessão e a tela não se reproduz depois.
 */
const guardarEvidencia = async (page, rotulo) => {
  const destino = `/dados/app/rpa-recon-jucer/${Date.now()}-${rotulo}.png`;

  try {
    await page.screenshot({ path: destino });

    return destino;
  } catch (e) {
    log.aviso('não consegui guardar a evidência da recusa', { erro: e.message });

    return null;
  }
};

const diagnosticar = async (page) => {
  const url = page.url();

  const texto = await page
    .evaluate(() => document.body.innerText.replace(/\s+/g, ' ').slice(0, 400))
    .catch(() => '');

  // 🔴 O teste é pelo HOSTNAME, nunca por substring da URL inteira. O `client_id` do gov.br é
  // literalmente `auth.empresafacil.ro.gov.br`: um `includes('empresafacil.ro.gov.br')` casa na
  // QUERY STRING e declara sucesso ainda parado na tela de login. Custou uma corrida paga.
  const host = (() => {
    try {
      return new URL(url).hostname;
    } catch {
      return '';
    }
  })();

  if (host.endsWith('empresafacil.ro.gov.br')) {
    return { autenticado: true, url, host, mensagem: null };
  }

  const erl = texto.match(/ERL\d{6,}/)?.[0] ?? null;

  if (erl) {
    // A tela do gov.br não explica o código; a mensagem visível é a única pista, e ela some com a
    // sessão. Guardar a evidência aqui é o que separa "diagnosticar" de "tentar de novo e torcer".
    const evidencia = await guardarEvidencia(page, `erl-${erl}`);

    throw new FalhaRpa(
      CODIGO.CREDENCIAL_RECUSADA,
      `o gov.br recusou o login (${erl}) — token de captcha ou certificado não aceitos`,
      { recuperavel: true, detalhe: { erl, url, host, texto: texto.slice(0, 300), evidencia } },
    );
  }

  if (host === HOST_SSO || host === HOST_MTLS) {
    const evidencia = await guardarEvidencia(page, 'sem-erro-declarado');

    log.aviso('jucer: login voltou à tela do gov.br', { url, host, texto: texto.slice(0, 200), evidencia });

    throw new FalhaRpa(
      CODIGO.DESAFIO_ANTIBOT,
      'o gov.br devolveu a própria tela de login sem erro declarado — captcha recusado, certificado não apresentado, ou os dois',
      { recuperavel: true, detalhe: { url, host, textoInicial: texto.slice(0, 200), evidencia } },
    );
  }

  throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `destino inesperado após o login: ${url.slice(0, 140)}`);
};

/**
 * Sessões abertas entre as duas chamadas.
 *
 * São DUAS porque o token do hCaptcha nasce fora daqui: o Laravel precisa da URL exata da tela
 * (com `authorization_id`, que é efêmero) para pedir o token ao CapSolver, e o envio tem de
 * acontecer NA MESMA aba — `authorization_id` novo invalida o token já pago. É o mesmo desenho da
 * criação de certidão no TJMG, e pelo mesmo motivo.
 */
const sessoes = new Map();

const TETO_MS = 5 * 60 * 1000;
const MAXIMO = 3;

export const abrirSessaoJucer = async (abrirContexto) => {
  if (sessoes.size >= MAXIMO) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `já há ${sessoes.size} sessões de login abertas (teto ${MAXIMO})`,
      { recuperavel: true },
    );
  }

  const { contexto, page } = await abrirContexto();
  const id = randomUUID();

  try {
    const urlLogin = await abrirTelaGovBr(page);

    sessoes.set(id, { contexto, page, expiraEm: Date.now() + TETO_MS });
    log.info('jucer: sessão de login aberta', { sessao: id });

    return {
      estado: ESTADO.SUCESSO,
      sessao: id,
      urlLogin,
      sitekey: config.jucer.govbrSitekey,
      // Vai para o resolvedor de captcha: token e navegador têm de declarar o MESMO UA.
      userAgent: await uaDoNavegador(page),
      expiraEmMs: TETO_MS,
    };
  } catch (e) {
    await page.close().catch(() => null);
    await contexto.close().catch(() => null);
    throw e;
  }
};

/** Sessão viva, ou o erro certo. Todas as etapas do desafio passam por aqui. */
const exigirSessao = (id) => {
  const sessao = sessoes.get(id);

  if (!sessao) {
    throw new FalhaRpa(
      CODIGO.SESSAO_EXPIRADA,
      'sessão de login inexistente ou já vencida — abra outra',
      { recuperavel: true },
    );
  }

  // Cada etapa do desafio renova o teto: a classificação externa leva ~20 s por rodada, e uma
  // sessão que morre no meio joga fora as rodadas já pagas.
  sessao.expiraEm = Date.now() + TETO_MS;

  return sessao;
};

/**
 * Etapa 2a — arma o widget (na primeira chamada) e devolve a rodada corrente para classificar.
 *
 * Idempotente por desenho: chamar de novo depois de responder devolve a rodada SEGUINTE, e é assim
 * que o Laravel percorre o laço sem precisar saber quantas rodadas o gov.br vai pedir.
 */
export const desafioSessaoJucer = async ({ sessao: id, operacao, cpf }) => {
  const sessao = exigirSessao(id);

  await armarDesafio(sessao.page, { operacao: operacao ?? 'login-certificate', cpf });

  const rodada = await lerDesafio(sessao.page);

  return { estado: ESTADO.SUCESSO, sessao: id, ...rodada };
};

/**
 * Etapa 2b — clica os ladrilhos que a classificação apontou.
 *
 * Devolve `pronto: true` com o token quando foi a última rodada; `trocou: true` quando o gov.br
 * pediu outra (o Laravel volta ao `desafio`); e `trocou: false` quando a tela não se mexeu — que é
 * recusa silenciosa, não motivo para classificar a mesma imagem de novo.
 */
export const responderDesafioSessaoJucer = async ({ sessao: id, cliques }) => {
  const sessao = exigirSessao(id);

  if (!Array.isArray(cliques) || cliques.length === 0) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'cliques é obrigatório e não pode ser vazio');
  }

  const r = await responderDesafio(sessao.page, cliques);

  return { estado: ESTADO.SUCESSO, sessao: id, ...r };
};

/**
 * Etapa 2c — pede uma rodada NOVA quando a classificação não deu conta.
 *
 * `Workers could not solve the Captcha` acontece, e abortar por causa dela joga fora as rodadas já
 * pagas E o `authorization_id`, que não se recupera. Recarregar troca as imagens.
 */
export const recarregarDesafioSessaoJucer = async ({ sessao: id }) => {
  const sessao = exigirSessao(id);
  const r = await recarregarDesafio(sessao.page);

  return { estado: ESTADO.SUCESSO, sessao: id, ...r };
};

export const entrarSessaoJucer = async ({ sessao: id }) => {
  const sessao = exigirSessao(id);

  try {
    const resultado = await aguardarEntrada(sessao.page);

    // Autenticou: a aba SEGUE VIVA, porque é ela que carrega a sessão para pedir a certidão.
    sessao.expiraEm = Date.now() + TETO_MS;

    return { estado: ESTADO.SUCESSO, ...resultado, sessao: id };
  } catch (e) {
    // Falhou: a aba não serve mais (o `authorization_id` foi queimado) e segurá-la só vaza memória.
    await descartarSessaoJucer(id, 'login recusado');
    throw e;
  }
};

/** Idempotente de propósito: é chamada do sucesso, da falha e do varredor. */
export const descartarSessaoJucer = async (id, motivo) => {
  const sessao = sessoes.get(id);
  if (!sessao) return;

  sessoes.delete(id);

  try {
    await sessao.page.close();
    await sessao.contexto.close();
  } catch {
    // aba já morta: era o objetivo
  }

  log.info('jucer: sessão descartada', { sessao: id, motivo });
};

/** Sem isto, um `entrar` que nunca chega deixa um contexto de chromium vivo dentro de 1 g de VPS. */
export const varrerSessoesJucer = async () => {
  const agora = Date.now();

  for (const [id, sessao] of sessoes) {
    if (sessao.expiraEm <= agora) {
      await descartarSessaoJucer(id, 'teto de espera estourou');
    }
  }
};

export const sessoesJucerEstado = () => ({ abertas: sessoes.size, maximo: MAXIMO, tetoMs: TETO_MS });
