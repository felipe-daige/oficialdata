/**
 * Login gov.br por A1 em HTTP puro — sem navegador, logo sem widget de hCaptcha na frente.
 *
 * 🔴 Por que existe: as três tentativas de 05/11 morreram no hCaptcha porque o login acontecia
 * DENTRO do Chrome — a página carrega o widget e o `#login-certificate` só submete depois dele.
 * O POST do certificado capturado na origem não leva campo de captcha nenhum (`operation=
 * login-certificate`, `_csrf`, `accountId` vazio — ver `conferirPedidoCertificadoGovbrSp`), e a
 * revenda autentica esse mesmo gov.br por `pkcs12_cert`/`pkcs12_pass` a cada chamada. Percorrer a
 * cadeia OAuth aqui, com pote de cookies próprio, é o experimento que distingue "o órgão exige
 * captcha" de "o nosso navegador convoca o captcha".
 *
 * 🔴 O que esta peça NUNCA faz: digitar CPF, senha ou segundo fator; fabricar OAuth; repetir o
 * POST do certificado; seguir salto para host fora da lista; emitir certidão. Autenticação e
 * emissão são operações separadas, e esta só entrega a primeira.
 *
 * ⏱️ Cada salto grava `marcos[]` com host, status e milissegundos. É a medição de eficiência:
 * autenticar POR PEDIDO só substitui a sessão viva se o custo do login couber no tempo de uma
 * consulta — e esse custo é o que ninguém mediu ainda.
 */

/** Hosts da cadeia medida em 31/10–05/11. Salto para fora disso é recusa, nunca "redirect normal". */
export const HOSTS_CADEIA_SP = Object.freeze([
  'www4.fazenda.sp.gov.br',
  'www.identityprd.fazenda.sp.gov.br',
  'idp.sp.gov.br',
  'sso.acesso.gov.br',
  'certificado.sso.acesso.gov.br',
]);

export const ENTRADA_SIDEB_SP = 'https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND';

/**
 * Salto permitido na cadeia. Exige https, host da lista e endereço sem credencial embutida —
 * `https://user:senha@host` passaria por uma checagem só de hostname e mandaria segredo adiante.
 */
export function conferirSaltoSp(endereco, hosts = HOSTS_CADEIA_SP) {
  let u;
  try { u = new URL(endereco); } catch { throw Error('SALTO_SP_ENDERECO_INVALIDO'); }
  if (u.protocol !== 'https:' || u.username || u.password) throw Error('SALTO_SP_ENDERECO_RECUSADO');
  if (!hosts.includes(u.hostname)) throw Error('SALTO_SP_HOST_FORA_DA_CADEIA');
  return u;
}

/**
 * Pote de cookies da cadeia, por host. Deliberadamente mínimo: a cadeia é uma sequência curta de
 * saltos entre cinco hosts conhecidos, então `Domain`/`Path` completos de RFC seriam superfície
 * sem uso. Valor de cookie nunca sai daqui — `resumo()` conta nomes, e é ele que vai ao registro.
 */
/**
 * Teto por cookie da RFC 6265 §6.1 — o mínimo que um cliente precisa guardar, e o que os
 * navegadores tratam como MÁXIMO: acima disso o cookie é descartado inteiro, não truncado. Medido
 * em `nome=valor`, como o Chrome faz; 4096 B passa, 4097 B não.
 *
 * 🔴 Medido em 06/11,16h12 e é a causa do 431: o Keycloak do `idp.sp.gov.br` emite `KC_RESTART`
 * com 5.930 B. O Chrome não guarda esse cookie, então nunca o manda, e o pedido seguinte dele fica
 * em ~3,5 KB. O nosso pote não tinha teto: guardava, mandava, e o pedido ia a ~9,6 KB contra um
 * limite de bloco de cabeçalho de **8 KB** na borda do `idp.sp.gov.br` (medido por sonda de leitura
 * em endpoint público: 7 KB passa com 406, 8 KB devolve 431, com ou sem `user-agent`, em HTTP/1.1 e
 * em HTTP/2 — não é protocolo, não é `Path`, não é reputação).
 */
export const TETO_COOKIE_SP = 4096;

export function criarPoteCookies() {
  // 🔴 Dois mapas de propósito. Cookie SEM `Domain` é host-only (RFC 6265) e vale só para o host
  // exato que o emitiu; tratar o sufixo registrável como domínio padrão mandaria o `FedAuth` do
  // SIDEB (`www4.fazenda.sp.gov.br`) para o `idp.sp.gov.br`, que é outra camada de autenticação.
  // Foi o bug que o teste pegou: vazamento de sessão entre camadas, não detalhe de RFC.
  const porExato = new Map(), porDominio = new Map();
  const guardar = (host, linhas) => {
    for (const linha of [].concat(linhas ?? [])) {
      const [par, ...atributos] = String(linha).split(';');
      const corte = par.indexOf('=');
      if (corte <= 0) continue;
      const nome = par.slice(0, corte).trim(), valor = par.slice(corte + 1).trim();
      // Cookie acima do teto é descartado inteiro, e descartar o NOVO não mexe no que já estava
      // guardado: recusa não é remoção. Valor vazio continua sendo remoção legítima, logo entra.
      if (valor !== '' && Buffer.byteLength(nome + '=' + valor) > TETO_COOKIE_SP) continue;
      // 🔴 Atributo repetido: a RFC 6265 §5.3 percorre a lista em ordem e o ÚLTIMO sobrescreve. O
      // gov.br manda `domain=certificado.sso.acesso.gov.br; domain=sso.acesso.gov.br` no
      // `INGRESSCOOKIE`; ler o primeiro descartava o cookie como se fosse de terceiro, a afinidade
      // de pod do ingress se perdia e o login devolvia 500 (medido em 06/11,16h15).
      const ultimo = (padrao) => atributos.filter(a => padrao.test(a)).at(-1) ?? '';
      const declarado = ultimo(/^\s*domain=/i).split('=')[1]?.trim()
        .replace(/^\./, '').toLowerCase();
      // `Domain` que não é sufixo do próprio host é cookie para terceiro: descarta sem usar.
      if (declarado && host.toLowerCase() !== declarado && !host.toLowerCase().endsWith('.' + declarado)) continue;
      const mapa = declarado ? porDominio : porExato, chave = declarado || host.toLowerCase();
      const atual = mapa.get(chave) ?? new Map();
      // Expiração no passado é remoção, e é assim que a origem desloga de verdade.
      const expira = ultimo(/^\s*expires=/i).split('=').slice(1).join('=').trim();
      if (valor === '' || (expira && Date.parse(expira) < Date.now())) atual.delete(nome);
      else atual.set(nome, valor);
      mapa.set(chave, atual);
    }
  };

  return {
    guardar,
    /** Cabeçalho `Cookie` para o host, ou `null` quando não há nada — nunca manda `Cookie:` vazio. */
    cabecalho(host) {
      const alvo = String(host).toLowerCase(), juntos = [];
      for (const [nome, valor] of porExato.get(alvo) ?? new Map()) juntos.push(nome + '=' + valor);
      for (const [dominio, mapa] of porDominio) {
        if (alvo === dominio || alvo.endsWith('.' + dominio)) {
          for (const [nome, valor] of mapa) juntos.push(nome + '=' + valor);
        }
      }

      return juntos.length ? juntos.join('; ') : null;
    },
    resumo() {
      return [
        ...[...porExato.entries()].map(([host, mapa]) => ({ host, nomes: [...mapa.keys()].sort() })),
        ...[...porDominio.entries()].map(([dominio, mapa]) => ({ dominio, nomes: [...mapa.keys()].sort() })),
      ];
    },
  };
}

/**
 * A entrada nativa do certificado na página de login do gov.br.
 *
 * 🔴 Não fabrica nada: `_csrf`, `client_id` e `authorization_id` saem do HTML que a própria origem
 * serviu. Se o formulário do certificado pedir token de captcha, isso é o **limite do órgão** e a
 * cadeia para aqui com classificação própria — é justamente o que o experimento quer distinguir.
 */
export function extrairEntradaCertificadoSp(html, enderecoDaPagina) {
  const texto = String(html ?? '');
  const csrf = texto.match(/name=["']_csrf["'][^>]*value=["']([^"']+)["']/i)?.[1]
    ?? texto.match(/value=["']([^"']+)["'][^>]*name=["']_csrf["']/i)?.[1];
  const temEntrada = /login-certificate/.test(texto);
  if (!temEntrada) throw Error('ENTRADA_CERTIFICADO_SP_AUSENTE');
  if (!csrf) throw Error('CSRF_CERTIFICADO_SP_AUSENTE');

  // Captcha exigido NO formulário do certificado (não o widget solto na página) é limite do órgão.
  const trecho = texto.slice(Math.max(0, texto.indexOf('login-certificate') - 2000),
    texto.indexOf('login-certificate') + 2000);
  if (/name=["'](h-captcha-response|g-recaptcha-response|captcha[^"']*)["']/i.test(trecho)) {
    throw Error('CAPTCHA_EXIGIDO_NA_ENTRADA_CERTIFICADO');
  }

  const pagina = new URL(enderecoDaPagina);
  const clientId = pagina.searchParams.get('client_id');
  const authorizationId = pagina.searchParams.get('authorization_id');
  if (!clientId || !authorizationId) throw Error('PARAMETROS_LOGIN_SP_AUSENTES');

  return {
    url: `https://certificado.sso.acesso.gov.br/login?client_id=${encodeURIComponent(clientId)}`
      + `&authorization_id=${encodeURIComponent(authorizationId)}`,
    corpo: new URLSearchParams({ operation: 'login-certificate', _csrf: csrf, accountId: '' }).toString(),
  };
}

/** Onde a cadeia parou, lido só do que a origem devolveu. `pronta()` de sessão não se presume. */
export function classificarDesfechoCadeiaSp({ host, caminho, html = '' } = {}) {
  if (host === 'www4.fazenda.sp.gov.br' && /#?formEmitir|tipoDocumento/.test(html)) return 'SESSAO_SIDEB_COM_FORMULARIO';
  if (host === 'www4.fazenda.sp.gov.br') return 'SIDEB_SEM_FORMULARIO_CONFERIVEL';
  if (host === 'sso.acesso.gov.br' && /\/login/.test(caminho ?? '')) return 'VOLTOU_AO_LOGIN_SEM_AUTENTICAR';

  return 'INDETERMINADO_SEM_REPETICAO';
}

/**
 * Percorre a cadeia uma vez. `buscar` e `postCertificado` são injetados: o teste os liga a um
 * servidor de loopback e a execução real liga ao cliente mTLS com o A1 — a máquina é a mesma, e é
 * isso que permite medir a mecânica sem tocar na origem.
 */
export async function percorrerCadeiaSp({
  buscar, postCertificado, registrar = async () => {}, hosts = HOSTS_CADEIA_SP,
  entrada = ENTRADA_SIDEB_SP, maxSaltos = 12, relogio = () => Date.now(),
} = {}) {
  if (typeof buscar !== 'function' || typeof postCertificado !== 'function') throw Error('TRANSPORTE_SP_AUSENTE');
  const pote = criarPoteCookies(), marcos = [];
  let endereco = entrada, postCertificadoFeito = 0, saltos = 0;
  const inicio = relogio();

  while (saltos++ < maxSaltos) {
    const u = conferirSaltoSp(endereco, hosts);
    const t0 = relogio();
    const cookie = pote.cabecalho(u.hostname);
    const r = await buscar({ url: u.href, metodo: 'GET', headers: cookie ? { cookie } : {} });
    pote.guardar(u.hostname, r.headers?.['set-cookie']);
    marcos.push({ etapa: 'GET', host: u.hostname, http: r.http, ms: relogio() - t0 });

    const local = r.headers?.location;
    if (r.http >= 300 && r.http < 400 && local) { endereco = new URL(local, u).href;continue; }

    const html = r.bytes ? Buffer.from(r.bytes).toString('utf8') : String(r.corpo ?? '');

    // Chegou ao login do gov.br: UMA entrada de certificado, por mTLS, e só.
    if (u.hostname === 'sso.acesso.gov.br' && /\/login$/.test(u.pathname)) {
      if (postCertificadoFeito >= 1) throw Error('CERTIFICADO_SP_SEM_REPETICAO');
      const pedido = extrairEntradaCertificadoSp(html, u.href);
      postCertificadoFeito++;
      const t1 = relogio();
      const cookieCert = pote.cabecalho('certificado.sso.acesso.gov.br');
      await registrar('CERTIFICADO_POST_RESERVADO', { url: pedido.url, max_post: 1, cookies_no_resumo: false });
      const resposta = await postCertificado({
        url: pedido.url, metodo: 'POST', corpo: pedido.corpo,
        headers: { 'content-type': 'application/x-www-form-urlencoded', referer: u.href,
          origin: 'https://' + u.hostname, ...(cookieCert ? { cookie: cookieCert } : {}) },
      });
      pote.guardar('certificado.sso.acesso.gov.br', resposta.headers?.['set-cookie']);
      marcos.push({ etapa: 'POST_CERTIFICADO_MTLS', host: 'certificado.sso.acesso.gov.br', http: resposta.http, ms: relogio() - t1 });
      const destino = resposta.headers?.location;
      if (!destino) {
        return { desfecho: 'CERTIFICADO_SEM_REDIRECIONAMENTO', http: resposta.http, marcos,
          total_ms: relogio() - inicio, saltos, post_certificado: postCertificadoFeito, cookies: pote.resumo() };
      }
      endereco = new URL(destino, pedido.url).href;continue;
    }

    return {
      desfecho: classificarDesfechoCadeiaSp({ host: u.hostname, caminho: u.pathname, html }),
      http: r.http, marcos, total_ms: relogio() - inicio, saltos,
      post_certificado: postCertificadoFeito, cookies: pote.resumo(),
    };
  }

  throw Error('CADEIA_SP_SALTOS_EXCEDIDOS');
}
