// Sessão sem intervenção (17/11/2026): clique em "Permitir" pela tela e relogin pelo certificado.
import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, readFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { acharBotaoPermitir, paraPng, mapaDeTeclas, TECLAS } from '../ferramentas/x11-toque.mjs';
import { freioRelogin, criarReloginComFreio, entrarPeloCertificado } from '../ferramentas/govbr-relogar-certificado.mjs';
import { conectarPorPerfil } from '../ferramentas/cdp-browser-ws.mjs';
import { proximoPasso } from '../ferramentas/govbr-manter.mjs';

/** Tela 400x300 escurecida, com a caixa branca do diálogo e as pílulas pedidas. */
const tela = ({ pilulas = [[230, 200, 70, 34], [308, 200, 70, 34]], cantoBranco = false, caixa = true } = {}) => {
  const w = 400, h = 300, bgrx = Buffer.alloc(w * h * 4);
  const pintar = (x0, y0, lw, lh, [r, g, b]) => { for (let y = y0; y < y0 + lh; y++) for (let x = x0; x < x0 + lw; x++) { const i = (y * w + x) * 4; bgrx[i] = b; bgrx[i + 1] = g; bgrx[i + 2] = r; } };
  pintar(0, 0, w, h, [102, 102, 102]);
  if (caixa) pintar(100, 60, 300 - 0, 200, [255, 255, 255]);
  for (const p of pilulas) pintar(...p, [211, 227, 253]);
  if (cantoBranco) pintar(0, 0, 10, 10, [255, 255, 255]);
  return { w, h, bgrx };
};

test('acha "Permitir" como a pílula da DIREITA, nunca "Cancelar"', () => {
  const b = acharBotaoPermitir(tela());
  assert.equal(b.x, 343);
  assert.equal(b.y, 217);
});

test('na dúvida não clica: uma pílula só, três, fora da caixa branca ou tela não escurecida', () => {
  assert.equal(acharBotaoPermitir(tela({ pilulas: [[308, 200, 70, 34]] })), null);
  assert.equal(acharBotaoPermitir(tela({ pilulas: [[150, 200, 70, 34], [230, 200, 70, 34], [308, 200, 70, 34]] })), null);
  assert.equal(acharBotaoPermitir(tela({ caixa: false })), null);
  assert.equal(acharBotaoPermitir(tela({ cantoBranco: true })), null);
  assert.equal(acharBotaoPermitir(tela({ pilulas: [[120, 100, 70, 34], [308, 200, 70, 34]] })), null);
  assert.equal(acharBotaoPermitir(tela({ pilulas: [] })), null);
});

test('mapa do teclado: keysym sem Shift na coluna 0, com Shift na coluna 1, primeiro keycode vence', () => {
  // GetKeyboardMapping de 4 keycodes a partir do 10, 3 keysyms por keycode (o terceiro é ignorado).
  const porCodigo = 3, linhas = [[0x31, 0x21, 0], [0x61, 0x41, 0], [TECLAS.ctrl, 0, 0], [0x31, 0, 0]];
  const r = Buffer.alloc(32 + linhas.length * porCodigo * 4);
  r[0] = 1; r[1] = porCodigo;
  linhas.flat().forEach((ks, i) => r.writeUInt32LE(ks, 32 + i * 4));
  const m = mapaDeTeclas(r, 10, linhas.length);
  assert.deepEqual(m.get(0x31), { codigo: 10, shift: false }, '"1" no keycode 10, não no 13');
  assert.deepEqual(m.get(0x61), { codigo: 11, shift: false });
  assert.deepEqual(m.get(0x41), { codigo: 11, shift: true }, '"A" é Shift + a');
  assert.deepEqual(m.get(TECLAS.ctrl), { codigo: 12, shift: false });
  assert.equal(m.has(0), false);
});

test('PNG sai com assinatura e dimensões certas', () => {
  const png = paraPng(tela());
  assert.equal(png.subarray(1, 4).toString(), 'PNG');
  assert.equal(png.readUInt32BE(16), 400);
  assert.equal(png.readUInt32BE(20), 300);
});

const T0 = Date.parse('2026-11-17T12:00:00Z');
const ini = (min, extra = {}) => ({ ts: new Date(T0 - min * 60000).toISOString(), fase: 'inicio', grupo: 'a', custoBrl: 0.12, ...extra });

test('freio: livro vazio libera e reserva o pior caso', () => {
  assert.deepEqual(freioRelogin([], T0, { grupo: 'a' }), { pode: true, motivo: null, gastoBrl: 0, reservaBrl: 0.12 });
});

test('freio: intervalo e limite diário contam por navegador; o gasto é um só', () => {
  assert.equal(freioRelogin([ini(10)], T0, { grupo: 'a' }).motivo, 'INTERVALO_MINIMO');
  assert.equal(freioRelogin([ini(10)], T0, { grupo: 'b' }).pode, true);
  const seis = [40, 80, 120, 160, 200, 240].map((m) => ini(m, { custoBrl: 0 }));
  assert.equal(freioRelogin(seis, T0, { grupo: 'a' }).motivo, 'LIMITE_DIARIO');
  // 16 tentativas no pior caso = R$ 1,92; com teto de R$ 2,00 a 17ª estoura, de QUALQUER navegador.
  const caro = Array.from({ length: 16 }, (_, i) => ini(2000 + i * 100));
  assert.equal(freioRelogin(caro, T0, { grupo: 'b', tetoBrl: 2 }).motivo, 'TETO_DE_GASTO');
});

test('freio: teto padrão é R$ 40 por mês civil de São Paulo (Felipe, 07/12/2026; era 15), e vira no dia 1º', () => {
  const doMes = (ts, custoBrl) => ({ ts, fase: 'inicio', grupo: 'x', custoBrl });
  const novembro = [doMes('2026-11-02T12:00:00Z', 39.9)];
  assert.equal(freioRelogin(novembro, T0, { grupo: 'a' }).motivo, 'TETO_DE_GASTO');
  // O gasto de novembro (R$ 14,96) não trava mais.
  assert.equal(freioRelogin([doMes('2026-11-02T12:00:00Z', 14.96)], T0, { grupo: 'a' }).pode, true);
  // 31/10 às 23h de SP ainda é outubro; 01/12 às 00h30 de SP já é outro mês.
  assert.equal(freioRelogin([doMes('2026-11-01T02:00:00Z', 39.9)], T0, { grupo: 'a' }).pode, true);
  assert.equal(freioRelogin(novembro, Date.parse('2026-12-01T03:30:00Z'), { grupo: 'a' }).pode, true);
  assert.equal(freioRelogin(novembro, Date.parse('2026-12-01T02:30:00Z'), { grupo: 'a' }).motivo, 'TETO_DE_GASTO');
});

test('freio: o acerto do fim devolve o que não foi gasto', () => {
  const livro = [ini(60), { ts: new Date(T0).toISOString(), fase: 'fim', grupo: 'a', custoBrl: -0.08 }];
  assert.equal(freioRelogin(livro, T0, { grupo: 'a' }).gastoBrl, 0.04);
});

test('relogin com freio grava início e fim, e recusa a segunda tentativa seguida sem chamar o relogin', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'relogin-'));
  let chamadas = 0;
  const entrar = async ({ nav }) => { chamadas += 1; assert.equal(nav, 'NAV'); return { ok: true, rodadas: 2, custoEstimadoBrl: 0.04, motivo: 'aceito' }; };
  const relogar = criarReloginComFreio({ dir, chave2c: 'k', grupo: 'a', entrar });
  assert.equal((await relogar({}, 'pdpj', 'NAV')).ok, true);
  const segunda = await relogar({}, 'pdpj', 'NAV');
  assert.equal(segunda.motivo, 'FREIO_INTERVALO_MINIMO');
  assert.equal(chamadas, 1);
  const livro = (await readFile(join(dir, 'relogin-livro.jsonl'), 'utf8')).trim().split('\n').map((l) => JSON.parse(l));
  assert.deepEqual(livro.map((l) => l.fase), ['inicio', 'fim']);
  assert.equal(Number((livro[0].custoBrl + livro[1].custoBrl).toFixed(2)), 0.04);
});

test('relogin que explode conta o pior caso, não zero', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'relogin-'));
  const relogar = criarReloginComFreio({ dir, chave2c: 'k', entrar: async () => { throw new Error('caiu'); } });
  const r = await relogar({}, 'x');
  assert.equal(r.ok, false);
  const livro = (await readFile(join(dir, 'relogin-livro.jsonl'), 'utf8')).trim().split('\n').map((l) => JSON.parse(l));
  assert.equal(livro[0].custoBrl + livro[1].custoBrl, 0.12);
});

test('fora da tela do Login Único o relogin não clica nem chama o solver', async () => {
  let cliques = 0, solver = 0;
  const page = { avaliar: async (e) => (e === 'location.href' ? 'https://portaldeservicos.pdpj.jus.br/home' : false), clicarPonto: async () => { cliques += 1; }, foto: async () => '' };
  const r = await entrarPeloCertificado({ page, chave2c: 'k', classificarGrade: async () => { solver += 1; return []; }, evidencia: await mkdtemp(join(tmpdir(), 'ev-')) });
  assert.equal(r.ok, false);
  assert.match(r.motivo, /não está no Login Único/);
  assert.equal(cliques + solver, 0);
});

test('conexão chama o consentimento só enquanto espera, e o encerra ao abrir', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'perfil-'));
  const { writeFile } = await import('node:fs/promises');
  await writeFile(join(dir, 'DevToolsActivePort'), '9333\n/devtools/browser/abc-123');
  let pendente = null;
  class WsFalso {
    readyState = 1;
    constructor() { setTimeout(() => this.onopen?.(), 30); }
    send(t) { const m = JSON.parse(t); setTimeout(() => this.onmessage?.({ data: JSON.stringify({ id: m.id, result: {} }) }), 1); }
    close() { this.onclose?.(); }
  }
  let antes = null;
  const b = await conectarPorPerfil({ perfil: dir, WebSocketImpl: WsFalso, consentir: async (perfil, p) => { assert.equal(perfil, dir); pendente = p; antes = p(); } });
  assert.equal(antes, true);
  assert.equal(pendente(), false);
  await b.disconnect();
});

test('sem relogin ligado, parar no gov.br continua sendo queda que espera humano', () => {
  assert.deepEqual(proximoPasso({}, 'GOVBR', { broker: 0, entrada: 0, depois: 0 }, 15000), { fim: 'CAIU' });
});

test('com duas abas no Login Único, lê o desafio do iframe da PRÓPRIA aba, casado pelo src', async () => {
  const nosso = 'https://newassets.hcaptcha.com/captcha/v1/x/static/hcaptcha.html#frame=challenge&id=nosso1&host=sso.acesso.gov.br';
  const alheio = 'https://newassets.hcaptcha.com/captcha/v1/x/static/hcaptcha.html#frame=challenge&id=alheio9&host=sso.acesso.gov.br';
  let frente = 0;
  const lidos = [];
  const page = {
    bringToFront: async () => { frente += 1; },
    avaliar: async (e) => {
      if (e === 'location.href') return 'https://sso.acesso.gov.br/login?client_id=x';
      if (e === 'document.visibilityState') return 'visible';
      if (e.includes('#login-certificate') && e.startsWith('!!')) return true;
      if (e.includes('scrollIntoView')) return { x: 10, y: 10 };
      if (e.includes('frame=challenge')) return { x: 0, y: 0, w: 400, h: 600, src: nosso };
      return '';
    },
    clicarPonto: async () => undefined,
    foto: async () => '',
  };
  const nav = {
    alvos: async () => [{ type: 'iframe', targetId: 'T-ALHEIO', url: alheio }, { type: 'iframe', targetId: 'T-NOSSO', url: nosso }],
    // Primeira leitura no iframe encerra o teste: formato inesperado, sem solver.
    sessaoDeIframe: async (id) => { lidos.push(id); return { avaliar: async () => null, soltar: async () => undefined }; },
  };
  const r = await entrarPeloCertificado({ page, nav, chave2c: 'k', classificarGrade: async () => [], evidencia: await mkdtemp(join(tmpdir(), 'ev-')) });

  assert.equal(frente, 1);
  assert.deepEqual(lidos, ['T-NOSSO']);
  assert.match(r.motivo, /formato inesperado/);
});
