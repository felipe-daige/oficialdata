/**
 * Piloto do login do PJe TJES: depois que a verificação humana da AWS WAF é vencida, leva o fluxo
 * até o fim sozinho — clica "Certificado digital" (o PJe Office assina), e o vigia de 2FA cuida do
 * TOTP.
 *
 * 🔴 Clique é `Input.dispatchMouseEvent` (mouse de verdade), nunca `element.click()`: o PJe é SPA
 * Seam e o clique sintético não submete ([[project-pje-office-protocolo-local]]).
 *
 * Guarda de ESTADO, não de tempo: só clica de novo se a URL mudou ou passaram 90 s, para não
 * disparar uma fila de assinaturas no agente.
 */
import { cdp, aval, reatar, dorme } from '/estado/pje-cdp.mjs';

const log = (...a) => console.log(new Date().toISOString(), ...a);

const LEITURA = `JSON.stringify({
  url: location.href,
  titulo: document.title,
  desafio: /confirmar que você é humano|Human Verification/i.test(document.body ? document.body.innerText : ''),
  // 🔴 URL nao prova nada: painel_usuario/listView.seam responde a PAGINA 404 do PJe quando nao
  // ha sessao, e ela e estilizada como a inicial. Logado = tem Sair e nao e 404 nem WAF.
  logado: /\\bSair\\b/.test(document.body ? document.body.innerText : '')
    && ![...document.forms].some((f) => /404\\.seam/.test(f.getAttribute('action') || ''))
    && !/confirmar que você é humano|Human Verification/i.test(document.body ? document.body.innerText : ''),
  cert: (() => {
    const alvo = [...document.querySelectorAll('a, button, input[type=submit], input[type=button], div[role=button]')]
      .find((e) => /certificado digital/i.test((e.innerText || e.value || '').trim()));
    if (!alvo) return null;
    const r = alvo.getBoundingClientRect();
    if (!r.width || !r.height) return null;
    return { x: Math.round(r.x + r.width / 2), y: Math.round(r.y + r.height / 2), t: (alvo.innerText || alvo.value || '').trim().slice(0, 40) };
  })()
})`;

const clicar = async (x, y) => {
  await cdp('Input.dispatchMouseEvent', { type: 'mouseMoved', x, y });
  await cdp('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button: 'left', clickCount: 1 });
  await cdp('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y, button: 'left', clickCount: 1 });
};

let ultimoClique = 0;
let urlDoClique = '';

log('piloto no ar (pela ponte CDP)');

for (;;) {
  try {
    const e = JSON.parse(String(await aval(LEITURA) ?? 'null') || 'null');

    if (e?.logado) { log('🟢 LOGADO:', e.url); await dorme(60000); continue; }

    if (e?.desafio) {
      // Verificação humana da AWS WAF: passo HUMANO (VNC). O piloto só espera.
      await dorme(5000);
      continue;
    }

    if (e?.cert) {
      const agora = Date.now();
      if (e.url !== urlDoClique || agora - ultimoClique > 90000) {
        log('clicando', JSON.stringify(e.cert), 'em', e.url.slice(0, 80));
        await clicar(e.cert.x, e.cert.y);
        ultimoClique = agora;
        urlDoClique = e.url;
        await dorme(8000);
        log('depois do clique:', String(await aval('location.href')).slice(0, 120));
        continue;
      }
    }
  } catch (err) {
    const msg = err.message.slice(0, 120);
    log('ciclo falhou:', msg);
    if (/context|detached|Target|session/i.test(msg)) { try { await reatar(); } catch { /* próxima volta */ } }
  }
  await dorme(3000);
}
