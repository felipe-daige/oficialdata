/** CDP por uma conexão browserWS consentida, para Chrome iniciado sem porta de automação.
 * Nenhum cookie sai do navegador. Só fecha abas criadas por esta conexão.
 */
import { readFile, writeFile, rename } from 'node:fs/promises';
import { join } from 'node:path';

/** Clique da máquina em "Permitir", só enquanto ESTA conexão espera o consentimento.
 * Ligado por `RPA_CONSENTIMENTO_AUTOMATICO=1` no processo (decisão do Felipe em 17/11/2026: sessão
 * sem intervenção). Qualquer falha aqui é engolida: sem o clique, a conexão só volta ao que era
 * antes — espera o humano até `consentimentoMs`. */
const consentirPelaTela = async (perfil, pendente, tetoMs) => {
  const { permitirDepuracao, displayDoPerfil } = await import('./x11-toque.mjs');
  const display = await displayDoPerfil(perfil);
  if (display) await permitirDepuracao(display, pendente, { tetoMs });
};

export const conectarPorPerfil = async ({ perfil, tetoMs = 20000, consentimentoMs = 180000, WebSocketImpl = globalThis.WebSocket,
  consentir = process.env.RPA_CONSENTIMENTO_AUTOMATICO === '1' ? consentirPelaTela : null, endpoint = null }) => {
  // `endpoint` ({porta, caminho}): Chrome iniciado com porta fixa (o de SP, 9346) não grava
  // `DevToolsActivePort` no perfil; quem chama lê o caminho do `/json/version` da própria porta.
  const [rawPort, caminho] = endpoint ? [String(endpoint.porta), endpoint.caminho]
    : (await readFile(join(perfil, 'DevToolsActivePort'), 'utf8')).trim().split('\n');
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
  const fecharSocket = () => {
    // Undici pode emitir error sincronamente em close durante o handshake.
    // Desarmar primeiro evita recursão error -> close -> error.
    ws.onerror = () => { falhar(); };
    try { ws.close(); } catch { falhar(); }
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
  let esperandoConsentimento = true;
  if (consentir) Promise.resolve().then(() => consentir(perfil, () => esperandoConsentimento, consentimentoMs)).catch(() => undefined);
  await new Promise((resolve, reject) => {
    const timer = setTimeout(() => {
      fecharSocket();
      // Código próprio: quem mantém sessão precisa dizer "falta um clique" em vez de
      // "falha técnica". Sem isso o :90 ficou 11h fora do ar em 05/11/2026 sem ninguém saber.
      reject(Object.assign(new Error('Tempo de consentimento CDP esgotado.'), { code: 'CDP_CONSENTIMENTO' }));
    }, consentimentoMs);
    ws.onopen = () => { clearTimeout(timer); resolve(); };
    ws.onerror = () => { clearTimeout(timer); falhar(); fecharSocket(); reject(new Error('Conexão CDP indisponível.')); };
  }).finally(() => { esperandoConsentimento = false; });
  const cmd = (method, params = {}, sessionId) => new Promise((resolve, reject) => {
    if (fechada) return reject(new Error('Conexão CDP encerrada.'));
    const numero = ++id;
    const timer = setTimeout(() => { pendentes.delete(numero); reject(Object.assign(new Error(`Teto CDP ${method}`), { code: 'CDP_TIMEOUT', operacao: method })); }, tetoMs);
    pendentes.set(numero, { resolve, reject, timer });
    try { ws.send(JSON.stringify({ id: numero, method, params, ...(sessionId ? { sessionId } : {}) })); }
    catch { clearTimeout(timer); pendentes.delete(numero); reject(new Error('Conexão CDP indisponível.')); }
  });
  try { await cmd('Browser.getVersion'); } catch (e) { fecharSocket(); throw e; }
  const paginas = new Set();
  const anexar = async (alvo, propria) => {
    const { sessionId } = await cmd('Target.attachToTarget', { targetId: alvo.targetId, flatten: true });
    let ultimaUrl = alvo.url ?? 'about:blank';
    let solta = false;
    const page = {
      targetId: alvo.targetId,
      async existe() {
        const { targetInfos } = await cmd('Target.getTargets');
        return targetInfos.some(t => t.targetId === alvo.targetId);
      },
      async avaliar(expression) {
        const r = await cmd('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }, sessionId);
        if (r.exceptionDetails) throw new Error('Expressão CDP falhou.');
        return r.result?.value;
      },
      url() { return ultimaUrl; },
      async lerUrl() { ultimaUrl = String(await page.avaliar('location.href')); return ultimaUrl; },
      async content() { const html = await page.avaliar('document.documentElement?.outerHTML ?? ""'); await page.lerUrl(); return String(html); },
      async goto(url, { timeout = 45000 } = {}) {
        const navegacao = await cmd('Page.navigate', { url }, sessionId);
        if (navegacao.errorText) throw Object.assign(new Error('Falha de navegação CDP'), { code: 'CDP_NAVEGACAO' });
        const limite = Date.now() + Math.min(timeout, 15000);
        do {
          await new Promise(r => setTimeout(r, 500));
          if (await page.avaliar('document.readyState').catch(() => 'loading') !== 'loading') break;
        } while (Date.now() < limite);
        await page.lerUrl();
      },
      async bringToFront() { await cmd('Page.bringToFront', {}, sessionId); },
      /** Cookies das URLs pedidas, lidos pela sessão DESTA aba (só aba própria). Existe para importar
       *  a sessão do portal de certidões eproc no robô HTTP (19/11/2026); quem chama não grava em disco. */
      async cookiesDe(urls) {
        if (!propria) throw Error('ABA_ALHEIA');
        const lista = [].concat(urls).filter((u) => /^https:\/\/[a-z0-9.-]+\//i.test(String(u)));
        if (!lista.length) throw Error('URL_INVALIDA');
        return (await cmd('Network.getCookies', { urls: lista }, sessionId)).cookies ?? [];
      },
      /** Script que roda em todo documento novo DESTA aba, antes dos scripts da página (só aba própria). */
      async aoAbrirDocumento(source) {
        if (!propria) throw Error('ABA_ALHEIA');
        await cmd('Page.enable', {}, sessionId);
        await cmd('Page.addScriptToEvaluateOnNewDocument', { source }, sessionId);
      },
      /** Bloqueio de rede limitado à aba própria, inclusive durante redirecionamentos. */
      async bloquearUrls(urls) {
        if (!propria) throw Error('ABA_ALHEIA');
        await cmd('Network.enable', {}, sessionId);
        await cmd('Network.setBlockedURLs', { urls }, sessionId);
      },
      async clicar(seletor) {
        const ponto = await page.avaliar(`(() => {
          const e = document.querySelector(${JSON.stringify(seletor)});
          if (!e || e.disabled) return null;
          e.scrollIntoView({block:'center',inline:'center'});
          const r = e.getBoundingClientRect();
          if (!r.width || !r.height) return null;
          const x = r.left + r.width / 2, y = r.top + r.height / 2;
          const acima = document.elementFromPoint(x, y);
          return acima && (acima === e || e.contains(acima)) ? {x,y} : null;
        })()`);
        if (!ponto || !Number.isFinite(ponto.x) || !Number.isFinite(ponto.y)) throw Error('ELEMENTO_NAO_INTERAGIVEL');
        await cmd('Input.dispatchMouseEvent', { type: 'mousePressed', button: 'left', clickCount: 1, ...ponto }, sessionId);
        await cmd('Input.dispatchMouseEvent', { type: 'mouseReleased', button: 'left', clickCount: 1, ...ponto }, sessionId);
      },
      /** Clique por COORDENADA, com a pausa humana entre pressionar e soltar.
       *
       * 🔴 Não tem a guarda de `clicar(seletor)` — e não pode ter. O alvo é ladrilho de desafio
       * dentro de um iframe OOPIF: outro documento, outro processo, então `document.querySelector`
       * e `elementFromPoint` desta página não o alcançam. A contenção aqui é outra: a sessão é da
       * aba que NÓS abrimos (`newPage`), logo o evento não tem como cair na aba de um humano.
       * Coordenada vem de `getBoundingClientRect` lido na sessão do próprio iframe. */
      async clicarPonto(x, y) {
        if (!Number.isFinite(x) || !Number.isFinite(y)) throw Error('PONTO_INVALIDO');
        await cmd('Input.dispatchMouseEvent', { type: 'mouseMoved', x, y }, sessionId);
        await new Promise(r => setTimeout(r, 80 + Math.random() * 150));
        await cmd('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button: 'left', clickCount: 1 }, sessionId);
        await new Promise(r => setTimeout(r, 40 + Math.random() * 60));
        await cmd('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y, button: 'left', clickCount: 1 }, sessionId);
      },
      /** PNG em base64 da aba, ou do recorte `clip`. Recortar no próprio Chrome evita trafegar a
       *  tela inteira e evita processar imagem aqui: o recorte é o que vai ao classificador.
       *  `clip` vem em coordenada da JANELA (`getBoundingClientRect`); o Chrome recorta em coordenada
       *  do DOCUMENTO, então a rolagem é somada aqui, como faz o Puppeteer. Sem isso, com a página do
       *  gov.br rolada, o solver recebia a grade deslocada ou um recorte branco (16/12/2026). */
      async foto(clip = null) {
        let recorte = null;
        if (clip) {
          const m = await cmd('Page.getLayoutMetrics', {}, sessionId);
          const v = m?.cssVisualViewport ?? m?.visualViewport ?? {};
          recorte = { ...clip, x: clip.x + (Number(v.pageX) || 0), y: clip.y + (Number(v.pageY) || 0), scale: 1 };
        }
        const r = await cmd('Page.captureScreenshot', {
          format: 'png', ...(recorte ? { clip: recorte } : {}),
        }, sessionId);
        return r?.data ?? '';
      },
      async close({ preservarUltima = false } = {}) {
        if (solta) return;
        if (propria && preservarUltima) {
          const { targetInfos } = await cmd('Target.getTargets');
          if (!targetInfos.some(t => t.type === 'page' && t.targetId !== alvo.targetId)) {
            await page.soltar();
            return;
          }
        }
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
  const browser = {
    isConnected() { return !fechada && ws.readyState === 1; },
    async pages() {
      const { targetInfos } = await cmd('Target.getTargets');
      return Promise.all(targetInfos.filter(t => t.type === 'page').map(t => anexar(t, false)));
    },
    /** `segundoPlano`: a aba nasce ATRÁS da que está na frente e o Chrome não a desenha. No Xvfb sem
     *  placa o desenho é CPU do processo de vídeo: a manutenção de sessão do TJTO, abrindo aba na
     *  frente a cada 2 min, custava 12% de 1 núcleo (22/11/2026). Padrão: na frente, como sempre. */
    async newPage({ segundoPlano = false } = {}) {
      const { targetId } = await cmd('Target.createTarget', { url: 'about:blank', ...(segundoPlano ? { background: true } : {}) });
      try { return await anexar({ targetId, url: 'about:blank' }, true); }
      catch (e) {
        await cmd('Target.closeTarget', { targetId }).catch(() => undefined);
        throw e;
      }
    },
    async ownedPage(arquivo) {
      // Registro privado do atendente: nunca adotar uma aba só por URL/título.
      let targetId = null;
      try { targetId = JSON.parse(await readFile(arquivo, 'utf8')).targetId; }
      catch (e) { if (e.code !== 'ENOENT') throw e; }
      if (typeof targetId === 'string') {
        const { targetInfos } = await cmd('Target.getTargets');
        const alvo = targetInfos.find(t => t.type === 'page' && t.targetId === targetId);
        if (alvo) return anexar(alvo, true);
      }
      const page = await browser.newPage();
      try {
        await writeFile(`${arquivo}.tmp`, JSON.stringify({ targetId: page.targetId }), { mode: 0o600 });
        await rename(`${arquivo}.tmp`, arquivo);
      } catch (e) { await page.close().catch(() => undefined); throw e; }
      return page;
    },
    async resumoAbas() {
      const { targetInfos } = await cmd('Target.getTargets');
      const origens = {};
      for (const alvo of targetInfos.filter(t => t.type === 'page')) {
        let origem = 'interna';
        try { origem = new URL(alvo.url).origin; } catch {}
        origens[origem] = (origens[origem] ?? 0) + 1;
      }
      return { total: Object.values(origens).reduce((a, b) => a + b, 0), origens };
    },
    /** Lista alvos SEM anexar. Substitui `/json/list`, que é 404 em Chrome sem a porta de
     * automação — e é por essa API que `sigef-atendente` achava o iframe do desafio e
     * `tjto-atendente` fechava aba órfã. Listar não é anexar: o incidente de 09/10/2026 foi de
     * `attach` em aba alheia, e nenhuma sessão é aberta aqui. */
    async alvos() {
      const { targetInfos } = await cmd('Target.getTargets');
      return targetInfos.map(t => ({ type: t.type, targetId: t.targetId, url: t.url }));
    },
    /** Sessão CDP num alvo que NÃO é aba: o iframe OOPIF de um desafio (hCaptcha roda em processo
     * próprio, então é alvo separado). Existe porque sem a porta de automação não há
     * `webSocketDebuggerUrl` por alvo — a rota é `attachToTarget` com `flatten`, pela MESMA conexão
     * já consentida, sem gastar um segundo clique humano.
     *
     * 🔴 A guarda é o ponto desta função: recusa qualquer alvo `page`. O incidente de 09/10/2026
     * foi `attach` em ABA humana, e é isso que não pode voltar a acontecer. Um iframe de desafio
     * não é aba de ninguém, e checar o `type` é uma trava estrutural, não uma convenção de uso. */
    async sessaoDeIframe(targetId) {
      const { targetInfos } = await cmd('Target.getTargets');
      const alvo = targetInfos.find(t => t.targetId === targetId);
      if (!alvo) throw Object.assign(Error('ALVO_AUSENTE'), { code: 'ALVO_AUSENTE', targetId });
      if (alvo.type !== 'iframe') {
        throw Object.assign(Error('ALVO_NAO_IFRAME'), { code: 'ALVO_NAO_IFRAME', targetId, type: alvo.type });
      }
      const { sessionId } = await cmd('Target.attachToTarget', { targetId, flatten: true });
      return {
        targetId,
        async avaliar(expression) {
          const r = await cmd('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }, sessionId);
          if (r.exceptionDetails) throw new Error('Expressão CDP falhou.');
          return r.result?.value;
        },
        async soltar() { await cmd('Target.detachFromTarget', { sessionId }).catch(() => undefined); },
      };
    },
    /** Fecha um alvo por id. `Target.closeTarget` é comando de BROWSER, então funciona com o
     * renderer congelado — a propriedade que fazia `/json/close` ser escolhido no lugar do
     * fechamento pelo renderer. Serve para a órfã de um processo morto, que não tem handle.
     * 🔴 Nunca a última página: fechá-la encerraria o Chrome do login humano, e o cookie do
     * gov.br é de sessão — custaria um login presencial. */
    async fecharAlvo(targetId) {
      const { targetInfos } = await cmd('Target.getTargets');
      const alvo = targetInfos.find(t => t.targetId === targetId);
      // Sumiu entre listar e fechar: o objetivo já está cumprido.
      if (!alvo) return true;
      if (alvo.type === 'page' && !targetInfos.some(t => t.type === 'page' && t.targetId !== targetId)) {
        throw Object.assign(Error('ULTIMA_PAGINA'), { code: 'ULTIMA_PAGINA', targetId });
      }
      await cmd('Target.closeTarget', { targetId });
      return true;
    },
    async disconnect() {
      await Promise.all([...paginas].map(p => p.soltar()));
      fecharSocket();
    },
  };
  return browser;
};
