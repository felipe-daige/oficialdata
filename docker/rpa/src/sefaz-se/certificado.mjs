/** Uma autenticação mTLS SE no destino publicado pelo broker; nunca segue redirects. */
import { get, Agent } from 'node:https';
import { readFile } from 'node:fs/promises';
import { spawn } from 'node:child_process';
import { X509Certificate } from 'node:crypto';
import { rootCertificates, createSecureContext } from 'node:tls';
export const DOCUMENTO_SE = '63112970000107';
export function conferirDestinoCertificadoSe(endereco) {
  const u = new URL(endereco);
  if (u.origin !== 'https://portal-cert.apps.sefaz.se.gov.br' || u.username || u.password || u.hash
    || u.pathname !== '/auth/realms/fazendario/protocol/openid-connect/auth'
    || u.searchParams.get('response_type') !== 'code'
    || u.searchParams.get('redirect_uri') !== 'https://portal.apps.sefaz.se.gov.br/auth/realms/fazendario/broker/login-certificado/endpoint') throw Error('DESTINO_CERTIFICADO_SE_RECUSADO');
  for (const campo of ['scope', 'state', 'response_type', 'client_id', 'redirect_uri', 'nonce'])
    if (u.searchParams.getAll(campo).length !== 1 || !u.searchParams.get(campo)) throw Error('PARAMETRO_CERTIFICADO_SE_RECUSADO');
  return u;
}
export function conferirTitularSe(subject, inicio, fim, agora = Date.now()) {
  const cn = subject.match(/^CN=(.+)$/m)?.[1];
  return !!cn && cn.replace(/\D/g, '') === DOCUMENTO_SE
    && Number.isFinite(Date.parse(inicio)) && Number.isFinite(Date.parse(fim))
    && Date.parse(inicio) <= agora && Date.parse(fim) > agora;
}
export async function lerCertificadoPublicoSe(pfx, senha, { legado = false } = {}) {
  if (typeof senha !== 'string' || /[\r\n\0]/.test(senha)) throw Error('SENHA_CERTIFICADO_SE_INVALIDA');
  const pem = await new Promise((resolve, reject) => {
    const c = spawn('openssl', ['pkcs12', ...(legado ? ['-legacy'] : []), '-in', pfx, '-clcerts', '-nokeys', '-passin', 'fd:3'], { stdio: ['ignore', 'pipe', 'pipe', 'pipe'] });
    const partes = [];let n = 0;const timer = setTimeout(() => { c.kill();reject(Error('CERTIFICADO_SE_TEMPO')); }, 10000);
    c.stdout.on('data', b => { n += b.length;if (n > 256 * 1024) c.kill();else partes.push(b); });
    c.stderr.resume();c.stdio[3].on('error', () => {});c.stdio[3].end(senha + '\n');
    c.on('error', () => { clearTimeout(timer);reject(Error('CERTIFICADO_SE_LEITURA')); });
    c.on('close', code => { clearTimeout(timer);code === 0 && n <= 256 * 1024 ? resolve(Buffer.concat(partes)) : reject(Error('CERTIFICADO_SE_LEITURA')); });
  });
  return new X509Certificate(pem);
}
/** Valida o suporte local ao PFX antes de consumir destino SSO; não faz rede. */
export async function conferirTlsCertificadoSe(pfx, senha, intermediaria) {
  try {
    createSecureContext({ pfx: await readFile(pfx), passphrase: senha,
      ...(intermediaria ? { ca: [...rootCertificates, intermediaria] } : {}) });
  } catch { throw Error('A1_SE_TLS_LOCAL_INDISPONIVEL'); }
}
export function criarClienteCertificadoSe({ certificado, pfx, senha, registrar, transporte, intermediaria } = {}) {
  if (!certificado || !conferirTitularSe(certificado.subject, certificado.validFrom, certificado.validTo)
    || typeof registrar !== 'function') throw Error('TITULAR_CERTIFICADO_SE_RECUSADO');
  let usado = false;
  return async endereco => {
    const u = conferirDestinoCertificadoSe(endereco);
    if (usado) throw Error('CERTIFICADO_SE_SEM_REPETICAO');usado = true;
    await registrar('CERTIFICADO_GET_RESERVADO', { url: u.href, documento: DOCUMENTO_SE, max_get: 1 });
    let r;
    if (transporte) r = await transporte(u);
    else {
      // Completa a cadeia pública que a origem omitiu; mantém raízes padrão,
      // validação do hostname e rejectUnauthorized. Não altera NSS ou TLS global.
      const agent = new Agent({ pfx: await readFile(pfx), passphrase: senha, rejectUnauthorized: true, keepAlive: false,
        ...(intermediaria ? { ca: [...rootCertificates, intermediaria] } : {}) });
      try {
        r = await new Promise((resolve, reject) => {
          const q = get(u, { agent, timeout: 20000 }, res => {
            let n = 0;const bs = [];res.on('data', b => { n += b.length;if (n > 1024 * 1024) res.destroy(Error('CERTIFICADO_SE_RETORNO_EXCESSIVO'));else bs.push(b); });
            res.on('error', reject);res.on('end', () => resolve({ http: res.statusCode, headers: res.headers, bytes: Buffer.concat(bs) }));
          });q.on('error', reject);q.on('timeout', () => q.destroy(Error('CERTIFICADO_SE_TEMPO')));
        });
      } finally { agent.destroy(); }
    }
    await registrar('CERTIFICADO_RETORNO', { ...r, bytes: undefined, bytes_base64: r.bytes.toString('base64') });return r;
  };
}
