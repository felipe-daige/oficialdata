/** DF público: um POST emissor e um relatório nativos, sem retry. Turnstile pago só após falha nativa. */
import { createHash } from 'node:crypto';
import { trechoRecusaDf } from './recusa.mjs';
import { ENTRADA_TURNSTILE_DF, GANCHO_TURNSTILE_DF, SITEKEY_DF } from './turnstile.mjs';

export const ENTRADA_DF = 'https://ww1.receita.fazenda.df.gov.br/cidadao/certidoes/Certidao';
export const EMISSAO_DF = 'https://ww1.receita.fazenda.df.gov.br/WPI/psv/api/emissao/certidaoCloudflare/debito';
export const RELATORIO_DF = '/api/Report/token/CertidaoDoUsuario_PF_PJ/pdf';

// Só códigos do próprio robô. Erros do CDP podem conter URL, corpo ou credenciais.
const errosDf = new Set([
  'PAINEL_DF_AUSENTE', 'TIPO_DF_AUSENTE', 'ALVO_DF_JA_PREENCHIDO', 'FORMULARIO_DF_DIVERGENTE',
  'BOTAO_DF_NAO_CONFERIDO', 'PEDIDO_DF_NAO_JSON', 'PEDIDO_DF_DIVERGENTE', 'POST_DF_ADICIONAL',
  'RELATORIO_DF_DIVERGENTE', 'PDF_DF_NAO_CONFERIDO',
]);

export function codigoErroDf(erro) {
  if (errosDf.has(erro?.message)) return erro.message;
  if (erro?.name === 'TimeoutError') return 'TEMPO_LIMITE_DF';
  return 'ATO_DF_NAO_CONFERIDO_SEM_REPETICAO';
}

export function planoDf(documento) {
  const doc = String(documento ?? '').replace(/[.\/-]/g, '');
  // Qualquer CNPJ desde 08/12/2026; antes, só os dois do piloto.
  if (!/^\d{14}$/.test(doc) || /^(\d)\1{13}$/.test(doc)) throw Error('ALVO_DF_INVALIDO');
  return { uf: 'DF', documento: doc, maximo_posts: 1, maximo_relatorios: 1, custo_solver: 0, gate_aberto: false };
}

export function conferirPedidoDf(corpo, plano) {
  let d;
  try { d = JSON.parse(corpo); } catch { throw Error('PEDIDO_DF_NAO_JSON'); }
  if (d.Identificador !== '2' || d.ArgumentoPesquisa !== plano.documento || d.TipoCertidao !== 'C'
    || d.FinalidadeCertidao !== '21' || d.EmiteCertidao !== 'N' || d.AreaDeSolicitacao !== 'P'
    || typeof d.TurnstileToken !== 'string' || !d.TurnstileToken) throw Error('PEDIDO_DF_DIVERGENTE');
  return true;
}

// O iframe e o primeiro erro podem aparecer antes de o formulário estar pronto.
function observarTurnstile(page, sinais) {
  const aoNavegar = frame => {
    if (frame.parentFrame() && frame.url().startsWith('https://challenges.cloudflare.com/')) {
      sinais.iframe_observado = true;
    }
  };
  const anotar = texto => {
    if (typeof texto !== 'string' || sinais.codigo) return;
    // Nunca guardar mensagens do navegador, URLs ou trechos de credenciais.
    const codigo = /\[Cloudflare Turnstile\]\s*Error:\s*(\d{6})\.?(?=\s|$)/i.exec(texto)?.[1];
    if (codigo) sinais.codigo = codigo;
  };
  const aoConsole = mensagem => anotar(mensagem.text());
  const aoErro = erro => anotar(erro?.message);
  page.on('framenavigated', aoNavegar);
  page.on('console', aoConsole);
  page.on('pageerror', aoErro);
  return () => {
    page.off('framenavigated', aoNavegar);
    page.off('console', aoConsole);
    page.off('pageerror', aoErro);
  };
}

async function preencherFormularioDf(page, plano, diagnostico) {
  diagnostico.etapa = 'ENTRADA';
  await page.goto(ENTRADA_DF, { waitUntil: 'networkidle2', timeout: 40000 });
  diagnostico.etapa = 'FORMULARIO';
  await page.evaluate(() => {
    const h = [...document.querySelectorAll('mat-expansion-panel-header')].find(e => e.innerText.includes('Emissão de Certidão'));
    if (!h) throw Error('PAINEL_DF_AUSENTE');h.click();
  });
  await page.waitForSelector('#documento', { visible: true, timeout: 10000 });
  await page.evaluate(() => {
    const radio = [...document.querySelectorAll('mat-radio-button')].find(e => e.textContent.includes('Pessoa Jurídica'));
    if (!radio) throw Error('TIPO_DF_AUSENTE');radio.querySelector('label').click();
  });
  await page.waitForFunction(() => [...document.querySelectorAll('mat-radio-button input')]
    .some(e => e.checked && e.getAttribute('value') === '2'), { timeout: 5000 });
  if (!(await page.$eval('#documento', e => !e.value))) throw Error('ALVO_DF_JA_PREENCHIDO');
  await page.type('#documento', plano.documento);
  const c = await page.evaluate(() => ({ documento: document.querySelector('#documento')?.value.replace(/\D/g, ''),
    seletores: [...document.querySelectorAll('mat-select')].map(e => e.innerText.trim()),
    gerar: [...document.querySelectorAll('button')].filter(e => e.innerText.trim() === 'Gerar PDF').length }));
  if (c.documento !== plano.documento || c.gerar !== 1 || !c.seletores.includes('Junto ao GDF')
    || !c.seletores.includes('Certidão de Débitos')) throw Error('FORMULARIO_DF_DIVERGENTE');
}

export async function prepararDf(page, documento, diagnostico = {}, { turnstilePago } = {}) {
  const plano = planoDf(documento);
  const sinais = { iframe_observado: false };
  const parar = observarTurnstile(page, sinais);
  try {
    // O gancho precisa existir antes do api.js do Turnstile. Sem fallback pago, a página fica intocada.
    if (typeof turnstilePago === 'function') await page.evaluateOnNewDocument(GANCHO_TURNSTILE_DF);
    await preencherFormularioDf(page, plano, diagnostico);
    // Só prontidão. O token permanece na página e segue pelo handler nativo.
    diagnostico.etapa = 'VERIFICACAO_NATIVA';
    const inicio = performance.now();
    try {
      await page.waitForFunction(() => !!document.querySelector('[name="cf-turnstile-response"]')?.value, { timeout: 20000 });
      return { pronto: true };
    } catch (erro) {
      diagnostico.turnstile = {
        ...sinais,
        espera_ms: Math.round(performance.now() - inicio),
        tempo_esgotado: erro?.name === 'TimeoutError',
      };
      if (typeof turnstilePago !== 'function') return { pronto: false, codigo: 'VERIFICACAO_NATIVA_NAO_CONCLUIDA' };
      return await verificarComTokenPago(page, turnstilePago, diagnostico);
    }
  } finally {
    parar();
  }
}

// Uma tarefa paga por pedido. O token só entra pelo callback que o app registrou no render.
async function verificarComTokenPago(page, turnstilePago, diagnostico) {
  diagnostico.etapa = 'VERIFICACAO_PAGA';
  const pago = diagnostico.turnstile.pago = { resolvido: false, custo_usd: null, codigo: null };
  const widgets = await page.evaluate(() => (window.__dfTurnstile || []).map(w => ({ sitekey: w.sitekey,
    action: typeof w.action === 'string' ? w.action : null, cdata: typeof w.cdata === 'string' ? w.cdata : null,
    callback: typeof w.callback === 'function' }))).catch(() => []);
  const alvo = widgets.find(w => w.callback);
  if (!alvo) { pago.codigo = 'TURNSTILE_DF_SEM_GANCHO'; return { pronto: false, codigo: 'VERIFICACAO_PAGA_NAO_CONCLUIDA' }; }
  if (alvo.sitekey !== SITEKEY_DF) { pago.codigo = 'TURNSTILE_DF_CHAVE_DIVERGENTE'; return { pronto: false, codigo: 'VERIFICACAO_PAGA_NAO_CONCLUIDA' }; }
  let r;
  try { r = await turnstilePago({ url: ENTRADA_TURNSTILE_DF, sitekey: alvo.sitekey, action: alvo.action, cdata: alvo.cdata }); }
  catch { r = { token: null, custo_usd: null, codigo: 'SOLVER_DF_INDISPONIVEL' }; }
  pago.custo_usd = r?.custo_usd ?? null;
  if (typeof r?.token !== 'string' || !r.token) {
    pago.codigo = typeof r?.codigo === 'string' && /^[A-Z0-9_]{1,60}$/.test(r.codigo) ? r.codigo : 'TOKEN_DF_AUSENTE';
    return { pronto: false, codigo: 'VERIFICACAO_PAGA_NAO_CONCLUIDA' };
  }
  const entregue = await page.evaluate(token => {
    let n = 0;
    for (const w of window.__dfTurnstile || []) if (typeof w.callback === 'function') { w.callback(token); n++; }
    for (const i of document.querySelectorAll('[name="cf-turnstile-response"]')) i.value = token;
    return n;
  }, r.token).catch(() => 0);
  try {
    if (!entregue) throw Error('sem callback');
    await page.waitForFunction(() => !!document.querySelector('[name="cf-turnstile-response"]')?.value, { timeout: 5000 });
  } catch { pago.codigo = 'TOKEN_DF_NAO_ENTREGUE'; return { pronto: false, codigo: 'VERIFICACAO_PAGA_NAO_CONCLUIDA' }; }
  pago.resolvido = true;
  return { pronto: true, pago: true };
}

export async function vigiarDf(page, plano, { marcarInicio, timeout = 45000, diagnostico = {} } = {}) {
  if (typeof marcarInicio !== 'function') throw Error('MARCADOR_DF_OBRIGATORIO');
  const cdp = await page.target().createCDPSession();
  let posts = 0, relatorios = 0, resolver, timer, encerrando = false;
  const pendentes = new Set();
  const promessa = new Promise(r => { resolver = r; });
  const falha = codigo => {
    encerrando = true;
    resolver({ estado: 'FALHA', codigo, posts, relatorios, recuperavel: false });
  };
  const abortar = requestId => cdp.send('Fetch.failRequest', { requestId, errorReason: 'Aborted' }).catch(() => {});
  const processar = async e => {
    if (encerrando) return abortar(e.requestId);
    let bloqueada = false;
    try {
      const u = new URL(e.request.url), emissao = u.origin + u.pathname === EMISSAO_DF;
      const relatorio = u.hostname === 'ww1.receita.fazenda.df.gov.br' && u.pathname.endsWith(RELATORIO_DF);
      if (e.responseStatusCode === undefined) {
        if (emissao) {
          diagnostico.etapa = 'EMISSAO';
          if (e.request.method !== 'POST' || posts >= 1) throw Error('POST_DF_ADICIONAL');
          conferirPedidoDf(e.request.postData ?? '', plano);
          diagnostico.etapa = 'MARCADOR';
          posts++;
          await marcarInicio({ ...plano, iniciado_em: new Date().toISOString() });
          diagnostico.etapa = 'EMISSAO';
        } else if (relatorio) {
          diagnostico.etapa = 'RELATORIO';
          if (e.request.method !== 'GET' || posts !== 1 || relatorios >= 1
            || u.searchParams.get('P_Argumento_Pesquisa') !== plano.documento
            || u.searchParams.get('P_Identificador') !== '2' || u.searchParams.get('P_Tipo_Certidao') !== '1'
            || u.searchParams.get('P_Finalidade_Certidao') !== '21') throw Error('RELATORIO_DF_DIVERGENTE');
          relatorios++;
        } else if (!['GET', 'HEAD'].includes(e.request.method)) {
          const auxiliar = e.request.method === 'POST' && (u.hostname === 'ww1.receita.fazenda.df.gov.br'
            && u.pathname === '/WPI/api/Login/GetMenuPSV' || ['ww1.receita.fazenda.df.gov.br', 'challenges.cloudflare.com']
            .includes(u.hostname) && u.pathname.startsWith('/cdn-cgi/'));
          if (!auxiliar) {
            bloqueada = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' });
            if (u.hostname === 'ww1.receita.fazenda.df.gov.br') falha('REQUISICAO_DF_FORA_CONTRATO');return;
          }
        }
      } else if (relatorio) {
        const corpo = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId });
        const bytes = Buffer.from(corpo.body, corpo.base64Encoded ? 'base64' : 'utf8');
        if (e.responseStatusCode !== 200 || bytes.length > 5 * 1024 * 1024 || bytes.subarray(0, 5).toString() !== '%PDF-')
          throw Error('PDF_DF_NAO_CONFERIDO');
        resolver({ estado: 'SUCESSO', bytes, sha256: createHash('sha256').update(bytes).digest('hex'),
          origem_http: e.responseStatusCode, posts, relatorios });
      } else if (emissao && e.responseStatusCode >= 400) {
        diagnostico.etapa = 'EMISSAO';
        diagnostico.codigo = 'ORIGEM_DF_RECUSOU_PEDIDO';
        if (Number.isInteger(e.responseStatusCode) && e.responseStatusCode <= 599) diagnostico.http = e.responseStatusCode;
        // A recusa já é definitiva. O diagnóstico não pode mudar o desfecho do POST.
        falha(diagnostico.codigo);
        try {
          const resposta = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId }, { timeout: 3000 });
          diagnostico.trecho = trechoRecusaDf(resposta);
        } catch { diagnostico.trecho = null; }
      }
    } catch (erro) {
      diagnostico.codigo ??= codigoErroDf(erro);
      falha('ATO_DF_NAO_CONFERIDO_SEM_REPETICAO');
    } finally {
      if (!bloqueada) {
        if (encerrando && e.responseStatusCode === undefined) await abortar(e.requestId);
        else await cdp.send('Fetch.continueRequest', { requestId: e.requestId }).catch(() => {});
      }
    }
  };
  cdp.on('Fetch.requestPaused', async e => {
    const tarefa = processar(e);
    pendentes.add(tarefa);
    try { await tarefa; } finally { pendentes.delete(tarefa); }
  });
  await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' },
    { urlPattern: 'https://ww1.receita.fazenda.df.gov.br/*/api/Report/token/CertidaoDoUsuario_PF_PJ/pdf*', requestStage: 'Response' },
    { urlPattern: EMISSAO_DF + '*', requestStage: 'Response' }] });
  return { esperar: () => {
    if (!timer) { timer = setTimeout(() => falha('RESULTADO_DF_INDETERMINADO_SEM_REPETICAO'), timeout);timer.unref?.(); }
    return promessa;
  }, estado: () => ({ posts, relatorios }),
    async fechar() {
      clearTimeout(timer);
      // Manter a interceptação até o fim da aba impede que um callback tardio envie o POST.
      encerrando = true;
      await Promise.allSettled([...pendentes]);
      if (!page.isClosed?.()) await page.close();
    } };
}

export async function capturarDf(page, documento, { confirmo = false, marcarInicio, preparar = prepararDf, vigiar = vigiarDf, diagnostico = {}, turnstilePago } = {}) {
  if (confirmo !== true) throw Error('CONFIRMACAO_DF_AUSENTE');
  diagnostico.etapa = 'GUARDA';
  const plano = planoDf(documento), guarda = await vigiar(page, plano, { marcarInicio, diagnostico });
  try {
    const preflight = await preparar(page, documento, diagnostico, { turnstilePago });
    if (!preflight.pronto) return { estado: 'FALHA', codigo: preflight.codigo, ...guarda.estado(), recuperavel: false };
    diagnostico.etapa = 'GERAR_PDF';
    await page.evaluate(() => {
      const botoes = [...document.querySelectorAll('button')].filter(e => e.innerText.trim() === 'Gerar PDF');
      if (botoes.length !== 1 || botoes[0].disabled) throw Error('BOTAO_DF_NAO_CONFERIDO');botoes[0].click();
    });
    return await guarda.esperar();
  } finally {
    // Uma falha de fechamento impede liberar a reserva, mas preserva um resultado já capturado.
    try { await guarda.fechar(); } catch { diagnostico.encerramentoIncerto = true; }
    Object.assign(diagnostico, guarda.estado());
  }
}
