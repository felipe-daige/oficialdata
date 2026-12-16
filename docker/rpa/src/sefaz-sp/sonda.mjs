/** Guarda da entrada regular SP: permite inicialização nativa, bloqueia emissão/download. */
const ORIGEM = 'https://www4.fazenda.sp.gov.br';
const BASE = '/SIDEB/CertidaoNegativaDebitos';
const SSO = new Set(['sso.acesso.gov.br', 'idp.sp.gov.br', 'www.identityprd.fazenda.sp.gov.br']);

export function pedidoPermitidoNaSonda(url, metodo) {
  let u;try { u = new URL(url); } catch { return false; }
  if (!['https:', 'data:', 'about:'].includes(u.protocol) || /logout|sign-?out/i.test(u.pathname)) return false;
  if (u.origin === ORIGEM) {
    if (u.pathname.toLowerCase().includes('/baixarcertidao')) return false;
    if (['GET', 'HEAD'].includes(metodo)) return true;
    return metodo === 'POST' && [BASE + '/signin-wsfed', BASE + '/_blazor/negotiate', BASE + '/_blazor'].includes(u.pathname);
  }
  return ['GET', 'HEAD'].includes(metodo) || (metodo === 'POST' && SSO.has(u.hostname));
}

export async function protegerSondaSp(page) {
  await page.setRequestInterception(true);
  let bloqueados = 0;
  page.on('request', pedido => {
    const permitido = pedidoPermitidoNaSonda(pedido.url(), pedido.method());
    if (!permitido) bloqueados++;
    (permitido ? pedido.continue() : pedido.abort()).catch(() => {});
  });
  return () => bloqueados;
}

/** Usável pelo atendente ou pela sonda isolada; fecha somente a aba criada aqui. */
export async function sondarBrowserSp(browser, { instrumentar = async () => {} } = {}) {
  let page, etapa = 'ABRIR_ABA';const inicio = Date.now();
  try {
    page = await browser.newPage();
    await instrumentar(page);
    const bloqueados = await protegerSondaSp(page);etapa = 'ENTRADA_REGULAR';
    const resposta = await page.goto(ORIGEM + BASE + '/EmitirECND', { waitUntil: 'domcontentloaded', timeout: 30000 });
    etapa = 'AGUARDAR_DOM_TERMINAL';
    await page.waitForFunction(() => !!document.querySelector('#formEmitir #tipoDocumento')
      || (location.hostname === 'sso.acesso.gov.br' && location.pathname.startsWith('/login'))
      || /HTTP ERROR 500|Forbidden|Failed to resume the session|Problema \(20\) no acesso/i.test(document.body?.innerText ?? ''),
    { timeout: 10000 }).catch(() => {});
    etapa = 'LER_DOM_TERMINAL';
    const resultado = await page.evaluate(() => ({
      emissor: location.origin === 'https://www4.fazenda.sp.gov.br' && location.pathname === '/SIDEB/CertidaoNegativaDebitos/EmitirECND',
      autenticado: [...document.querySelectorAll('button')].some(e => e.innerText.trim() === 'Sair'),
      formulario: !!document.querySelector('#formEmitir #tipoDocumento'),
      login: location.hostname === 'sso.acesso.gov.br' && location.pathname.startsWith('/login'),
      redirecionamento_sso: ['sso.acesso.gov.br', 'idp.sp.gov.br', 'www.identityprd.fazenda.sp.gov.br'].includes(location.hostname),
      erro500: /HTTP ERROR 500/.test(document.body?.innerText ?? ''),
      erroSessao: /Failed to resume the session/i.test(document.body?.innerText ?? ''),
      erroSso: /Problema \(20\) no acesso/i.test(document.body?.innerText ?? ''),
      erroBlazor: (() => { const e = document.querySelector('#blazor-error-ui');return !!e && getComputedStyle(e).display !== 'none'; })(),
    }));
    return { estado: resultado.erroSso ? 'ERRO_RETORNO_SSO' : resultado.erroSessao || resultado.erroBlazor ? 'SESSAO_INTERROMPIDA'
      : resultado.emissor && resultado.autenticado && resultado.formulario && !resultado.erro500 ? 'FORMULARIO_AUTENTICADO'
        : resultado.login ? 'AGUARDANDO_HUMANO' : resultado.redirecionamento_sso ? 'REDIRECIONAMENTO_SSO' : 'SESSAO_NAO_CONFERIDA',
    ...resultado, http_entrada: resposta?.status() ?? null, emissao: false, requisicoes_bloqueadas: bloqueados(),
    inicializacao_interativa: 'NAO_MEDIDA', milissegundos: Date.now() - inicio, observado_em: new Date().toISOString() };
  } catch (e) {
    return { estado: 'SONDAGEM_INDETERMINADA', etapa, emissao: false,
      causa_tecnica: /Execution context was destroyed|Cannot find context/i.test(e?.message ?? '') ? 'CONTEXTO_EM_TRANSICAO' : 'NAO_IDENTIFICADA',
      milissegundos: Date.now() - inicio };
  } finally { await page?.close().catch(() => {}); }
}
