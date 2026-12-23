/** CDP por uma conexão browserWS consentida, para Chrome iniciado sem porta de automação.
 * Nenhum cookie sai do navegador. Só fecha abas criadas por esta conexão.
 */
import { readFile, writeFile, rename } from 'node:fs/promises';
import { join } from 'node:path';

export const codigoChrome = texto => String(texto ?? '').match(/\bnet::ERR_[A-Z0-9_]+\b/)?.[0];

// Um 302 pode passar por vários hosts entre duas leituras de location.href.
// Acompanha só o documento da aba, sem guardar URL, cabeçalhos ou dados de iframe.
const observarDocumento = (targetId, registrar) => {
  let principal;
  return ({ method, params: p }) => {
    if (p?.type !== 'Document') return;
    if (method === 'Network.requestWillBeSent' && p.frameId === targetId) {
      if (p.redirectResponse && principal?.id === p.requestId) registrar(principal.host);
      principal = { id: p.requestId, host: URL.canParse(p.request.url) ? new URL(p.request.url).hostname : '' };
    } else if (principal && principal.id === p.requestId) {
      if (method === 'Network.responseReceived') registrar(principal.host);
      if (method === 'Network.loadingFailed' && !p.canceled) {
        const erro = codigoChrome(p.errorText);
        if (erro) registrar(principal.host, erro);
      }
    }
  };
};

// O Fetch pertence à sessão CDP de uma aba. A troca vale para um pedido, por isso a
// volta de outro site para o host também passa pelo mesmo filtro.
const agentePorHost = (host, agente, enviar) => {
  const controle = new AbortController();
  const pendentes = new Set();
  const falhar = operacao => controle.abort(Object.assign(
    Error(`Falha de interceptação CDP (${operacao})`), { code: 'CDP_INTERCEPCAO' },
  ));
  const continuar = async ({ requestId, request }) => {
    try {
      const params = { requestId };
      if (!controle.signal.aborted && new URL(request.url).origin === `https://${host}`) {
        params.headers = Object.entries(request.headers)
          .filter(([nome]) => nome.toLowerCase() !== 'user-agent')
          .map(([name, value]) => ({ name, value }));
        params.headers.push({ name: 'User-Agent', value: agente });
      }
      await enviar('Fetch.continueRequest', params);
    } catch {
      falhar('Fetch.continueRequest');
      // Mesmo se a alteração foi recusada, o Chrome ainda pode estar esperando a liberação.
      await enviar('Fetch.continueRequest', { requestId }).catch(() =>
        enviar('Fetch.failRequest', { requestId, errorReason: 'Aborted' }).catch(() => undefined));
    }
  };
  return {
    async ativar() {
      try {
        await enviar('Fetch.enable', { patterns: [{ urlPattern: `https://${host}/*`, requestStage: 'Request' }] });
      } catch {
        falhar('Fetch.enable');
        throw controle.signal.reason;
      }
      return controle.signal;
    },
    interromper() { falhar('conexão CDP encerrada'); },
    pausar(params) {
      const tarefa = continuar(params).finally(() => pendentes.delete(tarefa));
      pendentes.add(tarefa);
    },
    async encerrar() {
      await Promise.all(pendentes);
      await enviar('Fetch.disable').catch(() => falhar('Fetch.disable'));
      // Ainda tratamos pedidos que chegaram enquanto o Chrome desativava o Fetch.
      await Promise.all(pendentes);
    },
  };
};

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
  const interceptacoes = new Map();
  const navegacoes = new Map();
  const respostasDaAba = new Map();
  const falhar = () => {
    fechada = true;
    for (const interceptacao of interceptacoes.values()) interceptacao.interromper();
    interceptacoes.clear();
    navegacoes.clear();
    respostasDaAba.clear();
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
    if (m.method) {
      if (m.method === 'Fetch.requestPaused') interceptacoes.get(m.sessionId)?.pausar(m.params);
      else { navegacoes.get(m.sessionId)?.(m); respostasDaAba.get(m.sessionId)?.(m); }
      return;
    }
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
    let mouse = null;
    const encerrarObservacao = async () => {
      navegacoes.delete(sessionId);
      respostasDaAba.delete(sessionId);
      const interceptacao = interceptacoes.get(sessionId);
      if (!interceptacao) return;
      await interceptacao.encerrar();
      interceptacoes.delete(sessionId);
    };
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
        if (navegacao.errorText) {
          // O texto livre do Chrome pode trazer a URL com os parâmetros de autenticação.
          const erroChrome = codigoChrome(navegacao.errorText);
          throw Object.assign(new Error('Falha de navegação CDP'), { code: 'CDP_NAVEGACAO', erroChrome });
        }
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
      /** Observação passiva das respostas e falhas da navegação principal. */
      async observarNavegacao(registrar) {
        if (!propria) throw Error('ABA_ALHEIA');
        if (solta) throw Error('SESSAO_INDISPONIVEL');
        navegacoes.set(sessionId, observarDocumento(alvo.targetId, registrar));
        await cmd('Network.enable', {}, sessionId);
      },
      /**
       * Respostas XHR/fetch DESTA aba cujo endereço casa `padrao`, lidas pelo lado do Chrome (domínio
       * Network): a página não ganha função reescrita nem variável global. Substitui o espião injetado da
       * CND Federal (23/12/2026), que deixava `fetch` e `XMLHttpRequest` visivelmente não nativos para o
       * hCaptcha. Chamar de novo só troca o padrão. `respostas()` devolve `{u, s, t}` na ordem de chegada.
       */
      async observarRespostas(padrao) {
        if (!propria) throw Error('ABA_ALHEIA');
        if (solta) throw Error('SESSAO_INDISPONIVEL');
        if (!(padrao instanceof RegExp)) throw Error('PADRAO_INVALIDO');
        if (respostasDaAba.has(sessionId)) { respostasDaAba.get(sessionId).padrao = padrao; return; }
        const emCurso = new Map();
        const tratar = (m) => {
          const p = m.params ?? {};
          if (m.method === 'Network.responseReceived') {
            if (['XHR', 'Fetch'].includes(p.type) && tratar.padrao.test(String(p.response?.url ?? ''))) {
              emCurso.set(p.requestId, { u: String(p.response.url), s: Number(p.response.status) || 0 });
            }
          } else if (m.method === 'Network.loadingFinished' && emCurso.has(p.requestId)) {
            const r = emCurso.get(p.requestId);
            emCurso.delete(p.requestId);
            cmd('Network.getResponseBody', { requestId: p.requestId }, sessionId)
              .then((b) => tratar.lista.push({ ...r, t: b?.base64Encoded ? Buffer.from(String(b.body ?? ''), 'base64').toString('utf8') : String(b?.body ?? '') }))
              .catch(() => tratar.lista.push({ ...r, t: '' }));
          } else if (m.method === 'Network.loadingFailed' && emCurso.has(p.requestId)) {
            tratar.lista.push({ ...emCurso.get(p.requestId), t: '' });
            emCurso.delete(p.requestId);
          }
        };
        tratar.padrao = padrao;
        tratar.lista = [];
        respostasDaAba.set(sessionId, tratar);
        await cmd('Network.enable', {}, sessionId);
      },
      respostas() { return [...(respostasDaAba.get(sessionId)?.lista ?? [])]; },
      limparRespostas() { const o = respostasDaAba.get(sessionId); if (o) o.lista.length = 0; },
      /** Intercepta só HTTPS no host exato desta aba. O sinal informa falhas após a ativação. */
      async usarAgenteNoHost(host, agente) {
        if (!propria) throw Error('ABA_ALHEIA');
        if (!/^[a-z0-9.-]+$/.test(host) || !agente || /[\r\n]/.test(agente)) throw Error('AGENTE_OU_HOST_INVALIDO');
        if (solta || interceptacoes.has(sessionId)) throw Error('SESSAO_INDISPONIVEL');
        const interceptacao = agentePorHost(host, agente, (metodo, params) => cmd(metodo, params, sessionId));
        interceptacoes.set(sessionId, interceptacao);
        return interceptacao.ativar();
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
      /** Teclas de verdade, uma a uma, no campo que já tem o foco (só aba própria).
       *
       * Existe para a tela de certidões da Receita (22/12/2026): o campo do CNPJ tem máscara que só
       * reage a `keydown`. Valor posto por script ou `Input.insertText` chega cru, a tela acusa "CNPJ
       * inválido" e o botão não chama a origem. Só letra e número: é o que os campos de documento aceitam. */
      async digitarTexto(texto) {
        if (!propria) throw Error('ABA_ALHEIA');
        const s = String(texto ?? '');
        if (!/^[A-Za-z0-9]*$/.test(s)) throw Error('TEXTO_INVALIDO');
        for (const c of s) {
          const digito = /\d/.test(c);
          const vk = digito ? 48 + Number(c) : c.toUpperCase().charCodeAt(0);
          const code = digito ? `Digit${c}` : `Key${c.toUpperCase()}`;
          await cmd('Input.dispatchKeyEvent', { type: 'keyDown', key: c, code, text: c, unmodifiedText: c, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk }, sessionId);
          await new Promise(r => setTimeout(r, 20 + Math.random() * 30));
          await cmd('Input.dispatchKeyEvent', { type: 'keyUp', key: c, code, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk }, sessionId);
          await new Promise(r => setTimeout(r, 70 + Math.random() * 90));
        }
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
        mouse = { x, y };
      },
      /** Leva o ponteiro até o ponto como uma mão: curva com tremor, 15 a 30 passos, sem clicar.
       *
       * 🔴 O hCaptcha passivo da tela de certidões da Receita pontua o movimento. Com o ponteiro
       * "teletransportado" (um `mouseMoved` só, já no destino, que é o que `clicarPonto` faz) a porta
       * devolveu `023` seis vezes seguidas; uma pessoa no MESMO Chrome, rolando e levando o mouse ao
       * botão, passou na hora (medido em 23/12/2026). Não muda `clicarPonto`, que outros robôs usam. */
      async moverPara(x, y, { aleatorio = Math.random, dormir = (ms) => new Promise(r => setTimeout(r, ms)) } = {}) {
        if (!Number.isFinite(x) || !Number.isFinite(y)) throw Error('PONTO_INVALIDO');
        const de = mouse ?? { x: Math.max(0, x + (aleatorio() - 0.5) * 600), y: Math.max(0, y + 150 + aleatorio() * 200) };
        const meio = { x: (de.x + x) / 2 + (aleatorio() - 0.5) * 160, y: (de.y + y) / 2 + (aleatorio() - 0.5) * 120 };
        const passos = 15 + Math.floor(aleatorio() * 16);
        for (let i = 1; i <= passos; i++) {
          const t = i / passos, u = 1 - t, tremor = i < passos ? 3 : 0;
          const px = u * u * de.x + 2 * u * t * meio.x + t * t * x + (aleatorio() - 0.5) * tremor;
          const py = u * u * de.y + 2 * u * t * meio.y + t * t * y + (aleatorio() - 0.5) * tremor;
          await cmd('Input.dispatchMouseEvent', { type: 'mouseMoved', x: Math.max(0, px), y: Math.max(0, py) }, sessionId);
          await dormir(12 + aleatorio() * 45);
        }
        mouse = { x, y };
      },
      /** Rodinha do mouse sobre o ponteiro (`dy` positivo desce a página). */
      async rolar(dy) {
        const { x, y } = mouse ?? { x: 400, y: 300 };
        await cmd('Input.dispatchMouseEvent', { type: 'mouseWheel', x, y, deltaX: 0, deltaY: dy }, sessionId);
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
        await encerrarObservacao();
        if (propria) await cmd('Target.closeTarget', { targetId: alvo.targetId });
        else await cmd('Target.detachFromTarget', { sessionId });
        paginas.delete(page);
      },
      async soltar() {
        if (!solta) {
          solta = true;
          await encerrarObservacao();
          await cmd('Target.detachFromTarget', { sessionId }).catch(() => undefined);
        }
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
