import { carregarSessao, estadoSessao, gravarSessao } from '../sessao.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';

// Sessão de aplicação: cada tribunal tem seu próprio cookie e jar.
// Contrato: docs/verticais/advocacia/certidoes-govbr-eproc.md §3.4.
const FAMILIA = 'tjsp-eproc';
const PORTAIS = Object.freeze({ tjsp: 'certidoes.tjsp.jus.br', tjsc: 'certidoes.tjsc.jus.br', tjms: 'certidoes.tjms.jus.br' });
// Cookie de sessão do portal: TJSP/TJSC usam `certidao_session`; o TJMS, `certidoes_session` (medido 21/11/2026).
const cookieSessao = (host) => (host === 'certidoes.tjms.jus.br' ? 'certidoes_session' : 'certidao_session');
const filas = new Map();

export const portalDe = (tribunal = 'tjsp') => {
  if (!Object.hasOwn(PORTAIS, tribunal)) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_INCOMPATIVEL, 'tribunal deve ser tjsp, tjsc ou tjms');
  }
  return PORTAIS[tribunal];
};

// Só HTTP: não espera a fila global de navegador e seus captchas de vários minutos.
// Importação e renovação da mesma sessão jamais se atropelam.
const exclusivo = (tribunal, tarefa) => {
  portalDe(tribunal);
  const resultado = (filas.get(tribunal) ?? Promise.resolve()).then(tarefa);
  filas.set(tribunal, resultado.catch(() => undefined));
  return resultado;
};

const dominioConfere = (host, dominio) => host === dominio.replace(/^\./, '')
  || (dominio.startsWith('.') && host.endsWith(dominio));

const cookiesValidos = (cookies, host) => {
  if (!Array.isArray(cookies) || cookies.length === 0 || cookies.length > 300) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, 'informe um jar JSON com cookies do login humano');
  }
  return cookies.filter((c) => {
    if (!c || typeof c.domain !== 'string') return false;
    // Preserva dispositivo confiável/SSO, mas não credenciais de outras abas.
    if (![host, 'sso.acesso.gov.br', 'sso.tjsc.jus.br'].some((h) => dominioConfere(h, c.domain))) return false;
    // O portal do TJMS grava um cookie SEM nome (21/11/2026); não autentica nada e recusá-lo derrubava o jar inteiro.
    if (c.name === '') return false;
    if (typeof c.name !== 'string' || !/^[!#$%&'*+.^_`|~\w-]+$/.test(c.name)
      || typeof c.value !== 'string' || /[\x00-\x20\x7f;,]/.test(c.value)
      || typeof c.path !== 'string' || !c.path.startsWith('/') || !Number.isFinite(c.expires)) {
      throw new FalhaRpa(CODIGO.CREDENCIAL_INCOMPATIVEL, 'cookie fora do formato Puppeteer/CDP');
    }
    return true;
  });
};

/** Chrome local aberto pelo humano via VNC. Nunca abre navegador ou faz login. */
export const capturarCookies = async (porta) => {
  if (!Number.isInteger(porta) || porta < 1024 || porta > 65535) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_INCOMPATIVEL, 'porta CDP local inválida');
  }
  const { default: puppeteer } = await import('puppeteer-core');
  let browser;
  let client;
  try {
    browser = await puppeteer.connect({ browserURL: `http://127.0.0.1:${porta}`, defaultViewport: null, protocolTimeout: 15000 });
    client = await browser.target().createCDPSession();
    // Inclui SSO fora do domínio da aba atual, assim como Network.getAllCookies do extrator original.
    return (await client.send('Storage.getCookies')).cookies;
  } catch {
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE, 'não foi possível ler o Chrome local; confira a porta CDP do login humano');
  } finally {
    await client?.detach().catch(() => undefined);
    await browser?.disconnect();
  }
};

/** Set-Cookie separado pelo runtime; não dividir em vírgula (Expires contém vírgula). */
const renovarCookies = (cookies, headers, host, agora) => {
  const novos = [...cookies];
  let expiraEm = null;
  for (const linha of headers.getSetCookie()) {
    const [par, ...partes] = linha.split(';');
    const igual = par.indexOf('=');
    if (igual < 1) continue;
    const atributos = Object.fromEntries(partes.map((p) => {
      const i = p.indexOf('=');
      return i < 0 ? [p.trim().toLowerCase(), true] : [p.slice(0, i).trim().toLowerCase(), p.slice(i + 1).trim()];
    }));
    const domain = atributos.domain ?? host;
    if (typeof domain !== 'string' || !dominioConfere(host, domain)) continue;
    const maxAge = /^-?\d+$/.test(atributos['max-age'] ?? '') ? Number(atributos['max-age']) : NaN;
    const validade = Number.isFinite(maxAge) ? agora + maxAge * 1000 : Date.parse(atributos.expires ?? '');
    const cookie = {
      name: par.slice(0, igual), value: par.slice(igual + 1), domain,
      path: atributos.path ?? '/', expires: Number.isFinite(validade) ? validade / 1000 : -1,
      httpOnly: atributos.httponly === true, secure: atributos.secure === true,
    };
    const indice = novos.findIndex((c) => c.name === cookie.name
      && c.domain.replace(/^\./, '') === domain.replace(/^\./, '') && c.path === cookie.path);
    if (indice >= 0) novos.splice(indice, 1);
    if (!Number.isFinite(validade) || validade > agora) novos.push(cookie);
    if (cookie.name === cookieSessao(host) && cookie.path === '/' && validade > agora) {
      expiraEm = new Date(validade).toISOString();
    }
  }
  if (!expiraEm) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `portal não declarou uma nova validade para ${cookieSessao(host)}`);
  }
  return { cookies: cookiesValidos(novos, host), expiraEm };
};

const conferirERenovar = async (tribunal, recebidos, fetchImpl) => {
  const host = portalDe(tribunal);
  const cookies = cookiesValidos(recebidos, host);
  const agora = Date.now();
  const enviados = cookies.filter((c) => dominioConfere(host, c.domain) && c.path === '/'
    && (c.expires === -1 || c.expires * 1000 > agora));
  if (!enviados.some((c) => c.name === cookieSessao(host) && c.value !== '')) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, `não há ${cookieSessao(host)} vigente deste tribunal; refaça o login humano`);
  }

  let resposta;
  let html;
  try {
    resposta = await fetchImpl(`https://${host}/`, {
      headers: { cookie: enviados.map((c) => `${c.name}=${c.value}`).join('; '), 'accept-language': 'pt-BR,pt;q=0.9' },
      redirect: 'manual', signal: AbortSignal.timeout(20000),
    });
    html = await resposta.text();
  } catch {
    // Não propagar erros do cliente HTTP: podem carregar headers/credenciais.
    throw new FalhaRpa(CODIGO.TIMEOUT, 'portal de certidões não respondeu; jar preservado', { recuperavel: true });
  }
  const texto = html.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ');
  const pedeLogin = /credenc|entrar com|identifique-se/i.test(texto)
    || /href\s*=\s*["'][^"']*\/identificarSolicitante(?:[?"'])/i.test(html);
  const destino = resposta.headers.get('location') ?? '';
  if ([401, 419].includes(resposta.status) || (resposta.status === 200 && pedeLogin)
    || (resposta.status >= 300 && resposta.status < 400 && /identificarSolicitante|sso\.|\/login(?:[/?]|$)/i.test(destino))) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'portal exige novo login humano via VNC');
  }
  if (resposta.status !== 200) {
    throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `portal respondeu HTTP ${resposta.status}; jar preservado`, { recuperavel: true });
  }
  // Ausência de login também descreve tela vazia/erro. Exige o serviço medido no portal.
  //
  // 🔴 `/pedidoCertidao` como link de `<a href>` é ESPECÍFICO do TJSP — medido 2026-09-22: o TJSC
  // (mesmo sistema, tenant separado) chega na mesma página com o mesmo conteúdo autenticado
  // ("Nível GOV.BR: Ouro", menu "Requisição Certidão"), mas o item de menu usa `href="#"` +
  // JavaScript pra navegar, nunca um `<a href="/pedidoCertidao">` estático. `/logout`, por outro
  // lado, é link real nos DOIS tenants sempre que autenticado — é o marcador portável.
  if (!/href\s*=\s*["'](?:https:\/\/certidoes\.(?:tjsp|tjsc|tjms)\.jus\.br)?\/logout(?:["'])/i.test(html)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'página sem marcador positivo do serviço; jar preservado');
  }
  const dataServidor = Date.parse(resposta.headers.get('date') ?? '');
  const renovados = renovarCookies(cookies, resposta.headers, host, Number.isFinite(dataServidor) ? dataServidor : agora);
  const jar = await gravarSessao(tribunal, renovados.cookies, renovados.expiraEm, FAMILIA);
  return { estado: ESTADO.SUCESSO, tribunal, autenticado: true, sessao: estadoSessao(jar) };
};

export const importarSessao = ({ tribunal = 'tjsp', cookies, porta } = {}, fetchImpl = fetch) => exclusivo(tribunal, async () => {
  if (porta !== undefined && cookies !== undefined) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_INCOMPATIVEL, 'informe cookies OU porta CDP');
  }
  const recebidos = porta === undefined ? cookies : await capturarCookies(porta);
  return { ...(await conferirERenovar(tribunal, recebidos, fetchImpl)), importada: true };
});

// Os códigos pertencem ao portal que recebeu o pedido. Com opção ausente ou ambígua, parar antes do POST.
export async function prepararTjsc(corpo, html, municipios) {
  const recusar = () => {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'dados do pedido incompatíveis com o formulário do TJSC; nada foi enviado');
  };
  const normalizar = (valor) => String(valor).normalize('NFD').replace(/\p{M}/gu, '').trim().toUpperCase();
  const codigo = (lista, nome) => {
    if (!nome?.trim()) recusar();
    const opcoes = lista.filter((item) => item?.nome && normalizar(item.nome) === normalizar(nome));
    if (opcoes.length !== 1 || !/^[1-9]\d*$/.test(String(opcoes[0].id))) recusar();
    return String(opcoes[0].id);
  };
  if (!/action="(?:https:\/\/certidoes\.tjsc\.jus\.br)?\/processaCertidao"/i.test(html)
    || !corpo.has('declaracaoVeracidadeDados') || !corpo.has('declaracaoLGPD')
    || corpo.get('certidao_terceiros') !== 'true' || corpo.get('modelo[]') !== '1'
    || !['1', '2'].includes(corpo.get('instancia[]')) || !corpo.get('finalidade')?.trim()
    || corpo.get('tipo_pessoa') !== corpo.get('tipo_pessoa_hidden')) recusar();
  if (corpo.get('tipo_pessoa') === '1') {
    for (const campo of ['rg', 'nacionalidade', 'estado_civil', 'data_nascimento', 'outros_dados_endereco']) {
      const caixa = campo === 'outros_dados_endereco' ? 'endereco_nao_tem' : campo + '_nao_tem';
      if (Boolean(corpo.get(campo)?.trim()) === corpo.has(caixa)) recusar();
    }
    if (corpo.has('rg') !== corpo.has('orgao_expedidor')) recusar();
    if (!corpo.get('nome_mae')?.trim() || !corpo.get('nome_pai')?.trim()
      || corpo.has('nome_mae_nao_tem') || corpo.has('nome_pai_nao_tem')) recusar();
  } else if (corpo.get('tipo_pessoa') !== '2' || !corpo.get('outros_dados_endereco')?.trim() || corpo.has('endereco_nao_tem')) {
    recusar();
  }

  for (const campo of ['estado_endereco', 'nacionalidade', 'estado_civil']) {
    if (!corpo.has(campo)) continue;
    const select = html.match(new RegExp('<select[^>]*name="' + campo + '"[^>]*>([\\s\\S]*?)</select>', 'i'))?.[1];
    if (!select) recusar();
    const opcoes = [...select.matchAll(/<option[^>]*value="(\d+)"[^>]*>([^<]*)<\/option>/gi)]
      .map(([, id, nome]) => ({ id, nome: nome.replace(/\(a\)$/i, '') }));
    const valor = corpo.get(campo);
    corpo.set(campo, codigo(opcoes, campo === 'nacionalidade' && /^brasileiro$/i.test(valor) ? 'Brasileira' : valor));
  }
  if (!/^\d{2}$/.test(corpo.get('estado_endereco'))) recusar();
  const lista = await municipios(corpo.get('estado_endereco'));
  const id = codigo(Object.values(lista), corpo.get('municipio_endereco'));
  corpo.set('municipio_endereco', id);
  corpo.set('oldIdMunicipio', id);
}

/**
 * Protocola uma certidão de verdade — ato jurídico em nome do consultado, não é leitura.
 *
 * 🔴 **A interpretação da resposta é HONESTA sobre o que não sabemos.** Até o primeiro envio real
 * autorizado (`docs/verticais/advocacia/certidoes-govbr-eproc.md` §3.4), ninguém mediu o formato
 * de sucesso do `POST /processaCertidao` — nem se é `302` com flash message, nem se o número do
 * pedido vem no corpo ou só aparece depois numa segunda tela. Por isso esta função NUNCA afirma
 * `protocolado: true/false`: devolve o material cru (status, `location`, amostra do corpo) pra
 * quem chama decidir, e o jar só é sobrescrito pelo cookie que a PRÓPRIA origem confirmar — nunca
 * por suposição de sucesso. Quando o contrato real for medido, quem ler `amostraResposta` aqui
 * ensina o classificador certo, sem adivinhar antes da hora.
 */
export const protocolar = ({ tribunal = 'tjsp', campos } = {}, fetchImpl = fetch) => exclusivo(tribunal, async () => {
  if (!campos || typeof campos !== 'object' || Array.isArray(campos)) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_INCOMPATIVEL, 'informe os campos do formulário em `campos`');
  }

  const jar = await carregarSessao(tribunal, FAMILIA);
  const sessao = estadoSessao(jar);
  if (!sessao.existe || !sessao.viva) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'sem sessão viva; refaça o login humano via VNC antes de protocolar');
  }

  const host = portalDe(tribunal);
  const agora = Date.now();
  const enviaveis = (cookies) => cookies.filter((c) => dominioConfere(host, c.domain) && c.path === '/'
    && (c.expires === -1 || c.expires * 1000 > agora));
  const cabecalhoCookie = (cookies) => enviaveis(cookies).map((c) => `${c.name}=${c.value}`).join('; ');

  // 1. Token CSRF fresco — `_token` é por carregamento de página, o do jar já pode ter expirado.
  let respostaFormulario;
  let htmlFormulario;
  try {
    respostaFormulario = await fetchImpl(`https://${host}/pedidoCertidao`, {
      headers: { cookie: cabecalhoCookie(jar.cookies), 'accept-language': 'pt-BR,pt;q=0.9' },
      redirect: 'manual', signal: AbortSignal.timeout(20000),
    });
    htmlFormulario = await respostaFormulario.text();
  } catch {
    throw new FalhaRpa(CODIGO.TIMEOUT, 'portal de certidões não respondeu ao abrir o formulário; nada foi enviado', { recuperavel: true });
  }
  if (!/href\s*=\s*["'](?:https:\/\/certidoes\.(?:tjsp|tjsc|tjms)\.jus\.br)?\/logout(?:["'])/i.test(htmlFormulario)) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'sessão caiu antes de abrir o formulário; refaça o login humano via VNC');
  }
  const token = htmlFormulario.match(/name="_token"\s+type="hidden"\s+value="([^"]+)"/)?.[1];
  if (!token) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'formulário sem token CSRF; nada foi enviado');
  }

  // 2. Envio — POST clássico (confirmado 2026-09-22: sem AJAX, sem captcha neste formulário).
  const corpo = new URLSearchParams({ _token: token, ...campos });
  if (tribunal === 'tjsc') {
    await prepararTjsc(corpo, htmlFormulario, async (estado) => {
      const resposta = await fetchImpl(`https://${host}/municipios/${estado}`, {
        headers: { cookie: cabecalhoCookie(jar.cookies), accept: 'application/json' },
        redirect: 'manual', signal: AbortSignal.timeout(10000),
      });
      if (!resposta.ok) {
        throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'TJSC não confirmou o município; nada foi enviado');
      }
      return resposta.json();
    });
  }
  let respostaEnvio;
  let htmlEnvio;
  try {
    respostaEnvio = await fetchImpl(`https://${host}/processaCertidao`, {
      method: 'POST',
      headers: {
        cookie: cabecalhoCookie(jar.cookies), 'accept-language': 'pt-BR,pt;q=0.9',
        'content-type': 'application/x-www-form-urlencoded', referer: `https://${host}/pedidoCertidao`,
      },
      body: corpo.toString(), redirect: 'manual', signal: AbortSignal.timeout(30000),
    });
    htmlEnvio = await respostaEnvio.text();
  } catch {
    // 🔴 Estado AMBÍGUO de propósito: o POST pode ter chegado na origem mesmo sem resposta pra
    // nós. `TIMEOUT` é `recuperavel: true` no protocolo de erros — mas retentar aqui é decisão de
    // quem chama, nunca desta função (regra do playbook: `tries=1` em ato que protocola).
    throw new FalhaRpa(CODIGO.TIMEOUT, 'portal não respondeu ao envio; ESTADO DO PEDIDO É DESCONHECIDO, não retente sem conferir', { recuperavel: false });
  }

  const destino = respostaEnvio.headers.get('location') ?? '';
  if ([401, 419].includes(respostaEnvio.status)
    || (respostaEnvio.status >= 300 && respostaEnvio.status < 400 && /identificarSolicitante|sso\.|\/login(?:[/?]|$)/i.test(destino))) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'sessão caiu durante o envio; ESTADO DO PEDIDO É DESCONHECIDO, confira manualmente antes de repetir');
  }

  return {
    estado: ESTADO.SUCESSO, tribunal,
    // 🔴 NUNCA `http` — RpaClient::chamar() sobrescreve INCONDICIONALMENTE `json['http']` com o
    // status da chamada Laravel→RPA (contrato usado por RfbCertidoesProvider/RpaCndtProvider/
    // PortalSancaoLocalizador, que leem `http` como INT). Chamar este campo `http` apagava o
    // status/location REAIS do TJSP com "200" (o HTTP entre Laravel e o container, sempre 200 se
    // o container respondeu) — bug achado 2026-09-22 no envio real #5, só depois de 5 protocolos
    // reais analisados só pelo `amostraResposta`.
    respostaOrigem: { status: respostaEnvio.status, location: destino || null },
    // 🔴 4000 chars ERA POUCO: o 500 real do TJSP (envio #5, 2026-09-22) tem um `<style>` de
    // ~2500+ chars ANTES do corpo com a mensagem de erro — a amostra antiga mostrava só CSS,
    // nunca a causa. 40000 cobre até um `<style>` bem maior e ainda sobra corpo de sobra pra
    // qualquer form/erro real que a origem mande.
    amostraResposta: htmlEnvio.slice(0, 40000),
  };
});

export const manterSessao = ({ tribunal = 'tjsp' } = {}, fetchImpl = fetch) => exclusivo(tribunal, async () => {
  const jar = await carregarSessao(tribunal, FAMILIA);
  const sessao = estadoSessao(jar);
  if (!sessao.existe) return { estado: ESTADO.SUCESSO, tribunal, semSessao: true, sessao };
  if (!sessao.viva) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'janela da sessão venceu; refaça o login humano via VNC');
  }
  return conferirERenovar(tribunal, jar.cookies, fetchImpl);
});
