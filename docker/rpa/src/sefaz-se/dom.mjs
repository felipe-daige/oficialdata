/** Lê o documento do emissor, inclusive iframe no mesmo processo; não força layout nem submete. */
export function documentoEmissorSe(url) {
  try { const u = new URL(url);return u.origin === 'https://sic-emissao.apps.sefaz.se.gov.br'
    && u.pathname === '/private/certidao-negativa' && !u.username && !u.password && !u.search && !u.hash; } catch { return false; }
}
export async function lerDocumentoEmissorSe({ cliente, frameId, url, limiteMs = 8000 }) {
  if (!documentoEmissorSe(url) || typeof frameId !== 'string' || !frameId) throw Error('FRAME_EMISSOR_SE_RECUSADO');
  const comando = async (nome, params) => {
    let timer;
    try { return await Promise.race([cliente.send(nome, params), new Promise((_, rejeitar) => {
      timer = setTimeout(() => rejeitar(Error('DOM_SE_TEMPO_LIMITADO')), limiteMs);
    })]); } finally { clearTimeout(timer); }
  };
  const { root } = await comando('DOM.getDocument', { depth: 1, pierce: true });let doc = root, metodo = 'CLIENT_DO_EMISSOR';
  if (!documentoEmissorSe(root.documentURL)) {
    const dono = await comando('DOM.getFrameOwner', { frameId });
    const { node } = await comando('DOM.describeNode', { backendNodeId: dono.backendNodeId, depth: 1, pierce: true });
    doc = node.contentDocument;metodo = 'CONTENT_DOCUMENT_DO_IFRAME';
  }
  if (!doc || !documentoEmissorSe(doc.documentURL)) throw Error('DOM_SE_DOCUMENTO_DIVERGENTE');
  const { outerHTML } = await comando('DOM.getOuterHTML', { backendNodeId: doc.backendNodeId });
  if (typeof outerHTML !== 'string' || Buffer.byteLength(outerHTML) > 2 * 1024 * 1024) throw Error('DOM_SE_EXCESSIVO');
  return { html: outerHTML, metodo, formulario: /<form\b/i.test(outerHTML) };
}
