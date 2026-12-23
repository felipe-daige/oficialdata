import assert from 'node:assert/strict';
import { test } from 'node:test';
import { mkdtemp, writeFile, readFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { conectarPorPerfil } from '../ferramentas/cdp-browser-ws.mjs';

class SocketSimulado {
  static conexoes = [];
  constructor(url) {
    this.url = url; this.enviados = []; this.readyState = 1;
    SocketSimulado.conexoes.push(this);
    queueMicrotask(() => this.onopen?.());
  }
  send(json) {
    const m = JSON.parse(json); this.enviados.push(m);
    let result = {};
    if (m.method === 'Target.createTarget') result = { targetId: 'nova' };
    if (m.method === 'Target.getTargets') result = { targetInfos: [{ type: 'page', targetId: 'humana', url: 'https://example.test/' }] };
    if (m.method === 'Target.attachToTarget') result = { sessionId: 'sessao-' + m.params.targetId };
    if (m.method === 'Runtime.evaluate') result = { result: { value: m.params.expression === 'location.href' ? 'https://example.test/form' : 42 } };
    queueMicrotask(() => this.onmessage?.({ data: JSON.stringify({ id: m.id, result }) }));
  }
  close() { this.readyState = 3; this.onclose?.(); }
}

test('clique CDP exige alvo visível e envia mouse somente na aba própria', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-click-test-'));
  let visivel = true;
  class SocketClique extends SocketSimulado {
    send(json) {
      const m = JSON.parse(json);
      if (m.method !== 'Runtime.evaluate') return super.send(json);
      this.enviados.push(m);
      queueMicrotask(() => this.onmessage?.({data:JSON.stringify({id:m.id,result:{result:{value:visivel?{x:40,y:50}:null}}})}));
    }
  }
  try {
    await writeFile(join(perfil,'DevToolsActivePort'),'9222\n/devtools/browser/teste\n');
    const browser = await conectarPorPerfil({perfil,WebSocketImpl:SocketClique});
    const page = await browser.newPage();
    await page.clicar('#consulta');
    const socket = SocketSimulado.conexoes.at(-1);
    const eventos = socket.enviados.filter(m=>m.method==='Input.dispatchMouseEvent');
    assert.deepEqual(eventos.map(m=>m.params.type),['mousePressed','mouseReleased']);
    assert.ok(eventos.every(m=>m.sessionId==='sessao-nova'));
    visivel=false; await assert.rejects(page.clicar('#consulta'),/NAO_INTERAGIVEL/);
    assert.equal(socket.enviados.filter(m=>m.method==='Input.dispatchMouseEvent').length,2);
    await browser.disconnect();
  } finally { await rm(perfil,{recursive:true,force:true}); }
});

test('moverPara leva o ponteiro em vários passos até o ponto exato, sem clicar, e rolar usa a rodinha', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-mover-test-'));
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    const browser = await conectarPorPerfil({ perfil, WebSocketImpl: SocketSimulado });
    const page = await browser.newPage();
    await page.moverPara(300, 200, { dormir: async () => {} });
    await page.rolar(120);
    const socket = SocketSimulado.conexoes.at(-1);
    const eventos = socket.enviados.filter((m) => m.method === 'Input.dispatchMouseEvent');
    const movimentos = eventos.filter((m) => m.params.type === 'mouseMoved');
    assert.ok(movimentos.length >= 15, 'trajeto, não salto');
    assert.deepEqual([movimentos.at(-1).params.x, movimentos.at(-1).params.y], [300, 200]);
    assert.equal(eventos.some((m) => m.params.type === 'mousePressed'), false, 'mover não clica');
    assert.deepEqual(eventos.at(-1).params, { type: 'mouseWheel', x: 300, y: 200, deltaX: 0, deltaY: 120 });
    assert.ok(eventos.every((m) => m.sessionId === 'sessao-nova'));
    await browser.disconnect();
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('digitarTexto manda keyDown e keyUp por caractere, só na aba própria e só letra ou número', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-teclas-test-'));
  try {
    await writeFile(join(perfil,'DevToolsActivePort'),'9222\n/devtools/browser/teste\n');
    SocketSimulado.conexoes = [];
    const browser = await conectarPorPerfil({perfil,WebSocketImpl:SocketSimulado});
    const page = await browser.newPage();
    await page.digitarTexto('6a1');
    const socket = SocketSimulado.conexoes.at(-1);
    const teclas = socket.enviados.filter(m=>m.method==='Input.dispatchKeyEvent');
    assert.deepEqual(teclas.map(m=>`${m.params.type}:${m.params.key}`),['keyDown:6','keyUp:6','keyDown:a','keyUp:a','keyDown:1','keyUp:1']);
    assert.deepEqual(teclas.filter(m=>m.params.type==='keyDown').map(m=>[m.params.code,m.params.windowsVirtualKeyCode]),[['Digit6',54],['KeyA',65],['Digit1',49]]);
    assert.ok(teclas.every(m=>m.sessionId==='sessao-nova'));
    await assert.rejects(page.digitarTexto('63.112'),/TEXTO_INVALIDO/);
    const [humana] = await browser.pages();
    await assert.rejects(humana.digitarTexto('1'),/ABA_ALHEIA/);
    await browser.disconnect();
  } finally { await rm(perfil,{recursive:true,force:true}); }
});

test('erro de navegação não é aceito como página carregada e não vaza URL', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-navigation-test-'));
  class SocketFalha extends SocketSimulado {
    send(json) {
      const m = JSON.parse(json);
      if (m.method !== 'Page.navigate') return super.send(json);
      queueMicrotask(() => this.onmessage?.({ data: JSON.stringify({ id: m.id, result: { errorText: 'net::ERR_CONNECTION_TIMED_OUT' } }) }));
    }
  }
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    const browser = await conectarPorPerfil({ perfil, WebSocketImpl: SocketFalha });
    const page = await browser.newPage();
    await assert.rejects(page.goto('https://origem.test/?token=privado'), e => e.code === 'CDP_NAVEGACAO' && !e.message.includes('privado'));
    await browser.disconnect();
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('timeout ou erro no handshake não recursa quando close emite error', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-handshake-test-'));
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    for (const dispararErro of [false, true]) {
      let fechamentos = 0;
      class SocketErro {
        constructor() { if (dispararErro) queueMicrotask(() => this.onerror?.()); }
        close() { fechamentos++; this.onerror?.(); }
      }
      await assert.rejects(conectarPorPerfil({ perfil, consentimentoMs: 10, WebSocketImpl: SocketErro }), /consentimento|indisponível/);
      assert.equal(fechamentos, 1);
    }
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('uma conexão consentida multiplexa abas, preserva aba humana e nunca fecha Chrome', async () => {
  SocketSimulado.conexoes = [];
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-browser-test-'));
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    const browser = await conectarPorPerfil({ perfil, WebSocketImpl: SocketSimulado });
    const humanas = await browser.pages();
    const nova = await browser.newPage();
    assert.deepEqual(await Promise.all([humanas[0].avaliar('1'), nova.avaliar('2')]), [42, 42]);
    await assert.rejects(humanas[0].bloquearUrls(['*logout*']), /ABA_ALHEIA/);
    await nova.bloquearUrls(['*logout*']);
    await humanas[0].close(); // somente detach: não fechar aba que o operador criou
    await nova.close({ preservarUltima: true });
    await browser.disconnect();
    assert.equal(SocketSimulado.conexoes.length, 1);
    const enviados = SocketSimulado.conexoes[0].enviados;
    assert.deepEqual(enviados.filter(m => m.method === 'Target.closeTarget').map(m => m.params.targetId), ['nova']);
    const bloqueios = enviados.filter(m => m.method.startsWith('Network.'));
    assert.deepEqual(bloqueios.map(m => [m.method, m.sessionId]), [
      ['Network.enable', 'sessao-nova'], ['Network.setBlockedURLs', 'sessao-nova'],
    ]);
    assert.deepEqual(bloqueios[1].params.urls, ['*logout*']);
    assert.equal(enviados.some(m => m.method === 'Browser.close'), false);
    assert.equal(enviados.filter(m => m.method === 'Runtime.evaluate').every(m => m.sessionId?.startsWith('sessao-')), true);
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('arquivo de endpoint inválido é recusado antes de abrir socket', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-invalid-test-'));
  const antes = SocketSimulado.conexoes.length;
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '0\nhttps://externo.test/\n');
    await assert.rejects(conectarPorPerfil({ perfil, WebSocketImpl: SocketSimulado }), /endpoint/i);
    assert.equal(SocketSimulado.conexoes.length, antes);
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('aba registrada é reutilizada após reconexão sem adotar ou fechar abas humanas', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-owned-test-'));
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    const arquivo = join(perfil, 'aba.json');
    const browser = await conectarPorPerfil({ perfil, WebSocketImpl: SocketSimulado });
    const page = await browser.ownedPage(arquivo);
    assert.equal(JSON.parse(await readFile(arquivo, 'utf8')).targetId, 'nova');
    assert.equal(page.targetId, 'nova');
    await browser.disconnect();
    class SocketComAba extends SocketSimulado {
      send(json) {
        const m = JSON.parse(json);
        if (m.method !== 'Target.getTargets') return super.send(json);
        this.enviados.push(m);
        queueMicrotask(() => this.onmessage?.({ data: JSON.stringify({ id: m.id, result: {
          targetInfos: [
            { type: 'page', targetId: 'humana', url: 'https://sso.test/?token=privado' },
            { type: 'page', targetId: 'nova', url: 'https://mte.test/emitir?privado' },
          ],
        } }) }));
      }
    }
    const reaberto = await conectarPorPerfil({ perfil, WebSocketImpl: SocketComAba });
    assert.equal((await reaberto.ownedPage(arquivo)).targetId, 'nova');
    const resumo = await reaberto.resumoAbas();
    assert.equal(resumo.total, 2);
    assert.ok(!JSON.stringify(resumo).includes('privado'));
    const comandos = SocketSimulado.conexoes.at(-1).enviados;
    assert.ok(!comandos.some(m => ['Target.createTarget', 'Target.closeTarget'].includes(m.method)));
    await reaberto.disconnect();
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('perda da conexão rejeita comandos pendentes e não trava o atendente', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-close-test-'));
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    const browser = await conectarPorPerfil({ perfil, WebSocketImpl: SocketSimulado });
    const page = await browser.newPage();
    const socket = SocketSimulado.conexoes.at(-1);
    socket.send = () => queueMicrotask(() => socket.close());
    await assert.rejects(page.avaliar('1'), /conexão|conexao/i);
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('alvos() lista sem anexar: é o que substitui /json/list, 404 em Chrome sem a flag', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-alvos-test-'));
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    class SocketComIframe extends SocketSimulado {
      send(json) {
        const m = JSON.parse(json);
        if (m.method !== 'Target.getTargets') return super.send(json);
        queueMicrotask(() => this.onmessage?.({ data: JSON.stringify({ id: m.id, result: { targetInfos: [
          { type: 'page', targetId: 'humana', url: 'https://example.test/' },
          { type: 'iframe', targetId: 'desafio', url: 'https://captcha.test/x#id=abc&frame=challenge' },
        ] } }) }));
      }
    }
    const browser = await conectarPorPerfil({ perfil, WebSocketImpl: SocketComIframe });
    const alvos = await browser.alvos();
    assert.deepEqual(alvos.map(a => a.type), ['page', 'iframe']);
    assert.equal(alvos.find(a => a.type === 'iframe').url, 'https://captcha.test/x#id=abc&frame=challenge');
    const socket = SocketSimulado.conexoes.at(-1);
    assert.equal(socket.enviados.some(m => m.method === 'Target.attachToTarget'), false,
      'listar NUNCA pode anexar: foi o incidente de 09/10/2026');
    await browser.disconnect();
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('fecharAlvo fecha por id, em nível de browser, e recusa fechar a última página', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-fechar-test-'));
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    // Só UMA página: fechá-la encerraria o Chrome do login humano.
    const browser = await conectarPorPerfil({ perfil, WebSocketImpl: SocketSimulado });
    await assert.rejects(browser.fecharAlvo('humana'), e => e.code === 'ULTIMA_PAGINA');
    let socket = SocketSimulado.conexoes.at(-1);
    assert.equal(socket.enviados.some(m => m.method === 'Target.closeTarget'), false);
    assert.equal(socket.enviados.some(m => m.method === 'Browser.close'), false);
    await browser.disconnect();

    class SocketDuasAbas extends SocketSimulado {
      send(json) {
        const m = JSON.parse(json);
        if (m.method !== 'Target.getTargets') return super.send(json);
        queueMicrotask(() => this.onmessage?.({ data: JSON.stringify({ id: m.id, result: { targetInfos: [
          { type: 'page', targetId: 'humana', url: 'https://example.test/' },
          { type: 'page', targetId: 'orfa', url: 'https://example.test/orfa' },
        ] } }) }));
      }
    }
    const b2 = await conectarPorPerfil({ perfil, WebSocketImpl: SocketDuasAbas });
    assert.equal(await b2.fecharAlvo('orfa'), true);
    socket = SocketSimulado.conexoes.at(-1);
    assert.deepEqual(socket.enviados.filter(m => m.method === 'Target.closeTarget').map(m => m.params.targetId), ['orfa']);
    // Alvo que já não existe não é erro: a órfã pode ter sumido entre listar e fechar.
    assert.equal(await b2.fecharAlvo('fantasma'), true);
    await b2.disconnect();
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

/** O iframe do hCaptcha é alvo OOPIF próprio. Sem a porta de automação não existe
 *  `webSocketDebuggerUrl` por alvo, então a única rota é `attachToTarget` pela conexão já
 *  consentida — e a guarda contra anexar em ABA é o que separa isso do incidente de 09/10/2026. */
class SocketDoisAlvos extends SocketSimulado {
  send(json) {
    const m = JSON.parse(json);
    if (m.method !== 'Target.getTargets') return super.send(json);
    this.enviados.push(m);
    queueMicrotask(() => this.onmessage?.({ data: JSON.stringify({ id: m.id, result: { targetInfos: [
      { type: 'page', targetId: 'humana', url: 'https://portalservicos.jucemg.mg.gov.br/' },
      { type: 'iframe', targetId: 'desafio', url: 'https://newassets.hcaptcha.com/c/x#frame=challenge' },
    ] } }) }));
  }
}

test('sessaoDeIframe anexa no iframe do desafio pela conexão já consentida', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-iframe-test-'));
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    const browser = await conectarPorPerfil({ perfil, WebSocketImpl: SocketDoisAlvos });
    const socket = SocketSimulado.conexoes.at(-1);
    const sessao = await browser.sessaoDeIframe('desafio');
    assert.equal(sessao.targetId, 'desafio');
    // Anexou no iframe e em NADA mais: nenhuma aba foi tocada.
    const anexados = socket.enviados.filter(m => m.method === 'Target.attachToTarget').map(m => m.params.targetId);
    assert.deepEqual(anexados, ['desafio']);
    // E o attach é flatten, porque a sessão tem de viver na MESMA conexão consentida:
    // abrir socket novo custaria outro clique humano em "Permitir".
    assert.equal(socket.enviados.find(m => m.method === 'Target.attachToTarget').params.flatten, true);
    assert.equal(await sessao.avaliar('1+1'), 42);
    assert.equal(socket.enviados.some(m => m.method === 'Runtime.evaluate' && m.sessionId === 'sessao-desafio'), true,
      'o avaliar tem de ir na sessão do iframe, não na do browser');
    await sessao.soltar();
    assert.equal(socket.enviados.some(m => m.method === 'Target.detachFromTarget'), true);
    await browser.disconnect();
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('sessaoDeIframe RECUSA alvo page: é a trava do incidente de 09/10/2026', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-iframe-guarda-'));
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    const browser = await conectarPorPerfil({ perfil, WebSocketImpl: SocketDoisAlvos });
    const socket = SocketSimulado.conexoes.at(-1);
    await assert.rejects(browser.sessaoDeIframe('humana'), e => {
      assert.equal(e.code, 'ALVO_NAO_IFRAME');
      assert.equal(e.type, 'page');
      return true;
    });
    // A recusa é ANTES do attach: nenhuma sessão foi aberta na aba do humano.
    assert.equal(socket.enviados.some(m => m.method === 'Target.attachToTarget'), false,
      'recusar depois de anexar não seria recusar');
    await assert.rejects(browser.sessaoDeIframe('inexistente'), e => e.code === 'ALVO_AUSENTE');
    await browser.disconnect();
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

// 16/12/2026: o recorte vem de `getBoundingClientRect` (coordenada da JANELA), mas o `clip` do
// `Page.captureScreenshot` é coordenada do DOCUMENTO. Com a página do gov.br rolada, o solver recebeu a
// grade deslocada (cabeçalho em cima, 3ª linha cortada) ou um recorte todo branco, e o relogin falhou 12 rodadas.
test('foto(clip) soma a rolagem da página: o recorte é da janela, o clip do Chrome é do documento', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-foto-test-'));
  class SocketRolado extends SocketSimulado {
    send(json) {
      const m = JSON.parse(json);
      if (m.method === 'Page.getLayoutMetrics') {
        this.enviados.push(m);
        queueMicrotask(() => this.onmessage?.({ data: JSON.stringify({ id: m.id, result: { cssVisualViewport: { pageX: 7, pageY: 612 } } }) }));
        return;
      }
      if (m.method === 'Page.captureScreenshot') {
        this.enviados.push(m);
        queueMicrotask(() => this.onmessage?.({ data: JSON.stringify({ id: m.id, result: { data: 'cG5n' } }) }));
        return;
      }
      return super.send(json);
    }
  }
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    const browser = await conectarPorPerfil({ perfil, WebSocketImpl: SocketRolado });
    const page = await browser.newPage();
    assert.equal(await page.foto({ x: 520, y: 207, width: 385, height: 385 }), 'cG5n');
    const socket = SocketSimulado.conexoes.at(-1);
    const fotos = () => socket.enviados.filter(m => m.method === 'Page.captureScreenshot');
    assert.deepEqual(fotos()[0].params.clip, { x: 527, y: 819, width: 385, height: 385, scale: 1 });
    await page.foto();
    assert.equal(fotos()[1].params.clip, undefined);
    await browser.disconnect();
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

const hostTJSP = 'certidoes.tjsp.jus.br';
const abrirAbaDeTeste = async (t, WebSocketImpl = SocketSimulado) => {
  const nav = await conectarPorPerfil({
    endpoint: { porta: 9222, caminho: '/devtools/browser/teste' }, WebSocketImpl, consentir: null,
  });
  t.after(() => nav.disconnect());
  const page = await nav.newPage();
  const socket = SocketSimulado.conexoes.at(-1);
  const pausar = (requestId, url, sessionId = 'sessao-nova') => {
    const request = { url, headers: { 'user-AGENT': 'Chrome', 'sec-ch-ua': '"Chromium"', Accept: 'text/html' } };
    socket.onmessage({ data: JSON.stringify({ method: 'Fetch.requestPaused', sessionId, params: { requestId, request } }) });
  };
  return { nav, page, socket, pausar };
};

test('agente por host só na sessão da aba própria, inclusive na volta do gov.br', async (t) => {
  const { nav, page, socket, pausar } = await abrirAbaDeTeste(t);
  const [humana] = await nav.pages();
  await assert.rejects(humana.usarAgenteNoHost(hostTJSP, 'GuzzleHttp/7'), /ABA_ALHEIA/);
  await page.usarAgenteNoHost(hostTJSP, 'GuzzleHttp/7');

  pausar('alheia', 'https://certidoes.tjsp.jus.br/', 'sessao-humana');
  pausar('ida', 'https://certidoes.tjsp.jus.br/identificarSolicitante');
  pausar('login', 'https://sso.acesso.gov.br/login?state=privado');
  pausar('desafio', 'https://newassets.hcaptcha.com/x');
  pausar('outro', 'https://certidoes.tjsp.jus.br.exemplo.test/');
  pausar('volta', 'https://certidoes.tjsp.jus.br/callback?code=privado');
  await page.close();

  const comandos = socket.enviados.filter(m => m.method.startsWith('Fetch.'));
  assert.ok(comandos.every(m => m.sessionId === 'sessao-nova'));
  assert.deepEqual(comandos[0].params.patterns, [
    { urlPattern: 'https://certidoes.tjsp.jus.br/*', requestStage: 'Request' },
  ]);
  const headers = [
    { name: 'sec-ch-ua', value: '"Chromium"' }, { name: 'Accept', value: 'text/html' },
    { name: 'User-Agent', value: 'GuzzleHttp/7' },
  ];
  assert.deepEqual(comandos.filter(m => m.method === 'Fetch.continueRequest').map(m => m.params), [
    { requestId: 'ida', headers }, { requestId: 'login' }, { requestId: 'desafio' },
    { requestId: 'outro' }, { requestId: 'volta', headers },
  ]);
  assert.equal(comandos.at(-1).method, 'Fetch.disable');
  assert.equal(socket.enviados.at(-1).method, 'Target.closeTarget');
  assert.ok(!socket.enviados.some(m => m.method.endsWith('setUserAgentOverride')));
});

test('erro ao trocar o agente libera o pedido original antes de fechar e sinaliza a falha sem URL', async (t) => {
  class RecusaCabecalhos extends SocketSimulado {
    send(json) {
      const m = JSON.parse(json);
      if (m.method !== 'Fetch.continueRequest' || !m.params.headers) return super.send(json);
      this.enviados.push(m);
      setImmediate(() => this.onmessage({ data: JSON.stringify({ id: m.id, error: { message: 'erro?state=privado' } }) }));
    }
  }
  const { page, socket, pausar } = await abrirAbaDeTeste(t, RecusaCabecalhos);
  const sinal = await page.usarAgenteNoHost(hostTJSP, 'GuzzleHttp/7');
  pausar('pendente', 'https://certidoes.tjsp.jus.br/volta?state=privado');
  await page.close();
  assert.equal(sinal.reason.code, 'CDP_INTERCEPCAO');
  assert.match(sinal.reason.message, /Fetch\.continueRequest/);
  assert.doesNotMatch(sinal.reason.message, /privado/);
  assert.deepEqual(socket.enviados.slice(-3).map(m => m.method), ['Fetch.continueRequest', 'Fetch.disable', 'Target.closeTarget']);
  assert.deepEqual(socket.enviados.at(-3).params, { requestId: 'pendente' });
});

test('se o Chrome recusar as duas continuações, aborta o pedido e desativa Fetch ao soltar a sessão', async (t) => {
  class RecusaContinuar extends SocketSimulado {
    send(json) {
      const m = JSON.parse(json);
      if (m.method !== 'Fetch.continueRequest') return super.send(json);
      queueMicrotask(() => this.onmessage({ data: JSON.stringify({ id: m.id, error: { message: 'erro' } }) }));
    }
  }
  const { page, socket, pausar } = await abrirAbaDeTeste(t, RecusaContinuar);
  await page.usarAgenteNoHost(hostTJSP, 'GuzzleHttp/7');
  pausar('p', 'https://certidoes.tjsp.jus.br/');
  await page.soltar();
  assert.deepEqual(socket.enviados.slice(-3).map(m => m.method), ['Fetch.failRequest', 'Fetch.disable', 'Target.detachFromTarget']);
  assert.deepEqual(socket.enviados.at(-3).params, { requestId: 'p', errorReason: 'Aborted' });
});

test('Fetch.enable recusado encerra a tentativa com erro identificável sem dados do protocolo', async (t) => {
  class RecusaFetch extends SocketSimulado {
    send(json) {
      const m = JSON.parse(json);
      if (m.method !== 'Fetch.enable') return super.send(json);
      queueMicrotask(() => this.onmessage({ data: JSON.stringify({ id: m.id, error: { message: 'URL?nonce=privado' } }) }));
    }
  }
  const { page } = await abrirAbaDeTeste(t, RecusaFetch);
  await assert.rejects(page.usarAgenteNoHost(hostTJSP, 'GuzzleHttp/7'), e =>
    e.code === 'CDP_INTERCEPCAO' && e.message.includes('Fetch.enable') && !e.message.includes('privado'));
});

test('navegação expõe o código net::ERR do Chrome sem copiar a URL de erro', async (t) => {
  class ConexaoCortada extends SocketSimulado {
    send(json) {
      const m = JSON.parse(json);
      if (m.method !== 'Page.navigate') return super.send(json);
      const result = { errorText: 'net::ERR_EMPTY_RESPONSE at https://portal.test/?state=privado&nonce=secreto' };
      queueMicrotask(() => this.onmessage({ data: JSON.stringify({ id: m.id, result }) }));
    }
  }
  const { page } = await abrirAbaDeTeste(t, ConexaoCortada);
  await assert.rejects(page.goto('https://portal.test/?state=privado'), e =>
    e.code === 'CDP_NAVEGACAO' && e.erroChrome === 'net::ERR_EMPTY_RESPONSE'
    && !/portal\.test|privado|secreto/.test(e.message + JSON.stringify(e)));
});

test('observa só o documento principal da aba própria e distingue redirecionamento de corte na volta', async (t) => {
  const { nav, page, socket } = await abrirAbaDeTeste(t);
  const [humana] = await nav.pages();
  const vistos = [];
  await assert.rejects(humana.observarNavegacao(() => {}), /ABA_ALHEIA/);
  await page.observarNavegacao((host, erro) => vistos.push([host, erro]));
  const enviar = (metodo, dados, sessionId = 'sessao-nova') => socket.onmessage({
    data: JSON.stringify({ sessionId, method: 'Network.' + metodo, params: {
      type: 'Document', frameId: 'nova', requestId: 'nav', ...dados,
    } }),
  });
  const request = { url: 'https://sso.acesso.gov.br/authorize?state=privado' };
  enviar('requestWillBeSent', { request });
  enviar('requestWillBeSent', { request: { url: 'https://certidoes.tjsp.jus.br/volta?nonce=privado' }, redirectResponse: { status: 302 } });
  enviar('requestWillBeSent', { frameId: 'iframe', requestId: 'outro', request });
  enviar('responseReceived', { requestId: 'outro' });
  enviar('loadingFailed', { errorText: 'net::ERR_ABORTED', canceled: true });
  enviar('loadingFailed', { errorText: 'net::ERR_INVALID_URL' }, 'sessao-humana');
  enviar('loadingFailed', { errorText: 'net::ERR_EMPTY_RESPONSE?state=privado' });
  await page.close();
  enviar('loadingFailed', { errorText: 'net::ERR_ABORTED' });
  assert.deepEqual(vistos, [['sso.acesso.gov.br', undefined], [hostTJSP, 'net::ERR_EMPTY_RESPONSE']]);
  assert.ok(!socket.enviados.some(m => m.method.startsWith('Fetch.')));
});

test('respostas da aba pelo Chrome: só XHR/fetch do padrão e da aba própria, corpo pelo Network, nada injetado na página', async (t) => {
  class SocketCorpo extends SocketSimulado {
    send(json) {
      const m = JSON.parse(json);
      if (m.method !== 'Network.getResponseBody') return super.send(json);
      this.enviados.push(m);
      const result = m.params.requestId === 'b64'
        ? { body: Buffer.from('{"pdf":"x"}').toString('base64'), base64Encoded: true }
        : { body: '{"status":"Sucesso"}', base64Encoded: false };
      queueMicrotask(() => this.onmessage?.({ data: JSON.stringify({ id: m.id, result }) }));
    }
  }
  const { nav, page, socket } = await abrirAbaDeTeste(t, SocketCorpo);
  const [humana] = await nav.pages();
  await assert.rejects(humana.observarRespostas(/api/), /ABA_ALHEIA/);
  await assert.rejects(page.observarRespostas('api'), /PADRAO_INVALIDO/);
  await page.observarRespostas(/api\/(consulta\/validar-contribuinte|Emissao)/);
  await page.observarRespostas(/api\/(consulta\/validar-contribuinte|Emissao)/);
  const base = 'https://servicos.receitafederal.gov.br/servico/certidoes/api/';
  const ev = (metodo, params, sessionId = 'sessao-nova') => socket.onmessage({ data: JSON.stringify({ sessionId, method: 'Network.' + metodo, params }) });
  ev('responseReceived', { requestId: 'p', type: 'Fetch', response: { url: base + 'consulta/validar-contribuinte', status: 200 } });
  ev('responseReceived', { requestId: 'doc', type: 'Document', response: { url: base + 'Emissao', status: 200 } });
  ev('responseReceived', { requestId: 'env', type: 'XHR', response: { url: base + 'env', status: 200 } });
  ev('responseReceived', { requestId: 'b64', type: 'XHR', response: { url: base + 'Emissao', status: 200 } });
  ev('responseReceived', { requestId: 'f', type: 'XHR', response: { url: base + 'Emissao/verificar', status: 500 } });
  ev('responseReceived', { requestId: 'a', type: 'Fetch', response: { url: base + 'Emissao', status: 200 } }, 'sessao-humana');
  for (const requestId of ['p', 'doc', 'env', 'b64']) ev('loadingFinished', { requestId });
  ev('loadingFinished', { requestId: 'a' }, 'sessao-humana');
  ev('loadingFailed', { requestId: 'f' });
  await new Promise((r) => setImmediate(r));
  assert.deepEqual(page.respostas().map((r) => [r.u.slice(base.length), r.s, r.t]).sort(),
    [['Emissao', 200, '{"pdf":"x"}'], ['Emissao/verificar', 500, ''], ['consulta/validar-contribuinte', 200, '{"status":"Sucesso"}']]);
  assert.equal(socket.enviados.filter((m) => m.method === 'Network.enable' && m.sessionId === 'sessao-nova').length, 1, 'um Network.enable só');
  assert.ok(!socket.enviados.some((m) => /addScriptToEvaluateOnNewDocument|Runtime\.enable/.test(m.method)), 'nada injetado na página');
  page.limparRespostas();
  assert.deepEqual(page.respostas(), []);
  await page.close();
  ev('responseReceived', { requestId: 'z', type: 'XHR', response: { url: base + 'Emissao', status: 200 } });
  ev('loadingFinished', { requestId: 'z' });
  assert.deepEqual(page.respostas(), [], 'aba fechada não observa mais');
});

test('perda da conexão sinaliza o fim da interceptação mesmo sem comando pendente', async (t) => {
  const { page, socket } = await abrirAbaDeTeste(t);
  const sinal = await page.usarAgenteNoHost(hostTJSP, 'GuzzleHttp/7');
  socket.close();
  assert.equal(sinal.aborted, true);
  assert.equal(sinal.reason.code, 'CDP_INTERCEPCAO');
  assert.match(sinal.reason.message, /conexão CDP encerrada/);
});
