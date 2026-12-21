// Relogin automático das certidões eproc TJSP/TJSC/TJMS (19/11/2026, pedido do Felipe).
//
// O robô de certidões é HTTP puro: guarda o jar do portal (`certidoes.<uf>.jus.br`) e o mantém a cada
// 20 min (`tjsp-eproc:sessao-manter`). Quando a sessão cai, antes só voltava com login humano no VNC e
// `tjsp-eproc:sessao-importar --porta`, e a porta CDP deixou de existir nos Chromes consentidos.
//
// Aqui: no Chrome `govbr-recuperacao` (:90), aba PRÓPRIA, entrada do portal → Login Único → relogin
// pelo certificado sob o freio do livro (`criarReloginComFreio`, grupo `eproc-certidoes`) → portal
// autenticado (link `/logout`, mesmo marcador do `tjsp-eproc/login.js`) → cookies do host lidos pela
// sessão da aba e entregues à rota de sempre `POST /tjsp-eproc/sessao/importar`, que confere e renova.
// Nenhum cookie vai para disco, log ou stdout.
//
//   node eproc-certidoes-relogar.mjs --uma tjsp      # uma tentativa, agora
//   node eproc-certidoes-relogar.mjs --vigiar        # laço: confere a cada 5 min e reloga o que caiu
import { appendFile, mkdir, rename, writeFile } from 'node:fs/promises';
import { codigoChrome, conectarPorPerfil } from './cdp-browser-ws.mjs';

// TJMS desde 21/11/2026: mesmo portal eproc de certidões, mesmo robô (`docker/rpa/src/tjsp-eproc/login.js`).
export const TRIBUNAIS = Object.freeze(['tjsp', 'tjsc', 'tjms']);
const PERFIL = process.env.EPROC_PERFIL || '/estado/chromes/govbr-recuperacao/perfil';
const RPA = `http://127.0.0.1:${process.env.RPA_PORTA ?? 3000}`;
const INTERVALO_MS = 5 * 60000;
const PAUSA_APOS_FALHAS_MS = 30 * 60000;
const LOG = process.env.EPROC_RELOGIN_LOG || '/tmp/eproc-certidoes-relogar.log';
// Batimento para o religador do host (sem cookie, sem URL): ciclo vivo e o último desfecho por tribunal.
const STATUS = process.env.EPROC_RELOGIN_STATUS || '/dados/app/private/rpa/eproc-relogin/status.json';

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const log = (tipo, extra = {}) => appendFile(LOG, `${JSON.stringify({ ts: new Date().toISOString(), tipo, ...extra })}\n`).catch(() => undefined);

export const entradaDe = (uf) => {
  if (!TRIBUNAIS.includes(uf)) throw Error(`tribunal fora da lista: ${uf}`);
  // TJMS (21/11/2026): `/identificarSolicitante` dá 404; o "Entrar com gov.br" da home aponta `/login`.
  return uf === 'tjms' ? 'https://certidoes.tjms.jus.br/login' : `https://certidoes.${uf}.jus.br/identificarSolicitante`;
};

const ehGovbr = host => /(^|\.)acesso\.gov\.br$/.test(host);

/** Onde a aba está, para o laço de login. */
export const etapa = (uf, url, html = '') => {
  let u;
  try { u = new URL(url); } catch { return 'OUTRO'; }
  if (u.hostname === `certidoes.${uf}.jus.br`) return /href\s*=\s*["'][^"']*\/logout/i.test(html) ? 'AUTENTICADO' : 'PORTAL';
  if (u.hostname === 'sso.acesso.gov.br' && /^\/login/.test(u.pathname)) return 'LOGIN_UNICO';
  if (ehGovbr(u.hostname)) return 'GOVBR';
  return 'OUTRO';
};

/** Precisa relogar: sem jar importado ou portal pedindo login de novo. Falha técnica não reloga. */
export const precisaRelogar = (r) => (r?.estado === 'SUCESSO' && r?.semSessao === true) || r?.codigo === 'SESSAO_EXPIRADA';

const rota = async (caminho, corpo, buscar = fetch) => {
  const resp = await buscar(`${RPA}${caminho}`, {
    method: 'POST', headers: { authorization: `Bearer ${process.env.RPA_TOKEN}`, 'content-type': 'application/json' },
    body: JSON.stringify(corpo), signal: AbortSignal.timeout(45000),
  });
  return resp.json().catch(() => ({ estado: 'FALHA', codigo: `HTTP_${resp.status}` }));
};

// A URL do Login Único inclui state e nonce. Nem o texto do CDP nem os dados
// devolvidos pelo relogin podem levar a query para o log ou para o --uma.
const semQuery = texto => texto == null ? null : String(texto).split(/[?#]/, 1)[0].slice(0, 160);
const motivoFalha = (erro, fase) => {
  if (erro?.code === 'CDP_INTERCEPCAO') return semQuery(erro.message);
  const codigo = codigoChrome(erro?.erroChrome ?? erro?.message);
  if (codigo) return codigo;
  return /^CDP_[A-Z_]+$/.test(erro?.code) ? erro.code : `falha em ${fase}`;
};

export const relogar = async (uf, { conectar, relogin, esperar = dormir,
  importar = (c) => rota('/tjsp-eproc/sessao/importar', { tribunal: uf, cookies: c }) }) => {
  const t0 = Date.now();
  const entrada = entradaDe(uf);
  const host = new URL(entrada).hostname;
  const r = { tribunal: uf, ok: false, motivo: null, relogin: null, chegouGovbr: false };
  let nav, page, interceptacao, falhaNavegacao;
  let fase = 'conexão CDP';
  try {
    nav = await conectar();
    page = await nav.newPage();
    await page.observarNavegacao((dominio, erro) => {
      if (!erro && ehGovbr(dominio)) r.chegouGovbr = true;
      if (erro && (dominio === host || ehGovbr(dominio))) falhaNavegacao = `${dominio}: ${erro}`;
    });
    if (uf === 'tjsp') {
      // Mesmo agente de EsajProvider::AGENTE_EPROC. Só o portal, inclusive na volta do SSO.
      fase = 'interceptação do agente';
      interceptacao = await page.usarAgenteNoHost(host, 'GuzzleHttp/7');
    }
    fase = 'navegação';
    await page.goto(entrada);
    for (let i = 0; i < 45 && !r.ok && !r.motivo && !falhaNavegacao; i++) {
      interceptacao?.throwIfAborted();
      await esperar(2000);
      const url = String(await page.lerUrl().catch(() => ''));
      const e = etapa(uf, url, await page.content().catch(() => ''));
      interceptacao?.throwIfAborted();
      if (falhaNavegacao) break;
      if (e === 'GOVBR' || e === 'LOGIN_UNICO') r.chegouGovbr = true;
      if (e === 'AUTENTICADO') {
        fase = 'importação';
        // TJMS grava um cookie sem nome; o servidor antigo recusa o jar inteiro por ele (21/11/2026).
        const cookies = (await page.cookiesDe([`https://${host}/`])).filter((c) => c?.name);
        interceptacao?.throwIfAborted();
        const imp = await importar(cookies);
        r.ok = imp?.estado === 'SUCESSO';
        r.expiraEm = imp?.sessao?.expiraEm ?? null;
        if (!r.ok) r.motivo = `importação recusada (${semQuery(imp?.codigo) ?? 'FALHA'})`;
      } else if (e === 'LOGIN_UNICO') {
        if (r.relogin) { r.motivo = 'Login Único de novo depois do relogin'; break; }
        if (!relogin) { r.motivo = 'Login Único sem relogin automático ligado'; break; }
        fase = 'relogin';
        const { ok, rodadas, custoEstimadoBrl, onde, motivo } = await relogin(page, `Certidões ${uf.toUpperCase()} (eproc)`, nav);
        r.relogin = { ok, rodadas, custoEstimadoBrl, onde: semQuery(onde), motivo: semQuery(motivo) };
        if (!ok) r.motivo = `relogin: ${r.relogin.motivo}`;
      }
    }
    r.motivo ??= r.ok ? null : `${host}: portal não autenticou a tempo`;
  } catch (erro) {
    r.motivo = `${host}: ${motivoFalha(erro, fase)}`;
  } finally {
    await page?.close().catch(() => undefined);
    await nav?.disconnect().catch(() => undefined);
    if (!r.ok && falhaNavegacao) r.motivo = falhaNavegacao;
    // Uma continuação rejeitada pode também provocar erro de navegação. Preservar a causa.
    if (interceptacao?.aborted) {
      r.ok = false;
      r.motivo = `${host}: ${motivoFalha(interceptacao.reason, 'interceptação')}`;
    }
    r.ms = Date.now() - t0;
  }
  return r;
};

// Só a reabertura da aba é espaçada. A manutenção pode encontrar uma sessão
// recuperada e o religador precisa do mesmo batimento a cada ciclo.
export const criarCiclo = (deps, { agora = Date.now, status = STATUS, registrar = log,
  manter = uf => rota('/tjsp-eproc/sessao/manter', { tribunal: uf }) } = {}) => {
  const falhas = new Map();
  return async () => {
    const tribunais = {};
    for (const uf of TRIBUNAIS) {
      try {
        const m = await manter(uf);
        if (m?.estado === 'SUCESSO' && !m.semSessao) {
          falhas.delete(uf);
          tribunais[uf] = 'VIVA';
          continue;
        }
        if (!precisaRelogar(m)) {
          tribunais[uf] = semQuery(m?.codigo) ?? 'SEM_SESSAO';
          continue;
        }
        tribunais[uf] = 'CAIDA';
        const anterior = falhas.get(uf);
        if (anterior?.proxima > agora()) continue;

        const r = await relogar(uf, deps);
        if (r.ok || r.chegouGovbr) {
          falhas.delete(uf);
        } else {
          const seguidas = (anterior?.seguidas ?? 0) + 1;
          const proxima = seguidas >= 3 ? agora() + PAUSA_APOS_FALHAS_MS : 0;
          falhas.set(uf, { seguidas, proxima });
          if (proxima) r.proximaTentativa = new Date(proxima).toISOString();
        }
        if (r.ok) tribunais[uf] = 'RELOGADA';
        await registrar('relogar', r);
      } catch (erro) {
        tribunais[uf] = 'FALHA';
        await registrar('falha', { tribunal: uf, motivo: motivoFalha(erro, 'manutenção') });
      }
    }
    const resumo = { ts: new Date(agora()).toISOString(), ok: true, relogin: Boolean(deps.relogin), tribunais };
    await writeFile(`${status}.tmp`, JSON.stringify(resumo), { mode: 0o640 })
      .then(() => rename(`${status}.tmp`, status)).catch(() => undefined);
  };
};

const montar = async () => {
  let relogin = null;
  if (process.env.RPA_RELOGIN_AUTOMATICO === '1' && process.env.TWOCAPTCHA_KEY) {
    const { criarReloginComFreio } = await import('./govbr-relogar-certificado.mjs');
    relogin = criarReloginComFreio({ dir: '/estado/govbr-manter', chave2c: process.env.TWOCAPTCHA_KEY, grupo: 'eproc-certidoes' });
  }
  return { conectar: () => conectarPorPerfil({ perfil: PERFIL }), relogin };
};

const direto = import.meta.url === `file://${process.argv[1]}`;
if (direto && process.argv.includes('--uma')) {
  const uf = process.argv[process.argv.indexOf('--uma') + 1];
  const r = await relogar(uf, await montar());
  await log('uma', r);
  console.log(JSON.stringify(r));
  process.exit(r.ok ? 0 : 2);
}
if (direto && process.argv.includes('--vigiar')) {
  const deps = await montar();
  let parar = false;
  process.once('SIGTERM', () => { parar = true; });
  await log('inicio', { relogin: Boolean(deps.relogin) });
  await mkdir(STATUS.replace(/\/[^/]+$/, ''), { recursive: true, mode: 0o750 }).catch(() => undefined);
  const ciclo = criarCiclo(deps);
  while (!parar) {
    await ciclo();
    for (let s = 0; s < INTERVALO_MS / 1000 && !parar; s++) await dormir(1000);
  }
}
