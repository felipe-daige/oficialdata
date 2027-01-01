"use strict";
// Rotas de entrada do piloto. Quadro e perfil profundo continuam no Estúdio.
window.estudioAcervo = function ({
    api,
    esc,
    fmt,
    src,
    goals,
    category,
    compactDocument,
    normalizeText,
    start,
    toast,
    icon,
    setHeader,
    invalidar,
}) {
    // A gravura da gaveta de vínculos usa os traços da identidade compartilhada.
    const traco = window.iconeEstudio.traco;
    const engraving = (drawing) =>
        '<svg class="engraving" aria-hidden="true" viewBox="0 0 108 90" fill="none" stroke="currentColor" stroke-width="1.45" stroke-linejoin="round" stroke-linecap="round">' +
        drawing +
        "</svg>";
    const drawings = [
        engraving(
            '<g class="sheet"><path d="M6 68 20 24 45 31 71 20 94 27 102 72 76 65 48 78Z"/><path class="wash" d="M6 68 20 24 45 31 48 78Z M71 20 94 27 102 72 76 65Z"/></g><path opacity=".5" d="m18 32 25 7m-29 5 29 8m-32 4 35 9M29 28 17 70m19-41L28 73m18-32 25-11m-24 22 25-12m-25 23 27-12m-26 23 27-13M73 37l22 6M74 49l24 6M81 24l7 44m0-42 8 43"/><path class="solid" d="m24 54 10 3-4 11-10-3Z"/><path d="M30 61Q47 77 56 59t24-9" stroke-dasharray="2 4" stroke-width="2"/><ellipse cx="57" cy="55" rx="10" ry="3" class="wash"/><g class="lift"><path class="solid" d="M57 54C50 44 38 33 38 22a19 19 0 0 1 38 0C76 34 64 45 57 54Z"/><circle cx="57" cy="22" r="8" class="sheet"/></g>',
        ),
        engraving(
            '<path class="wash" d="m23 13 57-4 4 65-57 6Z"/><rect class="sheet" x="26" y="6" width="55" height="69" rx="2"/><path d="M30 10h47v61H30ZM35 15h37v51H35Z" stroke-width=".95"/><path d="M45 26h16m-15-6 7-3 7 3Zm2 2v2m4-2v2m5-2v2M41 32h24m-26 6h29m-29 5h25m-25 5h21m-21 5h19" /><path d="M40 63q11-13 7-5t4 1q-4 5 6 2"/><g class="lift"><path class="solid" d="m68 59-6 24 9-5 6 7 3-20 6 17 5-8 8 3-12-23Z"/><circle cx="78" cy="51" r="17" class="sheet"/><circle cx="78" cy="51" r="14" stroke-dasharray="1 2" stroke-width="3"/><circle cx="78" cy="51" r="10" class="solid"/><path d="m73 51 3 3 7-7" stroke="white" stroke-width="2.5"/></g>',
        ),
    ];
    const ink = [
        drawings[0],
        engraving(
            '<path d="M5 65 56 38 103 60 52 87Z" class="wash"/><path d="M8 58 55 32 102 54 54 81Z" class="sheet"/><path d="m14 61 48-26m-20 39 46-26M29 47l43 23M51 35l45 22" opacity=".5"/><path class="wash" d="M30 36v20l27 14 26-14V34L56 19Z"/><path class="sheet" d="m30 36 26-13 1 47-27-14Z"/><path class="solid" d="m22 34 27-26 26 12 16 19-7 3-29-14L29 41Z"/><path class="sheet" d="M30 40 49 15 68 41 56 47 40 40Z"/><path class="wash" d="M30 40 49 15 60 39 56 45Z"/><path d="m49 8 17 22 25 9M38 60V45l10 5v15M64 49l12-6v11l-12 6Z"/><path d="m45 14 8 2 17 20-13 8-29-8Z" class="solid"/><path class="sheet" d="m30 38 16-17 11 24Z"/><path class="solid" d="m42 29 6 2v6l-6-2Z"/>',
        ),
        engraving(
            '<g transform="rotate(-9 50 50)"><path class="wash" d="M12 24h70v48H12z"/><path class="sheet" d="M17 19h70v48H17z"/><path d="M22 25h60v36H22Z"/><circle cx="52" cy="43" r="14" class="wash"/><path d="M54 35c-9-3-11 8-2 8s6 11-3 7m3-19v23M27 30h6m38 25h6" stroke-width="2"/></g><g class="lift"><rect x="57" y="31" width="36" height="51" rx="5" class="solid"/><rect x="62" y="36" width="26" height="11" rx="2" class="sheet"/><path stroke="white" stroke-width="3" d="M64 55h3m7 0h2m7 0h3M64 64h3m7 0h2m7 0h3M64 73h3m7 0h2m7 0h3"/></g>',
        ),
        engraving(
            '<circle cx="53" cy="44" r="39" stroke-dasharray="2 4"/><path d="m19 63 34-43 33 43Z" class="wash"/>' +
                [
                    [20, 62],
                    [86, 62],
                    [53, 21],
                ]
                    .map(
                        ([x, y], i) =>
                            '<g transform="translate(' +
                            x +
                            " " +
                            y +
                            ')"><circle r="17" class="' +
                            (i === 2 ? "solid" : "sheet") +
                            '"/><g transform="translate(-12 -12)" stroke="' +
                            (i === 2 ? "white" : "currentColor") +
                            '" stroke-width="1.8"><path d="' +
                            traco(i === 1 ? "empresa" : "pessoa") +
                            '"/></g></g>',
                    )
                    .join("") +
                "",
        ),
        engraving(
            '<path d="M11 78h86v5H11zM18 71h72v7H18z" class="wash"/><path d="M22 30h64v41H22z" class="sheet"/>' +
                [22, 40, 58, 76]
                    .map(
                        (x) =>
                            '<path transform="translate(' +
                            x +
                            ' 0)" class="wash" d="M0 34h10v34H0zM-2 34h14v5H-2zM-2 65h14v6H-2zM5 42v20"/>',
                    )
                    .join("") +
                '<path class="solid" d="M12 26 54 5 96 26v6H12Z"/><path stroke="white" d="M23 26h62L54 11Z"/><circle cx="54" cy="20" r="3" fill="white"/>',
        ),
        drawings[1],
    ];
    const root = document.querySelector("#odstudio"),
        $ = (s) => root.querySelector(s);
    const sections = ["inicio", "casos", "pessoas", "consultas"];
    const names = ["Localizar", "Buscar Bens", "Ver Dívidas", "Ver Vínculos", "Processos", "Certidões"];
    // A consulta rural é avulsa. Não acrescenta uma pendência de cobertura à Lista de Casos.
    const consultasAvulsas = [
        ...goals.map((g, i) => ({ ...g, nome: names[i] })),
        { key: "rural", nome: "Ver Imóvel Rural", title: "Imóvel Rural", icon: "rural", hint: "SIGEF, CAR, CCIR e CIB" },
    ];
    const previa = ["Pesquisa Prévia", "Buscar por CPF ou CNPJ"];
    const states = { andamento: "Em Andamento", concluido: "Concluído" };
    const action = (key, label, cls = "link", attrs = "") =>
        `<button type="button" data-act="${key}" class="${cls}" ${attrs}>${label}</button>`;
    const link = (href, label, cls = "link", attrs = "") =>
        `<a href="${esc(href)}" class="${cls}" ${attrs}>${label}</a>`;
    const pair = (title, sub) =>
        `<span class="grow stack"><b>${esc(title)}</b><span class="sub">${esc(sub)}</span></span>`;
    const heading = (title, right = "") => `<div class="cap flex space"><h2>${title}</h2>${right}</div>`;
    const field = (placeholder, id, submit = "", label = placeholder, classe = "field") =>
        `<div class="${classe}">${icon("busca")}<input id="${id}" type="search" maxlength="100" autocomplete="off" aria-label="${label}" placeholder="${placeholder}">${submit}</div>`;
    const chips = (options, chosen, attr) =>
        `<div class="chips">${Object.entries(options)
            .map(([key, value]) =>
                action(
                    attr + ":" + key,
                    value,
                    key === chosen ? "active" : "",
                    `aria-pressed="${key === chosen}"`,
                ),
            )
            .join("")}</div>`;
    const semNome = (p) => !p.nome?.trim() || compactDocument(p.nome.trim()) === p.documento;
    const avatar = (p) =>
        identidadeEstudio.letras(semNome(p) ? "" : p.nome, identidadeEstudio.tipo(p.tipo_pessoa, p.documento));
    const personName = (p) => {
        if (!semNome(p)) return nomeEstudio(p.nome.trim(), p.documento || p.tipo_pessoa);
        return p.documento.length === 11 ? "Nome não informado" : "Razão social não informada";
    };
    const personLabel = (p) => (p.documento.length === 11 ? "CPF " : "CNPJ ") + fmt(p.documento);
    const day = dataEstudio.dia;
    const empty = (msg) => `<div class="blank sub">${esc(msg)}</div>`;
    const arrow = '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>';
    const stages = ["Ficha", "Consulta", "Resultado"];
    const gaveta = window.EstudioGaveta.criar();
    gaveta.el.addEventListener("gaveta:fechada", () => {
        clearTimeout(dialogState?.delay);
        dialogState = null;
    });
    let epoch = 0,
        synced = false,
        syncing = null,
        caseData = null,
        dialogState = null,
        peopleRequest = 0,
        delay;
    let activeRoute,
        peoplePage = 1,
        peopleType = "",
        peopleQuery = "";
    let registro;
    const consultas = window.estudioConsultas({
        api, icon, esc, toast, root, fmt, queryPeople, invalidar,
        objetivos: consultasAvulsas,
        novoCaso: (query, voltar) => start(query, null, voltar),
        registrarNoCaso(id, pessoaId, texto) {
            if (activeRoute === "resumo" && caseData?.id === id) return anotarConsulta(pessoaId, texto);
            registro = { id, pessoaId, texto };
            location.hash = "#resumo/" + id;
        },
    });
    const casos = window.estudioCasos({
        api, esc, icon, day, field, caseIdentity, compactDocument, normalizeText, consultas, goals, toast,
        primeiroCaso: inicioInvestigacao,
        iniciais: identidadeEstudio.iniciais,
    });
    const resumo = window.estudioResumo({ api, esc, icon, toast, membros: renderMembers, atual: () => caseData, consultas });
    window.estudioAcervo.alvos = {
        consultarPessoa: consultas.consultarPessoa,
        direta: consultas.open,
        motivos: consultas.familias.motivos,
        alterou() {
            invalidar();
            if (!root.hidden && activeRoute === "pessoas" && $("#results")) peopleList();
        },
    };
    function leave() {
        epoch++;
        ultimaBusca = null;
        casos.sair();
        clearTimeout(delay);
        closePanel();
        root.hidden = true;
        root.innerHTML = "";
        caseData = null;
    }
    function chrome() {
        return '<div class="wrap page" id="workspace"></div>';
    }
    function inicioInvestigacao() {
        const objetivos = consultasAvulsas.map((g, i) => action("goal:" + i,
            `<span class="casoObjetivo">${icon(g.icon)}</span>${pair(tituloEstudio(g.title), g.hint)}`,
            "", `data-goal="${g.key}"`)).join("");
        const adicionar = action("addTarget", icon("plus") + "Adicionar Alvo", "primary", 'aria-haspopup="dialog"');
        return `<section class="casosInicio"><h2>Quem você quer investigar?</h2>
            <p>Comece com um dado. O caso junta tudo o que for achado.</p>
            <form id="quick">${field("CPF, CNPJ, placa, telefone ou nome", "target")}${adicionar}</form>
            <div class="goals">${objetivos}</div></section>`;
    }
    function home() {
        return estudioInicio.montagem({ icon, field });
    }
    const phoneLabel = (value) => value.replace(/^(\d{2})(\d{4,5})(\d{4})$/, "($1) $2-$3");
    function caseIdentity(c) {
        if (c.placa) return [c.placa, "Placa do Veículo"];
        if (c.telefone) return [phoneLabel(c.telefone), "Telefone"];
        const doc = c.alvo_documento;
        const name = [c.alvo_nome, c.nome_ficha, c.nome]
            .map((v) => v?.trim())
            .find((v) => v && compactDocument(v) !== compactDocument(doc || ""));
        if (c.alvo_tipo === "documento" && doc)
            return [nomeEstudio(name, doc) || personName({ documento: doc }), personLabel({ documento: doc })];
        const pending = { nome: "CPF a identificar", razao_social: "CNPJ a identificar" };
        return [nomeEstudio(name, c.alvo_tipo) || "Caso " + c.id, pending[c.alvo_tipo] || [category(c), doc].filter(Boolean).join(" ")];
    }
    const types = { "": "Todos", PF: "Pessoas Físicas", PJ: "Empresas" };
    const filtrosPessoas = (contagens) => [
        ["", peopleQuery ? "Todas" : "Investigadas"], ["PF", "Pessoas Físicas", "pessoa"], ["PJ", "Empresas", "empresa"],
        ["novidades", "Com Novidades", "bell"],
        ...(contagens?.ligadas || peopleType === "ligadas" ? [["ligadas", "Só Ligadas", "rede"]] : []),
    ].map(([tipo, texto, simbolo]) =>
        action("peopleType:" + tipo, (simbolo ? icon(simbolo) : "") + texto
            + (contagens ? ` <span>${Number(contagens[tipo || "todas"])}</span>` : ""), "odPilula",
            `aria-label="${texto}" aria-pressed="${peopleType === tipo}"`)).join("");
    function listView() {
        return `<section class="pessoasPagina">
            <form id="pessoasBusca">
                <label class="pessoasCampo campoGrande">${icon("busca")}
                    <input class="odCampo" id="search" type="search" maxlength="100" autocomplete="off" placeholder="Nome, CPF ou CNPJ" aria-label="Buscar ou investigar">
                </label>
                <button type="button" class="odLink pessoasExemplo" data-exemplo hidden>Ver Exemplo</button>
            </form>
            <div id="filters" class="odPilulas" role="group" aria-label="Filtrar Pessoas">${filtrosPessoas()}</div>
            <div class="pessoasTitulo"><h2 id="pessoasContagem" aria-live="polite"></h2><span class="sub">Mais recentes primeiro</span></div>
            <div id="suaEmpresa" hidden></div>
            <div class="pessoasGrade" id="results" aria-live="polite"></div>
            <section id="outrosAlvos" hidden>${heading("Outros Alvos")}
                <p class="sub pessoasOutros">Placa, telefone e e-mail que ainda não têm dono. Os que têm ficam na ficha da pessoa.</p>
                <div aria-live="polite"></div></section>
        </section>`;
    }
    // A lista e o seletor compartilham a atualização, inclusive ao trocar de tela.
    function sync() {
        if (synced && Date.now() - synced < 30000) return null;
        if (syncing) return syncing;
        let firstChange;
        const task = { changes: 0, first: new Promise((resolve) => { firstChange = resolve; }) };
        syncing = task;
        task.done = (async () => {
            let cursor = { apos: 0, mais: true };
            try {
                while (cursor.mais) {
                    const previous = cursor.apos;
                    cursor = await api("/sincronizar", { apos: previous });
                    if (typeof cursor.mais !== "boolean" || (cursor.mais && !(cursor.apos > previous)))
                        throw Error("Atualização interrompida.");
                    if (cursor.alterado) {
                        task.changes++;
                        firstChange();
                    }
                }
                synced = Date.now();
                return true;
            } catch {
                return false;
            } finally {
                firstChange();
                syncing = null;
            }
        })();
        return task;
    }

    let quantidadePessoas = 40, paginasPessoas;
    function nenhumaPessoa(espera = false) {
        const { barra, caixa } = esqueletoEstudio;
        // A espera de uma busca reserva o mesmo convite que a resposta vazia mostra.
        if (espera && peopleQuery) return `<article class="pessoaConvite">${caixa(40, 40, 10)}
            <div class="pessoaIdentidade">${barra(190, 22)}${barra(300, 18)}</div><span aria-hidden="true" class="es-caixa pessoaConviteEspera"></span></article>`;
        if (espera) return vazioEstudio.espera(!!peopleType, true);
        if (peopleQuery) {
            return `<article class="pessoaConvite"><span class="ico" aria-hidden="true">${icon("busca")}</span><div class="pessoaIdentidade">
                <b>Ninguém com “${esc(peopleQuery)}”</b><span class="sub">Para investigar alguém novo, digite o CPF ou CNPJ.</span></div>
                <button type="button" class="odBotao" data-limpar-busca>Limpar Busca</button></article>`;
        }
        return peopleType ? vazioEstudio({
            icone: "busca", titulo: "Nenhuma Pessoa Neste Filtro", frase: "Veja todas as fichas para começar outra busca.", cartao: true,
            botao: '<button type="button" class="odBotao" data-limpar-filtros>Limpar Filtros</button>',
        }) : vazioEstudio({ icone: "identidade", titulo: "Nenhuma Pessoa Ainda",
            frase: "Digite um CPF ou CNPJ no campo acima para começar.", cartao: true });
    }
    function pessoasPendentes() {
        const { barra, caixa, linha, repetir } = esqueletoEstudio;
        if (!quantidadePessoas) return nenhumaPessoa(true);
        const cartoes = repetir(quantidadePessoas, j => `<article class="pessoaCartao">${linha(
            `<div class="pessoaCartaoTopo">${caixa(40, 40, 20)}
                <div class="pessoaIdentidade"><b>${barra([211, 167, 187, 145][j % 4])}</b><span class="sub">${barra(138)}</span></div></div>
            <div class="pessoaAchados">${caixa([132, 92, 116][j % 3], 30, 8)}</div>`, "es-pessoa",
        )}<div class="pessoaRodape">${barra(90)}${barra(75)}</div></article>`);
        // Grade própria: as linhas de altura igual não esticam a reserva da paginação.
        return paginasPessoas === 1 ? cartoes
            : `<div class="pessoasGrade">${cartoes}</div><div class="es-paginacao" aria-hidden="true">${caixa(156, "100%")}</div>`;
    }
    async function queryPeople(params, current, render, destino, sincronizar = true) {
        const picker = params.modo === "seletor";
        const box = destino || $(picker ? "#pickList" : "#results");
        const url = "/lista?" + new URLSearchParams(params);
        const local = api(url);
        const task = sincronizar ? sync() : null;
        let revision = task?.changes;
        const temItens = r => r.pessoas.length || r.sem_cpf?.length || r.outros_alvos?.itens.length;
        let visible = !!box.querySelector("[data-row]") || (!picker && !!$("#outrosAlvos [data-alvo]"));
        function warn(message) {
            if (!current()) return;
            if (!visible || box.querySelector(".es-pessoa")) box.replaceChildren();
            box.insertAdjacentHTML("afterbegin", '<div class="syncNotice sub"><span>' + esc(message) + "</span>" +
                action(picker ? "pickAgain" : "reloadPeople", "Tentar de Novo") + "</div>");
        }
        // Na primeira importação, espere pelo primeiro lote útil. As atualizações
        // posteriores preservam a lista já disponível e o foco da pessoa.
        async function primeiroLote() {
            const resultado = await local;
            if (!picker && current()) mostrarPropria(resultado.sua_empresa);
            if (!task || !current() || visible || temItens(resultado)) return resultado;
            await task.first;
            if (!current() || revision === task.changes) return resultado;
            revision = task.changes;
            const primeiro = await api(url);
            if (!temItens(primeiro) && current()) await task.done;
            return primeiro;
        }
        try {
            let data = picker ? await local : await esqueletoEstudio.aguardar(box, primeiroLote(), {
                nome: "Pessoas", atual: current, desenhar: pessoasPendentes, pronto: result => result,
            });
            if (!current() || !data) return;
            if (!task) return render(data);
            if (temItens(data)) {
                render(data);
                visible = true;
            }
            async function refresh() {
                if (!current() || revision === task.changes) return;
                revision = task.changes;
                const next = await api(url);
                if (!current() || JSON.stringify(next) === JSON.stringify(data)) return;
                data = next;
                if (temItens(data)) {
                    render(data, visible);
                    visible = true;
                }
            }
            // Sem acervo local, mostrar o primeiro lote útil antes de terminar o histórico.
            if (!visible && picker) {
                await task.first;
                await refresh();
            }
            const ok = await task.done;
            await refresh();
            if (!current()) return;
            if (!ok) warn("Não foi possível atualizar todas as fichas.");
            else if (!temItens(data)) render(data);
        } catch {
            warn(visible ? "Não foi possível atualizar as fichas." : "Não foi possível carregar as fichas.");
        }
    }

    function profileLink(p, extra = "") {
        return link(
            "#perfil/" + Number(p.id),
            avatar(p) +
                pair(personName(p), personLabel(p)) +
                extra +
                '<span class="openLabel">Abrir ficha</span>' +
                icon("arrow"),
            "line",
            'data-row="' + Number(p.id) + '"',
        );
    }
    function casoDaPessoa(p) {
        const lista = p.casos_lista || [];
        const nome = esc(personName(p));
        if (!lista.length) return `<span class="pessoaSemCaso">${icon("folder")}Sem caso</span>`;
        if (lista.length === 1)
            return link("#resumo/" + Number(lista[0].id), icon("folder") + "1 Caso", "pessoaCaso", `aria-label="Ver Resumo de ${nome}"`);
        return `<details class="pessoaCasos"><summary class="pessoaCaso" aria-label="${lista.length} Casos de ${nome}">${icon("folder")}${lista.length} Casos</summary>
            <div>${lista.map(c => link("#resumo/" + Number(c.id), esc(tituloEstudio(c.nome || "Caso " + c.id)), "")).join("")}</div></details>`;
    }
    const chevron = () => icon("arrow");
    const { quando } = dataEstudio;
    const achadosDaPessoa = (p) => (p.achados || []).map(seloResultado).join("");
    function fichaPropria(pessoa) {
        const { id, documento, receita, certidoes, processos, acompanhando_desde, ultima } = pessoa;
        const nome = esc(personName(pessoa));
        const dados = [
            ["Na Receita", receita ? tituloEstudio(receita) : "Sem Consulta"],
            ["Certidões", certidoes || "Sem Consulta"],
            ["Processos", processos || "Sem Consulta"],
            ["Acompanhando", acompanhando_desde ? "Desde " + day(acompanhando_desde + "T12:00:00Z").slice(0, 5) : "Não"],
        ];
        const abrir = id ? `<a class="pessoaAbrir" href="#perfil/${Number(id)}" title="${nome}">${nome}</a>`
            : `<button type="button" class="pessoaAbrir" data-ficha-propria="${esc(documento)}" title="${nome}">${nome}</button>`;
        return `<article class="pessoaPropria">
            <div class="pessoaCartaoTopo"><span class="pessoaAvatar">${avatar(pessoa)}</span><div class="pessoaIdentidade">
                <span class="odChip neutro pessoaSelo">${icon("empresa")}Sua Empresa</span>
                <b>${abrir}</b><span class="sub">${esc(personLabel(pessoa))}</span>
            </div><span class="pessoaChevron">${chevron()}</span></div>
            <dl>${dados.map(([rotulo, valor]) => `<div><dt>${rotulo}</dt><dd title="${esc(valor)}">${esc(valor)}</dd></div>`).join("")}</dl>
            <div class="pessoaPropriaFim">${ultima ? `<span>${icon("clock")}Atualizada em ${esc(day(ultima).slice(0, 5))}</span>` : ""}
                ${abrirOuLigados(pessoa)}</div>
        </article>`;
    }
    function abrirOuLigados(p) {
        const n = Number(p.ligados);
        if (!n) return `<span class="pessoaIr" aria-hidden="true">Abrir Ficha ${chevron()}</span>`;
        return `<button class="odLink pessoaLigados" type="button" data-ligados="${Number(p.id)}" aria-haspopup="dialog"
            aria-label="Ver ${n} ligado${n === 1 ? "" : "s"} de ${esc(personName(p))}">
            ${icon("rede")}${n} Ligado${n === 1 ? "" : "s"} ${chevron()}</button>`;
    }
    function rodapePessoa(p) {
        const v = p.vinculo;
        if (v?.texto) return v.texto + (v.em && !p.ligados ? ", " + day(v.em).slice(0, 5) : "");
        return quando(p.ultima, p.ligados > 0);
    }
    function cartaoPessoa(pessoa) {
        const novidades = Number(pessoa.novidades) || 0;
        const texto = novidades + (novidades === 1 ? " Novidade" : " Novidades");
        const nome = esc(personName(pessoa));
        // Um selo só: a novidade vence a descoberta.
        const selo = novidades ? `<span class="odChip pessoaSelo pessoaNovidade">${icon("bell")}${texto}</span>`
            : pessoa.investigada !== true && peopleType !== "ligadas" && /descobert|vínculo|sóci[oa]/i.test(pessoa.papel || "") ? '<span class="odChip neutro pessoaSelo">Descoberta</span>' : "";
        const casos = pessoa.casos_lista || [];
        // Sem achados no cartão ou só com cadastro: abre o Completar Ficha da própria pessoa.
        const completar = pessoa.completar ? `<button type="button" class="pessoaCompletar" data-completar-ficha="${Number(pessoa.id)}"
            ${casos.length === 1 ? `data-caso="${Number(casos[0].id)}"` : ""} aria-haspopup="dialog" aria-label="Completar Ficha de ${nome}">${icon("plus")}Completar Ficha</button>` : "";
        const rodape = rodapePessoa(pessoa);
        return `<article class="pessoaCartao pessoaLinha">
            <div class="pessoaCorpo">
                <a class="pessoaFicha" data-row="${Number(pessoa.id)}" href="#perfil/${Number(pessoa.id)}"
                    aria-label="${nome}${novidades ? ", " + texto : ""}">
                    <div class="pessoaCartaoTopo"><span class="pessoaAvatar">${avatar(pessoa)}
                        ${novidades ? `<span class="odContador pessoaBolha" aria-hidden="true">${novidades}</span>` : ""}
                    </span><div class="pessoaIdentidade"><b title="${nome}">${nome}</b>
                        <span class="sub">${esc(personLabel(pessoa))}</span></div>${selo}
                        <span class="pessoaChevron">${chevron()}</span>
                    </div>
                </a>
                <div class="pessoaAchados">${achadosDaPessoa(pessoa)}${completar}</div>
            </div>
            <div class="pessoaRodape">
                ${rodape ? `<span class="pessoaQuando" title="${esc(rodape)}">${icon("clock")}<span>${esc(rodape)}</span></span>` : ""}
                <div class="pessoaAcoesRodape">
                    ${casos.length || !(pessoa.ligados || (pessoa.vinculo && !pessoa.investigada)) ? casoDaPessoa(pessoa) : ""}
                    ${abrirOuLigados(pessoa)}
                </div>
            </div>
        </article>`;
    }
    // Ficha só com o nome: a falta do CPF fica no lugar do documento.
    function cartaoSemCpf(ficha) {
        const nome = esc(nomeEstudio(ficha.valor, "PF")), href = "#nome/" + Number(ficha.id);
        return `<article class="pessoaCartao pessoaLinha">
            <div class="pessoaCorpo"><a class="pessoaFicha" data-row="n${Number(ficha.id)}" href="${href}" aria-label="${nome}, Sem CPF">
                <div class="pessoaCartaoTopo"><span class="pessoaAvatar">${identidadeEstudio.letras(ficha.valor, "PF")}</span>
                    <div class="pessoaIdentidade"><b title="${nome}">${nome}</b>${seloResultado({ estado: "at", texto: "Sem CPF" })}</div>
                    <span class="pessoaChevron">${chevron()}</span></div></a></div>
            <div class="pessoaRodape"><span class="pessoaQuando">${icon("clock")}<span>${esc(quando(ficha.ultima))}</span></span>
                <div class="pessoaAcoesRodape">${casoDaPessoa({ nome: ficha.valor, casos_lista: ficha.caso_id ? [{ id: ficha.caso_id, nome: ficha.caso_nome }] : [] })}
                    ${abrirOuLigados({})}</div></div>
        </article>`;
    }
    function mostrarPropria(pessoa) {
        const propria = $("#suaEmpresa");
        if (!propria) return;
        propria.hidden = !pessoa;
        const html = pessoa ? fichaPropria(pessoa) : "";
        if (propria.innerHTML !== html) propria.innerHTML = html;
    }
    let ultimaBusca = null;
    // CPF de exemplo do desenho (dígitos válidos). Só preenche o campo.
    const exemploPessoas = "12345678909";
    function peopleList() {
        clearTimeout(delay);
        const turn = epoch,
            seq = ++peopleRequest;
        const box = $("#results");
        box.querySelector(".syncNotice")?.remove();
        return queryPeople(
            { q: peopleQuery, tipo: peopleType, page: peoplePage, modo: "lista", cartoes: 1, ...(!peopleType && { outros_alvos: 1 }) },
            () => turn === epoch && seq === peopleRequest,
            (r) => {
                const focus = document.activeElement?.dataset.row;
                const semCpf = r.sem_cpf || [];
                quantidadePessoas = r.pessoas.length + semCpf.length;
                paginasPessoas = r.paginas;
                const secao = $("#outrosAlvos");
                secao.hidden = !r.outros_alvos?.itens.length;
                window.EstudioAlvos.listarGuardados(secao.lastElementChild, r.outros_alvos, { busca: peopleQuery, semDono: true });
                mostrarPropria(r.sua_empresa);
                const filtro = document.activeElement?.dataset.act;
                $("#filters").innerHTML = filtrosPessoas(r.contagens);
                if (filtro?.startsWith("peopleType:")) {
                    $("#filters").querySelector('[aria-pressed=true]')?.focus({ preventScroll: true });
                }
                const alvo = window.EstudioAlvos.reconhecer(peopleQuery);
                const documento = ["cpf", "cnpj"].includes(alvo.tipo) ? alvo.valor : "";
                const id = r.ficha_exata ?? (r.sua_empresa?.documento === documento ? r.sua_empresa.id : null)
                    ?? r.pessoas.find(p => p.documento === documento)?.id;
                ultimaBusca = { termo: peopleQuery, documento, id };
                const novo = documento && !id && r.sua_empresa?.documento !== documento;
                const count = r.total_pessoas ?? r.pessoas.length;
                $("#pessoasContagem").textContent = novo ? "Pessoa Nova"
                    : count === 0 ? "Nenhuma Pessoa" : count === 1 ? "1 Pessoa" : count + " Pessoas";
                const tipo = documento.length === 11 ? "pessoa" : "empresa";
                $("[data-exemplo]").hidden = !!(peopleQuery || peopleType || peoplePage > 1 || quantidadePessoas);
                // O exemplo mostra o convite, mas não abre investigação de um CPF que ninguém digitou.
                const exemplo = documento === exemploPessoas;
                const convite = novo ? `<article class="pessoaConvite novo">${identidadeEstudio.avatar(tipo)}<div class="pessoaIdentidade">
                    <b>${documento.length === 11 ? "CPF" : "CNPJ"} ${esc(fmt(documento))}</b><span class="sub">${exemplo
                        ? "Exemplo. Digite o CPF ou CNPJ de quem você quer investigar." : "Ainda não está nas suas fichas."}</span></div>
                    <button type="button" class="odBotao principal" ${exemplo ? "disabled" : `data-investigar="${esc(documento)}"`}>${icon("busca")}Investigar</button>
                </article>` : "";
                // A ordem das pessoas é a do servidor: a ficha sem CPF só entra no lugar da data dela.
                const semLugar = [...semCpf];
                const cartoes = r.pessoas.map(p => {
                    const antes = [];
                    while (semLugar.length && !(Date.parse(p.ultima) > Date.parse(semLugar[0].ultima))) antes.push(cartaoSemCpf(semLugar.shift()));
                    return antes.join("") + cartaoPessoa(p);
                }).join("") + semLugar.map(cartaoSemCpf).join("");
                const paginas = paginacaoEstudio(peoplePage, r.paginas);
                const grade = paginas && cartoes ? '<div class="pessoasGrade">' + cartoes + '</div>' : cartoes;
                box.innerHTML = convite + (grade || (secao.hidden && !novo ? nenhumaPessoa() : "")) + paginas;
                if (focus) $('#results [data-row="' + CSS.escape(focus) + '"]')?.focus({ preventScroll: true });
            },
        );
    }
    function catalogHeader() {
        if (location.hash === "#consultas/historico") {
            setHeader("Histórico", {
                back: { label: "Consultas", href: "#consultas" },
                actions: link("#consultas", icon("busca") + '<span class="studioWide">Nova Consulta</span>', "odBotao principal", 'id="novaConsulta" aria-label="Nova Consulta" title="Nova Consulta"'),
            });
        } else {
            setHeader("Consultas", {
                actions: link("#consultas/historico", icon("clock") + '<span class="studioWide">Histórico</span>', "odBotao", 'id="history" aria-label="Histórico" title="Histórico"'),
            });
        }
    }
    async function show(name, id) {
        const turn = epoch;
        const anotacao = registro;
        registro = null;
        activeRoute =
            name === "resumo" && /^\d+$/.test(id) ? name : sections.includes(name) ? name : "inicio";
        root.hidden = false;
        root.innerHTML = chrome();
        root.append(gaveta.el);
        const main = $("#workspace");
        window.scrollTo(0, 0);
        try {
            if (activeRoute === "resumo") {
                setHeader("Caso " + Number(id), { back: { label: "Casos", href: "#casos" }, pageTitle: false });
                resumo.abertura(main, id);
                return await esqueletoEstudio.aguardar(main, api("/resumo/" + id + "?leitura=1"), {
                    nome: "Caso", atual: () => turn === epoch,
                    pronto(data) {
                        caseData = data;
                        resumo.desenhar(main);
                        if (anotacao?.id === data.id) anotarConsulta(anotacao.pessoaId, anotacao.texto);
                        if (!data.rede) loadLinks(data);
                    },
                });
            }
            if (activeRoute === "consultas") {
                catalogHeader();
                main.className = "catalogHost";
                await consultas.show(main);
                return;
            }
            const people = activeRoute === "pessoas";
            if (people) {
                setHeader("Pessoas");
            } else if (activeRoute === "inicio") {
                // O Novo Caso é um dos atalhos do Início.
                setHeader("Início", { isHome: true, pageTitle: false });
            } else {
                setHeader("Casos", { actions: action("new", icon("plus") + "Novo Caso", "odBotao principal", 'aria-haspopup="dialog"') });
                document.querySelector("#studioActions [data-act=new]").onclick = () => openNew();
            }
            if (activeRoute === "casos") return casos.mostrar(main);
            main.innerHTML = people ? listView() : home();
            if (people) {
                $("#search").value = peopleQuery;
                return peopleList();
            }
            main.classList.add("inicioPagina");
            return estudioInicio.ligar({ area: main, api, esc, icon, avatar: casos.avatar, identidade: caseIdentity, nome: tituloEstudio });
        } catch (e) {
            if (turn === epoch)
                ($("#recent") || main).innerHTML =
                    vazioEstudio({ icone: "falha", titulo: "Não Foi Possível Carregar", frase: e.message,
                        botao: action("retry", "Tentar de Novo", "odBotao principal"), cartao: true });
        }
    }
    function renderMembers(c) {
        const caixa = $("#casePeople");
        const lista = c.fichas.map(p => profileLink(p)).join("");
        caixa.innerHTML = lista || (c.outros_alvos?.itens.length ? "" :
            empty(c.rede ? "Nenhuma ficha vinculada." : "Atualizando fichas…"));
        const alvos = document.createElement("div");
        caixa.append(alvos);
        window.EstudioAlvos.listarGuardados(alvos, c.outros_alvos, { caso: c.id });
    }
    function refreshMembers({ detail }) {
        const ids = detail?.casos || [Number(detail?.caso?.id)];
        if (!caseData || !ids.includes(Number(caseData.id))) return;
        // Ignorar respostas anteriores e atualizar uma única vez ao colar uma lista.
        const c = caseData = { ...caseData };
        queueMicrotask(() => {
            if (c === caseData) loadLinks(c);
        });
    }
    document.addEventListener("estudio:alvo-adicionado", refreshMembers);
    document.addEventListener("estudio:alvo-desfeito", refreshMembers);
    document.addEventListener("estudio:outros-alvos", refreshMembers);
    // Pistas e pessoas do caso. O caso sem CPF ou CNPJ não tem a seção de Pistas.
    async function loadLinks(c) {
        $("#caseLinks")?.setAttribute("aria-busy", "true");
        $("#rsmLigacoesFalha")?.replaceChildren();
        let conhecidas = c.fichas;
        try {
            const data = await api("/resumo/" + c.id + "/ligacoes", {});
            if (caseData !== c) return;
            const fichas = JSON.stringify(c.fichas) !== JSON.stringify(data.fichas);
            const changed = fichas || JSON.stringify(c.outros_alvos) !== JSON.stringify(data.outros_alvos);
            conhecidas = data.fichas;
            const guardar = () => Object.assign(c, { rede: data.rede, pistas: data.pistas, pessoas: data.pessoas,
                fichas: data.fichas, outros_alvos: data.outros_alvos });
            // Pessoa nova muda a leitura: o caso sem CPF ou CNPJ pode passar a ter uma.
            if (fichas && activeRoute === "resumo") {
                const { leitura } = await api("/resumo/" + c.id + "?leitura=1");
                if (caseData !== c) return;
                // A abertura já gravou a visita, então esta leitura volta sem Novo. Os marcadores da primeira valem.
                const novos = new Set([...(c.leitura?.perguntas || []), ...(c.leitura?.mais_perguntas || [])]
                    .filter((p) => p.novo).map((p) => p.familia));
                for (const p of leitura ? [...leitura.perguntas, ...leitura.mais_perguntas] : []) p.novo ||= novos.has(p.familia);
                // Só agora: se a releitura falha, "Tentar de Novo" ainda enxerga a ficha nova.
                guardar();
                c.leitura = leitura;
                return resumo.desenhar();
            }
            guardar();
            if (changed || !data.fichas.length) renderMembers(c);
            resumo.atualizarLigacoes(c);
        } catch (error) {
            if (caseData !== c) return;
            if (!conhecidas.length && !c.outros_alvos?.itens.length) $("#casePeople").innerHTML = empty("Nenhuma ficha salva ainda.");
            // Caso sem CPF ou CNPJ não tem a seção de Pistas: a falha aparece na conclusão.
            const caixa = $("#caseLinks") || $("#rsmLigacoesFalha");
            if (caixa) caixa.innerHTML = empty(error.message) + action("retryLinks", "Tentar de Novo");
        } finally {
            if (caseData === c) $("#caseLinks")?.removeAttribute("aria-busy");
        }
    }
    // Arquivar não apaga nada: o caso continua abrindo por aqui e pelo link.
    async function arquivarCaso(arquivado, c = caseData, desfazendo = false) {
        const r = await api("/caso/" + c.id, { arquivado }, "PATCH");
        c.arquivado = r.arquivado;
        if (caseData !== c || activeRoute !== "resumo") return;
        resumo.desenhar();
        resumo.atualizarRastro(c.id);
        $(".rsmTopo summary").focus({ preventScroll: true });
        if (!desfazendo) toast(arquivado ? "Caso arquivado" : "Caso desarquivado", { desfazer: () => arquivarCaso(!arquivado, c, true).catch((e) => toast(e.message, { estado: "falhou" })) });
    }
    function definirResponsavel() {
        const d = openPanel("responsavel"), c = caseData;
        const corpo = document.createElement("div");
        corpo.className = "modoEstudio";
        corpo.innerHTML = `<fieldset><legend>Responsável</legend><div class="mt" id="responsavelCaso">
            ${c.membros.map((m) => `<button type="button" data-membro="${Number(m.id)}" aria-pressed="${m.id === c.responsavel?.id}">${esc(m.nome)}</button>`).join("")}
            </div></fieldset><div role="alert" class="derr"></div>`;
        const botoes = corpo.querySelectorAll("[data-membro]");
        for (const botao of botoes) botao.onclick = () => {
            for (const item of botoes) item.setAttribute("aria-pressed", String(item === botao));
        };
        corpo.append(estudioModos.contexto(tituloEstudio(c.nome)));
        const salvar = estudioModos.botao("Salvar no Caso");
        salvar.dataset.act = "salvarResponsavel";
        d.el.classList.remove("drawer");
        gaveta.abrir({
            titulo: "Responsável", apoio: "Definir", selo: "equipe", tamanho: "menor", corpo, pe: salvar,
            origem: $(".rsmTopo summary"),
        });
        corpo.querySelector("[aria-pressed=true]")?.focus({ preventScroll: true });
    }
    async function salvarResponsavel(d) {
        const c = caseData, corpo = $("#responsavelCaso").closest(".modoEstudio");
        corpo.inert = true;
        try {
            const r = await api("/caso/" + c.id, { responsavel: Number($("#responsavelCaso [aria-pressed=true]").dataset.membro) }, "PATCH");
            if (caseData !== c) return;
            Object.assign(c, { responsavel: r.responsavel, membros: r.membros });
            if (d === dialogState) closePanel();
            resumo.desenhar();
            resumo.atualizarRastro(c.id);
            toast("Responsável: " + r.responsavel.nome);
        } finally {
            corpo.inert = false;
        }
    }
    function closePanel() {
        gaveta.dispensar();
    }
    function openPanel(mode, extra = {}) {
        clearTimeout(dialogState?.delay);
        dialogState = { el: gaveta.el, mode, step: 0, query: "", type: "", page: 1, seq: 0, ...extra };
        return dialogState;
    }
    function arte(html) {
        const molde = document.createElement("template");
        molde.innerHTML = html;
        return molde.content;
    }
    function panel(d, title, content, foot = "", intro = "", steps = false) {
        const corpo = document.createElement("div");
        corpo.innerHTML = (steps ? '<div class="dsteps">' + stages.map((v, i) =>
            `<span class="${i === d.step ? "now" : i < d.step ? "done" : ""}" ${i === d.step ? 'aria-current="step"' : ""}><b>${i < d.step ? "✓" : i + 1}</b>${v}</span>`
        ).join("<em></em>") + "</div>" : "") + content + '<div role="alert" class="derr"></div>';
        const pe = document.createElement("div");
        pe.className = "acoesAcervo";
        pe.innerHTML = foot;
        const voltar = d.step === 2 ? () => review(d) : d.step === 1 ? () => pickPerson(d) : d.voltar;
        d.el.classList.add("drawer");
        gaveta.abrir({
            titulo: title, apoio: d.mode === "property" ? previa[1] : "",
            corpo, pe, selo: intro ? arte(intro) : d.mode === "clue" ? "vinculos" : d.mode === "fees" ? "matricula" : "identidade", tamanho: steps ? "largo" : "menor", voltar,
        });
    }
    function anotarConsulta(pessoaId, texto) {
        if (!caseData.fichas.some(f => f.id === pessoaId)) return toast("A ficha não está mais neste caso.", { estado: "falhou" });
        const nota = caseData.layout.nota || "";
        const nova = nota.includes(texto) ? nota : [nota, texto].filter(Boolean).join("\n\n");
        if (nova.length > 10000) return toast("Falta espaço nas anotações do caso.", { estado: "falhou" });
        // O editor conserva a revisão do resumo e só grava quando a pessoa salvar.
        edit("note");
        $("#memo").value = nova;
        $("#memo").setSelectionRange(nova.length, nova.length);
    }
    function edit(mode) {
        const d = openPanel(mode), c = caseData, note = mode === "note";
        const corpo = document.createElement("div");
        corpo.className = "modoEstudio";
        corpo.innerHTML = `${note ? "" : `<fieldset><legend>Situação</legend><div class="mt" id="stateCase">
            ${Object.entries(states).map(([key, v]) =>
                `<button type="button" data-state="${key}" aria-pressed="${key === (c.layout.situacao || "andamento")}">${v}</button>`
            ).join("")}</div></fieldset>`}
            <label>${note ? "Anotação" : "Próxima Ação"}<textarea id="memo" rows="4" maxlength="${note ? 10000 : 140}"
                placeholder="${note ? "O que você verificou?" : "O que falta fazer?"}"></textarea></label>
            <div role="alert" class="derr"></div>`;
        const memo = corpo.querySelector("#memo");
        memo.value = (note ? c.layout.nota : c.layout.tarefa) || "";
        const botoes = corpo.querySelectorAll("[data-state]");
        for (const botao of botoes) botao.onclick = () => {
            for (const item of botoes) item.setAttribute("aria-pressed", String(item === botao));
        };
        corpo.append(estudioModos.contexto(tituloEstudio(c.nome)));
        const salvar = estudioModos.botao("Salvar no Caso");
        salvar.dataset.act = "commit";
        d.el.classList.remove("drawer");
        gaveta.abrir({
            titulo: note ? "Anotações" : "Próxima Ação", apoio: "Registrar",
            selo: note ? "papel" : "tarefa", tamanho: "menor", corpo, pe: salvar,
            origem: $(`[data-act="${mode}"]`),
        });
        memo.focus({ preventScroll: true });
    }
    async function commit(d) {
        const c = caseData, layout = {}, memo = $("#memo");
        if (d.mode === "note") layout.nota = memo.value;
        else {
            layout.tarefa = memo.value.trim();
            layout.situacao = $("#stateCase [aria-pressed=true]").dataset.state;
        }
        const corpo = memo.closest(".modoEstudio");
        corpo.inert = true;
        try {
            const r = await api("/caso/" + c.id, { layout, revisao: c.revisao, resumo: true }, "PUT");
            if (caseData !== c) return;
            Object.assign(c.layout, layout);
            c.revisao = r.revisao;
            const aberto = d === dialogState;
            if (aberto) closePanel();
            resumo.desenhar();
            if (aberto) $(`[data-act="${d.mode}"]`)?.focus({ preventScroll: true });
        } finally {
            corpo.inert = false;
        }
    }
    let fees;
    async function propertyPanel() {
        const d = openPanel("fees");
        function exibir(valores) {
            fees = valores;
            d.uf = Object.keys(fees).includes("SP") ? "SP" : Object.keys(fees)[0];
            renderFees(d);
        }
        if (fees) return exibir(fees);
        d.el.classList.add("drawer");
        const espera = gaveta.esperar({ nome: "Emolumentos", titulo: previa[0], selo: arte(drawings[0]), tamanho: "menor" });
        try {
            const valores = await api("/emolumentos");
            if (d === dialogState && gaveta.vigente(espera)) exibir(valores);
        } catch (error) {
            if (d === dialogState) gaveta.falhar(espera, error.message, propertyPanel);
        }
    }
    // A Pesquisa Prévia: o emolumento de referência do estado antes de escolher a Ficha.
    function renderFees(d) {
        const valor = fees[d.uf].previa;
        const estados = Object.keys(fees).map((v) => `<option ${v === d.uf ? "selected" : ""}>${esc(v)}</option>`).join("");
        panel(
            d,
            previa[0],
            `<div class="fees"><p>Localize matrículas que mencionam um CPF ou CNPJ no estado escolhido.</p>
 <div class="feegrid"><label>Estado<select id="uf">${estados}</select></label></div>
 <div class="amount"><span>Pesquisa Prévia ${esc(d.uf)}</span><b>${Number(valor) > 0 ? moedaEstudio.formatarReais(valor) : "Sem referência"}</b></div>
 <p>ONR / RI Digital. O valor final depende do cartório e do plano. Confira antes de confirmar.</p></div>`,
            action("close", "Fechar") + action("property", "Escolher Ficha", "primary"),
            drawings[0],
        );
    }
    function choose(mode, g = null) {
        const anterior = dialogState;
        const d = openPanel(mode, {
            g,
            voltar: anterior?.mode === "fees" ? () => {
                dialogState = anterior;
                renderFees(anterior);
            } : null,
            query: mode === "attach" ? "" : $("#target")?.value.trim() || "",
        });
        pickPerson(d);
    }
    function flowPanel(d, content, foot) {
        const title = d.mode === "attach" ? "Adicionar ao Caso" : previa[0];
        panel(
            d,
            title,
            content,
            foot,
            ink[d.g] || "",
            d.g !== null,
        );
    }
    function pickPerson(d) {
        d.step = 0;
        flowPanel(
            d,
            `<h3>Escolha uma Pessoa ou Empresa</h3>
 ${field("Nome, CPF ou CNPJ", "findPerson")}${chips(types, d.type, "pickType")}<div id="pickList" aria-live="polite"></div>`,
            action("new", icon("plus") + "Novo Caso") + '<div class="dpages"></div>',
        );
        $("#findPerson").value = d.query;
        $("#findPerson").onkeydown = e => {
            if (e.key === "Escape" && !e.isComposing) {
                e.preventDefault();
                gaveta.fechar();
            }
        };
        if (window.innerWidth > 755) $("#findPerson").focus();
        loadChoices(d);
    }
    function loadChoices(d) {
        clearTimeout(d.delay);
        const seq = ++d.seq;
        const lista = $("#pickList");
        if (lista.querySelector("[data-pick-id]")) lista.inert = true;
        else lista.innerHTML = esqueletoEstudio.fichas();
        $(".dpages").innerHTML = "";
        return queryPeople(
            { q: d.query, tipo: d.type, page: d.page, modo: "seletor" },
            () => d === dialogState && seq === d.seq && !d.step,
            (r, refresh) => {
                d.rows = r.pessoas;
                d.pages = r.paginas;
                showChoices(d, refresh);
            },
        ).finally(() => { if (seq === d.seq) lista.inert = false; });
    }
    function showChoices(d, refresh) {
        const body = d.el.querySelector(".corpo");
        const box = body.querySelector("#pickList");
        if (!box || !d.rows) return;
        const focus = document.activeElement?.dataset.pickId;
        if (!refresh) body.scrollTop = 0;
        let stop = 0;
        box.inert = false;
        box.replaceChildren();
        const taken = new Set((caseData?.fichas || []).map((p) => p.id));
        while (stop < d.rows.length) {
            const p = d.rows[stop],
                included = d.mode === "attach" && taken.has(p.id);
            box.insertAdjacentHTML(
                "beforeend",
                action(
                    "pick:" + stop,
                    avatar(p) +
                        pair(personName(p), personLabel(p)) +
                        (included ? "Já incluída" : icon("arrow")),
                    "line",
                    'data-pick-id="' + Number(p.id) + '"' + (included ? " disabled" : ""),
                ),
            );
            stop++;
        }
        if (!d.rows.length)
            box.innerHTML =
                empty("Nenhuma ficha encontrada. Use o documento completo para iniciar um novo caso.") +
                link("#casos", "Ver casos");
        d.el.querySelector(".dpages").innerHTML = paginacaoEstudio(d.page, d.pages);
        if (focus) box.querySelector('[data-pick-id="' + Number(focus) + '"]')?.focus({ preventScroll: true });
    }
    function target(d) {
        return `<div class="flex dperson">${avatar(d.p)}${pair(personName(d.p), personLabel(d.p))}${action("swap", "Trocar")}</div>`;
    }
    const keyMatches = (d, key) => d.mode === "property" && key === "pesquisa_previa_bens";
    async function pick(d, i) {
        const p = d.rows[i];
        if (d.mode === "attach") {
            const c = caseData;
            await api("/caso/" + c.id + "/pessoas", { pessoa: p.id });
            if (c !== caseData) return;
            if (d === dialogState) closePanel();
            loadLinks(c);
            return;
        }
        d.p = p;
        d.step = 1;
        flowPanel(d, target(d) + esqueletoEstudio.naGaveta("Catálogo"), action("swap", "Voltar"));
        const catalog = await api("/catalogo/" + p.id);
        if (d !== dialogState || d.step !== 1 || d.p !== p) return;
        d.items = catalog.filter((c) =>
            keyMatches(d, c.chave, [c.grupo, c.nome, c.marca?.nome].join(" ")),
        );
        d.choice = "";
        review(d);
    }
    function review(d) {
        d.step = 1;
        const available = d.items
            .map(
                (c, i) => c.estado === "restrita"
                    ? `<div class="doption odLinhaRestrita odLinhaPedir">${icon("cadeado")}<b>${esc(tituloEstudio(c.nome))}</b>${window.acessoRestrito(c)}</div>`
                    : `<label class="doption">${icon(goals[d.g].icon)}${pair(tituloEstudio(c.nome), c.preco_label || "Ver preço na revisão")}<input type="radio" name="origin" value="${i}" ${d.choice === String(i) ? "checked" : ""}></label>`,
            )
            .join("");
        flowPanel(
            d,
            target(d) +
                `<h3>O que você quer verificar?</h3>
 <label class="doption">${icon("folder")}${pair("Consultar o acervo", "Dados já disponíveis sem cobrança")}<input type="radio" name="origin" value="" ${d.choice === "" ? "checked" : ""}></label>
 ${available ? "<p>Ou escolha uma fonte para revisar uma nova consulta.</p>" + available : empty("Nenhuma nova fonte disponível neste filtro.")}
 <p>Nada será cobrado nesta etapa.</p>`,
            action("swap", icon("back") + "Voltar") +
                action("result", d.choice === "" ? "Ver resultado" : "Revisar fonte", "primary"),
        );
    }
    function stored(d, f, profile) {
        const network = profile.rede,
            nodes = new Map(network.nos.map((n) => [n.id, n])),
            rows = new Map();
        for (const edge of network.arestas) {
            if (![edge.de, edge.para].includes(network.raiz)) continue;
            const n = nodes.get(edge.de === network.raiz ? edge.para : edge.de);
            if (!n) continue;
            const info = n.tipo_informacao;
            const sources = edge.fontes || [edge.fonte || edge.origem];
            if (!(n.estado === "bem" || n.bem) || !sources.includes("pesquisa_previa_bens")) continue;
            const label = info ? n.sub || n.rotulo
                : ["PF", "PJ"].includes(n.tipo_pessoa) ? nomeEstudio(n.rotulo, n.documento || n.tipo_pessoa || n.id) : n.rotulo;
            const meta = [edge.rotulo, ...sources.map(src), edge.visto_em].filter(Boolean).join(", ");
            const related = profile.pessoas[n.id];
            rows.set(
                n.id,
                related
                    ? link("#perfil/" + Number(related), pair(label, meta) + icon("arrow"), "ditem")
                    : `<div class="ditem">${pair(label, meta)}</div>`,
            );
        }
        for (const item of f.dados.historico || []) {
            if (!keyMatches(d, item.chave, item.origem)) continue;
            const data = pair(
                item.indicador?.label || item.resultado_rotulo || item.estado,
                [item.origem, item.consultado_em].filter(Boolean).join(", "),
            );
            rows.set(
                "history:" + item.chave + ":" + item.consultado_em,
                item.detalhes_url
                    ? link(item.detalhes_url, data + icon("arrow"), "ditem")
                    : `<div class="ditem">${data}</div>`,
            );
        }
        return [...rows.values()];
    }
    async function result(d) {
        d.step = 2;
        const c = d.items[d.choice],
            back = action("review", icon("back") + "Voltar");
        if (c) {
            flowPanel(
                d,
                target(d) +
                    `<h3>${esc(tituloEstudio(c.nome))}</h3><p>${esc(tituloEstudio(c.grupo))}, ${esc(c.preco_label || "Preço sob consulta")}</p><p>Na próxima tela, confira os requisitos e o valor final antes de confirmar.</p>`,
                back + link(c.url, "Ir para consulta " + arrow, "primary"),
            );
            return;
        }
        flowPanel(d, target(d) + empty("Lendo o acervo…"), back);
        const p = d.p;
        const [f, profile] = await Promise.all([api("/ficha/" + p.id), api("/perfil/" + p.id, {})]);
        if (d !== dialogState || d.step !== 2 || d.p !== p) return;
        const rows = stored(d, f, profile);
        let body =
            target(d) +
            '<h3>Resultado no acervo</h3><div class="stored">' +
            (rows.join("") ||
                empty("Nenhum registro nesta categoria. Isso não confirma ausência de ocorrências.")) +
            "</div>";
        if (d.items.length) body += action("review", "Ver fontes e preços " + arrow);
        if (profile.caso)
            body += link(
                "#caso/" + Number(profile.caso) + "/" + goals[d.g].key,
                icon("rede") + "Abrir quadro",
                "link fullLink",
            );
        else body += action("startGoal", "Criar caso e abrir quadro", "link fullLink");
        d.retomarResultado = () => flowPanel(d, body, back + link("#perfil/" + Number(p.id), "Abrir Ficha " + arrow, "primary"));
        d.retomarResultado();
    }
    root.addEventListener("paginar", (event) => {
        if (event.target.closest(".dpages")) {
            dialogState.page = event.detail;
            loadChoices(dialogState);
        } else if (event.target.closest("#results")) {
            peoplePage = event.detail;
            peopleList();
            window.scrollTo(0, 0);
        }
    });
    function openNew(d, goal) {
        const termo = d?.p?.documento || d?.query || $("#target")?.value.trim() || "";
        if (!d) return start(termo, goal);
        // O seletor do Acervo continua no mesmo diálogo e recupera a pesquisa ao voltar.
        dialogState = null;
        gaveta.el.classList.remove("drawer");
        start(termo, goal, () => {
            dialogState = d;
            if (d.step === 2 && d.retomarResultado) d.retomarResultado();
            else pickPerson(d);
        }, gaveta);
    }
    async function dispatch(key, d) {
        const [name, param] = key.split(":"),
            i = Number(param);
        switch (name) {
            case "new":
                openNew(d, d?.g != null ? goals[d.g] : null);
                break;
            case "startGoal":
                openNew(d, goals[d.g]);
                break;
            case "close":
                closePanel();
                break;
            case "direta":
                await consultas.open(i);
                break;
            case "fees":
                if (i === 1) await consultas.open(0);
                else await propertyPanel();
                break;
            case "property":
                choose("property", 1);
                break;
            case "task":
            case "note":
                edit(name);
                break;
            case "commit":
                await commit(d);
                break;
            case "arquivar":
            case "desarquivar":
                await arquivarCaso(name === "arquivar");
                break;
            case "responsavel":
                definirResponsavel();
                break;
            case "salvarResponsavel":
                await salvarResponsavel(d);
                break;
            case "retryLinks":
                await loadLinks(caseData);
                break;
            case "clue":
                resumo.compararFontes(caseData, i);
                break;
            case "addCaseTarget":
                window.EstudioAlvos.abrir({ caso: { id: caseData.id, nome: caseData.nome }, origem: $('[data-act="addCaseTarget"]') });
                break;
            case "attach":
                choose("attach");
                break;
            case "swap":
                d.p = null;
                pickPerson(d);
                break;
            case "pickAgain":
                loadChoices(d);
                break;
            case "pick":
                await pick(d, i);
                break;
            case "pickType":
                d.type = param;
                d.page = 1;
                pickPerson(d);
                break;
            case "review":
                review(d);
                break;
            case "result":
                await result(d);
                break;
            case "peopleType":
                peopleType = param;
                peoplePage = 1;
                for (const filtro of $("#filters").querySelectorAll("[data-act]")) {
                    filtro.setAttribute("aria-pressed", String(filtro.dataset.act === "peopleType:" + peopleType));
                }
                await peopleList();
                break;
            case "reloadPeople":
                await peopleList();
                break;
            case "retry":
                leave();
                await show(activeRoute, location.hash.split("/")[1]);
                break;
        }
    }
    root.onclick = async (e) => {
        const menu = $(".pessoaCasos[open]");
        if (menu && !menu.querySelector("div").contains(e.target) && !menu.querySelector("summary").contains(e.target)) menu.open = false;
        const propria = e.target.closest("[data-ficha-propria]");
        if (propria) return window.EstudioAlvos.abrir({ valor: propria.dataset.fichaPropria, origem: "alvo" });
        if (e.target.closest("[data-limpar-filtros]")) {
            $('#filters [data-act="peopleType:"]')?.click();
            $("#search").focus();
            return;
        }
        if (e.target.closest("[data-limpar-busca]")) {
            const campo = $("#search");
            campo.value = "";
            campo.dispatchEvent(new Event("input", { bubbles: true }));
            return campo.focus();
        }
        if (e.target.closest("[data-exemplo]")) {
            const campo = $("#search");
            campo.value = fmt(exemploPessoas);
            campo.dispatchEvent(new Event("input", { bubbles: true }));
            return campo.focus();
        }
        const completarFicha = e.target.closest("[data-completar-ficha]");
        if (completarFicha) {
            const caso = Number(completarFicha.dataset.caso) || undefined;
            return consultas.consultarPessoa({ pessoaId: Number(completarFicha.dataset.completarFicha), casoId: caso, completar: true });
        }
        const investigar = e.target.closest("[data-investigar]");
        if (investigar) {
            investigar.focus({ preventScroll: true });
            return start(investigar.dataset.investigar);
        }
        const ligados = e.target.closest("[data-ligados]");
        if (ligados) return window.estudioLigados(ligados, { api, gaveta, esc, avatar, personName, personLabel, icon, chevron, day });
        const btn = e.target.closest("[data-act]");
        if (!btn) {
            if (e.target.closest("a") && dialogState) closePanel();
            return;
        }
        // Mantenha o botão habilitado para o diálogo devolver o foco ao fechar.
        if (btn.dataset.act === "addTarget") return window.EstudioAlvos.abrir({ valor: $("#target").value.trim() });
        const [acao, indice] = btn.dataset.act.split(":");
        if (acao === "goal") return consultas.familias.buscar(consultasAvulsas[indice].key, $("#target").value.trim());
        const d = dialogState;
        if (d) d.el.querySelector(".derr").textContent = "";
        if (d || !["task", "note", "fees", "new", "clue", "attach", "responsavel"].includes(acao)) btn.disabled = true;
        try {
            await dispatch(btn.dataset.act, d);
        } catch (err) {
            if (err.name === "AbortError" || !btn.isConnected) return;
            if (dialogState && (!d || d === dialogState)) $(".derr").textContent = err.message;
            else if (!d) toast(err.message, { estado: "falhou" });
        } finally {
            btn.disabled = false;
        }
    };
    root.onsubmit = async (e) => {
        e.preventDefault();
        if (e.target.id === "pessoasBusca") {
            const termo = $("#search").value.trim();
            if (ultimaBusca?.termo !== termo) await peopleList();
            if (activeRoute !== "pessoas" || peopleQuery !== termo || ultimaBusca?.termo !== termo || !ultimaBusca.documento) return;
            if (ultimaBusca.id) location.hash = "#perfil/" + Number(ultimaBusca.id);
            else if (ultimaBusca.documento !== exemploPessoas) start(ultimaBusca.documento);
            return;
        }
        if (e.target.id !== "quick") return;
        if (activeRoute === "casos") return $("#quick [data-act=addTarget]").click();
        consultas.familias.buscar(null, $("#target").value.trim());
    };
    root.oninput = (e) => {
        const el = e.target;
        if (el.id === "search") {
            ultimaBusca = null;
            $("#results [data-investigar]")?.closest(".pessoaConvite")?.remove();
            peopleQuery = el.value.trim();
            peoplePage = 1;
            peopleRequest++;
            clearTimeout(delay);
            delay = setTimeout(peopleList, 220);
        }
        if (el.id === "findPerson") {
            const d = dialogState;
            d.query = el.value.trim();
            d.page = 1;
            d.rows = null;
            d.seq++;
            $("#pickList").innerHTML = esqueletoEstudio.fichas();
            $(".dpages").innerHTML = "";
            clearTimeout(d.delay);
            d.delay = setTimeout(() => {
                if (d === dialogState && !d.step) loadChoices(d);
            }, 180);
        }
    };
    root.onchange = (e) => {
        const d = dialogState,
            el = e.target;
        if (el.name === "origin") {
            d.choice = el.value;
            $("[data-act=result]").textContent = d.choice === "" ? "Ver resultado" : "Revisar fonte";
        }
        if (el.id === "uf") {
            d.uf = el.value;
            renderFees(d);
            $("#uf").focus();
        }
    };
    // Um único atalho de busca para Casos, Consultas e seu histórico.
    document.addEventListener("keydown", e => {
        if (root.hidden || e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey || e.isComposing ||
            !["casos", "consultas"].includes(activeRoute)) return;
        const shadow = $("#workspace")?.shadowRoot;
        if (document.querySelector("dialog[open]") || shadow?.querySelector("dialog[open]")) return;
        const alvo = e.composedPath()[0];
        const naBusca = alvo.id === "caseSearch";
        if (alvo.isContentEditable || (alvo.matches("input, textarea, select") && !(naBusca && e.key === "ArrowDown"))) return;
        if (e.key === "/") {
            const busca = activeRoute === "casos" ? $("#target") || $("#caseSearch") :
                shadow?.getElementById(shadow.getElementById("archive")?.hidden ? "search" : "findOld");
            if (!busca || !busca.getClientRects().length) return;
            e.preventDefault();
            busca.focus();
        } else if (activeRoute === "casos") {
            const linha = alvo.closest?.("tr[data-caso]") || alvo.closest?.("tr[data-previa]")?.previousElementSibling;
            if (e.key === "Enter" && !e.repeat && alvo.matches("tr[data-caso]")) {
                e.preventDefault();
                location.hash = "#caso/" + Number(alvo.dataset.caso);
            } else if (e.key.toLowerCase() === "r" && !e.repeat && linha) {
                e.preventDefault();
                location.hash = "#resumo/" + Number(linha.dataset.caso);
            } else if (e.key.toLowerCase() === "n" && !e.repeat) {
                e.preventDefault();
                openNew();
            } else if (e.key.toLowerCase() === "f" && !e.repeat) {
                // F abre a Ficha da linha em foco pelo link da pessoa, que leva o caso junto.
                // Sem ficha, nada acontece.
                const ficha = linha?.querySelector("a.casoPessoa[href]");
                if (!ficha) return;
                e.preventDefault();
                ficha.click();
            } else if (["ArrowUp", "ArrowDown"].includes(e.key)) {
                if (!linha && !naBusca) return;
                const linhas = [...document.querySelectorAll("#results tr[data-caso]")];
                const destino = linhas[naBusca ? 0 : linhas.indexOf(linha) + (e.key === "ArrowDown" ? 1 : -1)];
                e.preventDefault();
                destino?.focus();
            }
        }
    });
    root.onkeydown = (e) => {
        const casosDaLinha = e.key === "Escape" && e.target.closest(".pessoaCasos[open]");
        if (casosDaLinha) {
            casosDaLinha.open = false;
            casosDaLinha.querySelector("summary").focus();
        }
        if (e.target.id === "findPerson" && ["Enter", "ArrowDown"].includes(e.key)) {
            e.preventDefault();
            $("#pickList button:not([disabled])")?.focus();
        }
    };
    return {
        show, leave, catalogHeader, consultarPessoa: consultas.consultarPessoa,
        ofertasQuadro: consultas.familias.ofertasQuadro, observarLotes: consultas.observarLotes,
        proximoPasso: consultas.proximoPasso, verConsulta: consultas.verConsulta,
        paginaResultado: consultas.paginaResultado, sairDaPagina: consultas.sairDaPagina,
    };
};
