"use strict";

// Uma linha por eixo já autorizado na variante Estúdio de franquia-consumo.
window.iniciarConsumoEstudio = function (rail, menu) {
    const plano = rail.querySelector(".studioPlan");
    if (!plano) return;
    const link = plano.querySelector(".studioPlanLink");
    const botao = plano.querySelector("#studioTypes");
    const painel = plano.querySelector("#studioDetails");
    const aviso = plano.querySelector(".studioLimit");
    const saldo = plano.querySelector(".studioBalance b");
    const linhas = [...plano.querySelectorAll("[data-franquia]")];
    const consultas = linhas.find(l => l.dataset.franquia === "consultas");
    const anel = link.querySelector(".studioRing");
    const numero = n => n.toLocaleString("pt-BR");
    const aberto = () => painel && !painel.hidden;
    const hora = (linha, renova) => relogioCotaEstudio({ diaria: linha.hasAttribute("data-diaria") }, renova);
    const percentual = (livres, limite) => limite ? Math.max(0, Math.min(100, 100 * livres / limite)) : 0;
    let leitura, expandida = false;

    if (anel) menu.append(anel.cloneNode(true));
    function caber() {
        if (aberto()) painel.style.setProperty("--espaco", Math.max(0, plano.getBoundingClientRect().top - 16) + "px");
    }

    function resumo() {
        const nome = link.querySelector(".studioPlanName").textContent;
        const baixas = linhas.filter(l => l.classList.contains("studioQuotaLow")).length;
        const total = linhas.reduce((s, l) => s + Number(l.dataset.livres), 0);
        const limite = linhas.reduce((s, l) => s + Number(l.dataset.limite), 0);
        const fim = baixas ? ", " + baixas + " no Fim" : "";
        const unidades = limite ? numero(total) + " de " + numero(limite) + " livres no plano, " : "";
        const descricao = nome + ", " + unidades + "saldo " + saldo.textContent + fim;
        link.setAttribute("aria-label", descricao);
        if (!botao) return;
        menu.setAttribute("aria-label", "Abrir menu, " + descricao);
        botao.querySelector("span").textContent = aberto() ? "Mostrar Menos" : "Ver por Tipo" + fim;
        plano.classList.toggle("studioPlanLow", baixas > 0);
        menu.classList.toggle("studioPlanLow", baixas > 0);
        plano.querySelector(".studioTotal b").textContent = numero(total);
        plano.querySelector(".studioTotal span").textContent = numero(limite);
        plano.querySelector(".studioSummary .studioTrack i").style.width = percentual(total, limite) + "%";
        for (const ring of [anel, menu.querySelector(".studioRing")]) {
            ring.querySelector(".studioRingValue").setAttribute("stroke-dasharray", percentual(total, limite) + " 100");
            const texto = ring.querySelector("text");
            texto.textContent = numero(total);
            if (texto.textContent.length > 3) {
                texto.setAttribute("textLength", "32");
                texto.setAttribute("lengthAdjust", "spacingAndGlyphs");
            } else texto.removeAttribute("textLength");
        }
        if (consultas) {
            const esgotada = Number(consultas.dataset.livres) === 0;
            const periodo = consultas.hasAttribute("data-diaria") ? "de Hoje" : "do Ciclo";
            aviso.hidden = !consultas.classList.contains("studioQuotaLow");
            aviso.querySelector("span").textContent = "Consultas " + periodo + (esgotada ? " Acabaram" : " no Fim");
            // Só os relógios visíveis ficam ativos. O elemento cuida do cancelamento.
            aviso.querySelector("od-relogio-cota")?.remove();
            consultas.querySelector("od-relogio-cota")?.remove();
            if (esgotada && expandida) aviso.append(hora(consultas, false));
            if (aberto()) consultas.append(hora(consultas, true));
        }
        caber();
    }

    function visibilidade(aberta) {
        if (expandida === aberta) return;
        expandida = aberta;
        if (!expandida && aberto()) fechar(false);
        else if (consultas?.dataset.livres === "0") resumo();
    }

    function atualizar({ cotas = [], saldo: reais, relogio } = {}) {
        if (relogio) relogioCotaEstudio.sincronizar(relogio);
        if (reais != null && Number.isFinite(Number(reais))) {
            document.body.dataset.saldo = plano.dataset.saldo = reais;
            saldo.textContent = Number(reais).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
        }
        for (const { eixo, restante, limite } of cotas) {
            const linha = linhas.find(l => l.dataset.franquia === eixo);
            if (!linha || !Number.isFinite(restante) || !Number.isFinite(limite)) continue;
            const livres = Math.max(0, restante);
            linha.dataset.livres = livres;
            linha.dataset.limite = limite;
            linha.querySelector(".studioAmount b").textContent = numero(livres);
            linha.querySelector(".studioAmount span").textContent = numero(limite);
            linha.querySelector(".studioTrack i").style.width = percentual(livres, limite) + "%";
            linha.classList.toggle("studioQuotaLow", livres * 5 <= limite);
            const teste = linha.querySelector(".studioHint");
            if (teste) teste.hidden = livres > 0;
        }
        resumo();
    }

    // A resposta de um pedido pode trazer só parte dos eixos. Complete a
    // leitura pelo mesmo medidor da barra e ignore respostas ultrapassadas.
    async function recarregar() {
        if (!plano.dataset.consumo) return;
        leitura?.abort();
        const { signal } = leitura = new AbortController();
        try {
            const resposta = await fetch(plano.dataset.consumo, { headers: { Accept: "application/json" }, cache: "no-store", signal });
            if (!resposta.ok || resposta.redirected) return;
            const dados = await resposta.json();
            if (signal.aborted || !plano.isConnected) return;
            atualizar(dados);
        } catch {
            // Preservar o último valor confirmado. A consulta já foi enviada.
        }
    }

    function fechar(foco = true) {
        if (!aberto()) return;
        painel.hidden = true;
        botao.setAttribute("aria-expanded", "false");
        resumo();
        if (foco) botao.focus({ preventScroll: true });
    }
    if (botao) {
        botao.onclick = () => {
            if (aberto()) return fechar();
            botao.setAttribute("aria-expanded", "true");
            painel.hidden = false;
            painel.scrollTop = 0;
            resumo();
        };
        window.addEventListener("resize", caber);
        plano.addEventListener("focusout", e => {
            if (e.relatedTarget?.matches(":focus-visible") && !plano.contains(e.relatedTarget)) fechar(false);
        });
    }
    document.body.dataset.saldo ??= plano.dataset.saldo;
    resumo();
    return { aberto, fechar, atualizar, recarregar, visibilidade };
};
