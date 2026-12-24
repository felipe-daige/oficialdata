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
    paths,
    setHeader,
    invalidar,
}) {
    // A gravura da gaveta de vínculos usa os traços da identidade compartilhada.
    const traco = (k) => paths[k] || identidadeEstudio.desenho(k) || paths.doc;
    const engraving = (drawing) =>
        '<svg class="engraving" aria-hidden="true" viewBox="0 0 108 90" fill="none" stroke="currentColor" stroke-width="1.45" stroke-linejoin="round" stroke-linecap="round">' +
        drawing +
        "</svg>";
    const drawings = [
        engraving(
            '<g class="sheet"><path d="M6 68 20 24 45 31 71 20 94 27 102 72 76 65 48 78Z"/><path class="wash" d="M6 68 20 24 45 31 48 78Z M71 20 94 27 102 72 76 65Z"/></g><path opacity=".5" d="m18 32 25 7m-29 5 29 8m-32 4 35 9M29 28 17 70m19-41L28 73m18-32 25-11m-24 22 25-12m-25 23 27-12m-26 23 27-13M73 37l22 6M74 49l24 6M81 24l7 44m0-42 8 43"/><path class="solid" d="m24 54 10 3-4 11-10-3Z"/><path d="M30 61Q47 77 56 59t24-9" stroke-dasharray="2 4" stroke-width="2"/><ellipse cx="57" cy="55" rx="10" ry="3" class="wash"/><g class="lift"><path class="solid" d="M57 54C50 44 38 33 38 22a19 19 0 0 1 38 0C76 34 64 45 57 54Z"/><circle cx="57" cy="22" r="8" class="sheet"/></g>',
        ),
        engraving(
            '<g transform="rotate(-10 44 47)"><rect x="22" y="12" width="49" height="66" rx="2" class="wash"/><path d="M26 18h38v55H26Z"/></g><g transform="rotate(5 54 43)"><rect x="30" y="7" width="50" height="67" rx="2" class="sheet"/><path d="M35 12h40v57H35Z M35 26h40M35 32h40M35 44h40M35 58h40M44 26v43M40 16h15m-15 4h21M48 37h20m-20 3h15M48 49h18m-18 4h14M48 63h11" stroke-width="1"/><path d="M65 22h7m-6 0v-4m5 4v-4m-6 0 3-2 4 2Z"/></g><g class="lift"><path d="m80 60 17 17q3 4-2 6l-4-1-16-17" class="solid"/><circle cx="66" cy="51" r="21" class="solid"/><circle cx="66" cy="51" r="17" class="sheet"/><g transform="rotate(5 66 51)"><path d="M51 43h30M50 57h32M57 37v28m5-17h16m-16 5h12M63 62h8" stroke-width="2"/></g></g>',
        ),
        engraving(
            '<path class="wash" d="m23 13 57-4 4 65-57 6Z"/><rect class="sheet" x="26" y="6" width="55" height="69" rx="2"/><path d="M30 10h47v61H30ZM35 15h37v51H35Z" stroke-width=".95"/><path d="M45 26h16m-15-6 7-3 7 3Zm2 2v2m4-2v2m5-2v2M41 32h24m-26 6h29m-29 5h25m-25 5h21m-21 5h19" /><path d="M40 63q11-13 7-5t4 1q-4 5 6 2"/><g class="lift"><path class="solid" d="m68 59-6 24 9-5 6 7 3-20 6 17 5-8 8 3-12-23Z"/><circle cx="78" cy="51" r="17" class="sheet"/><circle cx="78" cy="51" r="14" stroke-dasharray="1 2" stroke-width="3"/><circle cx="78" cy="51" r="10" class="solid"/><path d="m73 51 3 3 7-7" stroke="white" stroke-width="2.5"/></g>',
        ),
    ];
    const folderArt =
        '<svg class="fileArt" viewBox="0 0 52 46" aria-hidden="true"><path fill="#cd8c30" d="M3 9q0-4 4-4h13l6 6h18q4 0 4 4v24H3Z"/><g class="paper"><rect x="8" y="11" width="34" height="24" rx="2" fill="#f9fbff" stroke="#c6b398" transform="rotate(-6 25 24)"/><rect x="7" y="14" width="37" height="22" rx="2" fill="#fff" stroke="#e2ded7"/></g><path fill="url(#manila)" stroke="#d99d3c" d="M3 17h44q3 0 3 3l-2 18q0 3-4 3H7q-4 0-4-4L1 20q0-3 2-3Z"/><path d="M7 23h11" stroke="#fff7d9" stroke-width="3" stroke-linecap="round"/></svg>';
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
        drawings[2],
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
    const highlights = [
        ["Localizar Pessoa", "Endereços e telefones pela Quod", "/images/orgaos/quod-estudio.png"],
        ["Sócios e Empresas", "Participações na Receita Federal", "/images/orgaos/receita-federal.svg"],
        ["Score de Crédito", "CPF ou CNPJ", "/images/orgaos/sollos-estudio.png"],
        ["Protestos", "Títulos protestados na CENPROT", "/images/orgaos/cenprot.png"],
    ];
    const property = [
        ["Pesquisa Prévia", "Buscar por CPF ou CNPJ", "pesquisa_previa_bens"],
        ["Ver Matrícula", "Imagem do Registro", "registradores_matricula_direta"],
        ["Inteiro Teor", "Certidão Digital da Matrícula", "registradores_certidao_direta"],
    ];
    const states = { andamento: "Em Andamento", concluido: "Concluído" };
    const action = (key, label, cls = "link", attrs = "") =>
        `<button type="button" data-act="${key}" class="${cls}" ${attrs}>${label}</button>`;
    const link = (href, label, cls = "link", attrs = "") =>
        `<a href="${esc(href)}" class="${cls}" ${attrs}>${label}</a>`;
    const pair = (title, sub) =>
        `<span class="grow stack"><b>${esc(title)}</b><span class="sub">${esc(sub)}</span></span>`;
    const heading = (title, right = "") => `<div class="cap flex space"><h2>${title}</h2>${right}</div>`;
    const field = (placeholder, id, submit = "", label = placeholder) =>
        `<div class="field">${icon("busca")}<input id="${id}" type="search" maxlength="100" autocomplete="off" aria-label="${label}" placeholder="${placeholder}">${submit}</div>`;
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
    const avatar = (p) =>
        identidadeEstudio.avatar(identidadeEstudio.tipo(p.tipo_pessoa, p.documento));
    const personName = (p) => {
        const nome = p.nome?.trim();
        if (nome && compactDocument(nome) !== p.documento) return tituloEstudio(nome);
        return p.documento.length === 11 ? "Nome não informado" : "Razão social não informada";
    };
    const personLabel = (p) => (p.documento.length === 11 ? "CPF " : "CNPJ ") + fmt(p.documento);
    const day = (value) =>
        value ? new Date(value).toLocaleDateString("pt-BR", { timeZone: "America/Sao_Paulo" }) : "";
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
    let registro, sairRede;
    const consultas = window.estudioConsultas({
        api, icon, paths, esc, toast, root, fmt, queryPeople, invalidar,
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
        // A mesma função de iniciais da gaveta de Adicionar (estudio-alvo-ui.js), exposta pelo módulo.
        iniciais: valor => window.EstudioAlvos?.iniciais(valor) || "",
    });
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
        casos.sair();
        sairRede?.();
        sairRede = null;
        clearTimeout(delay);
        closePanel();
        root.hidden = true;
        root.innerHTML = "";
        caseData = null;
    }
    function chrome() {
        return `<svg aria-hidden="true" style="position:absolute;width:0;height:0"><defs><linearGradient id="manila" x2="0%" y2="100%"><stop stop-color="#ffe198"/><stop offset="1" stop-color="#f4bb55"/></linearGradient></defs></svg>
 <div class="wrap page" id="workspace"></div>`;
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
        // Os atalhos fáceis continuam todos, inclusive o Imóvel Rural.
        const objetivos = consultasAvulsas.map((g, i) => action("goal:" + i,
            `<span class="inicioRedeIcone">${icon(g.icon)}</span>${esc(g.nome)}`, "", `data-goal="${g.key}"`)).join("");
        const botao = '<button class="primary">Investigar</button>';
        const emolumentos = action("fees:3", "Ver Emolumentos " + arrow);
        const imoveis = property.map(([titulo, detalhe], i) => action("fees:" + i,
            `<span class="inicioRegistroIcone">${icon(["home", "doc", "certificate"][i])}</span>${pair(titulo, detalhe)}${arrow}`, "line")).join("");
        const destaques = highlights.map(([titulo, detalhe, arquivo], i) => action("highlight:" + i,
            `<span class="provider"><img src="${arquivo}" alt=""></span>${pair(titulo, detalhe)}${arrow}`, "line")).join("");
        return `<div class="inicioRede">
            <section><h1>Quem você quer investigar?</h1><form id="quick">${field("Nome, CPF ou CNPJ", "target", botao)}</form></section>
            ${estudioRedeInicio.montagem()}
            <section class="inicioRedeObjetivos"><h2>O Que Você Quer Saber</h2><div class="goals">${objetivos}</div></section>
            <section class="inicioRedeAgora"><h2>Agora na Sua Rede</h2><div data-rede-agora aria-live="polite"></div></section>
        </div>
        <div class="inicioRedeResumo">
            <section>${heading("Casos Recentes", link("#casos", "Ver Todos " + arrow))}<div class="box" id="recent" aria-live="polite"></div></section>
            <section>${heading("Registro de Imóveis", emolumentos)}<div class="box">${imoveis}</div></section>
            <section>${heading("Consultas em Destaque", link("#consultas", "Ver Todas " + arrow))}<div class="box">${destaques}</div></section>
        </div>`;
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
            return [tituloEstudio(name) || personName({ documento: doc }), personLabel({ documento: doc })];
        const pending = { nome: "CPF a identificar", razao_social: "CNPJ a identificar" };
        return [tituloEstudio(name) || "Caso " + c.id, pending[c.alvo_tipo] || [category(c), doc].filter(Boolean).join(" ")];
    }
    const status = (s) =>
        `<span class="tag">${s === "arquivado" ? "Arquivado" : states[s] || states.andamento}</span>`;
    // Mais Ações do Resumo, no padrão do menu da Ficha. A linha de Casos não tem menu (#787).
    const maisAcoes = (c) => `<details class="vOptions resumoMais"><summary aria-label="Mais Ações">${icon("more")}</summary><div>
        ${c.membros ? action("responsavel", icon("users") + "Definir Responsável", "link", 'aria-haspopup="dialog"') : ""}
        ${action(c.arquivado ? "desarquivar" : "arquivar", icon("arquivo") + (c.arquivado ? "Desarquivar Caso" : "Arquivar Caso"))}
        </div></details>`;
    function recentCase(c) {
        const [name, detail] = caseIdentity(c);
        return link("#resumo/" + Number(c.id),
            casos.avatar(c) + pair(name, detail) + '<span class="sub when">' + day(c.updated_at) + "</span>",
            "line", `aria-label="Abrir caso ${esc(name)}" title="${esc(detail)}"`);
    }
    function recentCases() {
        const box = $("#recent");
        const { aguardar, barra, caixa, linha, repetir } = esqueletoEstudio;
        return aguardar(box, api("/lista?modo=recentes"), {
            nome: "casos recentes",
            desenhar: () => repetir(4, () => linha(`${caixa(40)}<span class="es-texto">${barra("72%")}${barra("54%")}</span>
                <span class="when">${barra(72)}</span>`, "line")),
            pronto(data) {
                box.innerHTML = data.casos.slice(0, 4).map(recentCase).join("") ||
                    empty("Comece com um CPF ou CNPJ para abrir seu primeiro caso.") + action("new", "Novo Caso");
            },
            erro(err) {
                box.innerHTML = empty(err.message) + action("reloadCases", "Tentar novamente");
            },
        });
    }
    const types = { "": "Todos", PF: "Pessoas Físicas", PJ: "Empresas" };
    const compactList = matchMedia("(max-width: 374px)");
    const searchHint = () => compactList.matches ? "Buscar" : "Buscar pessoas";
    compactList.addEventListener("change", () => {
        const input = $("#search");
        if (input) input.placeholder = searchHint();
    });
    function listView() {
        const filters = { ...types, rede: "Descobertas" };
        return `<div class="flex tools">${field(searchHint(), "search", "", "Nome, CPF, CNPJ, Caso ou Outro Alvo")}
 <select id="mobileFilter" data-kind="peopleType" aria-label="Filtrar por tipo">${Object.entries(filters).map(([key,label]) => `<option value="${key}" ${key === peopleType ? "selected" : ""}>${label}</option>`).join("")}</select>
 <div id="filters">${chips(filters, peopleType, "peopleType")}</div></div>
 <div class="box indexlist" id="results" aria-live="polite"></div>
 <section id="outrosAlvos" hidden>${heading("Outros Alvos")}<div aria-live="polite"></div></section>`;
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
        const texto = espera ? esqueletoEstudio.barra(172) : "Nenhuma ficha encontrada.";
        return `<div class="blank sub">${texto}</div>` +
            action("newPerson", "Adicionar Alvo", "link", espera ? "inert" : 'aria-haspopup="dialog"');
    }
    function pessoasPendentes() {
        const { barra, caixa, linha, repetir } = esqueletoEstudio;
        if (!quantidadePessoas) return nenhumaPessoa(true);
        return repetir(quantidadePessoas, j => linha(
            `<span class="avatar">${caixa(40, 40, "50%")}</span>
            <span class="grow stack"><b>${barra([211, 167, 187, 145][j % 4], 13)}</b><span class="sub">${barra(138, 10)}</span></span>
            <span class="place sub">${barra(j % 2 ? "57%" : "72%")}</span>
            <span class="linked">${barra(76)}</span><span class="openLabel">${caixa(89, 24)}</span>`,
            "line es-pessoa",
        )) + (paginasPessoas === 1 ? "" : `<div class="es-paginacao" aria-hidden="true">${caixa(156, "100%")}</div>`);
    }
    async function queryPeople(params, current, render, destino, sincronizar = true) {
        const picker = params.modo === "seletor";
        const box = destino || $(picker ? "#pickList" : "#results");
        const url = "/lista?" + new URLSearchParams(params);
        const local = api(url);
        const task = sincronizar ? sync() : null;
        let revision = task?.changes;
        const temItens = r => r.pessoas.length || r.outros_alvos?.itens.length;
        let visible = !!box.querySelector("[data-row]") || (!picker && !!$("#outrosAlvos [data-alvo]"));
        function warn(message) {
            if (!current()) return;
            if (!visible || box.querySelector(".es-pessoa")) box.replaceChildren();
            box.insertAdjacentHTML("afterbegin", '<div class="syncNotice sub"><span>' + esc(message) + "</span>" +
                action(picker ? "pickAgain" : "reloadPeople", "Tentar novamente") + "</div>");
        }
        // Na primeira importação, espere pelo primeiro lote útil. As atualizações
        // posteriores preservam a lista já disponível e o foco da pessoa.
        async function primeiroLote() {
            const resultado = await local;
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
    function peopleList() {
        clearTimeout(delay);
        const turn = epoch,
            seq = ++peopleRequest;
        const box = $("#results");
        box.querySelector(".syncNotice")?.remove();
        return queryPeople(
            { q: peopleQuery, tipo: peopleType, page: peoplePage, modo: "lista", ...(!peopleType && { outros_alvos: 1 }) },
            () => turn === epoch && seq === peopleRequest,
            (r) => {
                const focus = document.activeElement?.dataset.row;
                quantidadePessoas = r.pessoas.length;
                paginasPessoas = r.paginas;
                const secao = $("#outrosAlvos");
                secao.hidden = !r.outros_alvos?.itens.length;
                window.EstudioAlvos.listarGuardados(secao.lastElementChild, r.outros_alvos, { busca: peopleQuery });
                box.innerHTML =
                    (r.pessoas
                        .map((p) => {
                            const origin = esc(tituloEstudio(p.papel)) + ", " + esc(tituloEstudio(src(p.fonte)));
                            return profileLink(
                                p,
                                `<span class="place sub" title="${origin}">${origin}</span><span class="linked">${icon("folder")}${Number(p.casos || 0)} ${Number(p.casos) === 1 ? "caso" : "casos"}</span>`,
                            );
                        })
                        .join("") || (secao.hidden ? nenhumaPessoa() : "")) +
                    paginacaoEstudio(peoplePage, r.paginas);
                if (focus) $('#results [data-row="' + Number(focus) + '"]')?.focus({ preventScroll: true });
            },
        );
    }
    function catalogHeader() {
        if (location.hash === "#consultas/historico") {
            setHeader("Histórico", {
                back: { label: "Consultas", href: "#consultas" },
                actions: link("/app/consulta/historico", '<span class="studioWide">Todos os pedidos</span><span class="studioShort">Pedidos</span>', "secondary", 'aria-label="Todos os pedidos"'),
            });
        } else {
            setHeader("Consultas", {
                actions: link("#consultas/historico", icon("clock") + "Histórico", "secondary", 'id="history"'),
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
                const back = { label: "Casos", href: "#casos" };
                setHeader("Resumo", { back });
                main.innerHTML = empty("Abrindo caso…");
                const data = await api("/resumo/" + id + "?leitura=1");
                if (turn !== epoch) return;
                caseData = data;
                setHeader("Resumo", {
                    back, pageTitle: false,
                    actions: (document.body.dataset.dossie === "1"
                        ? link("/app/investigacao/" + Number(data.id) + "/dossie", icon("report") + '<span class="studioWide">Dossiê do Caso</span><span class="studioShort">Dossiê</span>', "secondary", 'aria-label="Dossiê do Caso"')
                        : "") + link("#caso/" + Number(data.id), icon("rede") + '<span class="studioWide">Abrir quadro</span><span class="studioShort">Quadro</span>', "primary", 'aria-label="Abrir quadro"'),
                });
                renderCase();
                if (anotacao?.id === data.id) anotarConsulta(anotacao.pessoaId, anotacao.texto);
                if (!data.rede) loadLinks(data);
                return;
            }
            if (activeRoute === "consultas") {
                catalogHeader();
                main.className = "catalogHost";
                await consultas.show(main);
                return;
            }
            const people = activeRoute === "pessoas";
            if (people) {
                setHeader("Pessoas", {
                    actions: action("newPerson", icon("plus") + '<span class="studioWide">Adicionar Alvo</span><span class="studioShort">Alvo</span>',
                        "primary", 'aria-label="Adicionar Alvo" aria-haspopup="dialog"'),
                });
                document.querySelector("#studioActions [data-act=newPerson]").onclick = newPerson;
            } else {
                setHeader(activeRoute === "inicio" ? "Início" : "Casos", {
                    isHome: activeRoute === "inicio",
                    pageTitle: activeRoute !== "inicio",
                    actions: action("new", icon("plus") + "Novo Caso", "primary", 'aria-haspopup="dialog"'),
                });
                document.querySelector("#studioActions [data-act=new]").onclick = () => openNew();
            }
            if (activeRoute === "casos") return casos.mostrar(main);
            main.innerHTML = people ? listView() : home();
            if (people) {
                $("#search").value = peopleQuery;
                return peopleList();
            }
            main.classList.add("inicioRedePagina");
            sairRede = estudioRedeInicio.ligar({
                area: $(".redeInicio"), agora: $("[data-rede-agora]"), api, esc, icon,
                consultarPessoa: consultas.consultarPessoa, observarLotes: consultas.observarLotes,
            });
            return recentCases();
        } catch (e) {
            if (turn === epoch)
                ($("#recent") || main).innerHTML =
                    empty(e.message) + action("retry", "Tentar novamente");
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
    async function loadLinks(c) {
        const box = $("#caseLinks");
        box.setAttribute("aria-busy", "true");
        try {
            const data = await api("/resumo/" + c.id + "/ligacoes", {});
            if (caseData !== c) return;
            const changed = JSON.stringify(c.fichas) !== JSON.stringify(data.fichas) ||
                JSON.stringify(c.outros_alvos) !== JSON.stringify(data.outros_alvos);
            Object.assign(c, { rede: data.rede, pistas: data.pistas, pessoas: data.pessoas, fichas: data.fichas,
                outros_alvos: data.outros_alvos });
            if (changed || !data.fichas.length) renderMembers(c);
            $("#caseLinks").innerHTML = linksInCase(c);
        } catch (error) {
            if (caseData !== c) return;
            if (!c.fichas.length && !c.outros_alvos?.itens.length) $("#casePeople").innerHTML = empty("Nenhuma ficha salva ainda.");
            $("#caseLinks").innerHTML = empty(error.message) + action("retryLinks", "Tentar novamente");
        } finally {
            if (caseData === c) $("#caseLinks").removeAttribute("aria-busy");
        }
    }
    function linksInCase(c) {
        if (!c.rede) return empty("Atualizando ligações…");
        const nodes = new Map(c.rede.nos.map((n) => [n.id, n]));
        const clues = c.pistas.map((p, i) => {
            const n = nodes.get(p.meio);
            return `<div class="hint"><h3>${esc(n?.rotulo || "Contato")} em comum</h3><p>${esc(n?.sub)}, ${esc(
                p.pessoas
                    .map((k) => tituloEstudio(nodes.get(k)?.rotulo))
                    .filter(Boolean)
                    .join(" e "),
            )}</p>${action("clue:" + i, "Comparar fontes " + arrow)}</div>`;
        });
        const relations = c.rede.arestas.filter((a) => c.pessoas[a.de] && c.pessoas[a.para]);
        return `${clues.join("")}${relations
     .slice(0, 5)
     .map(
         (a) =>
             `<div class="hint"><h3>${esc(a.rotulo || a.vinculo)}</h3><p>${esc(tituloEstudio(nodes.get(a.de)?.rotulo))}, ${esc(tituloEstudio(nodes.get(a.para)?.rotulo))}</p>${link("#perfil/" + Number(c.pessoas[a.para]), "Abrir ficha " + arrow)}</div>`,
     )
     .join(
         "",
     )}${!relations.length && !clues.length ? empty("Nenhum vínculo identificado nos dados do quadro.") : ""}
`;
    }
    function renderCase() {
        const c = caseData;
        $("#workspace").innerHTML =
            `<div class="flex caseTitle" data-caso-atual="${Number(c.id)}" data-caso-nome="${esc(c.nome)}">${folderArt}<h1 class="grow">${esc(tituloEstudio(c.nome))}</h1>${status(c.arquivado ? "arquivado" : c.layout.situacao)}${maisAcoes(c)}</div>
 <div class="worknext">${icon("flag")}<div class="grow stack"><b>${c.layout.situacao === "concluido" ? "Encerramento" : "Próxima ação"}</b>${esc(c.layout.tarefa || "Defina o próximo passo do caso.")}</div>${action("task", "Editar", "link", 'aria-haspopup="dialog"')}</div>
 <div class="cols"><div>${heading("Pessoas e Empresas", action("addCaseTarget", icon("plus") + "Adicionar ao Caso", "primary", 'aria-haspopup="dialog"'))}<div class="box paths" id="casePeople" aria-live="polite"></div>
 ${action("attach", icon("busca") + "Escolher Ficha Existente")}
 <div class="notebook">${heading("Anotações", action("note", c.layout.nota ? "Editar" : "Anotar", "link", 'aria-haspopup="dialog"'))}<div class="note">${esc(c.layout.nota || "Registre aqui o que já foi verificado.")}</div></div></div>
 <div>${heading("Ligações no Caso")}<div class="box" id="caseLinks" aria-live="polite">${linksInCase(c)}</div></div></div>`;
        renderMembers(c);
        const menu = $(".resumoMais");
        menu.onkeydown = (e) => {
            if (e.key !== "Escape" || !menu.open) return;
            menu.open = false;
            menu.querySelector("summary").focus();
        };
    }
    // Arquivar não apaga nada: o caso continua abrindo por aqui e pelo link.
    async function arquivarCaso(arquivado, c = caseData, desfazendo = false) {
        const r = await api("/caso/" + c.id, { arquivado }, "PATCH");
        c.arquivado = r.arquivado;
        if (caseData !== c || activeRoute !== "resumo") return;
        renderCase();
        $(".resumoMais summary").focus({ preventScroll: true });
        if (!desfazendo) toast(arquivado ? "Caso arquivado" : "Caso desarquivado", () => arquivarCaso(!arquivado, c, true).catch((e) => toast(e.message)));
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
            titulo: "Responsável", apoio: "Definir", selo: estudioModos.selo("users"), tamanho: "menor", corpo, pe: salvar,
            origem: $(".resumoMais summary"),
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
    function panel(d, title, content, foot = "", intro = "", steps = false) {
        const corpo = document.createElement("div");
        corpo.innerHTML = (steps ? '<div class="dsteps">' + stages.map((v, i) =>
            `<span class="${i === d.step ? "now" : i < d.step ? "done" : ""}" ${i === d.step ? 'aria-current="step"' : ""}><b>${i < d.step ? "✓" : i + 1}</b>${v}</span>`
        ).join("<em></em>") + "</div>" : "") + content + '<div role="alert" class="derr"></div>';
        const pe = document.createElement("div");
        pe.className = "acoesAcervo";
        pe.innerHTML = foot;
        const selo = document.createElement("template");
        selo.innerHTML = intro || icon(d.mode === "clue" ? "rede" : d.mode === "fees" ? "report" : "pessoa");
        const voltar = d.step === 2 ? () => review(d) : d.step === 1 ? () => pickPerson(d) : d.voltar;
        d.el.classList.add("drawer");
        gaveta.abrir({
            titulo: title, apoio: d.mode === "property" ? property[0][1] : "",
            corpo, pe, selo: selo.content, tamanho: steps ? "largo" : "menor", voltar,
        });
    }
    function newPerson() {
        const termo = peopleQuery.trim();
        const item = window.EstudioAlvos.reconhecer(termo);
        const valor = item.tipo || item.ambiguo || /\d/.test(termo) ? termo : "";
        window.EstudioAlvos.abrir({ valor, tipo: valor ? undefined : "cpf", focarNome: true });
    }
    function anotarConsulta(pessoaId, texto) {
        if (!caseData.fichas.some(f => f.id === pessoaId)) return toast("A ficha não está mais neste caso.");
        const nota = caseData.layout.nota || "";
        const nova = nota.includes(texto) ? nota : [nota, texto].filter(Boolean).join("\n\n");
        if (nova.length > 10000) return toast("Falta espaço nas anotações do caso.");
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
            selo: estudioModos.selo(note ? "note" : "flag"), tamanho: "menor", corpo, pe: salvar,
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
            renderCase();
            if (aberto) $(`[data-act="${d.mode}"]`).focus({ preventScroll: true });
        } finally {
            corpo.inert = false;
        }
    }
    function compare(i) {
        const c = caseData,
            p = c.pistas[i],
            n = c.rede.nos.find((n) => n.id === p.meio);
        const entries = c.rede.arestas.filter((a) => a.para === p.meio && p.pessoas.includes(a.de));
        panel(
            openPanel("clue"),
            "Comparar Fontes",
            `<h3>${esc(n?.sub || n?.rotulo)}</h3><p>Uma coincidência de contato é uma pista. Confira a origem antes de concluir que existe um vínculo.</p>
 ${entries.map((a) => link("#perfil/" + Number(c.pessoas[a.de]), pair(tituloEstudio(c.rede.nos.find((n) => n.id === a.de)?.rotulo), [(a.fontes || [a.fonte]).map(src).join(", "), a.visto_em].filter(Boolean).join(", ")) + icon("arrow"), "line")).join("")}
 ${(p.outros_casos || []).map((o) => link("#resumo/" + Number(o.id), pair(tituloEstudio(o.nome), "Outro caso com o mesmo contato") + icon("arrow"), "line")).join("")}`,
            action("close", "Voltar") + link("#caso/" + Number(c.id), "Abrir Quadro", "primary"),
        );
    }
    let fees;
    async function propertyPanel(i) {
        const d = openPanel("fees", { service: i });
        function exibir(valores) {
            fees = valores;
            d.uf = Object.keys(fees).includes("SP") ? "SP" : Object.keys(fees)[0];
            renderFees(d);
        }
        if (fees) return exibir(fees);
        renderFees(d, true);
        const alvo = d.el.querySelector(".corpo");
        await esqueletoEstudio.aguardar(alvo, api("/emolumentos"), {
            nome: "Emolumentos", atual: () => d === dialogState && d.el.open,
            pronto: exibir,
            erro(error) {
                alvo.querySelector(".fees").remove();
                const aviso = alvo.querySelector(".derr");
                aviso.textContent = error.message;
                aviso.insertAdjacentHTML("afterend", action("fees:" + i, "Tentar novamente"));
            },
        });
    }
    function renderFees(d, espera = false) {
        const data = espera ? null : fees[d.uf],
            towns = Object.keys(data?.municipios || {}).sort((a, b) => a.localeCompare(b, "pt-BR"));
        d.city = d.city || towns[0];
        const values = espera ? [] : [
            data.previa,
            data.municipios[d.city]?.visualizacao,
            data.municipios[d.city]?.certidao,
        ];
        const options = (items, value) =>
            items.map((v) => `<option ${v === value ? "selected" : ""}>${esc(v)}</option>`).join("");
        const { barra, caixa } = esqueletoEstudio;
        const campo = (id, items, valor) => espera ? caixa("100%", 46) : `<select id="${id}">${options(items, valor)}</select>`;
        const i = d.service;
        panel(
            d,
            i === 3 ? "Emolumentos" : property[i][0],
            `<div class="fees${espera ? " es-taxas" : ""}"><p>${["Localize matrículas que mencionam um CPF ou CNPJ no estado escolhido.", "Consulte o custo de visualizar a imagem da matrícula.", "Consulte o custo da certidão digital de inteiro teor.", "Compare os valores de referência do registro de imóveis."][i]}</p>
 <div class="feegrid"><label>Estado${campo("uf", Object.keys(fees || {}), d.uf)}</label>${i === 0 ? "" : `<label>Município${campo("city", towns, d.city)}</label>`}</div>
 ${["Pesquisa Prévia " + (espera ? barra(20) : esc(d.uf)), "Visualização de Matrícula", "Certidão de Inteiro Teor"].map((v, j) => (i === 3 || i === j ? `<div class="amount"><span>${v}</span><b>${espera ? barra(78) : Number(values[j]) > 0 ? Number(values[j]).toLocaleString("pt-BR", { style: "currency", currency: "BRL" }) : "Sem referência"}</b></div>` : "")).join("")}
 <p>ONR / RI Digital. ${i === 0 ? "" : "Referência do 1º registro de imóveis em " + (espera ? barra(86) : esc(data.medido_em?.split("-").reverse().join("/"))) + ". "}O valor final depende do cartório e do plano. Confira antes de confirmar.</p></div>`,
            action("close", "Fechar") +
                (i === 3
                    ? ""
                    : i === 0
                      ? action("property", "Escolher Ficha", "primary")
                      : link(
                            "/app/consultas?fonte=" + property[i][2],
                            "Ir para consultas " + arrow,
                            "primary",
                        )),
            i === 3 ? "" : drawings[i],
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
        const title = d.mode === "attach" ? "Adicionar ao Caso" : property[0][0];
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
        $("#pickList").innerHTML = empty("Buscando fichas…");
        $(".dpages").innerHTML = "";
        return queryPeople(
            { q: d.query, tipo: d.type, page: d.page, modo: "seletor" },
            () => d === dialogState && seq === d.seq && !d.step,
            (r, refresh) => {
                d.rows = r.pessoas;
                d.pages = r.paginas;
                showChoices(d, refresh);
            },
        );
    }
    function showChoices(d, refresh) {
        const body = d.el.querySelector(".corpo");
        const box = body.querySelector("#pickList");
        if (!box || !d.rows) return;
        const focus = document.activeElement?.dataset.pickId;
        if (!refresh) body.scrollTop = 0;
        let stop = 0;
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
            const r = await api("/caso/" + c.id + "/pessoas", { pessoa: p.id });
            if (c !== caseData) return;
            if (d === dialogState) closePanel();
            caseData = { ...r, outros_alvos: c.outros_alvos };
            renderCase();
            return;
        }
        d.p = p;
        d.step = 1;
        flowPanel(d, target(d) + empty("Conferindo o catálogo da conta…"), action("swap", "Voltar"));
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
                (c, i) =>
                    `<label class="doption">${icon(goals[d.g].icon)}${pair(tituloEstudio(c.nome), c.preco_label || "Ver preço na revisão")}<input type="radio" name="origin" value="${i}" ${d.choice === String(i) ? "checked" : ""}></label>`,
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
                : ["PF", "PJ"].includes(n.tipo_pessoa) ? tituloEstudio(n.rotulo) : n.rotulo;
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
                if (i === 1 || i === 2) {
                    await consultas.open(i === 1 ? 0 : 4);
                    break;
                }
                await propertyPanel(i);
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
                $(".resumoMais").open = false;
                definirResponsavel();
                break;
            case "salvarResponsavel":
                await salvarResponsavel(d);
                break;
            case "retryLinks":
                await loadLinks(caseData);
                break;
            case "clue":
                compare(i);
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
            case "reloadCases":
                await recentCases();
                break;
            case "peopleType":
                peopleType = param;
                $("#mobileFilter").value = peopleType;
                peoplePage = 1;
                $("#filters").innerHTML = chips(
                    { ...types, rede: "Descobertas" },
                    peopleType,
                    "peopleType",
                );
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
        const menu = $(".resumoMais[open]");
        if (menu && !menu.querySelector("div").contains(e.target) && !menu.querySelector("summary").contains(e.target)) menu.open = false;
        const btn = e.target.closest("[data-act]");
        if (!btn) {
            if (e.target.closest("a") && dialogState) closePanel();
            return;
        }
        // Mantenha o botão habilitado para o diálogo devolver o foco ao fechar.
        if (btn.dataset.act === "addTarget") return window.EstudioAlvos.abrir({ valor: $("#target").value.trim() });
        if (btn.dataset.act === "newPerson") return newPerson();
        const [acao, indice] = btn.dataset.act.split(":");
        if (acao === "goal") return consultas.familias.buscar(consultasAvulsas[indice].key, $("#target").value.trim());
        if (acao === "highlight") return consultas.familias.destaque(Number(indice), $("#target").value.trim());
        const d = dialogState;
        if (d) d.el.querySelector(".derr").textContent = "";
        if (d || !["task", "note", "fees", "new", "clue", "attach", "responsavel"].includes(acao)) btn.disabled = true;
        try {
            await dispatch(btn.dataset.act, d);
        } catch (err) {
            if (err.name === "AbortError" || !btn.isConnected) return;
            if (dialogState && (!d || d === dialogState)) $(".derr").textContent = err.message;
            else if (!d) toast(err.message);
        } finally {
            btn.disabled = false;
        }
    };
    root.onsubmit = (e) => {
        e.preventDefault();
        if (e.target.id !== "quick") return;
        if (activeRoute === "casos") return $("#quick [data-act=addTarget]").click();
        consultas.familias.buscar(null, $("#target").value.trim());
    };
    root.oninput = (e) => {
        const el = e.target;
        if (el.id === "search") {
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
            $("#pickList").innerHTML = empty("Buscando…");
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
        if (el.id === "mobileFilter") {
            dispatch(el.dataset.kind + ":" + el.value, null);
            return;
        }
        if (el.name === "origin") {
            d.choice = el.value;
            $("[data-act=result]").textContent = d.choice === "" ? "Ver resultado" : "Revisar fonte";
        }
        if (el.id === "uf" || el.id === "city") {
            if (el.id === "uf") {
                d.uf = el.value;
                d.city = null;
            } else d.city = el.value;
            renderFees(d);
            $("#" + el.id).focus();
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
            const linha = alvo.closest?.("tr[data-caso]");
            if (e.key.toLowerCase() === "n" && !e.repeat) {
                e.preventDefault();
                openNew();
            } else if (e.key.toLowerCase() === "f" && !e.repeat) {
                // F abre a Ficha da linha em foco pelo próprio Ver Ficha, que leva o caso junto.
                // Sem ficha, nada acontece.
                const ficha = linha?.querySelector(".casoVerFicha[href]");
                if (!ficha) return;
                e.preventDefault();
                ficha.click();
            } else if (["ArrowUp", "ArrowDown"].includes(e.key)) {
                if (!linha && !naBusca) return;
                const destino = naBusca ? $("#results tr[data-caso]") :
                    e.key === "ArrowDown" ? linha.nextElementSibling : linha.previousElementSibling;
                e.preventDefault();
                // As setas param em Ver Quadro, e Enter abre o Quadro pelo próprio link.
                destino?.querySelector(".casoQuadro")?.focus();
            }
        }
    });
    root.onkeydown = (e) => {
        if (e.target.id === "findPerson" && ["Enter", "ArrowDown"].includes(e.key)) {
            e.preventDefault();
            $("#pickList button:not([disabled])")?.focus();
        }
    };
    return {
        show, leave, catalogHeader, consultarPessoa: consultas.consultarPessoa,
        ofertasQuadro: consultas.familias.ofertasQuadro, observarLotes: consultas.observarLotes,
        proximoPasso: consultas.proximoPasso,
    };
};
