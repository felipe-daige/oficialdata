"use strict";

// Conteúdos curtos do Estúdio. A abertura, o foco e a folha no celular são da EstudioGaveta.
window.estudioModos = (() => {
    function selo(chave) {
        const modelo = document.createElement("template");
        modelo.innerHTML = iconeEstudio(chave);
        return modelo.content.firstElementChild;
    }

    function botao(texto, form) {
        const el = document.createElement("button");
        el.type = form ? "submit" : "button";
        if (form) el.setAttribute("form", form.id);
        el.className = "odBotao principal grande";
        el.textContent = texto;
        return el;
    }

    function contexto(caso) {
        const dados = document.createElement("dl");
        dados.className = "modoDados";
        const agora = new Date().toLocaleString("pt-BR", { dateStyle: "short", timeStyle: "short" });
        for (const [rotulo, valor] of [["Quando", agora], ["Caso", caso]]) {
            const par = document.createElement("div");
            const dt = document.createElement("dt");
            const dd = document.createElement("dd");
            dt.textContent = rotulo;
            dd.textContent = valor;
            par.append(dt, dd);
            dados.append(par);
        }
        return dados;
    }

    return { selo, botao, contexto };
})();
