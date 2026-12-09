/**
 * Login na SEFAZ-SE com o A1 da casa (e-CNPJ 63.112.970/0001-07) e vínculo "Empresa Não Inscrita".
 *
 * O certificado só serve para ENTRAR: o portal emite a certidão para qualquer CPF/CNPJ digitado no
 * formulário (medido em 09/12/2026, logado com o nosso A1 e emitindo para o CPF do dono). O broker
 * "Certificado Digital" manda o Chrome a `portal-cert`, que pede certificado cliente no TLS; o Chrome
 * não tem o A1, então essa ÚNICA navegação é segurada com uma página local e refeita por nós em Node
 * (mTLS com o PFX), sem seguir redirect. O 302 devolvido é o callback do broker, que o Chrome abre.
 */
import { get, Agent } from 'node:https';
import { rootCertificates } from 'node:tls';
import { conferirDestinoCertificadoSe } from './certificado.mjs';
import { INTERMEDIARIA_R36_PEM } from './intermediaria-r36.mjs';

export const ENTRADA_SE = 'https://portais-fazendario.apps.sefaz.se.gov.br/private/portal-fazendario/modulo?sistema=SERVICOSONLINE&descricao=Servi%C3%A7os%20Online&menu=S88ddff7d';
export const VINCULOS_SE = 'https://portais-fazendario.apps.sefaz.se.gov.br/private/portal-fazendario/vinculos';
const CALLBACK_SE = 'https://portal.apps.sefaz.se.gov.br/auth/realms/fazendario/broker/login-certificado/endpoint';
// A origem omite a intermediária na cadeia TLS; só este cliente a recebe (raízes e hostname seguem verificados).
export const INTERMEDIARIA_SE = INTERMEDIARIA_R36_PEM;
const dorme = ms => new Promise(r => setTimeout(r, ms));

/** Um GET mTLS no destino publicado pelo broker; devolve o 302 sem segui-lo. */
export function getCertificadoSe(destino, { pfx, senha }) {
  const u = conferirDestinoCertificadoSe(destino);
  const agent = new Agent({ pfx, passphrase: senha, rejectUnauthorized: true, keepAlive: false, ca: [...rootCertificates, INTERMEDIARIA_SE] });
  return new Promise((resolve, reject) => {
    const q = get(u, { agent, timeout: 20000 }, r => {
      r.resume();r.on('end', () => { agent.destroy();resolve({ http: r.statusCode, location: r.headers.location }); });
    });
    q.on('error', e => { agent.destroy();reject(e); });q.on('timeout', () => q.destroy(Error('MTLS_SE_TEMPO')));
  });
}

/** O callback tem de ser o endpoint do broker na origem; nada mais é aberto com o código. */
export function callbackCertificadoSe(r, destino) {
  if (![302, 303].includes(r?.http) || typeof r.location !== 'string') throw Error('MTLS_SE_RECUSADO');
  const u = new URL(r.location, destino);
  if (`${u.origin}${u.pathname}` !== CALLBACK_SE || u.username || u.password || u.hash) throw Error('CALLBACK_SE_FORA_DO_CONTRATO');
  return u.href;
}

/** Vínculo confirmado = POST mudar-vinculo 204 seguido de token 200 (o refresh já no contexto novo). */
export function vinculoConfirmadoSe(respostas, desde = 0) {
  const v = respostas.findIndex(x => x.rota === 'vinculo' && x.http === 204 && x.t >= desde);
  return v >= 0 && respostas.slice(v + 1).some(x => x.rota === 'token' && x.http === 200);
}

export async function autenticarSe(page, { pfx, senha, mtls = getCertificadoSe }) {
  if (!pfx || typeof senha !== 'string') throw Error('A1_SE_NAO_PROVISIONADO');
  let destino = null;
  const respostas = [];
  const onReq = async q => {
    try {
      const u = new URL(q.url());
      if (u.hostname === 'portal-cert.apps.sefaz.se.gov.br') {
        if (!destino && q.isNavigationRequest() && q.method() === 'GET') {
          destino = q.url();
          return await q.respond({ status: 200, contentType: 'text/html', headers: { 'Cache-Control': 'no-store' },
            body: '<!doctype html><meta charset="utf-8"><link rel="icon" href="data:,"><title>Autenticando</title>' });
        }
        return await q.abort();
      }
      return await q.continue();
    } catch { /* pedido já tratado ou página fechada */ }
  };
  const onResp = r => {
    if (r.request().method() !== 'POST') return;
    const u = r.url();
    if (/\/auth\/realms\/fazendario\/mudar-vinculo$/.test(u)) respostas.push({ rota: 'vinculo', http: r.status(), t: Date.now() });
    else if (/\/auth\/realms\/fazendario\/protocol\/openid-connect\/token$/.test(u)) respostas.push({ rota: 'token', http: r.status(), t: Date.now() });
  };
  await page.setRequestInterception(true);page.on('request', onReq);page.on('response', onResp);
  try {
    await page.goto(ENTRADA_SE, { waitUntil: 'networkidle2', timeout: 45000 });
    // networkidle não é DOM terminal: o Angular ainda pode estar indo ao SSO.
    await page.waitForFunction(() => !!document.querySelector('a[href*="/broker/login-certificado/login"]')
      || (location.hostname === 'portais-fazendario.apps.sefaz.se.gov.br'
        && (!!document.querySelector('iframe[src*="sic-emissao"]') || !!document.querySelector('[data-cy="botao-selecionar-vinculo"] button'))), { timeout: 25000 });
    const broker = await page.$('a[href*="/broker/login-certificado/login"]');
    if (broker) {
      await broker.click();
      const teto = Date.now() + 20000;while (!destino && Date.now() < teto) await dorme(100);
      if (!destino) throw Error('BROKER_SE_SEM_DESTINO');
      const callback = callbackCertificadoSe(await mtls(destino, { pfx, senha }), destino);
      await page.goto(callback, { waitUntil: 'networkidle2', timeout: 45000 });
    }
    await page.goto(VINCULOS_SE, { waitUntil: 'networkidle2', timeout: 45000 });
    await page.waitForFunction(() => [...document.querySelectorAll('[data-cy="botao-selecionar-vinculo"] button')]
      .some(b => b.getBoundingClientRect().width > 0 && b.closest('sefaz-card-vinculo')?.textContent.includes('Empresa Não Inscrita')), { timeout: 20000 });
    await page.evaluate(() => [...document.querySelectorAll('[data-cy="botao-selecionar-vinculo"] button')]
      .find(b => b.getBoundingClientRect().width > 0 && b.closest('sefaz-card-vinculo')?.textContent.includes('Empresa Não Inscrita')).click());
    // O diálogo mostra o CNPJ do vínculo; só confirmamos o da casa.
    await page.waitForFunction(() => [...document.querySelectorAll('[data-cy="select-vinculo"] [role="combobox"]')]
      .some(e => e.getBoundingClientRect().width > 0 && e.getAttribute('aria-label')?.replace(/\D/g, '') === '63112970000107')
      && [...document.querySelectorAll('[data-cy="botao-ok-selecionar-vinculo"] button')].some(b => b.getBoundingClientRect().width > 0 && !b.disabled), { timeout: 15000 });
    const desde = Date.now();
    await page.evaluate(() => [...document.querySelectorAll('[data-cy="botao-ok-selecionar-vinculo"] button')]
      .find(b => b.getBoundingClientRect().width > 0 && !b.disabled).click());
    const teto = Date.now() + 20000;
    while (!vinculoConfirmadoSe(respostas, desde) && Date.now() < teto) await dorme(100);
    if (!vinculoConfirmadoSe(respostas, desde)) throw Error('VINCULO_SE_SEM_CONFIRMACAO');
  } finally {
    page.off('request', onReq);page.off('response', onResp);
    await page.setRequestInterception(false).catch(() => {});
  }
}
