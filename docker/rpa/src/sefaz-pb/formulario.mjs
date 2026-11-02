/** Descoberta PB independente de AP; sem preencher, resolver captcha ou submeter. */
export const ENTRADA_PB = 'https://www4.sefaz.pb.gov.br/atf/seg/SEGf_AcessarFuncao.jsp?cdFuncao=DIA_060&idSERVirtual=S&h=https://www.sefaz.pb.gov.br/ser/servirtual/credenciamento/info';
export const FORMULARIO_PB = 'https://www4.sefaz.pb.gov.br/atf/dia/DIAf_EmitirCertidaoDebito.do';

export async function lerContratoPb(frame) {
  return frame.evaluate(() => {
    const f = document.forms[0];
    const botao = document.querySelector('button.g-recaptcha,input.g-recaptcha');
    return { url: location.origin + location.pathname, action: f?.action?.split('?')[0],
      method: f?.method, target: f?.target,
      visitante: /Login:\s*visitante/.test(document.body?.innerText ?? ''),
      campos: [...(f?.elements ?? [])].map(e => ({ nome: e.name, tipo: e.type,
        // Só valores públicos dos rádios; nunca g-recaptcha-response.
        opcao: e.name === 'rdbTpDocumento' && e.type === 'radio' ? e.value : undefined })),
      recaptcha: !!document.querySelector('textarea[name="g-recaptcha-response"]'),
      callback: botao?.getAttribute('data-callback') === 'onSubmit',
      callbackSubmete: typeof window.onSubmit === 'function'
        && /validaFormInicial\s*\(/.test(Function.prototype.toString.call(window.onSubmit))
        && /\.submit\s*\(/.test(Function.prototype.toString.call(window.onSubmit)) };
  });
}

export function conferirContratoPb(c) {
  const nomes = new Set(c?.campos?.map(e => e.nome));
  const opcoes = c?.campos?.filter(e => e.nome === 'rdbTpDocumento').map(e => e.opcao).sort();
  if (c?.url !== FORMULARIO_PB || c?.action !== FORMULARIO_PB || c?.method !== 'post'
    || c?.target !== '' || !c?.visitante || !c?.recaptcha || !c?.callback || !c?.callbackSubmete
    || JSON.stringify(opcoes) !== '["1","2","3"]'
    || !['hidAcao', 'hidHistorico', 'hidLimpar', 'hidMostrarCamposCPF', 'edtNrDocumento',
      'g-recaptcha-response'].every(n => nomes.has(n))) throw Error('CONTRATO_PB_NAO_CONFERIDO');
  return { contrato: 'DIA_060_VISITANTE_RECAPTCHA', emissao: false,
    documento_medido: false, solver: false, gate_aberto: false };
}
