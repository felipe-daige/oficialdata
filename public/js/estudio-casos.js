"use strict";

window.estudioCasos = function ({
    api, esc, icon, invalidar, toast, day, field, caseIdentity, compactDocument, normalizeText, consultas, goals, primeiroCaso,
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
    const { familias } = consultas;
    const catalogos = new Map();
    const cobertura = { achou: "Achou", nada: "Nada Consta", pendente: "Não Consultado" };
    const { aguardar, barra, caixa, linha: linhaEsqueleto, repetir } = esqueletoEstudio;
    let dica, ultimaQuantidade = 20, ultimaPaginacao = false, pararLotes;
    const lotes = new Map();
    const novidades = new Map();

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
        const valor = esc(texto(dado.valor)).replace(/R\$ (?=\d)/g, "R$\u00a0");
        return `<div class="casoAchado"><span>${rotulo(dado.rotulo)}</span>
            <b title="${valor}">${valor}</b><time datetime="${esc(dado.data)}" title="${day(dado.data)}">${quando(dado.data)}</time></div>`;
    }

    function situacao(caso, conclusao) {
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
        if (conclusao) detalhe = conclusao;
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

    function agrupar(caso, tipo) {
        const grupos = new Map();
        // Fontes da mais nova para a mais antiga. Uma negativa não apaga
        // o dado encontrado em outra fonte da mesma família.
        for (const fonte of caso.fontes || []) {
            const chave = familias.familiaDaFonte(fonte, tipo, { historico: true });
            if (!grupos.has(chave) || (fonte.achou && !grupos.get(chave).achou)) grupos.set(chave, fonte);
        }
        return grupos;
    }

    function custo(tipo, familia) {
        return `<span class="casoCusto" data-custo="${tipo}" data-grupo="${familia}" hidden></span>`;
    }

    // O catálogo não bloqueia a leitura dos casos. Uma promessa por tipo atende
    // todos os cartões, filtros e páginas desta visita. Sem oferta, omitir o custo.
    function carregarCustos() {
        const atual = tela;
        const tipos = new Set([...tela.querySelectorAll("[data-custo]")].map(el => el.dataset.custo));
        for (const tipo of tipos) {
            if (!catalogos.has(tipo)) {
                catalogos.set(tipo, api("/consultas?modo=familias&tipo_pessoa=" + tipo)
                    .then(catalogo => familias.custosCasos(tipo, catalogo)).catch(() => ({})));
            }
            catalogos.get(tipo).then(custos => {
                if (atual !== tela) return;
                for (const el of tela.querySelectorAll(`[data-custo="${tipo}"]`)) {
                    const valor = custos[el.dataset.grupo];
                    if (!valor) continue;
                    el.textContent = (el.closest(".casoDica") ? ", " : "") + valor;
                    el.hidden = false;
                }
            });
        }
    }

    function quadrado(caso, objetivo, fonte, tipo) {
        const { key, title } = objetivo;
        const nome = rotulo(title.replace(/\?$/, ""));
        const estado = !fonte ? "pendente" : fonte.achou ? "achou" : "nada";
        const atributos = `class="casoFonte" data-familia="${key}" data-cobertura="${estado}"
            aria-label="${nome}, ${cobertura[estado]}"`;
        const desenho = icon(objetivo.icon);
        if (!caso.ficha_id) return `<span ${atributos} role="img">${desenho}</span>`;
        const id = `dicaCaso${Number(caso.id)}-${key}`;
        const alvo = `${atributos} aria-describedby="${id}"`;
        const controle = fonte
            ? `<a ${alvo} href="#perfil/${Number(caso.ficha_id)}">${desenho}</a>`
            : `<button ${alvo} type="button" data-consultar="${key}">${desenho}</button>`;
        const resumo = fonte?.achou ? texto(fonte.resumo) : cobertura[estado];
        return `${controle}<div class="casoDica" id="${id}" role="tooltip" popover="manual">
            <b>${nome}</b><span>${esc(resumo)}</span>
            <strong>${fonte ? "Abrir na Ficha" : "Consultar" + custo(tipo, key)}</strong></div>`;
    }

    function fecharDica() {
        if (dica?.matches(":popover-open")) dica.hidePopover();
        dica = null;
    }

    function abrirDica(e) {
        const alvo = e.target.closest(".casoFonte[aria-describedby]");
        if (!alvo || dica === alvo.nextElementSibling) return;
        fecharDica();
        dica = alvo.nextElementSibling;
        dica.showPopover();
        posicionarDica();
    }

    // Tab pode rolar a página logo depois de focusin. Acompanhe o controle
    // enquanto ele continuar em foco na área visível.
    function posicionarDica(evento) {
        if (!dica) return;
        const alvo = dica.previousElementSibling;
        const { left, top, bottom } = alvo.getBoundingClientRect();
        if (evento && (!alvo.matches(":focus-visible") || bottom <= 0 || top >= innerHeight)) return fecharDica();
        const x = Math.min(left - 10, innerWidth - dica.offsetWidth - 12);
        const y = bottom + 8 + dica.offsetHeight <= innerHeight ? bottom + 8 : top - dica.offsetHeight - 8;
        dica.style.left = Math.max(12, x) + "px";
        dica.style.top = Math.max(8, y) + "px";
    }

    function proximo(caso, grupos, tipo) {
        const resumo = nome => `<a class="casoPasso" href="#resumo/${Number(caso.id)}">${nome}</a>`;
        if (!caso.ficha_id && (caso.placa || caso.telefone)) {
            const servico = caso.placa ? 1 : 2;
            return `<button class="casoPasso" type="button" data-atalho="${servico}" data-valor="${esc(caso.placa || caso.telefone)}">
                ${caso.placa ? "Identificar Dono" : "Identificar Titular"}</button>`;
        }
        if (!caso.alvo_documento) return resumo("Escolher a Pessoa");
        if (caso.situacao === "consultando") return resumo("Ver o Que Chegou");
        if (caso.situacao === "concluido" || !caso.ficha_id) return resumo("Abrir Caso");
        const falta = goals.find(g => !grupos.has(g.key));
        if (!falta) return `<a class="casoPasso" href="#perfil/${Number(caso.ficha_id)}">Abrir Ficha</a>`;
        return `<button class="casoPasso" type="button" data-consultar="${falta.key}">${rotulo(familias.rotulo(falta.key))}</button>
            ${custo(tipo, falta.key)}`;
    }

    function linha(caso) {
        const tipo = identidadeEstudio.tipo(null, caso.alvo_documento);
        const grupos = caso.ficha_id ? agrupar(caso, tipo) : new Map();
        return `<tr data-caso="${Number(caso.id)}" data-ficha="${Number(caso.ficha_id) || ""}">
            <th scope="row">${identidade(caso)}</th>
            <td><div class="casoFontes">${goals.map(g => quadrado(caso, g, grupos.get(g.key), tipo)).join("")}</div></td>
            <td>${achado(caso)}</td>
            <td>${situacao(caso)}</td>
            <td><div class="casoAcoes">${proximo(caso, grupos, tipo)}${menu(caso)}</div></td>
        </tr>`;
    }

    function legenda() {
        return `<div class="casosLegenda">${Object.entries(cobertura).map(([estado, nome]) =>
            `<span><i data-cobertura="${estado}" aria-hidden="true"></i>${nome}</span>`).join("")}</div>`;
    }

    function tabela(linhas) {
        return `<table class="casosTabela" aria-label="Casos"><thead><tr>${colunas.map(c => `<th scope="col">${c}</th>`).join("")}</tr></thead>
            <tbody>${linhas}</tbody></table>`;
    }

    function rodape(paginacao = "") {
        return `<div class="casosRodape"><div class="casosTeclas">
            <span><kbd>/</kbd> Buscar</span><span><kbd>↑</kbd> <kbd>↓</kbd> Navegar</span>
            <span><kbd>Enter</kbd> Abrir Caso</span><span><kbd>N</kbd> Novo Caso</span>
        </div>${paginacao}</div>`;
    }

    function esqueleto() {
        fecharDica();
        for (const contador of tela.querySelectorAll("[data-filtro] span")) contador.innerHTML = barra(12);
        const texto = (...larguras) => `<div class="es-texto">${larguras.map(l => barra(l)).join("")}</div>`;
        return tabela(repetir(ultimaQuantidade, i => `<tr aria-hidden="true">
            <th>${linhaEsqueleto(caixa(40, 40, 10) + texto(i % 2 ? "76%" : "92%", "66%"), "casoIdentidade")}</th>
            <td><div class="casoFontes">${repetir(goals.length, () => caixa("100%", "var(--lado-fonte)", 7))}</div></td>
            <td><div class="casoAchado">${texto("54%", i % 2 ? "96%" : "82%", "38%")}</div></td>
            <td>${texto("86%", "62%")}</td>
            <td><div class="casoAcoes">${caixa("100%", 44)}${caixa(44)}</div></td>
        </tr>`)) + rodape(ultimaPaginacao ? caixa(125, 30) : "");
    }

    function mostrarAviso() {
        const aviso = $(".casosAviso");
        const n = novidades.size;
        aviso.hidden = !n;
        if (!n) return;
        const [nome] = novidades.values();
        aviso.querySelector("span").innerHTML = n === 1
            ? `<b>1 Caso com Novidade:</b> ${esc(nome)} terminou de consultar`
            : `<b>${n} Casos com Novidade</b>`;
    }

    // A pílula é a única responsável pelo acompanhamento. Preserve a ordem,
    // os controles e o foco até o usuário pedir a nova leitura.
    function atualizarLinhas(lote) {
        const linhas = tela.querySelectorAll(`tr[data-ficha="${Number(lote.pessoaId)}"]`);
        for (const linha of linhas) {
            const estado = linha.querySelector(".casoEstado");
            if (lote.final) {
                novidades.set(linha.dataset.caso, linha.querySelector(".casoNome").textContent);
                if (estado.dataset.estado !== "concluido") {
                    estado.outerHTML = lote.erro
                        ? situacao({ situacao: "andamento" }, lote.situacao)
                        : situacao({ situacao: "novidade" }, "Consulta terminou");
                }
                continue;
            }
            if (estado.dataset.estado === "concluido") continue;
            const faltam = lote.fontes.filter(f => !f.tom || f.ativa).map(f => f.nome);
            const total = lote.fontes.length;
            const feitas = total - faltam.length;
            const anterior = estado.querySelector("progress");
            if (anterior && (feitas < anterior.value || (!feitas && total < anterior.max))) continue;
            estado.outerHTML = situacao({ situacao: "consultando", andamento: { feitas, total, faltam } });
        }
        if (lote.final) mostrarAviso();
    }

    function renderizar({ casos, paginas, contagens }) {
        if (pagina > paginas) {
            pagina = paginas;
            return carregar();
        }
        ultimaQuantidade = casos.length;
        ultimaPaginacao = paginas > 1;
        for (const botao of tela.querySelectorAll("[data-filtro]")) {
            botao.querySelector("span").textContent = contagens?.[botao.dataset.filtro] ?? "";
        }
        fecharDica();
        const semCasos = contagens?.todos === 0 && !busca && filtro === "todos";
        if (semCasos) $("#results").innerHTML = primeiroCaso();
        else if (casos.length) $("#results").innerHTML = tabela(casos.map(linha).join("")) + rodape(paginacaoEstudio(pagina, paginas));
        else $("#results").innerHTML = `<div class="casosVazio">Nenhum caso neste filtro.
            <button class="link" data-limpar>Limpar Filtros</button></div>`;
        novidades.clear();
        mostrarAviso();
        for (const lote of lotes.values()) atualizarLinhas(lote);
        carregarCustos();
    }

    function carregar() {
        clearTimeout(timer);
        const turno = ++versao;
        const bloco = $("#results");
        const params = new URLSearchParams({ modo: "casos", page: pagina, q: busca, situacao: filtro, ordem });
        // Um lote pode terminar com a lista em trânsito. Só a nova resposta
        // pedida depois do evento substitui o respectivo aviso.
        const anteriores = [...lotes.values()].filter(l => l.final);
        return aguardar(bloco, api("/lista?" + params), {
            nome: "casos",
            atual: () => turno === versao,
            desenhar: esqueleto,
            pronto(dados) {
                for (const lote of anteriores) if (lotes.get(lote.id) === lote) lotes.delete(lote.id);
                return renderizar(dados);
            },
            erro(erro) {
                for (const contador of tela.querySelectorAll("[data-filtro] span")) contador.replaceChildren();
                bloco.innerHTML = `<div class="casosVazio" role="alert">${esc(erro.message)}
                    <button class="link" data-recarregar>Tentar Novamente</button></div>`;
            },
        });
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
        main.innerHTML = `${field("Nome, CPF, CNPJ, placa ou telefone", "caseSearch", '<kbd aria-hidden="true">/</kbd>', "Buscar nos casos")}
            <div class="casosOpcoes"><div class="casosFiltros" role="group" aria-label="Filtrar por Situação">
                ${Object.entries(filtros).map(([chave, nome]) => `<button type="button" data-filtro="${chave}" aria-pressed="${chave === filtro}">${nome}<span>${barra(12)}</span></button>`).join("")}
            </div>
            <label>Ordem<select id="ordemCasos"><option value="acao">O Que Pede Ação</option><option value="recentes">Mais Recentes</option></select></label>${legenda()}
            </div>
            <div class="casosAviso" role="status" hidden><span class="grow"></span><button type="button" data-mostrar>Mostrar</button></div>
            <div id="results" aria-live="polite">${tabela("")}</div>`;
        pararLotes = consultas.observarLotes(lote => {
            // Uma falha de rede na pílula não confirma o fim do lote.
            if (lote.erro && !lote.situacao) return lotes.delete(lote.id);
            lotes.set(lote.id, lote);
            atualizarLinhas(lote);
        }, { progresso: true });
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
        main.addEventListener("focusin", abrirDica);
        main.addEventListener("mouseover", abrirDica);
        main.addEventListener("focusout", fecharDica);
        main.addEventListener("mouseout", e => {
            const alvo = e.target.closest(".casoFonte");
            if (alvo && !alvo.contains(e.relatedTarget) && !alvo.matches(":focus-visible")) fecharDica();
        });
        main.addEventListener("keydown", e => {
            if (e.key === "Escape") fecharDica();
        });
        window.addEventListener("scroll", posicionarDica);
        window.addEventListener("resize", fecharDica);
        main.onclick = e => {
            fecharDica();
            const botao = e.target.closest("button");
            if (!botao) return;
            if (botao.hasAttribute("data-limpar")) {
                campo.value = busca = "";
                $(".casosOpcoes").scrollLeft = 0;
                filtrar("todos");
                campo.focus();
            } else if (botao.dataset.filtro) filtrar(botao.dataset.filtro);
            else if (botao.dataset.consultar) consultas.consultarPessoa({
                casoId: Number(botao.closest("[data-caso]").dataset.caso),
                pessoaId: Number(botao.closest("[data-caso]").dataset.ficha), familia: botao.dataset.consultar,
            });
            else if (botao.dataset.atalho) consultas.open(Number(botao.dataset.atalho), null, { valor: botao.dataset.valor });
            else if (botao.dataset.alterar) alterar(botao);
            else if (botao.matches("[data-recarregar], [data-mostrar]")) carregar();
        };
        return carregar();
    }

    function sair() {
        fecharDica();
        window.removeEventListener("scroll", posicionarDica);
        window.removeEventListener("resize", fecharDica);
        pararLotes?.();
        pararLotes = null;
        lotes.clear();
        novidades.clear();
        catalogos.clear();
        tela = null;
        clearTimeout(timer);
        versao++;
    }

    return { mostrar, sair, avatar };
};
