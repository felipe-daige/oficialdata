// A tarefa em uma gaveta só: criar, abrir, comentar e concluir. Vale em qualquer tela do Estúdio:
// tarefaEstudio({ titulo, descricao, prazo: "Y-m-d", ligados: [{ tipo, id }] }) abre a nova preenchida,
// tarefaEstudio({ id }) abre a que existe.
(() => {
    "use strict";
    const SITUACOES = { pendente: "A Fazer", em_andamento: "Em Andamento", em_revisao: "Em Revisão", concluida: "Concluída", cancelada: "Cancelada" };
    const LIGADOS = { investigacao: ["caso", "Caso Ligado"], processo: ["processos", "Processo Ligado"], lote: ["busca", "Consulta Ligada"],
        resultado: ["busca", "Consulta Ligada"], cliente: ["identidade", "Pessoa Ligada"], pessoa: ["identidade", "Pessoa Ligada"] };
    const esc = v => String(v ?? "").replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]);
    const gaveta = () => window.EstudioGaveta;

    async function pedir(url, metodo = "GET", dados) {
        const r = await fetch(url, {
            method: metodo, cache: "no-store", body: dados && JSON.stringify(dados),
            headers: { Accept: "application/json", "Content-Type": "application/json", "X-Requested-With": "XMLHttpRequest",
                "X-CSRF-TOKEN": document.querySelector("meta[name=csrf-token]").content },
        });
        const json = await r.json().catch(() => null);
        if (!r.ok || !json) throw Error(Object.values(json?.errors ?? {}).flat()[0] || (r.status < 500 && json?.message) || "Não foi possível concluir. Tente de novo.");
        return json;
    }
    const mudou = tarefa => document.dispatchEvent(new CustomEvent("estudio:tarefa", { detail: tarefa }));

    function ligado(origem) {
        if (!origem) return "";
        const [icone, apoio] = LIGADOS[origem.tipo];
        return `<div class="odItens"><div class="odItem">${categoriasEstudio.icone(icone)}<div class="odItemTexto"><b>${esc(origem.titulo)}</b>
            <small>${apoio}</small></div>${origem.url ? `<a class="odBotao" href="${esc(origem.url)}">Abrir</a>` : ""}</div></div>`;
    }
    function registros(lista) {
        if (!lista.length) return "";
        return `<div class="odItens">${lista.map(r => `<div class="odItem">${identidadeEstudio.letras(r.autor)}<div class="odItemTexto">
            <b>${esc(r.autor)}, ${dataEstudio.quando(r.quando).replace(/^[HO]/, l => l.toLowerCase())}</b><small>${esc(r.texto)}</small>
            ${r.anexos.map(a => `<a class="odLink" href="${esc(a.url)}">${iconeEstudio("clip")}${esc(a.nome)}</a>`).join("")}</div></div>`).join("")}</div>`;
    }
    const campos = (t, membros, fixo) => {
        const lista = membros.some(m => m.id === t.responsavel_id) || !t.responsavel ? membros : [{ id: t.responsavel_id, nome: t.responsavel }, ...membros];
        const trava = fixo ? "disabled" : "";
        return `<label>Título<input class="odCampo" name="titulo" maxlength="200" required value="${esc(t.titulo)}" ${trava}></label>
            <div class="odPar"><label>Responsável<select class="odCampo" name="responsavel_id" required ${trava}>${lista.map(m =>
                `<option value="${m.id}" ${m.id === t.responsavel_id ? "selected" : ""}>${esc(m.nome)}</option>`).join("")}</select></label>
            <label>Prazo<input class="odCampo" type="date" name="prazo" value="${esc(t.prazo)}" ${trava}></label></div>
            <label>Descrição<textarea class="odCampo" name="descricao" maxlength="10000" ${trava}>${esc(t.descricao)}</textarea></label>`;
    };
    function formulario(html) {
        const form = document.createElement("form");
        form.className = "odForm";
        form.id = "tarefaForm";
        form.innerHTML = html + '<p role="alert"></p>';
        return form;
    }
    function rodape(botoes) {
        const pe = document.createElement("div");
        pe.className = "odPeAcoes";
        pe.innerHTML = botoes;
        return pe;
    }
    const selo = () => { const m = document.createElement("template"); m.innerHTML = categoriasEstudio.icone("tarefa"); return m.content.firstElementChild; };
    // Só uma gravação por vez. A recusa fica escrita na gaveta, sem perder o que foi preenchido.
    async function gravar(form, pe, acao) {
        const erro = form.querySelector("[role=alert]");
        const botoes = [...pe.querySelectorAll("button")];
        erro.textContent = "";
        botoes.forEach(b => { b.disabled = true; });
        try { return await acao(); } catch (e) {
            erro.textContent = e.message;
            erro.scrollIntoView({ block: "nearest" });
        } finally { botoes.forEach(b => { b.disabled = false; }); }
    }

    function nova(dados, { titulo = "", descricao = "", prazo = "", origem }, opcoes) {
        const t = { titulo, descricao, prazo, responsavel_id: dados.eu };
        const form = formulario(campos(t, dados.membros) + ligado(dados.origem));
        const pe = rodape('<button type="submit" form="tarefaForm" class="odBotao principal">Criar Tarefa</button>');
        gaveta().abrir({ titulo: "Nova Tarefa", apoio: "Tarefa", selo: selo(), corpo: form, pe, tamanho: "menor", ...opcoes });
        form.onsubmit = async e => {
            e.preventDefault();
            const valores = Object.fromEntries(new FormData(form));
            const feito = await gravar(form, pe, () => pedir("/app/tarefas", "POST", {
                ...valores, tipo: "tarefa", prioridade: "normal", prazo: valores.prazo || null,
                ...(origem && { origem_tipo: origem.tipo, origem_id: origem.id }),
            }));
            if (!feito) return;
            if (gaveta().el.contains(form)) gaveta().fechar();
            window.avisoEstudio("Tarefa criada");
            mudou({ id: feito.id });
        };
    }

    function aberta(t, opcoes) {
        const situacoes = [t.status, ...t.transicoes];
        const texto = !t.pode_comentar ? "" : `<label>Comentar<textarea class="odCampo" name="texto" maxlength="10000"></textarea></label>`;
        const form = formulario(campos(t, t.membros, !t.pode_gerir)
            + `<label>Situação<select class="odCampo" name="status" ${t.transicoes.length ? "" : "disabled"}>${situacoes.map(s =>
                `<option value="${s}">${SITUACOES[s]}</option>`).join("")}</select></label>`
            + ligado(t.origem) + (t.registros.length || texto ? "<h3>Comentários</h3>" : "") + registros(t.registros) + texto);
        const concluir = t.transicoes.includes("concluida");
        const pe = t.pode_comentar && rodape(`<button type="submit" form="tarefaForm" class="odBotao ${concluir ? "" : "principal"}">Salvar</button>`
            + (concluir ? `<button type="button" class="odBotao principal" data-concluir>${iconeEstudio("check")}Concluir</button>` : ""));
        gaveta().abrir({ titulo: t.titulo, apoio: "Tarefa", selo: selo(), corpo: form, pe: pe || null, tamanho: "menor", ...opcoes });
        if (!pe) return;
        const salvar = async destino => {
            const v = Object.fromEntries(new FormData(form));
            const base = "/app/tarefas/" + t.id;
            let atual = t;
            // Cada passo devolve a tarefa com a versão nova, que o próximo passo precisa mandar.
            const passo = async (url, metodo, corpo) => {
                atual = (await pedir(url, metodo, { ...corpo, versao: atual.versao, estudio: true })).tarefa;
            };
            const status = destino || v.status || t.status;
            const editou = t.pode_gerir && (v.titulo !== t.titulo || (v.descricao || "") !== (t.descricao || "")
                || (v.prazo || "") !== (t.prazo || "") || Number(v.responsavel_id) !== t.responsavel_id);
            const comentario = (v.texto || "").trim();
            if (status === "em_revisao" && status !== t.status && !comentario) throw Error("Escreva no comentário o que foi feito para enviar à revisão.");
            if (!editou && !comentario && status === t.status) return "";
            try {
                if (editou) await passo(base, "PATCH", { titulo: v.titulo, descricao: v.descricao || null, prazo: v.prazo || null,
                    responsavel_id: Number(v.responsavel_id), prioridade: t.prioridade });
                if (status !== atual.status) await passo(base + "/status", "POST", { status, ...(comentario && { texto: comentario }) });
                else if (comentario) await passo(base + "/comentarios", "POST", { texto: comentario });
            } catch (e) {
                // O que já foi salvo não pode ir de novo: a próxima tentativa parte da versão atual.
                Object.assign(t, atual);
                throw e;
            }
            mudou(atual);
            return { atual, status };
        };
        const enviar = async destino => {
            const feito = await gravar(form, pe, () => salvar(destino));
            if (feito === undefined) return;
            if (feito === "") return gaveta().fechar();
            window.avisoEstudio(feito.status === "concluida" && t.status !== "concluida" ? "Tarefa concluída" : "Tarefa salva");
            if (!gaveta().el.contains(form)) return;
            if (feito.status === "concluida" && t.status !== "concluida") gaveta().fechar();
            else aberta(feito.atual, opcoes);
        };
        form.onsubmit = e => { e.preventDefault(); enviar(); };
        pe.querySelector("[data-concluir]")?.addEventListener("click", () => { if (form.reportValidity()) enviar("concluida"); });
    }

    window.tarefaEstudio = async ({ id, ligados = [], voltar, origem: botao, ...valores } = {}) => {
        const origem = ligados[0];
        const espera = gaveta().esperar({ nome: "Tarefa", titulo: id ? null : "Nova Tarefa", apoio: "Tarefa", selo: selo(), tamanho: "menor", voltar, origem: botao });
        try {
            const dados = await pedir("/app/tarefas/estudio" + (id ? "/" + Number(id)
                : origem ? "?" + new URLSearchParams({ origem_tipo: origem.tipo, origem_id: origem.id }) : ""));
            if (!gaveta().vigente(espera)) return;
            const opcoes = { voltar, origem: botao };
            if (id) aberta(dados, opcoes);
            else nova(dados, { ...valores, origem }, opcoes);
        } catch (e) {
            if (gaveta().vigente(espera)) gaveta().falhar(espera, e.message, () => window.tarefaEstudio({ id, ligados, voltar, origem: botao, ...valores }));
        }
    };
    document.addEventListener("click", e => {
        const botao = e.target.closest("[data-tarefa]");
        if (!botao) return;
        e.preventDefault();
        window.tarefaEstudio({ id: Number(botao.dataset.tarefa) || undefined, origem: botao });
    });
})();
