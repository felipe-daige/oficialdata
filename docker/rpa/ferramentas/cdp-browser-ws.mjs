/** CDP por uma conexão browserWS consentida, para Chrome iniciado sem porta de automação.
 * Nenhum cookie sai do navegador. Só fecha abas criadas por esta conexão.
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

export const conectarPorPerfil = async ({ perfil, tetoMs = 20000, consentimentoMs = 180000, WebSocketImpl = globalThis.WebSocket }) => {
  const [rawPort, caminho] = (await readFile(join(perfil, 'DevToolsActivePort'), 'utf8')).trim().split('\n');
  const porta = Number(rawPort);
  if (!Number.isInteger(porta) || porta < 1024 || porta > 65535 || !/^\/devtools\/browser\/[A-Za-z0-9-]+$/.test(caminho ?? '')) {
    throw new Error('Endpoint CDP inválido no perfil.');
  }
  const ws = new WebSocketImpl(`ws://127.0.0.1:${porta}${caminho}`);
  let id = 0;
  let fechada = false;
  const pendentes = new Map();
  const falhar = () => {
    fechada = true;
    for (const p of pendentes.values()) { clearTimeout(p.timer); p.reject(new Error('Conexão CDP encerrada.')); }
    pendentes.clear();
  };
  ws.onclose = falhar;
  ws.onmessage = (evento) => {
    let m;
    try { m = JSON.parse(evento.data); } catch { return; }
    const p = pendentes.get(m.id);
    if (!p) return;
    pendentes.delete(m.id); clearTimeout(p.timer);
    m.error ? p.reject(new Error(m.error.message)) : p.resolve(m.result);
  };
  await new Promise((resolve, reject) => {
    const timer = setTimeout(() => { ws.close(); reject(new Error('Tempo de consentimento CDP esgotado.')); }, consentimentoMs);
    ws.onopen = () => { clearTimeout(timer); resolve(); };
    ws.onerror = () => { clearTimeout(timer); falhar(); reject(new Error('Conexão CDP indisponível.')); };
  });
  const cmd = (method, params = {}, sessionId) => new Promise((resolve, reject) => {
    if (fechada) return reject(new Error('Conexão CDP encerrada.'));
    const numero = ++id;
    const timer = setTimeout(() => { pendentes.delete(numero); reject(new Error(`Teto CDP ${method}`)); }, tetoMs);
    pendentes.set(numero, { resolve, reject, timer });
    try { ws.send(JSON.stringify({ id: numero, method, params, ...(sessionId ? { sessionId } : {}) })); }
    catch { clearTimeout(timer); pendentes.delete(numero); reject(new Error('Conexão CDP indisponível.')); }
  });
  try { await cmd('Browser.getVersion'); } catch (e) { ws.close(); throw e; }
  const paginas = new Set();
  const anexar = async (alvo, propria) => {
    const { sessionId } = await cmd('Target.attachToTarget', { targetId: alvo.targetId, flatten: true });
    let ultimaUrl = alvo.url ?? 'about:blank';
    let solta = false;
    const page = {
      async avaliar(expression) {
        const r = await cmd('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }, sessionId);
        if (r.exceptionDetails) throw new Error('Expressão CDP falhou.');
        return r.result?.value;
      },
      url() { return ultimaUrl; },
      async lerUrl() { ultimaUrl = String(await page.avaliar('location.href')); return ultimaUrl; },
      async content() { const html = await page.avaliar('document.documentElement?.outerHTML ?? ""'); await page.lerUrl(); return String(html); },
      async goto(url, { timeout = 45000 } = {}) {
        await cmd('Page.navigate', { url }, sessionId);
        const limite = Date.now() + Math.min(timeout, 15000);
        do {
          await new Promise(r => setTimeout(r, 500));
          if (await page.avaliar('document.readyState').catch(() => 'loading') !== 'loading') break;
        } while (Date.now() < limite);
        await page.lerUrl();
      },
      async bringToFront() { await cmd('Page.bringToFront', {}, sessionId); },
      async close() {
        if (solta) return;
        solta = true;
        if (propria) await cmd('Target.closeTarget', { targetId: alvo.targetId });
        else await cmd('Target.detachFromTarget', { sessionId });
        paginas.delete(page);
      },
      async soltar() {
        if (!solta) { solta = true; await cmd('Target.detachFromTarget', { sessionId }).catch(() => undefined); }
        paginas.delete(page);
      },
    };
    paginas.add(page);
    return page;
  };
  return {
    async pages() {
      const { targetInfos } = await cmd('Target.getTargets');
      return Promise.all(targetInfos.filter(t => t.type === 'page').map(t => anexar(t, false)));
    },
    async newPage() {
      const { targetId } = await cmd('Target.createTarget', { url: 'about:blank' });
      return anexar({ targetId, url: 'about:blank' }, true);
    },
    async disconnect() {
      await Promise.all([...paginas].map(p => p.soltar()));
      ws.close();
    },
  };
};
