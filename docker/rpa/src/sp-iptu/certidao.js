/**
 * Certidão de IPTU de São Paulo: "Certidão Conjunta de Débitos de Tributos Imobiliários", emitida
 * no formulário ANÔNIMO do DUC pelo SQL do imóvel. Sem login e sem certificado.
 *
 * Medido em 27/11/2026, com emissão real (nº 0002665489-2026, SQL 001.071.0393-1, REGULAR):
 * docs/provedores/prefeituras/sp-certidao-imovel.md.
 *
 *  - Chrome HONESTO: com curl a imagem do captcha leva reset de conexão (TSPD da F5).
 *  - Dois captchas de imagem, os dois resolvidos pelo Laravel (é lá que mora a chave do 2Captcha):
 *    o do formulário (4 caracteres) e o desafio de imagem da F5 (6 caracteres), que aparece depois
 *    do Emitir para QUALQUER visitante (o Felipe viu o mesmo no navegador de casa). Respondido o
 *    desafio, a própria F5 reenvia o POST do formulário.
 *  - Por isso são DUAS rotas, como na JUCESP: a primeira abre a aba e devolve CAPTCHA_PENDENTE; a
 *    segunda responde NA MESMA ABA e devolve o próximo desafio, a recusa ou o PDF.
 *  - O PDF chega como DOWNLOAD (ReportViewer). Pedir de novo devolve erro: a sessão já foi usada.
 *    O download vai para uma pasta por sessão, pelo CDP.
 *  - Uma emissão por vez (teto de sessões 1), no ritmo de uma pessoa: a F5 desta casa pune
 *    insistência (Ruling M do DUC, docs/plataforma/HANDOFF-2026-09-23-duc-retomada.md).
 */
import { randomUUID } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { mkdirSync, readdirSync, readFileSync, rmSync } from 'node:fs';

import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';
import { abrirChromeHonesto } from '../navegador-honesto.js';
import { lerTelaMobiliaria, alvoMobiliario, conferirDocumento, preencherMobiliaria, classificarDialogo, prazoVencido, recusaPorDebito, resumoTela, sqlDigitos } from './leitura.js';

const URL = 'https://duc.prefeitura.sp.gov.br/certidoes/forms_anonimo/frmConsultaEmissaoCertificado.aspx';
const TIPO_IPTU = '2';
const SEL = {
  tipo: '#ctl00_ConteudoPrincipal_ddlTipoCertidao',
  captcha: '#ctl00_ConteudoPrincipal_imgCaptcha',
  sql: '#ctl00_ConteudoPrincipal_txtSQL',
  codigo: '#ctl00_ConteudoPrincipal_txtValorCaptcha',
  emitir: '#ctl00_ConteudoPrincipal_btnEmitir',
  f5Imagem: "img[alt='Red dot']",
  f5Campo: '#ans',
  f5Botao: '#jar',
};
const TETO_MS = 3 * 60 * 1000;
const MAXIMO = 1;
const ESPERA_DESFECHO_MS = 25000;

const sessoes = new Map();
const dorme = (ms) => new Promise((r) => setTimeout(r, ms));

const encerrar = async (sessao) => {
  try { sessao.navegador?.disconnect(); } catch { /* já solto */ }
  await sessao.fechar?.().catch(() => null);
  try { rmSync(sessao.pasta, { recursive: true, force: true }); } catch { /* /tmp é efêmero */ }
};

/** Varre o que venceu: Chrome que ninguém fecha é vazamento dentro do teto de memória do contêiner. */
export const varrerSessoesSpIptu = async () => {
  for (const [id, sessao] of sessoes) {
    if (sessao.expiraEm <= Date.now()) {
      sessoes.delete(id);
      await encerrar(sessao);
      log.aviso('sp-iptu: sessão vencida e descartada', { sessao: id });
    }
  }
};

export const sessoesSpIptuEstado = () => ({ abertas: sessoes.size, maximo: MAXIMO, tetoMs: TETO_MS });

const pendente = (id, sessao, tipo, imagemBase64) => ({
  estado: 'CAPTCHA_PENDENTE',
  sessao: id,
  tipo,
  imagemBase64,
  tamanhoEsperado: tipo === 'f5' ? 6 : 4,
  expiraEmMs: Math.max(0, sessao.expiraEm - Date.now()),
});

/** Clique de gente (mover e clicar com o mouse), esperando o postback. */
const clicar = async (page, elemento, rotulo) => {
  const caixa = elemento ? await elemento.boundingBox() : null;
  if (!caixa) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `${rotulo} sem caixa na tela`, { recuperavel: true });
  const x = caixa.x + caixa.width / 2;
  const y = caixa.y + caixa.height / 2;
  await page.mouse.move(x, y, { steps: 8 });
  await dorme(400);
  await Promise.all([
    // 45 s: o postback medido leva poucos segundos, e o pedido inteiro precisa caber no prazo
    // do Laravel (`rpa.sp_iptu.timeout`) junto com os 25 s de `observar`.
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => null),
    page.mouse.click(x, y),
  ]);
};

const pdftotext = (arquivo) => {
  try {
    return execFileSync('pdftotext', ['-layout', arquivo, '-'], { encoding: 'utf8', timeout: 20000, maxBuffer: 8 * 1024 * 1024 });
  } catch (e) {
    log.info('sp-iptu: pdftotext falhou', { erro: e.message });
    return '';
  }
};

const pdfBaixado = (pasta) => {
  try {
    return readdirSync(pasta).find((f) => f.toLowerCase().endsWith('.pdf')) ?? null;
  } catch {
    return null;
  }
};

const capturaDoCaptcha = async (page) => {
  const img = await page.waitForSelector(SEL.captcha, { timeout: 30000 }).catch(() => null);
  if (!img) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o formulário de SP voltou sem a imagem do captcha', { recuperavel: true });
  await dorme(1500);
  return img.screenshot({ encoding: 'base64' });
};

/**
 * Depois do Emitir (ou da resposta à F5): espera o PDF, o diálogo do formulário, a tela de recusa
 * por débito ou o desafio da F5.
 * Devolve o próximo passo; SUCESSO e VAZIO fecham a sessão.
 */
const observar = async (id, sessao) => {
  const { page } = sessao;
  const limite = Date.now() + ESPERA_DESFECHO_MS;

  while (Date.now() < limite) {
    const pdf = pdfBaixado(sessao.pasta);
    if (pdf) {
      await dorme(500);
      const arquivo = `${sessao.pasta}/${pdf}`;
      const bytes = readFileSync(arquivo);
      const texto = pdftotext(arquivo);
      sessoes.delete(id);
      await encerrar(sessao);
      log.info('sp-iptu: certidão baixada', { sessao: id, bytes: bytes.length, ms: Date.now() - sessao.t0 });
      return { estado: ESTADO.SUCESSO, pdfBase64: bytes.toString('base64'), texto, ms: Date.now() - sessao.t0 };
    }

    if (sessao.dialogo !== null) {
      const mensagem = sessao.dialogo;
      sessao.dialogo = null;

      if (classificarDialogo(mensagem) === 'CAPTCHA_FORM') {
        sessao.etapa = 'form';
        return pendente(id, sessao, 'form', await capturaDoCaptcha(page));
      }

      sessoes.delete(id);
      await encerrar(sessao);
      return { estado: ESTADO.VAZIO, mensagem };
    }

    if (sessao.alvo) {
      const resultado = await page.evaluate(lerTelaMobiliaria, sessao.alvo.documento).catch(() => null);
      if (resultado) {
        sessoes.delete(id);
        await encerrar(sessao);
        return { estado: ESTADO.VAZIO, ...resultado };
      }
    } else {
      const tela = await page.evaluate(() => document.body?.innerText ?? '').catch(() => '');
      const debito = recusaPorDebito(page.url(), tela);
      if (debito) {
        sessoes.delete(id);
        await encerrar(sessao);
        log.info('sp-iptu: recusa por débito', { sessao: id, ms: Date.now() - sessao.t0 });
        return { estado: ESTADO.VAZIO, mensagem: debito, motivo: 'DEBITO' };
      }
    }

    const desafio = await page.$(SEL.f5Botao).catch(() => null);
    if (desafio) {
      const img = await page.$(SEL.f5Imagem).catch(() => null);
      if (!img) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o desafio da F5 apareceu sem a imagem', { recuperavel: true });
      sessao.etapa = 'f5';
      return pendente(id, sessao, 'f5', await img.screenshot({ encoding: 'base64' }));
    }

    await dorme(1000);
  }

  // Sem desfecho reconhecido: leva um trecho da tela, para a fase de provas ver o que a prefeitura
  // mostrou (ex.: aviso de SQL inexistente na própria página, e não em diálogo).
  const tela = sessao.alvo ? 'CTM sem desfecho reconhecido' : resumoTela(await page.evaluate(() => document.body?.innerText ?? '').catch(() => ''));
  log.aviso('sp-iptu: sem desfecho reconhecido', { sessao: id, tela });
  throw new FalhaRpa(CODIGO.TIMEOUT, `A Prefeitura de São Paulo não devolveu a certidão nem um desafio. Tela: ${tela}`, { recuperavel: true });
};

/** Abre a aba, escolhe IPTU ou CTM e devolve o captcha do formulário. */
export const pedirCertidao = async ({ sql, prazo, tipo: modalidade, documento }) => {
  const alvo = modalidade === 'mobiliaria' ? alvoMobiliario(documento) : null;
  const digitos = alvo ? null : sqlDigitos(sql);
  if (prazoVencido(prazo)) {
    throw new FalhaRpa(CODIGO.TIMEOUT, 'o pedido de certidão de SP esperou na fila além do prazo do Laravel', { recuperavel: true });
  }
  await varrerSessoesSpIptu();

  if (sessoes.size >= MAXIMO) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'já há uma certidão de SP em andamento', { recuperavel: true });
  }

  const id = randomUUID();
  const pasta = `/tmp/sp-iptu-${id}`;
  mkdirSync(pasta, { recursive: true });
  const { navegador, fechar } = await abrirChromeHonesto('sp-iptu');
  const sessao = {
    navegador, fechar, pasta, page: null, alvo, sql: digitos, sqlDigitado: false,
    dialogo: null, etapa: 'form', expiraEm: Date.now() + TETO_MS, t0: Date.now(),
  };

  try {
    const page = (await navegador.pages())[0] ?? await navegador.newPage();
    page.setDefaultTimeout(45000);
    page.setDefaultNavigationTimeout(45000);
    sessao.page = page;
    page.on('dialog', async (d) => {
      sessao.dialogo = d.message();
      await d.dismiss().catch(() => null);
    });

    const cdp = await navegador.target().createCDPSession();
    await cdp.send('Browser.setDownloadBehavior', { behavior: 'allow', downloadPath: pasta, eventsEnabled: true });
    await page.setCacheEnabled(false);

    const resposta = await page.goto(URL, { waitUntil: 'domcontentloaded' });
    if (!resposta || resposta.status() >= 400) {
      throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `o formulário de certidões de SP respondeu HTTP ${resposta?.status() ?? 0}`, { recuperavel: true });
    }

    const tipo = await page.waitForSelector(SEL.tipo, { timeout: 60000 }).catch(() => null);
    if (!tipo) {
      const desafio = await page.$(SEL.f5Botao).catch(() => null);
      throw new FalhaRpa(
        desafio ? CODIGO.DESAFIO_ANTIBOT : CODIGO.SELETOR_AUSENTE,
        desafio ? 'a F5 desafiou já na abertura do formulário de SP' : 'o formulário de certidões de SP não montou',
        { recuperavel: true },
      );
    }

    await Promise.all([
      page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => null),
      page.select(SEL.tipo, alvo ? '1' : TIPO_IPTU),
    ]);

    if (alvo) await preencherMobiliaria(page, alvo);
    const imagem = await capturaDoCaptcha(page);
    sessoes.set(id, sessao);
    log.info('sp-iptu: captcha do formulário pendente', { sessao: id });
    return pendente(id, sessao, 'form', imagem);
  } catch (e) {
    await encerrar(sessao);
    throw e;
  }
};

/** Responde o captcha pendente (do formulário ou da F5) NA MESMA ABA e devolve o próximo passo. */
export const responderCaptcha = async ({ sessao: id, resposta, prazo }) => {
  const sessao = sessoes.get(id);

  if (!sessao || sessao.expiraEm <= Date.now() || prazoVencido(prazo)) {
    if (sessao) {
      sessoes.delete(id);
      await encerrar(sessao);
    }
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'certidão de SP inexistente ou já vencida, refaça a consulta', { recuperavel: true });
  }

  const codigo = String(resposta ?? '').trim();

  try {
    const { page } = sessao;

    if (sessao.etapa === 'f5') {
      const campo = await page.$(SEL.f5Campo);
      if (!campo) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o desafio da F5 sumiu antes da resposta', { recuperavel: true });
      await campo.click({ clickCount: 3 });
      await page.keyboard.type(codigo, { delay: 110 });
      await clicar(page, await page.$(SEL.f5Botao), 'botão do desafio da F5');
    } else {
      if (!sessao.alvo && !sessao.sqlDigitado) {
        await page.click(SEL.sql);
        await page.keyboard.type(sessao.sql, { delay: 60 });
        sessao.sqlDigitado = true;
      }
      await page.click(SEL.codigo, { clickCount: 3 });
      await page.keyboard.type(codigo, { delay: 80 });
      if (sessao.alvo) await conferirDocumento(page, sessao.alvo);
      await clicar(page, await page.$(SEL.emitir), 'botão Emitir');
    }

    return await observar(id, sessao);
  } catch (e) {
    sessoes.delete(id);
    await encerrar(sessao);
    throw e;
  }
};

/**
 * O Laravel desistiu da emissão (teto de captcha, leitura inválida, prazo total): fecha a aba na
 * hora, sem esperar os 3 min do TTL, para a próxima certidão de SP não achar a vaga ocupada.
 */
export const encerrarSessao = async ({ sessao: id }) => {
  const sessao = sessoes.get(id);
  if (sessao) {
    sessoes.delete(id);
    await encerrar(sessao);
  }
  return { estado: ESTADO.VAZIO, encerrada: Boolean(sessao) };
};
