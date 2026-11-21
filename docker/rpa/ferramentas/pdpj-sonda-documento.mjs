// Sonda de diagnóstico (R$ 0): captura o Bearer que o próprio portal PDPJ usa e mede as rotas.
// Sem PII no log: só contagens, status e nomes de campos.
import { conectarPorPerfil } from './cdp-browser-ws.mjs';
const PERFIL = '/estado/chromes/govbr-recuperacao/perfil';
const NUMEROS = (process.argv[2] || '50386784520268080048').split(',');
const DOC = process.argv[3] || '63112970000107';
const log = (...a) => console.log(new Date().toISOString(), ...a);
const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const nav = await conectarPorPerfil({ perfil: PERFIL });
try {
  const aba = (await nav.pages()).find((p) => p.url().includes('portaldeservicos.pdpj.jus.br'));
  if (!aba) { log('sem aba PDPJ'); process.exit(2); }
  await aba.avaliar(`(() => { if (window.__sonda) return 1; window.__sonda = { tok: null, urls: [] };
    const o = XMLHttpRequest.prototype.setRequestHeader;
    XMLHttpRequest.prototype.setRequestHeader = function (k, v) { if (/^authorization$/i.test(k) && /^Bearer /.test(v)) window.__sonda.tok = v.slice(7); return o.apply(this, arguments); };
    const oo = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function (m, u) { window.__sonda.urls.push(String(u).split('?')[0].slice(0, 120)); return oo.apply(this, arguments); };
    const f = window.fetch;
    window.fetch = function (i, init) { try { const h = new Headers((init && init.headers) || (i && i.headers) || {}); const a = h.get('authorization'); if (a && /^Bearer /.test(a)) window.__sonda.tok = a.slice(7); window.__sonda.urls.push(String(i && i.url || i).split('?')[0].slice(0, 120)); } catch (e) {} return f.apply(this, arguments); };
    return 0; })()`);
  const dom = JSON.parse(String(await aba.avaliar(`JSON.stringify({ url: location.pathname, links: [...document.querySelectorAll('a,button,[routerlink]')].map(e => (e.getAttribute('href') || e.getAttribute('routerlink') || '') + '|' + (e.textContent || '').trim().slice(0, 30)).filter(s => s.length > 1).slice(0, 40), recursos: [...new Set(performance.getEntriesByType('resource').map(r => r.name.split('?')[0]).filter(n => /api|gateway|sso/.test(n)))].slice(-25) })`)));
  log('dom:', JSON.stringify(dom));
  // 1) provoca a busca do próprio portal: digita o número no campo e clica em Buscar
  const ui = await aba.avaliar(`(() => { const i = [...document.querySelectorAll('input')].find(e => e.offsetParent !== null && !/checkbox|radio|hidden/.test(e.type)); if (!i) return 'sem input';
    const set = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set; set.call(i, '${NUMEROS[0]}'); i.dispatchEvent(new Event('input', { bubbles: true })); i.dispatchEvent(new Event('change', { bubbles: true }));
    const b = [...document.querySelectorAll('button,a')].find(e => /buscar/i.test(e.textContent || '') && !/limpar/i.test(e.textContent || '')); if (b) b.click(); return 'input=' + (i.getAttribute('placeholder') || i.name || i.id || '?').slice(0, 40) + ' botao=' + !!b; })()`);
  log('ui:', ui);
  for (let i = 0; i < 16; i++) { await dormir(500); if (await aba.avaliar('!!window.__sonda.tok')) break; }
  log('estado:', String(await aba.avaliar(`JSON.stringify({ tok: !!window.__sonda.tok, path: location.pathname, urls: [...new Set(window.__sonda.urls)].slice(-15) })`)));
  // 2) sem token: fluxo silencioso do Keycloak (PKCE) no cookie de SSO que já existe
  if (!(await aba.avaliar('!!window.__sonda.tok'))) {
    const pk = await aba.avaliar(`(async () => { try {
      let cid = null; for (const sc of [...document.scripts].map(x => x.src).filter(Boolean)) { try { const t = await (await fetch(sc)).text(); const m = t.match(/clientId["']?\\s*[:=]\\s*["']([\\w.-]+)["']/); if (m) { cid = m[1]; break; } } catch (e) {} }
      if (!cid) return JSON.stringify({ erro: 'sem clientId' });
      const b64 = (u) => btoa(String.fromCharCode(...new Uint8Array(u))).replace(/\\+/g, '-').replace(/\\//g, '_').replace(/=+$/, '');
      const ver = b64(crypto.getRandomValues(new Uint8Array(48))); const ch = b64(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(ver)));
      const red = location.origin + '/'; const base = 'https://sso.cloud.pje.jus.br/auth/realms/pje/protocol/openid-connect';
      const f = document.createElement('iframe'); f.style.display = 'none';
      f.src = base + '/auth?client_id=' + encodeURIComponent(cid) + '&redirect_uri=' + encodeURIComponent(red) + '&response_type=code&response_mode=fragment&prompt=none&scope=openid&state=s&nonce=n&code_challenge_method=S256&code_challenge=' + ch;
      document.body.appendChild(f);
      let code = null, visto = null; const t0 = Date.now();
      while (Date.now() - t0 < 15000 && !code) { try { const h = f.contentWindow.location.hash; if (h && h.length > 1) { visto = h.replace(/=[^&]+/g, '=…').slice(0, 80); const m = h.match(/code=([^&]+)/); if (m) code = m[1]; else break; } } catch (e) {} await new Promise(r => setTimeout(r, 15)); }
      f.remove(); if (!code) return JSON.stringify({ erro: 'sem code', cid, visto });
      const r = await fetch(base + '/token', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'grant_type=authorization_code&client_id=' + encodeURIComponent(cid) + '&redirect_uri=' + encodeURIComponent(red) + '&code=' + code + '&code_verifier=' + ver });
      const j = await r.json().catch(() => ({})); if (j.access_token) window.__sonda.tok = j.access_token;
      return JSON.stringify({ cid, token: r.status, ok: !!j.access_token, erro: j.error || null }); } catch (e) { return JSON.stringify({ erro: String(e).slice(0, 120) }); } })()`);
    log('pkce:', String(pk));
  }
  const r = await aba.avaliar(`(async () => { const t = window.__sonda.tok; if (!t) return JSON.stringify({ semToken: true });
    const H = { Accept: 'application/json', Authorization: 'Bearer ' + t };
    const ch = async (u) => { try { const r = await fetch(u, { headers: H }); const tx = await r.text(); let j = null; try { j = JSON.parse(tx); } catch (e) {} const lista = Array.isArray(j) ? j : (j && (j.content || j.processos || j.data)) || null; const p = Array.isArray(lista) ? lista[0] : null; return { st: r.status, total: j && (j.total ?? j.totalElements ?? (Array.isArray(lista) ? lista.length : null)), n: Array.isArray(lista) ? lista.length : null, chaves: j && !Array.isArray(j) ? Object.keys(j).slice(0, 12) : null, trib: p ? (p.siglaTribunal ?? p.tribunal?.sigla ?? null) : null, partes: p && Array.isArray(p.partes) ? p.partes.length : (p && p.tramitacoes ? 'tramitacoes' : null), chavesP: p ? Object.keys(p).slice(0, 14) : null, am: j ? null : tx.slice(0, 100) }; } catch (e) { return { erro: String(e).slice(0, 100) }; } };
    const out = { numeros: {}, doc: {} };
    for (const n of ${JSON.stringify(NUMEROS)}) out.numeros[n.slice(13, 20)] = await ch('/api/v2/processos?numeroProcesso=' + n);
    const cru = async (u) => { const r = await fetch(u, { headers: H }); const j = await r.json().catch(() => null); const c = (j && j.content) || []; const tr = {}; for (const p of c) tr[p.siglaTribunal] = (tr[p.siglaTribunal] || 0) + 1; return { st: r.status, total: j && j.total, n: c.length, tribunais: tr, msg: j && j.message ? String(j.message).slice(0, 140) : null, ext: j && j.externalUrlService ? String(j.externalUrlService).split('?')[0].slice(0, 120) : null, searchAfter: !!(j && j.searchAfter) }; };
    const INSS = '29979036000140';
    // tribunal leva o JTR sem ponto (lido do bundle do portal em 16/11/2026: l.tribunal = tribunal.jtr).
    out.doc.inss = await cru('/api/v2/processos?cpfCnpjParte=' + INSS);
    for (const [sg, jtr] of [['TJES', '808'], ['TJPI', '818'], ['TJRS', '821'], ['TJTO', '827'], ['TRF2', '402']]) out.doc['inss_' + sg] = await cru('/api/v2/processos?cpfCnpjParte=' + INSS + '&tribunal=' + jtr);
    out.doc.nosso_TJES = await cru('/api/v2/processos?cpfCnpjParte=${DOC}&tribunal=808');
    return JSON.stringify(out); })()`);
  log('medicao:', String(r));
} finally { setTimeout(() => process.exit(0), 500); await nav.close?.(); }
