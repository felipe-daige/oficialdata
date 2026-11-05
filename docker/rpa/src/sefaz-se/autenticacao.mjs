/** Autenticação oficial A1 e seleção do vínculo próprio; nunca emite documento. */
import { criarClienteCertificadoSe, DOCUMENTO_SE } from './certificado.mjs';
import { ENTRADA_SE } from './navegacao.mjs';
const PORTAL = 'https://portal.apps.sefaz.se.gov.br';
const TOKEN = '/auth/realms/fazendario/protocol/openid-connect/token';
const VINCULO = '/auth/realms/fazendario/mudar-vinculo';
export function telemetriaOpcionalSe(url, metodo) {
  try { const u = new URL(url);return metodo === 'POST' && u.origin === 'https://elastic.apps.sefaz.se.gov.br'
    && u.pathname === '/intake/v2/rum/events' && !u.username && !u.password && !u.hash; } catch { return false; }
}
export function contextoRenovadoSe(respostas) {
  const contexto = respostas.findIndex(r => r.rota === VINCULO && r.http === 204);
  return contexto >= 0 && respostas.slice(contexto + 1).some(r => r.rota === TOKEN && r.http === 200);
}
export async function lerRetornoAutenticacaoSe(r) {
  const u = new URL(r.url());
  if (u.origin !== PORTAL || ![TOKEN, VINCULO].includes(u.pathname) || r.request().method() !== 'POST') return null;
  // OPTIONS não é resposta funcional; o POST mudar-vinculo retorna204 sem corpo.
  const bytes = r.status() === 204 ? Buffer.alloc(0) : await r.buffer();
  if (bytes.length > 2 * 1024 * 1024) throw Error('AUTENTICACAO_SE_RETORNO_EXCESSIVO');
  return { url: r.url(), http: r.status(), bytes_base64: bytes.toString('base64') };
}
export function pedidoAutenticacaoSe(url, metodo, corpo, vinculoProprioConfirmado = false) {
  let u;try { u = new URL(url); } catch { return false; }
  if (u.username || u.password || u.hash || u.origin !== PORTAL || metodo !== 'POST'
    || typeof corpo !== 'string' || Buffer.byteLength(corpo) > 32768) return false;
  const p = new URLSearchParams(corpo);
  if (u.pathname === TOKEN) return p.getAll('grant_type').length === 1
    && ['authorization_code', 'refresh_token'].includes(p.get('grant_type'));
  return u.pathname === VINCULO && vinculoProprioConfirmado === true
    && [...p.keys()].sort().join(',') === 'tpVinculo,uuid'
    && p.get('tpVinculo') === 'Empresa Não Inscrita'
    && typeof p.get('uuid') === 'string' && /^[\w-]{1,128}$/.test(p.get('uuid'));
}
export function retornoCertificadoSe(http, location, origem) {
  if (![302, 303].includes(http) || typeof location !== 'string') throw Error('CERTIFICADO_SE_RECUSOU_AUTENTICACAO');
  const u = new URL(location, origem);
  if (u.origin !== PORTAL || u.pathname !== '/auth/realms/fazendario/broker/login-certificado/endpoint'
    || u.username || u.password || u.hash) throw Error('CALLBACK_CERTIFICADO_SE_FORA_CONTRATO');
  return u.href;
}
/** Executada no DOM: o select pode ser readonly quando há um único vínculo próprio. */
export function confirmacaoVinculoSeDom(acionar = false) {
  const visivel = e => { const r = e.getBoundingClientRect();return r.width > 0 && r.height > 0; };
  const sels = [...document.querySelectorAll('[data-cy="select-vinculo"] [role="combobox"]')].filter(visivel);
  const botoes = [...document.querySelectorAll('[data-cy="botao-ok-selecionar-vinculo"] button')].filter(visivel);
  if (sels.length !== 1 || botoes.length !== 1) return { pronto: false, motivo: 'CONTEXTO_AMBIGUO_OU_AUSENTE' };
  const sel = sels[0], b = botoes[0];
  if (sel.getAttribute('aria-label')?.replace(/\D/g, '') !== '63112970000107') return { pronto: false, motivo: 'VINCULO_DIVERGENTE' };
  const dialog = b.closest('[role="dialog"]');
  if (!dialog || sel.closest('[role="dialog"]') !== dialog || b.disabled || b.closest('[hidden],[inert],[aria-hidden="true"]'))
    return { pronto: false, motivo: 'CONFIRMACAO_NAO_HABILITADA' };
  const r = b.getBoundingClientRect(), x = r.left + r.width / 2, y = r.top + r.height / 2;
  if (x < 0 || y < 0 || x >= window.innerWidth || y >= window.innerHeight) return { pronto: false, motivo: 'CONFIRMACAO_FORA_VIEWPORT' };
  const acima = document.elementFromPoint(x, y);
  if (!acima || (acima !== b && !b.contains(acima))) return { pronto: false, motivo: 'CONFIRMACAO_OBSTRUIDA' };
  // Mesmo botão/evento do aplicativo, sem fabricar POST ou remover readonly/disabled.
  if (acionar) b.click();
  return { pronto: true, acionado: acionar, documento_proprio_conferido: true,
    seletor_readonly: sel.getAttribute('aria-disabled') === 'true', viewport: { largura: window.innerWidth, altura: window.innerHeight } };
}
/** Destino do browser é delegado ao único mTLS; resposta local evita página de erro/retry. */
export async function aguardarDelegacaoCertificadoSe(q) {
  if (q.method() !== 'GET' || !q.isNavigationRequest() || q.resourceType() !== 'document') throw Error('DESTINO_CERTIFICADO_SE_NAO_NAVEGACAO');
  await q.respond({ status: 200, contentType: 'text/html', headers: { 'Cache-Control': 'no-store' },
    body: '<!doctype html><meta charset="utf-8"><link rel="icon" href="data:,"><title>Autenticação em andamento</title>' });
}
export function iconeCertificadoSe(url, metodo, recurso) {
  try { const u = new URL(url);return metodo === 'GET' && recurso === 'other'
    && u.origin === 'https://portal-cert.apps.sefaz.se.gov.br' && u.pathname === '/favicon.ico' && !u.search && !u.hash; }
  catch { return false; }
}
async function limitarEncerramentoSe(promise, ms = 3000) {
  let timer;try { return await Promise.race([promise, new Promise((_, reject) => { timer = setTimeout(() => reject(Error('ENCERRAMENTO_AUTENTICACAO_SE_TEMPO')), ms); })]); }
  finally { clearTimeout(timer); }
}
export function criarAutenticadorSe({ registrar, clienteCertificado, ...certificado } = {}) {
  if (typeof registrar !== 'function') throw Error('AUTENTICACAO_SE_SEM_CHECKPOINT');
  return async (page, p) => {
    if (p?.documento !== DOCUMENTO_SE) throw Error('AUTENTICACAO_SE_ALVO_FORA_ESCOPO');
    // Um cliente por operação; um único mTLS. Falha exige diagnóstico, nunca loop de login.
    const cliente = clienteCertificado ?? criarClienteCertificadoSe({ ...certificado, registrar });
    let destino, certGet = 0, contextoPost = 0, proprio = false, falha;
    const pendentes = new Set(), respostas = [];
    const acompanhar = promise => { pendentes.add(promise);promise.catch(e => { falha ??= e; }).finally(() => pendentes.delete(promise)); };
    const tratar = async q => {
      try {
        const u = new URL(q.url());
        if (u.hostname === 'portal-cert.apps.sefaz.se.gov.br') {
          if (iconeCertificadoSe(q.url(), q.method(), q.resourceType())) {
            await registrar('ICONE_CERTIFICADO_BLOQUEADO', { rota: '/favicon.ico', sem_autenticacao: true });await q.abort();return;
          }
          if (destino) {
            await registrar('CERTIFICADO_DESTINO_ADICIONAL_BLOQUEADO', { url: q.url(), metodo: q.method(),
              recurso: q.resourceType(), navegacao: q.isNavigationRequest(),
              frame_principal: q.frame() === page.mainFrame(), frame_url: q.frame()?.url() });
            throw Error('CERTIFICADO_SE_DESTINO_REPETIDO');
          }
          destino = u.href;await registrar('AUTENTICACAO_DESTINO_NATIVO', { url: destino, resposta_browser: 'ESPERA_LOCAL_NAO_E_RESPOSTA_MTLS' });
          await aguardarDelegacaoCertificadoSe(q);return;
        }
        if (u.hostname === 'sic.apps.sefaz.se.gov.br' || u.hostname === 'integracao-fazendario.apps.sefaz.se.gov.br') {
          // Nem uma emissão automática ou download incidental é permitido durante autenticação.
          if (!['GET', 'HEAD', 'OPTIONS'].includes(q.method()) || /imprimirCertidao/.test(u.pathname)) throw Error('AUTENTICACAO_SE_NAO_EMITE');
        }
        if (!['GET', 'HEAD', 'OPTIONS'].includes(q.method())) {
          if (telemetriaOpcionalSe(q.url(), q.method())) {
            // RUM foi medido na captura discriminante; continua bloqueado, sem invalidar o SSO.
            await registrar('TELEMETRIA_OPCIONAL_BLOQUEADA', { host: u.hostname, rota: u.pathname, metodo: q.method() });
            await q.abort();return;
          }
          if (!pedidoAutenticacaoSe(q.url(), q.method(), q.postData(), proprio)) {
            await registrar('AUTENTICACAO_POST_BLOQUEADO', { url: q.url(), metodo: q.method(), corpo: q.postData(), vinculo_proprio_conferido: proprio });
            throw Error('POST_AUTENTICACAO_SE_FORA_CONTRATO');
          }
          if (u.pathname === VINCULO && ++contextoPost !== 1) throw Error('VINCULO_SE_SEM_REPETICAO');
          await registrar(u.pathname === VINCULO ? 'CONTEXTO_NATIVO_RESERVADO' : 'TOKEN_NATIVO_PEDIDO', { url: q.url(), corpo: q.postData(), documento: DOCUMENTO_SE });
        }
        await q.continue();
      } catch (e) { falha ??= e;await q.abort().catch(() => {}); }
    };
    const pedido = q => acompanhar(tratar(q));
    const resposta = r => {
      const u = new URL(r.url());
      if (['portal.apps.sefaz.se.gov.br', 'portais-fazendario.apps.sefaz.se.gov.br'].includes(u.hostname)
        && (r.request().isNavigationRequest() || r.status() >= 400)) {
        acompanhar(registrar('AUTENTICACAO_NAVEGACAO_RETORNO', { url: r.url(), http: r.status(),
          metodo: r.request().method(), recurso: r.request().resourceType(),
          frame_principal: r.request().frame() === page.mainFrame(),
          cadeia: r.request().redirectChain().map(q => ({ url: q.url(), metodo: q.method(), http: q.response()?.status() })) }));
      }
      if (u.origin !== PORTAL || ![TOKEN, VINCULO].includes(u.pathname) || r.request().method() !== 'POST') return;
      acompanhar((async () => {
        await registrar('AUTENTICACAO_RETORNO', await lerRetornoAutenticacaoSe(r));
        respostas.push({ rota: u.pathname, http: r.status() });
        if (r.status() >= 400) throw Error('AUTENTICACAO_SE_RECUSADA');
      })());
    };
    await page.setRequestInterception(true);page.on('request', pedido);page.on('response', resposta);
    try {
      await page.goto(ENTRADA_SE, { waitUntil: 'networkidle2', timeout: 45000 });
      // networkidle não é DOM terminal: Angular ainda pode estar iniciando o redirect ao SSO.
      await page.waitForFunction(() => !!document.querySelector('a[href*="/broker/login-certificado/login"]')
        || (location.hostname === 'portais-fazendario.apps.sefaz.se.gov.br'
          && (!!document.querySelector('iframe[src*="sic-emissao.apps.sefaz.se.gov.br"]')
            || !!document.querySelector('[data-cy="botao-selecionar-vinculo"] button'))), { timeout: 25000 });
      const broker = await page.$('a[href*="/broker/login-certificado/login"]');
      if (broker) {
        await broker.click();
        const teto = Date.now() + 20000;
        while (!destino && !falha && Date.now() < teto) await new Promise(r => setTimeout(r, 100));
        if (falha) throw falha;if (!destino) throw Error('BROKER_SE_SEM_DESTINO');
        certGet++;const r = await cliente(destino);
        const callback = retornoCertificadoSe(r.http, r.headers.location, destino);
        await registrar('AUTENTICACAO_CALLBACK_RESERVADO', { url: callback });
        await page.goto(callback, { waitUntil: 'networkidle2', timeout: 45000 });
      }
      if (falha) throw falha;
      await page.goto('https://portais-fazendario.apps.sefaz.se.gov.br/private/portal-fazendario/vinculos', { waitUntil: 'networkidle2', timeout: 45000 });
      await page.waitForFunction(() => [...document.querySelectorAll('[data-cy="botao-selecionar-vinculo"] button')]
        .some(b => b.getBoundingClientRect().width > 0 && b.closest('sefaz-card-vinculo')?.textContent.includes('Empresa Não Inscrita')), { timeout: 15000 });
      await page.evaluate(() => [...document.querySelectorAll('[data-cy="botao-selecionar-vinculo"] button')]
        .find(b => b.getBoundingClientRect().width > 0 && b.closest('sefaz-card-vinculo')?.textContent.includes('Empresa Não Inscrita')).click());
      await page.waitForFunction(() => [...document.querySelectorAll('[data-cy="select-vinculo"] [role="combobox"]')]
        .some(e => e.getBoundingClientRect().width > 0 && e.getAttribute('aria-label')?.includes('63.112.970/0001-07')), { timeout: 15000 });
      if (falha) throw falha;
      // Conferência do DOM imediatamente antes da única confirmação nativa do contexto.
      const conferido = await page.evaluate(() => {
        const sel = [...document.querySelectorAll('[data-cy="select-vinculo"] [role="combobox"]')].find(e => e.getBoundingClientRect().width > 0);
        return sel?.getAttribute('aria-label')?.replace(/\D/g, '') === '63112970000107';
      });
      if (!conferido) throw Error('VINCULO_SE_TITULAR_DIVERGENTE');
      await registrar('AUTENTICACAO_VINCULO_CONFERIDO', { documento: DOCUMENTO_SE, tipo: 'Empresa Não Inscrita', max_post: 1 });proprio = true;
      let ui;const limiteUi = Date.now() + 10000;
      do {
        ui = await page.evaluate(confirmacaoVinculoSeDom, false);
        if (ui.pronto || ui.motivo === 'VINCULO_DIVERGENTE') break;
        await new Promise(r => setTimeout(r, 250));
      } while (Date.now() < limiteUi);
      await registrar('CONFIRMACAO_VINCULO_UI', ui);
      if (falha) throw falha;
      if (!ui.pronto) throw Error(ui.motivo);
      await registrar('CONFIRMACAO_VINCULO_RESERVADA', { documento: DOCUMENTO_SE, max_cliques: 1, instante: new Date().toISOString() });
      const clicado = await page.evaluate(confirmacaoVinculoSeDom, true);
      if (!clicado.acionado) throw Error('CONFIRMACAO_VINCULO_MUDOU_ANTES_CLIQUE');
      const teto = Date.now() + 20000;
      while (!falha && !contextoRenovadoSe(respostas) && Date.now() < teto) await new Promise(r => setTimeout(r, 100));
      if (falha) throw falha;
      if (!contextoRenovadoSe(respostas)) throw Error('VINCULO_SE_SEM_CONFIRMACAO_SERVIDOR');
      await registrar('AUTENTICACAO_CONCLUIDA', { certificado_gets: certGet, contexto_posts: contextoPost, respostas, emissoes: 0, instante: new Date().toISOString() });
      return { certificado_gets: certGet, contexto_posts: contextoPost, emissoes: 0 };
    } catch (e) {
      await registrar('AUTENTICACAO_FALHOU', { nome: e.name, mensagem: e.message, certificado_gets: certGet, contexto_posts: contextoPost, url: page.url(), html: await page.content().catch(() => null) });
      throw e;
    } finally {
      try { await limitarEncerramentoSe(Promise.allSettled([...pendentes])); }
      finally { page.off('request', pedido);page.off('response', resposta);await limitarEncerramentoSe(page.setRequestInterception(false)); }
    }
  };
}
