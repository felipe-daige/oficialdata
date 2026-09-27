import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { gunzipSync, gzipSync } from 'node:zlib';

/**
 * Bruto de cada decisão, como veio do tribunal, compactado. Serve para reprocessar sem voltar à
 * origem e para provar a origem se o link morrer. Hoje em disco (volume `juris-bruto`); o backend B2
 * entra com a mesma interface { guardar, ler } quando as chaves existirem.
 */
const CHAVE = /^[a-z][a-z0-9]{1,11}\/\d{4}\/\d{2}\/[A-Za-z0-9._-]+$/;
const DATA = /^(\d{4})-(\d{2})-\d{2}$/;

const validar = (chave) => {
  if (typeof chave !== 'string' || !CHAVE.test(chave) || chave.split('/').some((p) => p === '..' || p === '.')) {
    throw new Error(`chave de bruto inválida: ${JSON.stringify(chave)}`);
  }
};

export const chaveBruto = (tribunal, dataPublicacao, idOrigem) => {
  const data = DATA.exec(dataPublicacao ?? '');
  if (!data) throw new Error(`chave de bruto inválida: data ${JSON.stringify(dataPublicacao)}`);
  const chave = `${tribunal}/${data[1]}/${data[2]}/${idOrigem}`;
  validar(chave);
  return chave;
};

export const criarArmazemDisco = (raiz) => ({
  async guardar(chave, conteudo) {
    validar(chave);
    const caminho = path.join(raiz, `${chave}.gz`);
    await mkdir(path.dirname(caminho), { recursive: true });
    await writeFile(caminho, gzipSync(Buffer.from(conteudo, 'utf8')));
    return caminho;
  },
  async ler(chave) {
    validar(chave);
    return gunzipSync(await readFile(path.join(raiz, `${chave}.gz`))).toString('utf8');
  },
});
