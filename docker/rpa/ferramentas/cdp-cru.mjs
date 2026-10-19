/**
 * Cliente MÍNIMO do DevTools (CDP) para as ferramentas do login humano — sem Puppeteer.
 *
 * 🔴 Por que existe (medido 2026-09-25): `puppeteer.connect` (puppeteer-core 23) TRAVA para sempre
 * no Chrome 153 do `rpa-1`. O handshake completa, mas ele espera a inicialização de alvos que o
 * Chrome novo cria (`tab`, `iframe` fora do processo, `browser_ui` do omnibox) e que a versão dele
 * não sabe fechar. Era essa a causa dos `SEM_CHROME` do keep-alive com o Chrome vivo — e da sonda
 * que parou 7 h em 2026-09-23. O canal cru do mesmo Chrome responde em milissegundos.
 *
 * Expõe só o que `govbr-encadear.mjs`/`govbr-manter.mjs` usam, com a MESMA forma de uso do
 * Puppeteer (`browser.newPage()`, `page.goto()`, `page.url()`, `page.content()`, `page.close()`),
 * para as ferramentas trocarem de transporte sem mudar de lógica. Cada comando tem teto de tempo:
 * nada aqui pode pendurar o laço do keep-alive.
 */
const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

const comTeto = (promessa, ms, rotulo) => Promise.race([
  promessa,
  new Promise((_, rej) => { setTimeout(() => rej(new Error(`teto ${rotulo}`)), ms).unref?.(); }),
]);

/** Sessão CDP de UM alvo (aba), pelo websocket dele. */
const abrirSessao = async (wsUrl, tetoMs) => {
  const ws = new WebSocket(wsUrl);
  let id = 0;
  const pendentes = new Map();
  ws.onmessage = (m) => {
    const d = JSON.parse(m.data);
    if (pendentes.has(d.id)) {
      const { res, rej } = pendentes.get(d.id);
      pendentes.delete(d.id);
      d.error ? rej(new Error(d.error.message)) : res(d.result);
    }
  };
  await comTeto(new Promise((res, rej) => { ws.onopen = res; ws.onerror = () => rej(new Error('websocket')); }), tetoMs, 'abrir aba');
  const cmd = (method, params = {}) => comTeto(new Promise((res, rej) => {
    const i = ++id;
    pendentes.set(i, { res, rej });
    ws.send(JSON.stringify({ id: i, method, params }));
  }), tetoMs, method);
  return { ws, cmd };
};

class PaginaCrua {
  constructor(base, alvo, sessao) {
    this.base = base;
    this.alvo = alvo;
    this.sessao = sessao;
    this.ultimaUrl = alvo.url;
  }

  async avaliar(expressao) {
    const r = await this.sessao.cmd('Runtime.evaluate', { expression: expressao, returnByValue: true });
    return r?.result?.value;
  }

  /** Síncrono como o do Puppeteer: devolve a última URL lida (atualizada a cada `content()`/`goto()`). */
  url() {
    return this.ultimaUrl;
  }

  async lerUrl() {
    this.ultimaUrl = String(await this.avaliar('location.href').catch(() => this.ultimaUrl));
    return this.ultimaUrl;
  }

  async content() {
    const html = String(await this.avaliar('document.documentElement ? document.documentElement.outerHTML : ""') ?? '');
    await this.lerUrl();
    return html;
  }

  async goto(url, { timeout = 45000 } = {}) {
    await this.sessao.cmd('Page.navigate', { url });
    // Espera o documento novo assentar (sem evento: o laço de quem chama relê a página de 2 em 2 s).
    const limite = Date.now() + Math.min(timeout, 15000);
    while (Date.now() < limite) {
      await dormir(500);
      const estado = await this.avaliar('document.readyState').catch(() => 'loading');
      if (estado !== 'loading') break;
    }
    await this.lerUrl();
  }

  async bringToFront() {
    await this.sessao.cmd('Page.bringToFront').catch(() => undefined);
  }

  /** Fecha a ABA (nunca o navegador). Só para abas que nós abrimos. */
  async close() {
    try { this.sessao.ws.close(); } catch { /* já fechado */ }
    await fetch(`${this.base}/json/close/${this.alvo.id}`, { signal: AbortSignal.timeout(10000) }).catch(() => undefined);
  }

  /** Solta a aba sem fechá-la (a aba do humano). */
  soltar() {
    try { this.sessao.ws.close(); } catch { /* já fechado */ }
  }
}

/** "Navegador" com a forma mínima do Puppeteer, sobre o HTTP + websocket do DevTools. */
export const conectar = async ({ porta, tetoMs = 20000, browserWsPerfil = null }) => {
  if (browserWsPerfil) {
    const { conectarPorPerfil } = await import('./cdp-browser-ws.mjs');
    return conectarPorPerfil({ perfil: browserWsPerfil, tetoMs });
  }
  const base = `http://127.0.0.1:${porta}`;
  const json = async (caminho, metodo = 'GET') => (await fetch(`${base}${caminho}`, { method: metodo, signal: AbortSignal.timeout(tetoMs) })).json();
  await json('/json/version'); // prova de vida: erra rápido se o Chrome não está lá
  const abertas = [];

  return {
    async pages() {
      const alvos = (await json('/json/list')).filter((t) => t.type === 'page');
      const paginas = [];
      for (const alvo of alvos) {
        const p = new PaginaCrua(base, alvo, await abrirSessao(alvo.webSocketDebuggerUrl, tetoMs));
        abertas.push(p);
        paginas.push(p);
      }
      return paginas;
    },
    async newPage() {
      const alvo = await json('/json/new?about:blank', 'PUT');
      const p = new PaginaCrua(base, alvo, await abrirSessao(alvo.webSocketDebuggerUrl, tetoMs));
      abertas.push(p);
      return p;
    },
    /** Solta todas as sessões; NUNCA fecha o Chrome nem as abas que não abrimos. */
    async disconnect() {
      for (const p of abertas) p.soltar();
    },
  };
};
