// Captura tela autenticada. env: LARGURA, ALTURA, COOKIE, PRE_JS (arquivo), ESPERA
// uso: node shot2.cjs <url> <seletor|full> <saida.png>
const WebSocket = require('ws');
const http = require('http');
const fs = require('fs');

const URL_ALVO = process.argv[2];
const SELETOR = process.argv[3];
const SAIDA = process.argv[4];
const PORTA = parseInt(process.env.CDP_PORT || '9222', 10);
const LARGURA = parseInt(process.env.LARGURA || '1440', 10);
const ALTURA = parseInt(process.env.ALTURA || '900', 10);
const ESPERA = parseInt(process.env.ESPERA || '6000', 10);

const getJSON = (path) => new Promise((ok, err) => {
    http.get({ host: '127.0.0.1', port: PORTA, path }, (res) => {
        let b = '';
        res.on('data', (c) => { b += c; });
        res.on('end', () => { try { ok(JSON.parse(b)); } catch (e) { err(e); } });
    }).on('error', err);
});

(async () => {
    let alvos = [];
    for (let i = 0; i < 40; i++) {
        try { alvos = await getJSON('/json/list'); if (alvos.length) break; } catch (e) { /* subindo */ }
        await new Promise((r) => setTimeout(r, 250));
    }
    const pagina = alvos.find((t) => t.type === 'page');
    if (!pagina) { console.error('sem página'); process.exit(1); }

    const ws = new WebSocket(pagina.webSocketDebuggerUrl, { perMessageDeflate: false });
    let id = 0;
    const pendentes = new Map();
    const enviar = (method, params = {}) => new Promise((ok) => {
        const meu = ++id;
        pendentes.set(meu, ok);
        ws.send(JSON.stringify({ id: meu, method, params }));
    });
    ws.on('message', (raw) => {
        const msg = JSON.parse(raw);
        if (msg.id && pendentes.has(msg.id)) { pendentes.get(msg.id)(msg.result); pendentes.delete(msg.id); }
    });

    await new Promise((r) => ws.on('open', r));
    await enviar('Page.enable');
    await enviar('Runtime.enable');
    await enviar('Network.enable');

    if (process.env.COOKIE) {
        await enviar('Network.setCookie', {
            name: 'oficialdata-session',
            value: process.env.COOKIE,
            domain: 'oficialdata.com.br',
            path: '/',
            httpOnly: true,
            secure: true,
        });
    }

    await enviar('Emulation.setDeviceMetricsOverride', {
        width: LARGURA, height: ALTURA, deviceScaleFactor: 2, mobile: LARGURA < 700,
    });
    await enviar('Page.navigate', { url: URL_ALVO });
    await new Promise((r) => setTimeout(r, ESPERA));

    for (const arq of (process.env.PRE_JS || '').split(',').filter(Boolean)) {
        const r0 = await enviar('Runtime.evaluate', {
            expression: fs.readFileSync(arq, 'utf8'),
            awaitPromise: true, returnByValue: true, userGesture: true,
        });
        if (r0.exceptionDetails) console.log(arq + ' erro: ' + (r0.exceptionDetails.exception?.description || r0.exceptionDetails.text));
        else if (r0.result && r0.result.value) console.log(arq + ': ' + JSON.stringify(r0.result.value).slice(0, 800));
        await new Promise((r) => setTimeout(r, 500));
    }

    let clip = null;
    if (process.env.CLIP) {
        const [x, y, w, h] = process.env.CLIP.split(',').map(Number);
        clip = { x, y, width: w, height: h, scale: 1 };
    } else if (SELETOR !== 'full') {
        const r = await enviar('Runtime.evaluate', {
            expression: `(()=>{const e=document.querySelector(${JSON.stringify(SELETOR)});if(!e)return null;const b=e.getBoundingClientRect();return {x:b.x+scrollX,y:b.y+scrollY,width:b.width,height:b.height};})()`,
            returnByValue: true,
        });
        clip = r.result.value;
        if (!clip) { console.error('seletor não encontrado: ' + SELETOR); process.exit(1); }
        clip.scale = 1;
    }

    const formato = process.env.FORMATO || 'png';
    const shot = await enviar('Page.captureScreenshot', {
        format: formato,
        ...(formato === 'png' ? {} : { quality: parseInt(process.env.QUALIDADE || '90', 10) }),
        captureBeyondViewport: true,
        ...(clip ? { clip } : {}),
    });
    fs.writeFileSync(SAIDA, Buffer.from(shot.data, 'base64'));
    console.log('ok ' + SAIDA + (clip ? ` ${Math.round(clip.width)}x${Math.round(clip.height)}` : ''));
    ws.close();
    process.exit(0);
})();
