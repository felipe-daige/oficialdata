"use strict";

// Estimativa local em centavos. A cotação do servidor continua decidindo o valor final.
// Cada eixo é compartilhado por TODAS as fichas. Somente os blocos de tribunais reiniciam por alvo.
window.estimarCotaConsultas = function (celulas) {
    const livres = new Map();
    const blocos = new Map();
    const porEixo = {};
    let total = 0, unidades = 0, cobertas = 0, atos = 0, aCotar = false;

    const linhas = celulas.map(({ alvo, valor, cota }) => {
        const peso = cota?.peso || 1;
        let coberta = false;
        let preco = valor;
        if (cota && !cota.cheia && (valor > 0 || cota.cartorio)) {
            if (!livres.has(cota.eixo)) livres.set(cota.eixo, cota.restante);
            const bloco = cota.por_bloco && blocos.get(alvo);
            if (bloco && bloco.faltam > 0) {
                bloco.faltam--;
                coberta = bloco.coberto;
            } else {
                const saldo = livres.get(cota.eixo);
                coberta = saldo >= peso;
                if (coberta) {
                    livres.set(cota.eixo, saldo - peso);
                    unidades += peso;
                    porEixo[cota.eixo] = (porEixo[cota.eixo] || 0) + peso;
                }
                if (cota.por_bloco) blocos.set(alvo, { faltam: cota.tamanho_bloco - 1, coberto: coberta });
            }
        }
        if (coberta && cota.cartorio) {
            atos++;
            preco = null; // Os emolumentos dependem do registro selecionado.
        } else if (coberta) {
            cobertas++;
            preco = 0;
        } else if (cota?.por_bloco && cota.diaria) {
            // O excedente do bloco depende do conjunto de tribunais.
            preco = null;
        }
        if (preco == null) aCotar = true;
        else total += preco;
        return { coberta, preco };
    });

    return { linhas, total, unidades, porEixo, cobertas, atos, aCotar };
};

window.unidadesCotaTexto = function (eixo, n) {
    const nomes = {
        consultas: ["consulta", "consultas"], especiais: ["especial", "especiais"],
        cartorio: ["ato sem taxa", "atos sem taxa"], localizacao: ["localização", "localizações"],
        credito: ["consulta de crédito", "consultas de crédito"], certidoes: ["certidão", "certidões"],
        protesto_divida: ["consulta no CADIN Nacional", "consultas no CADIN Nacional"],
    };
    return n + " " + (nomes[eixo]?.[n === 1 ? 0 : 1] || "unidades");
};

// Depois de uma consulta, o selo do eixo no topo e na barra do Estúdio redesenha com o número
// que o servidor devolveu na resposta.
window.atualizarSaldoCota = function (cota) {
    if (!cota || !cota.limite) return;
    document.querySelectorAll("[data-franquia]").forEach((el) => {
        if (el.dataset.franquia !== cota.eixo) return;
        if (el.classList.contains("studioQuota")) {
            window.consumoEstudio?.atualizar({ cotas: [cota] });
            return;
        }
        const selo = el.matches(".seloConsumo") ? el : el.querySelector(".seloConsumo");
        if (!selo || !window.seloConsumo) return;
        const novo = document.createElement("template");
        novo.innerHTML = window.seloConsumo({
            tipo: cota.eixo === "cartorio" ? "cartorio" : "cota", palavra: selo.dataset.palavra,
            usado: cota.usado, restante: cota.restante, limite: cota.limite, diaria: cota.diaria, trial: cota.trial,
        }, { periodo: !!selo.dataset.palavra && !cota.diaria && cota.eixo !== "processos" }); // como no Blade
        const pronto = novo.content.firstElementChild;
        if (selo.dataset.palavra) pronto.dataset.palavra = selo.dataset.palavra;
        if (selo === el) pronto.dataset.franquia = cota.eixo;
        selo.replaceWith(pronto);
    });
};

// A ordem só afeta a lista visível. O carrinho mantém a ordem de seleção.
window.ordemFonteConsulta = function (estado) {
    if (estado === "disponivel") return 0;
    if (estado === "orcamento") return 1;
    return estado === "indisponivel" ? 3 : 2;
};

// Selo de consumo (24/12/2026): a mesma peça em toda a plataforma, também em <x-selo-consumo>.
// Mostra as usadas sobre o total da cota da própria linha. Os números vêm do servidor; a tela
// só desenha. Estados: azul até 79% usado, âmbar a partir de 80%, cinza quando acabou.
(function () {
    const esc = v => String(v).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
    const numero = n => Number(n).toLocaleString("pt-BR");
    const reais = v => Number(v).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const svg = corpo => '<svg viewBox="0 0 24 24" aria-hidden="true">' + corpo + "</svg>";
    const icones = {
        infinito: svg('<path d="M12 12c-2-2.67-4-4-6-4a4 4 0 1 0 0 8c2 0 4-1.33 6-4Zm0 0c2 2.67 4 4 6 4a4 4 0 0 0 0-8c-2 0-4 1.33-6 4Z"/>'),
        relogio: svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
        moeda: svg('<circle cx="8" cy="8" r="6"/><path d="M18.09 10.37A6 6 0 1 1 10.34 18"/><path d="M7 6h1v4"/><path d="m16.71 13.88.7.71-2.82 2.82"/>'),
        ok: svg('<circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.5 2.5 4.5-5"/>'),
    };
    // O anel preenche com a fração USADA.
    function anel(usado, limite) {
        const parte = Math.max(0, Math.min(100, Math.round(100 * usado / limite)));
        return '<svg class="seloAnel" viewBox="0 0 20 20" aria-hidden="true"><circle cx="10" cy="10" r="7"/>'
            + '<circle cx="10" cy="10" r="7" pathLength="100" stroke-dasharray="' + parte + ' 100" transform="rotate(-90 10 10)"/></svg>';
    }
    const periodo = c => c.diaria ? "Hoje" : (c.trial || c.teste) ? "no Teste" : "no Mês";
    const acabou = c => "Cota " + (c.diaria ? "do Dia" : (c.trial || c.teste) ? "do Teste" : "do Mês") + " Acabou";
    const usadoDe = c => Number.isFinite(Number(c.usado)) ? Number(c.usado)
        : Math.max(0, Number(c.limite) - Number(c.restante ?? c.livres ?? c.limite));

    /**
     * estado.tipo: cota, cartorio, gratis, ilimitado ou pago.
     * cota, cartorio e gratis pedem usado e limite (diaria, trial e cheia quando houver);
     * pago pede valor (a_partir para o mínimo). palavra troca o rótulo ("Consultas" no topo) e fica
     * mesmo com a cota no fim.
     * curto: sem o "Ilimitado" e sem a palavra do período, para botões estreitos.
     * periodo: o período depois do contador ("18/75 Hoje"). false onde não cabe e na cota que é
     * estoque, não período (vagas de partes, processos monitorados). Sem ele, fica só na dica.
     */
    window.seloConsumo = function (estado, { curto = false, periodo: comPeriodo = true } = {}) {
        const { tipo } = estado;
        const limite = Number(estado.limite) || 0;
        const usado = usadoDe(estado);
        const quando = tipo === "gratis" ? "Hoje" : periodo(estado);
        let classe = "", icone, palavra, apoio = "", titulo = "", contador = false;
        if (tipo === "pago") {
            classe = " seloPago" + (estado.a_partir ? " seloLongo" : "");
            icone = icones.moeda;
            palavra = (estado.a_partir ? "A Partir de " : "") + reais(estado.valor);
        } else if (tipo === "ilimitado" || (tipo === "gratis" && !(limite > 0))) {
            classe = " seloIlimitado";
            icone = icones.infinito;
            palavra = "Grátis";
            apoio = curto ? "" : "Ilimitado";
            titulo = "Grátis, Sem Limite";
        } else if (!(limite > 0)) {
            // Sem números do servidor: a palavra sozinha, sem inventar contador.
            icone = icones.ok;
            palavra = estado.palavra || (tipo === "cartorio" ? "Cartório" : "Na Cota");
        } else {
            const unidade = tipo === "cartorio" ? " Atos Usados " : " Usadas ";
            titulo = numero(usado) + " de " + numero(limite) + unidade + quando;
            // O peso e o bloco de tribunais mudam a conta: vão na dica.
            const bloco = Number(estado.tribunais_por_consulta || (estado.por_bloco && estado.tamanho_bloco)) || 0;
            if (Number(estado.peso) > 1) titulo += ". Conta " + numero(estado.peso) + " por Alvo";
            if (bloco > 1) titulo += ". Até " + numero(bloco) + " Tribunais por Consulta";
            const cheia = estado.teto_trial || usado >= limite || (estado.cheia && tipo !== "gratis");
            if (cheia) {
                classe = " seloAcabou";
                icone = icones.relogio;
                // Com o nome do eixo (topo), o nome fica e o cinza diz que acabou.
                palavra = estado.palavra ? estado.palavra
                    : tipo === "gratis" ? (curto ? "Volta Amanhã" : "Grátis Volta Amanhã")
                    : estado.teto_trial ? "Limite do Teste"
                    : usado < limite ? "Cota Insuficiente" : curto ? "Cota Acabou" : acabou(estado);
                contador = !!(estado.palavra || (usado < limite && !estado.teto_trial));
                if (contador) apoio = numero(usado) + "/" + numero(limite);
            } else {
                classe = usado * 5 >= limite * 4 ? " seloFim" : "";
                icone = anel(usado, limite);
                palavra = estado.palavra || (tipo === "gratis" ? "Grátis" : tipo === "cartorio" ? "Cartório" : "Na Cota");
                apoio = numero(usado) + "/" + numero(limite);
                contador = true;
            }
        }
        const nome = titulo ? ' role="img" aria-label="' + esc(palavra + ", " + titulo) + '" title="' + esc(titulo) + '"' : "";
        const fim = contador && comPeriodo && !curto ? '<span class="seloPeriodo">' + esc(quando) + "</span>" : "";
        const extra = apoio ? '<span class="seloDivisor"></span><span class="seloApoio">' + esc(apoio) + "</span>" + fim : "";
        return '<span class="seloConsumo' + classe + '"' + nome + ">" + icone + '<span class="seloPalavra">' + esc(palavra) + "</span>" + extra + "</span>";
    };

    /** Dois selos lado a lado: a cota e o preço que a linha ainda paga. */
    window.seloParConsumo = (...selos) => '<span class="seloPar">' + selos.filter(Boolean).join("") + "</span>";

    /**
     * O selo de uma cota do servidor (`ContadorCota`). Cheia, ao lado vai o preço que a linha
     * passa a pagar; `precoNoBotao` omite o preço quando o botão vizinho já o mostra.
     */
    window.seloCota = function (cota, { precoNoBotao, curto = false, periodo = true } = {}) {
        if (!cota) return "";
        const tipo = cota.cartorio ? "cartorio" : "cota";
        const selo = window.seloConsumo({ ...cota, tipo }, { curto, periodo });
        if (!(cota.cheia || cota.teto_trial) || !(Number(cota.limite) > 0) || cota.valor == null) return selo;
        if (precoNoBotao > 0 && Number(precoNoBotao) === Number(cota.valor) && !cota.cartorio) return selo;
        return window.seloParConsumo(selo, window.seloConsumo({ tipo: "pago", valor: cota.valor, a_partir: !!cota.cartorio }));
    };
})();
