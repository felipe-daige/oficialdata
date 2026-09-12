import { config, contaOnr, credencialOnr, seletores } from '../config.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';
import { arquivar } from '../comprovante.js';
import { carregarSessao, descartarSessao, estadoSessao, gravarSessao } from '../sessao.js';

const alvo = seletores.alvos.onr;

const existe = async (page, css) => (await page.$(css)) !== null;

/**
 * O reCAPTCHA v2 do portal NASCE OCULTO: o servidor emite `hideShowDiv(false)` numa carga limpa, e
 * `hideShowDiv(true)` quando decide exigi-lo (o gatilho provável é falha de senha).
 *
 * 🔴 Presença do widget não é o problema — VISIBILIDADE é. Por isso a checagem é de layout
 * renderizado (offsetParent/rects), não de `querySelector`.
 */
const captchaVisivel = async (page) =>
  page.evaluate((css) => {
    const div = document.querySelector(css);
    if (!div) return false;
    const estilo = window.getComputedStyle(div);
    if (estilo.display === 'none' || estilo.visibility === 'hidden') return false;
    return div.getClientRects().length > 0;
  }, alvo.captcha.container.css);

/** Lê o `maxlength` que o campo declara AGORA, para o guard não confiar em medição de ontem. */
const maxlengthVivo = async (page, css) =>
  page.evaluate((seletor) => {
    const campo = document.querySelector(seletor);
    if (!campo) return null;
    const bruto = campo.getAttribute('maxlength');
    const n = Number.parseInt(bruto ?? '', 10);
    return Number.isFinite(n) ? n : null;
  }, css);

/**
 * Preenche um campo SEM digitar.
 *
 * 🔴 Por que não `page.type()`: `#txtSenha` declara `maxlength="10"` e a senha da conta tem 14
 * caracteres. `maxlength` é restrição de ENTRADA DO USUÁRIO — teclado e colagem — e não restringe
 * atribuição programática. Medido em 2026-08-18 com chromium real:
 *
 *     page.type('#s', senha14)              -> input.value tem 10 caracteres  (TRUNCOU)
 *     input.value = senha14                 -> input.value tem 14 caracteres  (íntegro)
 *
 * O WebForms lê `Request.Form["txtSenha"]` no postback, ou seja, serializa `value` — então a senha
 * inteira chega ao servidor por este caminho e só por ele. `tests/` congela essa diferença: é
 * exatamente o tipo de detalhe que alguém "simplifica" de volta para `type()` num refactor.
 *
 * Os eventos `input`/`change` são disparados por precaução: este formulário não depende deles (não
 * há validador ASP.NET na página, conferido em 2026-08-18), mas outro alvo pode depender.
 */
const preencher = async (page, css, valor) => {
  const escreveu = await page.evaluate(
    (seletor, v) => {
      const campo = document.querySelector(seletor);
      if (!campo) return null;
      campo.focus();
      campo.value = v;
      campo.dispatchEvent(new Event('input', { bubbles: true }));
      campo.dispatchEvent(new Event('change', { bubbles: true }));
      return campo.value.length;
    },
    css,
    valor,
  );

  if (escreveu !== valor.length) {
    // Só chega aqui se o campo sumiu ou se algum JS do portal truncar de volta — os dois são
    // mudança de comportamento da origem, não erro nosso, e nenhum vira tentativa de login.
    throw new FalhaRpa(
      CODIGO.CREDENCIAL_INCOMPATIVEL,
      `o campo ${css} recebeu ${escreveu} de ${valor.length} caracteres: o portal está truncando `
        + 'do lado dele. Nada foi enviado.',
      { contexto: { campo: css, escreveu, esperado: valor.length } },
    );
  }
};

/**
 * O `maxlength` do campo é MENOR que a senha — isso é normal e não bloqueia nada.
 *
 * Fica registrado por dois motivos: é sinal de que a senha foi definida por outro canal que não
 * este formulário (o portal `app.onr.org.br`, ou o suporte do ONR), e é a primeira hipótese a
 * conferir se um dia o login passar a ser recusado.
 *
 * ⚠️ O que NÃO se sabe: se o servidor do ONR aceita 14 caracteres. Ele armazenou uma senha de 14,
 * logo algum canal aceitou — mas se o backend do formulário corta em 10, o login vai falhar, e
 * falha de senha é o gatilho provável do reCAPTCHA. Isso é risco do PRIMEIRO login, não de todos:
 * uma vez aberta, a sessão é reusada do jar.
 */
const anotarLimiteDoCampo = (senha, maxlength) => {
  if (maxlength == null || senha.length <= maxlength) return;

  log.aviso('senha maior que o maxlength do campo — enviada inteira por atribuição, não por digitação', {
    maxlengthCampo: maxlength,
    tamanhoSenha: senha.length,
  });
};

/** Confere que os seletores críticos ainda existem. Layout mudou = falha ALTA, não "nada consta". */
const conferirSeletoresCriticos = async (page, grupo, prefixo) => {
  const ausentes = [];

  for (const [nome, def] of Object.entries(grupo)) {
    if (!def?.critico) continue;
    if (!(await existe(page, def.css))) ausentes.push(`${prefixo}.${nome} (${def.css})`);
  }

  return ausentes;
};

/**
 * O portal está em manutenção?
 *
 * 🔴 O ONR redireciona para `/manutencao/manutencao.htm` — uma página ESTÁTICA, sem ASP.NET. Sem
 * esta checagem a queda deles chega disfarçada de defeito nosso: o handoff estoura
 * "window.__doPostBack is not a function" e manda caçar bug em código que está certo. Medido em
 * 2026-08-19, no meio da F2.
 *
 * Confere URL e texto: a URL é o sinal barato, o texto pega o caso de servirem a mesma página sem
 * redirecionar.
 */
export const emManutencao = async (page) => {
  if (page.url().includes('/manutencao/')) return true;

  return page
    .evaluate(() => /sistema temporariamente indispon/i.test(document.body?.innerText ?? ''))
    .catch(() => false);
};

/** Estoura FONTE_EM_MANUTENCAO se o portal estiver fora do ar. Recuperável: volta sozinho. */
export const recusarSeManutencao = async (page) => {
  if (await emManutencao(page)) {
    throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, 'portal do ONR em manutenção — nada a fazer além de esperar', {
      recuperavel: true,
      contexto: { url: page.url() },
    });
  }
};

/**
 * A sessão está viva?
 *
 * 🔴 Invariante 1 aplicada à autenticação: exige marcador POSITIVO (`#lblNomeUsuario`, o nome do
 * titular, que só existe logado) **e** ausência do formulário de acesso. Os dois, e não um só —
 * uma página de erro não tem nenhum dos dois, e passaria no teste que só olha a ausência.
 *
 * O marcador positivo foi medido na primeira sessão real, em 2026-08-18. Antes disso o código se
 * contentava com a ausência do formulário, e dizia isso em voz alta (`marcadorPositivoMedido`).
 */
export const conferirSessao = async (page) => {
  await page.goto(alvo.urls.pesquisaPrevia, { waitUntil: 'domcontentloaded' });
  await recusarSeManutencao(page);

  const formularioDeLogin = await existe(page, alvo.autenticado.marcadorAnonimo.css);
  const marcador = await existe(page, alvo.autenticado.marcadorPositivo.css);

  return {
    autenticado: marcador && !formularioDeLogin,
    marcadorPositivo: marcador,
    formularioDeLoginNaTela: formularioDeLogin,
    url: page.url(),
  };
};

/**
 * Cookie jar: puppeteer 23 move `setCookie`/`cookies` de `Page` para `BrowserContext` e deprecia os
 * antigos. Ler os dois evita que um bump de minor quebre o login numa sexta-feira.
 */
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
    log.aviso('cookie jar não restaurou', { erro: e.message });
    return false;
  }
};

/**
 * Garante uma sessão utilizável na conta configurada.
 *
 * Ordem: reusar o jar > renovar proativamente > logar. Login é o último recurso, não o primeiro.
 */
export const garantirSessao = async (page, { forcar = false } = {}) => {
  const cred = credencialOnr();

  if (!cred.pronta) {
    throw new FalhaRpa(
      CODIGO.CREDENCIAL_AUSENTE,
      `credencial do modo \`${cred.modo}\` não chegou no container (falta ${cred.falta}) — sem credencial não se tenta nada`,
      { contexto: { modo: cred.modo } },
    );
  }

  const conta = contaOnr();
  const jar = await carregarSessao(conta);
  const situacao = estadoSessao(jar);

  if (!forcar && situacao.viva && !situacao.renovar && (await restaurar(page, jar))) {
    const check = await conferirSessao(page);
    if (check.autenticado) {
      return { estado: ESTADO.SUCESSO, conta, reusouSessao: true, sessao: situacao, ...check };
    }
    // Jar dizia viva e o portal discordou: o portal vence, sempre.
    log.aviso('jar dizia viva mas o portal devolveu a tela de login', { conta });
    await descartarSessao(conta);
  }

  const motivo = forcar ? 'forçado' : situacao.motivo;

  return config.onr.modo === 'certificado'
    ? autenticarPorCertificado(page, { conta, motivo })
    : autenticar(page, { conta, login: config.onr.login, senha: config.onr.senha, motivo });
};

const autenticar = async (page, { conta, login, senha, motivo }) => {
  log.info('abrindo sessão nova', { conta, motivo });

  await page.goto(alvo.urls.login, { waitUntil: 'domcontentloaded' });

  const ausentes = [
    ...(await conferirSeletoresCriticos(page, alvo.login, 'login')),
    ...(await conferirSeletoresCriticos(page, alvo.erro, 'erro')),
  ];

  if (ausentes.length > 0) {
    await arquivar(page, { conta, rotulo: 'login-seletor-ausente' });
    throw new FalhaRpa(
      CODIGO.SELETOR_AUSENTE,
      `o formulário de acesso mudou de forma: ${ausentes.join(', ')}`,
      { contexto: { ausentes, versaoSeletores: seletores.versao } },
    );
  }

  // Captcha ANTES de digitar: se o servidor já está exigindo, não há tentativa a gastar.
  if (await captchaVisivel(page)) {
    const comprovante = await arquivar(page, { conta, rotulo: 'login-captcha' });
    throw new FalhaRpa(
      CODIGO.CAPTCHA_VISIVEL,
      'o reCAPTCHA apareceu antes mesmo da tentativa — detecta, alerta e para. Não resolvemos captcha.',
      { contexto: { comprovante } },
    );
  }

  const maxlength = await maxlengthVivo(page, alvo.login.senha.css);
  if (maxlength !== alvo.login.senha.maxlength) {
    log.aviso('maxlength da senha mudou desde a medição', {
      medido: alvo.login.senha.maxlength,
      vivo: maxlength,
      versaoSeletores: seletores.versao,
    });
  }
  anotarLimiteDoCampo(senha, maxlength);

  await preencher(page, alvo.login.email.css, login);
  await preencher(page, alvo.login.senha.css, senha);

  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => undefined),
    page.click(alvo.login.prosseguir.css),
  ]);

  const comprovante = await arquivar(page, { conta, rotulo: 'login-resposta' });

  if (await captchaVisivel(page)) {
    throw new FalhaRpa(
      CODIGO.CAPTCHA_VISIVEL,
      'o portal passou a exigir reCAPTCHA depois da tentativa de login. Parando: resolver captcha não é o nosso caminho.',
      { contexto: { comprovante } },
    );
  }

  // Marcador POSITIVO de recusa: o modal `#lblErrorMessage` ("E-mail e/ou Senha incorretos") existe
  // no DOM sempre e só fica VISÍVEL quando o portal recusou. Preferido à inferência pelo formulário,
  // porque distingue "recusou" de "a página nem chegou a processar".
  const recusaVisivel = await page.evaluate((css) => {
    const el = document.querySelector(css);
    if (!el) return false;
    const estilo = window.getComputedStyle(el);
    return estilo.display !== 'none' && estilo.visibility !== 'hidden' && el.getClientRects().length > 0;
  }, alvo.erro.credencial.css);

  if (recusaVisivel || (await existe(page, alvo.autenticado.marcadorAnonimo.css))) {
    throw new FalhaRpa(
      CODIGO.CREDENCIAL_RECUSADA,
      recusaVisivel
        ? 'o portal exibiu "E-mail e/ou Senha incorretos". NÃO repetir automaticamente: cada nova '
          + 'falha aproxima o reCAPTCHA.'
        : 'o portal devolveu o formulário de acesso sem mensagem de recusa — pode ser recusa '
          + 'silenciosa ou postback que não completou. Não repetir sozinho.',
      { contexto: { comprovante, url: page.url(), recusaExplicita: recusaVisivel } },
    );
  }

  const cookies = await lerCookies(page);
  const sessao = await gravarSessao(conta, cookies);

  return {
    estado: ESTADO.SUCESSO,
    conta,
    reusouSessao: false,
    sessao: estadoSessao(sessao),
    autenticado: true,
    marcadorPositivoMedido: false,
    url: page.url(),
    comprovante,
  };
};

/**
 * Abre sessão pela porta do CERTIFICADO — a conta PJ da OficialData.
 *
 * 🔴 Esta é a porta que PROTOCOLA. Medido na API do PNB em 2026-08-19: com
 * `autenticacaoVia: "EmailSenha"` o backend não concede nenhuma permissão de criar pesquisa — o
 * botão não está escondido, o servidor não autoriza. Com `EGov` ou certificado, libera. O gov.br
 * está fechado para automação (hCaptcha escala no campo de CPF), então o certificado é o único
 * caminho que fecha o ciclo sem humano no laço.
 *
 * 🔴 **Nenhuma senha é lida nem enviada aqui.** A conta PJ não tem uma (decisão de 2026-09-12), e
 * não há queda para a conta de e-mail+senha: contas diferentes têm saldos diferentes, e um
 * fallback silencioso faria o emolumento sair do caixa errado sem ninguém perceber até a fatura.
 *
 * ⚠️ **Duas peças de infraestrutura têm de estar de pé, e as duas falham em SILÊNCIO:**
 *
 * 1. o e-CNPJ dentro do banco NSS (`prepararCertificado()`, no boot do container);
 * 2. `AutoSelectCertificateForUrls` cobrindo `ridigital.org.br` na política do Chrome (escrita na
 *    IMAGEM — ver Dockerfile). Sem ela abre o MODAL NATIVO de escolha, que o puppeteer não vê:
 *    a página simplesmente nunca navega.
 *
 * Por isso o teto próprio (`config.onr.certTimeoutMs`) e a mensagem que nomeia as duas causas —
 * o sintoma das duas é idêntico ao de "portal fora do ar", e já custou uma sessão inteira no
 * SEFAZ-MG.
 *
 * ⚠️ Registro honesto: `#SignInButton` foi MEDIDO em `Acesso.aspx` (2026-08-18) e nunca CLICADO —
 * a conta PJ nasceu com R$ 0 e a virada espera depósito. O que vem depois do clique (postback,
 * redirect, tela intermediária de escolha de perfil) é conclusão de leitura de HTML, não medição.
 * Primeira corrida real deve rodar com `RPA_ONR_PERMITIR_PROTOCOLO=false` e olhar o comprovante.
 */
export const autenticarPorCertificado = async (page, { conta, motivo }) => {
  log.info('abrindo sessão nova por certificado', { conta, motivo, titular: config.certificado.titular });

  if (config.certificado.pfx === '') {
    throw new FalhaRpa(
      CODIGO.CREDENCIAL_AUSENTE,
      'modo certificado sem `RPA_A1_PFX` no container — nada a apresentar no handshake',
    );
  }

  await page.goto(alvo.urls.login, { waitUntil: 'domcontentloaded' });
  await recusarSeManutencao(page);

  const botao = alvo.login.certificado.css;

  if (!(await existe(page, botao))) {
    await arquivar(page, { conta, rotulo: 'login-cert-seletor-ausente' });
    throw new FalhaRpa(
      CODIGO.SELETOR_AUSENTE,
      `o botão de certificado (${botao}) não está em Acesso.aspx — a porta de login mudou de forma`,
      { contexto: { versaoSeletores: seletores.versao } },
    );
  }

  // Mesma invariante da porta de senha: captcha visível é PARE, não "tente assim mesmo". Aqui ele
  // não deveria aparecer (o reCAPTCHA do portal é do formulário de senha), e por isso a presença
  // dele nesta porta é sinal de que a origem mudou — vale parar e olhar.
  if (await captchaVisivel(page)) {
    const comprovante = await arquivar(page, { conta, rotulo: 'login-cert-captcha' });
    throw new FalhaRpa(
      CODIGO.CAPTCHA_VISIVEL,
      'o reCAPTCHA apareceu na porta do certificado, onde ele não existia. Parando: não resolvemos captcha.',
      { contexto: { comprovante } },
    );
  }

  await Promise.all([
    page
      .waitForNavigation({ waitUntil: 'domcontentloaded', timeout: config.onr.certTimeoutMs })
      .catch(() => undefined),
    page.click(botao),
  ]);

  const comprovante = await arquivar(page, { conta, rotulo: 'login-cert-resposta' });
  const check = await conferirSessao(page);

  if (!check.autenticado) {
    throw new FalhaRpa(
      CODIGO.CREDENCIAL_RECUSADA,
      'o clique no login por certificado não abriu sessão. As três causas, em ordem de frequência: '
        + '(1) a política AutoSelectCertificateForUrls da imagem não cobre ridigital.org.br e o modal '
        + 'nativo de escolha ficou aberto, invisível ao puppeteer; (2) o e-CNPJ não entrou no banco NSS '
        + 'no boot (ver `certificadoA1` no log de subida); (3) a conta PJ não está habilitada no portal. '
        + 'Nada foi protocolado e nada foi cobrado.',
      { contexto: { comprovante, url: page.url(), titular: config.certificado.titular } },
    );
  }

  const sessao = await gravarSessao(conta, await lerCookies(page));

  return {
    estado: ESTADO.SUCESSO,
    conta,
    modo: 'certificado',
    reusouSessao: false,
    sessao: estadoSessao(sessao),
    autenticado: true,
    url: page.url(),
    comprovante,
  };
};

/**
 * Importa uma sessão aberta POR UM HUMANO num navegador de verdade.
 *
 * 🔴 É o único caminho para PROTOCOLAR pedido hoje. Medido em 2026-08-19 na própria API do PNB:
 * com `autenticacaoVia: "EmailSenha"` o perfil "Cidadão" recebe 12 permissões em `pnb`, **todas de
 * leitura e pagamento** — não existe permissão de CRIAR pesquisa. Não é a tela escondendo o botão:
 * o backend não concede. Pedir exige certificado, IDRC, gov.br ou e-Not, e o gov.br está fechado
 * para automação por captcha.
 *
 * O humano loga uma vez no navegador dele e cola aqui o cabeçalho `Cookie` da requisição. Tem de
 * ser o cabeçalho, e não `document.cookie`: o cookie de sessão do ASP.NET é HttpOnly e o JavaScript
 * da página não o enxerga.
 *
 * Depois de importada, a sessão se sustenta sozinha: a janela é de 4 h e ROLANTE (ver `manter()`).
 */
export const importarSessao = async (page, cabecalhoCookie) => {
  const cookies = String(cabecalhoCookie)
    .split(';')
    .map((p) => p.trim())
    .filter(Boolean)
    .map((par) => {
      const i = par.indexOf('=');
      if (i <= 0) return null;
      return {
        name: par.slice(0, i).trim(),
        value: par.slice(i + 1).trim(),
        domain: 'ridigital.org.br',
        path: '/',
      };
    })
    .filter(Boolean);

  if (cookies.length === 0) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, 'nenhum cookie reconhecível no cabeçalho colado');
  }

  const conta = contaOnr();
  await gravarCookies(page, cookies);

  // 🔴 Confere ANTES de guardar: cookie colado errado que vira jar "válido" faz o robô achar que
  // tem sessão e descobrir o contrário no meio de um pedido pago.
  const check = await conferirSessao(page);
  if (!check.autenticado) {
    throw new FalhaRpa(
      CODIGO.SESSAO_EXPIRADA,
      'os cookies colados não abriram uma sessão autenticada. Confira se copiou o cabeçalho `Cookie` '
        + 'inteiro, do domínio ridigital.org.br, e com a sessão ainda viva no navegador.',
      { contexto: { cookiesRecebidos: cookies.length } },
    );
  }

  const sessao = await gravarSessao(conta, await lerCookies(page));

  return { estado: ESTADO.SUCESSO, conta, importada: true, cookies: cookies.length, sessao: estadoSessao(sessao), ...check };
};

/**
 * Batida de manutenção: empurra a janela de 4 h sem gastar um login novo.
 *
 * A validade é ROLANTE — cada requisição autenticada renova. Então manter viva é mais barato, e
 * MUITO mais seguro, do que relogar: login é onde o captcha aparece.
 */
export const manterSessao = async (page) => {
  const conta = contaOnr();
  const jar = await carregarSessao(conta);

  if (!jar?.cookies?.length) {
    return { estado: ESTADO.FALHA, codigo: CODIGO.SESSAO_EXPIRADA, mensagem: 'não há sessão para manter' };
  }

  await gravarCookies(page, jar.cookies);
  const check = await conferirSessao(page);

  if (!check.autenticado) {
    await descartarSessao(conta);
    return { estado: ESTADO.FALHA, codigo: CODIGO.SESSAO_EXPIRADA, mensagem: 'a sessão morreu antes da batida' };
  }

  const sessao = await gravarSessao(conta, await lerCookies(page));

  return { estado: ESTADO.SUCESSO, conta, sessao: estadoSessao(sessao), ...check };
};

export const situacaoSessao = async () => {
  const cred = credencialOnr();
  if (!cred.pronta) return { conta: null, modo: cred.modo, ...estadoSessao(null), motivo: `sem credencial (${cred.falta})` };

  const conta = contaOnr();
  return { conta, modo: cred.modo, ...estadoSessao(await carregarSessao(conta)) };
};
