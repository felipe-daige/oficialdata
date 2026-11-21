/**
 * Fala com a ponte CDP (/estado/cdp-ponte.mjs) em vez de abrir WebSocket próprio.
 *
 * 🔴 Cada conexão WebSocket nova ao Chrome dispara o diálogo "Permitir a depuração remota?",
 * que exige clique. A ponte segura UMA conexão consentida; todo mundo aqui passa por ela.
 */
const PONTE = 'http://127.0.0.1:9333/';

export async function cdp(m, p = {}, s = true) {
  const r = await fetch(PONTE, {
    method: 'POST',
    headers: { 'content-type': 'application/json' },
    body: JSON.stringify({ m, p, s }),
    signal: AbortSignal.timeout(90000),
  });
  const corpo = await r.json();
  if (corpo.erro) throw new Error(corpo.erro);
  return corpo.ok;
}

export async function aval(expressao, { esperarPromessa = false } = {}) {
  const r = await cdp('Runtime.evaluate', {
    expression: expressao, returnByValue: true, awaitPromise: esperarPromessa, timeout: 60000,
  });
  if (r.exceptionDetails) throw new Error('js: ' + (r.exceptionDetails.exception?.description || r.exceptionDetails.text).slice(0, 200));
  return r.result?.value;
}

export const reatar = () => cdp('_atar');
export const dorme = (ms) => new Promise((r) => setTimeout(r, ms));
