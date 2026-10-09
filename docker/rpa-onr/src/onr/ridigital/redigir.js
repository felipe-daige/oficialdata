/**
 * Mascara dado pessoal antes de HTML ou JSON da listagem irem para disco ou fixture versionada.
 * Protocolo (`P26100250427D`), anexo (`52444574`) e matrícula (`19.097`) não casam com nenhum
 * padrão abaixo — são o que os testes precisam ler.
 */
export const redigir = (texto) =>
  String(texto ?? '')
    .replace(/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/g, '***.***.***-**')
    .replace(/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/g, '**.***.***/****-**')
    .replace(/[\w.+-]+@[\w-]+\.[\w.-]+/g, '***@***')
    .replace(/(accessTokenRIDigital=|eyJ)[\w.-]{20,}/g, '$1***');
