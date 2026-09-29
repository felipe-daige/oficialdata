/**
 * Certidão de distribuição da **Justiça Federal da 3ª Região** (SP e MS) — PF e PJ, sem login.
 *
 * Caminho DIRETO da `certidao_trf3`, que a revenda (InfoSimples `tribunal/trf3/certidao-distr`)
 * deixou de entregar: o slug está PAUSADO no painel deles. A certidão é gratuita na origem.
 *
 * Medido em 2026-09-28 (doc `docs/plataforma/rpa/trf3-trf6-certidao.md`):
 *
 *   GET  /certidao-regional/CertidaoCivelEleitoralCriminal/SolicitarDadosCertidao   → formulário
 *   POST /certidao-regional/CertidaoCivelEleitoralCriminal/Gerar                   → a certidão em HTML
 *
 * 🔴 **Duas paredes, e só o Chrome honesto passa as duas.** A borda é Akamai Bot Manager (`curl`
 * leva reset no HTTP/2 e timeout no HTTP/1.1) e o formulário carrega um Cloudflare Turnstile
 * (sitekey `0x4AAAAAACw6VaAypDUPAQEh`). O `navegador-honesto.js` ganha o token em 1–15 s, às vezes
 * sem clique, às vezes com 1–2 cliques de mouse no checkbox.
 *
 * O resultado é uma PÁGINA ("Imprimir certidão" chama `window.print()`), não um PDF: o robô imprime
 * a própria página com `page.pdf()` e devolve o texto da tela. Nome não é exigido — o tribunal
 * resolve o nome pelo documento (provado com CNPJ, sem nome, 2026-09-28).
 *
 * Desfechos medidos:
 * - "NÃO CONSTAM" / "CONSTAM" + lista de processos (Registro, Classe, Situação, Vara, Juízo, Tipo de
 *   Parte) → a página da certidão, em `/Gerar`
 * - "Ocorreu um evento inesperado" de volta no formulário → litigante gigante (CAIXA, 2 de 2 com e
 *   sem nome); a origem não emite pela internet. É desfecho, não defeito nosso.
 */
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';

import { caminhoSeguro } from '../captura.js';
import { comChromeHonesto } from '../navegador-honesto.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { resultadosPorChave } from '../em-paralelo.js';
import { log } from '../log.js';

const FRONT = 'https://web.trf3.jus.br/certidao-regional/CertidaoCivelEleitoralCriminal/SolicitarDadosCertidao';

/** Tipos que o formulário aceita, na grafia do `<select id="Tipo">`. */
export const TIPOS = ['CIVEL', 'CRIMINAL', 'ELEITORAL'];

/** Abrangências do `<select id="TipoDeAbrangencia">`. `REGIONAL` = SP + MS + o próprio TRF3. */
export const ABRANGENCIAS = ['REGIONAL', 'SJSP', 'SJMS', 'TRF'];

const ESPERA_TOKEN_MS = 30000;

/** Emissões simultâneas no pedido conjunto (ver `pedirCertidoes`). */
const PARALELO = Math.max(1, Number(process.env.RPA_TRF3_PARALELO ?? 2) || 2);

/**
 * 🔴 **O Akamai do TRF3 limita por IP, e só o IP do servidor emite.** Medido em 2026-09-29: ~10
 * emissões em poucos minutos deixaram o `/Gerar` em branco por 15+ min para TODOS os clientes.
 * Proxy não resolve: pelo residencial do IPRoyal o formulário abre, mas a emissão volta em branco
 * (5 de 5; o túnel para `brunhild.challenges.cloudflare.com`, do Turnstile, volta `504`, e tirar
 * a Cloudflare do proxy faz o Turnstile negar o token); pelo ISP o Akamai responde "Access Denied".
 *
 * Então o robô se protege: `FALHAS_PARA_PAUSAR` emissões seguidas em branco põem o TRF3 em PAUSA
 * por `PAUSA_MS` — nenhum Chrome abre, o pedido volta `FONTE_EM_MANUTENCAO` recuperável (sem
 * cobrança; o Laravel retenta depois) e a origem esfria em vez de ter o castigo renovado.
 */
const PAUSA_MS = Math.max(0, Number(process.env.RPA_TRF3_PAUSA_MS ?? 15 * 60 * 1000) || 0);
const FALHAS_PARA_PAUSAR = Math.max(1, Number(process.env.RPA_TRF3_FALHAS_PARA_PAUSAR ?? 2) || 2);

/** Teto duro de UMA emissão. Visto 2× em 2026-09-29: emissão que nunca resolvia prendia a fila. */
const TETO_EMISSAO_MS = 120000;

const estado = { falhasSeguidas: 0, pausadoAte: 0 };

/** Recusa na porta enquanto o TRF3 está em pausa. */
export const conferirPausa = (agora = Date.now()) => {
  if (agora < estado.pausadoAte) {
    throw new FalhaRpa(
      CODIGO.FONTE_EM_MANUTENCAO,
      `TRF3 em pausa até ${new Date(estado.pausadoAte).toISOString()}: a origem recusou emissões seguidas por volume.`,
      { recuperavel: true },
    );
  }
};

/** Conta o desfecho de uma emissão: sucesso zera; `/Gerar` em branco seguido pausa. */
export const registrarDesfecho = (erro, agora = Date.now()) => {
  if (!(erro instanceof FalhaRpa) || erro.codigo !== CODIGO.FONTE_EM_MANUTENCAO) {
    if (!erro) estado.falhasSeguidas = 0;
    return;
  }
  estado.falhasSeguidas += 1;
  if (estado.falhasSeguidas >= FALHAS_PARA_PAUSAR && PAUSA_MS > 0) {
    estado.pausadoAte = agora + PAUSA_MS;
    estado.falhasSeguidas = 0;
    log.aviso('trf3: em pausa por bloqueio da origem', { ate: new Date(estado.pausadoAte).toISOString() });
  }
};

/** Para os testes. */
export const zerarPausa = () => { estado.falhasSeguidas = 0; estado.pausadoAte = 0; };

const comTeto = (promessa) => {
  let relogio;
  const teto = new Promise((_, rejeitar) => {
    relogio = setTimeout(() => rejeitar(new FalhaRpa(CODIGO.TIMEOUT, `A emissão do TRF3 passou de ${TETO_EMISSAO_MS / 1000} s.`, { recuperavel: true })), TETO_EMISSAO_MS);
  });
  return Promise.race([promessa, teto]).finally(() => clearTimeout(relogio));
};

/** A emissão com as três guardas: pausa na porta, teto de tempo e contagem do desfecho. */
const emitirGuardado = async (page, pedido) => {
  conferirPausa();
  try {
    const r = await comTeto(emitirNaPagina(page, pedido));
    registrarDesfecho(null);
    return r;
  } catch (e) {
    registrarDesfecho(e);
    throw e;
  }
};

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

/** `CPF` ou `CNPJ` (valor do `<select id="TipoDeDocumento">`) pelo tamanho do documento. */
export const tipoDocumento = (documento) => {
  const d = String(documento ?? '').replace(/\D/g, '');
  if (d.length === 11) return 'CPF';
  if (d.length === 14) return 'CNPJ';
  throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'TRF3 exige CPF (11) ou CNPJ (14 dígitos).');
};

/**
 * Classifica a tela depois do "Emitir certidão".
 *
 * @param {{url: string, texto: string, avisos?: string}} tela
 * @returns {{estado: string, emitida: boolean, motivo?: string, documento_recusado?: boolean, mensagem?: string}}
 */
export const lerResultado = ({ url, texto, avisos = '' }) => {
  const t = String(texto ?? '');

  // Página de erro do próprio Chrome: a conexão caiu (a Akamai derruba com `ERR_HTTP2_PROTOCOL_ERROR`
  // sob rajada) ou o `/Gerar` travou. Origem instável, não defeito nosso nem do documento: retry.
  if (String(url ?? '').startsWith('chrome-error:') || (/\/Gerar\b/.test(String(url ?? '')) && t.trim() === '')) {
    throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, 'O TRF3 não respondeu à emissão (conexão caiu ou página em branco).', { recuperavel: true });
  }

  if (/\/Gerar\b/.test(String(url ?? '')) && /CERTID[ÃA]O JUDICIAL/i.test(t) && /CONSTAM/.test(t)) {
    return { estado: ESTADO.SUCESSO, emitida: true };
  }

  if (/evento inesperado/i.test(t)) {
    return {
      estado: ESTADO.SUCESSO,
      emitida: false,
      motivo: 'origem-nao-emite',
      mensagem: 'O TRF3 não emitiu a certidão pela internet ("Ocorreu um evento inesperado").',
    };
  }

  const aviso = String(avisos ?? '').replace(/\s+/g, ' ').trim();
  if (/(CPF|CNPJ|documento).{0,40}inv[aá]lido|inv[aá]lido.{0,40}(CPF|CNPJ|documento)/i.test(aviso)) {
    return { estado: ESTADO.SUCESSO, emitida: false, documento_recusado: true, mensagem: aviso.slice(0, 300) };
  }

  throw new FalhaRpa(
    CODIGO.FORMA_INESPERADA,
    `TRF3 não mostrou a certidão (${String(url ?? '').slice(-60)})${aviso ? `: ${aviso.slice(0, 200)}` : ''}`,
    { recuperavel: true, contexto: { visto: { url, texto: t.slice(0, 600) } } },
  );
};

/** O campo tem máscara jQuery: confere o que ficou nele e redigita se a máscara comeu dígito. */
const digitarDocumento = async (page, documento) => {
  for (let tentativa = 0; tentativa < 3; tentativa++) {
    await page.click('#Documento', { clickCount: 3 });
    await page.keyboard.press('Backspace');
    await page.type('#Documento', documento, { delay: 40 });
    const valor = await page.$eval('#Documento', (e) => e.value.replace(/\D/g, ''));
    if (valor === documento) return;
    await dormir(500);
  }
  throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'O campo de documento do TRF3 não aceitou o número digitado.', { recuperavel: true });
};

/** Clique de MOUSE — `element.click()` sintético não conta como gente para o Turnstile. */
const clicar = async (page, el, { dx = null, dy = null } = {}) => {
  const b = await el.boundingBox();
  if (!b) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'elemento sem caixa na tela', { recuperavel: true });
  const x = b.x + (dx ?? b.width / 2) + Math.random() * 3;
  const y = b.y + (dy ?? b.height / 2) + Math.random() * 3;
  await page.mouse.move(x - 90, y - 40, { steps: 8 });
  await page.mouse.move(x, y, { steps: 12 });
  await page.mouse.click(x, y, { delay: 70 + Math.random() * 40 });
};

const lerToken = (page) => page.evaluate(() =>
  [...document.querySelectorAll('input[name="cf-turnstile-response"]')]
    .map((e) => e.value)
    .find((v) => v && v.length > 20) ?? null);

/** Espera o token do Turnstile, clicando no checkbox quando ele não libera sozinho. */
const ganharToken = async (page) => {
  const widget = await page.waitForSelector('.cf-turnstile, [data-sitekey]', { visible: true, timeout: 20000 })
    .catch(() => null);
  if (!widget) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'O captcha do TRF3 não apareceu.', { recuperavel: true });
  }
  const frameNoAr = () => page.frames().some((f) => f.url().includes('challenges.cloudflare.com'));
  for (let i = 0; i < 30 && !frameNoAr(); i++) await dormir(500);

  let token = await lerToken(page);
  const limite = Date.now() + ESPERA_TOKEN_MS;
  for (let clique = 0; !token && clique < 3 && Date.now() < limite; clique++) {
    // Olha a cada 250 ms em vez de dormir 2,5–4 s às cegas: na maioria das vezes o token chega
    // sozinho em 1–2 s, e a espera fixa era tempo perdido do cliente.
    const antesDoClique = Date.now() + 3000;
    while (!token && Date.now() < antesDoClique) {
      await dormir(250);
      token = await lerToken(page);
    }
    if (token) break;
    await clicar(page, widget, { dx: 21, dy: 32 });
    const ate = Math.min(limite, Date.now() + 8000);
    while (!token && Date.now() < ate) {
      await dormir(400);
      token = await lerToken(page);
    }
  }
  if (!token) {
    throw new FalhaRpa(CODIGO.DESAFIO_ANTIBOT, 'O Turnstile do TRF3 não liberou o token.', {
      recuperavel: true,
      contexto: { frame_turnstile: frameNoAr() },
    });
  }
};

/**
 * Pede a certidão e devolve `{estado, emitida, arquivo, texto}` — ou `{estado: SUCESSO, emitida:
 * false, motivo|documento_recusado, mensagem}` quando a origem não emite. Quem lê o veredito é o
 * Laravel (`CertidaoTrf3Documento`).
 *
 * @param {object} corpo
 * @param {string} corpo.documento     CPF ou CNPJ, com ou sem máscara
 * @param {string} [corpo.tipo]        CIVEL (padrão) | CRIMINAL | ELEITORAL
 * @param {string} [corpo.abrangencia] REGIONAL (padrão) | SJSP | SJMS | TRF
 */
export const pedirCertidao = async (corpo) => emitir(pedidoValido(corpo, corpo.tipo));

/**
 * Vários tipos do MESMO documento de uma vez (`{documento, tipos: ['CIVEL', 'CRIMINAL', …]}`), num
 * Chrome honesto só, uma janela e um contexto por tipo, até `PARALELO` ao mesmo tempo. Devolve
 * `{estado, resultados: {CIVEL: {...}}}` — cada tipo com o desfecho que `pedirCertidao` daria, ou a
 * falha dele no lugar.
 *
 * ⚡ O nó atende uma execução por vez (semáforo global): em lote, os tipos ocupam a vez uma só.
 * Medido em 2026-09-29: sozinha, 13–15 s; em dupla, 18–21 s cada — o limite é a CPU do nó
 * (swiftshader), não a origem. Tipo inválido recusa o LOTE inteiro antes de abrir navegador.
 */
export const pedirCertidoes = async (corpo) => {
  const tipos = [...new Set((Array.isArray(corpo.tipos) ? corpo.tipos : []).map((t) => String(t).toUpperCase()))];
  if (tipos.length === 0) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'pedido em lote ao TRF3 sem tipos');
  const pedidos = tipos.map((tipo) => pedidoValido(corpo, tipo));
  conferirPausa();

  // Um Chrome, uma janela (e um contexto de cookies) por tipo: três Chromes separados custavam
  // ~600 MB e um processo de GPU (swiftshader) cada — no teto do nó, 3 tipos levavam 39 s.
  const t0 = Date.now();
  const saidas = await comChromeHonesto('trf3', async (_primeira, navegador) => {
    // No máximo `PARALELO` emissões ao mesmo tempo: com 3, a CPU do nó satura (swiftshader) e cada
    // uma leva ~35 s, com Turnstile perdido; com 2, ~18 s cada, e a 3ª entra quando uma sai.
    const resultado = new Array(pedidos.length);
    let proximo = 0;
    const vez = async () => {
      while (proximo < pedidos.length) {
        const i = proximo++;
        resultado[i] = await emitirIsolado(navegador, pedidos[i])
          .then((value) => ({ status: 'fulfilled', value }), (reason) => ({ status: 'rejected', reason }));
      }
    };
    await Promise.all(Array.from({ length: Math.min(PARALELO, pedidos.length) }, vez));
    return resultado;
  }, ['--disable-renderer-backgrounding', '--disable-backgrounding-occluded-windows', '--disable-background-timer-throttling']);
  log.info('trf3: certidões em paralelo', { tipos, ms: Date.now() - t0 });

  return { estado: ESTADO.SUCESSO, resultados: resultadosPorChave(tipos, saidas) };
};

/**
 * Uma emissão num CONTEXTO próprio do mesmo Chrome — cookies próprios.
 * 🔴 Medido em 2026-09-29: janelas no mesmo contexto dividem a sessão ASP.NET do TRF3, e dos pedidos
 * simultâneos só um sai (os outros voltam com `/Gerar` em branco). Contexto novo em Chrome com
 * janela abre JANELA, não aba (aba de fundo tem timer contido, e o Turnstile espera o relógio). O
 * contexto fecha no fim, devolvendo a memória para a próxima emissão.
 */
const emitirIsolado = async (navegador, pedido) => {
  const contexto = await navegador.createBrowserContext();
  try {
    const page = await contexto.newPage();
    page.setDefaultTimeout(45000);
    page.setDefaultNavigationTimeout(45000);
    return await emitirGuardado(page, pedido);
  } finally {
    await contexto.close().catch(() => null);
  }
};


const pedidoValido = (corpo, tipoPedido) => {
  const documento = String(corpo.documento ?? '').replace(/\D/g, '');
  const tipoDoc = tipoDocumento(documento);
  const tipo = String(tipoPedido ?? 'CIVEL').toUpperCase();
  const abrangencia = String(corpo.abrangencia ?? 'REGIONAL').toUpperCase();
  if (!TIPOS.includes(tipo)) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `tipo de certidão desconhecido: ${tipo}`);
  if (!ABRANGENCIAS.includes(abrangencia)) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `abrangência desconhecida: ${abrangencia}`);
  return { documento, tipoDoc, tipo, abrangencia };
};

const emitir = (pedido) => {
  conferirPausa();
  return comChromeHonesto('trf3', (page) => emitirGuardado(page, pedido));
};

const emitirNaPagina = async (page, { documento, tipoDoc, tipo, abrangencia }) => {
  const t0 = Date.now();
  // Marcos de tempo por fase — no lote, é o que mostra se o gargalo é a origem ou a CPU do nó.
  const fases = {};
  const marcar = (fase) => { fases[fase] = Date.now() - t0; };
  await page.goto(FRONT, { waitUntil: 'domcontentloaded', timeout: 45000 });
  const form = await page.waitForSelector('#Tipo', { timeout: 20000 }).catch(() => null);
  if (!form) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'O formulário da certidão do TRF3 não montou.', {
      recuperavel: true,
      contexto: { visto: { url: page.url(), texto: (await page.evaluate(() => document.body?.innerText ?? '')).slice(0, 400) } },
    });
  }

  await page.select('#Tipo', tipo);
  // Abrangência ANTES do documento, e só quando não é a padrão: trocar o select depois de digitar
  // fez a validação do próprio site acusar "CNPJ inválido" para um CNPJ válido (2026-09-28).
  if (abrangencia !== 'REGIONAL') await page.select('#TipoDeAbrangencia', abrangencia);
  await page.select('#TipoDeDocumento', tipoDoc);
  await digitarDocumento(page, documento);
  marcar('formulario');

  await ganharToken(page);
  marcar('captcha');

  const [botao] = await page.$$('xpath/.//*[self::button or self::input or self::a][contains(normalize-space(.), "Emitir") or contains(@value, "Emitir")]');
  if (!botao) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'O botão "Emitir certidão" do TRF3 sumiu.', { recuperavel: true });
  // O botão é `<a href="#">` que submete por JS: `waitForNavigation` resolve na troca de hash,
  // ANTES do POST. Espera-se o ESTADO da tela — certidão, recado de erro ou aviso de validação.
  let enviou = false;
  page.on('request', (q) => { if (q.method() === 'POST' && q.url().includes('/Gerar')) enviou = true; });
  await clicar(page, botao);
  // 🔴 Com CPF o clique de MOUSE não envia (medido em 2026-09-29, lote 797) — e a espera abaixo
  // estourava 90 s por certidão. O handler do próprio site valida e chama
  // `document.forms[0].submit()`; disparado direto, o POST sai. Só entra se o clique não enviou.
  for (let i = 0; i < 12 && !enviou; i++) await dormir(250);
  if (!enviou) {
    await page.evaluate(() => window.$ && window.$('#submit').triggerHandler('click')).catch(() => null);
  }
  // O bloco `#encapsula_validacao` existe SEMPRE, vazio e oculto — só conta aviso visível.
  await page.waitForFunction(() => {
    const t = document.body?.innerText ?? '';
    const avisos = [...document.querySelectorAll('#encapsula_validacao, .field-validation-error, .validation-summary-errors')]
        .filter((e) => e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden')
        .map((e) => e.innerText.trim()).filter(Boolean).join(' | ');
    return (/\/Gerar\b/.test(location.pathname) && /CONSTAM/.test(t)) || /evento inesperado/i.test(t) || avisos !== ''
      || location.protocol === 'chrome-error:';
  // 45 s: a certidão normal chega em ~5 s depois do POST. Passou disso, a origem travou (medido:
  // `/Gerar` em branco, ou a Akamai derrubando a conexão com `ERR_HTTP2_PROTOCOL_ERROR`).
  }, { timeout: 45000, polling: 250 }).catch(() => null);

  const tela = await page.evaluate(() => ({
    url: location.href,
    texto: document.body?.innerText ?? '',
    avisos: [...document.querySelectorAll('#encapsula_validacao, .field-validation-error, .validation-summary-errors')]
        .filter((e) => e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden')
        .map((e) => e.innerText.trim()).filter(Boolean).join(' | '),
  }));
  marcar('emissao');
  const lido = lerResultado(tela);
  if (!lido.emitida) {
    log.info('trf3: certidão não emitida', { motivo: lido.motivo ?? 'documento', ms: Date.now() - t0 });
    return { ...lido, ms: Date.now() - t0 };
  }

  // A tela da certidão tem cabeçalho de navegação ("Página inicial", "Imprimir certidão"). A
  // impressão usa o CSS de `print` do próprio tribunal, que é o que o botão dele produziria.
  await page.emulateMediaType('print');
  const relativo = join('rpa', 'trf3');
  mkdirSync(caminhoSeguro(join('app', relativo)), { recursive: true });
  const nome = `trf3-${tipo.toLowerCase()}-${documento}-${Date.now()}.pdf`;
  await page.pdf({ path: caminhoSeguro(join('app', relativo, nome)), format: 'A4', printBackground: true, margin: { top: '12mm', bottom: '12mm', left: '10mm', right: '10mm' } });
  marcar('pdf');
  log.info('trf3: certidão emitida', { tipo, fases });

  return {
    estado: ESTADO.SUCESSO,
    emitida: true,
    arquivo: join(relativo, nome),
    texto: tela.texto.replace(/[ \t]+/g, ' ').replace(/\n{3,}/g, '\n\n').trim().slice(0, 60000),
    ms: Date.now() - t0,
  };
};
