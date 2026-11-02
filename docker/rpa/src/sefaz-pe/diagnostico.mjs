/** Leitura do DOM já carregado. Não navega, preenche, submete ou lê armazenamento. */
export function observarPe(raiz = window) {
  const permitidos = new Set(['efisco.sefaz.pe.gov.br', 'atendimento.sefaz.pe.gov.br',
    'sso.acesso.gov.br', 'sso.sefaz.pe.gov.br', 'sso.transdigital.ati.pe.gov.br']);
  const publico = valor => String(valor ?? '').slice(0, 300)
    .replace(/https?:\/\/[^\s<>"']+/g, '[URL]')
    .replace(/\b\d{3}\.?\d{3}\.?\d{3}[- ]?\d{2}\b/g, '[CPF]')
    .replace(/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}[- ]?\d{2}\b/g, '[CNPJ]')
    .replace(/[\w.+-]+@[\w.-]+\.[a-z]{2,}/gi, '[EMAIL]')
    .replace(/eyJ[\w-]+\.[\w-]+\.[\w-]+/g, '[TOKEN]');
  const endereco = valor => {
    try {
      const u = new URL(valor);
      return permitidos.has(u.hostname) ? u.origin + u.pathname
        .replace(/;[^/]*/g, ';[REMOVIDO]')
        .replace(/\/[\w-]{40,}(?=\/|$)/g, trecho =>
          trecho === '/PREmitirCertidaoNegativaNarrativaDebitoFiscal' ? trecho : '/[REMOVIDO]') : null;
    } catch { return null; }
  };
  const documentos = [];
  const vistos = new Set();
  function ler(w, nivel) {
    if (nivel > 5 || vistos.has(w)) return;
    vistos.add(w);
    let d, url;
    try { url = endereco(w.location.href); d = w.document; } catch { return; }
    if (!url || !d) return;
    const visivel = e => !!(e.getClientRects().length && w.getComputedStyle(e).visibility !== 'hidden');
    // Texto completo fica apenas na página: só marcadores conhecidos saem do navegador.
    const texto = d.body?.innerText ?? '';
    const tem = re => re.test(texto);
    const status = w.performance.getEntriesByType('navigation')[0]?.responseStatus || null;
    // O portal pode renderizar campos fora de <form> e sem o título do serviço.
    // Reconhecer só a estrutura/handlers medidos; não ler filtro, resultado ou credenciais.
    let portalNegativaContrato = false;
    if (w.location.hostname === 'atendimento.sefaz.pe.gov.br') {
      const botao = d.querySelector?.('button[ng-click="filtrar()"]');
      const entrada = [...d.querySelectorAll('input[ng-model="filtro"]')].find(visivel);
      if (botao && visivel(botao) && botao.type === 'button' && entrada) {
        const scope = w.angular?.element(botao)?.scope?.();
        portalNegativaContrato = typeof scope?.certidaoNegativa === 'function'
          && typeof scope?.filtrar === 'function'
          && /IntegracaoSefazCertidao/.test(Function.prototype.toString.call(scope.certidaoNegativa))
          && /certidaoNegativa\s*\(/.test(Function.prototype.toString.call(scope.filtrar));
      }
    }
    const marcadores = {
      portalNegativaContrato,
      erro403: status === 403 || tem(/Erro:\s*403 Forbidden/i),
      erroAplicacao: tem(/Não foi possível concluir a operação com sucesso/i),
      exigeLogin: tem(/Necessário estar logado/i),
      primeiroAcesso: tem(/Este é seu primeiro acesso/i),
      cadastro: tem(/Cadastro de Novo Contribuinte/i),
      erroLogout: /\/protocol\/openid-connect\/logout$/.test(new URL(w.location.href).pathname) &&
        tem(/Parâmetros ausentes:\s*id_token_hint/i),
      contaReconhecida: !![...d.querySelectorAll('a,button,span')].find(e =>
        visivel(e) && /^Olá,\s*\S/i.test(e.innerText?.trim() ?? '')),
      gpf: tem(/Emitir Certidão Negativa\/Narrativa de Débitos Fiscais/i),
      gcc: tem(/Emitir Certidão de Regularidade Fiscal/i),
      portalNegativa: new URL(w.location.href).hostname === 'atendimento.sefaz.pe.gov.br' &&
        [...d.querySelectorAll('h1,h2,h3')].some(e => visivel(e) && /^Certidão Negativa$/i.test(e.innerText?.trim() ?? '')),
    };
    const formularios = [...d.forms].map(f => ({
      nome: publico(f.name), metodo: f.method, action: endereco(f.action),
      campos: [...f.elements].map(e => ({
        nome: publico(e.name), id: publico(e.id), tipo: e.type,
        visivel: visivel(e), obrigatorio: !!e.required, desabilitado: !!e.disabled,
        modelo: publico(e.getAttribute?.('ng-model')),
        aoClicar: publico(e.getAttribute?.('ng-click')),
        aoMudar: publico(e.getAttribute?.('ng-change')),
        // Opções publicadas de SELECT são contrato, não o valor selecionado/digitado.
        opcoes: e.tagName === 'SELECT' ? [...(e.options ?? [])].map(o => ({
          rotulo: publico(o.textContent), codigo: /^[A-Za-z0-9_-]{0,20}$/.test(o.getAttribute('value') ?? '')
            ? o.getAttribute('value') : '[REMOVIDO]',
        })).slice(0, 40) : undefined,
        // Nenhum value, selected, placeholder ou conteúdo digitado.
      })),
    }));
    const frames = [...d.querySelectorAll('iframe,frame')].map(e => ({
      url: endereco(e.src), elemento: e,
    }));
    const r = { url, nivel, pronto: d.readyState, status, marcadores,
      codigos: [...new Set(texto.match(/ERL\d+/g) ?? [])],
      ocorrencia: texto.match(/\b\d{20,30}-Producao\b/)?.[0] ?? null,
      formularios, frames: frames.map(({ url }) => ({ url, acessivel: false })),
      recursosComErro: w.performance.getEntriesByType('resource')
        .filter(e => e.responseStatus >= 400 && endereco(e.name))
        .map(e => ({ url: endereco(e.name), status: e.responseStatus })).slice(0, 40),
      bindings: [...d.querySelectorAll('[ng-submit],[ng-click]')].filter(visivel).map(e => ({
        tag: e.tagName, id: publico(e.id),
        submit: publico(e.getAttribute?.('ng-submit')),
        click: publico(e.getAttribute?.('ng-click')),
      })).slice(0, 40),
      scripts: [...d.querySelectorAll('script[src]')].map(e => endereco(e.src)).filter(Boolean).slice(-30),
      linksPublicos: [...d.querySelectorAll('a[href]')].filter(visivel)
        .map(e => ({ texto: publico(e.innerText), url: endereco(e.href) }))
        .filter(e => e.url).slice(0, 40),
    };
    documentos.push(r);
    frames.forEach((f, i) => {
      try {
        const child = f.elemento.contentWindow;
        if (endereco(child.location.href) && child.document) {
          r.frames[i].acessivel = true;
          ler(child, nivel + 1);
        }
      } catch { /* Frame de outra origem: declarar limite, sem contornar isolamento. */ }
    });
  }
  ler(raiz, 0);
  return { documentos };
}

/** Estado funcional pertence ao serviço: uma aba gov.br antiga não anula o portal. */
export function classificarPe({ documentos = [] } = {}) {
  return documentos.map(d => {
    const m = d.marcadores ?? {};
    let estado = 'SEM_PROVA_FUNCIONAL';
    if (d.pronto && d.pronto !== 'complete') estado = 'CARREGANDO';
    if (m.contaReconhecida) estado = 'CONTA_RECONHECIDA';
    if (m.portalNegativaContrato || (m.portalNegativa
      && d.formularios?.some(f => f.campos.some(c => c.visivel && c.tipo === 'text'))))
      estado = 'FORMULARIO_PORTAL_NEGATIVA';
    if (d.pronto === 'complete' && d.url?.includes('/PREmitirCertidaoNegativaNarrativaDebitoFiscal') &&
      m.gpf && d.formularios?.some(f => f.campos.some(c => c.visivel &&
      !['button', 'submit', 'hidden'].includes(c.tipo)))) estado = 'FORMULARIO_GPF';
    if (m.gcc) estado = 'GCC_NAO_EQUIVALE_GPF';
    if (m.exigeLogin) estado = 'AGUARDANDO_LOGIN_HUMANO';
    if (m.primeiroAcesso || m.cadastro) estado = 'AGUARDANDO_CADASTRO_HUMANO';
    if (m.erroAplicacao) estado = 'ERRO_APLICACAO';
    if (m.erroLogout) estado = 'ERRO_RETORNO_LOGOUT';
    if (m.erro403 || d.codigos?.length) estado = 'ERRO_AUTENTICACAO';
    return { url: d.url, estado, emitir: false, repetirLogin: false };
  });
}

export const expressaoPe = `(${observarPe.toString()})()`;
