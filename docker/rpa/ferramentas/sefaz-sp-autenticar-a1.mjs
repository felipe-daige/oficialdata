/**
 * UMA autenticação gov.br por A1 em HTTP puro, sem navegador, e a medição de tempo de cada camada.
 *
 * 🔴 Distingue duas coisas que as tentativas no Chrome não separavam: "o órgão exige captcha no
 * login por certificado" (limite real, classificado como `CAPTCHA_EXIGIDO_NA_ENTRADA_CERTIFICADO`)
 * e "o nosso navegador convoca o widget" (defeito nosso). Zero emissão, zero solver, zero gasto
 * externo. Nunca digita CPF, senha ou segundo fator, e nunca repete o POST do certificado.
 *
 *   node ferramentas/sefaz-sp-autenticar-a1.mjs /estado/sefaz-sp/a1-<data> --executar-uma-vez
 *
 * Exige dia útil entre 06h e 21h BRT: é a janela de atendimento do SIDEB, e fora dela a cadeia
 * mede indisponibilidade do portal, não autenticação.
 */
import { readFile, mkdir, open } from 'node:fs/promises';
import { request, Agent } from 'node:https';
import { createHash, createCipheriv, randomBytes } from 'node:crypto';
import { comExclusaoSp } from '../src/sefaz-sp/exclusao.mjs';
import { janelaExperimentoSp } from '../src/sefaz-sp/experimento.mjs';
import { lerCertificadoPublicoSe, conferirTitularSe } from '../src/sefaz-se/certificado.mjs';
import { conferirPedidoCertificadoGovbrSp } from '../src/sefaz-sp/certificado-govbr.mjs';
import { percorrerCadeiaSp } from '../src/sefaz-sp/autenticacao-a1.mjs';

const base = process.argv[2];
if (!base || !process.argv.includes('--executar-uma-vez')) throw Error('AUTENTICACAO_A1_SP_EXIGE_EXECUCAO_EXPLICITA');
if (!janelaExperimentoSp()) throw Error('FORA_JANELA_SP');
const { RPA_A1_PFX: pfx, RPA_A1_SENHA: senha, RPA_TOKEN: token } = process.env;
if (!pfx || !senha || !token) throw Error('A1_SP_NAO_PROVISIONADO');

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
    headers: { accept: 'text/html,application/xhtml+xml', 'accept-language': 'pt-BR,pt;q=0.9', ...headers } }, res => {
    const bs = [];let n = 0;
    res.on('data', b => { n += b.length;if (n > 2 * 1024 * 1024) res.destroy(Error('RETORNO_A1_SP_EXCESSIVO'));else bs.push(b); });
    res.on('error', reject);
    res.on('end', () => resolve({ http: res.statusCode, headers: res.headers, bytes: Buffer.concat(bs) }));
  });
  q.on('error', reject);q.on('timeout', () => q.destroy(Error('TEMPO_A1_SP')));
  if (corpo) q.end(corpo);else q.end();
});

const buscar = async ({ url, headers }) => {
  const r = await enviar(url, { headers });
  await registrar('GET', { url, http: r.http, headers: r.headers, bytes_base64: r.bytes.toString('base64') });

  return r;
};

let postsCertificado = 0;
const postCertificado = async pedido => {
  // A mesma guarda de forma que a captura no navegador usava: operação, CSRF e nada além disso.
  const u = conferirPedidoCertificadoGovbrSp({ url: pedido.url, metodo: 'POST', corpo: pedido.corpo });
  if (postsCertificado++ >= 1) throw Error('CERTIFICADO_SP_SEM_REPETICAO');
  const agent = new Agent({ pfx: await readFile(pfx), passphrase: senha, rejectUnauthorized: true, keepAlive: false });
  try {
    const r = await enviar(u, { metodo: 'POST', corpo: pedido.corpo, agent,
      headers: { ...pedido.headers, 'content-length': Buffer.byteLength(pedido.corpo) } });
    await registrar('POST_CERTIFICADO', { url: u.href, http: r.http, headers: r.headers, bytes_base64: r.bytes.toString('base64') });

    return r;
  } finally { agent.destroy(); }
};

const resultado = await comExclusaoSp(async () => {
  await registrar('RESERVA', { iniciado_em: new Date().toISOString(), max_post_certificado: 1, max_emissoes: 0,
    hipotese: 'Login gov.br por A1 em HTTP puro não carrega o widget de hCaptcha; medir custo de autenticar por pedido' });
  try {
    return await percorrerCadeiaSp({ buscar, postCertificado, registrar });
  } catch (e) {
    return { desfecho: 'FALHA_SEM_REPETICAO', codigo: e.message, post_certificado: postsCertificado };
  }
});

// Nada de valor de cookie, token ou CSRF no resumo público: eles só existem nos artefatos cifrados.
console.log(JSON.stringify({ ...resultado, emissao: false, solver: 0, gasto_externo_reais: 0,
  medido_em: new Date().toISOString() }, null, 2));
