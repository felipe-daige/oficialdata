/** RPA AP por CNPJ. Fonte emissora: no máximo um POST, nunca retry automático. */
import { createHash } from 'node:crypto';
import { abrirFormulario, conferirContrato, lerContrato, planoDoAto, submeterUmaVez } from './formulario.mjs';
import { vigiarDocumento } from './documento.mjs';

export async function pedirCertidao(pedido) {
  const plano = planoDoAto(pedido.documento);
  const { comChromeHonesto } = await import('../navegador-honesto.js');
  const inicio = Date.now();
  return comChromeHonesto('sefaz-ap-certidao', async (page) => {
    const frame = await abrirFormulario(page);
    conferirContrato(await lerContrato(frame));
    const popupPromise = new Promise(resolve => page.once('popup', resolve));
    await frame.evaluate(() => window.open('about:blank', 'blank'));
    const popup = await Promise.race([popupPromise, new Promise((_, rejeitar) => {
      const timer = setTimeout(() => rejeitar(Error('Destino da certidão AP não abriu; nada submetido.')), 10000);
      timer.unref();
    })]);
    const captura = await vigiarDocumento(popup);
    try {
      await page.bringToFront();
      await submeterUmaVez(frame, plano.documento, { confirmo: true });
      const r = await captura.esperar();
      if (!r.pdf) return { estado: 'FALHA', codigo: 'DOCUMENTO_NAO_CAPTURADO', recuperavel: false,
        origem_http: r.http, submissoes: r.submissoes,
        mensagem: r.falha ?? 'A SEFAZ-AP respondeu sem PDF original. Não repetir a emissão automaticamente.' };
      return { estado: 'SUCESSO', origem_http: r.http, submissoes: r.submissoes,
        documento: plano.documento, pdf_base64: r.bytes.toString('base64'),
        sha256: createHash('sha256').update(r.bytes).digest('hex'), segundos: (Date.now() - inicio) / 1000 };
    } finally { await captura.fechar(); }
  });
}
