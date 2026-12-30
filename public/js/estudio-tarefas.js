// A lista de Tarefas do Estúdio. A gaveta é de estudio-tarefa.js; aqui a lista só se atualiza no lugar.
(() => {
    "use strict";
    const icones = raiz => {
        for (const el of raiz.querySelectorAll("[data-categoria]")) el.outerHTML = categoriasEstudio.icone(el.dataset.categoria);
    };
    icones(document);
    document.addEventListener("estudio:tarefa", async () => {
        try {
            const r = await fetch(location.pathname + location.search, { cache: "no-store" });
            if (!r.ok) return;
            const nova = new DOMParser().parseFromString(await r.text(), "text/html");
            for (const seletor of ["#listaTarefas", ".odTopoLista .odPilulas"]) {
                const trecho = nova.querySelector(seletor);
                if (!trecho) return;
                icones(trecho);
                window.prepararPainelEstudio(trecho);
                document.querySelector(seletor).replaceWith(trecho);
            }
        } catch {}
    });
    // Um aviso leva direto à tarefa: ?tarefa=12 abre a gaveta dela.
    const pedida = Number(new URLSearchParams(location.search).get("tarefa"));
    if (pedida > 0) document.addEventListener("DOMContentLoaded", () => {
        const url = new URL(location.href);
        url.searchParams.delete("tarefa");
        history.replaceState(history.state, "", url);
        window.tarefaEstudio({ id: pedida });
    }, { once: true });
})();
