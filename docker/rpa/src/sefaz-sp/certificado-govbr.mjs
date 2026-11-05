/** Cliente mTLS para o POST nativo do gov.br. Não preenche CPF/senha nem remove 2FA/captcha. */
import { request, Agent } from 'node:https';
import { readFile } from 'node:fs/promises';
import { conferirTitularSe } from '../sefaz-se/certificado.mjs';
export function conferirPedidoCertificadoGovbrSp({ url, metodo, corpo }) {
  const u = new URL(url), p = new URLSearchParams(corpo);
  if (u.origin !== 'https://certificado.sso.acesso.gov.br' || u.pathname !== '/login' || u.username || u.password || u.hash
    || metodo !== 'POST' || typeof corpo !== 'string' || Buffer.byteLength(corpo) > 32768
    || u.searchParams.getAll('client_id').length !== 1 || !u.searchParams.get('client_id')
    || u.searchParams.getAll('authorization_id').length !== 1 || !u.searchParams.get('authorization_id')
    || [...u.searchParams.keys()].some(k => !['client_id', 'authorization_id'].includes(k))
    || p.getAll('operation').length !== 1 || p.get('operation') !== 'login-certificate'
    || p.getAll('_csrf').length !== 1 || !p.get('_csrf') || (p.get('accountId') ?? '') !== '') throw Error('PEDIDO_CERTIFICADO_GOVBR_RECUSADO');
  return u;
}
export function criarClienteCertificadoGovbrSp({ certificado, pfx, senha, registrar, transporte }) {
  if (!certificado || !conferirTitularSe(certificado.subject, certificado.validFrom, certificado.validTo)
    || typeof registrar !== 'function') throw Error('TITULAR_CERTIFICADO_SP_RECUSADO');
  let usado = false;
  return async pedido => {
    const u = conferirPedidoCertificadoGovbrSp(pedido);
    if (usado) throw Error('CERTIFICADO_SP_SEM_REPETICAO');usado = true;
    // Corpo é o capturado no navegador, sem fabricar captcha, alterar operação ou OAuth.
    await registrar('CERTIFICADO_POST_RESERVADO', { ...pedido, max_post: 1, cookies_ou_tokens_no_resumo: false });
    let r;
    if (transporte) r = await transporte(pedido);
    else {
      const headers = Object.fromEntries(Object.entries(pedido.headers ?? {}).filter(([k]) =>
        ['cookie', 'referer', 'origin', 'user-agent', 'accept', 'content-type'].includes(k.toLowerCase())));
      headers['content-type'] = 'application/x-www-form-urlencoded';headers['content-length'] = Buffer.byteLength(pedido.corpo);
      const agent = new Agent({ pfx: await readFile(pfx), passphrase: senha, rejectUnauthorized: true, keepAlive: false });
      try { r = await new Promise((resolve, reject) => {
        const q = request(u, { method: 'POST', agent, headers, timeout: 20000 }, res => {
          const bs = [];let n = 0;
          res.on('data', b => { n += b.length;if (n > 2 * 1024 * 1024) res.destroy(Error('CERTIFICADO_SP_RETORNO_EXCESSIVO'));else bs.push(b); });
          res.on('error', reject);res.on('end', () => resolve({ http: res.statusCode, headers: res.headers, bytes: Buffer.concat(bs) }));
        });q.on('error', reject);q.on('timeout', () => q.destroy(Error('CERTIFICADO_SP_TEMPO')));q.end(pedido.corpo);
      }); } finally { agent.destroy(); }
    }
    await registrar('CERTIFICADO_RETORNO', { ...r, bytes: undefined, bytes_base64: r.bytes.toString('base64') });
    // Redirect será navegação normal do Chrome; cliente nunca segue nem reapresenta credencial.
    return r;
  };
}
