export const SERVLET_MT = 'https://www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto';
export const ENTRADA_MT = SERVLET_MT + '?origem=60';
export const LIMITE_PDF_MT = 5 * 1024 * 1024;

export const normalizarMt = valor => valor.toUpperCase().replace(/[.\s/-]/g, '');

export async function vigiarMt(cdp, plano, marcarEnvio) {
  const { frameTree } = await cdp.send('Page.getFrameTree');
  await cdp.send('Network.enable');
  const frame = frameTree.frame.id;
  let origemAutorizada = null;
  let gravandoEnvio = false;
  let posts = 0;
  let resultado;
  const encerrar = r => { resultado ??= r; };

  async function permitirPost(e) {
    const origem = origemAutorizada;
    if (!origem || resultado || e.frameId !== frame || e.resourceType !== 'Document'
      || e.request.method !== 'POST' || e.request.url !== SERVLET_MT) return false;
    const dados = e.request.postData ?? (e.networkId
      ? (await cdp.send('Network.getRequestPostData', { requestId: e.networkId })).postData : '');
    if (resultado || origemAutorizada !== origem) return false;

    const campos = new URLSearchParams(dados);
    const exigeCaptcha = ['g-recaptcha-response', 'cf-turnstile-response', 'h-captcha-response', 'altcha']
      .some(nome => campos.getAll(nome).some(valor => valor.trim() !== ''));
    if (exigeCaptcha) {
      encerrar({ codigo: 'MT_CAPTCHA_PRESENTE' });
      return false;
    }
    const esperado = {
      origem, tipoDoctSele: plano.tipo === 'CPF' ? '1' : '2', numrDoctFinal: plano.documento,
    };
    // A tela de vigente envia apenas ocultos. O tipo e o alvo continuam vinculados ao pedido.
    const entradaConfere = origem !== '76' || (
      campos.getAll('tipoDocumento').length === 1 && campos.get('tipoDocumento') === plano.tipo
      && campos.getAll('numeroDocumento').length === 1
      && normalizarMt(campos.get('numeroDocumento')) === plano.documento
    );
    if (!entradaConfere || !Object.entries(esperado).every(([chave, valor]) =>
      campos.getAll(chave).length === 1 && campos.get(chave) === valor)) {
      encerrar({ codigo: 'MT_PEDIDO_DIVERGENTE' });
      return false;
    }

    origemAutorizada = null;
    gravandoEnvio = true;
    try {
      await marcarEnvio(origem);
      if (resultado) return false;
      posts++;
      return true;
    } finally {
      gravandoEnvio = false;
    }
  }

  async function tratar(e) {
    const id = { requestId: e.requestId };
    let comando = 'Fetch.continueRequest';
    try {
      const url = new URL(e.request.url);
      const servlet = url.origin + url.pathname === SERVLET_MT;
      const principal = e.frameId === frame && e.resourceType === 'Document';
      if (e.responseStatusCode === undefined && e.responseErrorReason === undefined) {
        if (principal && !servlet) {
          encerrar({ codigo: /\/auth\/captcha|recaptcha|turnstile/i.test(url.pathname)
            ? 'MT_CAPTCHA_PRESENTE' : 'MT_NAVEGACAO_FORA_CONTRATO' });
          comando = 'Fetch.failRequest';
        } else if (!['GET', 'HEAD'].includes(e.request.method) && !await permitirPost(e)) {
          if (/\/auth\/captcha|\/recaptcha\/|\/turnstile\//i.test(url.pathname)) {
            encerrar({ codigo: 'MT_CAPTCHA_PRESENTE' });
          }
          if (servlet && !resultado) {
            encerrar({ codigo: (gravandoEnvio || posts > 0) ? 'MT_ENVIO_REPETIDO_BLOQUEADO' : 'MT_ENVIO_NAO_AUTORIZADO' });
          }
          comando = 'Fetch.failRequest';
        }
      } else if (principal && servlet && !resultado) {
        if (e.responseErrorReason && posts > 0) {
          encerrar({ codigo: 'MT_CAPTURA_INTERROMPIDA' });
        } else if ([403, 429].includes(e.responseStatusCode)) {
          encerrar({ codigo: 'MT_SEFAZ_SEGURA' });
        } else if (posts > 0 && e.responseStatusCode >= 200 && e.responseStatusCode < 300) {
          const tipo = e.responseHeaders?.find(h => h.name.toLowerCase() === 'content-type')?.value ?? '';
          const tamanho = Number(e.responseHeaders?.find(h => h.name.toLowerCase() === 'content-length')?.value ?? 0);
          if (/^application\/(?:pdf|octet-stream)\b/i.test(tipo)) {
            if (tamanho > LIMITE_PDF_MT) {
              encerrar({ codigo: 'MT_PDF_INVALIDO' });
              comando = 'Fetch.failRequest';
            } else {
              const r = await cdp.send('Fetch.getResponseBody', id);
              const pdf = Buffer.from(r.body, r.base64Encoded ? 'base64' : 'utf8');
              encerrar(pdf.length <= LIMITE_PDF_MT && pdf.subarray(0, 5).toString() === '%PDF-'
                ? { pdf } : { codigo: 'MT_PDF_INVALIDO' });
            }
          }
        }
      }
    } catch {
      encerrar({ codigo: 'MT_CAPTURA_INTERROMPIDA' });
      comando = 'Fetch.failRequest';
    }
    await cdp.send(comando, comando === 'Fetch.failRequest' ? { ...id, errorReason: 'Aborted' } : id).catch(() => {});
  }

  cdp.on('Fetch.requestPaused', tratar);
  await cdp.send('Fetch.enable', { patterns: [
    { urlPattern: '*', requestStage: 'Request' },
    { urlPattern: SERVLET_MT + '*', requestStage: 'Response', resourceType: 'Document' },
  ] });
  return {
    autorizar(origem) {
      if (resultado || origemAutorizada || gravandoEnvio) return false;
      if (!((posts === 0 && origem === '76') || (posts === 1 && origem === '62'))) return false;
      origemAutorizada = origem;
      return true;
    },
    interromper: codigo => encerrar({ codigo }),
    resultado: () => resultado,
    posts: () => posts,
  };
}
