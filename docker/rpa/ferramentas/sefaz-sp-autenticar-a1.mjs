/**
 * UMA autenticação gov.br por A1 em HTTP puro, sem navegador, e a medição de tempo de cada camada.
 *
 * 🔴 Distingue duas coisas que as tentativas no Chrome não separavam: "o órgão exige captcha no
 * login por certificado" (limite real, classificado como `CAPTCHA_EXIGIDO_NA_ENTRADA_CERTIFICADO`)
 * e "o nosso navegador convoca o widget" (defeito nosso). Zero emissão, zero solver, zero gasto
 * externo. Nunca digita CPF, senha ou segundo fator, e nunca repete o POST do certificado.
 *
 *   RPA_SP_PROXY=isp node ferramentas/sefaz-sp-autenticar-a1.mjs /estado/sefaz-sp/a1-<data> --executar-uma-vez
 *
 * Exige dia útil entre 06h e 21h BRT: é a janela de atendimento do SIDEB, e fora dela a cadeia
 * mede indisponibilidade do portal, não autenticação.
 *
 * 🔴 **O egresso é declarado, nunca presumido** (`RPA_SP_PROXY`: `direto` · `isp` · `residencial` ·
 * `mobile`). Alcance é do par origem × IP de saída, então "o gov.br recusou" sem dizer de qual IP
 * não é medição. Pedido o ISP, a cadeia inteira — GETs, sonda de ALPN e o POST do certificado com
 * mTLS — sai por túnel `CONNECT`, e um controle neutro confere o IP ANTES de a cadeia começar:
 * divergência ABORTA sem tocar na origem. Medido em 06/11,21h que este ISP alcança
 * `certificado.sso.acesso.gov.br`, `idp.sp.gov.br` e o SIDEB.
 */
import { mkdir, open } from 'node:fs/promises';
import { request, Agent } from 'node:https';
import http2 from 'node:http2';
import { createHash, createCipheriv, randomBytes } from 'node:crypto';
import { comExclusaoSp } from '../src/sefaz-sp/exclusao.mjs';
import { janelaExperimentoSp } from '../src/sefaz-sp/experimento.mjs';
import { lerCertificadoPublicoSe, conferirTitularSe } from '../src/sefaz-se/certificado.mjs';
import { conferirPedidoCertificadoGovbrSp } from '../src/sefaz-sp/certificado-govbr.mjs';
import { percorrerCadeiaSp } from '../src/sefaz-sp/autenticacao-a1.mjs';
import { enviarPorH2, criarEnvioSp, alpnDoHost, cabecalhosNavegadorSp,
  descomprimirSp } from '../src/sefaz-sp/transporte-h2.mjs';
import { lerParTlsSp, resumoParTlsSp } from '../src/sefaz-sp/credencial-a1.mjs';
import { lerProxySp, resumoEgressoSp, conferirEgressoSp, conectarTlsPorTunel,
  agenteTunelSp } from '../src/sefaz-sp/tunel-proxy.mjs';

/** Identidade do navegador instalado aqui; sem isto o login do gov.br devolveu 500 (06/11,16h16). */
const IDENTIDADE = cabecalhosNavegadorSp(process.env.RPA_CHROME_VERSAO || '153.0.8010.36');

const base = process.argv[2];
if (!base || !process.argv.includes('--executar-uma-vez')) throw Error('AUTENTICACAO_A1_SP_EXIGE_EXECUCAO_EXPLICITA');
if (!janelaExperimentoSp()) throw Error('FORA_JANELA_SP');
const { RPA_A1_PFX: pfx, RPA_A1_SENHA: senha, RPA_TOKEN: token } = process.env;
if (!pfx || !senha || !token) throw Error('A1_SP_NAO_PROVISIONADO');

// 🔴 Antes de qualquer byte para a origem: QUAL saída. Endereço faltando levanta erro aqui, e não
// vira "saiu direto" silencioso — artefato que mente sobre o egresso é pior que artefato nenhum.
const proxy = lerProxySp();

/** Conector de h2 e de ALPN pelo túnel; sem proxy, os padrões do transporte valem como sempre. */
const conectarH2 = proxy
  ? async (origem, opcoesTls) => {
    const soquete = await conectarTlsPorTunel({ proxy, url: origem, opcoesTls, alpn: ['h2', 'http/1.1'] });

    return http2.connect(origem, { ...opcoesTls, createConnection: () => soquete });
  }
  : undefined;
const conectarAlpn = proxy
  ? o => conectarTlsPorTunel({ proxy, url: `https://${o.host}:${o.port}`, alpn: o.ALPNProtocols })
  : undefined;
/** Um agente por processo para os GETs: `keepAlive: false` já garante um túnel por pedido. */
const agenteH1 = proxy ? agenteTunelSp({ proxy }) : null;

const certificado = await lerCertificadoPublicoSe(pfx, senha, { legado: true });
if (!conferirTitularSe(certificado.subject, certificado.validFrom, certificado.validTo)) throw Error('TITULAR_A1_SP_RECUSADO');

await mkdir(base, { recursive: true, mode: 0o700 });
const k = createHash('sha256').update('sefaz-sp-autenticacao-a1-v1:' + base + ':' + token).digest();
let seq = 0;
const registrar = async (tipo, dados) => {
  const iv = randomBytes(12), c = createCipheriv('aes-256-gcm', k, iv);
  const b = Buffer.concat([c.update(JSON.stringify(dados)), c.final()]);
  const f = await open(`${base}/a1-${++seq}-${tipo}.enc`, 'wx', 0o600);
  try { await f.writeFile(JSON.stringify({ iv: iv.toString('base64'), tag: c.getAuthTag().toString('base64'), bytes: b.toString('base64') }));await f.sync(); }
  finally { await f.close(); }
};

/** GET sem seguir redirect: quem decide o salto é a máquina da cadeia, com lista de hosts. */
const enviar = (u, { metodo = 'GET', headers = {}, corpo = null, agent = null }) => new Promise((resolve, reject) => {
  const q = request(u, { method: metodo, timeout: 20000, ...(agent ? { agent } : {}),
    headers: { ...IDENTIDADE, ...headers } }, res => {
    const bs = [];let n = 0;
    res.on('data', b => { n += b.length;if (n > 2 * 1024 * 1024) res.destroy(Error('RETORNO_A1_SP_EXCESSIVO'));else bs.push(b); });
    res.on('error', reject);
    res.on('end', () => {
      try { resolve({ http: res.statusCode, headers: res.headers,
        bytes: descomprimirSp(Buffer.concat(bs), res.headers['content-encoding']) }); }
      catch (e) { reject(e); }
    });
  });
  q.on('error', reject);q.on('timeout', () => q.destroy(Error('TEMPO_A1_SP')));
  if (corpo) q.end(corpo);else q.end();
});

/**
 * 🔴 HTTP/2 primeiro, HTTP/1.1 só como queda sondada uma vez por host. Foi o 431 de 06/11,06h02:
 * `KC_RESTART` de 5.888 B levava o `Cookie` a 6.036 B e a URL do Keycloak a 3.422 B — ~9,5 KB de
 * bloco de cabeçalho, acima do que a borda aceita em HTTP/1.1. O navegador passa porque fala h2.
 */
const protocolos = [];
const envio = criarEnvioSp({
  enviarH2: p => enviarPorH2({ url: p.url, metodo: p.metodo, headers: p.headers, corpo: p.corpo,
    opcoesTls: p.opcoesTls ?? {}, ...(conectarH2 ? { conectar: conectarH2 } : {}) }),
  // 🔴 `p.agent ?? agenteH1`: sem este fallback os GETs sairiam DIRETO enquanto o POST do
  // certificado sairia pelo túnel — meia cadeia por cada IP, e nenhuma conclusão possível.
  enviarH1: p => enviar(p.url, { metodo: p.metodo, headers: p.headers, corpo: p.corpo, agent: p.agent ?? agenteH1 }),
  registrarProtocolo: (host, protocolo) => protocolos.push({ host, protocolo, decidido_por: 'sonda-get' }),
});

const buscar = async ({ url, headers }) => {
  const r = await envio({ url, metodo: 'GET', headers: { ...IDENTIDADE, ...headers } });
  await registrar('GET', { url, http: r.http, headers: r.headers, bytes_base64: r.bytes.toString('base64') });

  return r;
};

let postsCertificado = 0;
const postCertificado = async pedido => {
  // A mesma guarda de forma que a captura no navegador usava: operação, CSRF e nada além disso.
  const u = conferirPedidoCertificadoGovbrSp({ url: pedido.url, metodo: 'POST', corpo: pedido.corpo });
  if (postsCertificado++ >= 1) throw Error('CERTIFICADO_SP_SEM_REPETICAO');
  // 🔴 `{ key, cert }` e não `{ pfx }`: o OpenSSL 3 do Node recusa a cifra antiga do nosso A1 como
  // PKCS12 (`Unsupported PKCS12 PFX data`, medido em 06/11,16h25 com o POST já montado). O par sai
  // do MESMO arquivo pelo `openssl pkcs12 -legacy`, em memória, sem converter nem regravar nada.
  const par = await lerParTlsSp(pfx, senha);
  await registrar('CERTIFICADO_PAR_TLS', resumoParTlsSp(par));
  const tls = { key: par.chave, cert: par.certificado, rejectUnauthorized: true };
  // `sec-fetch-*` do POST é o de um formulário submetido na própria origem, não de navegação solta.
  const headers = { ...IDENTIDADE, 'sec-fetch-site': 'same-site', 'sec-fetch-mode': 'navigate',
    ...pedido.headers, 'content-length': Buffer.byteLength(pedido.corpo) };

  // 🔴 O protocolo do POST é decidido por ALPN ANTES do ato, num aperto de mão TLS sem pedido
  // nenhum: `criarEnvioSp` se recusa a repetir POST em outro transporte, porque o erro pode chegar
  // DEPOIS de a origem receber o certificado, e reenviar seria autenticar duas vezes.
  const protocolo = await alpnDoHost(u.origin, conectarAlpn ? { conectar: conectarAlpn } : {});
  protocolos.push({ host: u.hostname, protocolo, decidido_por: 'alpn' });
  await registrar('CERTIFICADO_PROTOCOLO', { host: u.hostname, protocolo });

  if (protocolo === 'h2') {
    const r = await enviarPorH2({ url: u.href, metodo: 'POST', corpo: pedido.corpo, headers,
      opcoesTls: tls });
    await registrar('POST_CERTIFICADO', { url: u.href, http: r.http, headers: r.headers, bytes_base64: r.bytes.toString('base64') });

    return r;
  }

  // O A1 vai no TLS de dentro do túnel: `CONNECT` só repassa bytes, então o proxy nunca vê a chave.
  const agent = proxy ? agenteTunelSp({ proxy, opcoesTls: tls }) : new Agent({ ...tls, keepAlive: false });
  try {
    const r = await enviar(u, { metodo: 'POST', corpo: pedido.corpo, agent, headers });
    await registrar('POST_CERTIFICADO', { url: u.href, http: r.http, headers: r.headers, bytes_base64: r.bytes.toString('base64') });

    return r;
  } finally { agent.destroy(); }
};

const egresso = await conferirEgressoSp({ proxy });
await registrar('EGRESSO', egresso);

const resultado = await comExclusaoSp(async () => {
  await registrar('RESERVA', { iniciado_em: new Date().toISOString(), max_post_certificado: 1, max_emissoes: 0,
    egresso: resumoEgressoSp(proxy),
    hipotese: 'Login gov.br por A1 em HTTP puro não carrega o widget de hCaptcha; medir custo de autenticar por pedido' });

  // 🔴 Controle neutro ANTES da cadeia, pelo MESMO túnel. Túnel que cai e deixa o cliente sair
  // direto não dá erro — dá uma medição atribuída ao IP errado, e o único jeito de pegar isso é
  // conferir o IP de saída. Divergência ABORTA: zero pedido à origem, zero POST de certificado.
  if (proxy && !egresso.confere) {
    return { desfecho: 'ABORTADO_EGRESSO_NAO_CONFERE', egresso, post_certificado: 0 };
  }

  try {
    return await percorrerCadeiaSp({ buscar, postCertificado, registrar });
  } catch (e) {
    return { desfecho: 'FALHA_SEM_REPETICAO', codigo: e.message, post_certificado: postsCertificado };
  }
});

// Nada de valor de cookie, token ou CSRF no resumo público: eles só existem nos artefatos cifrados.
agenteH1?.destroy();

console.log(JSON.stringify({ ...resultado, protocolos, egresso: { ...resumoEgressoSp(proxy), ...egresso },
  emissao: false, solver: 0, gasto_externo_reais: 0, medido_em: new Date().toISOString() }, null, 2));
