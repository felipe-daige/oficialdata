"use strict";

// Uma única representação de PF/PJ nas fichas, miniaturas e nos painéis do Estúdio.
globalThis.identidadeEstudio = (() => {
    const desenhos = {
        PF: "M16 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21a8 7 0 0 1 16 0",
        PJ: "M3 21h18M5 21V3h10v18m0-12h4v12M8 7h1m2 0h1M8 11h1m2 0h1M8 15h1m2 0h1",
    };
    // Apenas apresentação. Um documento completo prevalece sobre o tipo de um nó
    // provisório. Nunca deduzir pelo nome, por um sufixo ou por um número de processo.
    function tipo(indicacao, documento) {
        const doc = String(documento ?? "").trim();
        if (/^\d{3}\.?\d{3}\.?\d{3}-?\d{2}$/.test(doc)) return "PF";
        if (/^[A-Z0-9]{2}\.?[A-Z0-9]{3}\.?[A-Z0-9]{3}\/?[A-Z0-9]{4}-?\d{2}$/i.test(doc)) return "PJ";
        const chave = String(indicacao ?? "").trim().toUpperCase();
        if (["PF", "CPF", "PESSOA", "OAB"].includes(chave)) return "PF";
        if (["PJ", "CNPJ", "EMPRESA"].includes(chave)) return "PJ";
        return "";
    }

    function icone(indicacao) {
        const id = tipo(indicacao);
        return id ? `<svg data-icone-ficha="${id}" viewBox="0 0 24 24" aria-hidden="true"><path d="${desenhos[id]}"/></svg>` : "";
    }

    function avatar(indicacao, classe = "avatar") {
        const id = tipo(indicacao);
        if (!id) return "";
        // As classes de cada tela controlam somente o tamanho e a posição.
        const layout = /^[a-z][\w-]*$/i.test(classe) ? classe : "avatar";
        return `<span class="${layout} odAvatar" data-avatar="${id}" aria-hidden="true">${icone(id)}</span>`;
    }

    // O traço solto, para desenhos que montam o próprio <svg> (a arte do Início).
    const desenho = (indicacao) => desenhos[tipo(indicacao)] || "";

    return { tipo, icone, avatar, desenho };
})();
