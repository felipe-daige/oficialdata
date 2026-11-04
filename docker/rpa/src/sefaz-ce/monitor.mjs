/** Verifica entrega já validada. Nenhuma rotina desta sonda pode emitir ou renovar sessão. */
import { createHash } from 'node:crypto';
import { identificarHtmlCertidaoCe } from './documento.mjs';
const hash = b => createHash('sha256').update(b).digest('hex');
const uuid = /^[a-f0-9]{8}-[a-f0-9]{4}-[45][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
export function provaEntregaCeValida(p, agora) {
  return p?.ambiente === 'HOMOLOGACAO_PRIVADA' && p?.operacao === 'NOVA_EMISSAO_API'
    && ['63112970000107', '44230464000160'].includes(p.documento) && uuid.test(p.pedido_id ?? '')
    && /^[1-9]\d{0,15}$/.test(p.responsavel_id ?? '') && /^[a-f0-9]{64}$/.test(p.sha256 ?? '')
    && /^[a-f0-9]{64}$/.test(p.html_sha256 ?? '') && Number.isFinite(Date.parse(p.conferido_em))
    && Date.parse(p.conferido_em) <= agora && /^\d{10,24}$/.test(p.certidao_codigo ?? '');
}
export function conferirArquivoCe(r, p) {
  if (r?.estado !== 'SUCESSO' || r.formato_original !== 'HTML' || r.pdf_tipo !== 'IMPRESSAO_DERIVADA'
    || r.html_content_type !== 'text/html;charset=UTF-8') return false;
  const ler = (v, max) => {
    if (typeof v !== 'string' || v.length > max * 1.4 || !/^[A-Za-z0-9+/]+={0,2}$/.test(v)) return null;
    const b = Buffer.from(v, 'base64');return b.length > 0 && b.length <= max && b.toString('base64') === v ? b : null;
  };
  const html = ler(r.html_base64, 2000000), pdf = ler(r.pdf_base64, 5 * 1024 * 1024);
  if (!html || !pdf || pdf.subarray(0, 5).toString() !== '%PDF-' || hash(html) !== p.html_sha256 || hash(pdf) !== p.sha256
    || r.html_sha256 !== p.html_sha256 || r.sha256 !== p.sha256) return false;
  const d = identificarHtmlCertidaoCe(html, p.documento);
  return d?.certidao_codigo === p.certidao_codigo && d.escopo === 'cadine_fazenda_publica_estadual';
}
export async function verificarEntregasCe({ token, provas = [], fetchImpl = fetch, agora = () => Date.now() }) {
  const inicio = agora(), itens = [];
  for (const p of Array.isArray(provas) ? provas.slice(0, 2) : []) {
    if (!provaEntregaCeValida(p, inicio)) { itens.push({ estado: 'PROVA_INVALIDA', emissao: false });continue; }
    let ok = false;
    try {
      const r = await fetchImpl('http://rpa-cjf:3023/sefaz-ce/recuperar', { method: 'POST',
        headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json' },
        body: JSON.stringify({ documento: p.documento, pedido_id: p.pedido_id, responsavel_id: p.responsavel_id }),
        signal: AbortSignal.timeout(5000) });
      ok = r.ok && conferirArquivoCe(await r.json(), p);
    } catch {}
    itens.push({ alvo: p.documento === '63112970000107' ? 'PROPRIA' : 'TERCEIRO_AUTORIZADO',
      estado: ok ? 'ARQUIVOS_CONFERIDOS' : 'FALHA_CONFERENCIA_ENTREGA',
      ultima_emissao_api_validada_em: p.conferido_em, idade_emissao_segundos: Math.floor((inicio - Date.parse(p.conferido_em)) / 1000),
      conferencia_arquivo_em: new Date(agora()).toISOString(), emissao: false });
  }
  return { estado: itens.length && itens.every(x => x.estado === 'ARQUIVOS_CONFERIDOS') ? 'ENTREGAS_ARQUIVADAS_CONFERIDAS'
    : itens.length ? 'ENTREGA_A_CONFERIR' : 'SEM_PROVA_FUNCIONAL_REGISTRADA', itens,
    emissao_atual: 'NAO_TESTADA_SEM_NOVO_ATO', disponibilidade_continua: 'NAO_HOMOLOGADA', emissao: false };
}
