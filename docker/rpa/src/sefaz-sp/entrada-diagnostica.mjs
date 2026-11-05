/** Captura uma entrada oficial antes de qualquer interação com autenticação. */
import { createHash } from 'node:crypto';
import { EMISSOR_SP } from './manter.mjs';
import { pedidoPermitidoNaSonda } from './sonda.mjs';
import { metadadosRetornoGovSp, snapshotSessaoGovSp } from './diagnostico-captcha.mjs';
const sha = s => typeof s === 'string' && s ? createHash('sha256').update(s).digest('hex') : null;
export function localPublicoEntradaSp(url) {
  const u = new URL(url);
  return { dominio: u.hostname, rota: u.hostname.endsWith('hcaptcha.com') ? '/[rota-omitida]' : u.pathname };
}
export async function capturarEntradaSp(cdp, { registrar, anteriorAuthorizationHash, esperar = ms => new Promise(r => setTimeout(r, ms)), rodadas = 60 }) {
  let target, session, remover, falhas = 0, bloqueios = 0, frame;const pendentes = new Set(), documentos = new Set(), cadeia = [];
  const extras = new Map();
  const guardar = p => { pendentes.add(p);p.catch(() => falhas++).finally(() => pendentes.delete(p)); };
  const extra = p => {
    const cookies = (p.associatedCookies ?? []).map(c => ({ nome: c.cookie.name, dominio: c.cookie.domain,
      enviado: c.blockedReasons?.length === 0, bloqueios: c.blockedReasons, valor_sha256: sha(c.cookie.value) }));
    guardar(registrar('PEDIDO_EXTRA', { pedido_id: p.requestId, cookies, origin: p.headers.Origin ?? p.headers.origin ?? null,
      referer: p.headers.Referer ?? p.headers.referer ?? null }));
  };
  try {
    target = (await cdp.send('Target.createTarget', { url: 'about:blank', background: true })).targetId;
    session = (await cdp.send('Target.attachToTarget', { targetId: target, flatten: true })).sessionId;
    await cdp.send('Page.enable', {}, session);await cdp.send('Network.enable', {}, session);
    frame = (await cdp.send('Page.getFrameTree', {}, session)).frameTree.frame.id;
    remover = cdp.ouvir(e => {
      if (e.sessionId !== session) return;const p = e.params;
      if (e.method === 'Fetch.requestPaused') {
        const ok = pedidoPermitidoNaSonda(p.request.url, p.request.method);
        if (!ok) bloqueios++;
        guardar(cdp.send(ok ? 'Fetch.continueRequest' : 'Fetch.failRequest', { requestId: p.requestId, ...(!ok ? { errorReason: 'Aborted' } : {}) }, session));
      }
      if (e.method === 'Network.requestWillBeSent' && p.frameId === frame && p.type === 'Document') {
        documentos.add(p.requestId);
        for (const x of extras.get(p.requestId) ?? []) extra(x);extras.delete(p.requestId);
        if (p.redirectResponse) {
          const r = p.redirectResponse;cadeia.push({ ...localPublicoEntradaSp(r.url), http: r.status, fase: 'REDIRECT' });
          guardar(registrar('REDIRECT', { pedido_id: p.requestId, origem: r.url, destino: p.request.url,
            http: r.status, metodo_seguinte: p.request.method, location: r.headers.location ?? r.headers.Location,
            ...metadadosRetornoGovSp(r.headers) }));
        }
        guardar(registrar('PEDIDO_DOCUMENTO', { pedido_id: p.requestId, url: p.request.url, metodo: p.request.method, instante: p.wallTime }));
      }
      if (e.method === 'Network.requestWillBeSentExtraInfo') {
        if (documentos.has(p.requestId)) extra(p);
        else if (extras.size < 100) extras.set(p.requestId, [...(extras.get(p.requestId) ?? []), p]);
      }
      if (documentos.has(p.requestId) && e.method === 'Network.responseReceivedExtraInfo')
        guardar(registrar('RESPOSTA_EXTRA', { pedido_id: p.requestId, http: p.statusCode, ...metadadosRetornoGovSp(p.headers) }));
      if (documentos.has(p.requestId) && e.method === 'Network.responseReceived') {
        const r = p.response;cadeia.push({ ...localPublicoEntradaSp(r.url), http: r.status, fase: 'FINAL' });
        guardar(registrar('RESPOSTA_DOCUMENTO', { pedido_id: p.requestId, url: r.url, http: r.status, ...metadadosRetornoGovSp(r.headers) }));
      }
    });
    await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }] }, session);
    await registrar('RESERVA_ENTRADA', { url: EMISSOR_SP, max_navegacoes: 1, cliques_login: 0, captcha_submissoes: 0, emissoes: 0 });
    await cdp.send('Page.navigate', { url: EMISSOR_SP }, session);
    let dom;
    for (let i = 0; i < rodadas; i++) {
      await esperar(500);
      try {
        const r = await cdp.send('Runtime.evaluate', { expression: `({url:location.href,html:document.documentElement.outerHTML,csrf:document.querySelector('input[name="_csrf"]')?.value??null,erros:[...new Set((document.body?.innerText??'').match(/ERL\\d{7}/g)??[])],formulario:!!document.querySelector('#formEmitir #tipoDocumento'),sair:[...document.querySelectorAll('button')].some(e=>e.innerText.trim()==='Sair'),login:location.hostname==='sso.acesso.gov.br'&&location.pathname==='/login'})`, returnByValue: true, timeout: 3000 }, session);
        if (!r.exceptionDetails) dom = r.result.value;
        if (dom?.login || dom?.formulario || dom?.erros?.length) break;
      } catch { /* contexto pode mudar durante redirect */ }
    }
    if (!dom) throw Error('ENTRADA_SP_SEM_DOM');
    await registrar('DOM_FINAL', dom);
    let novoContexto = null;
    if (dom.login) {
      const snapshot = snapshotSessaoGovSp({ ...dom, cookies: (await cdp.send('Storage.getCookies')).cookies });
      await registrar('SESSAO_LOGIN', snapshot);
      if (snapshot.authorization_sha256 && anteriorAuthorizationHash) novoContexto = snapshot.authorization_sha256 !== anteriorAuthorizationHash;
    }
    await Promise.allSettled([...pendentes]);
    return { cadeia, primeira_resposta_falha: cadeia.find(r => r.http >= 400) ?? null, ...localPublicoEntradaSp(dom.url),
      login: dom.login, erros: dom.erros, formulario: dom.formulario, sair: dom.sair,
      contexto_novo: novoContexto, falhas_captura: falhas, bloqueios, emissao: false, login_cliques: 0, captcha_submissoes: 0 };
  } finally {
    await Promise.allSettled([...pendentes]);remover?.();
    if (session) { await cdp.send('Fetch.disable', {}, session).catch(() => {});await cdp.send('Target.detachFromTarget', { sessionId: session }).catch(() => {}); }
    // Só a aba criada nesta captura; Chrome e abas/perfis anteriores permanecem.
    if (target) await cdp.send('Target.closeTarget', { targetId: target }).catch(() => {});
  }
}
