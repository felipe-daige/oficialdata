/**
 * CRF FGTS — Certificado de Regularidade do FGTS, direto na CAIXA, sem provedor pago.
 *
 * 🔴 **A porta de rede é a parte difícil, não a tela.** `consulta-crf.caixa.gov.br` tem DUAS
 * camadas, medidas em 2026-09-27/28:
 *
 *   1. **Azion** barra IP de datacenter, de qualquer país: `403` da VPS SP e da Hetzner, com curl ou
 *      com Chrome real. O proxy residencial e o mobile do IPRoyal nem chegam lá — o próprio IPRoyal
 *      recusa o CONNECT para `*.gov` (`X-Response-Origin: proxy-server`) até KYC + US$ 500 gastos.
 *      O que passa é o proxy **ISP (estático)** do IPRoyal, onde o KYC sozinho libera `.gov`.
 *   2. **ShieldSquare/Radware** (`validate.perfdrive.com`): `curl` pelo MESMO proxy cai num desafio
 *      hCaptcha; o **Google Chrome real passa direto**. Por isso aqui é navegador, e o navegador
 *      honesto da CND Federal: `spawn` do binário + `puppeteer.connect`, sem stealth.
 *
 * Por isso o egresso é PRÓPRIO desta rota (`RPA_CRF_PROXY_*`) e não o `RPA_PROXY_*` do contêiner:
 * aquele vale para o navegador inteiro e mandaria ONR/TJMG/JUCER por um IP que ninguém pediu.
 *
 * ✅ **Depois das camadas, a tela não tem captcha nenhum.** Tipo (CNPJ=1 · CPF=3) + inscrição →
 * "Consultar" → "Obtenha o Certificado" → "Visualizar", que é a página imprimível com número e
 * validade. Com o navegador QUENTE (ver `obterPagina`): ~7 s a primeira, ~3 s as seguintes — eram
 * 11–18 s com Chrome novo por consulta (2026-09-28).
 *
 * 🔴 **O robô NÃO decide veredito.** Devolve a situação que a CAIXA escreveu, o texto e o PDF; quem
 * transforma em Regular/Indeterminado/estorno é a fonte do Laravel — mesma regra de `/portal/buscar`.
 * Situação que não casa com nenhuma forma medida é FALHA: tela quebrada nunca vira "regular".
 */
import { spawn } from 'node:child_process';
import { mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import puppeteer from 'puppeteer-core';

import { caminhoSeguro } from '../captura.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

const PAGINA = 'https://consulta-crf.caixa.gov.br/consultacrf/pages/consultaEmpregador.jsf';

const dorme = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * O que a CAIXA escreveu sobre o empregador, em uma de quatro formas.
 *
 *  - `REGULAR`: "A empresa abaixo identificada esta REGULAR no FGTS." (sem acento na origem).
 *  - `NAO_VERIFICADA`: "Não foi possível verificar a regularidade junto à CAIXA." SEM menção à PGFN.
 *    Medido com CNPJ inexistente e CPF que não é empregador (2026-09-28): é a CAIXA dizendo que não
 *    há empregador a verificar. O texto manda "tentar mais tarde", mas não é instabilidade — é o
 *    mesmo `620` que a `CrfFgtsFonte` estorna.
 *  - `IRREGULAR`: ⚠️ NÃO MEDIDO nesta tela. Casado pelas palavras que o `620` da revenda trouxe no
 *    lote 450 (situação IRREGULAR/impedimentos, PGFN). Enquanto não houver amostra, o Laravel trata
 *    como INDETERMINADO com a frase da CAIXA — nunca como veredito.
 *  - `null`: nada disso. Quem chama transforma em FALHA.
 *
 * `IRREGULAR` é testado ANTES de `REGULAR` pelo motivo de sempre: "REGULAR" está contido em
 * "IRREGULAR".
 */
export const interpretarSituacao = (texto) => {
  const t = String(texto ?? '').replace(/\s+/g, ' ');

  if (/\bIRREGULAR\b|impediment|n[ãa]o\s+est[áa]\s+regular/i.test(t)) return 'IRREGULAR';
  if (/\best[áa]\s+REGULAR\s+no\s+FGTS/i.test(t)) return 'REGULAR';
  if (/n[ãa]o foi poss[íi]vel verificar a regularidade junto [àa] CAIXA/i.test(t)
    && !/PGFN|Procuradoria-Geral da Fazenda Nacional/i.test(t)) return 'NAO_VERIFICADA';

  return null;
};

/** A frase de situação crua (o `feedback` da tela), para a fonte mostrar o que a CAIXA disse. */
export const fraseDaSituacao = (texto) => {
  const t = String(texto ?? '').replace(/\s+/g, ' ');
  const depois = t.split(/Situa[çc][ãa]o de Regularidade do Empregador/i)[1];
  if (depois === undefined) return null;

  // A CAIXA põe a frase ANTES da inscrição no regular e DEPOIS dela no "não foi possível" — tirar
  // o rótulo da inscrição e cortar no primeiro dado que vem depois cobre as duas ordens.
  const frase = depois
    .replace(/Inscri[çc][ãa]o:\s*[\d./-]+/i, ' ')
    .split(/\s(?:Raz[ãa]o social:|Resultado da consulta|O uso destas)/i)[0]
    .replace(/\s+/g, ' ')
    .trim();

  return frase !== '' ? frase : null;
};

/** Inscrição e razão social como a CAIXA as imprime — confere que a resposta é do alvo pedido. */
export const lerEmpregador = (texto) => {
  const t = String(texto ?? '').replace(/\s+/g, ' ');

  return {
    inscricao: t.match(/Inscri[çc][ãa]o:\s*([\d./-]+)/i)?.[1] ?? null,
    razao_social: t.match(/Raz[ãa]o social:\s*(.+?)\s+(?:Endere[çc]o:|Resultado da consulta|A Caixa Econ)/i)?.[1]?.trim() ?? null,
  };
};

/**
 * Número e validade do certificado, lidos da página imprimível.
 *
 * A tela e a versão impressa divergem por uma palavra ("Certificado Número" × "Certificação
 * Número"), então o rótulo casa os dois.
 */
export const lerCertificado = (texto) => {
  const t = String(texto ?? '').replace(/\s+/g, ' ');
  const validade = t.match(/Validade:\s*(\d{2}\/\d{2}\/\d{4})\s*a\s*(\d{2}\/\d{2}\/\d{4})/i);

  return {
    numero: t.match(/Certifica(?:do|[çc][ãa]o)\s+N[úu]mero:\s*(\d+)/i)?.[1] ?? null,
    validade_inicio: validade?.[1] ?? null,
    validade_fim: validade?.[2] ?? null,
    obtido_em: t.match(/Informa[çc][ãa]o obtida em\s*(\d{2}\/\d{2}\/\d{4}\s+\d{2}:\d{2}:\d{2})/i)?.[1] ?? null,
  };
};

/** Só dígitos, para comparar a inscrição impressa com a pedida. */
const digitos = (v) => String(v ?? '').replace(/\D/g, '');

const lerPortaDevTools = (perfil) => {
  try {
    const porta = Number(readFileSync(`${perfil}/DevToolsActivePort`, 'utf8').split('\n')[0]);
    return Number.isInteger(porta) && porta > 0 ? porta : null;
  } catch {
    return null;
  }
};

/**
 * O egresso desta rota. Sem ele não há consulta: a CAIXA recusa o IP do contêiner no Azion.
 *
 * `--proxy-server` não aceita credencial na URL (o chromium descarta o userinfo); a senha vai por
 * `page.authenticate`. ⚠️ Isso funciona com o ISP do IPRoyal — medido —, mas NÃO com o residencial
 * `geo.iproyal.com`, que derruba o CONNECT anônimo sem devolver `407` (ver `proxy-local.js`). Trocar
 * o egresso para o residencial exigiria a ponte local, não esta autenticação.
 */
const egresso = () => ({
  servidor: (process.env.RPA_CRF_PROXY_SERVIDOR ?? '').trim(),
  usuario: (process.env.RPA_CRF_PROXY_USUARIO ?? '').trim(),
  senha: (process.env.RPA_CRF_PROXY_SENHA ?? '').trim(),
});

/**
 * Chrome próprio por consulta — a receita honesta que passa pela ShieldSquare.
 *
 * Mesmo desenho de `cnd-federal/emissao.js` (`abrirNavegadorProprio`), repetido aqui porque aquele
 * não é exportado e o proxy dele é outro. Porta 0 + `DevToolsActivePort` dentro do perfil da volta,
 * `detached` para matar o grupo inteiro no fim: as duas lições de órfão que a CND já pagou.
 */
const abrirNavegador = async (proxy) => {
  const perfil = `/tmp/crf-perfil-${Date.now()}-${process.pid}`;
  const executavel = (process.env.RPA_CHROMIUM ?? '').trim() || '/usr/bin/google-chrome';

  const processo = spawn(executavel, [
    '--remote-debugging-port=0',
    `--user-data-dir=${perfil}`,
    `--proxy-server=${proxy}`,
    '--proxy-bypass-list=<-loopback>',
    '--no-sandbox',
    '--disable-setuid-sandbox',
    '--use-gl=angle',
    '--use-angle=swiftshader',
    '--enable-unsafe-swiftshader',
    '--window-size=1920,1040',
    '--lang=pt-BR',
    '--no-first-run',
    '--no-default-browser-check',
    '--disable-crash-reporter',
    '--disable-breakpad',
    'about:blank',
  ], { detached: true, stdio: 'ignore' });

  const fechar = async () => {
    try { process.kill(-processo.pid, 'SIGKILL'); } catch { /* grupo já morto */ }
    try { processo.kill('SIGKILL'); } catch { /* pai já morto */ }
    await dorme(300);
    try { rmSync(perfil, { recursive: true, force: true }); } catch { /* /tmp é efêmero */ }
  };

  for (let i = 0; i < 300; i++) {
    try {
      const porta = lerPortaDevTools(perfil);
      const r = porta === null ? null : await fetch(`http://127.0.0.1:${porta}/json/version`);
      if (r?.ok) {
        const navegador = await puppeteer.connect({
          browserURL: `http://127.0.0.1:${porta}`,
          defaultViewport: null,
          protocolTimeout: 120000,
        });
        return { navegador, fechar };
      }
    } catch { /* ainda subindo */ }
    await dorme(200);
  }

  await fechar();
  throw new FalhaRpa(CODIGO.NAVEGADOR, 'o chrome não abriu a porta de depuração', { recuperavel: true });
};

/**
 * 🔴 Navegador QUENTE, reaproveitado entre consultas — a maior parte do ganho de velocidade.
 *
 * Medido em 2026-09-28 (11 s por consulta com Chrome novo a cada vez): 1 s era subir o Chrome e
 * 4,3–4,7 s era a primeira carga da página — 38 requisições, cada conexão nova atravessando o proxy
 * (que é do Reino Unido). Com o Chrome aberto, conexões e cache ficam vivos e a página volta em
 * ~0,6 s: da 2ª consulta em diante o total caiu para ~3 s.
 *
 * Seguro porque a fila da rota é SERIAL (uma consulta por vez neste Chrome). Fecha sozinho depois de
 * `OCIOSO_MS` parado — não segura ~300 MB num nó de 1 GB à toa — e é descartado em QUALQUER falha,
 * para uma tela suja nunca contaminar a consulta seguinte. `MAX_USOS` recicla por precaução contra
 * vazamento, pela mesma regra de `RPA_RECICLAR_A_CADA` do navegador compartilhado.
 */
const OCIOSO_MS = 10 * 60 * 1000;
const MAX_USOS = 50;

/**
 * Enquanto `true`, imagem/fonte/CSS/mídia são recusados: o formulário e a consulta não precisam de
 * nada disso. Desliga antes do certificado, para o PDF sair com o logo e a formatação da CAIXA.
 */
let quente = null;

const descartarQuente = async () => {
  const q = quente;
  quente = null;
  if (!q) return;
  clearTimeout(q.timer);
  try { q.navegador.disconnect(); } catch { /* já solto */ }
  await q.fechar();
};

const obterPagina = async (proxy) => {
  if (quente && quente.usos < MAX_USOS && quente.navegador.connected && !quente.page.isClosed()) {
    clearTimeout(quente.timer);
    return quente;
  }

  await descartarQuente();

  const { navegador, fechar } = await abrirNavegador(proxy.servidor);
  try {
    const page = (await navegador.pages())[0] ?? await navegador.newPage();
    if (proxy.usuario) await page.authenticate({ username: proxy.usuario, password: proxy.senha });

    const q = { navegador, fechar, page, usos: 0, timer: null, bloquear: true };
    await page.setRequestInterception(true);
    page.on('request', (req) => {
      if (req.isInterceptResolutionHandled()) return;
      if (q.bloquear && ['image', 'font', 'stylesheet', 'media'].includes(req.resourceType())) {
        req.abort().catch(() => {});
      } else {
        req.continue().catch(() => {});
      }
    });

    quente = q;
    return q;
  } catch (e) {
    try { navegador.disconnect(); } catch { /* já solto */ }
    await fechar();
    throw e;
  }
};

/** Depois de uma consulta que deu certo: conta o uso e arma o fechamento por ociosidade. */
const devolverPagina = (q) => {
  q.usos += 1;
  q.bloquear = true;
  q.timer = setTimeout(() => { descartarQuente().catch(() => {}); }, OCIOSO_MS);
  q.timer.unref?.();
};

/** Clique de gente: RichFaces/A4J submete pelo evento do mouse, como o Angular da Receita. */
const clicar = async (page, seletor) => {
  const alvo = await page.$(seletor);
  const caixa = alvo ? await alvo.boundingBox() : null;

  if (!caixa) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `A tela da CAIXA não tem ${seletor}.`, { recuperavel: true });
  }

  await page.mouse.click(caixa.x + caixa.width / 2, caixa.y + caixa.height / 2);
};

const textoDaPagina = (page) => page.evaluate(() => document.body?.innerText ?? '');

/** Espera o texto casar, sem dormir um tempo fixo: a tela é AJAX e o tempo varia. */
const esperarTexto = async (page, padrao, tetoMs) => {
  const fim = Date.now() + tetoMs;
  while (Date.now() < fim) {
    const texto = await textoDaPagina(page).catch(() => '');
    if (padrao.test(texto)) return texto;
    // 150 ms: com o navegador quente as respostas chegam em ~0,5 s, e 500 ms de passo comiam metade.
    await dorme(150);
  }
  return null;
};

/**
 * Abre a tela e confirma que as duas camadas deixaram passar.
 *
 * Cada recusa tem código próprio, e a diferença importa para quem opera: Azion `403` é o egresso
 * (IP queimado ou proxy trocado) e não passa sozinho; o desafio da ShieldSquare é pontuação e pode
 * passar na próxima. Os dois são `DESAFIO_ANTIBOT` recuperável — repetir não piora nada aqui — com
 * a camada no contexto para o log dizer qual foi.
 */
const abrirFormulario = async (page) => {
  const resposta = await page.goto(PAGINA, { waitUntil: 'domcontentloaded', timeout: 90000 });

  if (resposta?.status() === 403 || /Azion/i.test(await page.title().catch(() => ''))) {
    throw new FalhaRpa(
      CODIGO.DESAFIO_ANTIBOT,
      'A CAIXA recusou o IP de saída (Azion 403). Conferir o proxy ISP da rota /crf-fgts.',
      { recuperavel: true, contexto: { camada: 'azion' } },
    );
  }

  try {
    await page.waitForSelector('#mainForm\\:txtInscricao1', { timeout: 30000 });
  } catch {
    const emDesafio = /perfdrive|shieldsquare/i.test(page.url())
      || /captcha/i.test(await textoDaPagina(page).catch(() => ''));

    throw new FalhaRpa(
      emDesafio ? CODIGO.DESAFIO_ANTIBOT : CODIGO.SELETOR_AUSENTE,
      emDesafio
        ? 'A CAIXA pediu verificação anti-robô (ShieldSquare) desta vez.'
        : 'O formulário da consulta do CRF não apareceu.',
      { recuperavel: true, contexto: { camada: emDesafio ? 'shieldsquare' : 'tela', url: page.url().slice(0, 120) } },
    );
  }
};

/**
 * Consulta a situação do empregador e, se REGULAR, baixa o certificado em PDF.
 *
 * @param {object} corpo
 * @param {string} corpo.documento CNPJ (14) ou CPF (11), só dígitos
 */
export const consultarCrf = async (corpo) => {
  const documento = digitos(corpo.documento);

  if (documento.length !== 14 && documento.length !== 11) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'O CRF FGTS precisa de CNPJ (14) ou CPF (11) dígitos.');
  }

  const proxy = egresso();
  if (!proxy.servidor) {
    // Sem egresso a chamada é fadada ao 403 do Azion. Recusar antes é de graça e diz o porquê.
    throw new FalhaRpa(
      CODIGO.CREDENCIAL_AUSENTE,
      'RPA_CRF_PROXY_SERVIDOR vazio — a CAIXA recusa o IP do contêiner sem o proxy ISP.',
    );
  }

  const q = await obterPagina(proxy);
  const { page } = q;
  let ok = false;

  try {

    await abrirFormulario(page);

    await page.select('#mainForm\\:tipoEstabelecimento', documento.length === 14 ? '1' : '3');
    // O select dispara um re-render AJAX da máscara do campo; digitar antes dele perde dígitos.
    // 300 ms bastam (medido 2026-09-28; eram 1.200) — e se não bastarem, a conferência do campo
    // logo abaixo recusa a consulta em vez de consultar outra inscrição.
    await dorme(300);
    await clicar(page, '#mainForm\\:txtInscricao1');
    await page.keyboard.type(documento, { delay: 15 });

    // 🔴 Conferir ANTES de consultar: a máscara do campo come dígito quando a digitação atropela o
    // re-render, e o resultado seria a situação de OUTRO empregador.
    const digitado = digitos(await page.$eval('#mainForm\\:txtInscricao1', (e) => e.value));
    if (digitado !== documento) {
      throw new FalhaRpa(
        CODIGO.FORMA_INESPERADA,
        'A inscrição não ficou inteira no campo da CAIXA.',
        { recuperavel: true, contexto: { esperado: documento.length, digitado: digitado.length } },
      );
    }

    await dorme(500);
    await clicar(page, '#mainForm\\:btnConsultar');

    const texto = await esperarTexto(
      page,
      /REGULAR no FGTS|n[ãa]o foi poss[íi]vel verificar|IRREGULAR|impediment|n[ãa]o est[áa] regular/i,
      45000,
    );

    const situacao = interpretarSituacao(texto);
    if (situacao === null) {
      const amostra = String(texto ?? await textoDaPagina(page).catch(() => '')).replace(/\s+/g, ' ').slice(0, 300);
      throw new FalhaRpa(
        CODIGO.FORMA_INESPERADA,
        'A CAIXA respondeu numa forma que o robô não conhece.',
        { recuperavel: true, contexto: { amostra } },
      );
    }

    const empregador = lerEmpregador(texto);
    // A inscrição impressa é a prova de que a resposta é do alvo. Divergir é defeito de tela, e
    // entregar assim atribuiria a situação de uma empresa a outra.
    if (empregador.inscricao && digitos(empregador.inscricao) !== documento) {
      throw new FalhaRpa(
        CODIGO.FORMA_INESPERADA,
        'A CAIXA devolveu a situação de outra inscrição.',
        { recuperavel: true },
      );
    }

    const base = {
      estado: ESTADO.SUCESSO,
      situacao,
      frase: fraseDaSituacao(texto),
      inscricao: empregador.inscricao,
      razao_social: empregador.razao_social,
      texto: String(texto).replace(/\s+/g, ' ').trim().slice(0, 4000),
    };

    // Só o REGULAR tem certificado a baixar. Os outros desfechos já estão completos no texto.
    if (situacao !== 'REGULAR') {
      ok = true;
      return base;
    }

    // Daqui em diante o que carrega VAI para o PDF: logo e CSS da CAIXA passam.
    q.bloquear = false;

    await clicar(page, 'a[id="mainForm:j_id76"], a[onclick*="j_id76"]').catch(async () => {
      // O id gerado pelo JSF pode mudar num redeploy deles; o rótulo é o que se mantém.
      const handle = await page.evaluateHandle(() => [...document.querySelectorAll('a')]
        .find((a) => /Obtenha o Certificado/i.test(a.textContent ?? '')));
      const el = handle.asElement();
      if (!el) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'Sem o link "Obtenha o Certificado".', { recuperavel: true });
      const caixa = await el.boundingBox();
      await page.mouse.click(caixa.x + caixa.width / 2, caixa.y + caixa.height / 2);
    });

    if (!await esperarTexto(page, /Certificado de Regularidade do FGTS - CRF[\s\S]*Validade:/i, 30000)) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'A tela do certificado não abriu.', { recuperavel: true });
    }

    await clicar(page, '#mainForm\\:btnVisualizar');

    // 🔴 Esperar o botão "Imprimir", e não o texto do número: a tela de ANTES também mostra
    // "Certificado Número", e esperar por ele fotografava a tela errada (com "Visualizar/Voltar"
    // no PDF) — medido na 1ª corrida pelo nó, 2026-09-28. Só a versão de impressão tem o botão.
    try {
      await page.waitForSelector('input[value="Imprimir"]', { timeout: 30000 });
    } catch {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'A versão para impressão do CRF não abriu.', { recuperavel: true });
    }

    const impresso = await textoDaPagina(page);

    const certificado = lerCertificado(impresso);
    if (!certificado.numero) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'O CRF abriu sem número de certificado legível.', { recuperavel: true });
    }

    // A página de impressão É o documento: o botão "Imprimir" dela só chama `window.print()`.
    // O PDF vai para o VOLUME e só o caminho RELATIVO a `storage/app` volta — convenção da casa
    // (`mpsp/certidao.js`), para o `ProcessarConsultaJob` adotar pelo `arquivo_rpa`.
    let arquivo = null;
    try {
      // Os botões "Voltar/Imprimir" são da tela, não do documento — o `@media print` deles não os
      // esconde, então saem no PDF se ninguém tirar.
      await page.addStyleTag({ content: 'input[type=submit], input[type=button] { display: none !important; }' });
      const pdf = await page.pdf({ format: 'A4', printBackground: true });
      const relativo = join('rpa', 'crf-fgts');
      mkdirSync(caminhoSeguro(join('app', relativo)), { recursive: true });
      const nome = `crf-${documento}-${certificado.numero}.pdf`;
      writeFileSync(caminhoSeguro(join('app', relativo, nome)), pdf);
      arquivo = join(relativo, nome);
    } catch (e) {
      // Sem PDF o certificado continua VÁLIDO: número e validade conferem na CAIXA. Derrubar a
      // consulta por falha de impressão jogaria fora um resultado que já existe.
      log.aviso('crf-fgts: PDF não foi gerado', { erro: e.message });
    }

    ok = true;

    return {
      ...base,
      certificado,
      arquivo,
      texto: String(impresso).replace(/\s+/g, ' ').trim().slice(0, 4000),
    };
  } finally {
    // Falhou? Descarta o Chrome inteiro: a próxima consulta começa de tela limpa.
    if (ok) devolverPagina(q);
    else await descartarQuente();
  }
};
