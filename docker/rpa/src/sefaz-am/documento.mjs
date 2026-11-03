/** Contrato observado do HTML oficial; PDF impresso é derivado, jamais original da origem. */
export function identificarHtmlCertidaoAm(bytes, contentType, documento) {
  if (!/^text\/html\s*;\s*charset=ISO-8859-1$/i.test(contentType ?? '')) return null;
  const texto = bytes.toString('latin1').replace(/<script[\s\S]*?<\/script>/gi, ' ')
    .replace(/<style[\s\S]*?<\/style>/gi, ' ').replace(/<[^>]*>/g, ' ')
    .replace(/&nbsp;?/g, ' ').replace(/\s+/g, ' ').trim();
  const t = texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const codigo = t.match(/Certidao\s+N[º°o]?\s*:\s*(\d+)/i)?.[1];
  if (!codigo || !/CERTIDAO NEGATIVA DE DEBITOS/.test(t)) return null;
  const alvo = t.match(/CNPJ:\s*(\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})/i)?.[1]?.replace(/\D/g, '');
  if (alvo !== documento) throw Error('IDENTIDADE_AM_DIVERGENTE');
  const data = etiqueta => {
    const m = t.match(new RegExp(etiqueta + '\\s*:\\s*(\\d{2})/(\\d{2})/(\\d{4})', 'i'));
    if (!m) throw Error('DATA_AM_AUSENTE');
    const iso = `${m[3]}-${m[2]}-${m[1]}`, d = new Date(iso + 'T00:00:00Z');
    if (!Number.isFinite(d.getTime()) || d.toISOString().slice(0, 10) !== iso) throw Error('DATA_AM_INVALIDA');
    return iso;
  };
  if (!/SEFAZ/.test(t) || !/Divida Ativa do Estado/.test(t) || !/PGE/.test(t)
    || !/nao foram identificados debitos fiscais em atraso/.test(t)) throw Error('ESCOPO_AM_DIVERGENTE');
  const emissao = data('Data'), validade = data('Valida ate');
  if (validade < emissao) throw Error('VALIDADE_AM_DIVERGENTE');
  return { formato_original: 'HTML', pdf_original: false, identidade_conferida: true,
    documento, certidao_codigo: codigo, emissao_data: emissao, data_validade: validade,
    status: 'Negativa', escopo: 'SEFAZ_E_DIVIDA_ATIVA_PGE_DEBITOS_FISCAIS_EM_ATRASO',
    equivalencia_fonte_anterior: 'PENDENTE', homologacao_api: false };
}
