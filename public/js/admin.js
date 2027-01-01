"use strict";

// Admin novo: troca de tema e gavetas.
// Tema: [data-tema] alterna a classe dark no html e no body e guarda em od-admin-tema
// ("escuro" ou "claro"); o script inline do layout aplica a escolha antes da primeira pintura.
// Gavetas: dialogs .adm-gaveta renderizados no servidor. [data-abrir="<id>"] abre, [data-fechar],
// Esc e clique fora fecham. Ao carregar abre a gaveta de data-gaveta-aberta, que o layout grava na
// ordem old('_gaveta'), $gavetaAberta da página, ?gaveta=<id>. A URL só é lida aqui quando o
// atributo falta; com ele presente, ele vence.
// Ao fechar, a gaveta sai do endereço (history.replaceState): ?gaveta=<id> e as chaves de
// data-parametros (ex.: ?plano=, ?conversa=). Sem isso, o back() de um formulário de outra gaveta
// voltaria para a URL antiga, reabriria esta e, na conversa da Clara, gravaria outra leitura.
// Confirmação antes do envio: data-confirmar, no confirmar.js.
(() => {
    const raiz = document.documentElement;
    const corpo = document.body;
    const CHAVE_TEMA = "od-admin-tema";

    // A gaveta aberta trava a rolagem e a barra some. Saber antes que ela existia guarda o lugar dela.
    new ResizeObserver(() => {
        if (getComputedStyle(raiz).overflowY !== "hidden")
            raiz.style.setProperty("--com-barra", window.innerWidth > raiz.clientWidth ? "stable" : "auto");
    }).observe(raiz);

    function aplicarTema(escuro) {
        raiz.classList.toggle("dark", escuro);
        corpo.classList.toggle("dark", escuro);
        document.querySelectorAll("[data-tema]").forEach((botao) => {
            botao.setAttribute("aria-pressed", String(escuro));
        });
    }

    function trocarTema() {
        const escuro = !corpo.classList.contains("dark");
        aplicarTema(escuro);
        try {
            localStorage.setItem(CHAVE_TEMA, escuro ? "escuro" : "claro");
        } catch {
            // Sem armazenamento (aba privada restrita): o tema vale só nesta página.
        }
    }

    function abrirGaveta(id) {
        const gaveta = id ? document.getElementById(id) : null;
        if (!(gaveta instanceof HTMLDialogElement)) return null;
        if (!gaveta.open) gaveta.showModal();
        if (!gaveta.querySelector("[autofocus]")) {
            gaveta.querySelector(".adm-gaveta-topo h2")?.focus({ preventScroll: true });
        }
        return gaveta;
    }

    function foraDaCaixa(gaveta, evento) {
        const caixa = gaveta.getBoundingClientRect();
        return evento.clientX < caixa.left || evento.clientX > caixa.right
            || evento.clientY < caixa.top || evento.clientY > caixa.bottom;
    }

    // Só fecha quando o toque começa E termina no fundo: arrastar uma seleção de texto
    // para fora da gaveta não pode descartar o formulário.
    let comecouNoFundo = false;
    document.addEventListener("pointerdown", (evento) => {
        const alvo = evento.target;
        comecouNoFundo = alvo instanceof HTMLDialogElement && alvo.classList.contains("adm-gaveta")
            && foraDaCaixa(alvo, evento);
    });

    document.addEventListener("click", (evento) => {
        const alvo = evento.target;
        if (alvo instanceof HTMLDialogElement && alvo.classList.contains("adm-gaveta")) {
            if (comecouNoFundo && foraDaCaixa(alvo, evento)) alvo.close();
            comecouNoFundo = false;
            return;
        }
        if (!(alvo instanceof Element)) return;

        if (alvo.closest("[data-tema]")) {
            trocarTema();
            return;
        }
        const chaveRestrita = alvo.closest("button[data-chave-restrita]:enabled");
        if (chaveRestrita) {
            const ligada = chaveRestrita.getAttribute("aria-checked") !== "true";
            chaveRestrita.setAttribute("aria-checked", String(ligada));
            chaveRestrita.form.elements.restrita.value = Number(ligada);
            const aviso = chaveRestrita.closest(".af-campo").querySelector("[data-aviso-restrita]");
            if (aviso) aviso.hidden = ligada;
            return;
        }
        const abre = alvo.closest("[data-abrir]");
        if (abre) {
            // Link com href continua funcionando se a gaveta não estiver na página.
            if (abrirGaveta(abre.getAttribute("data-abrir"))) evento.preventDefault();
            return;
        }
        const fecha = alvo.closest("[data-fechar]");
        if (fecha) fecha.closest("dialog")?.close();
    });

    // `close` não borbulha: a escuta é na captura.
    document.addEventListener("close", (evento) => {
        const gaveta = evento.target;
        if (!(gaveta instanceof HTMLDialogElement) || !gaveta.classList.contains("adm-gaveta")) return;
        const url = new URL(location.href);
        const chaves = (gaveta.dataset.parametros || "").split(" ").filter(Boolean);
        if (url.searchParams.get("gaveta") === gaveta.id) chaves.push("gaveta");
        const antes = url.search;
        chaves.forEach((chave) => url.searchParams.delete(chave));
        if (url.search !== antes) history.replaceState(history.state, "", url.pathname + url.search + url.hash);
    }, true);

    aplicarTema(raiz.classList.contains("dark"));
    abrirGaveta(corpo.dataset.gavetaAberta || new URLSearchParams(location.search).get("gaveta"));
})();
