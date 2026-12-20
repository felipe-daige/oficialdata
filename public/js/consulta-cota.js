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
