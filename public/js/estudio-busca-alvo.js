import { reconhecer } from "./estudio-alvo.js";
import { abrirFicha, encontrar, esc, formatar, icone, iniciais, nome, pessoas, tipos } from "./estudio-alvo-ui.js";

export function instalarBusca(abrir) {
  const gatilho = document.getElementById("buscarNoEstudio");
  if (!gatilho) return;
  const atalho = /Mac|iPhone|iPad/i.test(navigator.platform) ? "⌘ K" : "Ctrl K";
  gatilho.innerHTML = `${icone("busca")}<span>Buscar nas Pessoas</span><kbd>${atalho}</kbd>`;
  gatilho.hidden = false;
  const dialogo = document.createElement("dialog");
  dialogo.className = "alvoBusca";
  dialogo.setAttribute("aria-label", "Buscar nas Pessoas");
  dialogo.innerHTML = `<div class="alvoCampo">${icone("busca")}
      <input id="textoBuscaAlvo" type="search" role="combobox" aria-label="Nome, CPF ou CNPJ"
        aria-expanded="true" aria-controls="listaBuscaAlvo" aria-autocomplete="list" autocomplete="off"
        placeholder="Nome, CPF ou CNPJ" autofocus maxlength="100"><kbd>${atalho}</kbd>
      <button type="button" aria-label="Fechar Busca">${icone("cross")}</button></div>
    <div id="listaBuscaAlvo" role="listbox" aria-label="Pessoas e Ações"></div>
    <div class="gavetaAviso" role="status"></div>`;
  const campo = dialogo.querySelector("input");
  const lista = dialogo.querySelector("[role=listbox]");
  const anuncio = dialogo.querySelector("[role=status]");
  let timer, versao = 0, recentes, acoes, ativo, pendente, tecla;
  const vigente = seq => dialogo.open && seq === versao;
  function selecionar(n) {
    if (!acoes.length) return;
    ativo = (n + acoes.length) % acoes.length;
    lista.querySelectorAll("[role=option]").forEach((el, i) => {
      el.setAttribute("aria-selected", String(i === ativo));
      if (i === ativo) {
        campo.setAttribute("aria-activedescendant", el.id);
        el.scrollIntoView({ block: "nearest" });
      }
    });
  }
  function executar(indice) {
    const acao = acoes[indice];
    if (!acao || pendente || !dialogo.open) return;
    dialogo.close();
    acao();
  }
  function opcao(simbolo, titulo, apoio, acao) {
    const i = acoes.push(acao) - 1;
    return `<button type="button" role="option" id="buscaOpcao${i}" data-indice="${i}" tabindex="-1" aria-selected="false">
        ${simbolo}<span><strong>${esc(titulo)}</strong>${apoio ? `<small>${esc(apoio)}</small>` : ""}</span>
        <kbd>Enter</kbd>${icone("arrow")}</button>`;
  }
  function ficha(p) {
    const tipo = p.documento.length === 11 ? "cpf" : "cnpj";
    const documento = tipos[tipo][3] + " " + formatar({ tipo, valor: p.documento });
    const rotulo = nome(p.nome);
    const avatar = rotulo ? esc(iniciais(rotulo)) : icone(tipos[tipo][2]);
    return opcao(`<span class="alvoMini">${avatar}</span>`, rotulo || documento, rotulo ? documento : "", () => abrirFicha(p.id));
  }
  function renderizar(q, alvo, itens, ultimas) {
    const doc = ["cpf", "cnpj"].includes(alvo.tipo);
    const existe = doc && encontrar(itens, alvo.valor);
    const faltou = q && !existe && (doc || !itens.length);
    const opcoes = [];
    const simbolo = chave => `<span class="alvoIcone">${icone(chave)}</span>`;
    if (faltou) {
      const descricao = doc ? tipos[alvo.tipo][3] + " " + formatar(alvo) : "Alvo";
      const abrirCom = direto => abrir({ valor: doc ? formatar(alvo) : q, direto, origem: gatilho });
      opcoes.push(opcao(simbolo("plus"), "Adicionar " + descricao, "Abrir com o dado informado", () => abrirCom(false)));
      if (doc) opcoes.push(opcao(simbolo("busca"), "Consultar Direto", "Adiciona e abre os objetivos", () => abrirCom(true)));
    }
    if (existe) opcoes.push(ficha(existe));
    for (const p of itens) if (p !== existe) opcoes.push(ficha(p));
    const outras = ultimas.filter(p => !itens.some(item => item.id === p.id));
    lista.innerHTML = `${q ? "<h3>Nas Suas Pessoas</h3>" : ""}
      ${faltou ? `<p>Nenhuma ficha ${doc ? "com este " + tipos[alvo.tipo][3] : "encontrada"}.</p>` : ""}
      ${opcoes.length ? `<div class="opcoesBusca">${opcoes.join("")}</div>` : ""}
      ${outras.length ? `<h3>Recentes</h3><div class="opcoesBusca">${outras.map(ficha).join("")}</div>` :
        !q ? "<p>Nenhuma ficha recente.</p>" : ""}`;
    anuncio.textContent = acoes.length + (acoes.length === 1 ? " opção" : " opções");
    selecionar(0);
  }
  function buscar(atraso) {
    clearTimeout(timer);
    const seq = ++versao;
    const q = campo.value.trim();
    const alvo = reconhecer(q);
    if (["cpf", "cnpj"].includes(alvo.tipo) && campo.selectionStart === campo.value.length)
      campo.value = formatar(alvo);
    ativo = -1;
    acoes = [];
    tecla = false;
    pendente = true;
    campo.removeAttribute("aria-activedescendant");
    lista.setAttribute("aria-busy", "true");
    lista.textContent = "Buscando…";
    timer = setTimeout(async () => {
      try {
        const [itens, ultimas] = await Promise.all([q ? pessoas(q) : [], recentes]);
        if (!vigente(seq)) return;
        if (!q && !ultimas) throw Error("Não foi possível carregar as fichas recentes. Digite o nome ou o documento para buscar.");
        renderizar(q, alvo, itens, ultimas || []);
        pendente = false;
        if (tecla) executar(0);
      } catch (e) {
        if (vigente(seq)) lista.textContent = e.message;
      } finally {
        if (vigente(seq)) lista.removeAttribute("aria-busy");
      }
    }, atraso);
  }
  function ajustarAltura() {
    if (dialogo.open && window.visualViewport)
      dialogo.style.setProperty("--altura-busca", window.visualViewport.height + "px");
  }
  window.visualViewport?.addEventListener("resize", ajustarAltura);
  function mostrar() {
    if (dialogo.open) return campo.focus();
    window.navegacaoEstudio.ativa?.railOpen(false);
    if (!dialogo.isConnected) document.body.append(dialogo);
    dialogo.style.setProperty("--busca-direita", Math.max(12, innerWidth - gatilho.getBoundingClientRect().right) + "px");
    campo.value = "";
    dialogo.showModal();
    ajustarAltura();
    campo.focus();
    recentes = pessoas("").catch(() => null);
    buscar(0);
  }
  dialogo.onclose = () => {
    if (dialogo.open) return;
    clearTimeout(timer);
    versao++;
    acoes = [];
    recentes = null;
    campo.value = anuncio.textContent = "";
    lista.replaceChildren();
  };
  campo.oninput = () => buscar(180);
  campo.onkeydown = e => {
    if (e.isComposing) return;
    if (e.key === "Escape") {
      e.preventDefault();
      dialogo.close();
    } else if (e.key === "Enter") {
      e.preventDefault();
      if (pendente) tecla = true;
      else executar(ativo);
    } else if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      selecionar(ativo + (e.key === "ArrowDown" ? 1 : -1));
    }
  };
  lista.onclick = e => {
    const btn = e.target.closest("[data-indice]");
    if (btn) executar(Number(btn.dataset.indice));
  };
  dialogo.querySelector("button").onclick = () => dialogo.close();
  gatilho.onclick = mostrar;
  document.addEventListener("keydown", e => {
    if (!(e.ctrlKey || e.metaKey) || e.altKey || e.shiftKey || e.key.toLowerCase() !== "k") return;
    e.preventDefault();
    if (!document.querySelector("dialog:modal") || dialogo.open) mostrar();
  });
  window.addEventListener("hashchange", () => { if (dialogo.open) dialogo.close(); });
}
