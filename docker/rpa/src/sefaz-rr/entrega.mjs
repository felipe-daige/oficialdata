/** Entrega RR em manutenção. Nunca cria captcha/emissão; só recupera intenção previamente vinculada. */
import { readFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { cnpjValidoRr } from './medicao.mjs';
export function conferirIntencaoRr(c) {
 // Qualquer CNPJ válido desde 09/12/2026; `nome` (razão social do alvo) opcional, usado se o portal não preencher.
 const nome = c?.nome === undefined || c?.nome === null ? null : String(c.nome).replace(/\s+/g, ' ').trim();
 if (!cnpjValidoRr(c?.documento) || !/^[a-f0-9]{8}-[a-f0-9]{4}-[45][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(c.pedido_id ?? '')
  || !/^[1-9]\d{0,15}$/.test(String(c.responsavel_id ?? '')) || Object.keys(c).some(k => !['documento', 'pedido_id', 'responsavel_id', 'nome'].includes(k))
  || (nome !== null && (nome.length > 150 || /[\u0000-\u001f<>]/.test(nome)))) throw Error('INTENCAO_RR_INVALIDA');
 return { documento: c.documento, pedido_id: c.pedido_id.toLowerCase(), responsavel_id: String(c.responsavel_id), ...(nome ? { nome } : {}) };
}
export async function recuperarEntregaRr(base, corpo, { ler = readFile } = {}) {
 try {
  const p = conferirIntencaoRr(corpo);if (!base.startsWith('/estado/sefaz-rr-api/')) throw Error('BASE_INVALIDA');
  const dir = base + '/' + createHash('sha256').update('RR:' + p.pedido_id).digest('hex');
  const reserva = JSON.parse(await ler(dir + '/reserva.json', 'utf8'));
  if (reserva.documento !== p.documento || reserva.pedido_id !== p.pedido_id || reserva.responsavel_id !== p.responsavel_id) throw Error('DONO_RR_DIVERGENTE');
  const pdf = await ler(dir + '/original.pdf'), meta = JSON.parse(await ler(dir + '/resultado.json', 'utf8'));
  if (pdf.length > 5 * 1024 * 1024 || pdf.subarray(0, 5).toString() !== '%PDF-' || createHash('sha256').update(pdf).digest('hex') !== meta.sha256) throw Error('PDF_DIVERGENTE');
  return { estado: 'SUCESSO', pdf_base64: pdf.toString('base64'), sha256: meta.sha256,
    proveniencia: meta.proveniencia, recuperacao: 'ARQUIVOS_LOCAIS_SEM_ORIGEM', emissao_nova: false };
 } catch { return { estado: 'FALHA', codigo: 'RR_EMISSAO_INTEGRADA_EM_MANUTENCAO_OU_ARQUIVO_AUSENTE', recuperavel: false }; }
}

export async function pedirCertidaoRr(corpo) { return recuperarEntregaRr(process.env.RPA_SEFAZ_RR_ATOS_DIR ?? '/estado/sefaz-rr-api/atos', corpo); }
export const recuperarCertidaoRr = pedirCertidaoRr;
