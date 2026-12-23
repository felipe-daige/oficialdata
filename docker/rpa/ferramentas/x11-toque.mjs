/**
 * Cliente X11 mínimo, em Node puro, para a tela virtual (Xvfb) de um Chrome de sessão humana.
 *
 * ## Por que existe
 *
 * Os Chromes que o gov.br aceita logar não têm porta de automação; cada conexão CDP nova abre o
 * diálogo "Permitir depuração remota?" na JANELA do Chrome, fora de qualquer página — CDP não o
 * alcança, e nenhuma configuração o dispensa (medido 05/11/2026). Até 17/11/2026 esse clique era
 * humano, por VNC. O Felipe pediu sessão que se mantém "sem eu precisar intervir" (17/11/2026), e
 * o clique passou a ser dado aqui: é o nosso navegador, na nossa máquina, pelo mesmo mecanismo
 * (extensão XTEST) que o x11vnc usa quando o humano clica.
 *
 * A imagem do rpa-1 não tem xdotool nem python, e recriá-la destrói os perfis confiáveis. Por isso
 * o protocolo é falado à mão, pelo soquete `/tmp/.X11-unix/X<n>`: só o que o clique precisa
 * (árvore de janelas, geometria, captura, XTEST). Nada aqui lê cookie, página ou credencial.
 *
 * Uso à mão:
 *   node x11-toque.mjs --display :90 --janelas
 *   node x11-toque.mjs --display :90 --foto /tmp/tela.png [--recorte x,y,w,h]
 *   node x11-toque.mjs --display :90 --clicar 700,450
 */
import { connect } from 'node:net';
import { deflateSync } from 'node:zlib';
import { writeFile } from 'node:fs/promises';

const pad4 = (n) => (n + 3) & ~3;

/** Teclas de controle (keysym) que o teclado da tela usa além de letras e dígitos. */
export const TECLAS = Object.freeze({ shift: 0xffe1, ctrl: 0xffe3, backspace: 0xff08 });

/**
 * Keysym → `{codigo, shift}` a partir da resposta de GetKeyboardMapping (`r[1]` keysyms por keycode,
 * lista a partir do byte 32). Coluna 0 = sem Shift, coluna 1 = com Shift; vale o primeiro keycode achado.
 */
export const mapaDeTeclas = (r, primeiro, quantos) => {
  const porCodigo = r[1];
  const mapa = new Map();
  for (let i = 0; i < quantos; i++) {
    for (let k = 0; k < Math.min(porCodigo, 2); k++) {
      const ks = r.readUInt32LE(32 + (i * porCodigo + k) * 4);
      if (ks && !mapa.has(ks)) mapa.set(ks, { codigo: primeiro + i, shift: k === 1 });
    }
  }
  return mapa;
};

export const conectarX11 = async (display, { tetoMs = 10000 } = {}) => {
  const numero = Number(String(display).replace(/^:/, '').split('.')[0]);
  if (!Number.isInteger(numero) || numero < 0 || numero > 999) throw new Error('DISPLAY inválido');
  const soquete = connect(`/tmp/.X11-unix/X${numero}`);
  let buf = Buffer.alloc(0);
  let espera = null;
  let morto = null;
  const acordar = () => { if (espera) { const e = espera; espera = null; e(); } };
  soquete.on('data', (d) => { buf = Buffer.concat([buf, d]); acordar(); });
  soquete.on('error', (e) => { morto = e; acordar(); });
  soquete.on('close', () => { morto ??= new Error('X11 fechou a conexão'); acordar(); });
  const ler = async (n) => {
    const limite = Date.now() + tetoMs;
    while (buf.length < n) {
      if (morto) throw morto;
      if (Date.now() > limite) throw new Error('X11 sem resposta');
      await new Promise((r) => { espera = r; setTimeout(r, 250).unref?.(); });
    }
    const parte = buf.subarray(0, n);
    buf = buf.subarray(n);
    return parte;
  };

  await new Promise((resolve, reject) => { soquete.once('connect', resolve); soquete.once('error', reject); });
  // Xvfb sem `-auth`: conexão local sem cookie. Ordem de bytes little-endian ('l').
  const ola = Buffer.alloc(12);
  ola.write('l', 0); ola.writeUInt16LE(11, 2);
  soquete.write(ola);
  const cab = await ler(8);
  if (cab[0] !== 1) throw new Error('X11 recusou a conexão');
  const corpo = await ler(cab.readUInt16LE(6) * 4);
  const vendedor = corpo.readUInt16LE(16);
  const formatos = corpo[21];
  const tela = 32 + pad4(vendedor) + formatos * 8;
  const [menorTecla, maiorTecla] = [corpo[26], corpo[27]];
  const raiz = corpo.readUInt32LE(tela);
  const largura = corpo.readUInt16LE(tela + 20);
  const altura = corpo.readUInt16LE(tela + 22);

  /** Próxima RESPOSTA; eventos e erros (32 bytes) no caminho são descartados ou viram exceção. */
  const resposta = async () => {
    for (;;) {
      const h = await ler(32);
      if (h[0] === 1) return Buffer.concat([h, await ler(h.readUInt32LE(4) * 4)]);
      if (h[0] === 0) throw Object.assign(new Error(`Erro X11 ${h[1]}`), { codigoX11: h[1] });
    }
  };
  const pedido = (opcode, dado, corpoPedido = Buffer.alloc(0)) => {
    const total = pad4(4 + corpoPedido.length);
    const b = Buffer.alloc(total);
    b[0] = opcode; b[1] = dado; b.writeUInt16LE(total / 4, 2);
    corpoPedido.copy(b, 4);
    soquete.write(b);
  };
  const u32 = (...valores) => { const b = Buffer.alloc(valores.length * 4); valores.forEach((v, i) => b.writeUInt32LE(v >>> 0, i * 4)); return b; };
  const sincronizar = async () => { pedido(43, 0); await resposta(); }; // GetInputFocus

  const extensao = async (nome) => {
    const n = Buffer.from(nome, 'latin1');
    const c = Buffer.alloc(4 + pad4(n.length));
    c.writeUInt16LE(n.length, 0); n.copy(c, 4);
    pedido(98, 0, c);
    const r = await resposta();
    return r[8] ? r[9] : null;
  };
  let xtest;
  let teclado = null;
  const prontoXtest = async () => {
    xtest ??= await extensao('XTEST');
    if (!xtest) throw new Error('Xvfb sem XTEST');
  };
  /** KeyPress (2) ou KeyRelease (3) real, pelo XTEST. */
  const tecla = async (tipo, codigo) => {
    const c = Buffer.alloc(32);
    c[0] = tipo; c[1] = codigo;
    pedido(xtest, 2, c);
    await sincronizar();
  };
  const codigoDe = async (keysym) => {
    if (!teclado) {
      pedido(101, 0, Buffer.from([menorTecla, maiorTecla - menorTecla + 1, 0, 0])); // GetKeyboardMapping
      teclado = mapaDeTeclas(await resposta(), menorTecla, maiorTecla - menorTecla + 1);
    }
    const t = teclado.get(keysym);
    if (!t) throw new Error('TECLA_AUSENTE');
    return t;
  };
  const pausa = (a, b) => new Promise((r) => setTimeout(r, a + Math.random() * (b - a)));

  const x = {
    raiz, largura, altura,
    /** Janelas de topo MAPEADAS, na ordem de empilhamento (a última está por cima). */
    async janelas() {
      pedido(15, 0, u32(raiz)); // QueryTree
      const r = await resposta();
      const n = r.readUInt16LE(16);
      const saida = [];
      for (let i = 0; i < n; i++) {
        const id = r.readUInt32LE(32 + i * 4);
        try {
          pedido(3, 0, u32(id)); // GetWindowAttributes
          const a = await resposta();
          if (a[26] !== 2) continue; // 2 = Viewable
          pedido(14, 0, u32(id)); // GetGeometry
          const g = await resposta();
          saida.push({ id, x: g.readInt16LE(12), y: g.readInt16LE(14), w: g.readUInt16LE(16), h: g.readUInt16LE(18), semGerente: a[27] === 1 });
        } catch (e) {
          if (!e.codigoX11) throw e; // janela sumiu entre listar e ler: segue.
        }
      }
      return saida;
    },
    /** Pixels da tela (ou de um recorte): `{ w, h, bgrx }`, 4 bytes por pixel. */
    async pixels(recorte = null) {
      const r = recorte ?? { x: 0, y: 0, w: largura, h: altura };
      const c = Buffer.alloc(16);
      c.writeUInt32LE(raiz, 0); c.writeInt16LE(r.x, 4); c.writeInt16LE(r.y, 6);
      c.writeUInt16LE(r.w, 8); c.writeUInt16LE(r.h, 10); c.writeUInt32LE(0xffffffff, 12);
      pedido(73, 2, c); // GetImage, ZPixmap
      const resp = await resposta();
      return { w: r.w, h: r.h, bgrx: resp.subarray(32, 32 + r.w * r.h * 4) };
    },
    async foto(recorte = null) { return paraPng(await x.pixels(recorte)); },
    /** Clique esquerdo real (XTEST) em coordenada da TELA, com a pausa humana entre os eventos. */
    async clicar(px, py) {
      if (!Number.isInteger(px) || !Number.isInteger(py) || px < 0 || py < 0 || px >= largura || py >= altura) throw new Error('PONTO_FORA_DA_TELA');
      xtest ??= await extensao('XTEST');
      if (!xtest) throw new Error('Xvfb sem XTEST');
      const falso = (tipo, detalhe, rx = 0, ry = 0) => {
        const c = Buffer.alloc(32);
        c[0] = tipo; c[1] = detalhe; c.writeInt16LE(rx, 20); c.writeInt16LE(ry, 22);
        pedido(xtest, 2, c); // XTestFakeInput
      };
      falso(6, 0, px, py); await sincronizar(); // MotionNotify absoluto
      await new Promise((r) => setTimeout(r, 120 + Math.random() * 120));
      falso(4, 1); await sincronizar(); // ButtonPress, botão 1
      await new Promise((r) => setTimeout(r, 50 + Math.random() * 60));
      falso(5, 1); await sincronizar(); // ButtonRelease
    },
    /** Só move o ponteiro. Botão sob o ponteiro muda de cor (hover) e engana o detector. */
    async mover(px, py) {
      xtest ??= await extensao('XTEST');
      if (!xtest) throw new Error('Xvfb sem XTEST');
      const c = Buffer.alloc(32);
      c[0] = 6; c.writeInt16LE(px, 20); c.writeInt16LE(py, 22);
      pedido(xtest, 2, c);
      await sincronizar();
    },
    /** Rodinha real (XTEST): botão 5 desce, 4 sobe, um evento por "dente", com pausa entre eles. */
    async rolar(cliques) {
      if (!Number.isInteger(cliques) || cliques === 0 || Math.abs(cliques) > 20) throw new Error('ROLAGEM_INVALIDA');
      xtest ??= await extensao('XTEST');
      if (!xtest) throw new Error('Xvfb sem XTEST');
      const botao = cliques > 0 ? 5 : 4;
      for (let i = 0; i < Math.abs(cliques); i++) {
        for (const tipo of [4, 5]) { // ButtonPress, ButtonRelease
          const c = Buffer.alloc(32);
          c[0] = tipo; c[1] = botao;
          pedido(xtest, 2, c);
          await sincronizar();
          await new Promise((r) => setTimeout(r, tipo === 4 ? 30 + Math.random() * 40 : 80 + Math.random() * 120));
        }
      }
    },
    /**
     * Digita letras e dígitos pelo teclado da máquina (XTEST, o caminho do x11vnc), no campo com foco.
     * `substituir` dá Ctrl+A antes, e o texto toma o lugar do que houver. Ritmo de gente entre as teclas.
     */
    async digitar(texto, { substituir = false } = {}) {
      const s = String(texto ?? '');
      if (!/^[A-Za-z0-9]*$/.test(s)) throw new Error('TEXTO_INVALIDO');
      await prontoXtest();
      if (substituir) {
        const ctrl = await codigoDe(TECLAS.ctrl);
        const a = await codigoDe(0x61);
        await tecla(2, ctrl.codigo); await pausa(60, 120);
        await tecla(2, a.codigo); await pausa(40, 90);
        await tecla(3, a.codigo); await pausa(30, 70);
        await tecla(3, ctrl.codigo); await pausa(150, 300);
      }
      for (const c of s) {
        const t = await codigoDe(c.charCodeAt(0)); // letras e dígitos ASCII: keysym = código do caractere
        const shift = t.shift ? await codigoDe(TECLAS.shift) : null;
        if (shift) { await tecla(2, shift.codigo); await pausa(40, 80); }
        await tecla(2, t.codigo); await pausa(30, 70);
        await tecla(3, t.codigo);
        if (shift) { await pausa(20, 50); await tecla(3, shift.codigo); }
        await pausa(80, 200);
      }
    },
    async fechar() { soquete.destroy(); },
  };
  return x;
};

const TABELA_CRC = Array.from({ length: 256 }, (_, n) => { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; return c >>> 0; });
const crc32 = (b) => { let c = 0xffffffff; for (const v of b) c = TABELA_CRC[(c ^ v) & 0xff] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; };

/** PNG RGB de 8 bits a partir do ZPixmap de 32 bits (BGRX) do Xvfb. */
export const paraPng = ({ w, h, bgrx }) => {
  const cru = Buffer.alloc(h * (1 + w * 3));
  for (let y = 0, o = 0, i = 0; y < h; y++) {
    cru[o++] = 0;
    for (let k = 0; k < w; k++, i += 4) { cru[o++] = bgrx[i + 2]; cru[o++] = bgrx[i + 1]; cru[o++] = bgrx[i]; }
  }
  const bloco = (tipo, dado) => {
    const t = Buffer.concat([Buffer.from(tipo, 'latin1'), dado]);
    const b = Buffer.alloc(8 + dado.length + 4);
    b.writeUInt32BE(dado.length, 0); t.copy(b, 4); b.writeUInt32BE(crc32(t), 8 + dado.length);
    return b;
  };
  const ihdr = Buffer.alloc(13);
  ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 2;
  return Buffer.concat([Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]), bloco('IHDR', ihdr), bloco('IDAT', deflateSync(cru)), bloco('IEND', Buffer.alloc(0))]);
};

/**
 * Acha o botão "Permitir" do diálogo de depuração remota numa captura da tela. Puro.
 *
 * O diálogo é desenhado DENTRO da janela do Chrome (não é janela X própria), então a única forma
 * de achá-lo é pelos pixels. Assinatura medida em 17/11/2026 (Chrome 153, tema claro): a tela
 * inteira escurece atrás de uma caixa branca, e os dois botões da direita ("Cancelar", que nasce
 * com o foco, e "Permitir") são pílulas de preenchimento azul-claro `#D3E3FD`. Com a tela
 * escurecida, essa cor não existe em nenhum outro lugar. "Permitir" é a pílula mais à DIREITA.
 *
 * Devolve o centro em coordenada de tela, ou `null` se a assinatura não fechar inteira — na
 * dúvida não clica: errar aqui é clicar "Cancelar" ou numa página.
 */
export const acharBotaoPermitir = ({ w, h, bgrx }) => {
  const cor = (x, y) => { const i = (y * w + x) * 4; return [bgrx[i + 2], bgrx[i + 1], bgrx[i]]; };
  const pilula = (x, y) => { const [r, g, b] = cor(x, y); return Math.abs(r - 211) <= 6 && Math.abs(g - 227) <= 6 && Math.abs(b - 253) <= 4; };
  const branco = (x, y) => x >= 0 && y >= 0 && x < w && y < h && cor(x, y).every((c) => c >= 252);
  // Componentes: trechos horizontais da cor, costurados com a linha de cima quando se sobrepõem.
  const caixas = [];
  let acima = [];
  for (let y = 0; y < h; y++) {
    const linha = [];
    for (let x = 0; x < w; x++) {
      if (!pilula(x, y)) continue;
      const x0 = x;
      while (x < w && pilula(x, y)) x++;
      if (x - x0 < 4) continue;
      const trecho = { x0, x1: x - 1, caixa: null };
      for (const a of acima) {
        if (a.x1 < trecho.x0 || a.x0 > trecho.x1) continue;
        if (!trecho.caixa) trecho.caixa = a.caixa;
        else if (trecho.caixa !== a.caixa) { // duas colunas (ao lado do texto) se reencontram
          const velha = a.caixa;
          trecho.caixa.x0 = Math.min(trecho.caixa.x0, velha.x0); trecho.caixa.x1 = Math.max(trecho.caixa.x1, velha.x1);
          trecho.caixa.y0 = Math.min(trecho.caixa.y0, velha.y0); trecho.caixa.area += velha.area; velha.morta = true;
          for (const t of [...acima, ...linha]) if (t.caixa === velha) t.caixa = trecho.caixa;
        }
      }
      if (!trecho.caixa) { trecho.caixa = { x0, x1: x - 1, y0: y, y1: y, area: 0 }; caixas.push(trecho.caixa); }
      const c = trecho.caixa;
      c.x0 = Math.min(c.x0, x0); c.x1 = Math.max(c.x1, x - 1); c.y1 = y; c.area += x - x0;
      linha.push(trecho);
    }
    acima = linha;
  }
  const pilulas = caixas.filter((c) => !c.morta).map((c) => ({ ...c, w: c.x1 - c.x0 + 1, h: c.y1 - c.y0 + 1 }))
    .filter((c) => c.w >= 60 && c.w <= 220 && c.h >= 28 && c.h <= 56 && c.area / (c.w * c.h) >= 0.6)
    .sort((a, b) => a.x0 - b.x0);
  if (pilulas.length !== 2) return null;
  const [cancelar, permitir] = pilulas;
  // Lado a lado, mesma altura, e as duas sobre a caixa branca do diálogo.
  if (Math.abs(cancelar.y0 - permitir.y0) > 6 || permitir.x0 - cancelar.x1 > 40 || permitir.x0 <= cancelar.x1) return null;
  const cx = Math.round((permitir.x0 + permitir.x1) / 2), cy = Math.round((permitir.y0 + permitir.y1) / 2);
  if (!branco(cx, permitir.y0 - 14) || !branco(cancelar.x0 - 20, cy) || !branco(cx, permitir.y1 + 12)) return null;
  // O resto da tela está escurecido: nenhum canto é branco puro.
  if ([[3, 3], [w - 4, 3], [3, h - 4], [w - 4, h - 4]].some(([x, y]) => branco(x, y))) return null;
  return { x: cx, y: cy, pilulas };
};

/**
 * Clica "Permitir" enquanto `pendente()` for verdadeiro — isto é, enquanto a conexão CDP que NÓS
 * abrimos espera o consentimento. Não é um vigia solto: sem conexão nossa pendente, não clica.
 *
 * O diálogo de uma conexão que já desistiu continua na tela por até 180 s e segura o da seguinte;
 * por isso o laço clica quantas vezes achar o botão, com o ponteiro estacionado fora dele entre
 * uma leitura e outra (medido 17/11/2026: o hover muda a cor e a segunda leitura não o via).
 * @returns {Promise<number>} quantos cliques deu.
 */
export const permitirDepuracao = async (display, pendente, { tetoMs = 175000, passoMs = 1200, log = () => {} } = {}) => {
  const x = await conectarX11(display);
  let cliques = 0;
  try {
    const limite = Date.now() + tetoMs;
    while (pendente() && Date.now() < limite) {
      await x.mover(2, x.altura - 2);
      await new Promise((r) => setTimeout(r, passoMs));
      if (!pendente()) break;
      const botao = acharBotaoPermitir(await x.pixels());
      if (!botao) continue;
      await x.clicar(botao.x, botao.y);
      cliques += 1;
      log(`clique ${cliques} em "Permitir" (${botao.x},${botao.y})`);
    }
    await x.mover(2, x.altura - 2).catch(() => undefined);
  } finally { await x.fechar(); }
  return cliques;
};

/** DISPLAY do Chrome dono de um perfil, lido do ambiente do próprio processo. `null` se não achar. */
export const displayDoPerfil = async (perfil, proc = '/proc') => {
  const { readdir, readFile } = await import('node:fs/promises');
  for (const pid of await readdir(proc)) {
    if (!/^\d+$/.test(pid)) continue;
    const argv = (await readFile(`${proc}/${pid}/cmdline`, 'utf8').catch(() => '')).split('\0');
    if (!/(google-chrome|\/chrome)$/.test(argv[0] ?? '') || !argv.includes(`--user-data-dir=${perfil}`) || argv.some((v) => v.startsWith('--type='))) continue;
    const env = (await readFile(`${proc}/${pid}/environ`, 'utf8').catch(() => '')).split('\0');
    const d = env.find((v) => v.startsWith('DISPLAY='))?.slice(8);
    if (d && /^:\d{1,3}$/.test(d)) return d;
  }
  return null;
};

const direto = import.meta.url === `file://${process.argv[1]}`;
if (direto) {
  const arg = (n) => { const i = process.argv.indexOf(`--${n}`); return i > 0 ? process.argv[i + 1] : null; };
  const x = await conectarX11(arg('display') ?? process.env.DISPLAY);
  try {
    if (process.argv.includes('--janelas')) console.log(JSON.stringify({ tela: [x.largura, x.altura], janelas: await x.janelas() }));
    if (arg('foto')) {
      const r = arg('recorte')?.split(',').map(Number);
      await writeFile(arg('foto'), await x.foto(r ? { x: r[0], y: r[1], w: r[2], h: r[3] } : null));
    }
    if (process.argv.includes('--achar-permitir')) console.log(JSON.stringify(acharBotaoPermitir(await x.pixels())));
    if (arg('clicar')) { const [px, py] = arg('clicar').split(',').map(Number); await x.clicar(px, py); console.log('clicado'); }
  } finally { await x.fechar(); }
}
