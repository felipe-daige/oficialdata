import { createHash, randomUUID } from 'node:crypto';
import { mkdir, writeFile, rename, rm } from 'node:fs/promises';
import { dirname, join } from 'node:path';

import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { abrirDetalhe, CHAVE_ANEXO, normalizarListagem } from './listagem.js';
import { caiuNoLogin } from './paginas.js';
import { ehPdf, provaDoTexto, textoDoPdf } from './prova.js';

const LIMITE_BYTES = 30 * 1024 * 1024;

export const nomeDoArquivo = (disposicao) => {
  const texto = String(disposicao ?? '');
  const estendido = texto.match(/filename\*\s*=\s*UTF-8''([^;]+)/i);
  const simples = texto.match(/filename\s*=\s*(?:"([^"]*)"|([^;]*))/i);
  let nome = estendido?.[1] ?? simples?.[1] ?? simples?.[2];
  if (!nome) return null;
  try { if (estendido) nome = decodeURIComponent(nome); } catch { return null; }
  nome = nome.trim().split(/[\\/]/).pop().replace(/[^A-Za-z0-9._-]/g, '_').slice(0, 200);
  return nome && nome !== '.' && nome !== '..' ? nome : null;
};

/** Executada dentro da página autenticada; leitura em fluxo limita memória mesmo sem Content-Length. */
export async function buscarPdf({ url, limite, timeout }) {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), timeout);
  try {
    const r = await fetch(url, { credentials: 'include', signal: controller.signal });
    const meta = { status: r.status, ok: r.ok, url: r.url, tipo: r.headers.get('content-type'), disposicao: r.headers.get('content-disposition') };
    if (Number(r.headers.get('content-length')) > limite) { await r.body?.cancel(); return { ...meta, excesso: true }; }
    const reader = r.body?.getReader();
    const partes = [];
    let total = 0;
    if (reader) {
      while (true) {
        const { done, value } = await reader.read();
        if (done) break;
        total += value.length;
        if (total > limite) { await reader.cancel(); return { ...meta, excesso: true }; }
        partes.push(value);
      }
    }
    const bytes = new Uint8Array(total);
    let pos = 0;
    for (const parte of partes) { bytes.set(parte, pos); pos += parte.length; }
    let binario = '';
    for (let i = 0; i < bytes.length; i += 8192) binario += String.fromCharCode(...bytes.subarray(i, i + 8192));
    return { ...meta, base64: btoa(binario) };
  } catch (e) {
    if (controller.signal.aborted) return { timeout: true };
    throw e;
  } finally { clearTimeout(timer); }
}

/** Só baixa anexo pertencente ao detalhe conferido. Não pede, paga ou faz login. */
export const baixarAnexo = async (page, { servico, protocolo, anexoId }, { diretorioBase = '/dados/app/private' } = {}) => {
  if (servico !== 'certidao' || !CHAVE_ANEXO.test(String(anexoId ?? '')) || !/^[A-Z]{1,2}\d{6,}[A-Z]?$/i.test(String(protocolo ?? ''))) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'serviço, protocolo ou anexo_id inválido');
  }
  protocolo = protocolo.toUpperCase();
  anexoId = String(anexoId);
  const inicio = Date.now();
  // Lista/detalhe 60 s + fetch 60 s + pdftotext 20 s < cliente Laravel (150 s).
  const detalhe = await abrirDetalhe(page, { servico, protocolo, orcamentoMs: 60000 });
  const vazio = (motivo) => ({ estado: ESTADO.VAZIO, servico, protocolo, anexo_id: anexoId, motivo });
  if (detalhe.estado === ESTADO.VAZIO) return vazio('pedido fora da listagem');
  const itens = normalizarListagem(servico, detalhe.tabelas, protocolo)[0]?.itens ?? [];
  if (!itens.some((i) => i.anexo_ids_candidatos.includes(anexoId))) return vazio('anexo fora do detalhe');

  // Nunca seguir o host/href fornecido pela página: só a chave exata, no endpoint conhecido.
  const resposta = await page.evaluate(buscarPdf, {
    url: `https://ridigital.org.br/Downloads/DownloadAnexosPedidos.aspx?c=${encodeURIComponent(anexoId)}`,
    limite: LIMITE_BYTES,
    timeout: 60000,
  });
  if (resposta.timeout) throw new FalhaRpa(CODIGO.TIMEOUT, 'o download do anexo não terminou em 60 s', { recuperavel: true });
  if (caiuNoLogin(resposta.url ?? '')) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'o download mandou para o login');
  let origem;
  try { origem = new URL(resposta.url).origin; } catch { origem = null; }
  if (origem !== 'https://ridigital.org.br') throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'download fora da origem esperada');
  if (!resposta.ok) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `download respondeu HTTP ${resposta.status}`);
  if (resposta.excesso) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'download excedeu 30 MB');
  const bytes = Buffer.from(resposta.base64 ?? '', 'base64');
  if (!ehPdf(bytes)) {
    if (/Acesso\.aspx|type\s*=\s*["']password["']/i.test(bytes.toString('utf8'))) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'download devolveu a página de login');
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'download não é PDF');
  }
  const tipo = String(resposta.tipo ?? '').split(';')[0].trim().toLowerCase();
  if (tipo !== 'application/pdf' && !(tipo === 'application/octet-stream' && /^attachment(?:;|$)/i.test(String(resposta.disposicao ?? '').trim()))) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'download com Content-Type inesperado');
  }
  if (bytes.length > LIMITE_BYTES) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'download excedeu 30 MB');
  const arquivo = `rpa/ridigital/certidao/${protocolo}/${anexoId}.pdf`;
  const absoluto = join(diretorioBase, arquivo);
  const temporario = `${absoluto}.${randomUUID()}.tmp`;
  await mkdir(dirname(absoluto), { recursive: true });
  try {
    await writeFile(temporario, bytes, { flag: 'wx' });
    await rename(temporario, absoluto);
  } finally { await rm(temporario, { force: true }); }
  return {
    estado: ESTADO.SUCESSO, servico, protocolo, id_pedido: detalhe.id_pedido, anexo_id: anexoId,
    nome_arquivo: nomeDoArquivo(resposta.disposicao), arquivo, bytes: bytes.length,
    sha256: createHash('sha256').update(bytes).digest('hex'),
    prova: provaDoTexto(servico, await textoDoPdf(absoluto)), duracao_ms: Date.now() - inicio,
  };
};
