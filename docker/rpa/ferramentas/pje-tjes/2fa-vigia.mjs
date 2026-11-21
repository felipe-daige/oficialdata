/**
 * Vigia do login do PJe TJES: conclui o cadastro do TOTP e preenche o código nos logins seguintes.
 *
 * 🔴 Existe porque o Keycloak EXPIRA o fluxo (`Você demorou muito para entrar`) — na primeira
 * tentativa (06/11/2026) o segredo foi lido mas o cadastro morreu pela demora entre ler e submeter.
 * Aqui o ciclo é de 2 s, então ler → calcular → submeter acontece junto.
 *
 * Fala pela ponte CDP (/estado/cdp-ponte.mjs), nunca por WebSocket próprio: conexão nova ao Chrome
 * pede o clique de "Permitir a depuração remota?".
 *
 * O segredo fica em `/estado/totp-secret.txt` e é o MESMO que vai para o celular do dono: TOTP é
 * calculável, ao contrário de SMS e push — é o que torna o relogin autônomo.
 */
import { readFileSync, writeFileSync, existsSync, renameSync } from 'node:fs';
import { createHmac } from 'node:crypto';
import { aval, reatar, dorme } from '/estado/pje-cdp.mjs';

const ARQ_SEGREDO = '/estado/totp-secret.txt';
const ARQ_URI = '/estado/totp-otpauth.txt';
const CONTA = process.env.TOTP_CONTA ?? 'PJe TJES (OficialData)';

const base32 = (s) => {
  const abc = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const c of s.replace(/=+$/, '').replace(/\s+/g, '').toUpperCase()) {
    const i = abc.indexOf(c);
    if (i >= 0) bits += i.toString(2).padStart(5, '0');
  }
  const bytes = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(bytes);
};

// 🔴 O `input[name=totpSecret]` do Keycloak é o segredo CRU (20 caracteres ASCII; a chave do HMAC são
// os bytes UTF-8 dele), não base32 — o QR e os apps recebem `base32(cru)`. Decodificar o cru como
// base32 deu "Código inválido" em loop no cadastro de 21/11/2026. Guardamos e calculamos sempre pelo
// base32 codificado aqui.
const paraBase32 = (cru) => {
  const abc = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const b of Buffer.from(cru, 'utf8')) bits += b.toString(2).padStart(8, '0');
  let out = '';
  for (let i = 0; i < bits.length; i += 5) out += abc[parseInt(bits.slice(i, i + 5).padEnd(5, '0'), 2)];
  return out;
};

const totp = (segredo, t = Date.now()) => {
  const contador = Math.floor(t / 1000 / 30);
  const buf = Buffer.alloc(8);
  buf.writeUInt32BE(Math.floor(contador / 2 ** 32), 0);
  buf.writeUInt32BE(contador >>> 0, 4);
  const h = createHmac('sha1', base32(segredo)).update(buf).digest();
  const o = h[h.length - 1] & 0x0f;
  const n = ((h[o] & 0x7f) << 24) | (h[o + 1] << 16) | (h[o + 2] << 8) | h[o + 3];
  return String(n % 1e6).padStart(6, '0');
};

const guardar = (arquivo, conteudo) => {
  writeFileSync(arquivo + '.tmp', conteudo);
  renameSync(arquivo + '.tmp', arquivo);
};

const log = (...a) => console.log(new Date().toISOString(), ...a);

const LEITURA = `JSON.stringify({
  url: location.href,
  titulo: document.title,
  segredo: (document.querySelector('input[name=totpSecret]') || {}).value || '',
  temCampoCodigo: !!document.querySelector('input[name=totp], input[name=otp], #totp'),
  logado: /painel_usuario/i.test(location.href)
})`;

log('vigia 2FA no ar (pela ponte CDP)');

for (;;) {
  try {
    const estado = JSON.parse(String(await aval(LEITURA) ?? 'null') || 'null');

    if (estado?.logado) {
      log('🟢 LOGADO:', estado.url);
      await dorme(60000);
      continue;
    }

    if (estado?.segredo) {
      const seg = paraBase32(estado.segredo.trim());
      guardar(ARQ_SEGREDO, seg);
      guardar(ARQ_URI, `otpauth://totp/${encodeURIComponent(CONTA)}?secret=${seg}&issuer=PJe&algorithm=SHA1&digits=6&period=30\n`);
      const codigo = totp(seg);
      log('cadastro de 2FA detectado; segredo guardado; código', codigo);
      const r = await aval(`(() => {
        const i = document.querySelector('input[name=totp], input[name=otp], #totp');
        if (!i) return 'sem campo';
        i.value = ${JSON.stringify(codigo)};
        i.dispatchEvent(new Event('input', { bubbles: true }));
        const nome = document.querySelector('input[name=userLabel], #userLabel');
        if (nome && !nome.value) { nome.value = 'OficialData RPA'; nome.dispatchEvent(new Event('input', { bubbles: true })); }
        const b = document.querySelector('input[name=saveTOTPBtn], #saveTOTPBtn, button[type=submit], input[type=submit]');
        if (b) { b.click(); return 'submetido'; }
        document.forms[0].submit();
        return 'form.submit';
      })()`);
      log('submissão:', r);
      await dorme(6000);
      log('pós-cadastro:', String(await aval('location.href')));
      continue;
    }

    if (estado?.temCampoCodigo && existsSync(ARQ_SEGREDO)) {
      const codigo = totp(readFileSync(ARQ_SEGREDO, 'utf8').trim());
      log('tela de código; preenchendo', codigo);
      await aval(`(() => {
        const i = document.querySelector('input[name=totp], input[name=otp], #totp');
        i.value = ${JSON.stringify(codigo)};
        i.dispatchEvent(new Event('input', { bubbles: true }));
        const b = document.querySelector('input[type=submit], button[type=submit]');
        if (b) b.click(); else document.forms[0].submit();
        return true;
      })()`);
      await dorme(6000);
      continue;
    }
  } catch (e) {
    const msg = e.message.slice(0, 120);
    log('ciclo falhou:', msg);
    if (/context|detached|Target|session/i.test(msg)) { try { await reatar(); } catch { /* próxima volta */ } }
  }
  await dorme(2000);
}
