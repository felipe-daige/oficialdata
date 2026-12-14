/**
 * Relogin do SIDEB sob demanda, pelo e-CNPJ, com o desafio do gov.br classificado pelo 2Captcha.
 *
 * O IdP de SP pede `max_age=3600`: a sessão morre em 1 h e manter viva não renova (medido em
 * 06/11/2026). Por isso o login acontece quando um pedido chega e encontra a sessão caída, nunca
 * num laço. Provado em 08/12/2026 no Chrome `:95`: 2 rodadas, R$ 0,04, ~46 s.
 *
 * O certificado é escolhido pelo próprio Chrome (política `AutoSelectCertificateForUrls`); o
 * solver só vê a grade. Gasto passa pelo freio compartilhado de `govbr-relogar-certificado.mjs`
 * (teto mensal único, intervalo e limite diário por grupo) e fica no mesmo livro dos outros relogins.
 */
import { ORIGEM, RAIZ } from './ato.mjs';

export const ENTRADA_SP = `${ORIGEM}${RAIZ}/EmitirECND`;
export const GRUPO_SP = 'sefaz-sp';
const dormir = ms => new Promise(r => setTimeout(r, ms));

/** Lê o caminho do browser no `/json/version` da porta local; nunca aceita host externo. */
export async function endpointDoChrome(http, buscar = fetch) {
  const base = new URL(http);
  if (!['127.0.0.1', 'localhost'].includes(base.hostname)) throw Error('CDP_NAO_LOCAL');
  const versao = await (await buscar(new URL('/json/version', base), { signal: AbortSignal.timeout(5000) })).json();
  const ws = new URL(versao.webSocketDebuggerUrl);
  if (!/^\/devtools\/browser\/[A-Za-z0-9-]+$/.test(ws.pathname) || ws.port !== base.port) throw Error('CDP_ENDPOINT_INVALIDO');
  return { porta: Number(ws.port), caminho: ws.pathname };
}

/**
 * `modulos()` devolve `{ conectarPorPerfil, criarReloginComFreio }`. Em produção vem dos arquivos
 * de `ferramentas/` da release (caminhos por env, como o CDP do PE); nos testes, falsos.
 */
export function criarReloginSp({ endpoint, perfil, chave2c, modulos, dirFreio = '/estado/govbr-manter',
  buscar = fetch, esperaMs = 60000, passoMs = 2000 }) {
  return async () => {
    const { conectarPorPerfil, criarReloginComFreio } = await modulos();
    const nav = await conectarPorPerfil({ perfil: perfil(), endpoint: await endpointDoChrome(endpoint(), buscar) });
    let page = null;
    try {
      page = await nav.newPage();
      await page.goto(ENTRADA_SP).catch(() => undefined);
      let url = '';
      for (let t = 0; t < esperaMs; t += passoMs) {
        await dormir(passoMs);
        url = await page.lerUrl().catch(() => url);
        if (/^https:\/\/sso\.acesso\.gov\.br\/login/.test(url)) break;
        if (url.split('?')[0] === ENTRADA_SP) return { ok: true, rodadas: 0, custoEstimadoBrl: 0, motivo: 'SESSAO_VIVA' };
      }
      if (!/^https:\/\/sso\.acesso\.gov\.br\/login/.test(url)) {
        return { ok: false, rodadas: 0, custoEstimadoBrl: 0, motivo: 'LOGIN_UNICO_NAO_ALCANCADO' };
      }
      const relogar = criarReloginComFreio({ dir: dirFreio, chave2c, grupo: GRUPO_SP });
      return await relogar(page, 'sidebsp', nav);
    } finally {
      await page?.close().catch(() => undefined);
      await nav.disconnect().catch(() => undefined);
    }
  };
}

/** Liga o relogin só com as três condições de produção; sem elas o serviço espera o humano. */
export function reloginSpDoAmbiente(env = process.env, { endpoint, perfil } = {}) {
  if (env.RPA_RELOGIN_AUTOMATICO !== '1' || !env.TWOCAPTCHA_KEY || !env.RPA_SEFAZ_SP_RELOGIN_MODULO
    || !env.RPA_SEFAZ_SP_CDP_MODULO) return null;
  return criarReloginSp({ endpoint, perfil, chave2c: env.TWOCAPTCHA_KEY,
    modulos: async () => ({ ...(await import(env.RPA_SEFAZ_SP_CDP_MODULO)), ...(await import(env.RPA_SEFAZ_SP_RELOGIN_MODULO)) }) });
}

/** SIDEB: dias úteis, 06h às 21h de Brasília (feriado não é conhecido aqui; a origem responde). */
export function dentroDoHorarioSp(agora = new Date()) {
  const partes = Object.fromEntries(new Intl.DateTimeFormat('en-US', { timeZone: 'America/Sao_Paulo',
    weekday: 'short', hour: '2-digit', hourCycle: 'h23' }).formatToParts(agora).map(p => [p.type, p.value]));
  const hora = Number(partes.hour);
  return !['Sat', 'Sun'].includes(partes.weekday) && hora >= 6 && hora < 21;
}
