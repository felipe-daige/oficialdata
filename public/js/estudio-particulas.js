"use strict";

// Partículas da gaveta de Adicionar e do topo da página inicial. Seguem o que a pessoa digita e cada passo da ficha.
//
//   const p = EstudioParticulas.montar(canvas); // canvas com largura 100% e altura pelo CSS
//   p.sinal({ modo, tipo, texto, nome, idades });
//   p.entregar([[x, y, raio], ...]); // leva as partículas a pontos da página, no espaço do canvas
//   p.parar();
//
// modo: idle | digitando | tipo | busca | achou | cand | ja | pronto
// tipo: cpf | cnpj | placa | imovel | telefone | email | nome
// texto: o valor digitado (digitando, e a passagem antes de ja); nome: o nome achado (achou);
// idades: até três rótulos, como "38 anos" (cand).
// A cor vem dos tokens do Estúdio. Troque a classe .compacta do contêiner antes de chamar sinal().
// O quadro só roda com o canvas na tela e a aba visível; com movimento reduzido fica a cena final parada.
(() => {
  const ICP = {
    "i-user": ["M16.0 8.0a4.0 4.0 0 1 1 -8.0 0a4.0 4.0 0 1 1 8.0 0", "M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"],
    "i-users": ["M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2", "M13.0 7.0a4.0 4.0 0 1 1 -8.0 0a4.0 4.0 0 1 1 8.0 0", "M22 21v-2a4 4 0 0 0-3-3.9", "M16 3.1a4 4 0 0 1 0 7.8"],
    "i-building": ["M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z", "M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2", "M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2", "M10 6h4", "M10 10h4", "M10 14h4", "M10 18h4"],
    "i-car": ["M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2", "M9.0 17.0a2.0 2.0 0 1 1 -4.0 0a2.0 2.0 0 1 1 4.0 0", "M9 17h6", "M19.0 17.0a2.0 2.0 0 1 1 -4.0 0a2.0 2.0 0 1 1 4.0 0"],
    "i-phone": ["M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2Z"],
    "i-mail": ["M4.0 4.0h16.0a2.0 2.0 0 0 1 2.0 2.0v12.0a2.0 2.0 0 0 1 -2.0 2.0h-16.0a2.0 2.0 0 0 1 -2.0 -2.0v-12.0a2.0 2.0 0 0 1 2.0 -2.0z", "m22 7-10 6L2 7"],
    "i-scale": ["m16 16 3-8 3 8c-.9.7-1.9 1-3 1s-2.1-.3-3-1Z", "m2 16 3-8 3 8c-.9.7-1.9 1-3 1s-2.1-.3-3-1Z", "M7 21h10", "M12 3v18", "M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"],
    "i-home": ["M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8", "M3 10a2 2 0 0 1 .7-1.5l7-6a2 2 0 0 1 2.6 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"],
    "i-file": ["M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z", "M14 2v4a2 2 0 0 0 2 2h4", "M10 13H8", "M16 17H8", "M16 13h-2"],
    "i-search": ["M19.0 11.0a8.0 8.0 0 1 1 -16.0 0a8.0 8.0 0 1 1 16.0 0", "m21 21-4.3-4.3"],
    "i-folder": ["M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.7-.9l-.8-1.2A2 2 0 0 0 7.9 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"],
    "i-bell": ["M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9", "M10.3 21a1.9 1.9 0 0 0 3.4 0"],
    "i-check": ["M20 6 9 17l-5-5"],
    "i-pin": ["M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0", "M15.0 10.0a3.0 3.0 0 1 1 -6.0 0a3.0 3.0 0 1 1 6.0 0"],
  };
  const CATS = {
    cpf: [["i-scale", "Processos"], ["i-home", "Imóveis"], ["i-car", "Veículos"], ["i-building", "Empresas"], ["i-phone", "Contatos"], ["i-file", "Dívidas"]],
    cnpj: [["i-users", "Sócios"], ["i-scale", "Processos"], ["i-file", "Protestos"], ["i-home", "Imóveis"], ["i-car", "Veículos"], ["i-pin", "Endereços"]],
    placa: [["i-user", "Dono"], ["i-file", "Débitos"], ["i-scale", "Processos"], ["i-pin", "Endereço"], ["i-phone", "Contatos"], ["i-home", "Imóveis"]],
    telefone: [["i-user", "Titular"], ["i-pin", "Endereços"], ["i-mail", "E-mails"], ["i-phone", "Outros Números"], ["i-building", "Empresas"], ["i-users", "Parentes"]],
    email: [["i-user", "Titular"], ["i-pin", "Endereços"], ["i-phone", "Telefones"], ["i-mail", "Outros E-mails"], ["i-building", "Empresas"], ["i-users", "Parentes"]],
    imovel: [["i-users", "Donos"], ["i-file", "Matrícula"], ["i-scale", "Processos"], ["i-file", "Ônus"], ["i-pin", "Endereço"], ["i-building", "Cartório"]],
    pronto: [["i-users", "Pessoas"], ["i-search", "Busca"], ["i-folder", "Casos"], ["i-bell", "Monitoramento"], ["i-file", "Relatórios"]],
  };
  CATS.nome = CATS.cpf;
  const ICONE_DO_TIPO = { cpf: "i-user", nome: "i-user", cnpj: "i-building", placa: "i-car", imovel: "i-home", telefone: "i-phone", email: "i-mail" };
  const CENAS = [["123.456.789-09", "i-user"], ["04.252.011/0001-10", "i-building"], ["ABC1D23", "i-car"], ["(11) 98765-4321", "i-phone"], ["rafael@exemplo.com", "i-mail"]];
  const MODOS = ["idle", "digitando", "tipo", "busca", "achou", "cand", "ja", "pronto"];
  const SEGUIDOS = ["tipo", "busca", "achou", "cand", "ja"];
  // Homônimos: 2 ou 3 figuras, conforme os resultados (sem idades, 3).
  const quantas = (idades) => Math.max(2, Math.min(3, idades?.length || 3));
  const colunas = (W, n) => (n === 2 ? [W * 0.33, W * 0.67] : [W * 0.2, W * 0.5, W * 0.8]);
  const ESPERA = { tipo: 1050, busca: 1000, digitando: 500 };
  const FONTE = "Archivo, system-ui, sans-serif";
  const ESCURO = '.dark, [data-theme="dark"], [data-tema="escuro"]';
  // Cores do desenho aprovado, usadas só quando o token falta.
  const PADRAO = {
    claro: { c1: [23, 85, 204], c2: [22, 82, 196], cl: [184, 200, 222], ok: [11, 106, 57], ink: [13, 34, 64], sub: [66, 89, 120], pap: [255, 255, 255] },
    escuro: { c1: [156, 194, 255], c2: [156, 194, 255], cl: [59, 86, 128], ok: [134, 227, 173], ink: [242, 247, 255], sub: [195, 209, 229], pap: [18, 31, 51] },
  };
  const TAU = 6.283;
  // Quadro alto (página inicial): letras e ícone maiores, com mais partículas. A gaveta tem até 150 px.
  const alto = (A) => A.H > 300;
  const montados = new WeakMap();
  const caminhos = {};
  const lidas = new Map();
  let leitor = null;

  const suave = (x) => (x < 0.5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2);
  // Partida e chegada mais longas que a de suave: é a curva das partículas.
  const macia = (x) => x * x * x * (x * (x * 6 - 15) + 10);
  // Quanto tempo (ms) a partícula ainda desliza no embalo que tinha ao receber um alvo novo.
  const EMBALO = 340;
  const rgba = (c, a) => "rgba(" + c[0] + "," + c[1] + "," + c[2] + "," + a + ")";
  const densidade = () => Math.min(2, window.devicePixelRatio || 1);
  const p2 = (nome) => caminhos[nome] || (caminhos[nome] = ICP[nome].map((d) => new Path2D(d)));

  // Aceita qualquer cor do CSS (hex, nome, rgb) e devolve [r, g, b].
  function cor(valor) {
    valor = (valor || "").trim();
    if (!valor) return null;
    if (lidas.has(valor)) return lidas.get(valor);
    leitor = leitor || document.createElement("canvas").getContext("2d");
    leitor.fillStyle = "#010203";
    leitor.fillStyle = valor;
    const f = String(leitor.fillStyle);
    let rgb = null;
    if (f[0] === "#") {
      const n = parseInt(f.slice(1, 7), 16);
      rgb = [(n >> 16) & 255, (n >> 8) & 255, n & 255];
    } else {
      const m = f.match(/[\d.]+/g);
      if (m && m.length >= 3) rgb = m.slice(0, 3).map((x) => Math.round(Number(x)));
    }
    if (f === "#010203" && valor.toLowerCase() !== "#010203") rgb = null;
    lidas.set(valor, rgb);
    return rgb;
  }

  function token(estilo, nomes) {
    for (const nome of nomes) {
      const c = cor(estilo.getPropertyValue(nome));
      if (c) return c;
    }
    return null;
  }

  // O tema pode estar fora da árvore isolada do catálogo.
  function escuroEm(el) {
    for (let no = el; no; no = no.getRootNode?.().host || null) {
      if (no.closest?.(ESCURO)) return true;
    }
    return false;
  }

  function desenharIcone(c, nome, cx, cy, s, lw) {
    c.save();
    c.translate(cx - 12 * s, cy - 12 * s);
    c.scale(s, s);
    c.lineWidth = lw || 2.2;
    c.lineCap = "round";
    c.lineJoin = "round";
    c.strokeStyle = "#000";
    p2(nome).forEach((d) => c.stroke(d));
    c.restore();
  }

  class Particulas {
    constructor(cv) {
      this.cv = cv;
      this.A = null;
      this.raf = 0;
      this.M = null;
      this.desvio = 0;
      this.pausa = 0;
      this.naTela = true;
      this.ultimo = { modo: "idle" };
      this.quadro = (ts) => {
        this.raf = 0;
        if (!this.A) return;
        this.passo(ts - this.desvio);
        this.ligar();
      };
      this.mover = (ev) => {
        const r = cv.getBoundingClientRect(), k = cv.offsetWidth / (r.width || 1);
        this.M = [(ev.clientX - r.left) * k, (ev.clientY - r.top) * k];
      };
      this.sair = () => {
        this.M = null;
      };
      this.aoVer = () => (this.visivel() ? this.ligar() : this.desligar());
      this.aoMovimento = () => {
        if (!this.A) return;
        this.desligar();
        this.A.parado = !!this.mq?.matches;
        this.A.chave = "";
        this.aplicar();
        if (!this.A.parado) this.ligar();
      };
      cv.addEventListener("pointermove", this.mover);
      cv.addEventListener("pointerleave", this.sair);
      cv.addEventListener("pointercancel", this.sair);
      document.addEventListener("visibilitychange", this.aoVer);
      this.iniciar();
      if (typeof IntersectionObserver === "function") {
        this.io = new IntersectionObserver((itens) => {
          this.naTela = itens[itens.length - 1].isIntersecting;
          this.aoVer();
        });
        this.io.observe(cv);
      }
      if (typeof ResizeObserver === "function") {
        this.ro = new ResizeObserver(() => {
          if (this.A && this.tamanho()) this.aplicar();
        });
        this.ro.observe(cv);
      }
      this.mq = typeof matchMedia === "function" ? matchMedia("(prefers-reduced-motion: reduce)") : null;
      this.mq?.addEventListener?.("change", this.aoMovimento);
      this.aoMovimento();
    }

    // Relógio que para junto com o quadro: ao voltar, a cena continua de onde estava.
    relogio() {
      return (this.pausa || performance.now()) - this.desvio;
    }

    visivel() {
      return this.naTela && !document.hidden;
    }

    ligar() {
      const A = this.A;
      if (this.raf || !A || A.parado || !this.visivel()) return;
      if (this.pausa) {
        this.desvio += performance.now() - this.pausa;
        this.pausa = 0;
      }
      this.raf = requestAnimationFrame(this.quadro);
    }

    desligar() {
      if (this.raf) cancelAnimationFrame(this.raf);
      this.raf = 0;
      if (!this.pausa) this.pausa = performance.now();
    }

    sinal(estado) {
      if (!this.A) return;
      this.ultimo = { ...(estado || {}) };
      this.aplicar();
    }

    // Fim da cena na página inicial: cada partícula pousa num dos pontos, espalhada dentro do raio dele.
    entregar(pontos) {
      const A = this.A;
      if (!A || !pontos.length) return;
      A.modo = "entrega";
      A.q = null;
      A.nosIc = null;
      A.ligT = A.rotT = 0;
      this.ir(A.ps.map((_, i) => {
        const [x, y, raio] = pontos[i % pontos.length], a = Math.random() * TAU, d = Math.sqrt(Math.random()) * raio;
        return [x + Math.cos(a) * d, y + Math.sin(a) * d];
      }), 850, 160, 36, this.relogio());
    }

    parar() {
      if (this.raf) cancelAnimationFrame(this.raf);
      this.raf = 0;
      const cv = this.cv;
      cv.removeEventListener("pointermove", this.mover);
      cv.removeEventListener("pointerleave", this.sair);
      cv.removeEventListener("pointercancel", this.sair);
      document.removeEventListener("visibilitychange", this.aoVer);
      this.mq?.removeEventListener?.("change", this.aoMovimento);
      this.io?.disconnect();
      this.ro?.disconnect();
      this.io = this.ro = this.mq = null;
      this.A = this.off = this.M = null;
      if (montados.get(cv) === this) montados.delete(cv);
    }

    iniciar() {
      const cv = this.cv, dpr = densidade(), W = cv.offsetWidth || 354, H = cv.offsetHeight || 150;
      cv.width = Math.round(W * dpr);
      cv.height = Math.round(H * dpr);
      const g = cv.getContext("2d");
      g.setTransform(dpr, 0, 0, dpr, 0, 0);
      const A = (this.A = { g, W, H, dpr, medido: cv.offsetWidth > 0, t0: this.relogio(), modo: "", chave: "", fase: "amb", gl: 0, marc: {}, cena: -1 });
      this.semear();
      A.T = A.t0;
      A.D = 1;
      this.cores();
    }

    semear() {
      const A = this.A;
      A.N = alto(A) ? 1500 : A.W > 420 ? 780 : 640;
      A.ps = [];
      for (let i = 0; i < A.N; i++) {
        const x = Math.random() * A.W, y = Math.random() * A.H;
        // bx, by: posição sem o balanço nem o ponteiro. vx, vy: velocidade (px/ms). ex, ey: embalo na troca de alvo.
        A.ps.push({ x, y, bx: x, by: y, vx: 0, vy: 0, ex: 0, ey: 0, j: 5, fx: x, fy: y, tx: x, ty: y, dl: 0, amp: 0, ph: Math.random() * TAU, r: 0.55 + Math.random() * 0.85, k: Math.random(), ok: false });
      }
    }

    cores() {
      const A = this.A, s = getComputedStyle(this.cv), escuro = escuroEm(this.cv), p = escuro ? PADRAO.escuro : PADRAO.claro;
      A.escuro = escuro;
      // No escuro o azul forte é o claro do tema: é ele que brilha com "lighter".
      A.c1 = token(s, escuro ? ["--blue", "--btn", "--accent"] : ["--btn", "--blue", "--accent"]) || p.c1;
      A.c2 = token(s, ["--blue", "--accent"]) || p.c2;
      A.cl = token(s, ["--line", "--pauta"]) || p.cl;
      A.ok = token(s, ["--ok", "--positive"]) || p.ok;
      A.ink = token(s, ["--ink", "--tinta"]) || p.ink;
      A.sub = token(s, ["--sub", "--muted"]) || p.sub;
      A.pap = token(s, ["--paper", "--folha"]) || p.pap;
    }

    // Mede de novo quando a altura muda (150 vazio, 112 compacto) e leva as partículas junto.
    tamanho() {
      const A = this.A, cv = this.cv, W = cv.offsetWidth || A.W, H = cv.offsetHeight || A.H, dpr = densidade();
      // Montado ainda escondido, o canvas nasce com a medida padrão e semeia de novo na primeira medida real.
      const novo = cv.offsetWidth > 0 && !A.medido;
      if (novo) A.medido = true;
      if (W === A.W && H === A.H && dpr === A.dpr) return false;
      cv.width = Math.round(W * dpr);
      cv.height = Math.round(H * dpr);
      A.g.setTransform(dpr, 0, 0, dpr, 0, 0);
      A.dpr = dpr;
      if (W === A.W && H === A.H) return false;
      const kx = W / A.W, ky = H / A.H;
      A.ps.forEach((p) => {
        p.x *= kx; p.bx *= kx; p.fx *= kx; p.tx *= kx;
        p.y *= ky; p.by *= ky; p.fy *= ky; p.ty *= ky;
      });
      A.W = W;
      A.H = H;
      if (novo) this.semear();
      A.chave = "";
      A.cena = -1;
      if (A.parado) A.ate = 0;
      return true;
    }

    aplicar() {
      const A = this.A;
      if (!A) return;
      this.tamanho();
      const s = this.ultimo, m = MODOS.includes(s.modo) ? s.modo : "idle", t = s.tipo || "", info = { t };
      if (m === "digitando") info.txt = String(s.texto || "").trim();
      if (m === "achou") info.nome = String(s.nome || "").trim();
      if (m === "cand") info.idades = Array.isArray(s.idades) ? s.idades : [];
      const chave = [m, t, info.txt || "", info.nome || "", m === "cand" ? quantas(info.idades) : ""].join("|");
      if (chave === A.chave) {
        if (m === "cand") A.idades = info.idades;
        return;
      }
      A.chave = chave;
      const now = this.relogio();
      if (A.parado) {
        A.q = null;
        this.modo(m, info, now);
        this.congelar();
        return;
      }
      const q = [], texto = String(s.texto || "").trim();
      if (["busca", "achou", "cand", "ja"].includes(m) && !SEGUIDOS.includes(A.modo)) {
        q.push(m === "ja" && texto ? { m: "digitando", info: { t, txt: texto } } : { m: "tipo", info: { t } });
      }
      q.push({ m, info });
      if (m === "idle" || m === "digitando" || m === "pronto") A.ate = 0;
      A.q = q;
      this.fila(now);
    }

    // Cada passo fica um tempo mínimo na tela antes do seguinte.
    fila(now) {
      const A = this.A;
      while (A.q && A.q.length && now >= (A.ate || 0)) {
        const x = A.q.shift();
        this.modo(x.m, x.info, now);
        A.ate = now + (ESPERA[x.m] || 0);
      }
    }

    pts(desenho) {
      const A = this.A, W = A.W, H = A.H;
      let c = this.off;
      if (!c || c.canvas.width !== W || c.canvas.height !== H) {
        const o = typeof OffscreenCanvas !== "undefined" ? new OffscreenCanvas(W, H) : Object.assign(document.createElement("canvas"), { width: W, height: H });
        c = this.off = o.getContext("2d", { willReadFrequently: true });
      }
      c.setTransform(1, 0, 0, 1, 0, 0);
      c.clearRect(0, 0, W, H);
      desenho(c);
      const d = c.getImageData(0, 0, W, H).data, pts = [];
      for (let y = 0; y < H; y += 2) for (let x = 0; x < W; x += 2) if (d[(y * W + x) * 4 + 3] > 140) pts.push([x, y]);
      for (let i = pts.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1)), q = pts[i];
        pts[i] = pts[j];
        pts[j] = q;
      }
      return pts.length ? pts : [[W / 2, H / 2]];
    }

    mapa(pts) {
      return this.A.ps.map((p, i) => {
        const q = pts[i % pts.length], x = i >= pts.length;
        return [q[0] + (x ? (Math.random() - 0.5) * 2 : 0), q[1] + (x ? (Math.random() - 0.5) * 2 : 0)];
      });
    }

    texto(txt, ord) {
      const A = this.A;
      const pts = this.pts((c) => {
        let fs = alto(A) ? Math.min(52, A.W * 0.12) : Math.min(30, A.H * 0.2);
        const f = () => {
          c.font = "800 " + fs + "px " + FONTE;
        };
        f();
        while (c.measureText(txt).width > A.W - 36 && fs > 14) {
          fs -= 1;
          f();
        }
        c.fillStyle = "#000";
        c.textAlign = "center";
        c.textBaseline = "middle";
        c.fillText(txt, A.W / 2, A.H / 2 + 1);
      });
      if (!ord) return this.mapa(pts);
      pts.sort((a, b) => a[0] - b[0]);
      const ix = A.ps.map((p, i) => i).sort((a, b) => A.ps[a].x - A.ps[b].x), out = new Array(A.N);
      ix.forEach((pi, j) => {
        const q = pts[Math.floor((j * pts.length) / A.N)];
        out[pi] = [q[0] + (Math.random() - 0.5) * 1.5, q[1] + (Math.random() - 0.5) * 1.5];
      });
      return out;
    }

    escala() {
      return Math.min(alto(this.A) ? 7 : 4.5, (this.A.H - 30) / 24);
    }

    icone(nome) {
      const A = this.A;
      return this.mapa(this.pts((c) => desenharIcone(c, nome, A.W / 2, A.H / 2, this.escala())));
    }

    composto(nome, extra) {
      const A = this.A, s = this.escala(), cx = A.W / 2, cy = A.H / 2, rr = 12 * s * 0.98;
      A.bdX = cx + 9 * s;
      A.bdY = cy + 6.5 * s;
      const alvos = this.mapa(this.pts((c) => {
        desenharIcone(c, nome, cx, cy, extra === "anel" ? s * 0.78 : s);
        if (extra === "anel") {
          c.lineWidth = 2.6;
          c.strokeStyle = "#000";
          c.beginPath();
          c.arc(cx, cy, rr, 0, TAU);
          c.stroke();
        }
      }));
      A.ps.forEach((p, i) => {
        const [x, y] = alvos[i];
        p.ok = extra === "anel" ? Math.abs(Math.hypot(x - cx, y - cy) - rr) < 4 : extra === "tudo" ? p.k < 0.9 : false;
      });
      return alvos;
    }

    // Guarda de onde a partícula sai e com que velocidade, para a troca de alvo não frear o movimento.
    partir(p) {
      p.fx = p.bx;
      p.fy = p.by;
      p.ex = p.vx;
      p.ey = p.vy;
    }

    // O movimento novo conta do último quadro desenhado: contar de agora deixaria um quadro parado na troca.
    partida(now) {
      const antes = this.A.antes;
      return now - antes < 100 ? antes : now;
    }

    // Espalha pelo quadro todo mantendo a ordem da esquerda para a direita: caminhos curtos, sem cruzar tudo.
    espalhar() {
      const A = this.A, out = new Array(A.N);
      A.ps.map((p, i) => i).sort((a, b) => A.ps[a].bx - A.ps[b].bx).forEach((pi, j) => {
        out[pi] = [((j + Math.random()) / A.N) * A.W, Math.random() * A.H];
      });
      return out;
    }

    ir(alvos, D, dmax, amp, now) {
      const A = this.A, cx = A.W / 2;
      A.D = D;
      A.T = this.partida(now);
      A.ps.forEach((p, i) => {
        this.partir(p);
        p.tx = alvos[i][0];
        p.ty = alvos[i][1];
        p.dl = (Math.abs(p.tx - cx) / cx) * dmax * 0.6 + Math.random() * dmax * 0.4;
        p.amp = (Math.random() - 0.5) * 2 * amp;
      });
    }

    modo(m, info, now) {
      const A = this.A, W = A.W, H = A.H;
      A.modo = m;
      A.info = info;
      A.rotT = 0;
      A.ligT = 0;
      A.nosIc = null;
      A.bdT = 0;
      A.ps.forEach((p) => (p.ok = false));
      if (m === "idle") {
        A.idleT0 = now;
        A.cena = -1;
        A.marc = {};
        return;
      }
      if (m === "digitando") {
        this.ir(this.texto(info.txt, true), 380, 90, 6, now);
        return;
      }
      if (m === "tipo") {
        A.nosIc = CATS[info.t] || null;
        A.ligT = now + 650;
        A.rotT = now + 900;
        this.ir(this.icone(ICONE_DO_TIPO[info.t] || "i-user"), 950, 260, 48, now);
        return;
      }
      if (m === "busca") {
        A.Tb = this.partida(now);
        A.nosIc = CATS[info.t] || null;
        A.ps.forEach((p) => {
          this.partir(p);
          p.dl = Math.random() * 220;
        });
        return;
      }
      if (m === "cand") {
        const s = Math.min(2.6, (H - 50) / 24);
        const rel = this.pts((c) => desenharIcone(c, "i-user", W / 2, H / 2, s, 3.2)).map(([x, y]) => [x - W / 2, y - H / 2]);
        const cx = colunas(W, quantas(info.idades)), n = cx.length;
        // Uma pessoa por resultado (2 ou 3): cada uma fica com a sua parte das partículas, em ordem.
        this.ir(A.ps.map((p, i) => {
          const q = rel[Math.floor(i / n) % rel.length];
          return [cx[i % n] + q[0], H / 2 - 12 + q[1]];
        }), 900, 240, 40, now);
        A.idades = info.idades;
        return;
      }
      if (m === "achou") {
        A.nosIc = CATS[info.t] || null;
        this.ir(this.texto(info.nome), 650, 160, 22, now);
        A.acT = now + 1400;
        A.acFeito = false;
        return;
      }
      if (m === "ja") {
        A.nosIc = CATS.cpf;
        A.ligT = now + 500;
        A.rotT = now + 900;
        this.ir(this.composto("i-user", "anel"), 900, 220, 40, now);
        return;
      }
      if (m === "pronto") {
        A.nosIc = CATS.pronto;
        A.ligT = now + 1150;
        A.rotT = now + 1300;
        const r = A.ps.map(() => {
          const a = Math.random() * TAU, rr = 40 + Math.random() * 55;
          return [W / 2 + Math.cos(a) * rr * 1.7, H / 2 + Math.sin(a) * rr * 0.8];
        });
        this.ir(r, 420, 60, 0, now);
        A.prT = now + 560;
        A.prFeito = false;
      }
    }

    // Parado, o canvas mostra um documento de cada tipo virando o seu ícone.
    ocioso(now) {
      const A = this.A, L = 6350, t = now - A.idleT0, c = Math.floor(t / L), u = t % L;
      if (c !== A.cena) {
        A.cena = c;
        A.marc = {};
        const cena = CENAS[((c % 5) + 5) % 5];
        A.aTxt = this.texto(cena[0], true);
        A.aIc = this.icone(cena[1]);
      }
      const passo = (n, ms, fn) => {
        if (u >= ms && !A.marc[n]) {
          A.marc[n] = 1;
          fn();
        }
      };
      passo("texto", 0, () => {
        A.fase = "texto";
        this.ir(A.aTxt, 1500, 220, 26, now);
      });
      passo("icone", 2400, () => {
        A.fase = "icone";
        this.ir(A.aIc, 1250, 300, 40, now);
      });
      passo("liga", 3650, () => {
        A.fase = "liga";
        A.Tl = now;
      });
      // A cena seguinte começa com as partículas ainda em movimento: espalhar e reagrupar viram um gesto só.
      passo("espalha", 5300, () => {
        A.fase = "espalha";
        this.ir(this.espalhar(), 1500, 240, 30, now);
      });
    }

    passo(now) {
      const A = this.A;
      if ((A.f = (A.f || 0) + 1) % 20 === 0) {
        this.cores();
        if (densidade() !== A.dpr) this.tamanho();
      }
      this.fila(now);
      if (A.modo === "idle") this.ocioso(now);
      if (A.modo === "achou" && !A.acFeito && now >= A.acT) {
        A.acFeito = true;
        this.ir(this.composto(ICONE_DO_TIPO[A.info.t] || "i-user", "check"), 950, 220, 44, now);
        A.ligT = now + 700;
        A.rotT = now + 1500;
        A.bdT = now + 1000;
      }
      if (A.modo === "pronto" && !A.prFeito && now >= A.prT) {
        A.prFeito = true;
        this.ir(this.composto("i-check", "tudo"), 850, 200, 50, now);
      }
      this.desenhar(now);
    }

    // Movimento reduzido: a cena final de cada passo, sem animar.
    congelar() {
      const A = this.A;
      if (!A) return;
      const now = this.relogio();
      this.cores();
      const fixar = (al) => A.ps.forEach((p, i) => {
        p.tx = al[i][0];
        p.ty = al[i][1];
      });
      if (A.modo === "idle") {
        A.aIc = this.icone("i-user");
        fixar(A.aIc);
        A.fase = "liga";
        A.Tl = -1e9;
      }
      if (A.modo === "achou") {
        A.acFeito = true;
        A.bdT = -1e9;
        // Como no fim da animação: os nós acesos com o selo.
        A.ligT = 1;
        fixar(this.composto(ICONE_DO_TIPO[A.info.t] || "i-user", "check"));
      }
      if (A.modo === "pronto") {
        A.prFeito = true;
        fixar(this.composto("i-check", "tudo"));
      }
      if (A.modo === "busca") {
        fixar(this.icone(ICONE_DO_TIPO[A.info.t] || "i-user"));
        A.modo = "tipo";
      }
      A.ps.forEach((p) => {
        p.x = p.bx = p.fx = p.tx;
        p.y = p.by = p.fy = p.ty;
        p.vx = p.vy = p.ex = p.ey = 0;
      });
      A.T = -1e9;
      A.ligT = A.ligT ? -1e9 : 0;
      A.rotT = 0;
      A.gl = 1;
      this.desenhar(now, true);
    }

    nos(t, n) {
      const A = this.A, out = [];
      for (let i = 0; i < n; i++) {
        const a = (i / n) * TAU - 1.2 + t * 0.00014;
        out.push([A.W / 2 + Math.cos(a) * A.W * 0.41, A.H / 2 + Math.sin(a) * A.H * 0.37]);
      }
      return out;
    }

    desenhar(now, parado) {
      const A = this.A, g = A.g, W = A.W, H = A.H, t = now - A.t0, M = this.M, e = suave, cx = W / 2, cy = H / 2;
      const idle = A.modo === "idle";
      const gAlvo = idle
        ? A.fase === "liga" ? 1 : A.fase === "icone" ? 0.55 : A.fase === "texto" ? 0.35 : 0.12
        : { digitando: 0.35, tipo: 0.75, busca: 0.6 + 0.2 * Math.sin(now * 0.006), cand: 0.5, achou: 1, ja: 1, pronto: 1 }[A.modo] || 0.4;
      A.gl += (gAlvo - A.gl) * (parado ? 1 : 0.06);
      g.clearRect(0, 0, W, H);
      const rg = g.createRadialGradient(cx, cy, 0, cx, cy, H * 0.95);
      rg.addColorStop(0, rgba(A.c2, (A.escuro ? 0.32 : 0.2) * A.gl));
      rg.addColorStop(1, rgba(A.c2, 0));
      g.fillStyle = rg;
      g.fillRect(0, 0, W, H);
      g.save();
      g.setLineDash([2, 6]);
      g.strokeStyle = rgba(A.cl, A.escuro ? 0.35 : 0.7);
      g.lineWidth = 1;
      g.beginPath();
      g.ellipse(cx, cy, W * 0.41, H * 0.37, 0, 0, TAU);
      g.stroke();
      g.restore();
      // Radar da busca.
      let ang = 0;
      if (A.modo === "busca" && !parado) {
        ang = now * 0.0035;
        if (g.createConicGradient) {
          const cg = g.createConicGradient(ang, cx, cy), ra = A.escuro ? 0.26 : 0.17;
          cg.addColorStop(0, rgba(A.c2, 0));
          cg.addColorStop(0.72, rgba(A.c2, 0));
          cg.addColorStop(0.97, rgba(A.c2, ra * 0.55));
          cg.addColorStop(1, rgba(A.c2, ra));
          g.fillStyle = cg;
          g.beginPath();
          g.ellipse(cx, cy, W * 0.46, H * 0.5, 0, 0, TAU);
          g.fill();
        }
      }
      const ics = A.nosIc, n = ics ? ics.length : 6, nos = this.nos(parado ? 0 : t, n);
      const lig = idle
        ? A.fase === "liga" ? Math.min(1, (now - A.Tl) / 650) : A.fase === "espalha" ? Math.max(0, 1 - (now - A.T) / 500) : 0
        : A.ligT ? Math.max(0, Math.min(1, (now - A.ligT) / 650)) : 0;
      let rotI = -1, rotA = 0;
      if (ics && A.rotT && now > A.rotT && !parado) {
        const u = (now - A.rotT) / 1100;
        rotI = Math.floor(u) % n;
        rotA = Math.sin(Math.PI * (u % 1));
      }
      if (ics && M) {
        nos.forEach((p, i) => {
          if (Math.hypot(p[0] - M[0], p[1] - M[1]) < 20) {
            rotI = i;
            rotA = 1;
          }
        });
      }
      nos.forEach((p, i) => {
        const vx = p[0] - cx, vy = p[1] - cy, vl = Math.hypot(vx, vy) || 1, ux = vx / vl, uy = vy / vl, r0 = Math.min(62, vl * 0.55), sx = cx + ux * r0, sy = cy + uy * r0;
        const pr = Math.max(0, Math.min(1, lig * 1.6 - i * 0.12)), q = e(pr);
        if (q > 0) {
          const x2 = sx + (p[0] - sx) * q, y2 = sy + (p[1] - sy) * q, lg = g.createLinearGradient(sx, sy, x2, y2);
          lg.addColorStop(0, rgba(A.c1, 0.08));
          lg.addColorStop(1, rgba(A.c1, 0.8));
          g.strokeStyle = lg;
          g.lineWidth = 1.4;
          g.beginPath();
          g.moveTo(sx, sy);
          g.lineTo(x2, y2);
          g.stroke();
          if (!parado && (A.fase === "liga" || !idle)) {
            const f = ((now - (A.ligT || A.Tl)) / 900 + i * 0.17) % 1, px = sx + (p[0] - sx) * f * q, py = sy + (p[1] - sy) * f * q;
            g.fillStyle = rgba(A.c2, 0.95);
            g.shadowColor = rgba(A.c2, 0.9);
            g.shadowBlur = 10;
            g.beginPath();
            g.arc(px, py, 2.2, 0, TAU);
            g.fill();
            g.shadowBlur = 0;
          }
        }
        let acesa = q >= 1 ? 1 : 0;
        if (A.modo === "busca" && !parado) {
          const na = Math.atan2(vy / (H * 0.37), vx / (W * 0.41));
          let d = (ang - na) % TAU;
          if (d < 0) d += TAU;
          acesa = Math.max(0, 1 - d / 1.3);
        }
        if (ics) {
          const r = 11 + (i === rotI ? rotA * 2 : 0);
          g.fillStyle = acesa ? rgba(A.pap, A.escuro ? 0.12 + acesa * 0.1 : 0.92) : rgba(A.pap, A.escuro ? 0.06 : 0.6);
          g.beginPath();
          g.arc(p[0], p[1], r, 0, TAU);
          g.fill();
          g.strokeStyle = rgba(acesa ? A.c1 : A.cl, acesa ? 0.5 + acesa * 0.5 : 0.9);
          g.lineWidth = 1.2;
          g.stroke();
          const s = 0.56;
          g.save();
          g.translate(p[0] - 12 * s, p[1] - 12 * s);
          g.scale(s, s);
          g.lineWidth = 2.2;
          g.lineCap = "round";
          g.lineJoin = "round";
          g.strokeStyle = acesa ? rgba(A.c1, 1) : rgba(A.sub, 0.7);
          p2(ics[i][0]).forEach((d) => g.stroke(d));
          g.restore();
          if (acesa >= 1) {
            g.strokeStyle = rgba(A.c1, 0.25);
            g.beginPath();
            g.arc(p[0], p[1], r + 4 + Math.sin(t * 0.006 + i) * 1.2, 0, TAU);
            g.stroke();
          }
        } else {
          const r = 3 + acesa * 2.2;
          g.fillStyle = acesa ? rgba(A.c1, 1) : rgba(A.cl, A.escuro ? 0.7 : 1);
          g.beginPath();
          g.arc(p[0], p[1], r, 0, TAU);
          g.fill();
          if (acesa) {
            g.strokeStyle = rgba(A.c1, 0.35);
            g.lineWidth = 1;
            g.beginPath();
            g.arc(p[0], p[1], r + 4 + Math.sin(t * 0.006 + i) * 1.2, 0, TAU);
            g.stroke();
          }
        }
      });
      if (A.escuro) g.globalCompositeOperation = "lighter";
      const fixo = !idle || A.fase === "texto" || A.fase === "icone" || A.fase === "liga";
      const sucesso = A.modo === "achou" || A.modo === "ja" || A.modo === "pronto";
      const dt = parado ? 0 : Math.max(0, now - (A.antes ?? now)), passado = now - A.T;
      A.antes = now;
      const solta = idle && (A.fase === "amb" || A.fase === "espalha") ? 0.38 : 0.8;
      A.al = parado || A.al === undefined ? solta : A.al + (solta - A.al) * (1 - Math.exp(-dt / 320));
      const acalma = 1 - Math.exp(-dt / 260);
      for (const p of A.ps) {
        let x, y, calma = 0;
        // Segue no embalo que tinha, perdendo força, enquanto o alvo novo puxa.
        const desliza = EMBALO * (1 - Math.exp(-Math.max(0, A.modo === "busca" ? now - A.Tb : passado) / EMBALO));
        const ox = p.fx + p.ex * desliza, oy = p.fy + p.ey * desliza;
        if (A.modo === "busca" && !parado) {
          const a = p.ph + now * 0.0017 * (0.55 + p.k), r = 14 + p.k * 50, vx = cx + Math.cos(a) * r * 1.55, vy = cy + Math.sin(a) * r * 0.82;
          let q = (now - A.Tb - p.dl) / 650;
          q = q < 0 ? 0 : q > 1 ? 1 : macia(q);
          x = ox + (vx - ox) * q;
          y = oy + (vy - oy) * q;
          calma = 1;
        } else {
          let k = (passado - p.dl) / A.D;
          k = k < 0 ? 0 : k > 1 ? 1 : k;
          const q = macia(k), dx = p.tx - ox, dy = p.ty - oy, len = Math.hypot(dx, dy) || 1, arc = Math.sin(Math.PI * q) * p.amp;
          x = ox + dx * q - (dy / len) * arc;
          y = oy + dy * q + (dx / len) * arc;
          calma = fixo ? q : 0;
        }
        if (dt > 0) {
          // Depois de uma pausa longa entre quadros a velocidade medida não vale.
          p.vx = dt < 100 ? (x - p.bx) / dt : 0;
          p.vy = dt < 100 ? (y - p.by) / dt : 0;
        }
        p.bx = x;
        p.by = y;
        if (!parado) {
          const quieta = A.modo === "busca" ? 0 : A.modo === "digitando" ? 1 : 0.6;
          p.j += (5 + (quieta - 5) * calma - p.j) * acalma;
          x += Math.sin(t * 0.0011 + p.ph) * p.j;
          y += Math.cos(t * 0.0013 + p.ph * 1.3) * p.j;
        }
        // O ponteiro afasta as partículas por perto.
        if (M && !parado) {
          const mx = x - M[0], my = y - M[1], dd = Math.hypot(mx, my);
          if (dd < 60) {
            const f = ((60 - dd) / 60) * 12;
            x += (mx / (dd || 1)) * f;
            y += (my / (dd || 1)) * f;
          }
        }
        p.x = x;
        p.y = y;
        const verde = sucesso && p.ok;
        const brilho = p.k > 0.93 && !parado && !verde ? 0.6 + 0.4 * Math.sin(t * 0.008 + p.ph) : 0;
        const a = verde && A.escuro ? 0.42 : A.al + p.k * 0.2;
        const c = verde ? A.ok : brilho ? A.c2 : A.c1;
        g.fillStyle = rgba(c, Math.min(1, a + brilho * 0.3));
        g.beginPath();
        g.arc(x, y, p.r + brilho * 1.1 + (verde ? 0.25 : 0), 0, TAU);
        g.fill();
      }
      g.globalCompositeOperation = "source-over";
      const fz = 14;
      g.font = "600 " + fz + "px " + FONTE;
      g.textBaseline = "middle";
      if (A.modo === "cand" && A.idades) {
        colunas(W, quantas(A.idades)).forEach((x, i) => {
          const tx = A.idades[i] || "";
          if (!tx) return;
          g.textAlign = "center";
          g.fillStyle = rgba(A.sub, 1);
          g.fillText(tx, x, H / 2 + 20 + fz);
        });
      }
      // O nó da vez estica numa pílula com o nome do que dá para descobrir.
      if (ics && rotI >= 0 && rotA > 0) {
        const p = nos[rotI], tx = ics[rotI][1], hh = 26, is = 15, gap = 6, tw = g.measureText(tx).width, wf = hh + gap + tw + hh * 0.5;
        const q = e(Math.min(1, rotA * 1.25)), w = hh + (wf - hh) * q;
        let dir = p[0] >= cx ? 1 : -1;
        if (dir > 0 && p[0] - hh / 2 + wf > W - 3) dir = -1;
        if (dir < 0 && p[0] + hh / 2 - wf < 3) dir = 1;
        const ly = Math.max(2, Math.min(H - hh - 2, p[1] - hh / 2)), lx = dir > 0 ? p[0] - hh / 2 : p[0] + hh / 2 - w;
        g.fillStyle = rgba(A.pap, 1);
        g.shadowColor = rgba(A.c1, A.escuro ? 0.35 : 0.25);
        g.shadowBlur = 10;
        g.beginPath();
        if (g.roundRect) g.roundRect(lx, ly, w, hh, hh / 2);
        else g.rect(lx, ly, w, hh);
        g.fill();
        g.shadowBlur = 0;
        g.strokeStyle = rgba(A.c1, 0.75);
        g.lineWidth = 1.3;
        g.stroke();
        const k = is / 24;
        g.save();
        g.translate(p[0] - is / 2, ly + hh / 2 - is / 2);
        g.scale(k, k);
        g.lineWidth = 2.2;
        g.lineCap = "round";
        g.lineJoin = "round";
        g.strokeStyle = rgba(A.c1, 1);
        p2(ics[rotI][0]).forEach((d) => g.stroke(d));
        g.restore();
        g.save();
        g.beginPath();
        g.rect(lx, ly, w, hh);
        g.clip();
        g.globalAlpha = Math.max(0, Math.min(1, (q - 0.35) / 0.5));
        g.fillStyle = rgba(A.ink, 1);
        g.textAlign = dir > 0 ? "left" : "right";
        g.fillText(tx, dir > 0 ? p[0] + hh / 2 + gap - 4 : p[0] - hh / 2 - gap + 4, ly + hh / 2 + 0.5);
        g.restore();
        g.globalAlpha = 1;
      }
      // Selo verde que salta quando o dado chega.
      if (A.bdT && now > A.bdT) {
        const u = Math.min(1, (now - A.bdT) / 450), v = Math.min(1, (now - A.bdT) / 900);
        const bk = 1 + 2.70158 * Math.pow(u - 1, 3) + 1.70158 * Math.pow(u - 1, 2), r = 13 * bk, bx = A.bdX, by = A.bdY;
        g.strokeStyle = rgba(A.ok, (1 - v) * 0.8);
        g.lineWidth = 2;
        g.beginPath();
        g.arc(bx, by, 13 + v * 18, 0, TAU);
        g.stroke();
        g.fillStyle = rgba(A.ok, 1);
        g.shadowColor = rgba(A.ok, 0.6);
        g.shadowBlur = A.escuro ? 14 : 6;
        g.beginPath();
        g.arc(bx, by, Math.max(0, r), 0, TAU);
        g.fill();
        g.shadowBlur = 0;
        g.save();
        g.translate(bx, by);
        g.scale(r / 16, r / 16);
        g.translate(-12, -12);
        g.lineWidth = 3.2;
        g.lineCap = "round";
        g.lineJoin = "round";
        g.strokeStyle = "#fff";
        g.stroke(p2("i-check")[0]);
        g.restore();
      }
    }
  }

  function montar(canvas) {
    if (!canvas?.getContext) return { sinal() {}, entregar() {}, parar() {} };
    montados.get(canvas)?.parar();
    const p = new Particulas(canvas);
    montados.set(canvas, p);
    return { sinal: (estado) => p.sinal(estado), entregar: (pontos) => p.entregar(pontos), parar: () => p.parar() };
  }

  window.EstudioParticulas = { montar };
})();
