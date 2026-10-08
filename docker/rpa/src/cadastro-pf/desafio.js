import { CODIGO, FalhaRpa } from '../erros.js';
import {
  lerDesafio,
  MAXIMO_RODADAS_DESAFIO,
  recarregarDesafio,
  responderDesafio,
} from '../jucer/desafio.js';
import { log } from '../log.js';

/**
 * Resolve o hCaptcha da consulta pública de CPF **dentro da nossa própria aba**.
 *
 * A receita e o porquê são os do `jucer/desafio.js` (o token comprado pronto é recusado pela
 * família RFB/gov.br; aqui o 2Captcha só OLHA os ladrilhos e diz quais clicar, e quem recebe o
 * token é a nossa aba). A diferença desta página é só o GATILHO: o widget é um CHECKBOX VISÍVEL
 * (`data-size="normal"`), não o invisível disparado por botão de SPA. Então armamos clicando o
 * checkbox; o loop de ler → classificar → responder reusa as primitivas do jucer sem cópia, porque
 * elas operam no DOM do próprio hCaptcha (`.task-image`, `.task-grid`, `textarea[name=h-captcha-response]`),
 * que é igual em qualquer origem.
 *
 * Contrato do GridTask (body/rows/columns/comment/imgInstructions) é o mesmo provado em
 * `App\Services\Captcha\TwoCaptcha::classificarGrade`. Ver docs/provedores/receita-federal/cadastro-pf.md.
 */
const SEL_CHECKBOX = 'iframe[src*="frame=checkbox"], #hcaptcha iframe';

/**
 * Cliente 2Captcha (createTask/getTaskResult) inline — o nó `ceat` não vive nesta imagem delta
 * (base `rpa-cjf`), e puxar a árvore inteira do ceat só por isto seria pior que estas ~20 linhas.
 * Mesma razão de `navegador-honesto.js` ser copiado entre imagens. API v2 (JSON), não a `in.php`.
 */
const chave2Captcha = () => {
  const k = (process.env.TWOCAPTCHA_KEY ?? '').trim();

  if (!k) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, 'TWOCAPTCHA_KEY vazio no nó rpa-cadastro-pf.');
  }

  return k;
};

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

const resolver2Captcha = async (task, { tetoMs = 120000, intervaloMs = 2000 } = {}) => {
  const clientKey = chave2Captcha();
  const post = async (rota, corpo) => (await fetch(`https://api.2captcha.com/${rota}`, {
    method: 'POST',
    headers: { 'content-type': 'application/json' },
    body: JSON.stringify(corpo),
    signal: AbortSignal.timeout(30000),
  })).json();

  const criada = await post('createTask', { clientKey, task });

  if (criada.errorId) {
    log.aviso('cadastro-pf: 2captcha recusou a tarefa', { tipo: task.type, erro: criada.errorCode ?? criada.errorDescription });

    return null;
  }

  const limite = Date.now() + tetoMs;

  while (Date.now() < limite) {
    await dormir(intervaloMs);
    const r = await post('getTaskResult', { clientKey, taskId: criada.taskId }).catch(() => ({}));

    if (r.status === 'ready') return r.solution ?? null;

    if (r.errorId) {
      log.aviso('cadastro-pf: 2captcha sem solução', { tipo: task.type, erro: r.errorCode ?? r.errorDescription });

      return null;
    }
  }

  return null;
};

const tokenDaAba = (page) =>
  page
    .evaluate(() => document.querySelector('textarea[name="h-captcha-response"]')?.value ?? '')
    .catch(() => '');

/** Clica o checkbox do hCaptcha para abrir o desafio (o gatilho desta página). */
const abrirDesafio = async (page) => {
  const iframe = await page.waitForSelector(SEL_CHECKBOX, { timeout: 20000 }).catch(() => null);

  if (!iframe) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o checkbox do hCaptcha não apareceu na tela da Receita', { recuperavel: true });
  }

  const caixa = await iframe.boundingBox();

  if (!caixa) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o checkbox do hCaptcha não tem área visível', { recuperavel: true });
  }

  // O checkbox fica na borda esquerda do iframe; clicar no centro do iframe erra a marca.
  await page.mouse.move(caixa.x + 28 + Math.random() * 4, caixa.y + caixa.height / 2, { steps: 12 });
  await new Promise((r) => setTimeout(r, 250 + Math.random() * 200));
  await page.mouse.click(caixa.x + 28, caixa.y + caixa.height / 2);
};

/**
 * Devolve o `h-captcha-response` (token nascido na aba) ou `null` se esgotar as rodadas.
 */
export const resolverDesafioNaAba = async (page) => {
  const jaTem = await tokenDaAba(page);

  if (jaTem) return jaTem;

  await abrirDesafio(page);

  for (let rodada = 1; rodada <= MAXIMO_RODADAS_DESAFIO * 2; rodada++) {
    const desafio = await lerDesafio(page);

    // `pronto` é terminal mesmo sem token no objeto: o widget pode ter liberado e a leitura pegou o
    // fecho (`navegando`). Ler o textarea evita cair no classificador com `grade` indefinida.
    if (desafio.pronto) {
      return desafio.token || (await tokenDaAba(page)) || null;
    }

    const solucao = await resolver2Captcha({
      type: 'GridTask',
      body: desafio.grade,
      rows: desafio.linhas ?? 3,
      columns: desafio.colunas ?? 3,
      comment: desafio.instrucao ?? '',
      ...(desafio.referencia ? { imgInstructions: desafio.referencia } : {}),
    });

    const cliques = Array.isArray(solucao?.click) ? solucao.click.map(Number).filter((n) => n >= 1 && n <= 9) : null;

    if (!cliques) {
      log.aviso('cadastro-pf: classificação sem resposta; recarregando a rodada', { rodada });
      const recarga = await recarregarDesafio(page);

      if (!recarga.trocou) {
        throw new FalhaRpa(CODIGO.TIMEOUT, `a rodada ${rodada} não foi classificada e o desafio não recarregou`, { recuperavel: true });
      }

      continue;
    }

    const resposta = await responderDesafio(page, cliques);

    if (resposta.pronto) {
      return resposta.token || (await tokenDaAba(page)) || null;
    }
    // trocou/recusado/sumiu: segue para a próxima rodada; o teto do for encerra.
  }

  // Última chance: o widget pode ter liberado no fecho da última rodada.
  const derradeiro = await tokenDaAba(page);

  return derradeiro || null;
};
