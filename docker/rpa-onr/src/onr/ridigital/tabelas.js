/**
 * Roda DENTRO da página (`page.evaluate(extrairTabelas)`): toda tabela, linha por linha, com o texto
 * e os atributos de cada link/botão. Genérico de propósito — quem dá sentido às colunas é o
 * `normalizarListagem()`, puro e testado sobre a fixture. Não pode referenciar nada de fora da função.
 */
export function extrairTabelas() {
  const limpo = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();
  const texto = (el) => limpo(el?.innerText ?? el?.textContent);
  const ATRIBUTOS = ['href', 'onclick', 'id', 'name', 'title', 'value', 'target'];
  const acoes = (raiz) =>
    [...raiz.querySelectorAll('a, input, button')].map((el) => ({
      tag: el.tagName.toLowerCase(),
      texto: texto(el),
      atributos: Object.fromEntries(ATRIBUTOS.map((a) => [a, el.getAttribute(a)]).filter(([, v]) => v)),
    }));
  // O número do pedido ("Nº Pedido P26100250427D") fica FORA da grade, logo acima dela.
  const contexto = (tabela) => {
    const partes = [];
    for (let el = tabela.previousElementSibling, n = 0; el && n < 6; el = el.previousElementSibling, n += 1) {
      partes.unshift(texto(el));
    }
    return limpo(partes.join(' ')).slice(-400);
  };

  return [...document.querySelectorAll('table')].map((tabela, indice) => ({
    indice,
    id: tabela.id || null,
    contexto: contexto(tabela),
    linhas: [...tabela.rows].map((tr) => ({
      celulas: [...tr.cells].map((td) => ({ texto: texto(td), acoes: acoes(td) })),
    })),
  }));
}
