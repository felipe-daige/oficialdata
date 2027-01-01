"use strict";

// Consumo do Estúdio: o selo de cada linha e a barra do rodapé. O selo é a peça da plataforma
// (`seloConsumo`, public/js/consulta-cota.js). Os números vêm do servidor (medidor da barra
// lateral, catálogo e cotação). A tela só mostra, nunca conta.
(function () {
    const numero = n => Number(n).toLocaleString("pt-BR");
    const selo = (estado, opcoes) => window.seloConsumo(estado, opcoes);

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

    function seloGratis() {
        const gratis = window.gratisEstudio();
        return selo(gratis ? { tipo: "gratis", usado: gratis.limite - gratis.livres, limite: gratis.limite } : { tipo: "ilimitado" });
    }

    /**
     * Selo da linha de uma fonte, com a cota DELA: cada fonte gasta o próprio eixo. coberta: a cota
     * paga esta linha. valor: o preço que a cotação devolveu (ou o do catálogo). Sem valor
     * conhecido, devolve "" e a linha mostra o texto. exato: o valor veio da cotação. No cartório
     * na cota só ele vale, porque o preço do catálogo ainda soma a parte que a cota dispensa.
     * periodo: false onde o "Hoje" depois do contador não cabe (atalhos do Início).
     */
    window.seloFonteEstudio = function (fonte, { coberta = !!(fonte.cota && !fonte.cota.cheia), valor = fonte.valor, minimo = fonte.minimo, exato = false, periodo = true } = {}) {
        const cota = fonte.cota;
        const daCota = () => selo({ ...cota, tipo: cota.cartorio ? "cartorio" : "cota" }, { periodo });
        if (coberta && cota?.cartorio) {
            // A cota dispensa a nossa parte. O preço ao lado é só o do cartório.
            if (!exato || !(Number(valor) > 0)) return daCota();
            return window.seloParConsumo(daCota(), selo({ tipo: "pago", valor }));
        }
        if (coberta && cota) return daCota();
        if (valor === 0) return seloGratis();
        if (valor == null || !Number.isFinite(Number(valor))) return "";
        // Antes de saber o cartório, o preço dele é sempre o mínimo.
        const preco = selo({ tipo: "pago", valor, a_partir: minimo || (!!cota?.cartorio && !exato) });
        // A cota da linha acabou: o selo cinza fica, e a linha passa a mostrar o preço.
        return cota?.cheia && cota.limite > 0 ? window.seloParConsumo(daCota(), preco) : preco;
    };

    /**
     * O pingo da marca sai do círculo marcado e cai no botão que soma a escolha. Marcar um grupo
     * solta até seis, em sequência. O popover põe o pingo por cima da gaveta, que é um dialog.
     */
    window.pingoEstudio = function (origem, destino, quantos = 1) {
        if (!origem || !destino || quantos < 1 || matchMedia("(prefers-reduced-motion: reduce)").matches) return;
        const de = origem.getBoundingClientRect(), x = de.x + de.width / 2, y = de.y + de.height / 2;
        for (let n = 0; n < Math.min(quantos, 6); n++) setTimeout(() => {
            const para = destino.getBoundingClientRect();
            if (!para.width) return;
            const pingo = document.createElement("i"), inicio = x + (n && (n % 2 ? 5 : -5));
            const dx = para.x + para.width / 2 - inicio, dy = para.y + para.height / 2 - y;
            pingo.className = "odPingo";
            pingo.popover = "manual";
            pingo.style.left = inicio + "px";
            pingo.style.top = y + "px";
            document.body.append(pingo);
            pingo.showPopover();
            pingo.animate([
                { transform: "scale(.4)" },
                { transform: `translate(${dx * .35}px, ${dy * .35 - 70}px) scale(1.5)`, offset: .4 },
                { transform: `translate(${dx}px, ${dy}px) scale(.7)` },
            ], { duration: 520, easing: "cubic-bezier(.45, .05, .55, .95)" }).onfinish = () => {
                pingo.remove();
                destino.animate([{ scale: 1 }, { scale: 1.05 }, { scale: 1 }], { duration: 260 });
            };
        }, n * 75);
    };

    const nomes = {
        consultas: "Consultas", localizacao: "Localizações", credito: "Crédito", especiais: "Especiais",
        cartorio: "Cartório", certidoes: "Certidões", protesto_divida: "CADIN Nacional", processos: "Vagas",
    };

    // Um selo por eixo que a escolha gasta, com as usadas depois dela. Um eixo só diz "Na Cota";
    // vários dizem o nome de cada um. A palavra fixa mantém o contador quando a escolha fecha a cota.
    window.selosEscolhaEstudio = function (cotas, porEixo) {
        const eixos = Object.keys(porEixo).filter(eixo => porEixo[eixo] > 0);
        if (!eixos.length) return "";
        return window.seloParConsumo(...eixos.map(eixo => {
            const { peso, por_bloco, tribunais_por_consulta, ...cota } = cotas.find(c => c?.eixo === eixo);
            const usado = Number(cota.usado ?? cota.limite - cota.restante) + porEixo[eixo];
            return selo({ ...cota, usado, tipo: cota.cartorio ? "cartorio" : "cota",
                palavra: eixos.length > 1 ? nomes[eixo] || "Na Cota" : "Na Cota" }, { periodo: eixos.length === 1 });
        }));
    };

    /**
     * A barra fina do rodapé: a cota principal da escolha depois deste pedido. cota e uso vêm da
     * cotação do servidor; sobram, da conta das grátis que o servidor devolve numa escolha só grátis.
     * Sem cota e sem limite de grátis, não há barra.
     */
    window.consumoDepoisEstudio = function ({ cota, uso = 0, sobram } = {}) {
        const principal = cota?.limite > 0 ? cota : window.cotaEstudio("consultas");
        if (principal?.limite > 0) {
            const usado = Number.isFinite(Number(principal.usado)) ? Number(principal.usado)
                : Math.max(0, principal.limite - Number(principal.restante));
            const depois = Math.min(principal.limite, usado + (cota === principal ? Math.max(0, uso || 0) : 0));
            const unidade = principal.eixo === "cartorio" ? " Usados" : " Usadas";
            return {
                rotulo: (nomes[principal.eixo] || "Consultas") + " Depois Desta",
                valor: numero(depois) + " de " + numero(principal.limite) + unidade,
                usado: depois, limite: principal.limite,
            };
        }
        const gratis = window.gratisEstudio();
        if (!gratis) return null;
        const depois = Math.min(gratis.limite, gratis.limite - Math.max(0, sobram ?? gratis.livres));
        return { rotulo: "Grátis Depois Desta", valor: numero(depois) + " de " + numero(gratis.limite) + " Usadas",
            usado: depois, limite: gratis.limite };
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
            saldo.textContent = moedaEstudio.formatarReais(reais);
        }
        for (const { eixo, restante, limite } of cotas) {
            const linha = linhas.find(l => l.dataset.franquia === eixo);
            if (!linha || !Number.isFinite(restante) || !Number.isFinite(limite)) continue;
            const livres = Math.max(0, restante);
            linha.dataset.livres = livres;
            linha.dataset.limite = limite;
            const selo = document.createElement("template");
            // O rótulo da linha já diz o período ("Consultas Hoje"): o selo não repete.
            selo.innerHTML = window.seloConsumo({ tipo: "cota", usado: limite - livres, limite,
                diaria: linha.hasAttribute("data-diaria"), trial: linha.hasAttribute("data-teste") }, { periodo: false });
            const antigo = linha.querySelector(".seloConsumo");
            if (antigo) antigo.replaceWith(selo.content.firstElementChild);
            else linha.append(selo.content.firstElementChild);
            linha.classList.toggle("studioQuotaLow", livres * 5 <= limite);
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
