/**
 * Peças comuns da CEAT "física" pelo navegador (TRT5, TRT7, TRT11, TRT18) — rota `POST /ceat/emitir`
 * do nó `rpa-ceat`. Ver docs/plataforma/camada-consultas/ceat-trt-direta.md.
 *
 * - **Ponte local** para o proxy RESIDENCIAL do IPRoyal: ele derruba o CONNECT anônimo (sem `407`),
 *   e o Chrome só manda credencial depois de um `407` — então a ponte manda a credencial já na 1ª
 *   ida. Uma ponte POR PEDIDO, com sessão residencial própria (IP novo a cada volta). Escuta só em
 *   `127.0.0.1` (proxy aberto numa rede docker é relay de graça para o vizinho).
 * - **2Captcha**: `AmazonTask` (captcha visual da AWS WAF) com o NOSSO proxy — o voucher é amarrado
 *   ao IP que resolveu — e `ImageToTextTask` para captcha de imagem.
 * - **PDF**: gravado no volume compartilhado (`/dados/app/rpa/ceat`), texto pelo `pdftotext` (o
 *   extrator PHP não lê a positiva do TRT7: fonte com glifos codificados).
 *
 * Credenciais só por env do compose (`RPA_CEAT_PROXY_*`, `TWOCAPTCHA_KEY`), nunca no código.
 */
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import * as fs from 'node:fs';
import { mkdirSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { connect as tcp } from 'node:net';
import { join } from 'node:path';

import { caminhoSeguro } from '../captura.js';
import { CODIGO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

export const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

/** Proxy residencial com sessão NOVA (IP próprio por pedido), ou null quando não configurado. */
export const proxyResidencial = () => {
  const host = (process.env.RPA_CEAT_PROXY_HOST ?? '').trim();
  const porta = Number(process.env.RPA_CEAT_PROXY_PORTA ?? 0);
  const usuario = (process.env.RPA_CEAT_PROXY_USUARIO ?? '').trim();
  const senhaBase = (process.env.RPA_CEAT_PROXY_SENHA ?? '').trim();
  if (!host || !porta || !usuario || !senhaBase) return null;

  const sufixos = [
    (process.env.RPA_CEAT_PROXY_PAIS ?? 'country-br').trim(),
    `session-ceat${randomBytes(4).toString('hex')}`,
    (process.env.RPA_CEAT_PROXY_SESSAO_TTL ?? 'lifetime-30m').trim(),
  ].filter(Boolean);

  return { host, porta, usuario, senha: [senhaBase, ...sufixos].join('_'), tipo: 'residencial' };
};

/** Proxy ISP (IPRoyal estático, por IP/mês — sem franquia de GB). Senha PURA, sem sufixo. */
export const proxyIsp = () => {
  const host = (process.env.RPA_CEAT_ISP_HOST ?? '').trim();
  const porta = Number(process.env.RPA_CEAT_ISP_PORTA ?? 0);
  const usuario = (process.env.RPA_CEAT_ISP_USUARIO ?? '').trim();
  const senha = (process.env.RPA_CEAT_ISP_SENHA ?? '').trim();
  return host && porta && usuario && senha ? { host, porta, usuario, senha, tipo: 'isp' } : null;
};

/**
 * Saída de cada TRT. Medido em 2026-09-29: o TRT11 aceita o ISP (IP fixo, custo fixo); o TRT5 NÃO —
 * bloqueia por geolocalização (`/acesso-localizacao-atual`, o IP do ISP não é brasileiro) e exige o
 * residencial `country-br`. `RPA_CEAT_ISP_TRTS` (padrão `11`) diz quem vai pelo ISP; sem ISP
 * configurado, o TRT cai no residencial.
 */
export const proxyDoTrt = (trt) => {
  const trtsIsp = String(process.env.RPA_CEAT_ISP_TRTS ?? '11').split(',').map((t) => Number(t.trim())).filter(Boolean);
  return (trtsIsp.includes(Number(trt)) ? proxyIsp() : null) ?? proxyResidencial();
};

/** Exige a saída do TRT; sem ela a rota falha ANTES de abrir navegador (a origem recusa o IPv4). */
export const exigirProxy = (trt) => {
  const p = proxyDoTrt(trt);
  if (!p) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, `Sem proxy para o TRT${trt ?? ''} (RPA_CEAT_PROXY_* / RPA_CEAT_ISP_*) — ele recusa o IP do contêiner.`);
  }
  return p;
};

/**
 * Tráfego de FUNDO do próprio Chrome — modelos do "optimization guide", atualização de componentes,
 * Safe Browsing, GCM, sincronia. Nada disso é a consulta, e o perfil nasce limpo a cada pedido, então
 * ele baixa tudo de novo SEMPRE. Medido em 2026-10-01 no TRT1: 49 MB por pedido pelo residencial
 * (37 MB `optimizationguide-pa`, 12 MB `*.gvt1.com`) contra 0,93 MB da origem + reCAPTCHA — 98% do
 * GB pago era isto, e foi o que zerou o saldo em 2 dias.
 *
 * Esses destinos saem DIRETO, pelo IP do contêiner — não são bloqueados: o navegador segue fazendo
 * o que faria, só não pela saída que se paga por GB. (`www.google.com`/`www.gstatic.com` ficam no
 * proxy: são o reCAPTCHA, e o token é amarrado ao IP.)
 */
const FUNDO_DO_CHROME = /(^|\.)(optimizationguide-pa\.googleapis\.com|update\.googleapis\.com|clientservices\.googleapis\.com|content-autofill\.googleapis\.com|safebrowsing\.googleapis\.com|safebrowsing\.google\.com|gvt1\.com|gvt2\.com|googleusercontent\.com|mtalk\.google\.com|android\.clients\.google\.com|accounts\.google\.com|clients[0-9]*\.google\.com)$/i;

export const ehFundoDoChrome = (host) => FUNDO_DO_CHROME.test(String(host ?? '').toLowerCase());

/** Sobe uma ponte local para `proxy`. Devolve `{ url, fechar }`. */
export const abrirPonte = async (proxy) => {
  const recusas = new Map();
  let bytesPeloProxy = 0;
  const cred = 'Basic ' + Buffer.from(`${proxy.usuario}:${proxy.senha}`).toString('base64');
  const servidor = createServer((_req, res) => { res.writeHead(405); res.end(); });

  servidor.on('connect', (req, cliente) => {
    const [host, porta] = String(req.url).split(':');
    if (ehFundoDoChrome(host)) {
      const direto = tcp({ host, port: Number(porta) || 443 }, () => {
        cliente.write('HTTP/1.1 200 Connection Established\r\n\r\n');
        direto.pipe(cliente);
        cliente.pipe(direto);
      });
      direto.on('error', () => cliente.destroy());
      cliente.on('error', () => direto.destroy());
      return;
    }

    const acima = tcp({ host: proxy.host, port: proxy.porta }, () => {
      acima.write(`CONNECT ${req.url} HTTP/1.1\r\nHost: ${req.url}\r\nProxy-Authorization: ${cred}\r\n\r\n`);
    });
    let lido = false;
    cliente.on('data', (bloco) => { bytesPeloProxy += bloco.length; });
    acima.on('data', (bloco) => {
      bytesPeloProxy += bloco.length;
      if (lido) return;
      lido = true;
      const status = Number(bloco.toString('latin1').split(' ')[1]);
      if (status !== 200) {
        // Erro do proxy DE CIMA, não da origem — distinguir importa (402 = nosso saldo).
        recusas.set(status, (recusas.get(status) ?? 0) + 1);
        log.aviso('ceat: proxy residencial recusou o túnel', { alvo: req.url, status });
        cliente.end(`HTTP/1.1 ${status || 502} Proxy Refused\r\n\r\n`);
        acima.destroy();
        return;
      }
      cliente.write('HTTP/1.1 200 Connection Established\r\n\r\n');
      acima.pipe(cliente);
      cliente.pipe(acima);
    });
    acima.on('error', () => cliente.destroy());
    cliente.on('error', () => acima.destroy());
  });

  await new Promise((ok) => servidor.listen(0, '127.0.0.1', ok));
  const url = `http://127.0.0.1:${servidor.address().port}`;

  return {
    url,
    /** Bytes que passaram pelo proxy pago (subida + descida), para o log de consumo do pedido. */
    bytes: () => bytesPeloProxy,
    fechar: () => new Promise((ok) => servidor.close(() => ok())),
    /** `402` do IPRoyal = o NOSSO saldo acabou (medido 2026-09-28 e 2026-09-29). */
    semSaldo: () => (recusas.get(402) ?? 0) > 0,
  };
};

/**
 * Roda `tarefa(argsDoChrome)` atrás de uma ponte nova. Falha com `402` na ponte vira
 * `CREDENCIAL_RECUSADA` explícita — senão o sintoma é "o TRT não abriu", que parece a origem.
 */
export const comPonte = async (proxy, tarefa) => {
  const ponte = await abrirPonte(proxy);
  try {
    return await tarefa([`--proxy-server=${ponte.url}`]);
  } catch (e) {
    if (ponte.semSaldo()) {
      throw new FalhaRpa(CODIGO.CREDENCIAL_RECUSADA, 'O proxy do nó recusou por falta de saldo (402 do IPRoyal). Recarregar em /app/admin/provedores.', { recuperavel: true });
    }
    throw e;
  } finally {
    // Consumo do pedido no proxy pago — o `egresso:consumo` do Laravel não vê esta banda.
    log.info('ceat: consumo do proxy no pedido', { tipo: proxy.tipo, kb: Math.round(ponte.bytes() / 1024) });
    await ponte.fechar();
  }
};

const chave2Captcha = () => {
  const k = (process.env.TWOCAPTCHA_KEY ?? '').trim();
  if (!k) throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, 'TWOCAPTCHA_KEY vazio no nó rpa-ceat.');
  return k;
};

/** Cria a tarefa no 2Captcha e espera a solução (ou null). */
export const resolver2Captcha = async (task, { tetoMs = 120000, intervaloMs = 3000 } = {}) => {
  const clientKey = chave2Captcha();
  const post = async (rota, corpo) => (await fetch(`https://api.2captcha.com/${rota}`, {
    method: 'POST',
    headers: { 'content-type': 'application/json' },
    body: JSON.stringify(corpo),
    signal: AbortSignal.timeout(30000),
  })).json();

  const criada = await post('createTask', { clientKey, task });
  if (criada.errorId) {
    log.aviso('ceat: 2captcha recusou a tarefa', { tipo: task.type, erro: criada.errorCode ?? criada.errorDescription });
    return null;
  }
  const limite = Date.now() + tetoMs;
  while (Date.now() < limite) {
    await dormir(intervaloMs);
    const r = await post('getTaskResult', { clientKey, taskId: criada.taskId }).catch(() => ({}));
    if (r.status === 'ready') return r.solution ?? null;
    if (r.errorId) {
      log.aviso('ceat: 2captcha sem solução', { tipo: task.type, erro: r.errorCode ?? r.errorDescription });
      return null;
    }
  }
  return null;
};

/** Estado da página atrás da AWS WAF: `captcha` (visual), `espera` (desafio JS rodando) ou `pagina`. */
const estadoAws = (page) => page.evaluate(() => {
  if (document.querySelector('#amzn-captcha-verify-button, #captcha-container canvas, #captcha-container button')) return 'captcha';
  // A página de desafio é só o `gokuProps` + script, sem texto. Qualquer outra coisa é a origem.
  const texto = (document.body?.innerText ?? '').trim();
  if (window.gokuProps && texto.length < 80) return 'espera';
  return document.readyState !== 'loading' && texto.length > 0 ? 'pagina' : 'espera';
}).catch(() => 'espera');

const esperarAws = async (page, ms = 40000) => {
  const limite = Date.now() + ms;
  let e = 'espera';
  while (Date.now() < limite) {
    e = await estadoAws(page);
    if (e !== 'espera') return e;
    await dormir(1000);
  }
  return e;
};

/**
 * Passa a AWS WAF da página atual. O desafio JS (`202`) o Chrome resolve sozinho; o captcha VISUAL
 * (`405`) vai ao 2Captcha `AmazonTask` com o nosso proxy → `ChallengeScript.submitCaptcha(voucher)`
 * → reload. Medido em 2026-09-28/29: ~1 em 2–3 vouchers abre a página, por isso até `voltas`.
 * Devolve quantos vouchers foram comprados (custo) — lança se não abriu.
 */
export const passarAws = async (page, proxy, { voltas = 5, rotulo = 'ceat', limite = Infinity } = {}) => {
  let vouchers = 0;
  // `limite` (timestamp): não compra voucher novo se o pedido não tem mais tempo para usá-lo.
  for (let volta = 0; volta < voltas && Date.now() < limite - 60000; volta++) {
    const estado = await esperarAws(page);
    if (estado === 'pagina') return vouchers;
    if (estado !== 'captcha') break;

    const p = await page.evaluate(() => ({
      g: window.gokuProps ?? null,
      js: [...document.scripts].map((s) => s.src).filter(Boolean),
    }));
    if (!p.g?.key) break;

    vouchers++;
    const t0 = Date.now();
    const sol = await resolver2Captcha({
      type: 'AmazonTask',
      websiteURL: page.url(),
      websiteKey: p.g.key,
      iv: p.g.iv,
      context: p.g.context,
      challengeScript: p.js.find((u) => u.includes('challenge.js')),
      captchaScript: p.js.find((u) => u.includes('captcha.js')),
      proxyType: 'http',
      proxyAddress: proxy.host,
      proxyPort: proxy.porta,
      proxyLogin: proxy.usuario,
      proxyPassword: proxy.senha,
    }, { tetoMs: Math.max(20000, Math.min(120000, limite - Date.now() - 45000)) });
    if (!sol?.captcha_voucher) {
      log.info('ceat: voucher da AWS não veio', { rotulo, volta, ms: Date.now() - t0 });
      continue;
    }

    const aplicado = await page.evaluate(async (v) => {
      try { await window.ChallengeScript.submitCaptcha(v); return 'ok'; } catch (e) { return String(e?.message ?? e).slice(0, 120); }
    }, sol.captcha_voucher);
    await page.reload({ waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
    log.info('ceat: voucher da AWS aplicado', { rotulo, volta, ms: Date.now() - t0, submit: aplicado, depois: await estadoAws(page) });
  }

  if ((await estadoAws(page)) === 'pagina') return vouchers;
  if (process.env.DEBUG_CEAT) {
    const { mkdirSync, writeFileSync } = await import('node:fs');
    mkdirSync('/dados/debug', { recursive: true });
    writeFileSync(`/dados/debug/aws-${rotulo}.html`, await page.content().catch(() => ''));
    await page.screenshot({ path: `/dados/debug/aws-${rotulo}.png` }).catch(() => {});
  }
  throw new FalhaRpa(CODIGO.DESAFIO_ANTIBOT, `A verificação anti-robô da AWS não liberou o ${rotulo} (${vouchers} voucher(s)).`, {
    recuperavel: true,
    contexto: { vouchers },
  });
};

/** Clique de MOUSE no centro do elemento — `element.click()` sintético não conta como gente. */
export const clicar = async (page, alvo) => {
  // Seletor que não aparece (desafio da AWS no meio, página trocada) é recuperável: o despachante
  // refaz o pedido com outra saída. Erro cru do puppeteer passaria direto, sem nova volta.
  const el = typeof alvo === 'string'
    ? await page.waitForSelector(alvo, { visible: true, timeout: 30000 }).catch(() => {
      throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `elemento ${alvo} não apareceu`, { recuperavel: true });
    })
    : alvo;
  await el.evaluate((e) => e.scrollIntoView({ block: 'center' }));
  await dormir(300);
  const b = await el.boundingBox();
  if (!b) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'elemento sem caixa na tela', { recuperavel: true });
  await page.mouse.click(b.x + b.width / 2, b.y + b.height / 2, { delay: 60 });
};

/** Digita como gente (limpa o campo antes). */
export const digitar = async (page, seletor, valor) => {
  const el = await page.waitForSelector(seletor, { visible: true, timeout: 30000 });
  await el.click({ clickCount: 3 });
  await page.keyboard.press('Backspace');
  await el.type(String(valor), { delay: 55 });
};

export const soDigitos = (v) => String(v ?? '').replace(/\D/g, '');

export const formatarDocumento = (d) => (d.length === 14
  ? d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5')
  : d.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4'));

const pdftotext = (arquivo) => {
  try {
    return execFileSync('pdftotext', ['-layout', arquivo, '-'], { encoding: 'utf8', timeout: 60000, maxBuffer: 64 * 1024 * 1024 });
  } catch (e) {
    log.info('ceat: pdftotext falhou', { erro: e.message });
    return '';
  }
};

/** Teto do texto devolvido ao Laravel. A lista inteira está no PDF; o veredito vem no topo. */
const TETO_TEXTO = 400000;

/** Grava o PDF no volume e devolve `{ arquivo (relativo a storage/app), texto }`. */
export const guardarPdf = (bytes, trt, documento) => {
  if (!Buffer.isBuffer(bytes) || bytes.subarray(0, 4).toString('latin1') !== '%PDF') {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `O TRT${trt} devolveu algo que não é PDF.`, { recuperavel: true });
  }
  const relativo = join('rpa', 'ceat');
  mkdirSync(caminhoSeguro(join('app', relativo)), { recursive: true });
  const nome = `ceat-trt${trt}-${documento}-${Date.now()}.pdf`;
  const absoluto = caminhoSeguro(join('app', relativo, nome));
  writeFileSync(absoluto, bytes);

  return {
    arquivo: join(relativo, nome),
    texto: pdftotext(absoluto).replace(/[ \t]+/g, ' ').replace(/\n{3,}/g, '\n\n').trim().slice(0, TETO_TEXTO),
  };
};

/**
 * reCAPTCHA v2 caixa: token do 2Captcha (sem proxy — o token do v2 não é amarrado ao IP) posto no
 * `g-recaptcha-response` da página. Devolve true se colocou.
 */
export const resolverRecaptchaV2 = async (page, sitekey) => {
  const sol = await resolver2Captcha({ type: 'RecaptchaV2TaskProxyless', websiteURL: page.url(), websiteKey: sitekey });
  const token = sol?.gRecaptchaResponse ?? sol?.token ?? null;
  if (!token) return false;
  await page.evaluate((t) => {
    for (const el of document.querySelectorAll('textarea[name="g-recaptcha-response"], #g-recaptcha-response')) {
      el.value = t;
      el.innerHTML = t;
    }
  }, token);
  return true;
};

/**
 * Downloads do Chrome vão para uma pasta própria do pedido; `esperar(ms)` devolve os bytes do 1º
 * PDF completo (ou null). Para portal que entrega a certidão como ANEXO (`Content-Disposition`),
 * que a escuta de rede não consegue ler.
 */
export const pastaDeDownload = async (page) => {
  const { mkdtempSync, readdirSync, readFileSync, rmSync } = await import('node:fs');
  const pasta = mkdtempSync('/tmp/ceat-dl-');
  const cdp = await page.createCDPSession();
  await cdp.send('Browser.setDownloadBehavior', { behavior: 'allow', downloadPath: pasta }).catch(() => {});

  const vistos = new Set();
  const esperarNovo = async (ms) => {
    const limite = Date.now() + ms;
    while (Date.now() < limite) {
      const pdf = readdirSync(pasta).find((n) => /\.pdf$/i.test(n) && !vistos.has(n));
      if (pdf) {
        await dormir(500);
        const b = readFileSync(join(pasta, pdf));
        if (b.subarray(0, 4).toString('latin1') === '%PDF') { vistos.add(pdf); return b; }
      }
      await dormir(500);
    }
    return null;
  };

  return {
    esperar: esperarNovo,
    esperarNovo,
    limpar: () => { try { rmSync(pasta, { recursive: true, force: true }); } catch { /* /tmp efêmero */ } },
  };
};

/** Grava HTML + print da tela em `/dados/debug` quando `DEBUG_CEAT` está ligado. */
export const depurar = async (page, nome) => {
  if (!process.env.DEBUG_CEAT) return;
  const { mkdirSync } = await import('node:fs');
  mkdirSync('/dados/debug', { recursive: true });
  writeFileSync(`/dados/debug/${nome}.html`, await page.content().catch(() => ''));
  await page.screenshot({ path: `/dados/debug/${nome}.png` }).catch(() => {});
};

/**
 * Digita num campo COM MÁSCARA e confere. 🔴 Medido no TRT11 (2026-09-29): com o cursor da máscara
 * no fim, o 1º dígito foi parar no final e a certidão saiu para OUTRO CNPJ (`31.129.700/0010-76`
 * no lugar de `63.112.970/0001-07`). Por isso: cursor na posição 0, só dígitos, e o valor final
 * tem de conter exatamente os dígitos pedidos — senão limpa e tenta de novo, e depois falha.
 */
export const digitarComMascara = async (page, seletor, digitos) => {
  const el = await page.waitForSelector(seletor, { visible: true, timeout: 30000 }).catch(() => {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `campo ${seletor} não apareceu`, { recuperavel: true });
  });
  for (let tentativa = 0; tentativa < 3; tentativa++) {
    await el.click();
    await el.evaluate((e) => { e.value = ''; e.dispatchEvent(new Event('input', { bubbles: true })); e.setSelectionRange?.(0, 0); });
    await dormir(200);
    await el.evaluate((e) => e.setSelectionRange?.(0, 0));
    await el.type(digitos, { delay: 70 });
    const valor = await el.evaluate((e) => e.value);
    if (soDigitos(valor) === digitos) return;
    await dormir(400);
  }
  throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `O campo ${seletor} não aceitou o documento (máscara).`, { recuperavel: true });
};

/**
 * A AWS WAF também barra chamada AJAX: o POST volta `405` com a página do captcha no CORPO, e a
 * página do app não muda (medido no "Confirmar" do TRT11, 2026-09-29). Lê o `gokuProps` e os
 * scripts desse corpo, compra o voucher, carrega o `challenge.js` na página do app (mesma origem →
 * o cookie `aws-waf-token` fica no domínio certo) e aplica `submitCaptcha`. Quem chama repete o POST.
 * Devolve true quando o voucher foi aplicado.
 */
export const passarAwsDoCorpo = async (page, proxy, corpo) => {
  const props = /gokuProps\s*=\s*(\{[\s\S]*?\})\s*;/.exec(String(corpo ?? ''));
  const scripts = [...String(corpo ?? '').matchAll(/<script[^>]+src="([^"]+)"/g)].map((m) => m[1]);
  let g = null;
  try { g = props ? JSON.parse(props[1]) : null; } catch { g = null; }
  const challenge = scripts.find((u) => u.includes('challenge.js'));
  if (!g?.key || !challenge) return false;

  const sol = await resolver2Captcha({
    type: 'AmazonTask',
    websiteURL: page.url(),
    websiteKey: g.key,
    iv: g.iv,
    context: g.context,
    challengeScript: challenge,
    captchaScript: scripts.find((u) => u.includes('captcha.js')),
    proxyType: 'http',
    proxyAddress: proxy.host,
    proxyPort: proxy.porta,
    proxyLogin: proxy.usuario,
    proxyPassword: proxy.senha,
  });
  if (!sol?.captcha_voucher) return false;

  if (!(await page.evaluate(() => Boolean(window.ChallengeScript)))) {
    await page.addScriptTag({ url: challenge }).catch(() => {});
    await page.waitForFunction(() => Boolean(window.ChallengeScript), { timeout: 20000 }).catch(() => {});
  }
  return page.evaluate(async (v) => {
    try { await window.ChallengeScript.submitCaptcha(v); return true; } catch { return false; }
  }, sol.captcha_voucher);
};

/** Junta vários PDFs num só (`pdfunite`, o mesmo do nó do CJF). */
export const juntarPdfs = (partes) => {
  const { mkdtempSync, readFileSync, rmSync } = fs;
  const pasta = mkdtempSync('/tmp/ceat-uniao-');
  try {
    const nomes = partes.map((b, i) => { const n = join(pasta, `p${i}.pdf`); writeFileSync(n, b); return n; });
    const saida = join(pasta, 'uniao.pdf');
    execFileSync('pdfunite', [...nomes, saida], { timeout: 60000 });
    return readFileSync(saida);
  } finally {
    rmSync(pasta, { recursive: true, force: true });
  }
};
