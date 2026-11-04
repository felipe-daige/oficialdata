/**
 * hCaptcha de CANVAS, vencido dentro da nossa própria aba.
 *
 * Irmão de `jucer/desafio.js`, que resolve a OUTRA forma do mesmo widget. A diferença não é de
 * estilo, é de DOM, e confundir as duas custa uma corrida inteira:
 *
 * | | `jucer/desafio.js` | **este arquivo** |
 * |---|---|---|
 * | O que a origem mostra | 9 × `.task-image` em `.task-grid` | **um `canvas`**, zero `.task-image` |
 * | O que o serviço externo responde | índices de ladrilho, 1-based | **pontos `{x,y}` em pixel** |
 * | Tarefa no 2Captcha | `GridTask` | **`CoordinatesTask`** |
 *
 * Medido no portal de certidões do TJPA em 2026-11-03. Apontar o módulo da JUCER para um canvas
 * devolve *"o hCaptcha não abriu desafio"* **com o desafio aberto na tela** — ele procura nove
 * ladrilhos que não existem, e o sintoma é indistinguível de widget que não carregou.
 *
 * 🔴 **Por que não se compra o token pronto.** Em 2026-11-03 CapSolver e 2Captcha tiraram o
 * hCaptcha do catálogo: sem linha na tabela de preços, fora do índice da API, páginas dedicadas em
 * 404. A nossa conta ainda ACEITA `HCaptchaTask` num endpoint legado, mas sem fila atrás — é daí
 * que vem o *"Workers could not solve the Captcha"* crônico. E mesmo quando havia fila, o token
 * comprado carregava a sessão, o IP e o navegador de quem resolveu, e a origem recusava
 * (`ERL0033800` no gov.br). Aqui o serviço externo só OLHA a imagem e aponta; quem move o mouse,
 * quem conversa com o `hcaptcha.com` e quem recebe o token é esta aba.
 *
 * 🔴 **Girar é de graça; classificar é pago.** O widget tem `.refresh.button`, e a origem SORTEIA
 * o enunciado. Censo de 8 giros no TJPA: "elementos idênticos" 3/8 e "laços fechados" 3/8, ambos
 * tratáveis; "ícone que é diferente" 1/8, de uma resposta só; e **"o número que pertence a este
 * grupo" 1/8**, que é a variante adversária — foto coberta por barras verticais com dígitos
 * escondidos — e que o trabalhador genérico não acerta. Uma corrida caiu nela e pagou 4
 * classificações sem vencer. Ler o enunciado e recarregar ANTES de pagar é a economia mais barata
 * deste caminho, e é o que `girarAteTratavel` faz.
 */
import { CODIGO, FalhaRpa } from './erros.js';
import { log } from './log.js';

/** Enunciados por tratabilidade MEDIDA. O que não casa aqui é recarregado antes de pagar. */
export const ENUNCIADOS_TRATAVEIS = Object.freeze([
  { re: /id[êe]nticos/i, maxCliques: null },
  { re: /[íi]cone que [ée] diferente/i, maxCliques: 1 },
  { re: /la[çc]os fechados/i, maxCliques: null },
]);

/** A variante que o trabalhador genérico não resolve. Sempre recarregar. */
export const ENUNCIADO_ADVERSARIO = /n[úu]mero que pertence/i;

const SEL = Object.freeze({
  canvas: 'canvas',
  grade: '.task-grid',
  ladrilho: '.task-image',
  referencia: '.challenge-example .image-wrapper',
  enunciado: '#prompt-question, .prompt-text',
  envio: '.button-submit',
  recarregar: '.refresh.button, .refresh',
  erro: '.display-error',
  caixa: 'iframe[src*="frame=checkbox"]',
  token: 'textarea[name="h-captcha-response"]',
});

/**
 * Piso para separar quadro de REPINTURA de imagem real.
 *
 * 🔴 Não serve de sinal de completude, e tratá-lo como tal já custou uma classificação: o canvas
 * passa por 112 kB ANTES de completar e o recorte saiu com o terço direito em branco. Serve só
 * para descartar os 2-7 kB de um canvas apagado.
 */
const PISO_BYTES = 40 * 1024;
const MAXIMO_GIROS = 6;

const dorme = (ms) => new Promise((r) => setTimeout(r, ms));

export const quadroDesafio = (page) => page.frames().find((f) => /frame=challenge/.test(f.url())) ?? null;

/**
 * Lê o token do campo que o PRÓPRIO widget preenche.
 *
 * Contexto destruído no meio da pergunta é o desfecho FELIZ, não erro: quer dizer que a página já
 * seguiu adiante com o token na mão.
 */
export const estadoToken = (page) =>
  page
    .evaluate((sel) => ({ valor: document.querySelector(sel)?.value ?? '' }), SEL.token)
    .then((r) => (r.valor ? { estado: 'pronto', token: r.valor } : { estado: 'pendente', token: null }))
    .catch(() => ({ estado: 'navegando', token: null }));

export const enunciadoDe = (frame) =>
  frame.$eval(SEL.enunciado, (e) => e.innerText.trim()).catch(() => '');

/** O canvas do desafio, recortado quando parou de mudar. */
export const canvasEstavel = async (page, frame, opcoes = {}) => {
  const el = await frame.$(SEL.canvas);

  if (!el) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o canvas do desafio não está no iframe', { recuperavel: true });
  }

  return areaEstavel(page, el, opcoes);
};

/**
 * Qual FORMA o hCaptcha serviu nesta rodada.
 *
 * 🔴 **A forma varia por SESSÃO, não por site** — medido no TJPA em 03/11: o mesmo sitekey serviu
 * quatro enunciados diferentes em oito giros. Logo, robô que só sabe uma forma quebra sozinho um
 * dia, sem ninguém ter mudado nada do nosso lado nem do lado da origem. Por isso o driver detecta
 * a cada rodada em vez de confiar numa decisão tomada na implantação.
 *
 * `grade` → 9 ladrilhos, resposta por índice (`GridTask`).
 * `canvas` → imagem única, resposta por coordenada (`CoordinatesTask`).
 */
export const formaDoDesafio = async (frame) => {
  const quantos = await frame.$$eval(SEL.ladrilho, (n) => n.length).catch(() => 0);

  if (quantos === 9) { return 'grade'; }

  const temCanvas = await frame.$(SEL.canvas).then((e) => Boolean(e)).catch(() => false);

  if (temCanvas) { return 'canvas'; }

  return quantos > 0 ? 'grade' : null;
};

/**
 * Recorta o canvas só quando ele PAROU de mudar, e devolve também se o desafio é animado.
 *
 * 🔴 Duas regras, porque há dois regimes e uma só não cobre os dois:
 *
 *  · **Estático** — o mesmo hash aparece duas vezes. Não exigir que sejam quadros VIZINHOS: a
 *    repintura periódica do widget derruba o recorte para 6-7 kB a cada ~10 s e separa dois
 *    quadros bons com um ruim no meio. Medido: 207 kB estável a partir de ~2,4 s, com quedas a
 *    6 kB em t+6,5 s e t+16,6 s.
 *  · **Animado** — hash NENHUM se repete. Medido: 13 quadros seguidos, 13 hashes distintos, entre
 *    57 e 93 kB. Ali a regra do hash nunca converge e o portão morre sem sequer classificar. O
 *    sinal que resta é o TAMANHO ter parado de variar: três quadros dentro de ±12 %.
 */
export const areaEstavel = async (page, el, { tetoMs = 20000, piso = PISO_BYTES } = {}) => {
  const caixa = await el.boundingBox();

  if (!caixa || caixa.width < 10 || caixa.height < 10) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a área do desafio não tem tamanho visível', { recuperavel: true });
  }

  const clip = {
    x: Math.round(caixa.x),
    y: Math.round(caixa.y),
    width: Math.round(caixa.width),
    height: Math.round(caixa.height),
  };
  const limite = Date.now() + tetoMs;
  const vistos = new Map();
  const janela = [];
  let ultimo = null;

  while (Date.now() < limite) {
    const b64 = await page.screenshot({ encoding: 'base64', clip });
    const bytes = Math.floor((b64.length * 3) / 4);
    ultimo = bytes;

    if (bytes >= piso) {
      const chave = `${bytes}:${b64.length}:${b64.slice(0, 64)}:${b64.slice(-64)}`;
      const n = (vistos.get(chave) ?? 0) + 1;
      vistos.set(chave, n);

      if (n >= 2) {
        return { imagem: b64, caixa, bytes, assinatura: chave, animado: false, forma: 'canvas' };
      }

      janela.push(bytes);

      if (janela.length > 3) { janela.shift(); }

      if (janela.length === 3 && Math.max(...janela) / Math.min(...janela) <= 1.12) {
        return { imagem: b64, caixa, bytes, assinatura: chave, animado: true, forma: 'canvas' };
      }
    } else {
      // Quadro de repintura invalida a janela: 2 kB entre dois quadros bons não é "estável".
      janela.length = 0;
    }

    await dorme(500);
  }

  throw new FalhaRpa(
    CODIGO.TIMEOUT,
    `o canvas do desafio não estabilizou em ${Math.round(tetoMs / 1000)} s (último quadro: ${Math.round((ultimo ?? 0) / 1024)} kB)`,
    { recuperavel: true },
  );
};

/**
 * Recorta a GRADE de 9 ladrilhos e a imagem de referência, quando há.
 *
 * 🔴 A referência é recortada da TELA, nunca baixada pela URL: o `.image` do exemplo é uma TIRA
 * com as variantes empilhadas, e baixar a URL faz o serviço classificar a errada. É a mesma lição
 * que o `jucer/desafio.js` pagou em 2026-08-29.
 */
export const gradeEstavel = async (page, frame, { tetoMs = 20000 } = {}) => {
  const alvo = await frame.$(SEL.grade);

  if (!alvo) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a grade do desafio não está no iframe', { recuperavel: true });
  }

  const estavel = await areaEstavel(page, alvo, { tetoMs, piso: PISO_BYTES });

  const temReferencia = await frame
    .evaluate((sel) => {
      const el = document.querySelector(`${sel} .image`) || document.querySelector(sel);

      return Boolean(el) && /imgs\.hcaptcha\.com/.test(getComputedStyle(el).backgroundImage);
    }, SEL.referencia)
    .catch(() => false);

  let referencia = null;

  if (temReferencia) {
    const ref = await frame.$(SEL.referencia);
    // Piso bem menor: a referência tem 90×90, e exigir 40 kB dela reprovaria toda rodada boa.
    referencia = ref ? (await areaEstavel(page, ref, { tetoMs: 8000, piso: 4 * 1024 }).catch(() => null))?.imagem ?? null : null;
  }

  return { ...estavel, referencia, forma: 'grade', linhas: 3, colunas: 3 };
};

/**
 * Lê a rodada corrente na forma que a origem serviu — é por aqui que todo robô novo deve entrar.
 *
 * Devolve `{ forma: 'grade'|'canvas', imagem, referencia?, ... }`. Quem chama escolhe a tarefa:
 * `grade` → `TwoCaptcha::classificarGrade` (índices); `canvas` → `::resolverCoordenadas` (pontos).
 */
export const lerRodada = async (page, frame, opcoes = {}) => {
  const forma = await formaDoDesafio(frame);

  if (forma === 'grade') { return gradeEstavel(page, frame, opcoes); }

  if (forma === 'canvas') { return canvasEstavel(page, frame, opcoes); }

  throw new FalhaRpa(
    CODIGO.FORMA_INESPERADA,
    'o desafio do hCaptcha não é grade nem canvas — forma nova, medir antes de pagar',
    { recuperavel: true },
  );
};

/**
 * Recarrega o desafio — DE GRAÇA — até cair num enunciado que o trabalhador resolve.
 *
 * Devolve o enunciado escolhido e o teto de cliques dele. Esgotados os giros, paga no que houver:
 * desistir também custa, porque o portão inteiro recomeça.
 */
export const girarAteTratavel = async (page, frame, { maximoGiros = MAXIMO_GIROS } = {}) => {
  for (let giro = 0; giro <= maximoGiros; giro++) {
    const texto = await enunciadoDe(frame);
    const casado = ENUNCIADOS_TRATAVEIS.find((p) => p.re.test(texto));

    if (casado) {
      if (giro > 0) { log.info('hcaptcha-canvas: girei até um enunciado tratável', { giros: giro, texto }); }

      return { texto, maxCliques: casado.maxCliques, giros: giro };
    }

    const botao = await frame.$(SEL.recarregar);

    if (!botao) {
      log.aviso('hcaptcha-canvas: sem botão de recarregar; vou classificar neste enunciado', { texto });

      return { texto, maxCliques: null, giros: giro };
    }

    log.info('hcaptcha-canvas: enunciado não tratável, recarregando de graça', {
      texto,
      adversario: ENUNCIADO_ADVERSARIO.test(texto),
    });

    const b = await botao.boundingBox();
    await page.mouse.click(b.x + b.width / 2, b.y + b.height / 2);
    await dorme(2600);
  }

  const texto = await enunciadoDe(frame);
  log.aviso('hcaptcha-canvas: esgotei os giros gratuitos', { texto });

  return { texto, maxCliques: null, giros: maximoGiros };
};

/** Arma o widget clicando o QUADRADO da caixa — 20 px da borda, não o centro do iframe. */
export const armarCaixa = async (page, { esperaMs = 45000 } = {}) => {
  await page
    .waitForFunction((sel) => Boolean(document.querySelector(sel)), { timeout: esperaMs }, SEL.caixa)
    .catch(() => {
      throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a caixa do hCaptcha não apareceu na tela', { recuperavel: true });
    });

  const alvo = await page.$(SEL.caixa);
  const caixa = await alvo.boundingBox();

  if (!caixa) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a caixa do hCaptcha não tem área visível', { recuperavel: true });
  }

  await page.mouse.move(caixa.x - 40, caixa.y - 20);
  await dorme(150 + Math.random() * 200);
  await page.mouse.move(caixa.x + 20, caixa.y + caixa.height / 2);
  await dorme(180 + Math.random() * 220);
  await page.mouse.click(caixa.x + 20, caixa.y + caixa.height / 2);
  await dorme(4000);
};

/**
 * Clica o que a classificação apontou e manda o botão de envio.
 *
 * `resposta` depende da FORMA lida: lista de índices 1-based na grade, lista de `{x,y}` no canvas.
 * No canvas a conversão para a página usa as dimensões reais do PNG (cabeçalho IHDR), e não 1:1
 * presumido — `devicePixelRatio` diferente de 1 deslocaria todo clique sem avisar.
 *
 * Depois do envio existem QUATRO futuros, e confundi-los custa caro:
 *  1. acabou — o campo do formulário recebe o token;
 *  2. outra rodada — a imagem muda (ou o enunciado, quando é animado);
 *  3. verificando — o quadro some da tela alguns segundos ANTES de o token chegar;
 *  4. recusado — e o aviso está SEMPRE no DOM: o que muda é a OPACIDADE do pai.
 */
export const responderDesafio = async (page, frame, img, resposta, { tetoMs = 40000 } = {}) => {
  // 🔴 TOKEN ANTES DO IFRAME, sempre: entre ler a rodada e voltar com a resposta passam ~15 s de
  // classificação, e nesse intervalo o hCaptcha pode ter liberado sozinho. Perguntar pelo iframe
  // primeiro transforma esse desfecho feliz em SELETOR_AUSENTE e descarta a sessão inteira.
  const antes = await estadoToken(page);

  if (antes.estado !== 'pendente') {
    return { estado: 'TOKEN', token: antes.token };
  }

  // Fora do centro exato: clique no pixel exato é padrão geométrico, e padrão é o que a
  // pontuação comportamental procura.
  const jitter = (m = 4) => (Math.random() - 0.5) * m;
  const clicar = async (x, y) => {
    await page.mouse.move(x, y);
    await dorme(90 + Math.random() * 150);
    await page.mouse.click(x, y);
    await dorme(160 + Math.random() * 240);
  };

  if (img.forma === 'grade') {
    // 🔴 `resposta` aqui é 1-based: é o que o 2Captcha devolve em `solution.click`, e converter no
    // meio do caminho é onde um off-by-one vira ladrilho errado e rodada perdida.
    const ladrilhos = await frame.$$(SEL.ladrilho);

    if (ladrilhos.length !== 9) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `esperava 9 ladrilhos e achei ${ladrilhos.length}`, { recuperavel: true });
    }

    for (const n of resposta) {
      const i = Number(n) - 1;

      if (!Number.isInteger(i) || i < 0 || i > 8) {
        throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `índice de clique fora da grade: ${n}`);
      }

      const c = await ladrilhos[i].boundingBox();

      if (!c) { continue; }

      await clicar(c.x + c.width / 2 + jitter(c.width * 0.4), c.y + c.height / 2 + jitter(c.height * 0.4));
    }
  } else {
    // Escala PNG → página: o recorte é a caixa do elemento, então hoje é 1:1 — mas ler o IHDR
    // deixa isso verdadeiro também se o `devicePixelRatio` mudar, em vez de presumido.
    const png = Buffer.from(img.imagem, 'base64');
    const escalaX = img.caixa.width / png.readUInt32BE(16);
    const escalaY = img.caixa.height / png.readUInt32BE(20);

    for (const p of resposta) {
      await clicar(img.caixa.x + Number(p.x) * escalaX + jitter(), img.caixa.y + Number(p.y) * escalaY + jitter());
    }
  }

  const envio = await frame.$(SEL.envio);

  if (!envio) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o botão de envio do desafio sumiu', { recuperavel: true });
  }

  const rotulo = await envio.evaluate((e) => (e.innerText || '').trim()).catch(() => '');
  const caixa = await envio.boundingBox();
  await page.mouse.click(caixa.x + caixa.width / 2, caixa.y + caixa.height / 2);

  log.info('hcaptcha: rodada respondida', { forma: img.forma, cliques: resposta.length, botao: rotulo });

  const limite = Date.now() + tetoMs;
  let desfecho = 'TELA_PARADA';

  while (Date.now() < limite) {
    const t = await estadoToken(page);

    if (t.estado !== 'pendente') {
      return { estado: 'TOKEN', token: t.token };
    }

    const atual = quadroDesafio(page);

    if (!atual) {
      desfecho = 'VERIFICANDO';
      await dorme(700);
      continue;
    }

    const recusou = await atual
      .evaluate((sel) => {
        const c = document.querySelector(sel);

        return Boolean(c) && Number(getComputedStyle(c).opacity) > 0.1;
      }, SEL.erro)
      .catch(() => false);

    if (recusou) {
      return { estado: 'RECUSADO' };
    }

    // 🔴 A assinatura da rodada é a IMAGEM quando o desafio é estático — o enunciado se repete
    // entre rodadas (medido: o mesmo texto 4 vezes seguidas) e detectar por texto trava a espera
    // inteira à toa. No animado não há imagem estável, e aí o enunciado volta a ser o sinal.
    if (img.animado) {
      const texto = await enunciadoDe(atual);

      if (texto && texto !== img.enunciado) { return { estado: 'OUTRA_RODADA' }; }
    } else {
      // Vale para grade e para canvas estático: a IMAGEM é a assinatura da rodada. O enunciado
      // não serve porque se repete entre rodadas (medido: o mesmo texto 4 vezes seguidas).
      const nova = await lerRodada(page, atual, { tetoMs: 4000 }).catch(() => null);

      if (nova && nova.assinatura !== img.assinatura) { return { estado: 'OUTRA_RODADA' }; }
    }

    await dorme(700);
  }

  return { estado: desfecho };
};

/**
 * Pede uma rodada nova pelo recarregar do próprio widget.
 *
 * 🔴 Existe porque depois de uma recusa o widget **apaga o canvas** e o deixa parado em ~2 kB
 * (medido: 20 quadros iguais). Isso não é "não pintou", é "o desafio fechou" — tratar como falha
 * mata um portão que ainda tinha rodadas, e as já pagas vão junto.
 */
export const recarregarDesafio = async (page, frame) => {
  const botao = await frame.$(SEL.recarregar);

  if (!botao) { return false; }

  const b = await botao.boundingBox();

  if (!b) { return false; }

  await page.mouse.click(b.x + b.width / 2, b.y + b.height / 2);
  await dorme(3000);

  return true;
};
