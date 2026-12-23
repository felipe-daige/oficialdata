"use strict";

// A prévia usa somente o acervo da conta. Nenhuma ficha é criada enquanto a pessoa digita.
window.estudioComecar = function ({ termo, titulo, gaveta, voltar, api, fmt, esc, compactDocument, abrir }) {
    const form = document.querySelector("#newCase").content.firstElementChild.cloneNode(true);
    const { documento, nome, finalidade } = form.elements;
    const previa = form.querySelector("#previaCaso"), erro = form.querySelector("#invalid");
    const escolha = form.querySelector("#escolhaCaso"), destino = form.querySelector("#casoDestino");
    const dados = form.querySelector("#dadosCaso");
    const botao = estudioModos.botao("Criar e Abrir a Ficha", form);
    const minimo = Number(document.body.dataset.minimo) || 10;
    const avatar = doc => identidadeEstudio.avatar(doc.length === 11 ? "PF" : "PJ");
    let timer, versao = 0, ultimo, salvando = false;
    const atual = turno => turno === versao && form.isConnected && gaveta.el.open && !gaveta.el.classList.contains("sai");

    function escolher() {
        const novo = !destino.value;
        const cpf = compactDocument(documento.value).length === 11;
        dados.hidden = !novo;
        nome.required = novo && !!ultimo;
        nome.placeholder = ultimo ? "Dê um nome ao novo caso" : "Em branco para usar o documento";
        finalidade.required = novo && cpf;
        finalidade.minLength = finalidade.required ? minimo : 0;
        finalidade.placeholder = finalidade.required ? `Descreva o motivo em pelo menos ${minimo} caracteres` : "Descreva o motivo da busca";
        for (const campo of [nome, finalidade]) campo.closest("label").querySelector("small").hidden = campo.required;
    }
    function identificar(doc, pessoa, ficha) {
        const dados = ficha?.dados;
        const tipo = doc.length === 11 ? "CPF" : "CNPJ";
        const rotulo = [ficha?.p.nome, pessoa?.nome, dados?.resumo?.nome].find(v => v && compactDocument(v) !== doc);
        const estado = dados?.situacao;
        const situacao = estado ? tipo + " " + tituloEstudio(estado) : pessoa ? "Situação não informada" : "Sem ficha no acervo";
        const idade = dados?.resumo?.idade;
        previa.innerHTML = `<div class="identificacao">${avatar(doc)}<div class="resumoPessoa">
            <strong>${esc(rotulo ? tituloEstudio(rotulo) : tipo + " " + fmt(doc))}</strong>
            ${idade != null ? `<span>${esc(idade)} anos</span>` : ""}<span>${esc(situacao)}</span></div></div>`;
    }
    async function carregar(doc, turno, selecionada) {
        // Sem "modo", /lista reúne pessoas e os até 100 casos que a conta pode ter.
        const lista = await api("/lista?q=" + encodeURIComponent(doc));
        if (!atual(turno)) return;
        const casos = lista.casos.filter(c => c.alvo_tipo === "documento" && c.alvo_documento === doc)
            .sort((a, b) => b.id - a.id);
        ultimo = casos[0];
        const pessoa = selecionada || lista.pessoas.find(p => p.documento === doc) ||
            (ultimo?.ficha_id && { id: ultimo.ficha_id, nome: ultimo.nome_ficha });
        let ficha;
        if (pessoa) {
            try {
                const dados = await api("/ficha/" + Number(pessoa.id));
                if (!atual(turno)) return;
                if (dados.p.documento === doc) ficha = dados;
            } catch (e) {
                if (!atual(turno) || e.name === "AbortError") return;
                erro.textContent = "Não foi possível carregar a situação da ficha.";
            }
        }
        identificar(doc, pessoa, ficha);
        destino.replaceChildren(...casos.map(c => new Option(tituloEstudio(c.nome) + " (#" + c.id + ")", c.id)),
            new Option("Novo Caso", ""));
        escolha.hidden = false;
        escolher();
        botao.disabled = false;
    }
    async function buscar(termo, turno) {
        const { pessoas } = await api("/lista?modo=seletor&q=" + encodeURIComponent(termo));
        if (!atual(turno)) return;
        if (!pessoas.length) {
            previa.textContent = "Nenhuma ficha encontrada. Use um CPF ou CNPJ para começar.";
            return;
        }
        const lista = document.createElement("div");
        lista.className = "modoLista";
        for (const p of pessoas) {
            const item = document.createElement("button");
            item.type = "button";
            item.innerHTML = `${avatar(p.documento)}<span class="resumoPessoa"><strong>${esc(tituloEstudio(p.nome) || "Sem Nome")}</strong>
                <small>${esc(fmt(p.documento))}</small></span>${iconeEstudio("arrow")}`;
            item.onclick = () => {
                documento.value = fmt(p.documento);
                atualizar(p);
                documento.focus();
            };
            lista.append(item);
        }
        previa.replaceChildren(lista);
    }
    function atualizar(selecionada) {
        clearTimeout(timer);
        const turno = ++versao, texto = documento.value.trim();
        const limpo = texto.replace(/^(?:CPF|CNPJ)\s*:?\s*(?=\d)/i, "");
        const doc = compactDocument(limpo);
        botao.disabled = true;
        escolha.hidden = true;
        previa.replaceChildren();
        erro.textContent = "";
        ultimo = null;
        nome.required = finalidade.required = false;
        const porDocumento = /^\d+$/.test(doc) || /^[A-Z0-9]{12}\d{2}$/.test(doc);
        const aviso = porDocumento ? FichaMascaras.erro("documento", limpo) : "Escolha uma ficha ou informe um CPF ou CNPJ.";
        documento.setCustomValidity(texto ? aviso : "");
        if (!texto || texto.length < 2) return;
        if (porDocumento && aviso) {
            if (doc.length >= 11) erro.textContent = aviso;
            return;
        }
        if (porDocumento) documento.value = FichaMascaras.formatar("documento", doc);
        previa.textContent = "Buscando no acervo…";
        timer = setTimeout(async () => {
            if (!atual(turno)) return;
            try {
                if (porDocumento) await carregar(doc, turno, selecionada);
                else await buscar(texto, turno);
            } catch (e) {
                if (!atual(turno) || e.name === "AbortError") return;
                previa.replaceChildren();
                erro.textContent = e.message;
                const repetir = document.createElement("button");
                repetir.textContent = "Tentar Novamente";
                repetir.type = "button";
                repetir.onclick = () => atualizar(selecionada);
                previa.append(repetir);
            }
        }, selecionada ? 0 : 200);
    }

    destino.onchange = () => {
        erro.textContent = "";
        escolher();
    };
    documento.oninput = e => { if (!e.isComposing) atualizar(); };
    form.onsubmit = async e => {
        e.preventDefault();
        if (botao.disabled || salvando || !atual(versao)) return;
        const doc = compactDocument(documento.value);
        const caso = Number(destino.value);
        const campos = Object.fromEntries(new FormData(form));
        if (caso) Object.assign(campos, { nome: "", tarefa: "", finalidade: "" });
        if (nome.required && !nome.value.trim()) {
            erro.textContent = "Dê um nome ao novo caso ou escolha um caso existente.";
            nome.focus();
            return;
        }
        if (finalidade.required && finalidade.value.trim().length < minimo) {
            erro.textContent = `Descreva a finalidade em pelo menos ${minimo} caracteres.`;
            finalidade.focus();
            return;
        }
        salvando = botao.disabled = form.inert = true;
        erro.textContent = "";
        try {
            // POST /novo sem nome já retoma o último. Para um caso anterior, abrir o ID escolhido.
            const data = caso && caso !== Number(ultimo?.id)
                ? await api("/caso/" + caso, {}) : await api("/novo", campos);
            if (!atual(versao)) return;
            gaveta.dispensar();
            abrir(data, doc);
        } catch (e) {
            if (atual(versao)) erro.textContent = e.message;
        } finally {
            salvando = botao.disabled = form.inert = false;
        }
    };
    gaveta.abrir({
        titulo: titulo || "Nova Investigação", apoio: "Comece por um Nome ou Documento",
        tamanho: "menor", modo: "flutuante", selo: estudioModos.selo("folder"), corpo: form, pe: botao,
        voltar: voltar && (() => { if (!salvando) voltar(); }),
    });
    documento.value = termo;
    atualizar();
    documento.focus({ preventScroll: true });
};
