/** Publica sinais locais sem adquirir controle de navegadores existentes. */
import { mkdir, readFile, realpath, writeFile, rename } from 'node:fs/promises';
import { dirname, isAbsolute } from 'node:path';
import { randomUUID } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { validarCatalogo, sinalPublico } from './contrato.mjs';
import { observarLocal } from './saude.mjs';

export async function coletar(config, observar = observarLocal) {
  const manifestos = validarCatalogo(config.instancias);
  if (manifestos.some(m => m.modo !== 'externo' || m.no !== config.no)) {
    throw Error('Observador aceita somente instâncias externas do próprio nó');
  }
  const sinais = [];
  for (const m of manifestos) {
    try { sinais.push(sinalPublico(m, await observar(m))); }
    catch { sinais.push(sinalPublico(m, {})); }
  }
  return { versao: 1, no: config.no, observado_em: new Date().toISOString(), sinais };
}

export async function publicar(config, destino) {
  if (!isAbsolute(destino)) throw Error('Destino deve ser absoluto');
  const dados = await coletar(config);
  const dir = dirname(destino);
  await mkdir(dir, { recursive: true, mode: 0o700 });
  if (await realpath(dir) !== dir) throw Error('Destino não pode conter symlink');
  const tmp = `${destino}.${randomUUID()}.tmp`;
  await writeFile(tmp, JSON.stringify(dados), { mode: 0o600 });
  await rename(tmp, destino);
  return dados;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const [catalogo, destino] = process.argv.slice(2);
  readFile(catalogo, 'utf8').then(JSON.parse).then(config => publicar(config, destino))
    .then(d => process.stdout.write(JSON.stringify({ no: d.no, instancias: d.sinais.length, observado_em: d.observado_em }) + '\n'))
    .catch(() => { process.stderr.write('Falha na observação local; consultar catálogo e permissões.\n'); process.exitCode = 1; });
}
