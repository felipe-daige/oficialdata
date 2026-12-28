"use strict";

function criarRodapeEstudio(tag, classe, conteudo) {
  const el = document.createElement(tag);
  if (classe) el.className = classe;
  if (conteudo != null) el.append(conteudo);
  return el;
}

// Barra fina da cota principal da escolha (24/12/2026): "Consultas Depois Desta" à esquerda e
// "19 de 75 Usadas" à direita. Os números chegam prontos (`consumoDepoisEstudio`).
window.barraConsumoEstudio = function ({ rotulo, valor, usado, limite }) {
  const criar = criarRodapeEstudio;
  const caixa = criar("div", "precoConsumo" + (usado * 5 >= limite * 4 ? " precoConsumoFim" : ""));
  const topo = criar("div", "precoConsumoTopo");
  topo.append(criar("span", "", rotulo), criar("b", "", valor));
  const barra = criar("span", "precoConsumoBarra", criar("i"));
  barra.setAttribute("role", "progressbar");
  barra.setAttribute("aria-label", rotulo + ", " + valor);
  barra.setAttribute("aria-valuemin", "0");
  barra.setAttribute("aria-valuemax", String(limite));
  barra.setAttribute("aria-valuenow", String(Math.min(usado, limite)));
  barra.firstChild.style.width = Math.max(0, Math.min(100, 100 * usado / limite)) + "%";
  caixa.append(topo, barra);
  return caixa;
};

// Recebe textos e ações prontas. O chamador conserva o botão, a validação e o envio.
// Uso: gaveta.pe(rodapePrecoEstudio({ campos: [{ rotulo, valor }], principal: botao })).
// consumo: a barra da cota da escolha, em cima dos campos.
window.rodapePrecoEstudio = function ({ campos = [], aviso, principal, secundaria, consumo }) {
  const criar = criarRodapeEstudio;

  function barra({ livres, limite, uso, ocupado, descricao }) {
    const parte = Math.max(0, Math.min(livres, uso ?? 0));
    const faixa = criar("span", "precoBarra");
    faixa.setAttribute("role", "img");
    faixa.setAttribute("aria-label", descricao || "Este pedido usa " + parte + " de " + livres + " disponíveis");
    const preenchido = ocupado == null ? livres : Math.min(ocupado + parte, limite);
    faixa.style.setProperty("--livres", (100 * Math.min(preenchido, limite) / limite) + "%");
    faixa.style.setProperty("--pedido", parte ? "max(4px, " + (100 * parte / limite) + "%)" : "0%");
    return faixa;
  }

  const rodape = criar("div", "rodapePreco");
  const faixa = criar("div", "precoFaixa");
  faixa.setAttribute("role", "status");
  if (aviso) {
    faixa.classList.add("precoAviso");
    faixa.append(criar("strong", "", aviso.titulo), criar("span", "", aviso.detalhe));
  } else if (campos.length) {
    if (consumo?.limite > 0) faixa.append(window.barraConsumoEstudio(consumo));
    const dados = criar("dl", "precoDados");
    for (const { rotulo, valor, cota, incluido } of campos.slice(0, 2)) {
      const campo = criar("div");
      const dado = criar("dd", incluido ? "precoIncluido" : "", valor);
      dado.title = valor;
      campo.append(criar("dt", "", rotulo), dado);
      if (cota?.limite > 0) campo.append(barra(cota));
      dados.append(campo);
    }
    faixa.append(dados);
  }
  principal.classList.add("odBotao", "principal", "precoPrincipal");
  if (faixa.hasChildNodes()) rodape.append(faixa);
  rodape.append(principal);
  if (secundaria) {
    secundaria.classList.add("odLink", "precoAlternativa");
    rodape.append(secundaria);
  }
  return rodape;
};
