"use strict";

window.estudioCasos = function ({
    api, esc, icon, invalidar, toast, day, field, caseIdentity, compactDocument, normalizeText,
}) {
    const filtros = {
        todos: "Todos", novidade: "Com Novidade", consultando: "Consultando",
        parado: "Parados", concluido: "Concluídos",
    };
    const colunas = ["Caso", "O Que Já Sabemos", "Último Achado", "Situação", "Próximo Passo"];
    const texto = valor => String(valor ?? "").replace(/\s*[·—]\s*/g, ", ");
    const rotulo = valor => esc(tituloEstudio(texto(valor)));
    const estados = { novidade: "Resultado Novo", andamento: "Em Andamento", concluido: "Concluído" };
    let tela, timer, versao = 0, pagina = 1, busca = "", filtro = "todos", ordem = "acao";
    const $ = seletor => tela?.querySelector(seletor);

    function avatar(caso) {
        const tipo = caso.placa ? "veiculo" : caso.telefone ? "telefone" :
            identidadeEstudio.tipo(caso.alvo_tipo === "razao_social" ? "PJ" : "PF", caso.alvo_documento);
        const desenho = tipo === "veiculo" ? icon("car") :
            tipo === "telefone" ? icon("telefone") : identidadeEstudio.icone(tipo);
        return `<span class="casoAvatar" data-tipo="${tipo}" aria-hidden="true">${desenho}</span>`;
    }

    function identidade(caso) {
        const [nome, documento] = caseIdentity(caso);
        const titulo = caso.nome && !caso.placa && !caso.telefone && !normalizeText(nome).startsWith(normalizeText(caso.nome.trim()))
            && compactDocument(caso.nome) !== caso.alvo_documento ? rotulo(caso.nome) : "";
        const valor = esc(texto(nome));
        return `<div class="casoIdentidade">${avatar(caso)}<div class="grow">
            <a class="casoNome" title="${valor}" aria-label="Abrir Caso ${valor}" href="#resumo/${Number(caso.id)}">${valor}</a>
            <div class="casoMeta">${titulo ? `<span class="casoEtiqueta" title="${titulo}">${titulo}</span>` : ""}
                <span class="casoDocumento">${esc(documento)}</span></div>
        </div></div>`;
    }

    function quando(data) {
        const minutos = Math.floor((Date.now() - Date.parse(data)) / 60000);
        if (!Number.isFinite(minutos)) return "";
        if (minutos < 1) return "agora";
        if (minutos < 60) return `há ${minutos} min`;
        if (minutos < 1440) return `há ${Math.floor(minutos / 60)} h`;
        const dias = Math.floor(minutos / 1440);
        return `há ${dias} ${dias === 1 ? "dia" : "dias"}`;
    }

    function achado(caso) {
        const dado = caso.ultimo_achado;
        if (!dado) return `<div class="casoAchado"><span>Último Achado</span><b>Nenhum achado</b></div>`;
        const valor = esc(texto(dado.valor));
        return `<div class="casoAchado"><span>${rotulo(dado.rotulo)}</span>
            <b title="${valor}">${valor}</b><time datetime="${esc(dado.data)}" title="${day(dado.data)}">${quando(dado.data)}</time></div>`;
    }

    function situacao(caso) {
        const tipo = caso.situacao || "andamento";
        let nome = estados[tipo] || estados.andamento;
        let detalhe = day(caso.ultima_atividade || caso.updated_at);
        let barra = "";
        if (tipo === "novidade") {
            const nova = caso.fontes?.[0];
            detalhe = nova?.achou ? caso.ultimo_achado?.rotulo : nova?.resumo;
        } else if (tipo === "parado") {
            nome = `Parado Há ${Number(caso.dias_parado)} Dias`;
            if (!caso.ficha_id) detalhe = caso.placa ? "Falta saber o dono" : caso.telefone ?
                "Falta saber o titular" : "Falta escolher a pessoa";
        } else if (tipo === "consultando") {
            const { feitas, total, faltam = [] } = caso.andamento || {};
            nome = total ? `Consultando ${Number(feitas)} de ${Number(total)}` : "Consultando";
            const lista = new Intl.ListFormat("pt-BR").format(faltam.map(texto));
            detalhe = lista ? (faltam.length === 1 ? "Falta " : "Faltam ") + lista : "Aguardando a conclusão";
            barra = `<progress aria-label="Fontes consultadas" ${total ? `value="${Number(feitas)}" max="${Number(total)}"` : ""}></progress>`;
        }
        return `<div class="casoEstado" data-estado="${esc(tipo)}">
            <b>${tipo === "concluido" ? icon("check") : ""}${esc(nome)}</b>${barra}
            <span title="${esc(texto(detalhe))}">${esc(texto(detalhe))}</span></div>`;
    }

    function menu(caso) {
        const id = Number(caso.id), concluido = caso.situacao === "concluido";
        const nome = esc(texto(caseIdentity(caso)[0]));
        return `<button class="casoMais" type="button" popovertarget="acoesCaso${id}" aria-label="Mais Ações de ${nome}">${icon("more")}</button>
          <div id="acoesCaso${id}" popover class="casoMenu" role="group" aria-label="Ações de ${nome}">
            ${caso.ficha_id ? `<a href="#perfil/${Number(caso.ficha_id)}">${icon(caso.alvo_documento?.length === 14 ? "empresa" : "pessoa")}Abrir Ficha</a>` : ""}
            <a href="#caso/${id}">${icon("rede")}Abrir Quadro</a>
            <button type="button" data-alterar="${concluido ? "andamento" : "concluido"}" data-revisao="${Number(caso.revisao)}">
                ${icon(concluido ? "renovar" : "check")}${concluido ? "Reabrir" : "Marcar como Concluído"}</button>
          </div>`;
    }

    function linha(caso) {
        return `<tr data-caso="${Number(caso.id)}">
            <th scope="row">${identidade(caso)}</th>
            <td>${caso.fontes?.length || 0} fontes</td>
            <td>${achado(caso)}</td>
            <td>${situacao(caso)}</td>
            <td><div class="casoAcoes"><a class="casoPasso" href="#resumo/${Number(caso.id)}">Abrir Caso</a>${menu(caso)}</div></td>
        </tr>`;
    }

    function tabela(linhas) {
        return `<table class="casosTabela" aria-label="Casos"><thead><tr>${colunas.map(c => `<th scope="col">${c}</th>`).join("")}</tr></thead>
            <tbody>${linhas}</tbody></table>`;
    }

    function renderizar({ casos, paginas, contagens }) {
        if (pagina > paginas) {
            pagina = paginas;
            return carregar();
        }
        for (const botao of tela.querySelectorAll("[data-filtro]")) {
            botao.querySelector("span").textContent = contagens?.[botao.dataset.filtro] ?? "";
        }
        $("#results").innerHTML = casos.length
            ? tabela(casos.map(linha).join("")) + paginacaoEstudio(pagina, paginas)
            : `<div class="casosVazio">Nenhum caso neste filtro.<button class="link" data-limpar>Limpar Filtros</button></div>`;
    }

    async function carregar() {
        clearTimeout(timer);
        const turno = ++versao;
        const bloco = $("#results");
        const params = new URLSearchParams({ modo: "casos", page: pagina, q: busca, situacao: filtro, ordem });
        bloco.setAttribute("aria-busy", "true");
        try {
            const dados = await api("/lista?" + params);
            if (turno === versao) renderizar(dados);
        } catch (erro) {
            if (turno === versao) bloco.innerHTML = `<div class="casosVazio" role="alert">${esc(erro.message)}
                <button class="link" data-recarregar>Tentar Novamente</button></div>`;
        } finally {
            if (turno === versao) bloco.removeAttribute("aria-busy");
        }
    }

    async function alterar(botao) {
        const id = botao.closest("[data-caso]").dataset.caso;
        const revisao = Number(botao.dataset.revisao);
        const atual = tela;
        botao.closest("[popover]").hidePopover();
        botao.disabled = true;
        try {
            await api("/caso/" + id, { revisao, resumo: true, layout: { situacao: botao.dataset.alterar } }, "PUT");
        } catch (erro) {
            if (atual !== tela) return;
            if (erro.status !== 409) return toast(erro.message);
            invalidar();
            toast("Este caso mudou em outra janela. Confira a situação atualizada.");
        } finally {
            botao.disabled = false;
        }
        if (atual === tela) await carregar();
    }

    function filtrar(valor) {
        filtro = valor;
        pagina = 1;
        for (const b of tela.querySelectorAll("[data-filtro]")) b.ariaPressed = String(b.dataset.filtro === filtro);
        carregar();
    }

    function mostrar(main) {
        tela = main;
        main.classList.add("listaCasos");
        main.innerHTML = `${field("Buscar por nome, CPF, CNPJ, placa ou telefone", "caseSearch", "", "Buscar nos casos")}
            <div class="casosOpcoes"><div class="casosFiltros" role="group" aria-label="Filtrar por Situação">
                ${Object.entries(filtros).map(([chave, nome]) => `<button type="button" data-filtro="${chave}" aria-pressed="${chave === filtro}">${nome}<span></span></button>`).join("")}
            </div>
            <label>Ordem<select id="ordemCasos"><option value="acao">O Que Pede Ação</option><option value="recentes">Mais Recentes</option></select></label>
            </div>
            <div id="results" aria-live="polite"></div>`;
        const campo = $("#caseSearch");
        campo.value = busca;
        campo.oninput = () => {
            busca = campo.value.trim();
            pagina = 1;
            versao++;
            clearTimeout(timer);
            timer = setTimeout(carregar, 200);
        };
        $("#ordemCasos").value = ordem;
        $("#ordemCasos").onchange = e => {
            ordem = e.target.value;
            filtrar(filtro);
        };
        main.addEventListener("paginar", e => {
            e.stopPropagation();
            pagina = e.detail;
            carregar();
            window.scrollTo(0, 0);
        });
        main.onclick = e => {
            const botao = e.target.closest("button");
            if (!botao) return;
            if (botao.hasAttribute("data-limpar")) {
                campo.value = busca = "";
                filtrar("todos");
                campo.focus();
            } else if (botao.dataset.filtro) filtrar(botao.dataset.filtro);
            else if (botao.dataset.alterar) alterar(botao);
            else if (botao.hasAttribute("data-recarregar")) carregar();
        };
        return carregar();
    }

    function sair() {
        tela = null;
        clearTimeout(timer);
        versao++;
    }

    return { mostrar, sair, avatar };
};
