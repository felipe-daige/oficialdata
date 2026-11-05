/** Contrato nativo SE medido no formulário PJ não contribuinte. Gate público fechado. */
export const EMISSOR_SE = 'https://sic.apps.sefaz.se.gov.br/api/v1/certidaoNegativa/emitirCertidaoNegativa';
export const REPORT_SE = 'https://integracao-fazendario.apps.sefaz.se.gov.br/report/fazendario/sic/imprimirCertidao/';
export function conferirIntencaoSe(p) {
  if (!p || p.documento !== '63112970000107' || !/^[1-9]\d{0,15}$/.test(p.responsavel_id ?? '')
    || !/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(p.pedido_id ?? '')) throw Error('INTENCAO_SE_INVALIDA');
  return { documento: p.documento, responsavel_id: p.responsavel_id, pedido_id: p.pedido_id.toLowerCase() };
}
export function pedidoEmissorSe(url, metodo, corpo, documento) {
  try {
    const p = JSON.parse(corpo);
    return url === EMISSOR_SE && metodo === 'POST' && Object.keys(p).sort().join(',') === 'cdPessoa,tpPessoa'
      && p.cdPessoa === documento && p.tpPessoa === 'PJN';
  } catch { return false; }
}
export function conferirReportSe(url) {
  const u = new URL(url);
  if (u.origin !== new URL(REPORT_SE).origin || !u.pathname.startsWith(new URL(REPORT_SE).pathname)
    || !/^[a-zA-Z0-9_.-]{1,100}$/.test(u.pathname.slice(new URL(REPORT_SE).pathname.length))
    || u.username || u.password || u.hash || u.href.length > 16000) throw Error('DOWNLOAD_SE_FORA_CONTRATO');
  return u.href;
}
/** Mesma transformação publicada pelo cliente Angular, usada somente para recuperar PDF. */
export function reportDoRetornoSe(retorno) {
  // ModalVisualizarDadosPdf.obterPdf seleciona SOMENTE estes três campos.
  const { templateCertidao, nrCertidao, anoCertidao } = retorno?.dados ?? {};
  const params = { nrCertidao, anoCertidao };
  if (typeof templateCertidao !== 'string' || !/^[a-zA-Z0-9_.-]{1,100}$/.test(templateCertidao)
    || !/^\d{1,12}$/.test(String(nrCertidao)) || !/^20\d\d$/.test(String(anoCertidao))) throw Error('RETORNO_SE_SEM_REPORT');
  const u = new URL(REPORT_SE + templateCertidao);
  for (const [k, v] of Object.entries(params)) {
    if (!/^[a-zA-Z][a-zA-Z0-9_]{0,60}$/.test(k) || !['string', 'number', 'boolean'].includes(typeof v) || String(v).length > 4000) throw Error('PARAMETRO_REPORT_SE_INVALIDO');
    u.searchParams.append(k, String(v));
  }
  return conferirReportSe(u.href);
}
