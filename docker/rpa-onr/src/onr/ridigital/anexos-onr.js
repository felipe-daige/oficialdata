import { createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

import { CODIGO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin } from './paginas.js';

/**
 * Anexos do cliente para o formulário da Certidão Digital (hoje a certidão para fins de usucapião, tipo 16).
 * Medido em 03/12/2026 (R$ 0): cada arquivo vai num POST multipart a `FlashUpload/Uploadify.aspx`, campo
 * `Filedata`, PDF ou JPG; o corpo da resposta é o id que a tela guarda no hidden `PorFinsDeUsucapiao:id<Caixa>`.
 * Sem anexo nenhum o "Prosseguir" volta à mesma tela; com um, chega à confirmação. O envio não cria pedido.
 *
 * O arquivo chega do Laravel pelo volume compartilhado (`anexos-onr/{conta}/{uuid}.pdf|jpg`, com o sha256
 * conferido aqui): o robô nunca lê caminho que o corpo do pedido invente.
 */
export const URL_UPLOAD = 'https://ridigital.org.br/FlashUpload/Uploadify.aspx';

/** Caixa semântica → sufixo do hidden na tela (`PorFinsDeUsucapiao:id<Sufixo>`), na ordem da tela. */
export const CAIXAS_USUCAPIAO = Object.freeze({
  requerimento: 'Requerimento', planta: 'Planta', art: 'Art', pagamento_art: 'PagamentoArt', memorial: 'Memorial',
  oficio: 'Oficio', historico: 'Historico', certidao: 'Certidao', procuracao: 'Procuracao', peticao: 'Peticao',
});

const ARQUIVO = /^anexos-onr\/\d{1,10}\/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(pdf|jpg)$/;
/** O ONR aceita 200 MB no total; a nossa tela limita antes, e aqui fica o teto de segurança. */
const LIMITE_TOTAL = 100 * 1024 * 1024;

/** `{caixa: {arquivo, sha256}}` limpo, ou `null` (caixa desconhecida, caminho fora da pasta, hash torto, vazio). */
export function validarAnexos(v) {
  if (!v || typeof v !== 'object' || Array.isArray(v)) return null;
  const limpos = {};
  for (const [caixa, a] of Object.entries(v)) {
    if (!Object.hasOwn(CAIXAS_USUCAPIAO, caixa) || !a || typeof a !== 'object') return null;
    const arquivo = String(a.arquivo ?? '');
    const sha256 = String(a.sha256 ?? '').toLowerCase();
    if (!ARQUIVO.test(arquivo) || !/^[0-9a-f]{64}$/.test(sha256)) return null;
    limpos[caixa] = { arquivo, sha256 };
  }
  return Object.keys(limpos).length ? limpos : null;
}

const ehPdf = (b) => b.subarray(0, 5).toString('latin1') === '%PDF-';
const ehJpeg = (b) => b.length > 3 && b[0] === 0xff && b[1] === 0xd8 && b[2] === 0xff;

/**
 * Envia cada anexo na sessão da página e devolve `{'PorFinsDeUsucapiao:id<Caixa>': id}`. Arquivo ausente,
 * trocado (hash) ou que não é PDF/JPG para ANTES de qualquer envio.
 */
export async function enviarAnexos(anexos, { cookie = '', userAgent = '', diretorioBase = '/dados/app/private', fetchImpl = fetch,
  prefixo = 'PorFinsDeUsucapiao' } = {}) {
  const limpos = validarAnexos(anexos);
  if (!limpos) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'anexos inválidos');
  const lidos = [];
  let total = 0;
  for (const [caixa, { arquivo, sha256 }] of Object.entries(limpos)) {
    let bytes;
    try { bytes = await readFile(join(diretorioBase, arquivo)); } catch {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `anexo ${caixa} não encontrado`);
    }
    if (createHash('sha256').update(bytes).digest('hex') !== sha256) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `anexo ${caixa} divergente`);
    const pdf = ehPdf(bytes);
    if (!pdf && !ehJpeg(bytes)) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `anexo ${caixa} não é PDF nem JPG`);
    total += bytes.length;
    if (total > LIMITE_TOTAL) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'anexos acima de 100 MB');
    lidos.push({ caixa, bytes, pdf });
  }
  const ids = {};
  for (const { caixa, bytes, pdf } of lidos) {
    const corpo = new FormData();
    corpo.append('Filedata', new Blob([bytes], { type: pdf ? 'application/pdf' : 'image/jpeg' }), `${caixa}.${pdf ? 'pdf' : 'jpg'}`);
    let r;
    try {
      r = await fetchImpl(URL_UPLOAD, { method: 'POST', body: corpo, redirect: 'manual', signal: AbortSignal.timeout(120000),
        headers: { ...(cookie ? { Cookie: cookie } : {}), ...(userAgent ? { 'User-Agent': userAgent } : {}) } });
    } catch {
      throw new FalhaRpa(CODIGO.NAVEGADOR, `falha de transporte no anexo ${caixa}`, { recuperavel: true });
    }
    if ([301, 302, 303, 307, 308].includes(r.status)) {
      if (caiuNoLogin(new URL(r.headers.get('location') ?? '', URL_UPLOAD).href)) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'o envio do anexo mandou para o login');
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `redirecionamento inesperado no anexo ${caixa}`);
    }
    if (!r.ok) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `anexo ${caixa}: HTTP ${r.status}`, { recuperavel: true });
    const id = (await r.text()).trim();
    if (!/^\d{5,12}$/.test(id)) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `o ONR recusou o anexo ${caixa}`);
    ids[`${prefixo}:id${CAIXAS_USUCAPIAO[caixa]}`] = id;
  }
  return ids;
}
