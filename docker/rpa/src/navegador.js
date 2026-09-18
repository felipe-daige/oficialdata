import puppeteerCore from 'puppeteer-core';
import { addExtra } from 'puppeteer-extra';
import Stealth from 'puppeteer-extra-plugin-stealth';

import { config } from './config.js';
import { garantirProxyLocal } from './proxy-local.js';
import { CODIGO, FalhaRpa } from './erros.js';
import { laneCndtEmUso, serialEmUso } from './fila.js';
import { log } from './log.js';
import { aplicarPerfilHumano } from './perfil-humano.js';

/**
 * Ciclo de vida do chromium: 1 browser, 1 aba, reciclado a cada N execuções.
 *
 * Os flags não são cargo cult:
 *  - `--no-sandbox`: o sandbox do chromium precisa de CAP_SYS_ADMIN, que este container não tem (e
 *    não vai ter). O isolamento aqui é o container, não o sandbox do browser.
 *  - `--disable-dev-shm-usage` está AUSENTE de propósito: o compose dá `shm_size: 512m` justamente
 *    para o /dev/shm real funcionar. Desligar os dois ao mesmo tempo joga tudo em disco e o
 *    chromium fica lento sem motivo.
 *  - `--max-old-space-size`: teto de heap do V8 dentro do teto de 1 g do cgroup. Sem ele o node
 *    dimensiona o heap pela memória da MÁQUINA (7,7 g) e o OOM killer chega antes do GC.
 */
const FLAGS = [
  '--no-sandbox',
  '--disable-setuid-sandbox',
  // 🔴 `--disable-gpu` SAIU, e no lugar entraram as três flags de GL abaixo. Não é ajuste de
  // desempenho: é o item de maior peso do disfarce contra pontuação de risco.
  //
  // Sem elas, `canvas.getContext('webgl')` devolve **null** dentro do contêiner — e máquina de
  // gente de verdade SEMPRE tem WebGL. Contexto ausente denuncia mais do que renderizador por
  // software. Medido em 2026-09-01 contra o hCaptcha da Receita: duas corridas idênticas em tudo
  // menos nisto deram `023 CaptchaFalhaValidacao` e `200 Sucesso`
  // (docs/plataforma/rpa/README.md § Perfil do navegador).
  '--use-gl=angle',
  '--use-angle=swiftshader',
  '--enable-unsafe-swiftshader',
  // O `screen` do headless nasce 800×600 e `page.setViewport()` NÃO o altera — muda só a janela.
  // Por isso o contêiner roda HEADFUL sob `xvfb-run --server-args="-screen 0 1920x1080x24"` (o
  // `CMD` do Dockerfile), e a janela é 1920×**1040**, não 1080: numa tela de 1080 com barra de
  // tarefas de 40 px, janela de 1080 seria uma janela maior que a área útil do monitor. Era o que
  // a auditoria de perfil pegou — `outerHeight` 1165 contra `screen.height` 1080.
  '--window-size=1920,1040',
  '--lang=pt-BR',
  '--disable-extensions',
  '--disable-background-networking',
  '--disable-background-timer-throttling',
  '--disable-renderer-backgrounding',
  '--no-first-run',
  '--no-default-browser-check',
  // O chromium do Debian sobe um `chrome_crashpad_handler` que aborta o lançamento inteiro quando
  // não recebe `--database`. Não queremos relatório de crash de qualquer forma — o comprovante é a
  // nossa evidência.
  '--disable-crash-reporter',
  '--disable-breakpad',
  '--js-flags=--max-old-space-size=256',
];

/**
 * Flags de lançamento + o proxy, quando houver.
 *
 * `--proxy-server` NÃO aceita usuário e senha na URL (o chromium descarta o userinfo em silêncio e
 * a origem devolve 407): a credencial é respondida por `page.authenticate`, abaixo. E
 * `--proxy-bypass-list` mantém o localhost fora do túnel, senão a sonda de saúde do próprio
 * container sai para o Brasil e volta.
 */
const flagsDeLancamento = (proxyLocal = null) => {
  const f = [...FLAGS];

  if (config.proxy.ativo && config.proxy.servidor) {
    // 🔴 Quando o proxy de cima exige autenticação, o Chrome NÃO fala com ele direto: fala com a
    // ponte local de `proxy-local.js`, que injeta a credencial já no primeiro CONNECT. Medido em
    // 2026-09-14: sem a ponte, o IPRoyal derruba o CONNECT anônimo e a navegação morre em
    // ERR_TUNNEL_CONNECTION_FAILED, sem o `407` que faria o Chrome tentar de novo com senha.
    f.push(`--proxy-server=${proxyLocal ?? config.proxy.servidor}`);
    // Com a ponte em 127.0.0.1, o bypass de loopback teria excluído a PRÓPRIA ponte do túnel.
    if (!proxyLocal) f.push('--proxy-bypass-list=<-loopback>');
  }

  return f;
};

/**
 * `puppeteer-extra` + stealth, envolvendo o MESMO `puppeteer-core` que já era usado.
 *
 * O plugin cobre ~20 evasões conhecidas — entre elas o vazamento de `Runtime.enable` do CDP, que
 * **nenhum patch escrito à mão alcança**, porque acontece no protocolo e não na página. É aditivo:
 * quem já funcionava continua funcionando, e quem era barrado por "acesso automatizado" ganha a
 * chance. Ver docs/plataforma/rpa/README.md § Perfil do navegador.
 */
// 🔴 `addExtra(puppeteerCore)` — e NÃO o `puppeteer-extra` importado direto. O import padrão do
// pacote procura o `puppeteer` completo, que esta imagem não instala de propósito
// (`PUPPETEER_SKIP_DOWNLOAD=true`, ver Dockerfile). Envolver o core é o caminho suportado.
const puppeteer = addExtra(puppeteerCore);

// 🔴 A evasão `user-agent-override` do stealth SAI, e isto não é detalhe: ela reescreve a
// identidade inteira como **Windows** (`Mozilla/5.0 (Windows NT 10.0; Win64; x64)`,
// `navigator.platform = Win32`), atropelando em silêncio o Linux declarado em `config.js`. O
// resultado, medido na auditoria de 2026-09-01, era um Windows cujas fontes instaladas eram
// DejaVu, Liberation e Noto — e **sem Segoe UI**, a fonte do próprio sistema. Windows sem Segoe UI
// não existe. Quem veste a identidade daqui em diante é `aplicarPerfil()`, com a string E o
// metadata dos Client Hints, a partir de uma fonte só.
//
// A evasão `webgl.vendor` sai pelo mesmo motivo: ela veste `Intel Inc.` / `Intel Iris OpenGL
// Engine` sobre um SwiftShader, e a mentira se desmancha sozinha duas linhas abaixo — o
// `MAX_TEXTURE_SIZE` continua 8192 (uma Iris real dá 16384) e os PIXELS continuam sendo os do
// renderizador por software. SwiftShader honesto é um navegador que EXISTE (VM, VPS, GPU na lista
// negra); a Intel impossível é um que não existe.
//
// `navigator.hardwareConcurrency` e `navigator.languages` também saem: os dois passam a vir de
// `aplicarPerfil`, de uma fonte só. Duas camadas escrevendo o mesmo campo é como se chega a
// `language: en-US` convivendo com `languages[0]: pt-BR`.
const stealth = Stealth();
for (const evasao of ['user-agent-override', 'webgl.vendor', 'navigator.hardwareConcurrency', 'navigator.languages']) {
  stealth.enabledEvasions.delete(evasao);
}
puppeteer.use(stealth);

let browser = null;
let execucoes = 0;
let abertoEm = null;
let recicladoEm = null;
/** Cota estourou mas havia trabalho em voo — reciclar assim que a casa esvaziar. */
let reciclarPendente = false;

/**
 * Reciclar o browser derruba TODOS os contextos, inclusive os que a lane CNDT tem em voo. Só é
 * seguro quando nada está rodando. Chamado do `finally` de `comPagina` (onde o próprio serial ainda
 * conta 1 — daí o `<= 1`) e do varredor do `servidor.js` (onde tudo é 0).
 */
const podeReciclarAgora = () => laneCndtEmUso() === 0 && serialEmUso() <= 1;

/**
 * Fecha o browser se a cota de execuções estourou E a casa está ociosa. Se estourou mas há
 * trabalho, marca `reciclarPendente` — o varredor pega no próximo tique ocioso. Assim a lane CNDT
 * paralela e o caminho `abrirContextoSolto` (que não tem `finally`) não deixam o chromium crescer
 * sem limite, e nem um `emitir` em voo morre no meio.
 */
export const reciclarSeOcioso = async (motivo = 'varredura') => {
  if (!browser) return;
  if (execucoes < config.navegador.reciclarACada && !reciclarPendente) return;
  if (laneCndtEmUso() !== 0 || serialEmUso() !== 0) {
    reciclarPendente = true;
    return;
  }
  reciclarPendente = false;
  await fecharNavegador(`${motivo}: cota de ${config.navegador.reciclarACada} execuções`);
};

const abrir = async () => {
  if (browser?.connected) return browser;

  // Sobe antes do chromium: a flag `--proxy-server` é lida no lançamento e não muda depois.
  const proxyLocal = await garantirProxyLocal();

  try {
    browser = await puppeteer.launch({
      executablePath: config.navegador.executavel,
      // Headful de verdade, dentro do Xvfb do `CMD`. Headless entrega `screen` 800×600 e WebGL
      // capenga — as duas marcas de maior peso da escada anti-detecção. `RPA_HEADLESS=true` volta
      // ao modo antigo para depurar sem tela virtual, e só para isso.
      headless: config.navegador.headless,
      // 🔴 `defaultViewport: null` faz a aba herdar a JANELA real em vez da emulação 800×600 que o
      // puppeteer impõe por padrão. Sem isto, `innerHeight` sai igual à tela inteira — um Chrome
      // sem barra de abas nem barra de endereço, que é outra coisa que não existe.
      defaultViewport: null,
      args: flagsDeLancamento(proxyLocal),
      protocolTimeout: config.navegador.timeoutMs * 2,
    });
  } catch (e) {
    throw new FalhaRpa(CODIGO.NAVEGADOR, `não subiu o chromium: ${e.message}`, { recuperavel: true });
  }

  execucoes = 0;
  abertoEm = new Date().toISOString();
  log.info('chromium aberto', { executavel: config.navegador.executavel });

  return browser;
};

export const fecharNavegador = async (motivo = 'desligando') => {
  if (!browser) return;
  const alvo = browser;
  browser = null;
  try {
    await alvo.close();
    recicladoEm = new Date().toISOString();
    log.info('chromium fechado', { motivo, execucoes });
  } catch (e) {
    log.aviso('falha ao fechar o chromium', { motivo, erro: e.message });
  }
};

/**
 * Roda `tarefa(page)` numa aba nova e limpa, e recicla o browser quando a cota estoura.
 *
 * A aba é sempre nova: reaproveitar aba carrega estado de DOM e de JS entre execuções, e é assim
 * que "funcionou no meu teste" vira falha na terceira corrida.
 *
 * 🔴 **Todo trabalho roda em contexto ISOLADO, sempre.** Não é opção, e o motivo custou um bug.
 *
 * O contexto padrão do chromium guarda cookies entre execuções. Com ele, a sessão viva de uma
 * corrida anterior autenticava a corrida seguinte — e as verificações passavam **pelo motivo
 * errado**. Em 2026-08-19, um cookie deliberadamente FALSO foi importado e o comando respondeu
 * "sessão importada e CONFERIDA contra o portal": quem autenticou a página foi a sessão boa que já
 * estava no navegador, não o cookie colado. Um jar inválido viraria jar "válido", e a verdade
 * apareceria no meio de um pedido pago — exatamente o defeito que esta camada existe para não ter.
 *
 * Isolando sempre, cada operação prova a si mesma: quem carrega cookie é quem o leu do jar, e
 * ausência de cookie significa anônimo de verdade. O canário depende disso pelo motivo simétrico —
 * ele confere a tela PÚBLICA, que o portal não serve para quem está logado.
 */
/**
 * Responde ao 407 do proxy. É POR ABA: `page.authenticate` guarda a credencial no alvo, não no
 * browser, então aba nova sem esta chamada volta a tomar 407 — e o sintoma é uma navegação que
 * "não carrega" sem erro nenhum.
 */
export const autenticarProxy = async (page) => {
  if (!config.proxy.ativo || !config.proxy.usuario) return;

  await page.authenticate({ username: config.proxy.usuario, password: config.proxy.senha });
};

/**
 * Perfil coerente de navegador — o que a origem lê ANTES de olhar o captcha.
 *
 * Cada linha aqui apaga uma contradição medida em 2026-09-01 (19 arranjos, o caso completo em
 * docs/plataforma/rpa/README.md § Perfil do navegador). A regra que as une: **origem que pontua
 * risco não recusa o robô, recusa um navegador que não existe.**
 *
 * 🔴 `setUserAgent(ua)` SOZINHO não toca os Client Hints. Sem o 2º argumento, `sec-ch-ua` continua
 * anunciando `HeadlessChrome/…` enquanto a string diz `Chrome/…` — contradição que só robô produz,
 * e foi ela que sobreviveu a catorze tentativas de disfarce.
 *
 * O WebGL entra aqui só para vestir vendor/renderer: quem faz o contexto EXISTIR são as flags de
 * GL do lançamento, e sem elas este trecho não tem sobre o que rodar.
 */
export const aplicarPerfil = async (page, { largura = 1366, altura = 900, viewportReal = false } = {}) => {
  // 🔴 O padrão continua 1366×900, e isso é deliberado. O disfarce de IDENTIDADE (UA, Client Hints,
  // idiomas, dispositivos) é seguro para todo alvo e entra para todos; já a RESOLUÇÃO não é
  // cosmética aqui: o solucionador de grade do hCaptcha (jucer/desafio.js) clica por coordenada
  // calculada do `boundingBox()`, e alvo que já funciona não muda de tamanho de tela por causa de
  // um alvo novo.
  //
  // `viewportReal: true` desliga a emulação e deixa a aba com a janela de verdade — é o que a CND
  // Federal pede, porque lá a coerência entre `innerHeight`, `outerHeight` e `screen` é lida por
  // quem pontua risco.
  // 🔴 `setViewport(null)` e não "não chamar": quem chega aqui pela segunda vez (o
  // `abrirContextoSolto` aplica o perfil padrão antes de devolver a aba) já tem emulação ligada, e
  // emulação só se desfaz explicitamente. Sem isto, `viewportReal` não devolvia a janela real.
  await page.setViewport(viewportReal ? null : { width: largura, height: altura, deviceScaleFactor: 1 });
  await page.setExtraHTTPHeaders({ 'Accept-Language': 'pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7' });

  await page.setUserAgent(config.navegador.userAgent, config.navegador.userAgentMetadata);

  // Os sinais que o stealth não cobre — dispositivos de mídia, WebRTC local, área útil da tela,
  // orientação, par `language`/`languages` e RTT da conexão. Fonte única: perfil-humano.js.
  await aplicarPerfilHumano(page, { forcarCromo: !viewportReal });

  await page.evaluateOnNewDocument((cpus) => {
    Object.defineProperty(navigator, 'webdriver', { get: () => undefined });
    // Honesto: o contêiner tem 4 núcleos. Anunciar 8 não compra nada e abre flanco para medição de
    // paralelismo real, que é barata de fazer com Workers.
    Object.defineProperty(navigator, 'hardwareConcurrency', { get: () => cpus });
  }, config.navegador.cpus);

  // 🔴 A forja de WebGL SAIU. Ela vestia `Intel(R) UHD Graphics 620` sobre um SwiftShader, e a
  // auditoria mostrou a mentira se desmanchando sozinha em três lugares: `MAX_TEXTURE_SIZE` 8192
  // (uma UHD 620 real dá 16384), a contagem de extensões, e os PIXELS — `getParameter` não alcança
  // a pintura, e o traço do SwiftShader continuava lá para quem comparasse o hash do canvas.
  // SwiftShader honesto é um navegador que EXISTE (VM, VPS, GPU na lista negra) e passa; a UHD
  // impossível é um que não existe. Ver docs/plataforma/rpa/README.md § Perfil do navegador.
};

export const comPagina = async (tarefa) => {
  const b = await abrir();
  const contexto = await b.createBrowserContext();
  const page = await contexto.newPage();

  try {
    page.setDefaultTimeout(config.navegador.timeoutMs);
    page.setDefaultNavigationTimeout(config.navegador.timeoutMs);
    await autenticarProxy(page);
    await aplicarPerfil(page);

    return await tarefa(page);
  } finally {
    execucoes += 1;
    try {
      await page.close();
      // O contexto morre junto: deixá-lo vivo acumula perfil por corrida E ressuscita o vazamento
      // de cookie entre execuções que este isolamento existe para matar.
      await contexto.close();
    } catch {
      // aba já morta: nada a fazer, e não pode mascarar o erro real da tarefa
    }

    if (execucoes >= config.navegador.reciclarACada) {
      if (podeReciclarAgora()) {
        await fecharNavegador(`cota de ${config.navegador.reciclarACada} execuções atingida`);
      } else {
        // Um contexto da lane CNDT está em voo — matá-lo agora aborta um `emitir` no meio.
        reciclarPendente = true;
      }
    }
  }
};

/**
 * Abre um contexto isolado e devolve as peças SEM fechá-las — quem chama fica dono e responde pelo
 * fim, sempre.
 *
 * Existe por causa de uma origem só: a criação de certidão no RUPE/TJMG manda um código por e-mail
 * e só o aceita de volta na MESMA sessão JSF, que morre com a aba. Entre a etapa 1 e a etapa 2
 * passam minutos, e `comPagina` fecha tudo no `finally` — por desenho, e o desenho está certo para
 * todo o resto.
 *
 * 🔴 Não use isto para nada que caiba em `comPagina`. Aba que ninguém fecha é vazamento de
 * chromium dentro de 1 g de VPS: quem chama precisa ter um teto e um varredor (é o que
 * `varrerSessoesTjmg` faz), e não apenas boas intenções no caminho feliz.
 *
 * A cota de reciclagem também é contada aqui, na ABERTURA, e não no fim: o fim pode não vir.
 */
export const abrirContextoSolto = async () => {
  const b = await abrir();
  const contexto = await b.createBrowserContext();
  const page = await contexto.newPage();

  page.setDefaultTimeout(config.navegador.timeoutMs);
  page.setDefaultNavigationTimeout(config.navegador.timeoutMs);
  await autenticarProxy(page);
  await page.setViewport({ width: 1366, height: 900 });

  execucoes += 1;

  return { contexto, page };
};

export const navegadorEstado = () => ({
  vivo: Boolean(browser?.connected),
  execucoes,
  reciclarACada: config.navegador.reciclarACada,
  reciclarPendente,
  abertoEm,
  recicladoEm,
});
