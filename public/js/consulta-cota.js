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
        protesto_divida: ["consulta de protesto e dívida", "consultas de protesto e dívida"],
    };
    return n + " " + (nomes[eixo]?.[n === 1 ? 0 : 1] || "unidades");
};

// O cartão conta unidades usadas. O cabeçalho e o Estúdio mostram as que ainda estão livres.
window.atualizarSaldoCota = function (cota) {
    if (!cota || !cota.limite) return;
    const pct = Math.min(100, 100 * cota.restante / cota.limite);
    document.querySelectorAll("[data-franquia]").forEach((el) => {
        if (el.dataset.franquia !== cota.eixo) return;
        const numero = el.querySelector(".studioAmount b");
        if (numero) {
            numero.textContent = cota.restante.toLocaleString("pt-BR");
            el.classList.toggle("studioQuotaLow", pct <= 20);
            const avisoTeste = el.querySelector(".studioHint");
            if (avisoTeste) avisoTeste.hidden = cota.restante > 0;
        }
        const valor = el.querySelector("strong");
        if (valor) {
            valor.textContent = cota.restante.toLocaleString("pt-BR") + "/" + cota.limite.toLocaleString("pt-BR");
            valor.style.color = pct <= 0 ? "var(--ui-tint-red-text)" : pct <= 20 ? "var(--ui-tint-amber-text)" : "var(--ui-action)";
        }
    });
};

// A ordem só afeta a lista visível. O carrinho mantém a ordem de seleção.
window.ordemFonteConsulta = function (estado) {
    if (estado === "disponivel") return 0;
    if (estado === "orcamento") return 1;
    return estado === "indisponivel" ? 3 : 2;
};

// Mesma estrutura de <x-consultas.selo-cota> para as ofertas criadas após o carregamento.
// A Clara pode enviar somente os números. Em mensagens antigas, preserve o rótulo disponível.
window.seloCotaHtml = function (cota, { rotulo = "", compacto = false, precoNoBotao } = {}) {
    const esc = valor => String(valor).replaceAll("&", "&amp;").replaceAll("<", "&lt;")
        .replaceAll(">", "&gt;").replaceAll('"', "&quot;").replaceAll("'", "&#39;");
    if (!cota) return esc(rotulo);
    if (!(cota.limite > 0) || !Number.isFinite(cota.usado) || (cota.cheia && cota.valor == null)) {
        return esc((compacto && cota.curto) || cota.rotulo || rotulo || cota.curto || "");
    }

    const periodo = cota.quando || (cota.diaria ? "hoje" : cota.trial ? "no teste" : "no mês");
    const teste = cota.teto_trial;
    const usada = Math.min(100, Math.max(0, 100 * cota.usado / cota.limite));
    const n = cota.usado + "/" + cota.limite;
    let detalhe = cota.rotulo || rotulo;
    const preco = cota.cheia || !detalhe
        ? Number(cota.valor).toLocaleString("pt-BR", { style: "currency", currency: "BRL" }) : "";
    const falta = !teste && cota.restante > 0 && cota.restante < cota.peso;
    let nota = cota.cartorio ? "Só emolumentos" : cota.peso > 1 ? cota.peso + " por alvo" : "";
    if (cota.cheia) {
        const prefixo = cota.cartorio ? "A partir de " : falta ? "Exige " + cota.peso + " · " : "";
        nota = prefixo + preco;
    }

    if (!detalhe) {
        const unidade = cota.eixo === "especiais" ? " especiais usadas " : " usadas ";
        detalhe = teste ? "Limite do teste" : n + unidade + periodo;
        if (nota) detalhe += " · " + nota;
        if (!cota.cheia && cota.valor != null) detalhe += ". Fora da cota, " + preco + " por consulta.";
        if (cota.diaria) detalhe += " A cota volta à meia-noite.";
        else if (cota.volta_em && periodo !== "no teste") detalhe += " A cota volta em " + cota.volta_em + ".";
    }
    if (cota.tribunais_por_consulta) detalhe += " Até " + cota.tribunais_por_consulta + " tribunais do mesmo documento contam 1 consulta.";
    // Nos botões de 206 px, o período e o motivo da cobrança continuam na descrição completa.
    if (compacto && cota.cheia) nota = (cota.cartorio ? "≥ " : "") + preco;
    // Na busca por CPF, o botão vizinho já informa o valor. Preserve qualificadores como "A partir de".
    if (precoNoBotao > 0 && nota === preco && Number(precoNoBotao) === Number(cota.valor)) nota = "";
    const titulo = esc(detalhe);
    const fundo = cota.cheia ? "#f59e0b1a" : "#10b9811a";
    const selo = teste ? (compacto ? "Teste" : "Limite do teste")
        : '<strong>' + esc(n) + '</strong>' + (compacto && nota ? "" : " " + esc(periodo));

    return '<span class="od-cota" role="img" aria-label="' + titulo + '" title="' + titulo + '">' +
        '<span class="quotaBadge' + (cota.cheia ? " fullQuota" : "") + '"' + (teste ? "" : " data-uso") +
        ' style="background-color: ' + fundo + '; --uso-cota: ' + usada + '%">' + selo + '</span>' +
        (nota ? '<span class="quotaNote">' + esc(nota) + '</span>' : "") + '</span>';
};
