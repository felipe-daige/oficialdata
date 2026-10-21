/**
 * Encadeamento automático do SSO do GOV.BR — UM login humano abre todos os alvos.
 *
 * Medido em 2026-09-22 (docs/verticais/advocacia/certidoes-govbr-eproc.md): logado o gov.br num
 * alvo, navegar para OUTRO `client_id` na mesma aba completa o OIDC sozinho, sem senha e sem 2FA —
 * mas só numa janela curta (0 min passou, 12 min já tinha caído). Até aqui quem repetia a navegação
 * era o humano no VNC, alvo por alvo. Este script faz esse percurso.
 *
 * O que ele FAZ: conecta pelo CDP no Chrome que o humano abriu (`login-humano-vnc.sh abrir`), visita
 * a entrada de cada alvo na MESMA aba (o humano vê tudo no VNC), segue o botão "gov.br" do Keycloak
 * do próprio alvo quando existe, espera o retorno autenticado e, nos alvos que já têm manutenção de
 * sessão (eproc TJSP/TJSC), importa o jar pela rota de sempre do RPA.
 *
 * O que ele NUNCA faz: interagir com a tela do gov.br. Login, 2FA e o consentimento de primeiro
 * acesso ("Autorizar") são do humano — o gov.br é fechado a automação por score (§3.3 do doc do
 * eproc) e isso não se contorna aqui. Quando o alvo para no gov.br, o script avisa e espera.
 * Também não imprime cookie, nem query string (carrega `code`/`state` do OIDC).
 *
 * Roda DENTRO do `rpa-1` sem estar na imagem: o `login-humano-vnc.sh encadear` copia este arquivo e
 * o `cdp-cru.mjs` para `/estado/govbr-manter/` e roda de lá. Assim o encadeamento não exige rebuild
 * nem restart do `rpa-1` — restart que derruba a sessão de 1 h do eproc
 * (memory feedback-sessao-eproc-govbr-fragil-a-restart).
 *
 * Uso direto (normalmente via login-humano-vnc.sh):
 *   node /estado/govbr-manter/govbr-encadear.mjs --encadear --porta PORTA_CDP --alvos eproc,jucees,jucemg [--espera 180]
 *   node /estado/govbr-manter/govbr-encadear.mjs --encadear --porta PORTA_CDP --alvos pdpj --nova-aba
 */

const eproc = (uf) => ({
  familia: 'eproc',
  rotulo: `Certidões ${uf.toUpperCase()} (eproc)`,
  host: `certidoes.${uf}.jus.br`,
  entrada: `https://certidoes.${uf}.jus.br/identificarSolicitante`,
  // Mesmo marcador do `tjsp-eproc/login.js`: `/logout` existe nos dois tenants quando autenticado.
  autenticado: (_caminho, html) => /href\s*=\s*["'][^"']*\/logout/i.test(html),
  importar: uf,
});

// Sigfácil (Vox): `certidao-online/login` → auth.<host> → sso.acesso.gov.br. Idêntico nas 11 juntas.
const sigfacil = (junta, host) => ({
  familia: 'sigfacil',
  rotulo: `Junta ${junta.toUpperCase()} (Sigfácil)`,
  host: `www.${host}`,
  entrada: `https://www.${host}/certidao-online/login`,
  // 🔴 Medido 2026-09-23 na JUCEES: o SSO fecha sozinho, mas o `pre-login` devolve para `/home`,
  // que é 404 no SPA. A sessão está aberta — falta só ir à aplicação. `depois` é esse salto.
  depois: `https://www.${host}/certidao-online/`,
  // Páginas que o `govbr-manter.mjs` visita para manter a sessão da APLICAÇÃO viva.
  // 🔴 São DUAS sessões (medido 2026-09-25 na JUCEES): a do `certidao-online` (a tela de escolha) e a
  // do portal `/s/…`, que recebe o pedido de fato. Só a primeira era visitada: ela seguia `VIVO`
  // enquanto o "Avançar" do formulário mandava ao gov.br. As duas precisam estar vivas.
  manter: [`https://www.${host}/certidao-online/`, `https://www.${host}/s/meus-dados`],
  autenticado: (caminho, html) => !/\/(pre-)?login\/?$/.test(caminho) && (
    (caminho.startsWith('/certidao-online') && (SINAL_SESSAO.test(html) || SIGFACIL_LOGADO.test(html)))
    || (caminho.startsWith('/s/meus-dados') && SIGFACIL_MEUS_DADOS.test(html))
  ),
  importar: null,
});

// Portal de Serviços: Keycloak próprio (realm `Portalservicos`) com IdP `brasilcidadao` = gov.br.
const portalServicos = (junta) => ({
  familia: 'portal-servicos',
  rotulo: `Junta ${junta.split('.')[0].toUpperCase()} (Portal de Serviços)`,
  host: `portalservicos.${junta}.gov.br`,
  // 🔴 Entrar pelo PORTAL, nunca direto no `certidaoweb` (medido 2026-09-23 na JUCEMG): sem a sessão
  // do Portal aberta antes, `certidaoweb` ↔ Keycloak giram até ERR_TOO_MANY_REDIRECTS — mesmo com
  // o login gov.br feito. Pelo Portal a cadeia fecha em 7 saltos e o `certidaoweb` abre direto.
  entrada: `https://portalservicos.${junta}.gov.br/Portal/`,
  // As DUAS sessões: a do Portal e a do `certidaoweb` (cliente Keycloak próprio). A do
  // `certidaoweb` da JUCEMG caiu em ~20 min ociosa em 2026-09-23.
  manter: [`https://portalservicos.${junta}.gov.br/Portal/`, `https://portalservicos.${junta}.gov.br/certidaoweb/selecionarCertidao.seam`],
  autenticado: (caminho, html) => /^\/(Portal|certidaoweb)\//.test(caminho) && SINAL_SESSAO.test(html),
  importar: null,
});

// CCC (Cadastro Centralizado de Contribuinte) da SVRS: IE de todas as UFs numa tela só.
// `/NFE/CCC` → 302 `/Soe/Login?provider=OpenIdConnect` → sso.acesso.gov.br. Sem sessão o portal
// SEMPRE redireciona, então estar em `/NFE/CCC` já é a prova de login. Contexto e a porta
// alternativa (SOE-RS por certificado): docs/provedores/sefaz-rs/sintegra.md §"2026-09-23".
const ccc = () => ({
  familia: 'ccc',
  rotulo: 'CCC · Cadastro Centralizado de Contribuinte (SVRS)',
  host: 'dfe-portal.svrs.rs.gov.br',
  entrada: 'https://dfe-portal.svrs.rs.gov.br/NFE/CCC',
  manter: ['https://dfe-portal.svrs.rs.gov.br/NFE/CCC'],
  autenticado: (caminho, html) => /^\/nfe\/ccc\/?$/i.test(caminho)
    && /name\s*=\s*["']CodUf["']/.test(html) && /name\s*=\s*["']CodInscrMf["']/.test(html)
    && /BtnPesquisarCodInscrMf/.test(html),
  importar: null,
});

// eProcesso da SIT/MTE (Certidão de Débitos Trabalhistas — multas da fiscalização, ≠ CNDT do TST).
// ASP.NET Core + OIDC direto no gov.br (`client_id=eprocesso.sit.trabalho.gov.br`, form_post),
// medido anônimo em 2026-09-28. A entrada é o `/login/Gov_Br` porque `/Certidao/Emitir` anônimo cai
// em `/Entrar`, tela que só tem o botão. Anônimo NUNCA fica em `/Certidao/Emitir` (302 → `/Entrar`),
// então estar lá é a prova de login. O 1º acesso pede "Autorizar" no gov.br (o `620` da InfoSimples).
const mte = () => ({
  familia: 'mte',
  rotulo: 'MTE · Certidão de Débitos Trabalhistas (eProcesso SIT)',
  host: 'eprocesso.sit.trabalho.gov.br',
  entrada: 'https://eprocesso.sit.trabalho.gov.br/login/Gov_Br?returnUrl=%2FCertidao%2FEmitir',
  depois: 'https://eprocesso.sit.trabalho.gov.br/Certidao/Emitir',
  manter: ['https://eprocesso.sit.trabalho.gov.br/Certidao/Emitir'],
  autenticado: (caminho, html) => /^\/certidao\/emitir\/?$/i.test(caminho)
    && /name\s*=\s*["']Consulta\.NrInscricao["']/.test(html) && /inscricaoEmpregadorDropdownList/.test(html),
  importar: null,
});

// eproc de PROCESSOS do TJSP (≠ portal de certidões): `Entrar no Sistema` → gov.br. Medição de
// 2026-10-02 — saber se o usuário logado tem busca por parte, que a consulta pública não tem
// (docs/produtos/monitoramento-processos/mapa-sistemas-tribunais.md §Próximos do eproc). Logado, a
// página traz o link de sair; a de entrada não.
const eprocProcessosTjsp = () => ({
  familia: 'eproc-processos',
  rotulo: 'eproc TJSP · processos (1º grau)',
  host: 'eproc1g.tjsp.jus.br',
  entrada: 'https://eproc1g.tjsp.jus.br/eproc/externo_controlador.php?acao=principal',
  autenticado: (caminho, html) => /\/eproc\/controlador\.php/i.test(caminho) || /acao=sair|logout/i.test(html),
  importar: null,
});

// SIGEF/INCRA — consulta de parcelas atrás de F5 TSPD + gov.br OIDC (`client_id=sigef.incra.gov.br`).
// Fase 0 em docs/provedores/incra/sigef-parcelas.md: logado, testar se aceita CPF/CNPJ de terceiro.
const sigef = () => ({
  familia: 'sigef',
  rotulo: 'SIGEF · consulta de parcelas (INCRA)',
  host: 'sigef.incra.gov.br',
  entrada: 'https://sigef.incra.gov.br/consultar/parcelas/',
  autenticado: (caminho, html) => /^\/consultar\/parcelas/i.test(caminho) && SINAL_SESSAO.test(html),
  importar: null,
});

// Tela logada do `certidao-online` da Sigfácil: o texto "Solicitar nova certidão" vem partido em
// tags e a tela não traz "Sair" no corpo; o botão e o link de acompanhamento só existem logado.
const SIGFACIL_LOGADO = /botao-certidao-simplificada|certidao-online\/lista-solicitacao/;
// Portal `/s/meus-dados` logado: o formulário do cadastro do requerente (campo do CEP e botão Salvar).
const SIGFACIL_MEUS_DADOS = /Meus Dados[\s\S]*(Logradouro|SALVAR)/i;

// Tela da aplicação com saída de sessão. Sem isso, "chegou ao host" pode ser página de erro.
const SINAL_SESSAO = /\bsair\b|logout/i;

const tjto = (grau) => {
  const entrada = `https://eproc${grau}.tjto.jus.br/eprocV2_prod_${grau}grau/externo_controlador.php?acao=tjto@md_tjto_consulta_publica/listar`;
  return { familia: 'tjto', rotulo: `TJTO ${grau}º`, host: `eproc${grau}.tjto.jus.br`, entrada, manter: [entrada], importar: null,
    autenticado: (_c, html) => /id=["']cpf["']/.test(html) && /Respons.vel Pela Consulta/.test(html) };
};

export const ALVOS = Object.freeze({
  // Medidos em 15/10/2026 após login humano no Jus.br. Entrar pela raiz: `/consulta`
  // pode ficar em Carregando; o formulário efetivo de processos fica em `/home`.
  // GET periódico só observa o formulário/SSO; duração e renovação PDPJ seguem não homologadas.
  pdpjprocessos: {
    familia: 'pdpj',
    rotulo: 'PDPJ · consulta de processos',
    host: 'portaldeservicos.pdpj.jus.br',
    entrada: 'https://portaldeservicos.pdpj.jus.br/',
    depois: 'https://portaldeservicos.pdpj.jus.br/home',
    manter: ['https://portaldeservicos.pdpj.jus.br/'],
    autenticado: (caminho, html) => /^\/home\/?$/.test(caminho)
      && /name\s*=\s*["']numeroProcesso["']/.test(html) && /account_circle/.test(html),
    importar: null,
  },
  pdpjseeu: {
    familia: 'pdpj',
    rotulo: 'PDPJ · consulta criminal SEEU',
    host: 'consulta-criminal.pdpj.jus.br',
    entrada: 'https://consulta-criminal.pdpj.jus.br/',
    manter: ['https://consulta-criminal.pdpj.jus.br/'],
    autenticado: (caminho, html) => /^\/tela-consulta\/?$/.test(caminho)
      && /name\s*=\s*["']strCpf["']/.test(html) && /name\s*=\s*["']strNomeMae["']/.test(html),
    importar: null,
  },
  tjto1: tjto(1),
  tjto2: tjto(2),
  tjsp: eproc('tjsp'),
  tjsc: eproc('tjsc'),
  // Mapeados em 2026-09-23 (docs/provedores/jucer/junta-comercial-ro.md).
  jucees: { ...sigfacil('es', 'simplifica.es.gov.br'), hostsAlternativos: ['simplifica.es.gov.br'] },
  jucetins: sigfacil('to', 'simplifica.to.gov.br'),
  jucern: sigfacil('rn', 'redesim.rn.gov.br'),
  jucep: sigfacil('pb', 'redesim.pb.gov.br'),
  juceg: sigfacil('go', 'portaldoempreendedorgoiano.go.gov.br'),
  jucepi: sigfacil('pi', 'piauidigital.pi.gov.br'),
  jucer: sigfacil('ro', 'empresafacil.ro.gov.br'),
  juceal: sigfacil('al', 'facilita.al.gov.br'),
  jucepar: sigfacil('pr', 'empresafacil.pr.gov.br'),
  jucema: sigfacil('ma', 'empresafacil.ma.gov.br'),
  jucese: sigfacil('se', 'agiliza.se.gov.br'),
  jucemg: portalServicos('jucemg.mg'),
  jucisrs: portalServicos('jucisrs.rs'),
  jucisdf: portalServicos('jucis.df'),
  jucemat: portalServicos('jucemat.mt'),
  jucems: portalServicos('jucems.ms'),
  jucec: portalServicos('jucec.ce'),
  jucea: portalServicos('jucea.am'),
  jucap: portalServicos('jucap.ap'),
  ccc: ccc(),
  mte: mte(),
  tjspeproc: eprocProcessosTjsp(),
  sigef: sigef(),
});

const daFamilia = (familia) => Object.keys(ALVOS).filter((k) => ALVOS[k].familia === familia);

export const GRUPOS = Object.freeze({
  pdpj: daFamilia('pdpj'),
  eproc: daFamilia('eproc'),
  sigfacil: daFamilia('sigfacil'),
  'portal-servicos': daFamilia('portal-servicos'),
  juntas: [...daFamilia('sigfacil'), ...daFamilia('portal-servicos')],
  todos: Object.keys(ALVOS),
});

/** `"eproc,jucemg"` → chaves, na ordem pedida e sem repetir. Nome desconhecido é erro. */
export const resolverAlvos = (texto) => {
  const nomes = String(texto ?? '').split(',').map((s) => s.trim().toLowerCase()).filter(Boolean);
  if (nomes.length === 0) throw new Error('informe ao menos um alvo (--alvos)');
  const chaves = [];
  for (const nome of nomes) {
    const lista = GRUPOS[nome] ?? (Object.hasOwn(ALVOS, nome) ? [nome] : null);
    if (!lista) {
      throw new Error(`alvo desconhecido: ${nome} (grupos: ${Object.keys(GRUPOS).join(', ')})`);
    }
    for (const chave of lista) if (!chaves.includes(chave)) chaves.push(chave);
  }
  return chaves;
};

const decodificar = (s) => s.replace(/&amp;/g, '&');

/** Link do botão gov.br num Keycloak (IdP `brasilcidadao`/`gov.br`), absoluto. Outro IdP: null. */
export const linkBroker = (html, base) => {
  const tjto = /href\s*=\s*["'](https:\/\/idp\.tjto\.jus\.br\/connect\/authorize[^"']*)["']/i.exec(String(html));
  if (tjto && new URL(base).hostname.endsWith('.tjto.jus.br')) return new URL(decodificar(tjto[1]), base).toString();
  for (const [, href] of String(html).matchAll(/href\s*=\s*["']([^"']*\/broker\/([^/"']+)\/login[^"']*)["']/gi)) {
    const idp = /\/broker\/([^/"']+)\/login/i.exec(href)[1].toLowerCase();
    if (!/brasilcidadao|gov\.?br|govbr/.test(idp)) continue;
    try {
      return new URL(decodificar(href), base).toString();
    } catch {
      return null;
    }
  }
  return null;
};

/**
 * Onde a aba está, do ponto de vista de UM alvo:
 * GOVBR (tela do gov.br, só o humano age) · BROKER (Keycloak do alvo com botão gov.br) ·
 * LOGIN (tela de entrada do alvo) · AUTENTICADO · ERRO_REDE (página de erro do Chrome) ·
 * BLOQUEADO (WAF do alvo classificou como robô) ·
 * OUTRO (qualquer outra coisa, inclusive carregando).
 */
export const hostDoAlvo = (alvo, host) => host === alvo.host || (alvo.hostsAlternativos ?? []).includes(host);
export const classificar = (alvo, { url, html = '' }) => {
  let u;
  try {
    u = new URL(url);
  } catch {
    return 'OUTRO';
  }
  // Página de erro do próprio Chrome (DNS, recusa, timeout): esperar não muda nada.
  if (u.protocol === 'chrome-error:') return 'ERRO_REDE';
  if (u.hostname === 'acesso.gov.br' || u.hostname.endsWith('.acesso.gov.br')) return 'GOVBR';
  // WAF do alvo classificou o acesso como robô (TJSC, 2026-09-23: "Bloqueio temporário do portal
  // institucional", Support ID terminado em `_BOT`). Esperar não destrava; relatar e seguir.
  if (/bloqueio tempor[aá]rio|Support ID:\s*\d+_BOT/i.test(html)) return 'BLOQUEADO';
  if (alvo.familia === 'ccc' && u.hostname === alvo.host && /^\/Erro\/NivelGovBrInsuficiente\/?$/i.test(u.pathname)) return 'ACESSO_RECUSADO';

  const keycloak = /\/realms\//.test(u.pathname);
  if (keycloak) return linkBroker(html, url) ? 'BROKER' : 'LOGIN';
  if (!hostDoAlvo(alvo, u.hostname)) return 'OUTRO';
  if (alvo.autenticado(u.pathname, String(html))) return 'AUTENTICADO';
  if (alvo.familia === 'tjto' && linkBroker(html, url)) return 'BROKER';
  if (/\/(pre-)?login\/?$|identificarSolicitante/i.test(u.pathname) || /identificarSolicitante/.test(html)
    || (alvo.familia === 'mte' && /^\/Entrar\/?$/i.test(u.pathname))) return 'LOGIN';
  return 'OUTRO';
};

/** Host + caminho, sem query nem fragmento — o `code`/`state` do OIDC não sai no relatório. */
export const caminhoSeguro = (url) => {
  try {
    const u = new URL(url);
    return u.protocol.startsWith('http') ? `${u.hostname}${u.pathname}` : url;
  } catch {
    return 'url-invalida';
  }
};

const argumento = (argv, nome, padrao = null) => {
  const i = argv.indexOf(`--${nome}`);
  return i >= 0 && argv[i + 1] !== undefined ? argv[i + 1] : padrao;
};

const hostDe = (url) => {
  try {
    return new URL(url).hostname;
  } catch {
    return '';
  }
};
const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const log = (linha) => console.error(`[encadear] ${linha}`);

const importarSessao = async (tribunal, porta) => {
  if (!process.env.RPA_TOKEN) return { estado: 'FALHA', codigo: 'RPA_TOKEN_AUSENTE' };
  try {
    const resposta = await fetch(`http://127.0.0.1:${process.env.RPA_PORTA ?? 3000}/tjsp-eproc/sessao/importar`, {
      method: 'POST',
      headers: { authorization: `Bearer ${process.env.RPA_TOKEN}`, 'content-type': 'application/json' },
      body: JSON.stringify({ tribunal, porta }),
      signal: AbortSignal.timeout(45000),
    });
    const r = await resposta.json();
    // Lista fechada de metadados — nenhum cookie.
    return { estado: r.estado, codigo: r.codigo ?? null, expiraEm: r.sessao?.expiraEm ?? null };
  } catch {
    return { estado: 'FALHA', codigo: 'IMPORTACAO_INDISPONIVEL' };
  }
};

const percorrer = async (page, chave, esperaMs) => {
  const alvo = ALVOS[chave];
  log(`${chave}: abrindo ${alvo.entrada}`);
  try {
    await page.goto(alvo.entrada, { waitUntil: 'domcontentloaded', timeout: 45000 });
  } catch {
    // Cadeia de 302 pode estourar o evento; o laço abaixo lê onde a aba parou.
  }

  const limite = Date.now() + esperaMs;
  let noGovbrDesde = null;
  let avisou = false;
  let brokerSeguido = false;
  let depoisVisitado = false;
  let estado = 'OUTRO';

  while (Date.now() < limite) {
    await dormir(2000);
    let html = '';
    try {
      html = await page.content();
    } catch {
      continue; // navegando no meio da leitura
    }
    estado = classificar(alvo, { url: page.url(), html });
    if (['AUTENTICADO', 'ERRO_REDE', 'BLOQUEADO'].includes(estado)) break;

    if (estado === 'BROKER' && !brokerSeguido) {
      brokerSeguido = true;
      log(`${chave}: seguindo o botão gov.br do Keycloak do alvo`);
      await page.goto(linkBroker(html, page.url()), { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => undefined);
      continue;
    }

    // Voltou ao host do alvo fora da aplicação (ex.: `/home` 404 da Sigfácil): ir à aplicação.
    if (estado === 'OUTRO' && alvo.depois && !depoisVisitado && hostDoAlvo(alvo, hostDe(page.url()))) {
      depoisVisitado = true;
      log(`${chave}: login voltou fora da aplicação; indo para ${alvo.depois}`);
      await page.goto(alvo.depois, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => undefined);
      continue;
    }

    if (estado === 'GOVBR') {
      noGovbrDesde ??= Date.now();
      if (!avisou && Date.now() - noGovbrDesde > 10000) {
        avisou = true;
        log(`${chave}: parado no gov.br — ação HUMANA no VNC (login, 2FA ou "Autorizar" do 1º acesso). Aguardando até ${Math.round((limite - Date.now()) / 1000)}s`);
      }
    } else {
      noGovbrDesde = null;
    }
  }

  const resultado = { alvo: chave, rotulo: alvo.rotulo, estado, onde: caminhoSeguro(page.url()) };
  if (estado === 'AUTENTICADO' && alvo.importar) {
    resultado.sessao = await importarSessao(alvo.importar, Number(process.env.ENCADEAR_PORTA));
  } else if (estado === 'AUTENTICADO') {
    // Honesto: o login abriu, mas ninguém mantém esta sessão viva ainda.
    resultado.sessao = { estado: 'SEM_MANUTENCAO' };
  }
  log(`${chave}: ${estado}${resultado.sessao ? ` · sessão ${resultado.sessao.estado}` : ''}`);
  return resultado;
};

export const executar = async (argv) => {
  const porta = Number(argumento(argv, 'porta'));
  if (!Number.isInteger(porta) || porta < 1024 || porta > 65535) throw new Error('--porta CDP inválida');
  const chaves = resolverAlvos(argumento(argv, 'alvos'));
  const esperaMs = Math.max(30, Math.min(900, Number(argumento(argv, 'espera', 180)) || 180)) * 1000;
  process.env.ENCADEAR_PORTA = String(porta);

  // CDP cru, não Puppeteer: `puppeteer.connect` trava no Chrome 153 (ver `cdp-cru.mjs`).
  const { conectar } = await import('./cdp-cru.mjs');
  const browser = await conectar({ porta });
  const resultados = [];
  try {
    // `--nova-aba` preserva os serviços já abertos no navegador compartilhado.
    const paginas = (await browser.pages()).filter((p) => !p.url().startsWith('devtools://'));
    const page = argv.includes('--nova-aba') ? await browser.newPage()
      : paginas.find((p) => p.url() !== 'about:blank') ?? paginas[0] ?? await browser.newPage();
    await page.bringToFront().catch(() => undefined);
    for (const chave of chaves) resultados.push(await percorrer(page, chave, esperaMs));
  } finally {
    // Desconecta — NUNCA fecha: o Chrome é do humano e continua aberto no VNC.
    await browser.disconnect();
  }
  console.log(JSON.stringify(resultados, null, 2));
  return resultados.every((r) => r.estado === 'AUTENTICADO' && r.sessao?.estado !== 'FALHA') ? 0 : 1;
};

// Flag PRÓPRIA (não `--executar`): o `govbr-manter.mjs` importa este módulo pelo catálogo, e um
// `--executar` do processo dele dispararia este main junto.
if (process.argv.includes('--encadear')) {
  executar(process.argv).then((codigo) => { process.exitCode = codigo; }, (erro) => {
    console.error(`[encadear] ${erro.message}`);
    process.exitCode = 2;
  });
}
