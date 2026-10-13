/**
 * Roda DENTRO da página (`page.evaluate(extrairControles)`): o mapa dos controles de um formulário
 * WebForms — formulários, campos, listas com as opções, botões, links de ação e as pistas de AJAX dos
 * scripts. Serve para MEDIR a tela de pedido da certidão antes de escrever o pedido próprio (F4).
 * Campo oculto longo (viewstate) sai sem valor: só o tamanho. Não pode referenciar nada de fora.
 */
export function extrairControles() {
  const limpo = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();
  const valor = (el) => {
    const v = el.getAttribute('value') ?? '';
    return el.type === 'hidden' && v.length > 60 ? `<${v.length} caracteres>` : v;
  };
  const campos = [...document.querySelectorAll('input, textarea')].map((el) => ({
    tag: el.tagName.toLowerCase(),
    type: el.getAttribute('type'),
    id: el.id || null,
    name: el.getAttribute('name'),
    value: valor(el),
    disabled: el.disabled,
    rotulo: limpo(el.labels?.[0]?.textContent ?? el.getAttribute('placeholder')).slice(0, 80) || null,
  }));
  const listas = [...document.querySelectorAll('select')].map((el) => ({
    id: el.id || null,
    name: el.getAttribute('name'),
    disabled: el.disabled,
    onchange: el.getAttribute('onchange'),
    total: el.options.length,
    opcoes: [...el.options].slice(0, 40).map((o) => [o.value, limpo(o.textContent), o.selected]),
  }));
  const botoes = [...document.querySelectorAll('button, input[type=submit], input[type=button], input[type=image]')]
    .map((el) => ({ id: el.id || null, name: el.getAttribute('name'), texto: limpo(el.textContent || el.value),
      onclick: el.getAttribute('onclick') }));
  const links = [...document.querySelectorAll('a[href], a[onclick]')]
    .map((el) => ({ texto: limpo(el.textContent).slice(0, 80), href: el.getAttribute('href'), onclick: el.getAttribute('onclick') }))
    .filter((l) => /\.aspx|javascript:|__doPostBack/i.test(`${l.href ?? ''} ${l.onclick ?? ''}`))
    .slice(0, 120);
  const inline = [...document.querySelectorAll('script:not([src])')].map((s) => s.textContent).join('\n');
  const unicos = (re) => [...new Set([...inline.matchAll(re)].map((m) => m[0]))].slice(0, 80);
  return {
    url: location.href,
    titulo: limpo(document.title),
    formularios: [...document.forms].map((f) => ({ id: f.id || null, action: f.getAttribute('action'), method: f.method })),
    campos,
    listas,
    botoes,
    links,
    scripts: [...document.querySelectorAll('script[src]')].map((s) => s.getAttribute('src')),
    ajax: unicos(/[\w.]+,[\w.]+\.ashx[^'"\s]*|\w+\.aspx\/\w+|_method=\w+/g),
    funcoes: unicos(/function\s+\w+\s*\(/g),
    textos: limpo(document.body?.innerText).slice(0, 4000),
  };
}
