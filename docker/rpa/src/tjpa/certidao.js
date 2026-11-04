/**
 * TJPA — certidão judicial pelo portal público, por robô nosso.
 *
 * Contrato medido em 03/11/2026: `docs/provedores/tjpa/certidoes.md` (§9 o portão, §10 o nível A).
 *
 * 🟢 **A origem emite com fé pública, na hora e de graça.** Provado em alvo nosso: `CERTIDÃO
 * JUDICIAL CRIMINAL NEGATIVA`, PDF de 304 kB baixado no instante da emissão, código de controle
 * `202600377548`, validade de 30 dias. A gratuidade está escrita no próprio documento (Resoluções
 * 121/2010-CNJ, 665/25-CNJ e 013/2026 do TJPA), então o custo da fonte é só o do solver.
 *
 * 🔴 **É um fluxo de DUAS telas, e a de emissão não é a porta.** A entrada é
 * `/solicitacao-certidao` (tipo de pessoa, documento, hCaptcha, Pesquisar); `/emissao-certidaoCnpj`
 * é a CONFERÊNCIA e chega com o documento `disabled`. Robô que comece por ela trava em silêncio.
 *
 * 🔴 **São quatro chamadas, não uma, e pelo mesmo motivo da JUCER:** o captcha é vencido NESTA
 * aba, e quem classifica a imagem é o Laravel, onde mora a chave. A aba fica viva entre as
 * chamadas — `abrir` → (`desafio` → `responder`)* → `emitir`.
 *
 * `erro` na resposta da origem é o discriminador, com os dois valores medidos:
 *   · `0.0` → nada consta, e o PDF vem junto;
 *   · `1.0` → processo encontrado, com mensagem nomeada e prazo de 5 dias úteis, sem PDF.
 *
 * ⚠️ O tipo pedido é um GRUPO; quem decide o tipo FINAL é a origem (pedimos o id 11 e voltou o 8,
 * NEGATIVA). Positiva × negativa se resolve no servidor — o robô não opina sobre veredito.
 */
import { mkdir, readFile, readdir, rm } from 'node:fs/promises';
import { randomUUID } from 'node:crypto';

import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import {
  armarCaixa,
  estadoToken,
  girarAteTratavel,
  lerRodada,
  quadroDesafio,
  recarregarDesafio,
  responderDesafio,
} from '../hcaptcha-canvas.js';
import { abrirChromeHonesto } from '../navegador-honesto.js';
import { config } from '../config.js';
import { log } from '../log.js';

const PORTAL = () => config.tjpa?.portal ?? 'https://portal-certidao.tjpa.jus.br';
const ENTRADA = () => `${PORTAL()}/solicitacao-certidao`;

/** Teto de vida da aba. Cada etapa o renova: a classificação externa leva ~15 s por rodada. */
const TETO_MS = 6 * 60 * 1000;
const MAXIMO_SESSOES = 2;

const sessoes = new Map();
const dorme = (ms) => new Promise((r) => setTimeout(r, ms));

const pegar = (id) => {
  const s = sessoes.get(id);

  if (!s) {
    throw new FalhaRpa(
      CODIGO.SESSAO_EXPIRADA,
      'sessão do TJPA inexistente ou já vencida — abra outra',
      { recuperavel: true },
    );
  }

  s.expiraEm = Date.now() + TETO_MS;

  return s;
};

/**
 * Preenche o documento tecla a tecla.
 *
 * 🔴 O `p-inputmask` do PrimeNG **perde a primeira tecla** numa corrida com a inicialização da
 * máscara: `63112970000107` virou `31.129.700/0010-76`. Clicar no centro e `Ctrl+A`+`Home` não
 * resolvem. O que resolve é digitar o primeiro caractere SOZINHO, esperar, e só então o resto —
 * conferindo o valor na tela, porque o defeito é intermitente.
 */
const preencherDocumento = async (page, documento, tipoPessoa) => {
  await page.evaluate((t) => {
    const alvo = [...document.querySelectorAll('*')]
      .find((n) => n.children.length === 0 && (n.textContent || '').trim() === t);
    (alvo?.closest('button,label,div[role="radio"],.p-button') ?? alvo)?.click();
  }, tipoPessoa);
  await dorme(1200);

  const campos = await page.$$('input[type="text"]');

  if (campos.length === 0) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'a tela de entrada do TJPA não trouxe campo de documento');
  }

  for (let tentativa = 1; tentativa <= 3; tentativa++) {
    await campos[0].focus();
    await page.keyboard.down('Control');
    await page.keyboard.press('KeyA');
    await page.keyboard.up('Control');
    await page.keyboard.press('Delete');
    await dorme(250);
    await page.keyboard.type(documento[0], { delay: 0 });
    await dorme(350 * tentativa);

    for (const d of documento.slice(1)) {
      await page.keyboard.type(d, { delay: 70 });
    }

    await dorme(300);
    const valor = await campos[0].evaluate((n) => n.value);

    if (valor.replace(/\D/g, '') === documento) { return true; }

    log.aviso('tjpa: a máscara deformou o documento, repetindo', { tentativa, valor });
  }

  return false;
};

/** Abre o dropdown pelo RÓTULO INTERNO e escolhe a opção pelo texto. */
const escolherNoDropdown = async (page, marca, procurado, rotulo) => {
  const alvo = await page.evaluateHandle((m) => {
    const cands = [...document.querySelectorAll('p-dropdown, p-select, .p-dropdown, .p-select')];

    return cands.find((e) => (e.innerText || '').toLowerCase().includes(m.toLowerCase())) ?? null;
  }, marca);
  const el = alvo.asElement();

  if (!el) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `o campo "${rotulo}" não está na conferência do TJPA`, { recuperavel: true });
  }

  // 🔴 É o `.p-dropdown-label` — o span do TEXTO dentro do componente. Clicar na borda direita,
  // onde fica a seta, NÃO abre este componente: foi o que travou a sessão da tarde de 03/11.
  const label = await el.$('.p-dropdown-label, .p-select-label');

  if (!label) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `"${rotulo}" não tem rótulo interno para clicar`, { recuperavel: true });
  }

  const caixa = await label.boundingBox();
  await page.mouse.click(caixa.x + caixa.width / 2, caixa.y + caixa.height / 2);
  await dorme(1200);

  const itens = await page.evaluate(() => {
    const o = document.querySelector('.p-select-overlay, .p-dropdown-panel, .p-select-panel, .p-overlay, [role="listbox"]');

    return o
      ? [...o.querySelectorAll('.p-select-option, .p-dropdown-item, li[role="option"], [role="option"]')]
        .map((x) => (x.textContent || '').trim())
      : null;
  });

  if (!itens) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `"${rotulo}" não abriu`, { recuperavel: true });
  }

  const querido = procurado && procurado !== '' ? procurado : itens[0];
  const opcao = await page.evaluateHandle((p) => {
    const o = document.querySelector('.p-select-overlay, .p-dropdown-panel, .p-select-panel, .p-overlay, [role="listbox"]');

    return o
      ? [...o.querySelectorAll('.p-select-option, .p-dropdown-item, li[role="option"], [role="option"]')]
        .find((x) => (x.textContent || '').toUpperCase().includes(String(p).toUpperCase())) ?? null
      : null;
  }, querido);
  const op = opcao.asElement();

  if (!op) {
    await page.keyboard.press('Escape');

    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `"${querido}" não está entre as opções de ${rotulo}: ${itens.join(' · ')}`,
    );
  }

  const bb = await op.boundingBox();
  await page.mouse.click(bb.x + bb.width / 2, bb.y + bb.height / 2);
  await dorme(900);

  return { escolhido: querido, opcoes: itens };
};

/* ------------------------------------------------------------------ etapa 1: abrir */

export const abrirSessaoTjpa = async ({ documento, tipoPessoa = 'CNPJ', nascimento = null }) => {
  const doc = String(documento ?? '').replace(/\D/g, '');

  if (doc === '') {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'documento é obrigatório');
  }

  if (sessoes.size >= MAXIMO_SESSOES) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `já há ${sessoes.size} sessões do TJPA abertas (teto ${MAXIMO_SESSOES})`,
      { recuperavel: true },
    );
  }

  const id = randomUUID();
  const pasta = `/tmp/tjpa-${id}`;
  await mkdir(pasta, { recursive: true });

  const { navegador, fechar } = await abrirChromeHonesto(`tjpa-${id.slice(0, 8)}`);

  try {
    const page = (await navegador.pages())[0] ?? await navegador.newPage();
    page.setDefaultTimeout(45000);
    page.setDefaultNavigationTimeout(45000);

    // O PDF da emissão é baixado pelo navegador, não servido por URL que a gente possa buscar
    // depois — por isso o destino tem de ser nosso ANTES de qualquer clique em Emitir.
    const cdp = await page.createCDPSession();
    await cdp.send('Page.setDownloadBehavior', { behavior: 'allow', downloadPath: pasta });

    // A resposta da emissão é o que carrega `erro`, `codigoValidacao` e a validade. Guardar aqui,
    // e não ler da tela: a tela navega para a home logo depois e leva o desfecho junto.
    const respostas = [];
    page.on('response', async (res) => {
      const url = res.url();

      if (!url.includes('/api/portalcertidao/')) { return; }

      let caminho = '';
      try { caminho = new URL(url).pathname; } catch { caminho = url; }

      let corpo = null;
      try { corpo = await res.json(); } catch { corpo = null; }

      respostas.push({ status: res.status(), caminho, corpo });
    });

    await page.goto(ENTRADA(), { waitUntil: 'networkidle2', timeout: 60000 });
    await dorme(2500);

    if (!await preencherDocumento(page, doc, tipoPessoa)) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'a máscara do TJPA deformou o documento em 3 tentativas', { recuperavel: true });
    }

    if (tipoPessoa === 'CPF' && nascimento) {
      const campos = await page.$$('input[type="text"]');

      if (campos[1]) {
        const dn = String(nascimento).replace(/\D/g, '');
        await campos[1].focus();
        await page.keyboard.type(dn[0], { delay: 0 });
        await dorme(350);

        for (const d of dn.slice(1)) { await page.keyboard.type(d, { delay: 70 }); }
      }
    }

    await armarCaixa(page);

    sessoes.set(id, { navegador, page, fechar, pasta, respostas, documento: doc, tipoPessoa, expiraEm: Date.now() + TETO_MS, rodadas: 0 });
    log.info('tjpa: sessão aberta', { sessao: id, tipoPessoa });

    return { estado: ESTADO.SUCESSO, sessao: id, expiraEmMs: TETO_MS };
  } catch (e) {
    try { navegador.disconnect(); } catch { /* já solto */ }
    await fechar();
    await rm(pasta, { recursive: true, force: true }).catch(() => null);

    throw e;
  }
};

/* ------------------------------------------------------------------ etapa 2a: ler o desafio */

/**
 * Devolve o que precisa ser classificado — ou `{ pronto: true }` quando o hCaptcha já liberou.
 *
 * Gira de graça antes de devolver: classificar o enunciado adversário é jogar dinheiro fora.
 */
export const desafioSessaoTjpa = async ({ sessao }) => {
  const s = pegar(sessao);
  const { page } = s;

  const t = await estadoToken(page);

  if (t.estado !== 'pendente') {
    return { estado: ESTADO.SUCESSO, pronto: true, rodadas: s.rodadas };
  }

  const frame = quadroDesafio(page);

  if (!frame) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o desafio do hCaptcha não está aberto', { recuperavel: true });
  }

  const { texto, maxCliques, giros } = await girarAteTratavel(page, frame);

  let img;

  try {
    img = await lerRodada(page, frame);
  } catch (e) {
    // Canvas apagado depois de uma recusa não é "não pintou": é "o desafio fechou". Olhar o token
    // e, se não houver, pedir rodada nova de graça — abortar joga fora as rodadas já pagas.
    const t2 = await estadoToken(page);

    if (t2.estado !== 'pendente') {
      return { estado: ESTADO.SUCESSO, pronto: true, rodadas: s.rodadas };
    }

    if (await recarregarDesafio(page, frame)) {
      img = await lerRodada(page, frame);
    } else {
      throw e;
    }
  }

  s.desafio = { ...img, enunciado: texto };

  return {
    estado: ESTADO.SUCESSO,
    pronto: false,
    // 🔴 `forma` é o que diz ao Laravel QUAL tarefa comprar: `grade` → `classificarGrade`
    // (índices), `canvas` → `resolverCoordenadas` (pontos). A origem sorteia a forma por sessão,
    // então isto não pode ser decidido na implantação.
    forma: img.forma,
    enunciado: texto,
    imagem: img.imagem,
    referencia: img.referencia ?? null,
    linhas: img.linhas ?? null,
    colunas: img.colunas ?? null,
    maxCliques,
    animado: img.animado ?? false,
    girosGratuitos: giros,
    rodadas: s.rodadas,
  };
};

/* ------------------------------------------------------------------ etapa 2b: responder */

export const responderDesafioSessaoTjpa = async ({ sessao, resposta }) => {
  const s = pegar(sessao);

  if (!s.desafio) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'não há rodada aberta nesta sessão — peça o desafio antes');
  }

  const frame = quadroDesafio(s.page);

  if (!frame) {
    const t = await estadoToken(s.page);

    if (t.estado !== 'pendente') { return { estado: ESTADO.SUCESSO, desfecho: 'TOKEN', rodadas: s.rodadas }; }

    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o desafio fechou e não deixou token', { recuperavel: true });
  }

  s.rodadas += 1;
  const r = await responderDesafio(s.page, frame, s.desafio, resposta);
  s.desafio = null;

  log.info('tjpa: rodada de captcha respondida', { sessao, desfecho: r.estado, rodadas: s.rodadas });

  return { estado: ESTADO.SUCESSO, desfecho: r.estado, rodadas: s.rodadas };
};

/* ------------------------------------------------------------------ etapa 3: conferência */

/**
 * Atravessa o portão e devolve o que a conferência oferece — sem emitir nada.
 *
 * Serve de ponto de decisão: é aqui que se vê o catálogo REAL daquele documento. Ao PJ a origem
 * oferece 2 naturezas (Cível, Criminal), não as 4 do catálogo geral.
 */
export const pesquisarSessaoTjpa = async ({ sessao }) => {
  const s = pegar(sessao);
  const { page } = s;

  const t = await estadoToken(page);

  if (t.estado === 'pendente') {
    throw new FalhaRpa(CODIGO.CAPTCHA_RECUSADO, 'o hCaptcha ainda não liberou — não dá para pesquisar', { recuperavel: true });
  }

  const alvo = await page.evaluateHandle(() => [...document.querySelectorAll('button')]
    .find((b) => /pesquisar/i.test(b.textContent || '') && !b.disabled) ?? null);
  const botao = alvo.asElement();

  if (!botao) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o botão Pesquisar não está habilitado', { recuperavel: true });
  }

  const caixa = await botao.boundingBox();
  await page.mouse.click(caixa.x + caixa.width / 2, caixa.y + caixa.height / 2);
  await dorme(12000);

  if (!page.url().includes('emissao-certidao')) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `a pesquisa não levou à conferência (ficou em ${page.url()})`, { recuperavel: true });
  }

  return { estado: ESTADO.SUCESSO, url: page.url(), rodadas: s.rodadas };
};

/* ------------------------------------------------------------------ etapa 4: emitir */

/**
 * Emite. 🔴 **É ATO**, e por isso tem trava própria (`RPA_TJPA_PERMITIR_EMISSAO`), como o TJMG e
 * a JUCER — mesmo sendo gratuita na origem, é pedido real em nome de alguém.
 */
export const emitirSessaoTjpa = async ({ sessao, razaoSocial = '', natureza = '', tipoCertidao = '', campos = {} }) => {
  const s = pegar(sessao);
  const { page } = s;

  if (!config.tjpa?.permitirEmissao) {
    throw new FalhaRpa(
      CODIGO.FONTE_EM_MANUTENCAO,
      'emissão no TJPA está desligada por configuração (RPA_TJPA_PERMITIR_EMISSAO)',
    );
  }

  if (s.tipoPessoa === 'CNPJ') {
    const rs = await page.$('input[formcontrolname="razaoSocial"]');

    if (rs && razaoSocial !== '') {
      await rs.focus();
      await page.keyboard.type(String(razaoSocial), { delay: 45 });
    }
  }

  for (const [nome, valor] of Object.entries(campos)) {
    const campo = await page.$(`input[formcontrolname="${nome}"]`);

    if (campo && String(valor) !== '') {
      await campo.focus();
      await page.keyboard.type(String(valor), { delay: 45 });
    }
  }

  await dorme(700);
  const nat = await escolherNoDropdown(page, 'Natureza', natureza, 'Natureza da Certidão');
  await dorme(2000);
  const tip = await escolherNoDropdown(page, 'Tipo de Certidão', tipoCertidao, 'Tipo de Certidão');

  const alvo = await page.evaluateHandle(() => [...document.querySelectorAll('button')]
    .find((b) => /emitir/i.test(b.textContent || '') && !b.disabled) ?? null);
  const botao = alvo.asElement();

  if (!botao) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'o botão Emitir Certidão não ficou habilitado', { recuperavel: true });
  }

  const antes = s.respostas.length;
  const caixa = await botao.boundingBox();
  await page.mouse.click(caixa.x + caixa.width / 2, caixa.y + caixa.height / 2);
  log.info('tjpa: emissão disparada', { sessao, natureza: nat.escolhido, tipo: tip.escolhido });

  // A resposta da emissão chega em segundos; o download do PDF vem logo atrás.
  let emissao = null;
  const limite = Date.now() + 90000;

  while (Date.now() < limite && !emissao) {
    await dorme(1500);
    emissao = s.respostas
      .slice(antes)
      .find((r) => /certidao(Civel|Criminal|Eleitoral|Advocacial)/i.test(r.caminho) && r.corpo?.data) ?? null;
  }

  if (!emissao) {
    throw new FalhaRpa(CODIGO.TIMEOUT, 'a origem não respondeu à emissão dentro da espera', { recuperavel: true });
  }

  const dados = emissao.corpo.data ?? {};
  const temProcesso = Number(dados.erro ?? 0) !== 0;
  let documentoBase64 = null;
  let arquivo = null;

  if (!temProcesso) {
    // 🔴 `.crdownload` é download EM CURSO: ler ali devolve PDF truncado.
    const ateMs = Date.now() + 45000;

    while (Date.now() < ateMs && !arquivo) {
      const nomes = await readdir(s.pasta).catch(() => []);
      const pronto = nomes.find((n) => n.toLowerCase().endsWith('.pdf'));
      const baixando = nomes.some((n) => n.endsWith('.crdownload'));

      if (pronto && !baixando) { arquivo = pronto; break; }

      await dorme(1500);
    }

    if (arquivo) {
      documentoBase64 = (await readFile(`${s.pasta}/${arquivo}`)).toString('base64');
    } else {
      log.aviso('tjpa: emissão sem processo, mas o PDF não apareceu no disco', { sessao });
    }
  }

  return {
    estado: ESTADO.SUCESSO,
    // O veredito é da ORIGEM, não nosso: `erro` 0 = nada consta (com documento), 1 = processo.
    temProcesso,
    mensagem: dados.mensagem ?? null,
    titulo: dados.titulo ?? null,
    codigoValidacao: dados.codigoValidacao ?? null,
    dataEmissao: dados.dataEmissao ?? null,
    dataValidade: dados.dataValidade ?? null,
    idSolicitacao: dados.idSolicitacao ?? null,
    idTipoCertidaoFinal: dados.idTipoCertidaoFinal ?? null,
    naturezaEscolhida: nat.escolhido,
    tipoEscolhido: tip.escolhido,
    naturezasOferecidas: nat.opcoes,
    tiposOferecidos: tip.opcoes,
    documentoBase64,
    nomeArquivo: arquivo,
    rodadasCaptcha: s.rodadas,
    bruto: dados,
  };
};

/* ------------------------------------------------------------------ higiene */

export const descartarSessaoTjpa = async (id, motivo = 'pedido') => {
  const s = sessoes.get(id);

  if (!s) { return; }

  sessoes.delete(id);

  try {
    s.navegador.disconnect();
  } catch { /* já solto */ }

  await s.fechar().catch(() => null);
  await rm(s.pasta, { recursive: true, force: true }).catch(() => null);

  log.info('tjpa: sessão descartada', { sessao: id, motivo });
};

/** Sem isto, um `emitir` que nunca chega deixa um Chrome vivo dentro de 1 g de VPS. */
export const varrerSessoesTjpa = async () => {
  const agora = Date.now();

  for (const [id, s] of sessoes) {
    if (s.expiraEm <= agora) {
      await descartarSessaoTjpa(id, 'teto de espera estourou');
    }
  }
};

export const sessoesTjpaEstado = () => ({
  abertas: sessoes.size,
  teto: MAXIMO_SESSOES,
  permitirEmissao: Boolean(config.tjpa?.permitirEmissao),
});
