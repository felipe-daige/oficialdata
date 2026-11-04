import { mkdir, open, readFile } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { createHash, createCipheriv, randomBytes } from 'node:crypto';
import { planoAm } from './medicao.mjs';

export function conferirIntencaoAm(corpo) {
  const plano = planoAm(corpo?.documento, false);
  if (!/^[a-f0-9]{8}-[a-f0-9]{4}-[45][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(corpo?.pedido_id ?? '')
    || !/^[1-9]\d{0,15}$/.test(String(corpo?.responsavel_id ?? ''))
    || Object.keys(corpo).some(k => !['documento', 'pedido_id', 'responsavel_id'].includes(k))) throw Error('INTENCAO_AM_INVALIDA');
  return { ...plano, pedido_id: corpo.pedido_id.toLowerCase(), responsavel_id: String(corpo.responsavel_id) };
}
export async function gravarPrivadoAm(dir, nome, bytes) {
  const f = await open(join(dir, nome), 'wx', 0o600);
  try { await f.writeFile(bytes);await f.sync(); } finally { await f.close(); }
  const d = await open(dir, 'r');try { await d.sync(); } finally { await d.close(); }
}
export async function abrirIntencaoAm(base, plano, reservar = false) {
  if (!isAbsolute(base)) throw Error('DIRETORIO_AM_INVALIDO');
  const dir = join(base, createHash('sha256').update('AM:' + plano.pedido_id).digest('hex'));
  if (reservar) {
    await mkdir(base, { recursive: true, mode: 0o700 });
    // Diretório exclusivo reserva o pedido antes de abrir navegador ou ir à origem.
    await mkdir(dir, { mode: 0o700 });
    const pai = await open(base, 'r');try { await pai.sync(); } finally { await pai.close(); }
    await gravarPrivadoAm(dir, 'reserva.json', JSON.stringify({ ...plano, reservado_em: new Date().toISOString() }));
  }
  const anterior = JSON.parse(await readFile(join(dir, 'reserva.json'), 'utf8'));
  if (anterior.documento !== plano.documento || anterior.responsavel_id !== plano.responsavel_id
    || anterior.pedido_id !== plano.pedido_id) throw Error('INTENCAO_AM_CONFLITANTE');
  return dir;
}
export function registradorPrivadoAm(dir, token) {
  if (typeof token !== 'string' || token.length < 16) throw Error('CHAVE_AM_AUSENTE');
  const chave = createHash('sha256').update('sefaz-am-contexto-v1:' + dir + ':' + token).digest();let seq = 0;
  return async (tipo, dados) => {
    if (Buffer.isBuffer(dados.bytes)) dados = { ...dados, bytes: undefined, bytes_base64: dados.bytes.toString('base64') };
    const iv = randomBytes(12), c = createCipheriv('aes-256-gcm', chave, iv);
    const bytes = Buffer.concat([c.update(JSON.stringify(dados)), c.final()]);
    await gravarPrivadoAm(dir, `${++seq}-${tipo}.enc`, JSON.stringify({ versao: 1,
      iv: iv.toString('base64'), tag: c.getAuthTag().toString('base64'), bytes: bytes.toString('base64') }));
  };
}
