import assert from 'node:assert/strict';
import { test } from 'node:test';
import { mkdtemp, writeFile, rm } from 'node:fs/promises';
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

test('uma conexão consentida multiplexa abas, preserva aba humana e nunca fecha Chrome', async () => {
  SocketSimulado.conexoes = [];
  const perfil = await mkdtemp(join(tmpdir(), 'cdp-browser-test-'));
  try {
    await writeFile(join(perfil, 'DevToolsActivePort'), '9222\n/devtools/browser/teste\n');
    const browser = await conectarPorPerfil({ perfil, WebSocketImpl: SocketSimulado });
    const humanas = await browser.pages();
    const nova = await browser.newPage();
    assert.deepEqual(await Promise.all([humanas[0].avaliar('1'), nova.avaliar('2')]), [42, 42]);
    await humanas[0].close(); // somente detach: não fechar aba que o operador criou
    await nova.close();
    await browser.disconnect();
    assert.equal(SocketSimulado.conexoes.length, 1);
    const enviados = SocketSimulado.conexoes[0].enviados;
    assert.deepEqual(enviados.filter(m => m.method === 'Target.closeTarget').map(m => m.params.targetId), ['nova']);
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
