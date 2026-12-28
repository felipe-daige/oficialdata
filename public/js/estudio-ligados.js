"use strict";

window.estudioLigados = function (origem, util) {
    const { api, gaveta, esc, avatar, personName, personLabel, icon, chevron, day } = util;
    const url = "/ficha/" + Number(origem.dataset.ligados) + "/ligados";

    const corpo = document.createElement("div");
    corpo.className = "ligados";
    let sequencia = 0, atraso, muitos, lista;
    gaveta.el.addEventListener("gaveta:fechada", () => clearTimeout(atraso), { once: true });
    const vigente = () => gaveta.vigente(corpo);

    function linha(p) {
        const comNome = p.nome?.trim() && p.nome.trim() !== p.documento;
        const nome = comNome ? personName(p) : "Nome Não Informado";
        const outras = Number(p.outras);
        const papel = p.papel + (outras === 1 ? ", também ligado a outra pessoa" : outras ? ", também ligado a outras " + outras : "");
        const detalhe = comNome ? papel : personLabel(p) + ", " + papel;
        const meta = p.investigada ? `<span class="odChip neutro">${p.consultada ? "Consultada" : "Investigada"}</span>`
            : esc(day(p.em).slice(0, 5));
        return `<a class="odLinha odLinhaEmpilhada" href="#perfil/${Number(p.id)}">
            <span class="odLinhaIcone">${avatar(p)}</span>
            <span class="odLinhaRotulo" title="${esc(nome)}">${esc(nome)}</span>
            <span class="odLinhaDados odLinhaDetalhe" title="${esc(detalhe)}">${esc(detalhe)}</span>
            <span class="odLinhaMeta">${meta}</span><span class="odLinhaSeta">${chevron()}</span></a>`;
    }
    function mostrar(grupo, caixa, quantidade) {
        const itens = grupo.itens.slice(0, quantidade);
        const faltam = grupo.total - itens.length;
        const mais = muitos ? "Ver Mais " + Math.min(20, faltam) : "Ver os " + Number(grupo.total);
        caixa.innerHTML = itens.map(linha).join("") + (faltam > 0 ? `<button class="odLink" type="button">${mais}</button>` : "");
        const botao = caixa.querySelector("button");
        if (!botao) return;
        botao.onclick = async () => {
            botao.disabled = true;
            botao.textContent = "Carregando";
            const alvo = Math.min(grupo.total, quantidade + 20);
            try {
                // As três linhas iniciais já estão na página 1. Guarde a sobra para a ampliação seguinte.
                while (grupo.itens.length < alvo) {
                    const page = Math.floor(grupo.itens.length / 20) + 1;
                    const dados = await api(url + "?" + new URLSearchParams({ grupo: grupo.chave, page, q: grupo.busca }));
                    if (!vigente() || !caixa.isConnected) return;
                    const pagina = dados.grupos[0]?.itens;
                    if (!pagina?.length || grupo.total !== dados.grupos[0].total) throw Error();
                    grupo.itens = page === 1 ? pagina : grupo.itens.concat(pagina);
                }
                mostrar(grupo, caixa, alvo);
                caixa.querySelectorAll("a")[itens.length]?.focus();
            } catch {
                botao.disabled = false;
                botao.textContent = "Tentar de Novo";
            }
        };
    }
    function grupos(dados, busca) {
        lista.innerHTML = dados.total ? "" : '<p class="sub">Nenhum Ligado Encontrado</p>';
        const maior = Math.max(...dados.grupos.map(g => g.total));
        const aberto = dados.grupos.find(g => g.total === maior);
        for (const grupo of dados.grupos) {
            grupo.busca = busca;
            const secao = document.createElement("details");
            secao.open = !muitos || busca !== "" || grupo === aberto;
            secao.innerHTML = `<summary>${esc(grupo.rotulo)}<span>${Number(grupo.total)}</span>${chevron()}</summary><div></div>`;
            mostrar(grupo, secao.lastElementChild, muitos ? 3 : 2);
            lista.append(secao);
        }
    }
    async function buscar(q, turno) {
        if (!vigente() || turno !== sequencia) return;
        lista.innerHTML = esqueletoEstudio.fichas(3);
        try {
            const dados = await api(url + "?q=" + encodeURIComponent(q));
            if (vigente() && turno === sequencia) grupos(dados, q);
        } catch {
            if (!vigente() || turno !== sequencia) return;
            lista.innerHTML = '<p role="alert">Falha ao Buscar Ligados</p><button class="odBotao">Tentar de Novo</button>';
            lista.querySelector("button").onclick = () => buscar(q, turno);
        }
    }

    async function abrir() {
        const espera = gaveta.esperar({ nome: "Ligados", origem, tamanho: "largo" });
        try {
            const dados = await api(url);
            if (!gaveta.vigente(espera)) return;
            const total = Number(dados.total);
            const titulo = total + (total === 1 ? " Ligado" : " Ligados");
            muitos = total > 20;
            corpo.innerHTML = (muitos ? `<label>${icon("busca")}<input class="odCampo" type="text" inputmode="search" maxlength="100"
                aria-label="Buscar nos ${total} Ligados" placeholder="Buscar nos ${total} Ligados"></label>` : "") + '<div aria-live="polite"></div>';
            lista = corpo.lastElementChild;
            grupos(dados, "");
            const campo = corpo.querySelector("input");
            if (campo) campo.oninput = () => {
                clearTimeout(atraso);
                const turno = ++sequencia;
                atraso = setTimeout(() => buscar(campo.value.trim(), turno), 250);
            };
            corpo.onclick = e => {
                if (e.target.closest("a") && !e.ctrlKey && !e.metaKey && !e.shiftKey) gaveta.fechar();
            };
            const selo = document.createElement("template");
            selo.innerHTML = avatar(dados.pessoa);
            gaveta.abrir({ titulo, apoio: personName(dados.pessoa), selo: selo.content, corpo, origem });
        } catch {
            if (!gaveta.vigente(espera)) return;
            gaveta.falhar(espera, "Falha ao Abrir Ligados", abrir);
            gaveta.el.querySelector(".pe button").textContent = "Tentar de Novo";
        }
    }
    abrir();
};
