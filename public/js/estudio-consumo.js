"use strict";

// Selo de consumo do Estúdio (24/12/2026): uma só pílula para o que a conta gasta. Os números
// vêm do servidor (medidor da barra lateral e cotação). A tela só mostra, nunca conta.
(function () {
    const esc = v => String(v).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
    const numero = n => Number(n).toLocaleString("pt-BR");
    const reais = v => Number(v).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const svg = corpo => '<svg viewBox="0 0 24 24" aria-hidden="true">' + corpo + "</svg>";
    const icones = {
        infinito: svg('<path d="M12 12c-2-2.67-4-4-6-4a4 4 0 1 0 0 8c2 0 4-1.33 6-4Zm0 0c2 2.67 4 4 6 4a4 4 0 0 0 0-8c-2 0-4 1.33-6 4Z"/>'),
        relogio: svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
        moeda: svg('<circle cx="8" cy="8" r="6"/><path d="M18.09 10.37A6 6 0 1 1 10.34 18"/><path d="M7 6h1v4"/>'),
    };
    function anel(livres, limite) {
        const parte = limite > 0 ? Math.max(0, Math.min(100, Math.round(100 * livres / limite))) : 0;
        return '<svg class="seloAnel" viewBox="0 0 20 20" aria-hidden="true"><circle cx="10" cy="10" r="7"/>'
            + '<circle cx="10" cy="10" r="7" pathLength="100" stroke-dasharray="' + parte + ' 100" transform="rotate(-90 10 10)"/></svg>';
    }
    // O mesmo período da barra lateral (franquia-consumo): especiais contam no mês.
    const periodo = cota => cota?.diaria ? "Hoje" : cota?.trial ? "no Teste" : cota?.eixo === "especiais" ? "no Mês" : "no Ciclo";
    const fim = (livres, limite) => limite > 0 && livres * 5 <= limite;

    /**
     * tipo: gratis (com limite), ilimitado, cota, cartorio (cartório na cota), pago.
     * gratis e cota pedem livres e limite; pago pede valor (a_partir para o valor mínimo).
     * curto: só o ícone e a palavra, para as linhas de lista.
     */
    window.seloConsumoEstudio = function (estado, { curto = false } = {}) {
        const { tipo, livres = 0, limite = 0 } = estado;
        let classe = "", icone, palavra, apoio = "";
        if (tipo === "pago") {
            classe = " seloPago" + (estado.a_partir ? " seloLongo" : "");
            icone = icones.moeda;
            palavra = (estado.a_partir ? "A Partir de " : "") + reais(estado.valor);
        } else if (tipo === "ilimitado") {
            icone = icones.infinito;
            palavra = "Grátis";
            apoio = "Ilimitado";
        } else if (tipo === "gratis" && livres <= 0) {
            classe = " seloAcabou";
            icone = icones.relogio;
            palavra = curto ? "Volta Amanhã" : "Grátis Volta Amanhã";
        } else {
            classe = fim(livres, limite) ? " seloFim" : "";
            icone = anel(livres, limite);
            palavra = tipo === "gratis" ? "Grátis" : tipo === "cartorio" ? "Cartório na Cota" : "Na Cota";
            apoio = numero(livres) + " de " + numero(limite) + " " + (tipo === "gratis" ? "Hoje" : periodo(estado));
        }
        const extra = curto || !apoio ? "" : '<span class="seloDivisor"></span><span class="seloApoio">' + esc(apoio) + "</span>";
        return '<span class="seloConsumo' + classe + '">' + icone + '<span class="seloPalavra">' + esc(palavra) + "</span>" + extra + "</span>";
    };

    // As grátis do dia vêm do medidor da barra. Sem os atributos, a conta não tem limite.
    window.gratisEstudio = function () {
        const plano = document.querySelector(".studioPlan[data-gratis-limite]");
        return plano ? { livres: Number(plano.dataset.gratisLivres), limite: Number(plano.dataset.gratisLimite) } : null;
    };

    // A cota de um eixo, lida no mesmo medidor.
    window.cotaEstudio = function (eixo = "consultas") {
        const linha = document.querySelector('.studioPlan [data-franquia="' + eixo + '"]');
        return linha ? {
            eixo, restante: Number(linha.dataset.livres), limite: Number(linha.dataset.limite),
            diaria: linha.hasAttribute("data-diaria"),
        } : null;
    };

    function seloGratis(curto) {
        const gratis = window.gratisEstudio();
        return window.seloConsumoEstudio(gratis ? { tipo: "gratis", livres: gratis.livres, limite: gratis.limite } : { tipo: "ilimitado" }, { curto });
    }

    /**
     * Selo curto da linha de uma fonte. coberta: a cota paga esta linha. valor: o preço que a
     * cotação devolveu (ou o do catálogo). Sem valor conhecido, devolve "" e a linha mostra o texto.
     * exato: o valor veio da cotação. No cartório na cota só ele vale, porque o preço do catálogo
     * ainda soma a parte que a cota dispensa.
     */
    window.seloFonteEstudio = function (fonte, { coberta = !!(fonte.cota && !fonte.cota.cheia), valor = fonte.valor, minimo = fonte.minimo, exato = false } = {}) {
        const cota = fonte.cota;
        const naCota = () => window.seloConsumoEstudio({ tipo: "cota", ...cota, livres: cota.restante }, { curto: true });
        if (coberta && cota?.cartorio) {
            // A cota dispensa a nossa parte. O preço ao lado é só o do cartório.
            if (!exato || !(Number(valor) > 0)) return naCota();
            return '<span class="seloPar">' + naCota() + window.seloConsumoEstudio({ tipo: "pago", valor }) + "</span>";
        }
        if (coberta && cota) return naCota();
        if (valor === 0) return seloGratis(true);
        if (valor == null || !Number.isFinite(Number(valor))) return "";
        // Antes de saber o cartório, o preço dele é sempre o mínimo.
        return window.seloConsumoEstudio({ tipo: "pago", valor, a_partir: minimo || (!!cota?.cartorio && !exato) }, { curto: true });
    };

    /** Faixa do topo das gavetas: o número aparece aqui uma vez. cartorio: há cartório na escolha. */
    window.faixaConsumoEstudio = function ({ cartorio = false } = {}) {
        const gratis = window.gratisEstudio();
        const cota = window.cotaEstudio("consultas");
        const atos = cartorio ? window.cotaEstudio("cartorio") : null;
        const planos = '<a href="/app/planos?estudio=1">' + (gratis && gratis.livres <= 0 ? "Assinar para Ilimitado" : "Assinar") + "</a>";
        let html;
        if (cota?.limite > 0) {
            html = window.seloConsumoEstudio({ tipo: "cota", ...cota, livres: cota.restante })
                + (atos?.limite > 0 ? window.seloConsumoEstudio({ tipo: "cartorio", ...atos, livres: atos.restante })
                    : seloGratis(true));
        } else {
            html = seloGratis(false) + (gratis ? planos : "");
        }
        return '<div class="faixaConsumo">' + html + "</div>";
    };

    /**
     * A linha do rodapé, já com o que está escolhido. cota e uso vêm da cotação do servidor;
     * sobram, da conta das grátis que o servidor devolve na cotação de uma escolha só grátis.
     */
    window.notaConsumoEstudio = function ({ cota, uso = 0, sobram, cartorio = false } = {}) {
        if (cartorio) return "O Valor Inclui o que o Cartório Cobra";
        if (cota?.limite > 0 && Number.isInteger(cota.restante) && !cota.cartorio) {
            const quando = { Hoje: "Hoje", "no Teste": "do Teste", "no Mês": "do Mês", "no Ciclo": "do Ciclo" }[periodo(cota)];
            return "Sobram " + numero(Math.max(0, cota.restante - (uso || 0))) + " de " + numero(cota.limite) + " na Cota " + quando;
        }
        const gratis = window.gratisEstudio();
        if (!gratis) return "";
        return "Sobram " + numero(Math.max(0, sobram ?? gratis.livres)) + " de " + numero(gratis.limite) + " Grátis Hoje";
    };
})();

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

    function atualizar({ cotas = [], saldo: reais, relogio, gratis } = {}) {
        if (relogio) relogioCotaEstudio.sincronizar(relogio);
        if (gratis !== undefined) {
            if (gratis) Object.assign(plano.dataset, { gratisLivres: gratis.livres, gratisLimite: gratis.limite });
            else ["data-gratis-livres", "data-gratis-limite"].forEach(a => plano.removeAttribute(a));
        }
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
