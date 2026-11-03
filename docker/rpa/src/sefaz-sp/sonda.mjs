/** Guarda da entrada regular SP: permite inicialização nativa, bloqueia emissão/download. */
const ORIGEM = 'https://www4.fazenda.sp.gov.br';
const BASE = '/SIDEB/CertidaoNegativaDebitos';
const SSO = new Set(['sso.acesso.gov.br', 'idp.sp.gov.br', 'www.identityprd.fazenda.sp.gov.br']);

export function pedidoPermitidoNaSonda(url, metodo) {
  let u;try { u = new URL(url); } catch { return false; }
  if (!['https:', 'data:', 'about:'].includes(u.protocol)) return false;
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
