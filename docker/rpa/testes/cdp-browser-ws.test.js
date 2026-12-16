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
