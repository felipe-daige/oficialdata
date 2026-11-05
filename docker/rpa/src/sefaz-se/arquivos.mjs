/** SE: reserva imutável e envelopes cifrados por intenção. Segredos nunca em JSON público. */
import { mkdir, open, readFile, readdir } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { createHash, createCipheriv, createDecipheriv, randomBytes } from 'node:crypto';
import { conferirIntencaoSe } from './contrato.mjs';
export const shaSe = b => createHash('sha256').update(b).digest('hex');
export async function gravarSe(dir, nome, bytes) {
  if (!/^[a-zA-Z0-9_.-]+$/.test(nome)) throw Error('NOME_SE_INVALIDO');
  const f = await open(join(dir, nome), 'wx', 0o600);
  try { await f.writeFile(bytes);await f.sync(); } finally { await f.close(); }
  const d = await open(dir, 'r');try { await d.sync(); } finally { await d.close(); }
}
export async function existeSe(dir, nome) {
  try { await readFile(join(dir, nome));return true; } catch (e) { if (e.code === 'ENOENT') return false;throw e; }
}
export async function abrirSe(base, corpo, novo = false) {
  const p = conferirIntencaoSe(corpo);if (!isAbsolute(base)) throw Error('BASE_SE_INVALIDA');
  const dir = join(base, shaSe('SE:' + p.pedido_id));
  if (novo) {
    await mkdir(base, { recursive: true, mode: 0o700 });await mkdir(dir, { mode: 0o700 });
    const pai = await open(base, 'r');try { await pai.sync(); } finally { await pai.close(); }
    await gravarSe(dir, 'reserva.json', JSON.stringify({ ...p, uf: 'SE', formato: 1, reservado_em: new Date().toISOString() }));
  }
  const r = JSON.parse(await readFile(join(dir, 'reserva.json'), 'utf8'));
  if (['documento', 'responsavel_id', 'pedido_id'].some(k => r[k] !== p[k])) throw Error('DONO_SE_DIVERGENTE');
  return { p, dir };
}
function chave(dir, token) {
  if (typeof token !== 'string' || token.length < 16) throw Error('CHAVE_SE_AUSENTE');
  return createHash('sha256').update('sefaz-se-intencao-v1:' + dir + ':' + token).digest();
}
export function registrarSe(dir, token) {
  const k = chave(dir, token);
  return async (tipo, dados) => {
    if (!/^[A-Z_]+$/.test(tipo)) throw Error('TIPO_SE_INVALIDO');
    if (Buffer.isBuffer(dados.bytes)) dados = { ...dados, bytes: undefined, bytes_base64: dados.bytes.toString('base64') };
    const iv = randomBytes(12), c = createCipheriv('aes-256-gcm', k, iv);
    const bytes = Buffer.concat([c.update(JSON.stringify(dados)), c.final()]);
    await gravarSe(dir, `${Date.now()}-${randomBytes(6).toString('hex')}-${tipo}.enc`, JSON.stringify({ versao: 1,
      iv: iv.toString('base64'), tag: c.getAuthTag().toString('base64'), bytes: bytes.toString('base64') }));
  };
}
export async function lerCapturaSe(dir, token, tipo) {
  const nomes = (await readdir(dir)).filter(n => n.endsWith('-' + tipo + '.enc'));
  if (nomes.length !== 1) throw Error('CAPTURA_SE_AUSENTE_OU_AMBIGUA');
  const j = JSON.parse(await readFile(join(dir, nomes[0]), 'utf8'));
  const d = createDecipheriv('aes-256-gcm', chave(dir, token), Buffer.from(j.iv, 'base64'));
  d.setAuthTag(Buffer.from(j.tag, 'base64'));
  return JSON.parse(Buffer.concat([d.update(Buffer.from(j.bytes, 'base64')), d.final()]).toString());
}
