/** Checkpoint durável por intenção. Nenhum replay abre navegador ou repete POST. */
import { mkdir, open, readFile, readdir, stat } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { createHash, createCipheriv, createDecipheriv, randomBytes } from 'node:crypto';
import { conferirIntencaoAl } from './entrega.mjs';
export async function gravarAl(dir, nome, bytes) {
  const f = await open(join(dir, nome), 'wx', 0o600);
  try { await f.writeFile(bytes);await f.sync(); } finally { await f.close(); }
  const d = await open(dir, 'r');try { await d.sync(); } finally { await d.close(); }
}
export function diretorioAl(base, corpo) {
  const p = conferirIntencaoAl(corpo);
  if (!isAbsolute(base)) throw Error('BASE_AL_INVALIDA');
  return { p, dir: join(base, createHash('sha256').update('AL:' + p.pedido_id).digest('hex')) };
}
export async function abrirAl(base, corpo, novo = false) {
  const { p, dir } = diretorioAl(base, corpo);
  if (novo) {
    await mkdir(base, { recursive: true, mode: 0o700 });
    await mkdir(dir, { mode: 0o700 });
    const pai = await open(base, 'r');try { await pai.sync(); } finally { await pai.close(); }
    await gravarAl(dir, 'reserva.json', JSON.stringify({ ...p, uf: 'AL', reservado_em: new Date().toISOString() }));
  }
  const r = JSON.parse(await readFile(join(dir, 'reserva.json'), 'utf8'));
  if (r.documento !== p.documento || r.responsavel_id !== p.responsavel_id || r.pedido_id !== p.pedido_id) throw Error('DONO_AL_DIVERGENTE');
  return { p, dir };
}
function chaveAl(dir, token) {
  if (typeof token !== 'string' || token.length < 16) throw Error('CHAVE_AL_AUSENTE');
  return createHash('sha256').update('sefaz-al-intencao-v1:' + dir + ':' + token).digest();
}
export function registrarAl(dir, token) {
  const chave = chaveAl(dir, token);let seq = 0;
  return async (tipo, dados) => {
    if (!/^[A-Z_]+$/.test(tipo)) throw Error('TIPO_AL_INVALIDO');
    if (Buffer.isBuffer(dados.bytes)) dados = { ...dados, bytes: undefined, bytes_base64: dados.bytes.toString('base64') };
    const iv = randomBytes(12), c = createCipheriv('aes-256-gcm', chave, iv);
    const bytes = Buffer.concat([c.update(JSON.stringify(dados)), c.final()]);
    await gravarAl(dir, `${++seq}-${tipo}.enc`, JSON.stringify({ versao: 1, iv: iv.toString('base64'), tag: c.getAuthTag().toString('base64'), bytes: bytes.toString('base64') }));
  };
}
async function lerRegistroAl(dir, nome, token) {
  const j = JSON.parse(await readFile(join(dir, nome), 'utf8'));
  const d = createDecipheriv('aes-256-gcm', chaveAl(dir, token), Buffer.from(j.iv, 'base64'));
  d.setAuthTag(Buffer.from(j.tag, 'base64'));
  return JSON.parse(Buffer.concat([d.update(Buffer.from(j.bytes, 'base64')), d.final()]).toString());
}

export async function retornoCapturadoAl(dir, token) {
  const nomes = (await readdir(dir)).filter(n => /^\d+-EMISSAO_RETORNO\.enc$/.test(n));
  if (nomes.length !== 1) throw Error('RETORNO_AL_AUSENTE_OU_AMBIGUO');
  return lerRegistroAl(dir, nomes[0], token);
}

// O relatório lê apenas resumos cifrados. Não abre reserva, cookies, PDF ou resposta do solver.
export async function lerResumosAl(base, token, { inicio, fim }) {
  if (!isAbsolute(base) || typeof token !== 'string' || token.length < 16) throw Error('CONFIGURACAO_AL_INVALIDA');
  if (!Number.isFinite(inicio) || !(fim > inicio)) throw Error('PERIODO_AL_INVALIDO');
  const sessoes = [];
  for (const pasta of await readdir(base, { withFileTypes: true })) {
    if (!pasta.isDirectory() || !/^[a-f0-9]{64}$/.test(pasta.name)) continue;
    const dir = join(base, pasta.name);
    // Cada resumo é criado uma vez com wx. Uma pasta sem novas entradas desde o piloto fica de fora.
    if ((await stat(dir)).mtimeMs < inicio) continue;
    for (const f of await readdir(dir, { withFileTypes: true })) {
      if (!f.isFile() || !/^\d+-CLASSIFICACAO_SESSAO\.enc$/.test(f.name)) continue;
      const data = (await stat(join(dir, f.name))).mtimeMs;
      if (data < inicio || data >= fim) continue;
      sessoes.push(await lerRegistroAl(dir, f.name, token));
    }
  }
  return sessoes;
}
