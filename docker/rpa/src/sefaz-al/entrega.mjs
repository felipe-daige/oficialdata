/** Intenção AL (documento, pedido, dono) e entrega legada que só lê arquivos já vinculados. */
import { readFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
/** CPF ou CNPJ numérico com DV. Até 09/12/2026 só o CNPJ da casa (piloto). */
export function documentoValidoAl(d) {
  if (typeof d !== 'string') return false;
  if (/^\d{14}$/.test(d) && !/^(\d)\1{13}$/.test(d)) {
    const dv = n => { let s = 0, peso = n - 7;for (let i = 0; i < n; i++) { s += Number(d[i]) * peso--;if (peso < 2) peso = 9; } const r = s % 11;return r < 2 ? 0 : 11 - r; };
    return dv(12) === Number(d[12]) && dv(13) === Number(d[13]);
  }
  if (/^\d{11}$/.test(d) && !/^(\d)\1{10}$/.test(d)) {
    for (const n of [9, 10]) { let s = 0;for (let i = 0; i < n; i++) s += Number(d[i]) * (n + 1 - i);if ((s * 10) % 11 % 10 !== Number(d[n])) return false; }
    return true;
  }
  return false;
}
export function conferirIntencaoAl(c) {
 if (!documentoValidoAl(c?.documento) || !/^[a-f0-9]{8}-[a-f0-9]{4}-[45][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(c.pedido_id ?? '')
  || !/^[1-9]\d{0,15}$/.test(String(c.responsavel_id ?? '')) || Object.keys(c).some(k => !['documento', 'pedido_id', 'responsavel_id'].includes(k))) throw Error('INTENCAO_AL_INVALIDA');
 return { documento: c.documento, pedido_id: c.pedido_id.toLowerCase(), responsavel_id: String(c.responsavel_id) };
}
export async function recuperarEntregaAl(base, corpo, { ler = readFile } = {}) {
 try {
  const p = conferirIntencaoAl(corpo);if (!base.startsWith('/estado/sefaz-al-api/')) throw Error('BASE_INVALIDA');
  const dir = base + '/' + createHash('sha256').update('AL:' + p.pedido_id).digest('hex');
  const reserva = JSON.parse(await ler(dir + '/reserva.json', 'utf8'));
  if (reserva.documento !== p.documento || reserva.pedido_id !== p.pedido_id || reserva.responsavel_id !== p.responsavel_id) throw Error('DONO_AL_DIVERGENTE');
  const pdf = await ler(dir + '/original.pdf'), meta = JSON.parse(await ler(dir + '/resultado.json', 'utf8'));
  if (pdf.length > 5 * 1024 * 1024 || pdf.subarray(0, 5).toString() !== '%PDF-' || createHash('sha256').update(pdf).digest('hex') !== meta.sha256) throw Error('PDF_DIVERGENTE');
  return { estado: 'SUCESSO', pdf_base64: pdf.toString('base64'), sha256: meta.sha256,
    proveniencia: meta.proveniencia, recuperacao: 'ARQUIVOS_LOCAIS_SEM_ORIGEM', emissao_nova: false };
 } catch { return { estado: 'FALHA', codigo: 'AL_EMISSAO_INTEGRADA_EM_MANUTENCAO_OU_ARQUIVO_AUSENTE', recuperavel: false }; }
}
