import { writeFile } from 'node:fs/promises';

import { CODIGO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

/**
 * Resolve o desafio VISUAL do hCaptcha **dentro da nossa própria aba**.
 *
 * Contrato medido e o porquê: docs/provedores/jucer/junta-comercial-ro.md §4.3
 *
 * 🔴 **A diferença para o caminho antigo é de onde o token NASCE, e é ela que faz funcionar.**
 * Comprar o token pronto de uma farm entrega um `h-captcha-response` bem formado que o gov.br
 * recusa (`ERL0033800`/`ERL0000900`, medido em 2026-08-29 nos dois modos do 2Captcha): o token
 * carrega a sessão, o IP e o navegador de QUEM RESOLVEU, e nada disso é nosso. Aqui o serviço
 * externo só faz uma coisa — **olhar 9 ladrilhos e dizer quais clicar**. Quem move o mouse, quem
 * conversa com o `hcaptcha.com` e quem recebe o token é a nossa aba. Do lado da origem, o token é
 * indistinguível do de um humano nesta máquina, porque é exatamente isso que ele é.
 *
 * O DOM do desafio, medido em 2026-08-29 (3 corridas, `sitekey 93b08d40-…`):
 *
 * ```
 * iframe[src*="frame=challenge"]          400×600, dentro da página do Login Único
 *   .challenge-container
 *     .challenge-prompt > .prompt-text    o enunciado, que MUDA a cada rodada
 *     .challenge-example .image-wrapper   90×90 — a imagem de REFERÊNCIA
 *     .challenge .challenge-view
 *       .task-grid
 *         .task > .task-image  × 9        120×120, em 3×3, ordem de leitura
 *     .button-submit                      "Avançar"
 * ```
 *
 * 🔴 **A referência é recortada da TELA, nunca baixada pela URL.** O `.image` do exemplo é uma
 * TIRA de 90×360 posicionada por `background-position`: baixar a URL traz as quatro variantes
 * empilhadas, e o serviço classifica a errada. Quem tem 90×90 é o `.image-wrapper`, e o recorte
 * dele é o que o olho vê.
 *
 * 🔴 **O clique é `page.mouse`, em coordenada da PÁGINA, nunca `element.click()`.** O
 * `boundingBox()` do puppeteer já devolve o ladrilho em coordenadas da página principal mesmo ele
 * morando num iframe de outra origem (medido: ladrilho 0 em `[494,281]` = iframe em `484,151` mais
 * `10,130` de deslocamento interno). Evento sintético de DOM não carrega `isTrusted`, e é
 * justamente o que o hCaptcha pontua.
 */

const FRAME_DESAFIO = /frame=challenge/;

/** Botão real de cada operação do Login Único. Medido em 2026-08-29 no `#loginData`. */
const BOTAO = Object.freeze({
  'login-certificate': '#login-certificate',
  'enter-account-id': '#enter-account-id',
});

const SEL = Object.freeze({
  grade: '.task-grid',
  ladrilho: '.task-image',
  referencia: '.challenge-example .image-wrapper',
  instrucao: '.prompt-text',
  avancar: '.button-submit',
  recarregar: '.refresh.button',
  erro: '.display-error',
});

/** Teto de rodadas. O gov.br pediu 2 nas medições; 6 dá folga sem virar torneira de dinheiro. */
const MAXIMO_RODADAS = 6;

/**
 * Dispara o widget invisível em modo `async` e guarda a promessa NA PÁGINA.
 *
 * 🔴 O `{ async: true }` não é detalhe de estilo: sem ele o hCaptcha chama o callback da própria
 * página, que é `document.getElementById('loginData').submit()` — a tela se envia sozinha, pelo
 * caminho do CPF, sem o `operation=login-certificate`. Com ele o token volta na promessa e o envio
 * continua sendo nosso.
 *
 * Idempotente: chamar duas vezes na mesma aba abriria um segundo desafio e queimaria o primeiro.
 */
export const armarDesafio = async (page, { operacao = 'login-certificate', cpf = null } = {}) => {
  page.__jucerNasceuEm ??= Date.now();

  await page.waitForFunction(() => typeof window.hcaptcha?.execute === 'function', { timeout: 60000 })
    .catch(() => {
      throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o widget do hCaptcha não carregou na tela do gov.br', { recuperavel: true });
    });

  await page.waitForFunction(
    () => [...document.querySelectorAll('iframe')].some((f) => /hcaptcha/.test(f.src)),
    { timeout: 60000 },
  ).catch(() => {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o iframe do hCaptcha não apareceu', { recuperavel: true });
  });

  const jaArmado = await page.evaluate(() => Boolean(window.__jucerArmado));

  if (jaArmado) return;

  const botao = BOTAO[operacao];

  if (!botao) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `operação desconhecida: ${operacao}`);
  }

  const alvo = await page.$(botao);

  if (!alvo) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `o botão ${botao} não está na tela do gov.br`);
  }

  // 🔴 A PÁGINA conduz o token do começo ao fim. Nós só clicamos.
  //
  // A tentação é chamar `hcaptcha.execute({ async: true })`, pegar o token e montar o envio — foi o
  // que se tentou em 2026-08-29, e o gov.br devolveu `Captcha inválido` (`ERL0000900` pelo CPF,
  // `ERL0033800` pelo certificado) mesmo com o token nascido NESTA aba. Duas medições explicam por
  // quê, e as duas contradizem o que a sessão anterior supunha:
  //
  //  · `accountId` **não é `required`** — a validação HTML5 nunca foi o obstáculo, e remover o
  //    atributo (como se fazia) só produzia um envio que navegador nenhum faz;
  //  · o `textarea[name=h-captcha-response]` **já existe dentro do formulário**, criado pelo
  //    widget. Injetar um campo nosso, mais um `g-recaptcha-response` que a página não tem, era
  //    divergir do envio real em dois pontos ao mesmo tempo.
  //
  // Clicando no botão de verdade, quem chama o `hcaptcha`, quem preenche o campo, quem arma o
  // `operation` e quem envia é o JavaScript do próprio gov.br — pelo caminho que ele espera. Nosso
  // trabalho fica sendo um só: clicar nos ladrilhos que a classificação apontar.
  await page.evaluate(() => { window.__jucerArmado = true; });

  // O CPF é digitado quando existe — é o que a operação `enter-account-id` exige, e serve de sonda
  // de diagnóstico pelo caminho que NÃO usa o certificado. Digitado tecla a tecla porque o campo
  // tem máscara, e colar o valor de uma vez deixa o `input` sem os eventos que ela escuta.
  if (cpf) {
    const campo = await page.$('#accountId');

    if (campo) {
      await campo.click();
      await campo.type(String(cpf), { delay: 60 });
    }
  }

  const caixa = await alvo.boundingBox();

  if (caixa) {
    await page.mouse.move(caixa.x + caixa.width / 2, caixa.y + caixa.height / 2);
    await new Promise((r) => setTimeout(r, 120 + Math.random() * 200));
    await page.mouse.click(caixa.x + caixa.width / 2, caixa.y + caixa.height / 2);
  } else {
    await alvo.click();
  }

  log.info('jucer: login disparado pelo botão da própria página', { operacao, botao });
};

/**
 * O sinal de "acabou" agora é o CAMPO DO FORMULÁRIO, não uma variável nossa.
 *
 * Quem preenche `textarea[name=h-captcha-response]` é o widget, e a página envia sozinha logo em
 * seguida — por isso a leitura tem de tolerar a navegação já em curso: contexto destruído no meio
 * da pergunta é o desfecho FELIZ, não erro.
 */
const estadoDoToken = (page) =>
  page
    .evaluate(() => {
      const campo = document.querySelector('textarea[name="h-captcha-response"]');
      const valor = campo?.value ?? '';

      return { estado: valor.length > 0 ? 'pronto' : 'pendente', token: valor || null, erro: null };
    })
    .catch(() => ({ estado: 'navegando', token: null, erro: null }));

const frameDoDesafio = (page) => page.frames().find((f) => FRAME_DESAFIO.test(f.url())) ?? null;

/** Recorte de um elemento que vive no iframe, em PNG base64, pela coordenada da página. */
const recortar = async (page, handle, rotulo) => {
  const caixa = await handle.boundingBox();

  if (!caixa || caixa.width < 2 || caixa.height < 2) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `${rotulo} sem área visível na tela`, { recuperavel: true });
  }

  return page.screenshot({
    encoding: 'base64',
    clip: {
      x: Math.round(caixa.x),
      y: Math.round(caixa.y),
      width: Math.round(caixa.width),
      height: Math.round(caixa.height),
    },
  });
};

/**
 * Guarda em disco exatamente o que vai para o classificador.
 *
 * 🔴 Sem isto, `Workers could not solve the Captcha` é indistinguível de "recortei a tela cedo
 * demais e mandei uma grade de spinners" — e os consertos são opostos. A evidência é o que separa
 * desafio difícil de defeito nosso, e ela não se reproduz: a rodada morre com a sessão.
 */
const guardarRodada = async ({ instrucao, grade, referencia }) => {
  const carimbo = `${Date.now()}`;
  const base = `/dados/app/rpa-recon-jucer/${carimbo}`;

  try {
    await writeFile(`${base}-grade.png`, Buffer.from(grade, 'base64'));

    if (referencia) {
      await writeFile(`${base}-referencia.png`, Buffer.from(referencia, 'base64'));
    }

    await writeFile(`${base}-instrucao.txt`, instrucao ?? '');
  } catch (e) {
    // Evidência é diagnóstico, não produto: falhar aqui não pode derrubar um login que ia passar.
    log.aviso('jucer: não consegui guardar a evidência da rodada', { erro: e.message });
  }
};

/** Print da tela inteira quando o desafio empaca — a rodada não se reproduz depois. */
const guardarTela = async (page, rotulo) => {
  try {
    await page.screenshot({ path: `/dados/app/rpa-recon-jucer/${Date.now()}-${rotulo}.png` });
  } catch (e) {
    log.aviso('jucer: não consegui guardar o print da tela parada', { erro: e.message });
  }
};

/**
 * Impressão digital da rodada: as URLs dos 9 ladrilhos.
 *
 * Serve para responder "o Avançar trocou de rodada ou a tela ficou parada?" — sem isso, uma rodada
 * que não avança vira laço infinito pagando classificação a cada volta.
 */
const assinaturaDaRodada = (frame) =>
  frame.evaluate((sel) =>
    [...document.querySelectorAll(sel)]
      .map((t) => {
        const bg = getComputedStyle(t.querySelector('.image') || t).backgroundImage;

        return (bg.match(/imgs\.hcaptcha\.com\/([\w-]{8,})/)?.[1] ?? bg).slice(0, 24);
      })
      .join('|'), SEL.ladrilho);

/**
 * 🔴 **Espera os PIXELS, não a propriedade CSS.**
 *
 * O `background-image` do ladrilho aponta para o CDN muito antes de a imagem existir na tela: entre
 * as duas coisas há o download, a decodificação e o fade de entrada do widget. Recortar no meio
 * disso devolve uma grade BRANCA — 1,2 kB de PNG contra ~220 kB de uma real — e o classificador
 * responde qualquer coisa sobre nada. Foi exatamente o que aconteceu na corrida de 2026-08-29:
 * rodadas 1, 3 e 6 vieram inteiras e 2, 4 e 5 vieram em branco, alternando com o clique no
 * "Avançar". Três respostas aleatórias em seis é o suficiente para o hCaptcha nunca liberar.
 *
 * `Image.decode()` é o único sinal que resolve DEPOIS de o bitmap estar pronto para pintar; os dois
 * quadros seguintes cobrem a transição de opacidade.
 */
const esperarPintar = async (frame, { timeoutMs = 15000 } = {}) => {
  const pintou = await frame
    .waitForFunction(
      async (sel) => {
        const ladrilhos = [...document.querySelectorAll(sel.ladrilho)];

        if (ladrilhos.length !== 9) return false;

        // 🔴 TODOS os nove, nunca "os que já têm". Filtrar pelos que já carregaram declara pintura
        // completa com um ladrilho na tela — foi a grade de 27 kB da corrida de 2026-08-29, com
        // 1 de 9 imagens e oito quadrados cinzas, que o classificador respondeu a esmo.
        const urls = ladrilhos.map((el) => {
          const alvo = el.querySelector('.image') || el;

          return getComputedStyle(alvo).backgroundImage.match(/url\("?([^")]+)"?\)/)?.[1] ?? null;
        });

        if (urls.some((u) => !u || !/^https?:/.test(u))) return false;

        // `decode()` é o único sinal que resolve DEPOIS de o bitmap estar pronto para pintar.
        const prontas = await Promise.all(
          urls.map((u) => {
            const img = new Image();
            img.src = u;

            return img.decode().then(() => true).catch(() => false);
          }),
        );

        return prontas.every(Boolean);
      },
      { timeout: timeoutMs, polling: 300 },
      { ladrilho: SEL.ladrilho },
    )
    .then(() => true)
    .catch(() => false);

  if (!pintou) {
    log.aviso('jucer: a grade não confirmou pintura completa dentro da espera');
  }

  // Dois quadros depois do decode: o primeiro fecha o layout, o segundo compõe a opacidade do fade.
  await frame
    .evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))))
    .catch(() => null);

  return pintou;
};

/**
 * PNG de uma área da tela, com **guarda contra imagem vazia ou pela metade**.
 *
 * A espera acima resolve o caso normal; esta guarda resolve o resto. O sinal é o tamanho do PNG:
 * quadrado cinza uniforme comprime a quase nada, foto não comprime. Os três regimes foram medidos
 * na mesma tela em 2026-08-29:
 *
 * | grade 380×380        | bytes    |
 * |----------------------|----------|
 * | branca (0 de 9)      | ~1,2 kB  |
 * | 1 de 9 carregados    | ~27 kB   |
 * | completa             | 170-230 kB |
 *
 * Por isso o piso da grade é 60 kB e não 6 kB: 6 kB deixava passar a grade pela metade, e uma
 * classificação sobre oito quadrados cinzas é resposta aleatória paga a preço cheio.
 */
const PISO_GRADE = 60 * 1024;
const PISO_REFERENCIA = 4 * 1024;

const recortarComGarantia = async (page, frame, handle, rotulo, piso) => {
  for (let tentativa = 1; tentativa <= 5; tentativa++) {
    const b64 = await recortar(page, handle, rotulo);
    const bytes = Math.floor((b64.length * 3) / 4);

    if (bytes >= piso) return b64;

    log.aviso('jucer: recorte incompleto; esperando a pintura', { rotulo, tentativa, bytes, piso });

    await esperarPintar(frame, { timeoutMs: 6000 });
  }

  throw new FalhaRpa(
    CODIGO.FORMA_INESPERADA,
    `${rotulo} não pintou por inteiro depois de 5 tentativas`,
    { recuperavel: true },
  );
};

/**
 * Lê a rodada corrente: enunciado, referência e a grade, prontos para a classificação.
 *
 * Devolve `{ token }` quando o hCaptcha já liberou sem desafio — acontece, e tratar como erro
 * jogaria fora um login que já estava pronto.
 */
// 60 s, não 25: a leitura agora inclui decodificar 10 imagens e até 4 retentativas de recorte por
// peça. O teto antigo estourava no meio da própria guarda que evita a grade em branco.
export const lerDesafio = async (page, { esperaMs = 60000 } = {}) => {
  const limite = Date.now() + esperaMs;

  while (Date.now() < limite) {
    const t = await estadoDoToken(page);

    // Campo preenchido OU contexto já trocando: nos dois casos o captcha caiu e a página seguiu.
    if (t.estado === 'pronto' || t.estado === 'navegando') {
      return { pronto: true, token: t.token, navegando: t.estado === 'navegando' };
    }

    const frame = frameDoDesafio(page);

    if (frame) {
      const ladrilhos = await frame.$$(SEL.ladrilho).catch(() => []);

      if (ladrilhos.length === 9) {
        await esperarPintar(frame);

        const [instrucao, referenciaEl, gradeEl] = await Promise.all([
          frame.$eval(SEL.instrucao, (e) => e.innerText.trim()).catch(() => ''),
          frame.$(SEL.referencia),
          frame.$(SEL.grade),
        ]);

        if (!gradeEl) {
          throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a grade do desafio não está no iframe', { recuperavel: true });
        }

        const grade = await recortarComGarantia(page, frame, gradeEl, 'a grade', PISO_GRADE);

        // A referência pode não existir: há rodadas de enunciado puramente textual, e nelas o
        // `imgInstructions` simplesmente não vai na tarefa. Perguntar ANTES pelo background evita
        // queimar 4 s de retentativa numa caixa que nunca vai ter imagem — e esses 4 s saem da
        // janela em que o desafio ainda aceita resposta.
        const temReferencia = await frame
          .evaluate(
            (sel) => {
              const el = document.querySelector(`${sel} .image`) || document.querySelector(sel);

              return Boolean(el) && /imgs\.hcaptcha\.com/.test(getComputedStyle(el).backgroundImage);
            },
            SEL.referencia,
          )
          .catch(() => false);

        const referencia = temReferencia
          ? await recortarComGarantia(page, frame, referenciaEl, 'a referência', PISO_REFERENCIA).catch(() => null)
          : null;

        await guardarRodada({ instrucao, grade, referencia });

        return {
          pronto: false,
          instrucao,
          grade,
          referencia,
          linhas: 3,
          colunas: 3,
          assinatura: await assinaturaDaRodada(frame),
        };
      }
    }

    await new Promise((r) => setTimeout(r, 700));
  }

  throw new FalhaRpa(
    CODIGO.TIMEOUT,
    'o hCaptcha não abriu desafio nem devolveu token dentro da espera',
    { recuperavel: true },
  );
};

/**
 * Clica os ladrilhos escolhidos e manda "Avançar".
 *
 * `cliques` é **1-based**, porque é o que o 2Captcha devolve em `solution.click` — converter no
 * meio do caminho é onde um off-by-one vira ladrilho errado e rodada perdida.
 */
export const responderDesafio = async (page, cliques) => {
  // 🔴 O TOKEN VEM ANTES DO IFRAME na ordem das perguntas, sempre.
  //
  // Entre ler a rodada e voltar com a resposta passam ~20 s de classificação, e nesse intervalo o
  // hCaptcha pode ter liberado sozinho — o desafio fecha e o token aparece. Perguntar pelo iframe
  // primeiro transformava esse desfecho FELIZ em `SELETOR_AUSENTE` e descartava a sessão inteira,
  // que foi como a corrida de 2026-08-29 morreu na rodada 3 com as três grades já pagas.
  const antesDeTudo = await estadoDoToken(page);

  if (antesDeTudo.estado === 'pronto' || antesDeTudo.estado === 'navegando') {
    log.info('jucer: o hCaptcha liberou durante a classificação; a resposta já não era necessária');

    return { pronto: true, token: antesDeTudo.token, navegando: antesDeTudo.estado === 'navegando' };
  }

  const frame = frameDoDesafio(page);

  if (!frame) {
    throw new FalhaRpa(
      CODIGO.SELETOR_AUSENTE,
      'o desafio fechou durante a classificação e não deixou token',
      { recuperavel: true },
    );
  }

  const ladrilhos = await frame.$$(SEL.ladrilho);

  if (ladrilhos.length !== 9) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `esperava 9 ladrilhos e achei ${ladrilhos.length}`, { recuperavel: true });
  }

  const antes = await assinaturaDaRodada(frame);

  for (const n of cliques) {
    const i = Number(n) - 1;

    if (!Number.isInteger(i) || i < 0 || i > 8) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `índice de clique fora da grade: ${n}`);
    }

    const caixa = await ladrilhos[i].boundingBox();

    if (!caixa) continue;

    // Um pouco fora do centro exato: nove cliques no pixel central dos nove ladrilhos é padrão
    // geométrico, e padrão é o que a pontuação comportamental procura.
    const jitter = (medida) => (Math.random() - 0.5) * medida * 0.4;

    await page.mouse.move(caixa.x + caixa.width / 2 + jitter(caixa.width), caixa.y + caixa.height / 2 + jitter(caixa.height));
    await new Promise((r) => setTimeout(r, 90 + Math.random() * 160));
    await page.mouse.click(caixa.x + caixa.width / 2 + jitter(caixa.width), caixa.y + caixa.height / 2 + jitter(caixa.height));
    await new Promise((r) => setTimeout(r, 140 + Math.random() * 220));
  }

  const avancar = await frame.$(SEL.avancar);

  if (!avancar) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o botão Avançar sumiu do desafio', { recuperavel: true });
  }

  const caixaBotao = await avancar.boundingBox();
  await page.mouse.click(caixaBotao.x + caixaBotao.width / 2, caixaBotao.y + caixaBotao.height / 2);

  log.info('jucer: rodada de captcha respondida', {
    cliques: cliques.join(','),
    ladrilhos: ladrilhos.length,
    // A janela do desafio é curta: saber quanto cada rodada consome é o que separa "resposta
    // errada" de "chegamos tarde".
    idadeDaAbaS: Math.round((Date.now() - (page.__jucerNasceuEm ?? Date.now())) / 1000),
  });

  // Depois do "Avançar" existem TRÊS futuros, e confundi-los custa caro:
  //
  //  1. acabou       — a promessa do `execute` resolve com o token;
  //  2. outra rodada — as imagens trocam (a assinatura muda);
  //  3. verificando  — o desafio some da tela por alguns segundos ANTES de o token chegar.
  //
  // O 3 é o que enganava: a espera antiga de 20 s expirava com a grade fechada e a assinatura
  // igual, e isso era relatado como "recusa silenciosa" — abortando um login que ia passar.
  const limite = Date.now() + 45000;
  let sumiu = false;

  while (Date.now() < limite) {
    const t = await estadoDoToken(page);

    if (t.estado === 'pronto' || t.estado === 'navegando') {
      return { pronto: true, token: t.token, navegando: t.estado === 'navegando' };
    }

    const atual = frameDoDesafio(page);

    if (!atual) {
      // Sem iframe é o estado 3: o widget está verificando. Só o token encerra.
      sumiu = true;
    } else {
      const agora = await assinaturaDaRodada(atual).catch(() => null);

      if (agora && agora !== antes) return { pronto: false, trocou: true };

      // 🔴 O aviso de recusa está SEMPRE no DOM; o que muda é a OPACIDADE do pai.
      //
      // `.display-error > .error-text` já contém "Por favor, tentar novamente." desde o primeiro
      // quadro, com `.display-error { opacity: 0 }`. Procurar o texto no `innerText` casa em toda
      // rodada, inclusive nas normais — e foi assim que uma corrida inteira reportou "recusado" seis
      // vezes seguidas, gastando as seis classificações sem nunca esperar o token.
      const recusou = await atual
        .evaluate((sel) => {
          const caixa = document.querySelector(sel);

          return Boolean(caixa) && Number(getComputedStyle(caixa).opacity) > 0.1;
        }, SEL.erro)
        .catch(() => false);

      if (recusou) {
        log.aviso('jucer: o hCaptcha recusou a resposta e vai repetir a rodada');

        return { pronto: false, trocou: true, recusado: true };
      }
    }

    await new Promise((r) => setTimeout(r, 600));
  }

  await guardarTela(page, 'rodada-parada');

  return { pronto: false, trocou: false, sumiu };
};

/**
 * Pede uma rodada NOVA ao hCaptcha, pelo botão de recarregar do próprio widget.
 *
 * Existe porque `Workers could not solve the Captcha` acontece — e abortar o login por causa dela
 * joga fora as rodadas já pagas. Recarregar troca as imagens e custa uma classificação nova, que é
 * mais barato que recomeçar o login inteiro (o `authorization_id` morre junto).
 */
export const recarregarDesafio = async (page) => {
  const frame = frameDoDesafio(page);

  if (!frame) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'não há desafio aberto para recarregar', { recuperavel: true });
  }

  const antes = await assinaturaDaRodada(frame);
  const botao = await frame.$(SEL.recarregar);

  if (!botao) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o botão de recarregar sumiu do desafio', { recuperavel: true });
  }

  const caixa = await botao.boundingBox();
  await page.mouse.click(caixa.x + caixa.width / 2, caixa.y + caixa.height / 2);

  const limite = Date.now() + 15000;

  while (Date.now() < limite) {
    const atual = frameDoDesafio(page);
    const agora = atual ? await assinaturaDaRodada(atual).catch(() => antes) : antes;

    if (agora && agora !== antes) {
      log.info('jucer: desafio recarregado');

      return { trocou: true };
    }

    await new Promise((r) => setTimeout(r, 600));
  }

  return { trocou: false };
};

export const MAXIMO_RODADAS_DESAFIO = MAXIMO_RODADAS;
