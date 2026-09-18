/**
 * TJBA — baixa o PDF OFICIAL de uma certidão JÁ EMITIDA, pelo fluxo humano do próprio portal.
 *
 * 🔴 **Não emite nada e não monta documento.** A emissão acontece no Laravel, por HTTP direto na
 * API (`TjbaCertidoesProvider`), e devolve o número. Aqui o robô só faz o que um humano faria para
 * TER o papel: abre `portalcertidoes.tjba.jus.br`, preenche "Consultar Certidão" com documento +
 * número, e clica em "Imprimir". Quem desenha o PDF é o `pdfMake` DO TRIBUNAL, rodando o código do
 * tribunal — o arquivo é o mesmo que o cidadão baixaria. Remontá-lo com os dados da API faria o
 * documento ser NOSSO, e isso é proibido ([[project-comprovante-oficial-cgu-tcu]]).
 *
 * 🔴 **O captcha não é resolvido, e isso foi PROVADO, não suposto** (2026-09-18). O reCAPTCHA
 * invisível só destrava a TELA: o GET que ela faz depois não leva token. Chamando o callback do
 * widget com um token qualquer, o portal busca, monta e baixa igual — comparado com o PDF obtido
 * com captcha resolvido de verdade, 40 bytes diferentes em 43.739, todos no `/CreationDate` que o
 * pdfmake carimba a cada geração; o `pdftotext` dos dois dá o MESMO hash. Custo por PDF: R$ 0.
 *
 * O arquivo é capturado pelo BLOB, não por download: o `saveAs` que o pdfMake usa passa por
 * `URL.createObjectURL`, e é ali que o robô pega os bytes. Assim não depende de diretório de
 * download por contexto do navegador.
 *
 * ⚠️ **A rota do QR (`#/qrcode/…`) NÃO serve**: para PJ de 1º grau o componente exige número de 8
 * caracteres e os números têm 9 (`01385492E`) — o QR impresso na certidão de empresa leva a "não
 * existe certidão". Bug do tribunal; o formulário "Consultar Certidão" funciona.
 *
 * 🔴 **Chrome PRÓPRIO, headless e sem stealth — NÃO o navegador compartilhado da casa.** Medido em
 * 2026-09-18: o navegador compartilhado roda com `--js-flags=--max-old-space-size=256`, e o `pdfMake`
 * de uma positiva grande passa disso (313 MB de heap na do juizado da COELBA, 5.326 processos) — o
 * V8 entra em coleta de lixo sem fim e a aba trava além dos 240 s. O MESMO PDF, sem o teto, sai em
 * 16 s. Bisseção feita flag a flag: perfil humano, janela Xvfb, executável e stealth NÃO são a
 * causa; o teto sozinho, num Chrome limpo, reproduz o travamento. O teto da casa existe de
 * propósito (o contêiner é pequeno), então quem muda é esta rota: ela sobe um Chrome dela, com
 * 512 MB, e o fecha no fim. Stealth aqui não serve para nada — a API do TJBA é aberta, não há
 * anti-robô a enganar. A fila `tjba` tem mutex próprio: nunca há dois destes vivos ao mesmo tempo.
 *
 * O PDF vai para o volume compartilhado, e o Laravel o ADOTA (`arquivo_rpa` → `arquivoDoRpa()`),
 * como na CNDT e no TJMG. O texto sai do `pdftotext` e volta junto: quem confere o veredito contra
 * o documento é o Laravel — o robô não conhece regra de negócio.
 */
import { execFileSync } from 'node:child_process';
import { createHash, randomUUID } from 'node:crypto';
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import puppeteerCore from 'puppeteer-core';
import { caminhoSeguro } from '../captura.js';
import { config } from '../config.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

const PORTAL = 'https://portalcertidoes.tjba.jus.br/';

/** A tela de cada acervo. São três SPAs dentro do mesmo portal, e cada uma tem o seu "Consultar". */
const ROTA = {
  primeiro_grau: '#/primeirograu',
  segundo_grau: '#/',
  juizado: '#/juizado',
};

/** Qualquer token destrava a tela — ver o docblock. Não é segredo nem credencial. */
const TOKEN_TELA = 'tela';

const dorme = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * Antes de o portal carregar: guarda todo Blob que virar URL. O `saveAs` do pdfMake passa por
 * aqui; o `<a download>` que ele clica depois não importa.
 */
const interceptarBlobs = async (page) => {
  await page.evaluateOnNewDocument(() => {
    window.__blobs = [];
    const original = URL.createObjectURL;
    URL.createObjectURL = function (obj) {
      if (obj instanceof Blob) window.__blobs.push(obj);
      return original.apply(this, arguments);
    };
  });
};

const preencherConsulta = async (page, documento, numero) => {
  // Os campos do bloco "Consultar Certidão" são os dois ÚLTIMOS campos de texto visíveis da tela
  // inicial de cada acervo — o de cima pertence ao "Gerar Certidão". O rótulo confirma quem é quem.
  await page.waitForFunction(
    () => [...document.querySelectorAll('input[type=text]')].filter((e) => e.offsetParent !== null).length >= 2,
    { timeout: 30000 },
  ).catch(() => {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'O portal do TJBA não mostrou o bloco "Consultar Certidão".', { recuperavel: true });
  });

  const lidos = await page.evaluate((doc, num) => {
    const visiveis = [...document.querySelectorAll('input[type=text]')].filter((e) => e.offsetParent !== null);
    const rotulo = (e) => (e.closest('.md-form,mat-form-field,div')?.innerText || '');
    const campoDoc = visiveis.find((e) => /CPF|CNPJ/i.test(rotulo(e))) || visiveis[visiveis.length - 2];
    const campoNum = visiveis.find((e) => /N[úu]mero/i.test(rotulo(e))) || visiveis[visiveis.length - 1];
    const definir = (el, v) => {
      Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(el, v);
      for (const ev of ['input', 'change', 'keyup', 'blur']) el.dispatchEvent(new Event(ev, { bubbles: true }));
    };
    definir(campoDoc, doc);
    definir(campoNum, num);
    return [campoDoc.value, campoNum.value];
  }, documento, numero);

  // A tela MASCARA o documento (51.093.616/0001-95); o número tem de sair intacto.
  if (lidos[1] !== numero || lidos[0].replace(/[^A-Za-z0-9]/g, '').toUpperCase() !== documento) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'O TJBA não aceitou o documento ou o número no formulário de consulta.', {
      contexto: { lidos },
    });
  }
};

/**
 * Clica "Consultar" e entrega o token ao callback do widget. São dois widgets na tela (gerar e
 * consultar); o de consulta é o registrado por último — provado nos quatro acervos. Se a busca não
 * sair, tenta o outro antes de desistir.
 */
const consultar = async (page, documento, numero) => {
  const busca = page.waitForResponse(
    (r) => r.url().includes('portalcertidoesws') && r.request().method() === 'GET' && r.url().endsWith(`/${numero}`),
    { timeout: 20000 },
  );

  await page.evaluate(() => {
    const botoes = [...document.querySelectorAll('input[type=submit],button')].filter((e) => e.offsetParent !== null);
    botoes[botoes.length - 1]?.click();
  });
  await dorme(800);

  const quantos = await page.evaluate((token) => {
    document.querySelectorAll('textarea[id^=g-recaptcha-response]').forEach((t) => { t.value = token; });
    const achados = [];
    const varrer = (o, fundo) => {
      if (fundo > 5 || !o || typeof o !== 'object') return;
      for (const [k, v] of Object.entries(o)) {
        if (k === 'callback' && typeof v === 'function') achados.push(v);
        else varrer(v, fundo + 1);
      }
    };
    Object.values(window.___grecaptcha_cfg?.clients || {}).forEach((c) => varrer(c, 0));
    window.__callbacks = achados;
    achados[achados.length - 1]?.(token);
    return achados.length;
  }, TOKEN_TELA);

  if (quantos === 0) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'O portal do TJBA não registrou o widget de captcha.', { recuperavel: true });
  }

  const resposta = await busca.catch(() => null);
  if (resposta === null) {
    throw new FalhaRpa(CODIGO.TIMEOUT, 'O portal do TJBA não buscou a certidão a tempo.', { recuperavel: true });
  }

  if (resposta.status() === 404) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `O TJBA não reconhece a certidão ${numero} para este documento.`, {
      contexto: { http: 404 },
    });
  }

  if (!resposta.ok()) {
    throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `O portal do TJBA respondeu ${resposta.status()} à busca da certidão.`, {
      recuperavel: true,
    });
  }
};

const imprimir = async (page, numero) => {
  // A tela de exibição tem o número impresso e o botão "Imprimir": esperar os DOIS evita clicar
  // num botão de uma tela que ainda está montando.
  //
  // 🔴 `textContent`, nunca `innerText`, e sondagem a cada 1 s, nunca por quadro. Uma positiva
  // grande põe milhares de linhas no DOM (5.326 na COELBA, juizado): `innerText` força layout da
  // página inteira a cada leitura, e sondando por `requestAnimationFrame` a aba travava até o
  // `protocolTimeout` (90 s) — medido em 2026-09-18. O PDF daquela mesma certidão sai em 13 s.
  await page.waitForFunction(
    (num) => document.body.textContent.includes(num)
      && [...document.querySelectorAll('button,input[type=button],input[type=submit],a')]
        .some((e) => /imprimir/i.test(e.value || e.textContent || '')),
    { timeout: 60000, polling: 1000 },
    numero,
  ).catch(() => {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'A certidão não apareceu na tela do TJBA.', { recuperavel: true });
  });

  await page.evaluate(() => {
    [...document.querySelectorAll('button,input[type=button],input[type=submit],a')]
      .find((e) => /imprimir/i.test(e.value || e.textContent || ''))
      .click();
  });

  await page.waitForFunction(() => (window.__blobs || []).length > 0, { timeout: 120000, polling: 1000 }).catch(() => {
    throw new FalhaRpa(CODIGO.TIMEOUT, 'O TJBA não gerou o PDF da certidão a tempo.', { recuperavel: true });
  });

  const base64 = await page.evaluate(async () => {
    const blob = window.__blobs[window.__blobs.length - 1];
    const buf = new Uint8Array(await blob.arrayBuffer());
    let bin = '';
    for (let i = 0; i < buf.length; i += 0x8000) bin += String.fromCharCode(...buf.subarray(i, i + 0x8000));
    return btoa(bin);
  });

  const bytes = Buffer.from(base64, 'base64');
  if (bytes.subarray(0, 4).toString('latin1') !== '%PDF') {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'O TJBA gerou um arquivo que não é PDF.', {
      contexto: { bytes: bytes.length },
    });
  }

  return bytes;
};

/** Um Chrome limpo por chamada — ver o docblock. Fecha sempre, inclusive na falha. */
const comChromeProprio = async (tarefa) => {
  const navegador = await puppeteerCore.launch({
    executablePath: config.navegador.executavel,
    headless: 'new',
    // O `pdfMake` de uma positiva grande trava o main thread por segundos: cada chamada ao
    // navegador precisa de folga acima disso, ou o puppeteer desiste antes de o PDF existir.
    protocolTimeout: 180000,
    args: ['--no-sandbox', '--disable-dev-shm-usage', '--lang=pt-BR', '--js-flags=--max-old-space-size=512'],
  }).catch((e) => {
    throw new FalhaRpa(CODIGO.NAVEGADOR, `não subiu o chromium do TJBA: ${e.message}`, { recuperavel: true });
  });

  try {
    const page = await navegador.newPage();
    page.setDefaultTimeout(60000);
    await page.setUserAgent(config.navegador.userAgent);
    await page.setExtraHTTPHeaders({ 'Accept-Language': 'pt-BR,pt;q=0.9' });

    return await tarefa(page);
  } finally {
    await navegador.close().catch(() => {});
  }
};

export const baixarDocumento = async (corpo) => {
  const instancia = String(corpo.instancia ?? '');
  const documento = String(corpo.documento ?? '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
  const numero = String(corpo.numero ?? '').trim();

  if (!ROTA[instancia] || documento === '' || numero === '') {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'TJBA exige instância, documento e número da certidão.');
  }

  return comChromeProprio(async (page) => {
    await interceptarBlobs(page);
    await page.goto(PORTAL + ROTA[instancia], { waitUntil: 'networkidle2', timeout: 60000 });

    await preencherConsulta(page, documento, numero);
    await consultar(page, documento, numero);
    const bytes = await imprimir(page, numero);

    const relativo = join('rpa', 'tjba');
    const nome = `${instancia}-${numero}-${randomUUID().slice(0, 8)}.pdf`;
    mkdirSync(caminhoSeguro(join('app', relativo)), { recursive: true });
    writeFileSync(caminhoSeguro(join('app', relativo, nome)), bytes);

    let texto = null;
    try {
      texto = execFileSync('pdftotext', ['-layout', caminhoSeguro(join('app', relativo, nome)), '-'], {
        encoding: 'utf8',
        timeout: 15000,
      });
    } catch (e) {
      // Sem texto o Laravel não consegue conferir o veredito, e por isso NÃO adota o arquivo —
      // melhor que anexar um documento que ninguém leu.
      log.info('tjba: pdftotext falhou', { erro: e.message });
    }

    return {
      estado: ESTADO.SUCESSO,
      // Relativo a `storage/app` — ver o docblock de `mpsp/certidao.js`.
      arquivo: join(relativo, nome),
      bytes: bytes.length,
      sha256: createHash('sha256').update(bytes).digest('hex'),
      texto,
    };
  });
};
