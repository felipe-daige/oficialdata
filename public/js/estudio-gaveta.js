"use strict";

// O catálogo vive numa árvore isolada. O pedido fica fora dela para continuar entre abas.
(() => {
  const passos = ["Escolher", "Consultando", "Resultado"];
  const passo = p => `<li><span class="tr"><i></i></span>${p}</li>`;
  const folha = matchMedia("(max-width: 760px)");
  const calmo = matchMedia("(prefers-reduced-motion: reduce)");
  let sequencia = 0;

  function criar(el = document.createElement("dialog")) {
    el.classList.add("gaveta");
    const tituloId = el.getAttribute("aria-labelledby") || "tituloGaveta" + ++sequencia;
    el.setAttribute("aria-labelledby", tituloId);
    const buscar = (seletor) => el.querySelector(seletor);
    let devolverFoco, destino, coluna, saida, arrasto, iniciouFora, trocando = false;
    function origemAtual() {
      let gatilho = el.getRootNode().activeElement || document.activeElement;
      while (gatilho?.shadowRoot?.activeElement) gatilho = gatilho.shadowRoot.activeElement;
      // A atualização da cota pode ter recriado o botão do catálogo.
      const raiz = gatilho?.getRootNode();
      const acao = gatilho?.dataset?.a;
      const grupo = gatilho?.closest("#cart, #bottom")?.id;
      return () => gatilho?.isConnected || !acao ? gatilho :
        raiz.querySelector((grupo ? "#" + grupo + " " : "") + `[data-a="${CSS.escape(acao)}"]`);
    }
    // Justificar só entra na barra quando o pedido precisa do motivo. As outras etapas mantêm os números.
    function justificar(sim) {
      const lista = buscar(".etapas");
      if ((lista.children.length > passos.length) === !!sim) return;
      if (sim) lista.firstElementChild.insertAdjacentHTML("afterend", passo("Justificar"));
      else lista.children[1].remove();
    }
    // n: 0 a 2 pela lista de passos, ou "justificar".
    function etapa(n) {
      if (el.dataset.tamanho !== "largo") n = null;
      const lista = buscar(".etapas");
      const itens = [...lista.children];
      const atual = n === "justificar" ? 1 : n > 0 ? n + itens.length - passos.length : n;
      lista.hidden = !itens[atual];
      itens.forEach((item, i) => {
        item.classList.toggle("feito", i < atual || atual === itens.length - 1);
        if (i === atual) item.setAttribute("aria-current", "step");
        else item.removeAttribute("aria-current");
      });
      buscar(".gavetaAviso").textContent = itens[atual] ? `Etapa ${atual + 1} de ${itens.length}, ${itens[atual].textContent}` : "";
    }
    // Etapas de outro fluxo, como Quem, Justificar e Conferir, na mesma barra. Vale até a próxima tela.
    function etapasDe(nomes, atual) {
      const lista = buscar(".etapas");
      lista.innerHTML = nomes.map(passo).join("");
      lista.dataset.proprias = "";
      lista.hidden = false;
      [...lista.children].forEach((item, i) => {
        item.classList.toggle("feito", i < atual || nomes[atual] === "Pronto");
        if (i === atual) item.setAttribute("aria-current", "step");
      });
      buscar(".gavetaAviso").textContent = `Etapa ${atual + 1} de ${nomes.length}, ${nomes[atual]}`;
    }
    function voltarPara(acao) {
      const botao = buscar('[data-a="back"]');
      botao.hidden = !acao;
      botao.onclick = (e) => { e.stopPropagation(); acao?.(); };
    }
    const esperando = () => !!buscar(".corpo [data-espera]");
    function corpo(node) {
      const caixa = buscar(".corpo");
      // O que chega depois da espera acende no lugar, sem deslizar outra vez. Uma espera no lugar de outra só continua.
      const antes = esperando();
      const ainda = !!node.querySelector?.("[data-espera]") || !!node.matches?.("[data-espera]");
      el.toggleAttribute("data-chegou", antes && !ainda);
      el.toggleAttribute("data-continua", antes && ainda);
      caixa.replaceChildren(node);
      caixa.scrollTop = 0;
    }
    function pe(node) {
      const rodape = buscar(".pe");
      rodape.replaceChildren(...(node ? [node] : []));
      rodape.hidden = !rodape.hasChildNodes();
    }
    function apoio(texto) {
      buscar(".kick").textContent = texto || "";
    }
    function atualizar({ etapa: n, apoio: subtitulo, corpo: conteudo, pe: rodape }) {
      if (subtitulo !== undefined) apoio(subtitulo);
      corpo(conteudo);
      pe(rodape);
      etapa(n);
      if (n > 0) voltarPara(null);
      buscar("h2").focus({ preventScroll: true });
    }
    function abrir({ titulo, apoio, selo, etapa: n = null, corpo: conteudo, pe: rodape, voltar, comMotivo = false,
      tamanho = "largo", espera = false, aoLado = destino, modo = aoLado ? "preso" : "flutuante", origem }) {
      // A tela pronta entra na gaveta que já mostrava a espera dela: o selo, o título e os botões ficam.
      const continua = el.open && !saida && esperando();
      clearTimeout(saida);
      saida = null;
      el.classList.remove("sai");
      el.style.removeProperty("--arrasto");
      el.dataset.tamanho = ["menor", "medio"].includes(tamanho) ? tamanho : "largo";
      if (!el.open) {
        devolverFoco = origem ? () => origem : origemAtual();
        if (modo === "preso") {
          coluna = aoLado || document.querySelector("body > main");
          coluna.classList.add("comGaveta");
          coluna.append(el);
        } else if (!el.isConnected) document.body.append(el);
        el.dataset.modo = modo;
        // Quem troca de conteúdo fecha e abre no mesmo instante: a gaveta já está no lugar, sem deslizar de novo.
        el.toggleAttribute("data-troca", trocando);
      }
      if (!continua) el.innerHTML = `
        <div class="alca" aria-hidden="true"></div>
        <div class="gt dtop">
          <button type="button" class="round" aria-label="Voltar" data-a="back">←</button>
          <div class="selo" aria-hidden="true"></div>
          <div class="titulos"><div class="kick"></div><h2 tabindex="-1" autofocus></h2></div>
          <button type="button" class="round" aria-label="Fechar Painel" data-a="close">×</button>
        </div>
        <ol class="etapas" aria-label="Etapas da Consulta">
          ${passos.map(passo).join("")}
        </ol>
        <span class="gavetaAviso" aria-live="polite" aria-atomic="true"></span>
        <div class="corpo dbody"></div><div class="pe dfoot"></div>`;
      const barra = buscar(".etapas");
      if ("proprias" in barra.dataset) {
        delete barra.dataset.proprias;
        barra.innerHTML = passos.map(passo).join("");
      }
      const cabecalho = buscar("h2");
      cabecalho.id = tituloId;
      // Sem título ou selo na espera, o lugar deles fica em barras. Nada provisório aparece para trocar depois.
      if (titulo == null) cabecalho.innerHTML = '<span class="es-leitor">Carregando</span>' + esqueletoEstudio.barra(190, 18);
      else cabecalho.textContent = titulo;
      el.toggleAttribute("data-sem-titulo", titulo == null);
      const marca = document.createElement("div");
      // O nome vira o ícone em relevo. Avatar e marca de órgão chegam prontos.
      if (typeof selo === "string") marca.innerHTML = categoriasEstudio.icone(selo);
      else if (selo) marca.append(selo);
      else if (espera) marca.innerHTML = esqueletoEstudio.caixa("100%", "100%", 16);
      if (marca.innerHTML !== buscar(".selo").innerHTML) buscar(".selo").replaceChildren(...marca.childNodes);
      voltarPara(voltar);
      justificar(comMotivo);
      buscar('[data-a="close"]').onclick = (e) => { e.stopPropagation(); fechar(); };
      if (!el.open) {
        if (coluna) el.show();
        else el.showModal();
      }
      atualizar({ etapa: n, apoio: apoio || "", corpo: conteudo || "", pe: rodape });
      if (espera && !apoio && (titulo == null || apoio === null)) buscar(".kick").innerHTML = esqueletoEstudio.barra(96, 11);
      return painel;
    }
    // A gaveta abre no clique com o esqueleto único. Devolve a espera: enquanto ela
    // estiver em vigor, a resposta ainda interessa. O título e o selo só vêm se já forem os finais.
    function esperar({ nome, categorias, leitura, ...opcoes } = {}) {
      const molde = document.createElement("template");
      molde.innerHTML = (categorias ? esqueletoEstudio.categorias(nome) : esqueletoEstudio.naGaveta(nome)) + esqueletoEstudio.peGaveta();
      const [espera, rodape] = molde.content.children;
      if (leitura === "escolhaCredito") {
        const { repetir, linha, caixa, barra } = esqueletoEstudio;
        espera.replaceChildren(espera.firstElementChild);
        espera.insertAdjacentHTML("beforeend", repetir(4, () => linha(
          caixa(24, 24) + caixa(48, 48) + '<span class="es-texto">' + barra("85%", 16) + barra("70%", 14) + "</span>" + caixa(68, 28, 999),
          "es-credito-escolha")));
      }
      if (leitura === "credito" || leitura === "creditoCompleto" || leitura === "dividas") {
        espera.replaceChildren(espera.firstElementChild);
        espera.insertAdjacentHTML("beforeend", creditoEstudio.esqueleto(3, leitura !== "dividas", leitura === "creditoCompleto"));
      }
      abrir({ ...opcoes, espera: true, corpo: espera, pe: opcoes.pe === undefined ? rodape : opcoes.pe });
      return espera;
    }
    const vigente = (node) => !!node?.isConnected && el.open && !el.classList.contains("sai");
    // O erro ocupa o lugar da espera e a gaveta continua aberta.
    function falhar(espera, mensagem, tentar) {
      if (!vigente(espera)) return;
      espera.classList.remove("esqueletoGaveta");
      espera.removeAttribute("aria-busy");
      espera.removeAttribute("data-espera");
      // O aviso de erro é anunciado ao leitor de tela.
      const aviso = document.createElement("p");
      aviso.setAttribute("role", "alert");
      aviso.textContent = mensagem;
      espera.replaceChildren(aviso);
      if (el.hasAttribute("data-sem-titulo")) {
        el.removeAttribute("data-sem-titulo");
        buscar("h2").textContent = "Não Foi Possível Abrir";
      }
      if (buscar(".kick > .es-barra")) apoio("");
      if (buscar(".selo > .es-caixa")) buscar(".selo").replaceChildren();
      const botao = tentar && document.createElement("button");
      if (botao) {
        botao.type = "button";
        botao.className = "odBotao grande";
        botao.textContent = "Tentar de Novo";
        botao.onclick = tentar;
      }
      pe(botao);
    }
    // Para quem preenche o próprio corpo, sem chamar abrir de novo.
    function chegar() {
      el.removeAttribute("data-continua");
      el.setAttribute("data-chegou", "");
    }
    // A mesma gaveta recebe a consulta e os detalhes da tela. Na troca
    // imediata, o lote anterior precisa voltar à pílula antes de abrir o próximo.
    function dispensar() {
      if (!el.open) return;
      el.close();
      limpar();
      trocando = true;
      queueMicrotask(() => { trocando = false; });
    }
    function fixar(host) {
      if (destino === host) return;
      dispensar();
      destino = host;
    }
    function limpar() {
      if (!el.firstChild) return;
      clearTimeout(saida);
      saida = arrasto = null;
      coluna?.classList.remove("comGaveta");
      const preso = !!coluna;
      coluna = null;
      el.classList.remove("sai");
      el.replaceChildren();
      devolverFoco?.()?.focus({ preventScroll: true });
      devolverFoco = null;
      el.dispatchEvent(new CustomEvent("gaveta:fechada", { bubbles: true, composed: true }));
      if (preso && !el.open) el.remove();
    }
    function fechar() {
      if (!el.open || saida) return;
      if (calmo.matches) return el.close();
      el.classList.add("sai");
      saida = setTimeout(() => el.close(), 180);
    }
    el.addEventListener("close", () => { if (!el.open) limpar(); });
    el.addEventListener("cancel", (e) => { e.preventDefault(); fechar(); });
    el.addEventListener("keydown", (e) => {
      if (coluna && e.key === "Escape") fechar();
    });
    function fora(e) {
      if (e.target !== el || coluna) return false;
      const r = el.getBoundingClientRect();
      return e.clientX < r.left || e.clientX >= r.right || e.clientY < r.top || e.clientY >= r.bottom;
    }
    el.addEventListener("click", (e) => {
      if (iniciouFora && fora(e)) fechar();
      iniciouFora = false;
    });
    el.addEventListener("pointerdown", (e) => {
      iniciouFora = fora(e);
      if (!folha.matches || !e.isPrimary || e.button || !e.target.closest(".alca")) return;
      arrasto = { inicio: e.clientY, y: e.clientY, t: e.timeStamp, id: e.pointerId };
      el.setPointerCapture(e.pointerId);
    });
    el.addEventListener("pointermove", (e) => {
      if (arrasto?.id !== e.pointerId) return;
      arrasto.dy = Math.max(0, e.clientY - arrasto.inicio);
      arrasto.velocidade = (e.clientY - arrasto.y) / Math.max(1, e.timeStamp - arrasto.t);
      arrasto.y = e.clientY;
      arrasto.t = e.timeStamp;
      if (!calmo.matches) el.style.setProperty("--arrasto", arrasto.dy + "px");
    });
    el.addEventListener("lostpointercapture", (e) => {
      if (arrasto?.id !== e.pointerId) return;
      const { dy, velocidade } = arrasto;
      arrasto = null;
      if (dy > 90 || (dy > 30 && velocidade > 0.5)) fechar();
      else el.style.removeProperty("--arrasto");
    });
    el.addEventListener("pointercancel", () => {
      arrasto = null;
      el.style.removeProperty("--arrasto");
    });
    const painel = { el, abrir, esperar, vigente, falhar, chegar, atualizar, apoio, etapa, etapasDe, justificar, voltarPara, corpo, pe, fechar, fixar, dispensar };
    return painel;
  }
  window.EstudioGaveta = { criar, ...criar() };
})();
