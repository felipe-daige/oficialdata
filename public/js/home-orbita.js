(() => {
  'use strict';
  const root = document.querySelector('[data-home-orbita]');
  if (!root) return;
  const doc = document.documentElement;
  const palco = root.querySelector('#palco');
  const telaFundo = palco.querySelector('[data-luz="fundo"]');
  const telaFrente = palco.querySelector('[data-luz="frente"]');
  const ctxFundo = telaFundo.getContext('2d');
  const ctxFrente = telaFrente.getContext('2d');
  const pasta = palco.querySelector('.pasta');
  const aura = palco.querySelector('.aura');
  const avisos = [...palco.querySelectorAll('.recebido')];
  const cta = root.querySelector('#cta');
  const hero = palco.parentElement;
  const topo = document.querySelector('.lp-header');
  const legenda = root.querySelector('#legenda');
  const legendaNome = legenda.querySelector('b');
  const legendaTexto = legenda.querySelector('span');
  const reduz = matchMedia('(prefers-reduced-motion: reduce)');
  let movimentoReduzido = reduz.matches;
  const empilhado = matchMedia('(max-width: 860px)');
  const DICA_LEGENDA = 'Toque num cartão para ver o que ele reúne.';

  const VOLTA = Math.PI * 2;
  const BASE = VOLTA / 56;          // uma volta a cada 56 s
  const INCLINACAO = 0;             // elipse nivelada: composição simétrica

  const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
  const suave = (t) => t * t * (3 - 2 * t);
  const saiComVolta = (t) => { const c1 = 1.4, c3 = c1 + 1; return 1 + c3 * Math.pow(t - 1, 3) + c1 * Math.pow(t - 1, 2); };

  const cartoes = [...palco.querySelectorAll('.cartao')].map((el) => {
    const rotulo = el.querySelector('.rotulo');
    const nome = document.createElement('span');
    nome.textContent = rotulo.firstChild.textContent;
    rotulo.firstChild.replaceWith(nome);
    const subEl = rotulo.querySelector('small');
    el.setAttribute('aria-label', `${el.dataset.nome}: ${subEl.textContent}`);
    return {
      el, rotulo, nomeEl: nome, subEl, sub: subEl.textContent,
      folha: el.querySelector('.folha'),
      nome: el.dataset.nome,
      soLargo: el.hasAttribute('data-so-largo'),
      ordemMovel: Number(el.dataset.ordemMovel || 0),
      base: 0, x: 0, y: 0, d: 0, z: -1, blur: -1, giro: null, lw: 0, lwSub: 0, desloca: 0, atras: null, abaixo: false,
    };
  });
  let ativos = cartoes;

  const S = {
    fase: 0, vel: 0, raio: 1, brilho: 1,
    psi: INCLINACAO, psiAlvo: INCLINACAO, rb: 1, rbAlvo: 1, tx: 0, txAlvo: 0, ty: 0, tyAlvo: 0,
    pausado: movimentoReduzido, visivel: true,
    arrastando: false, moveu: 0, ultX: 0, ultT: 0, velArrasto: 0,
    foco: null, teclado: null, tempoFoco: 0, cta: false, entrada: null, giro: null,
    proxima: 0, ordem: 0, aviso: 0,
  };
  const calmo = () => movimentoReduzido;
  const G = { W: 0, H: 0, cx: 0, cy: 0, a: 0, b: 0, pw: 0, cw: 0, dpr: 1, bocaX: 0, bocaY: 0, inicio: 0, pontos: 6, prof: null, incl: INCLINACAO, estreito: null, raioCartao: 1, raioCartaoY: 1, realce: 1, rotW: 0, rotH: 0 };
  // escala do cartão pela profundidade (d = -1 no fundo, 1 na frente) e quanto o rótulo aparece nas laterais
  const escalaDe = (d, foco) => (G.prof.escMin + G.prof.escAmp * (d + 1) / 2) * (foco ? 1.12 : 1);
  const lateralDe = (t) => 1 - suave(clamp((Math.abs(Math.cos(t)) - G.prof.lateralDe) / 0.24, 0, 1));
  let tema = {};

  function lerTema() {
    const cs = getComputedStyle(root);
    const claro = doc.dataset.theme === 'light';
    tema = {
      linha: cs.getPropertyValue('--linha-rgb').trim(),
      nucleo: cs.getPropertyValue('--nucleo-rgb').trim(),
      modo: claro ? 'source-over' : 'lighter',
      claro,
    };
  }

  // até onde cartão (com moldura e halo) ou rótulo visível chegam, a partir do centro, ao longo da volta
  // inteira; o pior caso considera o cartão em foco, que cresce 12% e mostra o subtítulo
  const AMOSTRAS = 96;
  function alcanceLateral(a) {
    let m = 0;
    for (let i = 0; i < AMOSTRAS; i++) {
      const t = i / AMOSTRAS * VOLTA, d = Math.sin(t), x = Math.abs(Math.cos(t)) * a * G.raioCartao;
      m = Math.max(m, x + G.cw * 0.56 * escalaDe(d, true) + 10);
      if (lateralDe(t) > 0.02) m = Math.max(m, x + G.rotW / 2 * escalaDe(d, false));
    }
    return m;
  }
  function alcanceAcima(b, rb) {
    let m = G.pw * 0.78 + 24; // o aviso de entrega sobe acima da pasta
    for (let i = 0; i < AMOSTRAS; i++) {
      const d = Math.sin(i / AMOSTRAS * VOLTA);
      m = Math.max(m, -d * b * G.raioCartaoY * rb + (G.cw * 0.82 + G.rotH) * escalaDe(d, true));
    }
    return m;
  }
  function alcanceAbaixo(b, rb) {
    let m = G.pw * 0.66; // pasta e piso
    const reflexo = G.estreito ? 0 : G.cw * 0.4, sombra = G.estreito ? 14 : 8;
    for (let i = 0; i < AMOSTRAS; i++) {
      const d = Math.sin(i / AMOSTRAS * VOLTA);
      m = Math.max(m, d * b * G.raioCartaoY * rb + (G.cw * 0.65 + reflexo) * escalaDe(d, true) + sombra);
      if (!G.estreito) m = Math.max(m, d * b * G.raioCartaoY * rb + (G.cw * 0.79 + G.rotH) * escalaDe(d, true));
    }
    return m;
  }
  function medirRotulos() {
    palco.style.setProperty('--cw', G.cw + 'px');
    G.rotW = 0; G.rotH = 0;
    for (const c of ativos) {
      c.lw = c.nomeEl.offsetWidth;
      c.lwSub = c.subEl.offsetWidth;
      const linha = parseFloat(getComputedStyle(c.rotulo).fontSize) * 1.25;
      G.rotW = Math.max(G.rotW, c.lw);
      G.rotH = Math.max(G.rotH, linha + c.subEl.scrollHeight);
    }
  }

  function medir() {
    let r = palco.getBoundingClientRect();
    if (!r.width) return;
    G.W = r.width;
    // geometria do celular só no layout empilhado; no desktop a coluna da órbita pode ter menos de 620 px
    const estreito = empilhado.matches && G.W < 620;
    if (!estreito && palco.style.height) { palco.style.height = ''; r = palco.getBoundingClientRect(); }
    G.prof = estreito
      ? { escMin: 0.88, escAmp: 0.16, blurDe: -1, blurMax: 0, lateralDe: 0.8, opacMin: 0.96, opacLado: 0.9, rotuloDe: -0.98, rotuloJanela: 0.2 }
      : { escMin: 0.76, escAmp: 0.34, blurDe: -0.55, blurMax: 1, lateralDe: 0.72, opacMin: 0.86, opacLado: 0.86, rotuloDe: -0.75, rotuloJanela: 0.45 };
    G.realce = estreito ? 0.6 : 1;
    G.incl = INCLINACAO;
    G.inicio = estreito ? -Math.PI / 4 : -Math.PI / 3;
    G.pontos = estreito ? 8 : 6;
    if (G.estreito !== estreito) { S.psi = S.psiAlvo = G.incl; G.estreito = estreito; }
    // celular: só os quatro cartões do conceito, na mesma ordem do desktop
    ativos = estreito ? cartoes.filter((c) => !c.soLargo).sort((x, y) => x.ordemMovel - y.ordemMovel) : cartoes;
    for (const c of cartoes) c.el.hidden = !ativos.includes(c);
    ativos.forEach((c, i) => { c.base = G.inicio + i * VOLTA / ativos.length; });
    for (let i = feixes.length - 1; i >= 0; i--) if (!ativos.includes(feixes[i].c)) feixes.splice(i, 1);
    if (S.foco && !ativos.includes(S.foco)) definirFoco(null);

    const folga = 10;
    if (estreito) {
      // proporções medidas em 12-orbita-eliptica-mobile.png: elipse 88% × 66% da largura, pasta 34%,
      // quatro cartões a ±45°/±135°
      G.cx = G.W * 0.5;
      G.raioCartao = 0.93;
      G.raioCartaoY = 1.06;
      G.a = G.W * 0.44;
      G.b = G.W * 0.33;
      G.cw = clamp(G.W * 0.14, 44, 66);
      G.pw = clamp(G.W * 0.34, 104, 190);
      medirRotulos();
      // a altura do palco sai do que a órbita ocupa: o cartão do alto e o seu rótulo nunca sobem até o botão
      const cima = alcanceAcima(G.b, 1), baixo = alcanceAbaixo(G.b, 1);
      G.cy = folga + cima;
      G.H = Math.ceil(folga + cima + baixo + folga);
      if (Math.abs(r.height - G.H) > 0.5) palco.style.height = G.H + 'px';
    } else {
      G.H = r.height;
      G.raioCartao = 1;
      G.raioCartaoY = 1;
      // faixa horizontal reservada: a coluna do palco menos um respiro à direita
      const esq = empilhado.matches ? 16 : 4;
      const dir = empilhado.matches ? 16 : parseFloat(getComputedStyle(hero).paddingLeft) * 0.6;
      const meia = (G.W - esq - dir) / 2;
      G.cx = esq + meia;
      G.cw = clamp(meia * 0.25, 60, 124);
      medirRotulos();
      // o maior raio em que nada da órbita sai da faixa, em qualquer ponto da volta
      let a = meia - G.cw * 0.7;
      for (let k = 0; k < 4; k++) a -= alcanceLateral(a) - meia;
      G.a = clamp(a, 80, 540);
      G.pw = clamp(G.a * 0.62, 96, 300);
      // elipse achatada (b = 44% de a), contida dentro do palco; o paralaxe estica b em até 8%
      const teto = Math.max(folga, topo.getBoundingClientRect().bottom - r.top + 12);
      const chao = G.H - folga;
      const vao = chao - teto;
      let b = G.a * 0.44;
      for (let k = 0; k < 4; k++) {
        const sobra = vao - alcanceAcima(b, 1.08) - alcanceAbaixo(b, 1.08);
        if (sobra >= 0) break;
        b += sobra / 2;
      }
      G.b = Math.max(b, G.a * 0.28);
      const cima = alcanceAcima(G.b, 1.08), baixo = alcanceAbaixo(G.b, 1.08);
      G.cy = teto + cima + Math.max(0, vao - cima - baixo) / 2;
    }
    G.dpr = Math.min(1.5, window.devicePixelRatio || 1);
    // cada canvas cobre só a faixa onde a sua metade da órbita (e os feixes dela) pode desenhar
    const desvio = G.a * 0.2, margem = 34;
    const faixas = [
      [telaFundo, ctxFundo, 0, Math.min(G.H, G.cy + desvio + margem)],
      [telaFrente, ctxFrente, Math.max(0, Math.min(G.cy - desvio, G.cy - G.pw * 0.46) - G.pw * 0.38 - margem), G.H],
    ];
    for (const [tela, ctx, topo, base] of faixas) {
      tela.style.top = topo + 'px';
      tela.style.height = (base - topo) + 'px';
      tela.width = Math.round(G.W * G.dpr);
      tela.height = Math.round((base - topo) * G.dpr);
      ctx.setTransform(G.dpr, 0, 0, G.dpr, 0, -topo * G.dpr);
      ctx.topo = topo; ctx.base = base;
    }
    palco.style.setProperty('--cx', G.cx + 'px');
    palco.style.setProperty('--cy', G.cy + 'px');
    palco.style.setProperty('--pw', G.pw + 'px');
    palco.style.setProperty('--cw', G.cw + 'px');
    G.bocaX = G.cx;
    G.bocaY = G.cy - G.pw * 0.46;
    pedirQuadro();
  }

  function ponto(t, raio, kx = 1, ky = 1) {
    const ex = G.a * raio * kx * Math.cos(t);
    const ey = G.b * raio * ky * S.rb * Math.sin(t);
    const c = Math.cos(S.psi), s = Math.sin(S.psi);
    return { x: G.cx + ex * c - ey * s, y: G.cy + ex * s + ey * c, d: Math.sin(t) };
  }

  /* ---------- Emissões: cartão entrega à pasta ---------- */
  const feixes = [];
  function emitir(c, agora, atraso = 0) {
    if (calmo()) return;
    feixes.push({ c, ini: agora + atraso, dur: 950, chegou: false });
    setTimeout(() => c.el.classList.add('emite'), atraso);
    setTimeout(() => c.el.classList.remove('emite'), atraso + 900);
    pedirQuadro();
  }
  function pulsar(el, classe) { el.classList.remove(classe); void el.offsetWidth; el.classList.add(classe); }
  function mostrarAviso(texto) {
    const av = avisos[S.aviso++ % avisos.length];
    for (const outro of avisos) if (outro !== av) outro.classList.remove('mostra');
    av.querySelector('span').textContent = texto;
    pulsar(av, 'mostra');
  }
  function chegada(c) {
    if (S.cta) return; // no hover do CTA a pasta fica acesa direto (.em-cta), sem reiniciar pulso a cada feixe
    pulsar(pasta, 'recebe');
    pulsar(aura, 'recebe');
    mostrarAviso(c.nome);
  }
  function agendar(agora) {
    if (S.pausado || calmo() || S.entrada || S.arrastando) return;
    if (agora < S.proxima) return;
    if (S.cta) {
      // no CTA os cartões entregam em sequência, um por vez, sem rajada
      emitir(ativos[S.ordem++ % ativos.length], agora);
      S.proxima = agora + 750;
    } else if (S.foco) {
      emitir(S.foco, agora);
      S.proxima = agora + 1700;
    } else {
      emitir(ativos[S.ordem++ % ativos.length], agora);
      S.proxima = agora + 2300;
    }
  }

  /* ---------- Atualização ---------- */
  function atualizar(dt, agora) {
    const alvo = S.pausado ? 0 : S.foco ? BASE * 0.12 : S.cta ? BASE * 1.6 : BASE;
    if (S.giro) {
      // cartão focado pelo teclado vem para a frente, pelo caminho mais curto
      const p = clamp((agora - S.giro.ini) / 750, 0, 1);
      S.fase = S.giro.de + (S.giro.para - S.giro.de) * suave(p);
      S.vel = 0;
      if (p >= 1) S.giro = null;
    } else if (!S.arrastando) {
      const inercia = Math.abs(S.vel - alvo) > BASE * 3;
      const taxa = S.pausado ? 6 : inercia ? 1.3 : 2.6;
      S.vel += (alvo - S.vel) * (1 - Math.exp(-dt * taxa));
      if (alvo === 0 && Math.abs(S.vel) < 2e-3) S.vel = 0;
      S.fase += S.vel * dt;
    }
    const k = 1 - Math.exp(-dt * 4);
    S.psi += (S.psiAlvo - S.psi) * k;
    S.rb += (S.rbAlvo - S.rb) * k;
    S.tx += (S.txAlvo - S.tx) * k;
    S.ty += (S.tyAlvo - S.ty) * k;
    const brilhoAlvo = S.cta ? 1.3 : S.foco ? 1.2 : 1;
    S.brilho += (brilhoAlvo - S.brilho) * (1 - Math.exp(-dt * 5));

    if (S.entrada) {
      const p = (agora - S.entrada.ini) / 1500;
      if (p >= 1) { S.raio = 1; S.entrada = null; S.proxima = agora + 400; }
      else S.raio = 0.08 + 0.92 * saiComVolta(clamp(p, 0, 1));
    }
    agendar(agora);
  }

  function assentado() {
    return Math.abs(S.psi - S.psiAlvo) < 1e-4 && Math.abs(S.rb - S.rbAlvo) < 1e-4
      && Math.abs(S.tx - S.txAlvo) < 1e-3 && Math.abs(S.ty - S.tyAlvo) < 1e-3;
  }

  /* ---------- Desenho ---------- */
  function luz(ctx, x, y, r, a) {
    const g = ctx.createRadialGradient(x, y, 0, x, y, r);
    g.addColorStop(0, `rgba(${tema.nucleo},${a})`);
    g.addColorStop(0.28, `rgba(${tema.linha},${a * 0.55})`);
    g.addColorStop(1, `rgba(${tema.linha},0)`);
    ctx.fillStyle = g;
    ctx.beginPath(); ctx.arc(x, y, r, 0, VOLTA); ctx.fill();
  }

  function desenharMetade(ctx, ini, fim, alfa) {
    const passos = 80;
    ctx.beginPath();
    for (let i = 0; i <= passos; i++) {
      const p = ponto(ini + (fim - ini) * i / passos, S.raio);
      if (i) ctx.lineTo(p.x, p.y); else ctx.moveTo(p.x, p.y);
    }
    const f = G.realce;
    const camadas = tema.claro
      ? [[1 + 5 * f, 0.05 * f], [1.4 + 1.2 * f, 0.12 * f], [1.3, 0.62]]
      : [[1 + 8 * f, 0.05 * f], [1.6 + 1.8 * f, 0.14 * f], [1.4, 0.82]];
    for (const [w, a] of camadas) {
      ctx.lineWidth = w;
      ctx.strokeStyle = `rgba(${tema.linha},${Math.min(1, a * alfa * S.brilho).toFixed(3)})`;
      ctx.stroke();
    }
  }

  function bezier(p0, q, p1, t) {
    const u = 1 - t;
    return { x: u * u * p0.x + 2 * u * t * q.x + t * t * p1.x, y: u * u * p0.y + 2 * u * t * q.y + t * t * p1.y };
  }

  // polilinha com brilho que esmaece do primeiro ponto (p.a) até o último
  function tracar(ctx, pts, largura, alfaLargo, fina, alfaFino) {
    if (pts.length < 2) return;
    const A = pts[0], B = pts[pts.length - 1];
    ctx.beginPath();
    ctx.moveTo(A.x, A.y);
    for (let i = 1; i < pts.length; i++) ctx.lineTo(pts[i].x, pts[i].y);
    for (const [w, alfa, cor] of [[largura, alfaLargo, tema.linha], [fina, alfaFino, tema.nucleo]]) {
      const g = ctx.createLinearGradient(A.x, A.y, B.x, B.y);
      g.addColorStop(0, `rgba(${cor},${(A.a * alfa).toFixed(3)})`);
      g.addColorStop(1, `rgba(${cor},${(B.a * alfa).toFixed(3)})`);
      ctx.lineWidth = w; ctx.strokeStyle = g; ctx.stroke();
    }
  }

  function desenhar(agora) {
    for (const ctx of [ctxFundo, ctxFrente]) {
      ctx.globalCompositeOperation = 'source-over';
      ctx.clearRect(0, ctx.topo, G.W, ctx.base - ctx.topo);
      ctx.globalCompositeOperation = tema.modo;
      ctx.lineCap = 'round';
    }
    desenharMetade(ctxFundo, Math.PI, VOLTA, 0.55);
    desenharMetade(ctxFrente, 0, Math.PI, 1);
    const realce = G.realce;

    // cometas: luz percorrendo a órbita (uma polilinha por lado da pasta)
    for (let j = 0; j < 2; j++) {
      const cabeca = -S.fase * 2.4 + j * Math.PI;
      const n = 14, cauda = 0.75;
      let grupo = [], lado = null;
      for (let i = 0; i <= n; i++) {
        const t = cabeca + cauda * i / n;
        const p = ponto(t, S.raio);
        const atual = p.d < 0;
        p.a = Math.pow(1 - i / n, 1.6) * (atual ? 0.55 : 1) * Math.min(1.4, S.brilho);
        if (lado !== null && atual !== lado) { tracar(lado ? ctxFundo : ctxFrente, grupo, 2 + 4 * realce, 0.16 * realce, 2, 0.8); grupo = [grupo[grupo.length - 1]]; }
        grupo.push(p); lado = atual;
      }
      tracar(lado ? ctxFundo : ctxFrente, grupo, 2 + 4 * realce, 0.16 * realce, 2, 0.8);
    }

    // pontos de luz entre os cartões
    for (let i = 0; i < G.pontos; i++) {
      const t = G.inicio + (i + 0.5) * VOLTA / G.pontos - S.fase * 1.25;
      const p = ponto(t, S.raio);
      const ctx = p.d < 0 ? ctxFundo : ctxFrente;
      luz(ctx, p.x, p.y, (9 + 3 * (p.d + 1)) * (0.4 + 0.6 * realce), (p.d < 0 ? 0.55 : 0.95) * Math.min(1, S.brilho));
    }

    // feixes até a pasta
    for (let i = feixes.length - 1; i >= 0; i--) {
      const f = feixes[i];
      const p = (agora - f.ini) / f.dur;
      if (p < 0) continue;
      const u = p * 1.45;
      const cabeca = suave(Math.min(u, 1));
      const cauda = suave(clamp(u - 0.45, 0, 1));
      if (cauda >= 1) { feixes.splice(i, 1); continue; }
      if (!f.chegou && u >= 1) { f.chegou = true; chegada(f.c); }
      const p0 = { x: f.c.x, y: f.c.y };
      const p1 = { x: G.bocaX, y: G.bocaY };
      const q = { x: (p0.x + p1.x) / 2, y: Math.min(p0.y, p1.y) - G.pw * 0.38 };
      const ctx = f.c.d < 0 ? ctxFundo : ctxFrente;
      const n = 16, trilha = [];
      for (let k = 0; k <= n; k++) {
        const P = bezier(p0, q, p1, cabeca - (cabeca - cauda) * k / n);
        P.a = Math.pow(1 - k / n, 1.5);
        trilha.push(P);
      }
      tracar(ctx, trilha, 2 + 6 * realce, 0.12 * realce, 2, 0.85);
      if (u < 1) {
        const H = bezier(p0, q, p1, cabeca);
        luz(ctx, H.x, H.y, G.cw * 0.14 + 8 * realce, 0.95);
      }
    }

    // cartões
    const recolhido = S.raio < 0.6;
    const P = G.prof;
    for (const c of ativos) {
      const t = c.base - S.fase;
      const p = ponto(t, S.raio, G.raioCartao, G.raioCartaoY);
      c.x = p.x; c.y = p.y; c.d = p.d;
      const prof = (p.d + 1) / 2;
      const foco = S.foco === c;
      const lateral = lateralDe(t);
      const escala = escalaDe(p.d, foco) * (0.3 + 0.7 * S.raio);
      c.el.style.transform = `translate3d(${p.x.toFixed(1)}px,${p.y.toFixed(1)}px,0) scale(${escala.toFixed(3)})`;
      const z = recolhido ? 40 + Math.round(prof * 10) : p.d >= 0 ? 110 + Math.round(p.d * 40) : 50 + Math.round(prof * 40);
      if (z !== c.z) { c.el.style.zIndex = z; c.z = z; }
      // fundo: no máximo 1 px de desfoque (meio no tema claro) e opacidade alta; a profundidade vem da escala
      const fundo = p.d < P.blurDe ? (P.blurDe - p.d) / (1 + P.blurDe) * P.blurMax * (tema.claro ? 0.5 : 1) : 0;
      const desfoque = foco ? 0 : Math.round(fundo * 2) / 2;
      if (desfoque !== c.blur) { c.folha.style.filter = desfoque ? `blur(${desfoque}px)` : ''; c.blur = desfoque; }
      const atras = p.d < -0.3;
      if (atras !== c.atras) { c.el.classList.toggle('atras', atras); c.atras = atras; }
      // troca de lado na lateral, onde o rótulo já sumiu; em foco o lado fica fixo, salvo no giro do teclado
      const abaixo = !G.estreito && (foco && !S.giro ? c.abaixo : p.d > 0);
      if (abaixo !== c.abaixo) { c.el.classList.toggle('abaixo', abaixo); c.abaixo = abaixo; }
      const opacMin = tema.claro ? Math.max(P.opacMin, 0.95) : P.opacMin;
      const opacidade = foco ? 1 : (opacMin + (1 - opacMin) * prof) * (P.opacLado + (1 - P.opacLado) * lateral);
      c.el.style.opacity = (opacidade * clamp(S.raio * 1.5 - 0.1, 0, 1)).toFixed(3);
      // rótulo centralizado acima do cartão; esmaece de forma contínua perto das bordas do palco
      const meia = (foco ? Math.max(c.lw, c.lwSub) : c.lw) / 2 * escala;
      // em foco o rótulo desliza para dentro do palco (em décimos de px: arredondar para px inteiro tremia);
      // fora de foco ele só esmaece perto das bordas
      let desloca = 0;
      if (foco) {
        const sobraDir = p.x + meia - (G.W - 6), sobraEsq = 6 - (p.x - meia);
        desloca = sobraDir > 0 ? -sobraDir : sobraEsq > 0 ? sobraEsq : 0;
      }
      const local = Math.round(desloca / escala * 10) / 10;
      if (local !== c.desloca) { c.rotulo.style.translate = local + 'px 0'; c.desloca = local; }
      // no giro até a frente o rótulo some e reaparece já do lado certo
      const borda = foco ? (S.giro ? 0 : 1) : clamp(Math.min(G.W - 2 - (p.x + meia), p.x - meia - 2) / 14, 0, 1);
      c.rotulo.style.opacity = (borda * (foco ? 1 : lateral * clamp((p.d - P.rotuloDe) / P.rotuloJanela, 0, 1) * clamp((S.raio - 0.75) / 0.25, 0, 1))).toFixed(3);
      const giro = Math.round(-Math.cos(t) * 44) / 2;
      if (giro !== c.giro) { c.folha.style.setProperty('--ry', giro + 'deg'); c.giro = giro; }
    }

    pasta.style.setProperty('--tx', S.tx.toFixed(3));
    pasta.style.setProperty('--ty', S.ty.toFixed(3));
  }

  /* ---------- Laço ---------- */
  let raf = 0, ultimo = 0;
  function pedirQuadro() { if (!raf && S.visivel && !document.hidden) raf = requestAnimationFrame(quadro); }
  function quadro(agora) {
    raf = 0;
    if (!S.visivel || document.hidden) { ultimo = 0; return; }
    const dt = ultimo ? Math.min(0.05, (agora - ultimo) / 1000) : 1 / 60;
    ultimo = agora;
    atualizar(dt, agora);
    desenhar(agora);
    const continuar = S.visivel && !document.hidden && (
      !S.pausado || S.arrastando || feixes.length || S.vel !== 0 || S.entrada || S.giro || !assentado()
    );
    if (continuar) pedirQuadro(); else ultimo = 0;
  }

  /* ---------- Interação: foco nos cartões ---------- */
  function definirFoco(c) {
    if (S.foco === (c || null)) return false;
    if (S.foco) S.foco.el.classList.remove('foco');
    S.foco = c || null;
    if (S.foco) {
      S.foco.el.classList.add('foco');
      if (calmo()) mostrarAviso(S.foco.nome); else S.proxima = 0;
    }
    // legenda fixa do celular: nome e descrição do cartão escolhido
    legendaNome.textContent = S.foco ? S.foco.nome : '';
    legendaTexto.textContent = S.foco ? S.foco.sub : DICA_LEGENDA;
    pedirQuadro();
    return true;
  }
  // clique, toque, Enter ou Espaço: o cartão entrega à pasta na hora
  function escolher(c) {
    if (!definirFoco(c) && calmo()) mostrarAviso(c.nome);
    S.proxima = 0;
    pedirQuadro();
  }
  function trazerParaFrente(c) {
    let alvo = c.base - Math.PI / 2; // t = π/2: centro de baixo, o ponto mais perto de quem vê
    alvo += Math.round((S.fase - alvo) / VOLTA) * VOLTA;
    if (calmo()) { S.fase = alvo; S.vel = 0; S.giro = null; }
    else S.giro = { de: S.fase, para: alvo, ini: performance.now() };
    pedirQuadro();
  }
  for (const c of cartoes) {
    c.el.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse' && !S.arrastando) definirFoco(c); });
    c.el.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse' && S.foco === c && S.teclado !== c) definirFoco(null); });
    c.el.addEventListener('focus', () => {
      if (!c.el.matches(':focus-visible')) return;
      S.teclado = c;
      trazerParaFrente(c);
      definirFoco(c);
    });
    c.el.addEventListener('blur', () => {
      if (S.teclado !== c) return;
      S.teclado = null;
      if (S.foco === c) definirFoco(null);
    });
    // detail 0 = ativado pelo teclado; clique e toque passam por soltar(), porque o palco captura o ponteiro
    c.el.addEventListener('click', (e) => { if (e.detail === 0) escolher(c); });
  }

  /* ---------- Interação: arrastar a órbita ---------- */
  palco.addEventListener('pointerdown', (e) => {
    if (e.button !== 0) return;
    S.arrastando = true; S.moveu = 0; S.ultX = e.clientX; S.ultT = performance.now(); S.velArrasto = 0; S.giro = null;
    palco.setPointerCapture(e.pointerId);
    palco.classList.add('arrastando');
    pedirQuadro();
  });
  palco.addEventListener('pointermove', (e) => {
    if (!S.arrastando) return;
    const agora = performance.now();
    const dx = e.clientX - S.ultX;
    const dt = Math.max(8, agora - S.ultT) / 1000;
    S.moveu += Math.abs(dx);
    S.fase += dx / G.a;
    S.velArrasto = 0.65 * S.velArrasto + 0.35 * (dx / G.a / dt);
    S.ultX = e.clientX; S.ultT = agora;
    pedirQuadro();
  });
  function soltar(e) {
    if (!S.arrastando) return;
    S.arrastando = false;
    palco.classList.remove('arrastando');
    // pointercancel = o navegador assumiu o gesto (rolagem vertical): não conta como toque nem como arrasto
    if (e.type === 'pointercancel') { pedirQuadro(); return; }
    if (S.moveu < 6) {
      const alvo = document.elementFromPoint(e.clientX, e.clientY);
      const c = ativos.find((x) => alvo && x.el.contains(alvo));
      if (e.pointerType === 'mouse') {
        if (c) escolher(c);
      } else {
        clearTimeout(S.tempoFoco);
        if (c) {
          escolher(c);
          S.tempoFoco = setTimeout(() => { if (S.foco === c) definirFoco(null); }, 6000);
        } else definirFoco(null);
      }
    } else if (!calmo() && performance.now() - S.ultT < 90) {
      S.vel = clamp(S.velArrasto, -BASE * 30, BASE * 30);
    } else {
      S.vel = 0;
    }
    pedirQuadro();
  }
  palco.addEventListener('pointerup', soltar);
  palco.addEventListener('pointercancel', soltar);

  /* ---------- Interação: paralaxe ---------- */
  window.addEventListener('pointermove', (e) => {
    if (e.pointerType !== 'mouse' || calmo()) return;
    const px = e.clientX / innerWidth * 2 - 1;
    const py = e.clientY / innerHeight * 2 - 1;
    S.psiAlvo = G.incl + px * 0.05;
    S.rbAlvo = 1 - py * 0.08;
    S.txAlvo = px; S.tyAlvo = py;
    pedirQuadro();
  }, { passive: true });

  /* ---------- Interação: CTA ---------- */
  function entrarCta() { S.cta = true; S.proxima = 0; palco.classList.add('em-cta'); pedirQuadro(); }
  function sairCta() { S.cta = false; palco.classList.remove('em-cta'); pedirQuadro(); }
  cta.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse') entrarCta(); });
  cta.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') sairCta(); });
  cta.addEventListener('focus', () => { if (cta.matches(':focus-visible')) entrarCta(); });
  cta.addEventListener('blur', sairCta);
  // O CTA abre o cadastro diretamente.

  // O seletor global e a sincronização entre abas são geridos por theme.js.
  window.addEventListener('oficialdata:themechange', () => { lerTema(); pedirQuadro(); });
  lerTema();

  if (document.fonts && document.fonts.ready) document.fonts.ready.then(medir);

  legendaTexto.textContent = DICA_LEGENDA;
  new ResizeObserver(medir).observe(palco);
  new IntersectionObserver(([en]) => { S.visivel = en.isIntersecting; if (S.visivel) pedirQuadro(); }).observe(palco);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) { ultimo = 0; pedirQuadro(); } });
  reduz.addEventListener('change', (event) => {
    movimentoReduzido = event.matches;
    S.pausado = movimentoReduzido;
    root.dataset.reducedMotion = String(movimentoReduzido);
    if (movimentoReduzido) {
      S.vel = S.velArrasto = 0;
      S.entrada = S.giro = null;
      S.raio = 1;
      S.psi = S.psiAlvo = G.incl;
      S.rb = S.rbAlvo = 1;
      S.tx = S.txAlvo = S.ty = S.tyAlvo = 0;
      feixes.length = 0;
      cartoes.forEach(c => c.el.classList.remove('emite'));
      pasta.classList.remove('recebe', 'completa');
      aura.classList.remove('recebe', 'completa');
    }
    pedirQuadro();
  });

  root.dataset.reducedMotion = String(movimentoReduzido);
  medir();
  if (!calmo()) { S.vel = BASE; S.raio = 0.08; S.entrada = { ini: performance.now() + 200 }; }
  // Revelar somente após posicionar cartões e rótulos: sem flash na origem (0, 0).
  desenhar(performance.now());
  root.dataset.ready = 'true';
  pedirQuadro();
})();
