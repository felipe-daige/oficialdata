/**
 * Relogin AUTOMÁTICO do gov.br pelo e-CNPJ, no Chrome do login humano — autorizado pelo dono em
 * 2026-10-05 ("libero o teste", automação da JUCEES sem atendimento assistido).
 *
 * Por que existe (medido 2026-10-05): a sessão da JUCEES (Sigfácil) tem TETO FIXO de ~16h41 contado
 * do login (2 medições idênticas, e a JUCESE caiu no mesmo minuto). Ping não estende. Quando cai, o
 * Sigfácil manda ao `sso.acesso.gov.br/login`, e o gov.br — que morre em ~90 min — já não está vivo.
 *
 * O que faz: abre a entrada do alvo numa aba NOVA, deixa a cadeia cair no Login Único, clica em
 * "Seu certificado digital" com mouse real (CDP `Input`), e resolve o desafio de imagem do hCaptcha
 * DENTRO da aba: o 2Captcha só classifica a grade (`GridTask`) e diz quais ladrilhos clicar — quem
 * clica e quem recebe o token é esta aba (mesma tese de `src/jucer/desafio.js`). O certificado da
 * própria empresa vai pela política `AutoSelectCertificateForUrls` do Chrome.
 *
 * Medido em 2026-10-05: o Login Único ACEITOU, em 2 e em 4 rodadas (~R$ 0,02 de grade cada), nos dois
 * Chromes do rpa-1. Em agosto o mesmo desafio era recusado (`ERL0033800`) — a diferença é o navegador
 * honesto (Google Chrome amd64 com perfil e dispositivo confiável), não a técnica.
 *
 * Quem chama em produção é o `govbr-manter.mjs` (`--relogar jucees`), quando o alvo cai.
 * Uso manual (dentro do rpa-1, com TWOCAPTCHA_KEY no ambiente):
 *   node /estado/govbr-manter/govbr-relogar.mjs --porta PORTA_CDP --alvo jucees
 * Saída: uma linha JSON `{ ok, onde, rodadas, motivo }` no fim. Fecha a aba que abriu.
 */
import { mkdir, writeFile } from 'node:fs/promises';
import { conectar } from './cdp-cru.mjs';

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const log = (m) => console.log(`[relogar] ${new Date().toISOString()} ${m}`);
const arg = (n, d = null) => { const i = process.argv.indexOf(`--${n}`); return i > 0 ? process.argv[i + 1] : d; };

const ENTRADAS = {
  jucees: 'https://www.simplifica.es.gov.br/certidao-online/login',
  jucese: 'https://www.agiliza.se.gov.br/certidao-online/login',
};
const MAXIMO_RODADAS = 6;
const EVIDENCIA = '/estado/govbr-manter/relogin';

export const RELOGAVEIS = Object.freeze(Object.keys(ENTRADAS));

const classificar = async (chave2c, gradeB64, instrucao, referenciaB64) => {
  const task = { type: 'GridTask', body: gradeB64, rows: 3, columns: 3, comment: instrucao };
  if (referenciaB64) task.imgInstructions = referenciaB64;
  const r = await (await fetch('https://api.2captcha.com/createTask', {
    method: 'POST', headers: { 'content-type': 'application/json' },
    body: JSON.stringify({ clientKey: chave2c, task }), signal: AbortSignal.timeout(30000),
  })).json();
  if (r.errorId) throw new Error(`2captcha createTask ${r.errorCode}`);
  const limite = Date.now() + 90000;
  while (Date.now() < limite) {
    await dormir(2000);
    const s = await (await fetch('https://api.2captcha.com/getTaskResult', {
      method: 'POST', headers: { 'content-type': 'application/json' },
      body: JSON.stringify({ clientKey: chave2c, taskId: r.taskId }), signal: AbortSignal.timeout(30000),
    })).json();
    if (s.errorId) throw new Error(`2captcha ${s.errorCode}`);
    if (s.status === 'ready') return (s.solution?.click ?? []).map(Number).filter((n) => n >= 1 && n <= 9);
  }
  throw new Error('2captcha sem resposta em 90 s');
};

/** Sessão CDP crua de um alvo qualquer (o iframe do desafio é alvo próprio: OOPIF). */
const sessaoDe = async (wsUrl) => {
  const ws = new WebSocket(wsUrl);
  let id = 0;
  const pend = new Map();
  ws.onmessage = (m) => { const d = JSON.parse(m.data); const p = pend.get(d.id); if (p) { pend.delete(d.id); d.error ? p.rej(new Error(d.error.message)) : p.res(d.result); } };
  await new Promise((res, rej) => { ws.onopen = res; ws.onerror = () => rej(new Error('ws')); });
  const cmd = (method, params = {}) => new Promise((res, rej) => { const i = ++id; pend.set(i, { res, rej }); ws.send(JSON.stringify({ id: i, method, params })); setTimeout(() => { if (pend.delete(i)) rej(new Error(`teto ${method}`)); }, 20000); });
  const avaliar = async (expr) => (await cmd('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true }))?.result?.value;
  return { ws, cmd, avaliar };
};

export const relogar = async ({ porta, alvo = 'jucees', chave2c = process.env.TWOCAPTCHA_KEY }) => {
  if (!chave2c) throw new Error('TWOCAPTCHA_KEY ausente');
  if (!ENTRADAS[alvo]) throw new Error(`alvo sem relogin: ${alvo}`);
  await mkdir(EVIDENCIA, { recursive: true });

  const nav = await conectar({ porta });
  const page = await nav.newPage();
  const s = page.sessao;
  const resultado = { ok: false, alvo, rodadas: 0, onde: null, motivo: null };

  const clicar = async (x, y) => {
    await s.cmd('Input.dispatchMouseEvent', { type: 'mouseMoved', x, y });
    await dormir(80 + Math.random() * 150);
    await s.cmd('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button: 'left', clickCount: 1 });
    await dormir(40 + Math.random() * 60);
    await s.cmd('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y, button: 'left', clickCount: 1 });
  };
  const print = async (clip) => (await s.cmd('Page.captureScreenshot', { format: 'png', ...(clip ? { clip: { ...clip, scale: 1 } } : {}) })).data;
  const guardar = async (nome, b64) => writeFile(`${EVIDENCIA}/${Date.now()}-${nome}.png`, Buffer.from(b64, 'base64')).catch(() => undefined);

  try {
    await page.bringToFront();
    await s.cmd('Emulation.setFocusEmulationEnabled', { enabled: true }).catch(() => undefined);
    log(`abrindo ${ENTRADAS[alvo]}`);
    await page.goto(ENTRADAS[alvo]).catch(() => undefined);

    // 1) Esperar a cadeia cair no Login Único (ou já voltar autenticada, se o gov.br estiver vivo).
    let url = '';
    for (let i = 0; i < 30; i++) {
      await dormir(2000);
      url = await page.lerUrl();
      if (/sso\.acesso\.gov\.br\/login/.test(url) && await page.avaliar('!!document.querySelector("#login-certificate")')) break;
      if (/^https:\/\/www\./.test(url) && !/acesso\.gov\.br|\/login/.test(url)) { resultado.ok = true; resultado.motivo = 'gov.br ainda vivo — SSO fechou sem desafio'; break; }
    }
    if (resultado.ok) return resultado;
    if (!/sso\.acesso\.gov\.br\/login/.test(url)) { resultado.motivo = `não chegou ao Login Único (${url.slice(0, 90)})`; return resultado; }

    // 2) Clique REAL no botão do certificado.
    const caixa = await page.avaliar('(()=>{const r=document.querySelector("#login-certificate").getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()');
    log(`clicando "Seu certificado digital" em ${Math.round(caixa.x)},${Math.round(caixa.y)}`);
    await clicar(caixa.x, caixa.y);

    // 3) Rodadas do desafio.
    let assinaturaAnterior = '';
    for (let rodada = 1; rodada <= MAXIMO_RODADAS; rodada++) {
      let frameAlvo = null;
      for (let i = 0; i < 20 && !frameAlvo; i++) {
        await dormir(1000);
        url = await page.lerUrl().catch(() => url);
        if (!/acesso\.gov\.br/.test(url)) break;
        const alvos = await (await fetch(`http://127.0.0.1:${porta}/json/list`)).json();
        frameAlvo = alvos.find((t) => /frame=challenge/.test(t.url) && t.webSocketDebuggerUrl);
        if (frameAlvo) {
          // O iframe existe desde o início, escondido; só conta se estiver VISÍVEL na página.
          const vis = await page.avaliar('(()=>{const f=[...document.querySelectorAll("iframe")].find(f=>/frame=challenge/.test(f.src));if(!f)return null;const r=f.getBoundingClientRect();const p=f.closest("div");const cs=getComputedStyle(p||f);return r.width>100&&r.height>100&&cs.visibility!=="hidden"&&cs.opacity!=="0"?{x:r.x,y:r.y,w:r.width,h:r.height}:null})()').catch(() => null);
          if (!vis) frameAlvo = null; else frameAlvo.rect = vis;
        }
      }
      if (!/acesso\.gov\.br/.test(url)) break;
      if (!frameAlvo) {
        const erro = await page.avaliar('document.body.innerText.match(/ERL\\d+[^\\n]*|Captcha[^\\n]*/i)?.[0]||""').catch(() => '');
        resultado.motivo = `nenhum desafio visível e ainda no gov.br${erro ? `: ${erro}` : ''}`;
        await guardar('sem-desafio', await print());
        return resultado;
      }

      const f = await sessaoDe(frameAlvo.webSocketDebuggerUrl);
      try {
        // 🔴 Depois do "Avançar" a página pode já estar navegando (login aceito): avaliar no iframe
        // morto estoura o teto. Isso é o desfecho FELIZ — sai do laço e lê onde a aba parou.
        // Esperar os 9 ladrilhos PINTADOS (decode), como em src/jucer/desafio.js.
        await f.avaliar(`(async()=>{for(let k=0;k<50;k++){const t=[...document.querySelectorAll(".task-image")];const u=t.map(e=>(getComputedStyle(e.querySelector(".image")||e).backgroundImage.match(/url\\("?([^")]+)"?\\)/)||[])[1]);if(t.length===9&&u.every(x=>x&&/^https?:/.test(x))){await Promise.all(u.map(x=>{const i=new Image();i.src=x;return i.decode().catch(()=>0)}));await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));return true}await new Promise(r=>setTimeout(r,300))}return false})()`);
        const geo = await f.avaliar(`(()=>{const R=e=>{if(!e)return null;const r=e.getBoundingClientRect();return {x:r.x,y:r.y,w:r.width,h:r.height}};return {instrucao:(document.querySelector(".prompt-text")||{}).innerText||"",grade:R(document.querySelector(".task-grid")),ref:R(document.querySelector(".challenge-example .image-wrapper")),tiles:[...document.querySelectorAll(".task-image")].map(R),avancar:R(document.querySelector(".button-submit")),assin:[...document.querySelectorAll(".task-image .image")].map(e=>(getComputedStyle(e).backgroundImage.match(/imgs\\.hcaptcha\\.com\\/([\\w-]{8,})/)||[])[1]||"").join("|")}})()`);
        if (!geo?.grade || geo.tiles?.length !== 9) { resultado.motivo = `desafio de formato inesperado (${geo?.tiles?.length ?? 0} ladrilhos)`; await guardar('formato', await print()); return resultado; }
        if (geo.assin === assinaturaAnterior) { resultado.motivo = 'rodada não avançou'; await guardar('parado', await print()); return resultado; }
        assinaturaAnterior = geo.assin;
        resultado.rodadas = rodada;

        const off = frameAlvo.rect;
        const absol = (r) => ({ x: Math.round(off.x + r.x), y: Math.round(off.y + r.y), width: Math.round(r.w), height: Math.round(r.h) });
        const grade = await print(absol(geo.grade));
        const ref = geo.ref ? await print(absol(geo.ref)) : null;
        await guardar(`r${rodada}-grade`, grade);
        log(`rodada ${rodada}: "${geo.instrucao.trim()}" (grade ${Math.round(grade.length * 0.75 / 1024)} kB)`);
        const cliques = await classificar(chave2c, grade, geo.instrucao.trim(), ref);
        log(`rodada ${rodada}: clicar ${JSON.stringify(cliques)}`);
        for (const n of cliques) {
          const t = geo.tiles[n - 1];
          await clicar(off.x + t.x + t.w / 2 + (Math.random() * 10 - 5), off.y + t.y + t.h / 2 + (Math.random() * 10 - 5));
          await dormir(250 + Math.random() * 300);
        }
        await dormir(400);
        await clicar(off.x + geo.avancar.x + geo.avancar.w / 2, off.y + geo.avancar.y + geo.avancar.h / 2);
        await dormir(2500);
      } catch (e) {
        if (!/teto|ws|Cannot find context|Target closed|Execution context/.test(e.message)) throw e;
        log(`rodada ${rodada}: a aba trocou de página no meio da leitura (${e.message})`);
        await dormir(3000);
        url = await page.lerUrl().catch(() => url);
        if (!/acesso\.gov\.br/.test(url)) break;
      } finally {
        try { f.ws.close(); } catch { /* */ }
      }
    }

    // 4) Desfecho: esperar a cadeia voltar ao alvo.
    for (let i = 0; i < 20; i++) {
      url = await page.lerUrl();
      if (!/acesso\.gov\.br/.test(url)) break;
      await dormir(1500);
    }
    resultado.onde = url.replace(/\?.*$/, '');
    if (/acesso\.gov\.br/.test(url)) {
      const erro = await page.avaliar('document.body.innerText.match(/ERL\\d+[^\\n]*|Captcha[^\\n]*/i)?.[0]||""');
      resultado.motivo = `gov.br não liberou${erro ? `: ${erro}` : ''}`;
      await guardar('fim-govbr', await print());
    } else {
      resultado.ok = true;
      resultado.motivo = 'Login Único aceitou; cadeia voltou ao alvo';
    }
    return resultado;
  } finally {
    resultado.onde ??= (await page.lerUrl().catch(() => '')).replace(/\?.*$/, '');
    await page.close().catch(() => undefined);
    await nav.disconnect();
  }
};

const direto = import.meta.url === `file://${process.argv[1]}`;
if (direto) relogar({ porta: Number(arg('porta')), alvo: arg('alvo', 'jucees') })
  .then((r) => { console.log(JSON.stringify(r)); process.exit(r.ok ? 0 : 2); })
  .catch((e) => { console.log(JSON.stringify({ ok: false, motivo: e.message })); process.exit(1); });
