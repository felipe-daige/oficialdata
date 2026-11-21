/**
 * Ponte CDP do nó TJES: segura UMA conexão consentida com o Chrome e expõe um HTTP local
 * (127.0.0.1:9333) para mandar comandos CDP avulsos.
 *
 * 🔴 Existe porque cada conexão WebSocket nova ao Chrome dispara o diálogo
 * "Permitir a depuração remota?" (um clique humano/xdotool). Mantendo a conexão viva aqui,
 * o resto da sessão manda quantos comandos quiser sem novo consentimento.
 */
import { readFileSync } from 'node:fs';
import http from 'node:http';
import WebSocket from '/app/node_modules/ws/index.js';

const [porta, caminho] = readFileSync('/estado/chrome-perfil/DevToolsActivePort', 'utf8').trim().split('\n');
const log = (...a) => console.log(new Date().toISOString(), ...a);

let ws = null;
let sessionId = null;
let aberto = false;
const esperas = new Map();
let seq = 1000;

const chamar = (method, params = {}, comSessao = true) => new Promise((ok, falha) => {
  if (!aberto) return falha(new Error('ws fechado'));
  const id = ++seq;
  esperas.set(id, { ok, falha });
  const msg = { id, method, params };
  if (comSessao && sessionId) msg.sessionId = sessionId;
  ws.send(JSON.stringify(msg));
  setTimeout(() => esperas.has(id) && (esperas.delete(id), falha(new Error('timeout ' + method))), 30000);
});

async function atar() {
  const { targetInfos } = await chamar('Target.getTargets', {}, false);
  const pagina = targetInfos.filter((t) => t.type === 'page').pop();
  if (!pagina) { log('sem alvo page'); return; }
  const r = await chamar('Target.attachToTarget', { targetId: pagina.targetId, flatten: true }, false);
  sessionId = r.sessionId;
  log('atado em', pagina.url.slice(0, 90), sessionId);
  try { await chamar('Page.enable'); } catch (e) { log('Page.enable:', e.message); }
}

function conectar() {
  ws = new WebSocket(`ws://127.0.0.1:${porta}${caminho}`, { perMessageDeflate: false });
  ws.on('open', async () => {
    aberto = true;
    log('ws aberto — consentimento aceito');
    try { await atar(); } catch (e) { log('atar falhou:', e.message); }
  });
  ws.on('message', async (b) => {
    const m = JSON.parse(b.toString());
    if (m.id && esperas.has(m.id)) {
      const e = esperas.get(m.id); esperas.delete(m.id);
      return m.error ? e.falha(new Error(m.error.message)) : e.ok(m.result);
    }
    if (m.method === 'Page.javascriptDialogOpening') {
      log('dialogo JS:', JSON.stringify(m.params).slice(0, 200));
      try { await chamar('Page.handleJavaScriptDialog', { accept: true }); } catch (e) { log('dialogo:', e.message); }
    }
    if (m.method === 'Inspector.targetCrashed') log('🔴 renderer caiu');
  });
  ws.on('close', () => { aberto = false; log('ws fechado'); });
  ws.on('error', (e) => { aberto = false; log('ws erro:', e.message); });
}
conectar();

http.createServer((req, res) => {
  let corpo = '';
  req.on('data', (d) => (corpo += d));
  req.on('end', async () => {
    const responder = (c, o) => { res.writeHead(c, { 'content-type': 'application/json' }); res.end(JSON.stringify(o)); };
    if (req.method !== 'POST') return responder(200, { aberto, sessionId });
    let pedido;
    try { pedido = JSON.parse(corpo || '{}'); } catch (e) { return responder(400, { erro: 'json invalido' }); }
    if (pedido.m === '_atar') { try { await atar(); return responder(200, { aberto, sessionId }); } catch (e) { return responder(500, { erro: e.message }); } }
    try { responder(200, { ok: await chamar(pedido.m, pedido.p || {}, pedido.s !== false) }); }
    catch (e) { responder(500, { erro: e.message }); }
  });
}).listen(9333, '127.0.0.1', () => log('ponte CDP em 127.0.0.1:9333'));
