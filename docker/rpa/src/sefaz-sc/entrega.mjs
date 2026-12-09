/** Entrega SC em manutenção. Nunca cria captcha/emissão; só recupera intenção previamente vinculada. */
import { readFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { cnpjValidoSc } from './medicao.mjs';
export function conferirIntencaoSc(c) {
 if (!cnpjValidoSc(c?.documento) || !/^[a-f0-9]{8}-[a-f0-9]{4}-[45][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(c.pedido_id ?? '')
  || !/^[1-9]\d{0,15}$/.test(String(c.responsavel_id ?? '')) || Object.keys(c).some(k => !['documento', 'pedido_id', 'responsavel_id'].includes(k))) throw Error('INTENCAO_SC_INVALIDA');
 return { documento: c.documento, pedido_id: c.pedido_id.toLowerCase(), responsavel_id: String(c.responsavel_id) };
}
export async function recuperarEntregaSc(base, corpo, { ler = readFile } = {}) {
 try {
  const p = conferirIntencaoSc(corpo);if (!base.startsWith('/estado/sefaz-sc-api/')) throw Error('BASE_INVALIDA');
  const dir = base + '/' + createHash('sha256').update('SC:' + p.pedido_id).digest('hex');
  const reserva = JSON.parse(await ler(dir + '/reserva.json', 'utf8'));
  if (reserva.documento !== p.documento || reserva.pedido_id !== p.pedido_id || reserva.responsavel_id !== p.responsavel_id) throw Error('DONO_SC_DIVERGENTE');
  const pdf = await ler(dir + '/original.pdf'), meta = JSON.parse(await ler(dir + '/resultado.json', 'utf8'));
  if (pdf.length > 5 * 1024 * 1024 || pdf.subarray(0, 5).toString() !== '%PDF-' || createHash('sha256').update(pdf).digest('hex') !== meta.sha256) throw Error('PDF_DIVERGENTE');
  return { estado: 'SUCESSO', pdf_base64: pdf.toString('base64'), sha256: meta.sha256,
    proveniencia: meta.proveniencia, recuperacao: 'ARQUIVOS_LOCAIS_SEM_ORIGEM', emissao_nova: false };
 } catch { return { estado: 'FALHA', codigo: 'SC_EMISSAO_INTEGRADA_EM_MANUTENCAO_OU_ARQUIVO_AUSENTE', recuperavel: false }; }
}

export async function pedirCertidaoSc(corpo) { return recuperarEntregaSc(process.env.RPA_SEFAZ_SC_ATOS_DIR ?? '/estado/sefaz-sc-api/atos', corpo); }
export const recuperarCertidaoSc = pedirCertidaoSc;
