// Relogin ÚNICO para qualquer fonte gov.br (20/11/2026). Antes, cada atendente tinha o seu (PDPJ
// reserva, certidões eproc) e os outros paravam no captcha. Aqui: abre a entrada do alvo do catálogo
// `govbr-encadear.mjs` (`ALVOS`, o mesmo detector de "logado" que o encadear e o keep-alive usam),
// segue o broker/botão gov.br uma vez e, se cair no Login Único, chama o relogin pelo certificado sob o
// freio do livro (`criarReloginComFreio`). Uma tentativa por chamada; o freio decide o resto.
//
//   const r = await garantirSessao(page, { alvo: ALVOS.mte, relogin, nav, rotulo: 'MTE' });
//   // → { ok, relogou, motivo, ms }
//
// A página precisa de `goto`, `lerUrl` e `content` (aba própria do `cdp-browser-ws.mjs`).

const esperar = (ms) => new Promise((r) => setTimeout(r, ms));

/** Login Único do gov.br (onde o relogin pelo certificado atua). */
const ehLoginUnico = (url) => { try { const u = new URL(url); return u.hostname === 'sso.acesso.gov.br' && /^\/login/.test(u.pathname); } catch { return false; } };

/** Tela de entrada do portal: segue o link de broker (Keycloak) ou o botão "gov.br" da página. */
const seguirLoginPadrao = async (page, { url, html, linkBroker }) => {
  const link = linkBroker?.(html, url);
  if (link) return page.goto(link).catch(() => undefined);
  if (typeof page.avaliar !== 'function') return undefined;
  return page.avaliar(`(() => {
    const el = [...document.querySelectorAll('a,button,input[type=submit]')]
      .find((e) => /gov\\.?br/i.test((e.innerText || e.value || e.title || '') + ' ' + (e.getAttribute('href') || '')));
    if (el) { el.click(); return true; } return false;
  })()`).catch(() => undefined);
};

export const garantirSessao = async (page, {
  alvo, relogin = null, nav = null, rotulo = alvo?.rotulo ?? alvo?.familia ?? 'fonte',
  passos = 40, intervaloMs = 2000, dormir = esperar, seguirLogin = null, encadear = null,
  // Estados em que se segue o login (uma vez). O SIGEF (21/11/2026) põe o botão "Entrar" na própria
  // tela de consulta, que o detector lê como OUTRO.
  seguirEm = ['LOGIN', 'BROKER'],
}) => {
  const t0 = Date.now();
  const { classificar, linkBroker } = encadear ?? await import('./govbr-encadear.mjs').catch(() => ({}));
  const estado = (url, html) => {
    if (ehLoginUnico(url)) return 'LOGIN_UNICO';
    if (classificar) return classificar(alvo, { url, html });
    try { const u = new URL(url); if (u.hostname === alvo.host && alvo.autenticado(u.pathname, html)) return 'AUTENTICADO'; } catch {}
    return /\/login\/?$/i.test(url) ? 'LOGIN' : 'OUTRO';
  };
  const r = { ok: false, relogou: false, motivo: null, ms: 0 };
  let seguiu = false;
  try {
    await page.goto(alvo.entrada).catch(() => undefined);
    for (let i = 0; i < passos && !r.ok && !r.motivo; i++) {
      await dormir(intervaloMs);
      const url = String(await page.lerUrl().catch(() => ''));
      const html = String(await page.content().catch(() => ''));
      const e = estado(url, html);
      if (e === 'AUTENTICADO') { r.ok = true; break; }
      if (e === 'ACESSO_RECUSADO' || e === 'BLOQUEADO' || e === 'ERRO_REDE') { r.motivo = `alvo respondeu ${e}`; break; }
      if (e === 'LOGIN_UNICO') {
        if (r.relogou) { r.motivo = 'Login Único de novo depois do relogin'; break; }
        if (!relogin) { r.motivo = 'Login Único e sem relogin automático ligado'; break; }
        // Sem `nav` (CCC, dentro da lease) a própria página traz `alvos` e `sessaoDeIframe`; `null` repassado
        // derrubava o relogin pelo certificado no desafio (06/12/2026).
        const x = await relogin(page, rotulo, nav ?? page);
        r.relogou = true;
        if (!x?.ok) r.motivo = `relogin: ${x?.motivo ?? 'falhou'}`;
        continue;
      }
      if (seguirEm.includes(e) && !seguiu) {
        seguiu = true;
        await (seguirLogin ?? ((p) => seguirLoginPadrao(p, { url, html, linkBroker })))(page, { url, html });
      }
    }
    r.motivo ??= r.ok ? null : 'portal não autenticou a tempo';
  } finally { r.ms = Date.now() - t0; }
  return r;
};

/** Monta o relogin do freio a partir do ambiente do processo (nulo sem autonomia ou sem chave). */
export const reloginDoAmbiente = async (grupo, env = process.env) => {
  if (env.RPA_RELOGIN_AUTOMATICO !== '1' || !env.TWOCAPTCHA_KEY) return null;
  const { criarReloginComFreio } = await import('./govbr-relogar-certificado.mjs');
  return criarReloginComFreio({ dir: '/estado/govbr-manter', chave2c: env.TWOCAPTCHA_KEY, grupo });
};
