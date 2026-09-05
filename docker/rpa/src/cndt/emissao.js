import { randomUUID } from 'node:crypto';
import { mkdir, readdir, readFile, rm, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { inflateSync } from 'node:zlib';

import { arquivar } from '../comprovante.js';
import { config, seletores } from '../config.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

/**
 * CNDT — Certidão Negativa de Débitos Trabalhistas, direto de `cndt-certidao.tst.jus.br` (TST).
 *
 * Contrato medido a R$ 0 (curl anônimo), 2026-09-01: `docs/plataforma/rpa/cndt-tst.md`.
 * Seletores: `seletores.json` → `alvos.cndt`.
 *
 * O que este módulo assume, e por quê:
 *
 * 1. **Captcha é PRÓPRIO, texto-em-imagem.** `loadCaptcha()` da página faz `GET /api` →
 *    `{tokenDesafio, imagem, audio}`. Quem resolve é o LARAVEL (OCR de imagem), como no TJMG e na
 *    JUCER — o container serve a imagem + o `tokenDesafio` e recebe a `resposta` de volta. Sem 2º
 *    cliente de captcha em Node.
 * 2. **`desafio` e `emitir` são duas entradas**, com a aba ABERTA no meio (o `tokenDesafio`,
 *    `JSESSIONID`, `INSTANCIA` e o `ViewState` morrem com ela). Padrão do TJMG: contexto isolado
 *    pendurado num `Map`, com teto e varredor.
 * 3. 🔴 **Emitir está atrás de uma TRAVA DE ATO** (`config.cndt.permitirEmissao`, default `false`).
 *    A origem é GRATUITA — a trava guarda dirigir um robô num sistema de tribunal e o gasto de
 *    OCR nosso. Com ela fechada, `desafio` monta tudo e `emitir` recusa antes de clicar: o parser
 *    se desenvolve contra a origem real sem emitir nada.
 * 4. 🔴 **Três estados no PDF.** "Negativa" e "Positiva COM EFEITOS DE NEGATIVA" são REGULARES;
 *    só "Positiva de Débitos Trabalhistas" (sem "efeitos de negativa") acusa. A classe está no
 *    TEXTO do PDF, não na tela de sucesso — a tela só diz "EMITIDA com sucesso".
 */
const alvo = () => seletores.alvos.cndt;

/** Sessões penduradas entre `abrirDesafio` e `emitir`. id => { page, contexto, documento, expiraEm } */
const sessoes = new Map();

/** CPF/CNPJ como a origem espera na tela (`onkeyup=formataCnpjCpf`): mascarado. */
export const mascararDocumento = (bruto) => {
  const d = String(bruto ?? '').replace(/\D/g, '');
  if (d.length === 11) return d.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
  if (d.length === 14) return d.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');
  throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `documento tem de ser CPF (11) ou CNPJ (14 dígitos): recebi ${d.length}`);
};

/** Escreve por ATRIBUIÇÃO (maxlength trunca digitação, não `value`) e confere quantos caracteres colaram. */
const preencher = async (page, css, valor) => {
  const escreveu = await page.evaluate((seletor, v) => {
    const campo = document.querySelector(seletor);
    if (!campo) return null;
    campo.focus();
    campo.value = v;
    campo.dispatchEvent(new Event('input', { bubbles: true }));
    campo.dispatchEvent(new Event('change', { bubbles: true }));
    return campo.value.length;
  }, css, valor);

  if (escreveu === null) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `campo ${css} não existe na tela`, { contexto: { campo: css } });
  }
  if (escreveu !== valor.length) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `o campo ${css} recebeu ${escreveu} de ${valor.length} caracteres`, {
      contexto: { campo: css, escreveu, esperado: valor.length },
    });
  }
};

/** Navega da landing até a view de emissão (`gerarCertidaoForm`). Compartilhada por `abrirDesafio` e `canario`. */
const abrirViewEmissao = async (page) => {
  const s = alvo();
  const resp = await page.goto(s.urls.inicio, { waitUntil: 'domcontentloaded' });

  if ((resp?.status() ?? 0) !== 200) {
    throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `GET /inicio.faces devolveu HTTP ${resp?.status() ?? '—'}`, { recuperavel: true });
  }
  if ((await page.$(s.landing.emitir.css)) === null) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'a landing não trouxe o botão "Emitir Certidão" — layout mudou ou a borda barrou', { recuperavel: true });
  }

  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
    page.evaluate((css) => document.querySelector(css).click(), s.landing.emitir.css),
  ]);

  await page.waitForSelector(s.emissao.cpfCnpj.css, { timeout: config.navegador.timeoutMs }).catch(() => {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'a view de emissão não montou (sem #gerarCertidaoForm:cpfCnpj)', { recuperavel: true });
  });
};

/** Qual ramo de `validarForm()` a origem está servindo. */
const lerRamoCaptcha = async (page) => {
  const s = alvo();
  const proprio = (await page.$(s.emissao.resposta.css)) !== null;
  const recaptcha = (await page.$(s.emissao.recaptchaResponse.css)) !== null;
  return proprio ? 'proprio' : (recaptcha ? 'recaptcha' : 'desconhecido');
};

/**
 * Etapa 1 — abre a tela, pega o desafio do captcha e PENDURA a sessão.
 *
 * Não preenche nada e não submete: só serve `{imagemBase64, tokenDesafio}` para o Laravel resolver
 * o OCR. R$ 0 (a tela é pública), mesmo com a trava de emissão fechada.
 */
export const abrirDesafio = async (abrirContexto, { documento }) => {
  const doc = String(documento ?? '').replace(/\D/g, '');
  if (doc.length !== 11 && doc.length !== 14) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'documento tem de ser CPF (11) ou CNPJ (14 dígitos)');
  }

  const { contexto, page } = await abrirContexto();

  try {
    await abrirViewEmissao(page);

    const ramo = await lerRamoCaptcha(page);
    if (ramo !== 'proprio') {
      // 🔴 A origem trocou para reCAPTCHA v2 (contingência do servidor). O F1 não resolve isso —
      // é caso de humano, e o canário já vigia a troca. `CAPTCHA_VISIVEL` não retenta sozinho.
      throw new FalhaRpa(CODIGO.CAPTCHA_VISIVEL, `a CNDT está servindo o ramo de captcha "${ramo}", não o próprio de imagem`, {
        recuperavel: false,
        contexto: { ramo },
      });
    }

    // `loadCaptcha()` roda no document.ready e preenche #tokenDesafio + #idImgBase64.
    await page.waitForFunction((css) => {
      const el = document.querySelector(css);
      return el && typeof el.value === 'string' && el.value.length > 20;
    }, { timeout: config.navegador.timeoutMs, polling: 200 }, alvo().emissao.tokenDesafio.css).catch(() => {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'o captcha não carregou (#tokenDesafio vazio) — GET /api falhou ou mudou', { recuperavel: true });
    });

    const s = alvo();
    let desafio = await page.evaluate((tk, img) => ({
      token: document.querySelector(tk)?.value ?? '',
      src: document.querySelector(img)?.getAttribute('src') ?? '',
    }), s.emissao.tokenDesafio.css, s.emissao.imagemCaptcha.css);

    // Fallback: se o <img> não recebeu src, busca /api na própria aba (herda cookie e INSTANCIA).
    if (!desafio.src.includes('base64,')) {
      const api = await page.evaluate(async (u) => {
        const r = await fetch(u, { headers: { accept: 'application/json' } });
        const j = await r.json();
        return { token: j.tokenDesafio ?? '', imagem: Array.isArray(j.imagem) ? j.imagem : [] };
      }, s.urls.api);

      if (!api.token || api.imagem.length === 0) {
        throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'GET /api não devolveu {tokenDesafio, imagem}', { recuperavel: true });
      }
      const bytes = Buffer.from(Int8Array.from(api.imagem).buffer);
      desafio = { token: api.token, src: `data:image/jpeg;base64,${bytes.toString('base64')}` };
    }

    const imagemBase64 = desafio.src.slice(desafio.src.indexOf('base64,') + 'base64,'.length).trim();

    const id = randomUUID();
    sessoes.set(id, {
      page,
      contexto,
      documento: doc,
      criadaEm: Date.now(),
      expiraEm: Date.now() + config.cndt.sessaoTetoMs,
    });

    log.info('cndt: desafio aberto', { sessao: id, documentoLen: doc.length, imagemBytes: imagemBase64.length });

    return {
      estado: ESTADO.SUCESSO,
      sessao: id,
      ramoCaptcha: ramo,
      tokenDesafio: desafio.token,
      imagemBase64,
      imagemMime: 'image/jpeg',
      permitirEmissao: config.cndt.permitirEmissao,
    };
  } catch (e) {
    // A aba não fica pendurada se a etapa 1 falhou.
    await page.close().catch(() => undefined);
    await contexto.close().catch(() => undefined);
    throw e;
  }
};

const exigirTrava = () => {
  if (!config.cndt.permitirEmissao) {
    throw new FalhaRpa(
      CODIGO.CREDENCIAL_RECUSADA,
      'emitir CNDT está TRAVADO no container (RPA_CNDT_PERMITIR_EMISSAO=false). A origem é gratuita, '
        + 'mas emitir dirige um robô num sistema de tribunal e gasta OCR — é decisão do Felipe, uma vez por vez.',
      { recuperavel: false },
    );
  }
};

/** A que classe o texto do PDF pertence. `null` = o texto não permite concluir (deixa o Laravel decidir). */
export const classePeloTexto = (texto) => {
  const t = (texto ?? '').toUpperCase();
  const s = alvo().pdf;
  if (t.includes(s.positivaComEfeitoNegativa)) return 'POSITIVA_COM_EFEITO_NEGATIVA';
  if (t.includes(s.negativa)) return 'NEGATIVA';
  if (t.includes(s.positiva)) return 'POSITIVA';
  return null;
};

/**
 * Texto de um PDF da CNDT, para `classePeloTexto`. A classe ("CERTIDÃO NEGATIVA" etc.) pode estar
 * no texto CRU (`latin1`) ou dentro de um stream `FlateDecode`, dependendo de como o servidor do
 * TST gera o arquivo. Junta os dois caminhos: o cru cobre o caso simples, os streams inflados
 * cobrem o comprimido, e os literais concatenados pegam texto quebrado em vários operadores de
 * exibição. Stream que não infla (imagem, fonte) é ignorado sem barulho. Sem dependência nova —
 * `zlib` é do Node, como no `tjmg/certidao.js` (§3.3 do handoff: preferir este caminho).
 *
 * 🔴 Qual caminho o texto EXIGE só se mede com um PDF real (smoke pago, §3.6). Enquanto isso, se
 * nada casar, `classePeloTexto` devolve `null` e o Laravel trata como `fatal` — nunca "negativa"
 * por omissão.
 */
export const textoDoPdf = (bytes) => {
  const cru = bytes.toString('latin1');

  // O texto da CNDT vive num stream `FlateDecode` (obj de conteúdo da página, medido no smoke de
  // 2026-09-01 — "q BT … (CERTIDÃO NEGATIVA DE DÉBITOS TRABALHISTAS)Tj …"). O brasão é uma imagem
  // JPEG à parte, num stream que NÃO infla — e o binário do JPEG está cheio de `(...)` de ruído.
  // Por isso só olhamos os streams inflados; o texto cru é fallback só se NENHUM inflar.
  const inflados = [];

  for (const m of cru.matchAll(/stream\r?\n([\s\S]*?)\r?\nendstream/g)) {
    try {
      inflados.push(inflateSync(Buffer.from(m[1], 'latin1')).toString('latin1'));
    } catch {
      // não é texto comprimido (imagem, fonte): ignora
    }
  }

  const fontes = inflados.length > 0 ? inflados : [cru];

  // Colhe os literais dos operadores de texto — `(...)Tj`, `(...)Tj` — de TODAS as fontes. É o que
  // separa a frase real dos operadores PDF e do lixo binário do JPEG.
  const literais = [];
  for (const fonte of fontes) {
    for (const lit of fonte.match(/\((?:\\.|[^()\\])*\)/g) ?? []) {
      literais.push(lit.slice(1, -1).replace(/\\([()\\])/g, '$1'));
    }
  }

  // `join(' ')` pega "CERTIDÃO NEGATIVA…" e "Certidão nº:  73869460/2026"; `join('')` pega texto
  // quebrado em operadores adjacentes sem espaço.
  return (literais.join(' ') + ' ' + literais.join(''))
    .replace(/\s+/g, ' ')
    .trim()
    .slice(0, 20000);
};

/**
 * A mensagem de erro da tela → código, sem subir chromium (o teste trava aqui).
 *
 * `CAPTCHA_RECUSADO` e `SESSAO_EXPIRADA` são recuperáveis: o provider pega um desafio novo. O
 * resto é `FORMA_INESPERADA` — a origem não emitiu e não disse por quê, e insistir não ajuda.
 */
export const classificarErroEmissao = (mensagem) => {
  const baixo = String(mensagem ?? '').toLowerCase();

  if (/caracter|c[óo]digo.*inv[áa]lid|captcha|imagem/.test(baixo)) {
    return { codigo: CODIGO.CAPTCHA_RECUSADO, recuperavel: true };
  }
  if (/sess[ãa]o|expir|viewstate|tempo/.test(baixo)) {
    return { codigo: CODIGO.SESSAO_EXPIRADA, recuperavel: true };
  }

  return { codigo: CODIGO.FORMA_INESPERADA, recuperavel: false };
};

/**
 * Etapa 2 — preenche documento + resposta do captcha, submete e baixa o PDF.
 *
 * 🔴 Só roda com `RPA_CNDT_PERMITIR_EMISSAO=true`. A sessão é ONE-SHOT: descartada no fim, dê certo
 * ou não. Falhou o captcha? O caminho é `abrirDesafio` de novo — nunca reusar esta.
 */
export const emitir = async ({ sessao: id, resposta }) => {
  exigirTrava();

  const sessao = sessoes.get(id);
  if (!sessao) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, `sessão ${id} não existe (expirou ou nunca abriu)`, { recuperavel: false });
  }

  const { page } = sessao;
  const s = alvo();
  const conta = 'cndt';

  try {
    if (String(resposta ?? '').trim() === '') {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'resposta do captcha vazia');
    }

    await preencher(page, s.emissao.cpfCnpj.css, mascararDocumento(sessao.documento));
    await preencher(page, s.emissao.resposta.css, String(resposta).trim().toLowerCase());

    // 🔴 DETECÇÃO POR VISIBILIDADE/VALOR, não por presença. Medido no smoke de 2026-09-01:
    //  - `#divSucesso`, `#divErro` e a frase "Certidão EMITIDA com sucesso." estão SEMPRE no DOM
    //    (mostrados/escondidos por JS);
    //  - a `emissao-view.html` limpa já traz `emissaoCertidao?pfnc=<n>` HARD-CODED em exemplos do
    //    script — regex de innerHTML dá falso-positivo em toda página, inclusive nas de erro.
    // O sinal REAL de sucesso é o servidor pôr `gerarCertidaoForm:podeFazerDownload` = 'true' na
    // re-renderização; o de erro é `<ul class="erros"><li>…` dentro de `areaMensagemErro`.
    const cdp = await page.target().createCDPSession();
    const dlDir = join('/tmp', `cndt-dl-${randomUUID()}`);
    await mkdir(dlDir, { recursive: true });
    await cdp.send('Page.setDownloadBehavior', { behavior: 'allow', downloadPath: dlDir }).catch(() => undefined);

    // Só OBSERVA (sem `setRequestInterception`, que atrapalha o download do Chromium) para pegar o
    // `pfnc` real que o `fazerDownload()` navega.
    let pfncNavegado = null;
    const onReq = (req) => {
      const u = req.url();
      if (u.includes('/emissaoCertidao?pfnc=')) {
        pfncNavegado = u.match(/pfnc=(\d+)/)?.[1] ?? pfncNavegado;
      }
    };
    page.on('request', onReq);

    let veredito;
    try {
      const espera = page.waitForFunction(() => {
        const erroLi = document.querySelector('#mensagens .erros li, #gerarCertidaoForm\\:areaMensagemErro .erros li');
        if (erroLi && (erroLi.textContent || '').trim()) return { r: 'erro', msg: erroLi.textContent.trim() };

        const divErro = document.getElementById('divErro');
        if (divErro && getComputedStyle(divErro).display !== 'none' && divErro.getClientRects().length) {
          return { r: 'erro', msg: (divErro.textContent || '').trim() };
        }

        const pfd = document.getElementById('gerarCertidaoForm:podeFazerDownload');
        if (pfd && pfd.value === 'true') return { r: 'sucesso' };

        const divOk = document.getElementById('divSucesso');
        if (divOk && getComputedStyle(divOk).display !== 'none' && divOk.getClientRects().length) return { r: 'sucesso' };

        return false;
      }, { timeout: config.navegador.timeoutMs, polling: 200 });

      await page.evaluate((css) => document.querySelector(css).click(), s.emissao.emitir.css);

      veredito = await espera.then((h) => h.jsonValue()).catch(() => ({ r: 'timeout' }));

      // Sucesso mas o `fazerDownload()` (que roda no `onstop` do a4j) ainda não disparou a
      // navegação: força a chamada e dá tempo do download começar.
      if (veredito.r === 'sucesso') {
        await page.evaluate(() => { try { fazerDownload(); } catch (e) { /* já rodou */ } }).catch(() => undefined);
      }
    } finally {
      page.off('request', onReq);
    }

    if (veredito.r !== 'sucesso') {
      const msg = veredito.msg || await page.evaluate(() => {
        const el = document.querySelector('#mensagens, #divErro, #gerarCertidaoForm\\:areaMensagemErro');
        return el ? (el.textContent || '').trim() : '';
      }).catch(() => '');

      const comprovante = await arquivar(page, { conta, rotulo: 'emitir-erro' });
      const { codigo, recuperavel } = classificarErroEmissao(msg);
      const padrao = {
        [CODIGO.CAPTCHA_RECUSADO]: 'a origem recusou a resposta do captcha',
        [CODIGO.SESSAO_EXPIRADA]: 'sessão expirada na origem',
        [CODIGO.FORMA_INESPERADA]: 'a origem não emitiu e não disse por quê',
      };

      return { estado: ESTADO.FALHA, codigo, recuperavel, mensagem: msg || padrao[codigo], comprovante };
    }

    // Espera o Chromium terminar de baixar o PDF no dlDir (arquivo sem `.crdownload`).
    let bytes = null;
    try {
      for (let i = 0; i < 40 && bytes === null; i++) {
        await new Promise((res) => setTimeout(res, 400));
        const arquivos = await readdir(dlDir).catch(() => []);
        const pronto = arquivos.find((f) => !f.endsWith('.crdownload'));
        if (pronto) {
          bytes = await readFile(join(dlDir, pronto));
        }
      }
    } finally {
      await rm(dlDir, { recursive: true, force: true }).catch(() => undefined);
    }

    if (bytes === null || bytes.length === 0) {
      const comprovante = await arquivar(page, { conta, rotulo: 'emitir-sem-pdf' });
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `a emissão fechou mas o PDF não baixou (pfnc=${pfncNavegado ?? '?'})`, { contexto: { comprovante } });
    }

    log.info('cndt: PDF baixado', { pfnc: pfncNavegado, bytes: bytes.length });

    if (bytes.subarray(0, 4).toString('latin1') !== '%PDF') {
      const comprovante = await arquivar(page, { conta, rotulo: 'emitir-sem-pdf' });
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `/emissaoCertidao não devolveu PDF (começa com ${JSON.stringify(bytes.subarray(0, 8).toString('latin1'))})`, { contexto: { comprovante } });
    }

    const carimbo = new Date().toISOString().replace(/[:.]/g, '-');
    const rel = join(conta, `${conta}__certidao__${carimbo}.pdf`);
    const abs = join(config.comprovante.diretorio, rel);
    await mkdir(join(config.comprovante.diretorio, conta), { recursive: true });
    await writeFile(abs, bytes, { mode: 0o640 });

    const textoPdf = textoDoPdf(bytes);
    const classe = classePeloTexto(textoPdf);

    const comprovante = await arquivar(page, { conta, rotulo: `emitir-${(classe ?? 'indefinido').toLowerCase()}` });

    log.info('cndt: certidão EMITIDA', { classe, bytes: bytes.length, pdf: rel });

    return {
      estado: ESTADO.SUCESSO,
      resultado: {
        classe,                                  // NEGATIVA | POSITIVA_COM_EFEITO_NEGATIVA | POSITIVA | null
        regular: classe === null ? null : classe !== 'POSITIVA',
        // 🔴 Relativo a `storage/app`, começando em `rpa/` — é o que `ComprovanteArquivador
        // ::adotarArquivoDoRpa` exige (o volume é o mesmo, o caminho não: `/dados/app/rpa` aqui,
        // `storage/app/rpa` no Laravel). Mesma convenção do `tjmg/certidao.js` (`caminhoRelativo`).
        pdfCaminhoLaravel: join('rpa', rel),
        pdfCaminhoContainer: abs,
        // O parser fino (número da certidão, datas) fica para o LARAVEL: `RpaCndtProvider` roda
        // `CndtFonte::codigoValidador()` — a MESMA regex que valida o documento — sobre este texto.
        // O container entrega o arquivo, a classe sniffada e o texto extraído do PDF (streams
        // `FlateDecode` inflados + literais `(...)Tj`), nada mais.
        textoPdf,
        comprovante,
      },
    };
  } finally {
    await descartarSessao(id, 'emissão concluída (sessão é one-shot)');
  }
};

/**
 * Canário — valida a FORMA da tela pública. R$ 0: não resolve captcha, não emite.
 *
 * Dois estados: a forma bate (`SUCESSO`) ou não (`FALHA`). O ramo do captcha é checagem CRÍTICA —
 * se a origem trocar para reCAPTCHA, o F1 não emite mais e isso tem de virar alerta.
 */
export const canario = async (page) => {
  const s = alvo();
  const checagens = [];
  const reg = (nome, ok, esperado, obtido, critico = true) => checagens.push({ nome, ok, esperado, obtido, critico });

  try {
    const resp = await page.goto(s.urls.inicio, { waitUntil: 'domcontentloaded' });
    reg('http.inicio', resp?.status() === 200, 200, resp?.status() ?? null);

    for (const [nome, def] of Object.entries(s.landing)) {
      const presente = (await page.$(def.css)) !== null;
      reg(`landing.${nome}`, presente, def.css, presente ? 'presente' : 'AUSENTE', Boolean(def.critico));
    }

    await Promise.all([
      page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
      page.evaluate((css) => document.querySelector(css)?.click(), s.landing.emitir.css),
    ]).catch(() => undefined);

    for (const [nome, def] of Object.entries(s.emissao)) {
      if (!def.critico) continue;
      const presente = (await page.$(def.css)) !== null;
      reg(`emissao.${nome}`, presente, def.css, presente ? 'presente' : 'AUSENTE');
    }

    const ramo = await lerRamoCaptcha(page);
    reg('captcha.ramo_proprio', ramo === 'proprio', 'proprio', ramo);

    // Shape de GET /api, sem baixar os megabytes de áudio.
    const api = await page.evaluate(async (u) => {
      try {
        const r = await fetch(u, { headers: { accept: 'application/json' } });
        const j = await r.json();
        return { http: r.status, tokenLen: (j.tokenDesafio || '').length, imagem: Array.isArray(j.imagem) ? j.imagem.length : 0 };
      } catch (e) {
        return { http: 0, erro: String(e) };
      }
    }, s.urls.api);
    reg('api.http', api.http === 200, 200, api.http);
    reg('api.tokenDesafio', api.tokenLen > 20, '> 20 chars', api.tokenLen);
    reg('api.imagem', api.imagem > 100, '> 100 bytes', api.imagem);
  } catch (e) {
    reg('canario.execucao', false, 'sem exceção', e.message);
  }

  const comprovante = await arquivar(page, { conta: 'cndt', rotulo: 'canario' }).catch(() => null);
  const quebradas = checagens.filter((c) => c.critico && !c.ok);
  const estado = quebradas.length === 0 ? ESTADO.SUCESSO : ESTADO.FALHA;
  const ramoRuim = quebradas.some((c) => c.nome === 'captcha.ramo_proprio');

  return {
    estado,
    codigo: estado === ESTADO.SUCESSO ? null : (ramoRuim ? CODIGO.CAPTCHA_VISIVEL : CODIGO.FORMA_INESPERADA),
    versaoSeletores: seletores.versao,
    medidoEm: s.medidoEm,
    checagens,
    quebradas: quebradas.map((c) => c.nome),
    comprovante,
    custo: { emissoes: 0, ocr: 0, reais: 0 },
  };
};

/** Fecha e esquece uma sessão pendurada. Idempotente — chamada de três lugares. */
export const descartarSessao = async (id, motivo) => {
  const sessao = sessoes.get(id);
  if (!sessao) return;
  sessoes.delete(id);
  try {
    await sessao.page.close();
    await sessao.contexto.close();
  } catch {
    // aba já morta era o objetivo
  }
  log.info('cndt: sessão descartada', { sessao: id, motivo });
};

/** Varredor das sessões abandonadas (um `emitir` que nunca chega). */
export const varrerSessoesCndt = async () => {
  const agora = Date.now();
  for (const [id, sessao] of sessoes) {
    if (sessao.expiraEm <= agora) {
      await descartarSessao(id, 'teto de espera do OCR estourou');
    }
  }
};

export const sessoesCndtEstado = () => ({
  abertas: sessoes.size,
  maximo: config.cndt.sessoesMax,
  tetoMs: config.cndt.sessaoTetoMs,
  permitirEmissao: config.cndt.permitirEmissao,
});
