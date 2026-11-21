// Sonda R$ 0: acha no JS já carregado pelo portal PDPJ os nomes de filtro da busca de processos.
import { conectarPorPerfil } from './cdp-browser-ws.mjs';
const log = (...a) => console.log(new Date().toISOString(), ...a);
const nav = await conectarPorPerfil({ perfil: '/estado/chromes/govbr-recuperacao/perfil' });
try {
  const aba = (await nav.pages()).find((p) => p.url().includes('portaldeservicos.pdpj.jus.br'));
  const r = await aba.avaliar(`(async () => {
    window.__sonda = window.__sonda || { tok: null, urls: [] }; window.__sonda.q = window.__sonda.q || [];
    if (!window.__sonda.v2) { window.__sonda.v2 = 1; const oo = XMLHttpRequest.prototype.open; XMLHttpRequest.prototype.open = function (m, u) { try { const q = String(u).split('?')[1]; if (q && /processos/.test(String(u))) window.__sonda.q.push(q.replace(/=[^&]*/g, '=…')); } catch (e) {} return oo.apply(this, arguments); }; const f = window.fetch; window.fetch = function (i) { try { const u = String(i && i.url || i); const q = u.split('?')[1]; if (q && /processos/.test(u)) window.__sonda.q.push(q.replace(/=[^&]*/g, '=…')); } catch (e) {} return f.apply(this, arguments); }; }
    const js = [...new Set([...document.scripts].map(x => x.src).filter(Boolean).concat(performance.getEntriesByType('resource').map(e => e.name).filter(n => /\\.js(\\?|$)/.test(n))))];
    const out = { nJs: js.length, achados: [], capturado: [...new Set(window.__sonda.q)].slice(-10) };
    for (const sc of js) { try { const t = await (await fetch(sc)).text(); for (const termo of ['cpfCnpjParte', 'api/v2/processos', 'searchAfter']) { let k = -1, n = 0; while ((k = t.indexOf(termo, k + 1)) >= 0 && n++ < 3) out.achados.push({ arq: sc.split('/').pop().slice(0, 30), termo, tre: t.slice(Math.max(0, k - 500), k + 700) }); } } catch (e) {} }
    return JSON.stringify(out); })()`);
  log('bundle:', String(r));
} finally { setTimeout(() => process.exit(0), 500); await nav.close?.(); }
