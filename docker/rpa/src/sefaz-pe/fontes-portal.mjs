/** GETs somente de JavaScript já referenciado pelo portal; nunca chama serviço de certidão. */
export async function fontesPortal(raiz = window) {
  const host = 'atendimento.sefaz.pe.gov.br';
  const urls = new Set();
  const handlers = [];
  const limpar = s => s.replace(/https?:\/\/[^\s<>"'`]+/g, v => {
    try { const u = new URL(v); return u.origin + u.pathname; } catch { return '[URL]'; }
  }).replace(/eyJ[\w-]+\.[\w-]+\.[\w-]+/g, '[TOKEN]')
    .replace(/\b\d{11,14}\b/g, '[DOCUMENTO]')
    .replace(/[\w.+-]+@[\w.-]+\.[a-z]{2,}/gi, '[EMAIL]');
  function achar(w, nivel = 0) {
    if (nivel > 5) return;
    try {
      if (w.location.hostname !== host) return;
      for (const e of w.document.querySelectorAll('script[src]')) {
        const u = new URL(e.src);
        if (u.hostname === host && u.protocol === 'https:' &&
          /(?:FormController|Repository)\.js$/.test(u.pathname)) {
          u.search = ''; u.hash = ''; urls.add(u.href);
        }
      }
      // Ler definição de quatro funções públicas do formulário; nunca invocá-las ou ler modelos.
      const e = w.document.querySelector?.('[ng-click^="formatarCpnjCpfIe"]');
      const scope = e && w.angular?.element(e)?.scope?.();
      for (const nome of ['formatarCpnjCpfIe', 'filtrar', 'onRadioButtonChange', 'aplicarMascaraDocumento']) {
        if (typeof scope?.[nome] === 'function') handlers.push({ nome,
          codigo: limpar(Function.prototype.toString.call(scope[nome])).slice(0, 12000) });
      }
      for (const e of w.document.querySelectorAll('iframe,frame')) achar(e.contentWindow, nivel + 1);
    } catch { /* Sem contornar isolamento. */ }
  }
  achar(raiz);
  const saida = [];
  const candidatos = [...urls].sort((a, b) => Number(b.endsWith('FormController.js')) - Number(a.endsWith('FormController.js'))).slice(0, 6);
  for (const url of candidatos) {
    try {
      const r = await raiz.fetch(url, { method: 'GET', credentials: 'same-origin',
        cache: 'force-cache', redirect: 'error', signal: raiz.AbortSignal.timeout(8000) });
      if (!r.ok) { saida.push({ url, status: r.status }); continue; }
      if (!/(?:java|ecma)script/i.test(r.headers.get('content-type') ?? '')) {
        saida.push({ url, status: r.status, tipoInesperado: true }); continue;
      }
      const codigo = await r.text();
      if (codigo.length > 300000) { saida.push({ url, status: r.status, limite: true }); continue; }
      const trechos = [...codigo.matchAll(/certid|negativ|pesquis|\.post\(|\.get\(|\/rest\//gi)]
        .slice(0, 16).map(m => limpar(codigo.slice(Math.max(0, m.index - 120), m.index + 500)));
      saida.push({ url, status: r.status, tamanho: codigo.length, trechos });
    } catch { saida.push({ url, erro: 'LEITURA_ESTATICA_INDISPONIVEL' }); }
  }
  return { somenteJavaScriptReferenciado: true, handlers, fontes: saida };
}

export const expressaoFontesPortal = `(${fontesPortal.toString()})()`;
