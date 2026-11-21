// Relogin do SIGEF (INCRA) SOB DEMANDA no Chrome do eproc/SIGEF (:92) — 21/11/2026.
//
// O atendente (`docker/rpa/src/sigef/navegador.mjs`) clica "Entrar" a cada pedido e depende da
// sessão gov.br do navegador, que no SIGEF dura 1 h (medido em 21/11: uma hora depois do login humano
// o "Entrar" já caía no Login Único). Vigia periódico relogaria ~24×/dia (acima do teto de R$ 15/mês),
// então quem chama isto é o atendente, só quando um pedido volta SESSAO_EXPIRADA (~10 pedidos/mês).
//
// Mesmo critério do navegador: numa aba PRÓPRIA, home do SIGEF → botão "Entrar" → voltou ao SIGEF =
// sessão viva; caiu no Login Único = relogin pelo certificado sob o freio do livro (grupo `sigef`) e
// conferência de que voltou. Nenhum cookie vai para disco, log ou stdout.
//
//   node sigef-relogar.mjs --uma        # sai 0 com sessão viva (relogada ou não), 2 sem
import { appendFile } from 'node:fs/promises';

const ORIGEM = 'https://sigef.incra.gov.br';
const PERFIL = process.env.SIGEF_PERFIL || '/estado/chromes/eproc-processos/perfil';
const LOG = process.env.SIGEF_RELOGIN_LOG || '/tmp/sigef-relogar.log';
const esperar = (ms) => new Promise((r) => setTimeout(r, ms));

/** Onde a aba está: no SIGEF, no Login Único do gov.br, ou em outro lugar do caminho. */
export const onde = (url) => {
  try {
    const u = new URL(url);
    if (u.origin === ORIGEM) return 'SIGEF';
    if (u.hostname === 'sso.acesso.gov.br' && /^\/login/.test(u.pathname)) return 'LOGIN_UNICO';
  } catch { /* url ilegível */ }
  return 'CAMINHO';
};

/** Espera a aba sair do caminho (SSO redirecionando) e diz onde parou. */
const aguardar = async (page, { passos, dormir, sair }) => {
  for (let i = 0; i < passos; i++) {
    await dormir(1000);
    const e = onde(String(await page.lerUrl().catch(() => '')));
    if (sair(e)) return e;
  }
  return 'CAMINHO';
};

export const conferir = async ({ conectar, relogin, dormir = esperar, passos = 30 }) => {
  const t0 = Date.now();
  const r = { ok: false, relogou: false, motivo: null };
  const nav = await conectar();
  const page = await nav.newPage();
  try {
    await page.goto(`${ORIGEM}/`).catch(() => undefined);
    await dormir(3000);
    const clicou = await page.avaliar(`(() => { const b = document.querySelector('button[data-trigger="login"]'); if (b) { b.click(); return true; } return false; })()`).catch(() => false);
    if (!clicou) { r.motivo = 'botão Entrar do SIGEF ausente'; return r; }
    await dormir(2000);
    // Logo depois do clique a aba ainda está no SIGEF: só conta SIGEF depois de passar pelo SSO, ou
    // depois de alguns segundos sem sair dele (sessão viva volta rápido).
    let e = await aguardar(page, { passos, dormir, sair: (x) => x === 'LOGIN_UNICO' });
    if (e !== 'LOGIN_UNICO') e = onde(String(await page.lerUrl().catch(() => '')));
    if (e === 'SIGEF') { r.ok = true; return r; }
    if (e !== 'LOGIN_UNICO') { r.motivo = 'o login do SIGEF não chegou ao Login Único nem voltou'; return r; }
    if (!relogin) { r.motivo = 'Login Único e sem relogin automático ligado'; return r; }
    const x = await relogin(page, 'SIGEF (INCRA)', nav);
    r.relogou = true;
    if (!x?.ok) { r.motivo = `relogin: ${x?.motivo ?? 'falhou'}`; return r; }
    r.ok = (await aguardar(page, { passos, dormir, sair: (y) => y === 'SIGEF' })) === 'SIGEF';
    if (!r.ok) r.motivo = 'relogin aceito, mas o SIGEF não voltou';
    return r;
  } finally {
    r.ms = Date.now() - t0;
    await page.close().catch(() => undefined);
    await nav.disconnect().catch(() => undefined);
  }
};

const direto = import.meta.url === `file://${process.argv[1]}`;
if (direto && process.argv.includes('--uma')) {
  const { conectarPorPerfil } = await import('./cdp-browser-ws.mjs');
  const { reloginDoAmbiente } = await import('./govbr-garantir-sessao.mjs');
  const r = await conferir({ conectar: () => conectarPorPerfil({ perfil: PERFIL }), relogin: await reloginDoAmbiente('sigef') });
  await appendFile(LOG, `${JSON.stringify({ ts: new Date().toISOString(), tipo: 'uma', ...r })}\n`).catch(() => undefined);
  console.log(JSON.stringify(r));
  process.exit(r.ok ? 0 : 2);
}
