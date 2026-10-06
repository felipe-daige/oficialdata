import { config, seletores } from '../config.js';
import { CODIGO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';
import { arquivar } from '../comprovante.js';
import { carregarSessao, descartarSessao, estadoSessao, gravarSessao } from '../sessao.js';
import { contarLogin, espacar, estadoRitmo } from './ritmo.js';

const alvo = seletores.alvos.duc;

/** Rótulo da lane. A identidade real é a do certificado, não isto. */
export const contaDuc = () => `cert-duc-${config.duc.conta}`;

const existe = async (page, css) => (await page.$(css)) !== null;

/**
 * 🔴 WAF da Prefeitura/Prodam-SP (F5 BIG-IP ASM) com desafio de imagem.
 *
 * Medido em 2026-09-14: depois de ~6 logins em 20 minutos do mesmo IP, o portal parou de servir a
 * tela e passou a devolver "Este desafio é para testar se você é um visitante legítimo dos serviços
 * da Prefeitura / Prodam-SP", com `Support ID` e um captcha de imagem. As chamadas anteriores
 * tinham passado limpas — o gatilho é RITMO, não identidade.
 *
 * Distinguir isto de `SELETOR_AUSENTE` não é preciosismo: aquele código manda alguém caçar um
 * seletor que está perfeito, enquanto a resposta certa é PARAR e esperar. Nós não resolvemos
 * captcha — mesma invariante do ONR, da JUCER e do TJMG.
 */
export const desafioAntibot = async (page) => {
  const marca = await page.evaluate(
    `(() => { const t = document.body ? document.body.innerText : ''; return {
        suporte: /Support ID|Suporte ID/i.test(t),
        prodam: /visitante leg/i.test(t),
      }; })()`,
  );
  return marca.suporte || marca.prodam;
};

/**
 * 🔴 O cookie jar NÃO é luxo aqui, é o que torna a fonte viável.
 *
 * `comPagina` (navegador.js) cria um browser context NOVO e isolado a cada chamada — cookie nenhum
 * sobrevive entre requisições. Medido em 2026-09-14: sem jar, a 1ª chamada termina em
 * `frm01_Inicio.aspx?ac=EXPIRADO` e a 2ª refaz o certificado do zero. E o login do SenhaWeb levou
 * **189 segundos**: repetir isso por consulta é inviável, não é lentidão aceitável.
 *
 * Mesma invariante do ONR: sessão é recurso único, login é a parte cara — faz uma vez, usa muitas.
 */
const FAMILIA = 'duc';

const gravarCookies = async (page, cookies) => {
  const ctx = page.browserContext();
  if (typeof ctx?.setCookie === 'function') return ctx.setCookie(...cookies);
  return page.setCookie(...cookies);
};

const lerCookies = async (page) => {
  const ctx = page.browserContext();
  if (typeof ctx?.cookies === 'function') return ctx.cookies();
  return page.cookies();
};

const restaurar = async (page, dados) => {
  if (!dados?.cookies?.length) return false;
  try {
    await gravarCookies(page, dados.cookies);
    return true;
  } catch (e) {
    log.aviso('cookie jar do DUC não restaurou', { erro: e.message });
    return false;
  }
};

/**
 * Sessão viva = a HOME LOGADA está na tela, provado pela presença de um controle que só existe
 * quando se está dentro.
 *
 * 🔴 **NÃO testar por substring de URL.** A primeira versão fazia
 * `!url.includes('sso.acesso.gov.br') && url.includes('duc.prefeitura.sp.gov.br')`, e isso deu
 * FALSO VERDE em 2026-09-14: quando o DUC chuta para o login, ele redireciona para
 * `senhawebsts.prefeitura.sp.gov.br/Account/Login.aspx?ReturnUrl=...`, e o ReturnUrl **contém**
 * `duc.prefeitura.sp.gov.br`. Os dois testes passavam parados na tela de login, e `garantirSessao`
 * devolvia `reaproveitada: true` sem nunca ter autenticado.
 *
 * O sinal certo é DOM dos dois lados, e os dois foram medidos: `btnCentralCertidoes` existe na Home
 * logada e não existe no login; `txtUser` existe no login e não existe na Home.
 */
export const conferirSessao = async (page) => {
  await espacar('conferir-sessao');
  await page.goto(alvo.urls.home, { waitUntil: 'domcontentloaded' });

  const logado = await existe(page, alvo.sessao.marcaLogado.css);
  const naTelaDeLogin = await existe(page, alvo.login.marcaTelaLogin.css);
  const bloqueado = !logado && !naTelaDeLogin && (await desafioAntibot(page));

  // Nem uma coisa nem outra = o portal mudou de forma, ou caiu. Vale distinguir de "não logado":
  // um `false` por tela desconhecida não deve virar "credencial recusada".
  const tela = logado ? 'home' : naTelaDeLogin ? 'login' : bloqueado ? 'antibot' : 'desconhecida';

  return { logado, tela, url: page.url() };
};

/**
 * Abre sessão nova pela porta do CERTIFICADO — o e-CNPJ da F D D.
 *
 * 🟢 **Incógnita do spec §13 RESPONDIDA em 2026-09-14:** o DUC **não** manda para o gov.br. Ele
 * redireciona para o **SenhaWeb STS** (`senhawebsts.prefeitura.sp.gov.br`), que oferece três portas:
 * certificado digital DIRETO, gov.br, e usuário+senha **com captcha**. Usamos a primeira: menos
 * saltos, sem depender de terceiro, e sem captcha (não resolvemos captcha).
 *
 * 🔴 **O handshake mTLS acontece em `senhawebsts.prefeitura.sp.gov.br`, não no gov.br.** Esse host
 * PRECISA estar na política `AutoSelectCertificateForUrls` da imagem (ver Dockerfile). Sem ele o
 * Chrome abre o modal NATIVO de escolha de certificado, que é invisível ao puppeteer: a espera vai
 * até o timeout **sem erro legível**, com sintoma idêntico ao de não haver certificado nenhum.
 */
export const autenticarPorCertificado = async (page, { motivo }) => {
  if (config.certificado.pfx === '') {
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, 'sem `RPA_A1_PFX` no container — nada a apresentar no handshake');
  }

  // Conta ANTES de gastar a ida: teto estourado tem de falhar sem tocar no portal.
  contarLogin();

  log.info('abrindo sessão nova no DUC por certificado', { conta: contaDuc(), motivo });
  await espacar('login');
  await page.goto(alvo.urls.entrar, { waitUntil: 'domcontentloaded' });

  // Já logados (cookie vivo de antes): o portal nem passa pelo STS.
  if (await existe(page, alvo.sessao.marcaLogado.css)) {
    return { logado: true, tela: 'home', url: page.url() };
  }

  // 🔴 Antes de acusar seletor ausente, conferir se é o WAF. Trocar a ordem aqui é o que produz o
  // diagnóstico errado: "a origem mudou de forma" quando na verdade fomos barrados no ritmo.
  if (await desafioAntibot(page)) {
    const comprovante = await arquivar(page, { conta: contaDuc(), rotulo: 'duc-login-antibot' });
    throw new FalhaRpa(
      CODIGO.DESAFIO_ANTIBOT,
      'o WAF da Prefeitura/Prodam-SP interpôs desafio de imagem. Não resolvemos captcha: parar e esperar, não repetir.',
      { contexto: { comprovante, url: page.url() } },
    );
  }

  const botao = alvo.login.certificado.css;

  if (!(await existe(page, botao))) {
    const comprovante = await arquivar(page, { conta: contaDuc(), rotulo: 'duc-login-sem-botao-cert' });
    throw new FalhaRpa(
      CODIGO.SELETOR_AUSENTE,
      `a porta do certificado (${botao}) não está na tela de login do SenhaWeb — a origem mudou de forma`,
      { contexto: { comprovante, url: page.url(), versaoSeletores: seletores.versao } },
    );
  }

  // 🔴 `page.click` NÃO serve aqui. O elemento existe e é um <input type="button">, mas em headless
  // o puppeteer recusa com "Node is either not clickable or not an Element" — medido em 2026-09-14.
  // O `onclick` do próprio botão é `__doPostBack(...)`, então disparamos o postback direto: é o
  // idioma nativo deste portal (WebForms) e não depende de o elemento estar visível no viewport.
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: config.duc.certTimeoutMs }).catch(() => undefined),
    // 🔴 E tem de ser evaluate por STRING, não por função. Função passada ao puppeteer roda em
    // strict mode, e o `__doPostBack` do ASP.NET toca `arguments.callee` lá dentro — o que estoura
    // "'caller', 'callee', and 'arguments' properties may not be accessed on strict mode functions".
    // String é avaliada em modo solto, que é onde o WebForms espera viver. Medido em 2026-09-14.
    page.evaluate(`__doPostBack(${JSON.stringify(alvo.login.certificado.postback)}, '')`),
  ]);

  // 🔴 SEGUNDA TELA. O postback do certificado NÃO loga direto: o SenhaWeb abre
  // `ValidaCertificadoDigital.aspx` mostrando CNPJ, razão social e titular que ele leu do A1, e
  // espera confirmação. Medido em 2026-09-14. Sem este passo a sessão nunca nasce e o diagnóstico
  // fica idêntico ao de "certificado recusado".
  const confirmar = alvo.login.confirmarCertificado.css;

  if (await existe(page, confirmar)) {
    const lido = await page.evaluate(
      `(() => { const t = (s) => (document.querySelector(s) || {}).textContent || null; return {
         cnpj: t(${JSON.stringify(alvo.login.camposCertificadoLido.cnpj)}),
         razaoSocial: t(${JSON.stringify(alvo.login.camposCertificadoLido.razaoSocial)}),
         nomeTitular: t(${JSON.stringify(alvo.login.camposCertificadoLido.nomeTitular)}),
       }; })()`,
    );
    log.info('SenhaWeb leu o certificado', { conta: contaDuc(), ...lido });

    await Promise.all([
      page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: config.duc.certTimeoutMs }).catch(() => undefined),
      // Clique pelo DOM, não `page.click`: mesma razão do botão anterior — o puppeteer recusa
      // elemento que ele não considera visível, e aqui o DOM manda no formulário.
      page.evaluate(`document.querySelector(${JSON.stringify(confirmar)}).click()`),
    ]);
  }

  const comprovante = await arquivar(page, { conta: contaDuc(), rotulo: 'duc-login-resposta' });
  const check = await conferirSessao(page);

  if (!check.logado) {
    throw new FalhaRpa(
      CODIGO.CREDENCIAL_RECUSADA,
      `o SenhaWeb não abriu sessão com o e-CNPJ (parou na tela '${check.tela}': ${check.url})`,
      { contexto: { comprovante } },
    );
  }

  return { ...check, comprovante };
};

/**
 * Garante uma sessão utilizável. Ordem: reusar o jar > logar. Login é último recurso.
 */
export const garantirSessao = async (page, { forcar = false } = {}) => {
  const conta = contaDuc();

  if (!forcar) {
    const jar = await carregarSessao(conta, FAMILIA);
    const estado = estadoSessao(jar);

    if (estado.viva && (await restaurar(page, jar))) {
      const check = await conferirSessao(page);
      if (check.logado) return { ...check, reaproveitada: true, jar: estado };
      // 🔴 Desafio do WAF já na Home: logar agora é mais uma ida ao portal que só agrava o bloqueio
      // (medido em 2026-10-06 — o relogin caía no mesmo desafio). Para aqui.
      if (check.tela === 'antibot') {
        throw new FalhaRpa(
          CODIGO.DESAFIO_ANTIBOT,
          'o WAF da Prefeitura/Prodam-SP interpôs desafio de imagem na Home. Parar e esperar, não relogar.',
          { contexto: { url: check.url } },
        );
      }
      // Jar dentro da validade mas o portal não reconhece: ele mente ou foi derrubado do outro lado.
      log.aviso('jar do DUC dentro da validade mas sessão recusada pelo portal', { conta, tela: check.tela });
      await descartarSessao(conta, FAMILIA);
    }
  }

  const nova = await autenticarPorCertificado(page, { motivo: forcar ? 'forçada' : 'sem sessão utilizável' });
  const sessao = await gravarSessao(conta, await lerCookies(page), null, FAMILIA, config.duc.sessaoTtlMinutos);

  return { ...nova, reaproveitada: false, expiraEm: sessao.expiraEm };
};

/**
 * Aciona "Revalidar Sessão" quando o portal o oferece, e REGRAVA o jar.
 *
 * Regravar é o ponto: revalidar sem persistir o cookie novo deixa o jar velho no disco e a próxima
 * chamada volta a fazer login de 3 minutos.
 */
export const manterSessao = async (page) => {
  const conta = contaDuc();
  const check = await conferirSessao(page);
  if (!check.logado) return { logado: false, revalidou: false };

  let revalidou = false;

  if (await existe(page, alvo.sessao.revalidar.css)) {
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 20_000 }).catch(() => undefined),
      page.evaluate(`document.querySelector(${JSON.stringify(alvo.sessao.revalidar.css)}).click()`),
    ]);
    revalidou = true;
    log.info('sessão do DUC revalidada', { conta });
  }

  const sessao = await gravarSessao(conta, await lerCookies(page), null, FAMILIA, config.duc.sessaoTtlMinutos);

  return { logado: true, revalidou, expiraEm: sessao.expiraEm };
};

export const situacaoSessao = async () => {
  const conta = contaDuc();

  return {
    conta,
    modo: 'certificado',
    certificadoPronto: config.certificado.pfx !== '',
    ttlMinutos: config.duc.sessaoTtlMinutos,
    permitirEmissao: config.duc.permitirEmissao,
    ...estadoSessao(await carregarSessao(conta, FAMILIA)),
    ritmo: estadoRitmo(),
  };
};
