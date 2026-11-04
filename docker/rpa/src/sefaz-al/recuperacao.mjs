/** Recupera exclusivamente bytes de uma resposta já capturada. Nunca usa rede ou solver. */
import { readFile, readdir } from 'node:fs/promises';
import { createHash, createDecipheriv } from 'node:crypto';
import { extrairPdfAl } from './medicao.mjs';
export async function recuperarPdfAlCapturado(dir, documento, token) {
  if (!/^\/estado\/sefaz-al\/ato[a-z0-9-]+$/.test(dir) || !['63112970000107', '44230464000160'].includes(documento)
    || typeof token !== 'string' || token.length < 16) throw Error('CONTEXTO_AL_INVALIDO');
  const reserva = JSON.parse(await readFile(dir + '/reserva.json', 'utf8'));
  const post = JSON.parse(await readFile(dir + '/emissao.json', 'utf8'));
  if (reserva.documento !== documento || post.documento !== documento || reserva.uf !== 'AL' || post.uf !== 'AL') throw Error('ALVO_AL_DIVERGENTE');
  const nomes = (await readdir(dir)).filter(n => /^\d+-EMISSAO_RETORNO\.enc$/.test(n));
  if (nomes.length !== 1) throw Error('RETORNO_AL_AUSENTE_OU_AMBIGUO');
  // Mesmo envelope cifrado já utilizado no coletor estadual, sem chave em arquivo/argv.
  const chave = createHash('sha256').update('sefaz-ce-contexto-v1:' + dir + ':' + token).digest();
  const j = JSON.parse(await readFile(dir + '/' + nomes[0], 'utf8'));
  const d = createDecipheriv('aes-256-gcm', chave, Buffer.from(j.iv, 'base64'));d.setAuthTag(Buffer.from(j.tag, 'base64'));
  const r = JSON.parse(Buffer.concat([d.update(Buffer.from(j.bytes, 'base64')), d.final()]).toString());
  if (r.http !== 200) throw Error('HTTP_AL_SEM_DOCUMENTO');
  const pdf = extrairPdfAl(Buffer.from(r.bytes_base64, 'base64'));
  if (!pdf) throw Error('PDF_AL_AUSENTE');
  return { pdf, sha256: createHash('sha256').update(pdf).digest('hex'), identidade_e_escopo: 'CONFERIR_PDF_ORIGINAL', recuperacao: 'BYTES_CAPTURADOS_SEM_REEMISSAO' };
}
