"use strict";

// Caixa de movimentações do DJEN e dos tribunais
const filterNames = {
    origin: "Origem do Processo",
    court: "Tribunal",
    lawyer: "Responsável",
    client: "Cliente",
    channel: "Fonte do Ato",
    status: "Acompanhamento",
    range: "Período",
};
// Duas vigilâncias com o mesmo nome e tribunal continuam distintas no filtro.
function filterLabel(key, value) {
    if (key === "client") return clientLabel(value);
    if (key === "lawyer") return tituloEstudio(value);
    if (key !== "origin") return value;
    const s = src[value];
    return s?.docSuffix ? [partyDetail(s), partyName(s), coberturaOrigem(s)].join(", ") : sourceName(value);
}
function availableFilters(data = filterData) {
    const values = {
        origin: data.origin,
        court: data.court,
        lawyer: payload.team.map((p) => p.name),
        client: data.client,
        channel: ["DJEN", "Tribunais"],
        status: ["Monitorado", "Na carteira", "Pausado"],
        range: ["Hoje", "Últimos 7 dias", "Últimos 30 dias"],
    };
    for (const k of view.key === "portfolio" ? ["channel", "range"] : ["status"]) delete values[k];
    return values;
}
function camposFiltros() {
    const list = Object.entries(availableFilters())
        .map(([key, values]) =>
            label(
                filterNames[key],
                select(key, [["", "Todos"], ...values.map((o) => [o, filterLabel(key, o)])], view.filter?.[key]),
            ),
        )
        .join("");
    return `<form class="stack" onsubmit="event.preventDefault();applyFilters(formData(this))"><div class="twoFields">${list}</div>
 <small>Uma publicação da OAB e um ato do tribunal podem pertencer ao mesmo processo.</small><footer data-enviar="Aplicar Filtros">${btn("Limpar Filtros", "applyFilters({})", "textBtn")}</footer></form>`;
}
function filtersUI() {
    const titulo = view.key === "inbox" ? "Filtrar Movimentações" : "Filtrar Processos";
    return gavetaComDado("filtros:" + view.key, {
        titulo, cls: "registrar", nome: "Opções de Filtro",
        pedido: () => filterData || read("/filtros"),
        mostrar(result, abrir) {
            if (result !== filterData) for (const s of result.sources) src[s.key] = { ...src[s.key], ...s };
            filterData = result;
            return abrir(titulo, camposFiltros());
        },
        refazer: filtersUI,
    });
}
function applyFilters(filters) {
    view.pageCases = 0;
    view.pageEvents = 1;
    view.filter = Object.fromEntries(Object.entries(filters).filter(([k, v]) => v));
    if (view.key === "inbox") {
        view.id = null;
        view.reading = false;
    }
    refresh(true);
}
function filterChips() {
    const items = Object.entries(view.filter || {});
    if (!items.length) return "";
    const chips = items.map(([key, value]) => {
        const label = esc(filterLabel(key, value));
        return `<button type="button" class="removeChip" aria-label="Remover filtro de ${filterNames[key].toLowerCase()}, ${label}"
            onclick="delete view.filter['${key}'];applyFilters(view.filter)"><span>${label}</span>${i("cross")}</button>`;
    });
    return `<div class="flex tight chipsRow">${chips.join("")}</div>`;
}
function filtersBtn() {
    const n = Object.keys(view.filter || {}).length;
    return ib("filter", "Filtros", `filtersUI()`, "secondary" + (n ? " selected" : ""));
}

function portfolioItem(c) {
    const e = latest(c),
        newItems = c.unread,
        lado = { autora: "Parte Autora", cobrada: "Parte Ré" }[c.side],
        situacao = [lado, status(c)].filter(Boolean).join(", ");
    return `<article class="portfolioRow" draggable="true" ondragstart="dragCase(event,${c.id})">
 <div class="who"><input type="checkbox" ${view.selection.includes(c.id) ? "checked" : ""} value="${c.id}" aria-label="Selecionar ${esc(c.caption)}" onchange="selectCaseRow(${c.id},this.checked)">
 ${courtMark(c)}<div class="grow"><button class="headlineBtn" title="${esc(c.caption)}" onclick="showCase(${c.id})">${esc(c.caption)}</button><small class="caseId" title="${esc(c.court)}, ${esc(c.cnj)}"><span>${esc(c.court)},&nbsp;</span><span>${esc(c.cnj)}</span></small></div></div>
 <div class="dirColumn">${folderMarker(c)}</div>
 <div class="caseTrace">${originButton(c)}<small class="watchText ${tracked(c) ? "live" : ""}" title="${esc(lado ? c.client + ": " + situacao : situacao)}">${situacao}</small></div>
 ${e ? `<button class="latestEvent" title="${esc(e.title)}" onclick="${inFeed(e) ? `openInbox(${e.id})` : `readDoc(${e.id})`}"><b>${esc(e.title)}</b><small>${relative(e.date)}${newItems ? ", " + newItems + " nova" + (newItems > 1 ? "s" : "") : ""}</small></button>` : '<small class="latestEvent">Sem movimentações</small>'}
 <div class="caseTools">${btn("Abrir Trilha", `showCase(${c.id})`, "trailBtn")}${ib("more", "Opções do Processo", `caseActions(${c.id})`)}</div></article>`;
}
// A carteira é pesquisável por inteiro. Só a página atual cria elementos no DOM.
let portfolioRows;
// Ao trocar de pasta ou de pessoa, o total do recorte já veio na meta da carteira.
function totalDoGrupo() {
    if (view.person) return personInfo()?.total ?? null;
    if (!portfolioMeta) return null;
    if (view.folder === -1) return portfolioMeta.total;
    return view.folder === 0 ? portfolioMeta.loose : folderBy(view.folder)?.total ?? null;
}
function processosPendentes() {
    const { barra, caixa, repetir } = esProcessos;
    const celular = innerWidth <= 820;
    const limite = celular ? 6 : capacities.pageCases;
    const n = Math.min(limite, (trocaDeGrupo ? totalDoGrupo() : null) ?? portfolioRows?.length ?? payload.total ?? limite);
    if (!n) return avisoPendente();
    // No celular, o cartão tem a altura fixa da carteira: as partes em duas linhas e as ações com a altura dos botões.
    const partes = j => celular ? barra("94%") + barra(j % 2 ? "58%" : "72%") : barra(j % 2 ? "86%" : "72%");
    const acoes = celular ? caixa(86, "var(--od-altura)", 12) + caixa(37, "var(--od-altura)", 12) : barra(80) + caixa(26);
    return repetir(n, j => `<div class="portfolioRow es-processo" aria-hidden="true">
        <div class="who">${caixa(15, 15, 3)}${caixa(32)}<div class="es-texto">${partes(j)}${barra("92%", 10)}</div></div>
        <div class="dirColumn">${barra(68)}</div>
        <div class="caseTrace"><span class="es-texto">${barra(94)}${barra(74, 9)}</span></div>
        <div class="latestEvent"><span class="es-texto">${barra(j % 2 ? "70%" : "87%")}${barra(70, 9)}</span></div>
        <div class="caseTools">${acoes}</div>
    </div>`);
}
// Na troca de pasta ou de pessoa, a espera já reserva a paginação que o recorte vai ter.
function paginacaoPendente() {
    const total = trocaDeGrupo ? totalDoGrupo() : null;
    const limite = innerWidth > 820 ? capacities.pageCases : 6;
    if (!total || !limite) return "";
    if (total <= limite) return `<small>1–${total} de ${total}</small>`;
    return paginacaoEstudio(1, Math.ceil(total / limite)).replace("<od-paginacao ", '<od-paginacao inert aria-hidden="true" ');
}
// O que a tela já sabe da pessoa escolhida: a resposta do filtro ou a lista da meta.
function personInfo() {
    const key = view.person;
    if (!key) return null;
    if (sectionData.person?.key === key) return sectionData.person;
    if (!portfolioMeta) return null;
    if (key === "nenhuma") return { key, name: "Sem Pessoa", total: portfolioMeta.unlinked };
    return portfolioMeta.people.find((p) => p.key === key) || null;
}
// No topo da carteira filtrada: quem é a pessoa, quanto ela tem na carteira e a ficha no Estúdio.
function personTop() {
    const p = personInfo();
    const { barra, caixa } = esProcessos;
    if (!p) return `<section class="surface personTop" aria-hidden="true">${caixa(34, 34, 11)}<div class="grow es-texto">${barra("46%")}${barra("62%", ".6em")}</div></section>`;
    const sem = p.key === "nenhuma";
    const detalhe = sem
        ? count(p.total, "processo", "processos") + " sem cliente ou participante vinculado"
        : [p.doc, count(p.total, "processo", "processos"), p.tracked + " Seguindo"].filter(Boolean).join(", ");
    const marca = sem ? ico("users") : avatar(p.type, p.name) || ico("identidade");
    const ficha = p.profile
        ? `<a class="odBotao" href="/app/investigacao/estudio#perfil/${Number(p.profile)}">${i("open")}Abrir Ficha</a>` : "";
    return `<section class="surface personTop" aria-label="${esc(personTitle(p))}">${marca}
        <div class="grow"><h2 title="${esc(personTitle(p))}">${esc(personTitle(p))}</h2><small>${esc(detalhe)}</small></div>
        <div class="flex">${ficha}${ib("cross", "Ver Todos os Processos", "selectFolder(-1)")}</div></section>`;
}
function portfolioView(espera) {
    view.folder ??= -1;
    view.person ??= "";
    if (!espera && view.folder > 0 && !folderBy(view.folder)) view.folder = -1;
    view.selection ??= [];
    const set = portfolioMeta || { types: [], total: payload.total, tracked: null, loose: null, unlinked: null, people: null };
    if (!espera) portfolioRows = sectionData.cases.map((c) => cases[c.key]);
    const chosen = view.selection;
    const originOptions = set.types;
    const typeFilter = select(
        "sourceKind",
        [["", "Todas as origens"], ...originOptions.map((k) => [k, k])],
        view.sourceKind || "",
        "view.sourceKind=this.value;view.pageCases=0;refresh()",
        "Origem do Processo",
    );
    // "Todos" é o que a carteira guarda. Seguindo é só o que tem acompanhamento ligado.
    // A barra fica mais curta que o texto: no celular, o botão ao lado cabe na mesma linha nos dois.
    const resumo = set.tracked == null ? esProcessos.barra("11em") : count(set.total, "processo", "processos") + ", " + set.tracked + " Seguindo";
    return `<div class="portfolio">
 ${titleBar(resumo, view.folder > 0 ? btn("Adicionar à Pasta", `fillFolder(${view.folder})`, "primary", "plus") : btn("Adicionar por CNJ", "EstudioAlvos.abrir({tipo:'processo'})", "secondary", "plus"))}
 <div class="libraryBody">${folderSidebar(set)}
 <div class="libraryMain">${view.person ? personTop() : ""}<div class="portfolioTools flex">
 ${quickFind("portfolio", "Filtrar por nome, CNJ ou pasta", view.query, "view.query=this.value;view.pageCases=0;filterSoon()")}${typeFilter}
 ${ib("star", "Favoritos", "view.fav=!view.fav;view.pageCases=0;refresh()", view.fav ? "secondary starred selected" : "secondary")}
 ${btn("Filtros", "filtersUI()", "secondary", "filter")}</div>
 ${filterChips()}
 <section class="surface collection">
 <div class="portfolioRow colnames"><span><input aria-label="Selecionar página" type="checkbox" onchange="pickAll(this.checked)">Processo</span><span>Pasta</span><span>Origem e Situação</span><span>Último ato</span><span></span></div>
 <div class="casePages">${espera ? processosPendentes() : portfolioRows.slice(0, 1).map(portfolioItem).join("") || (view.folder > 0 && !folderBy(view.folder)?.total ? empty("Pasta Vazia", "Escolha os processos que ficam nesta pasta.", { acao: `fillFolder(${view.folder})`, rotulo: "Escolher Processos", cria: true }) : empty("Nenhum Processo Encontrado", "Veja todos os processos da carteira.", { icone: "busca", acao: "selectFolder(-1)", rotulo: "Limpar Filtros" }))}</div>
 <div class="between portfolioFooter">${
     chosen.length
         ? `<div class="flex tight">${btn("Mover (" + chosen.length + ")", `moveDialog([${chosen}])`, "primary", "folder")}${ib("cross", "Limpar Seleção", "view.selection=[];refresh()")}</div>`
         : select(
               "sort",
               [
                   ["latest", "Atividade recente"],
                   ["client", "Por cliente"],
               ],
               view.sort || "latest",
               "view.sort=this.value;view.pageCases=0;refresh()",
               "Ordenar",
           )
 }<div class="pageControls" id="casePager">${espera ? paginacaoPendente() : ""}</div></div></section>
 </div></div></div>`;
}

function fillFolder(id) {
    pop(
        "Adicionar à Pasta",
        `<p>Selecione os processos para mover para <b>${esc(folderTitle(id))}</b>.</p>
 <form class="stack">
 <div id="folderOptions" class="stack gap8"><label>Filtrar Processos<input type="search" maxlength="200" placeholder="Nome, CNJ ou pasta"></label>
 <div class="choices stack gap8"></div><div class="end caseOptions"></div></div>
 <footer data-enviar="Mover para a Pasta" data-desativado>${btn("Cancelar", "closePop()", "quiet")}</footer></form>`,
        "registrar",
    );
    caseOptions($("#folderOptions"), null, id);
}

// Descoberta, cotação e monitoramento
const searches = {
    Parte: "Nome da Pessoa ou Empresa",
    "CPF ou CNPJ": "CPF ou CNPJ da Parte",
    OAB: "Estado e Número da Inscrição",
    CNJ: "Número Completo do Processo",
};
function runSearch(q) {
    const input = $("#term");
    if (!norm(q)) return invalid(input, "Informe um termo de busca.");
    if (view.type === "CNJ" && !/^[0-9]{20}$/.test(norm(q)))
        return invalid(input, "Informe os 20 dígitos do processo.");
    if (view.type === "CPF ou CNPJ" && ![11, 14].includes(norm(q).length))
        return invalid(input, "Confira a quantidade de caracteres do documento.");
    view.q = q.trim();
    view.draft = null;
    view.pageSearch = 1;
    view.submitted = true;
    view.court = "";
    refresh(true);
}

function caseResult(c) {
    const e = latest(c);
    return `<article class="searchResult"><div class="stack gap8 grow">
 <div class="flex"><button class="headlineBtn" onclick="showCase(${c.id})">${esc(c.caption)} ${i("outward")}</button>${statusChip(c)}</div>
 <small class="resultCourt">${courtMark(c)}${esc(c.court)}, ${esc(c.cnj)}, ${esc(c.type)}</small><p>${e ? esc(e.title) + ", " + short(e.date) : "Sem movimentações"}</p></div>
 <div class="flex">${tracked(c) ? btn("Ver Trilha", `showCase(${c.id})`, "secondary", "timeline") : btn("Monitorar", `toggleWatch(${c.id})`, "primary", "bell")}</div></article>`;
}
function furtherSearch() {
    if (view.type === "OAB") return btn("Cadastrar OAB", "sourceEditor(view.q)", "primary", "plus");
    if (view.type === "CNJ")
        return sectionData.found
            ? ""
            : btn("Verificar Cobertura e Preço", "EstudioAlvos.abrir({tipo:'processo',valor:view.q})", "primary", "busca");
    return `<form method="post" action="${endpoint}/busca"><input type="hidden" name="_token" value="${esc($("meta[name=csrf-token]").content)}"><input type="hidden" name="termo" value="${esc(view.q)}"><button class="odBotao principal">${i("court")}Buscar nos tribunais</button></form>`;
}
function searchView(espera) {
    const mode = searches[view.type];
    const rows = view.submitted && !espera ? sectionData.cases.map((c) => cases[c.key]) : [];
    return `<div class="searchPage stack roomy">
 <section class="searchHero">
 <span class="searchArt">${i("court")}</span>
 <p>Consulte a carteira e escolha quando ampliar a busca para os tribunais.</p>
 <div class="searchBox stack gap12"><div class="flex">${Object.keys(searches)
     .map((k) =>
         btn(
             k,
             `view.type='${k}';view.q='';view.court='';view.draft=null;view.submitted=false;refresh()`,
             view.type === k ? "selected" : "",
         ),
     )
     .join("")}</div>
 <form class="lookupCase campoGrande" onsubmit="event.preventDefault();runSearch(this.term.value)">${i("busca")}<input type="search" name="term" id="term" oninput="this.setCustomValidity('');view.draft=this.value" required maxlength="90" aria-label="${mode}" placeholder="${mode}" value="${esc(view.draft ?? view.q)}"><button class="odBotao principal">Buscar</button></form></div>
 <small>Buscar na carteira é grátis. Confira os valores antes de confirmar uma consulta externa.</small>
 </section>
 ${
     espera && view.submitted ? `<section class="surface pad stack">${esProcessos.repetir(10, () =>
        esProcessos.linha(esProcessos.caixa(34) + esProcessos.barra("63%") + esProcessos.caixa(114, 36)))}</section>` :
     view.submitted
         ? `<section class="stack"><div class="between"><h2>${count(sectionData.total, "resultado", "resultados")} na carteira</h2><div class="flex">
 ${select("court", [["", "Todos os tribunais"], ...sectionData.courts.map((t) => [t, t])], view.court || "", "view.court=this.value;view.pageSearch=1;refresh()", "Tribunal")}${furtherSearch()}</div></div>
 <div class="surface">${rows.map(caseResult).join("") || empty("Nenhum Processo Encontrado", "Tente outro nome, tribunal ou número de processo.", { icone: "busca", acao: "view.submitted=false;view.court='';view.q='';view.draft=null;refresh()", rotulo: "Nova Busca" })}</div>${pager("pageSearch", sectionData.pages)}</section>`
         : `<div class="searchHelp"><div>${ico("folder")}<div><h3>Já faz parte da carteira?</h3><p>Pesquise nos processos que o escritório salvou.</p>${btn("Filtrar Minha Carteira " + i("next"), "visit('portfolio')", "textBtn")}</div></div>
 <div>${ico("bell")}<div><h3>Quer receber novas ocorrências?</h3><p>Cadastre uma OAB ou acompanhe uma parte.</p>${btn("Configurar Alertas " + i("next"), "visit('sources')", "textBtn")}</div></div></div>`
 }</div>`;
}

const sourceStatuses = {
    active: { label: "Ativa", icon: "dotcheck", tone: "teal", background: "#10b9811a" },
    paused: { label: "Pausada", icon: "pause", tone: "amber", background: "#f59e0b1c" },
    ended: { label: "Encerrada", icon: "ended", tone: "neutral", background: "#8297b31f" },
};
const sourceStatus = (s) => (s.on ? "active" : s.ended ? "ended" : "paused");

function sourceRow(s, k, amount) {
    const bar = s.type === "OAB";
    const holder = tituloEstudio(s.owner);
    const registration = "OAB/" + s.name;
    const name = bar ? holder || registration : partyName(s);
    const detail = bar ? (holder ? registration : "Titular não informado") : partyDetail(s);
    const coverage = s.states?.join(", ") || s.coverage || "Não informado";
    const status = sourceStatuses[sourceStatus(s)];
    const quantity = count(amount, "processo", "processos");
    const link = amount
        ? `<button type="button" class="odLink" onclick="viewSource(${k})" aria-label="Ver ${quantity} na carteira de ${esc(bar ? registration : name + ", " + detail + ", " + coverage)}">${quantity}${i("arrow")}</button>`
        : "<small>Sem processos</small>";
    return `<tr>
        <th scope="row"><div class="sourceIdentity">
            ${avatar(s.type, bar ? "" : name) || ico(originIcon(s.type))}
            <div>${s.ended ? `<b>${esc(name)}</b>` : `<button type="button" onclick="abrirFonte(${k})"><b>${esc(name)}</b></button>`}<small>${esc(detail)}</small></div>
        </div></th>
        <td><span class="chip ${status.tone}" style="background-color: ${status.background}">${i(status.icon)}${status.label}</span></td>
        <td><span class="sourceCoverage">${i(bar ? "pin" : "processo")}<span>${esc(coverage)}</span></span></td>
        <td>${link}</td>
    </tr>`;
}

function sourceTable(bars, indices) {
    if (!indices.length) {
        const title = bars ? "Nenhuma OAB Cadastrada" : "Nenhuma Parte Acompanhada";
        const text = bars
            ? "Cadastre sua inscrição para acompanhar as publicações do DJEN em Movimentações."
            : "Adicione uma pessoa ou empresa para buscar novos processos por amostragem.";
        return empty(title, text, { icone: bars ? "certidoes" : "identidade" });
    }
    return `<table class="sourceTable" aria-label="${bars ? "Inscrições da OAB" : "Vigilâncias de Pessoas e Empresas"}">
        <thead><tr>
            <th scope="col">${bars ? "Titular e Inscrição" : "Pessoa ou Empresa"}</th>
            <th scope="col">Situação</th>
            <th scope="col">${bars ? "Estados Selecionados" : "Tribunal e Grau"}</th>
            <th scope="col">Na carteira</th>
        </tr></thead>
        <tbody>${indices.map((k) => sourceRow(src[k], k, src[k].total)).join("")}</tbody>
    </table>`;
}

function sourcesView(espera) {
    const bars = view.type !== "people";
    const { groups, counts } = espera ? { groups: {}, counts: {} } : sectionData;
    const indices = espera ? [] : sectionData.sources.map((s) => s.key);
    const summary = Object.entries(sourceStatuses).map(([key, status]) => {
        const n = counts[key];
        const label = status.label.toLowerCase();
        return n ? count(n, label, label + "s") : "";
    }).filter(Boolean).join(", ");
    const toggle = (key, label) =>
        `<button type="button" class="odPilula" data-focus="sources-${key}" aria-pressed="${key === (bars ? "oab" : "people")}"
             aria-controls="sourceList" onclick="view.type='${key}';view.pageSources=1;refresh(true)">${label}${espera ? esProcessos.barra(18) : countLabel(groups[key])}</button>`;
    const actionStyle = indices.length ? "secondary" : "primary";
    const manage = bars
        ? btn("Cadastrar OAB", "sourceEditor()", actionStyle, "plus")
        : btn("Adicionar Parte", "adicionarParte()", actionStyle, "plus");
    return `<div class="sourcePage">
        <h1 class="barTitle">${bars ? oabMark() : ico("users")}Acompanhamentos</h1>
        <div class="sourceActions">
            ${manage}
            <a class="odBotao${indices.length ? " principal" : ""}" href="/app/investigacao/estudio#alertas/avisos">${i("bell")}Configurar Avisos</a>
        </div>
        <div class="odPilulas sourceTabs" role="group" aria-label="Tipo de Acompanhamento">
            ${toggle("oab", oabMark() + '<span><span class="sourceLong">Inscrições </span>OAB</span>')}
            ${toggle("people", "Pessoas e Empresas")}
        </div>
        ${indices.length ? `<div class="sourceTools">
            <span role="status">${summary}</span>
        </div>` : ""}
        <div class="surface" id="sourceList">${espera
            ? esProcessos.repetir(sectionData.sources?.length || 10, () => esProcessos.linha(
                esProcessos.caixa(36) + esProcessos.barra("48%") + esProcessos.barra(88) + esProcessos.caixa(32), "pad"))
            : sourceTable(bars, indices) + pager("pageSources", sectionData.pages)}</div>
        <div class="sourceFooter">
            <details>
                <summary><span>${i("info")}${bars ? "DJEN e busca nos tribunais" : "Como funciona a busca por amostragem?"}</span>${i("arrow")}</summary>
                <div class="surface">
                    <p>${bars
                        ? "As publicações do DJEN aparecem em Movimentações. A busca nos tribunais depende do plano e da cobertura de cada estado. Se duas inscrições apontarem para o mesmo processo, ele aparece uma vez na carteira. Os avisos por e-mail e WhatsApp dependem das suas preferências."
                        : "A vigilância busca novos processos por amostragem nos tribunais e graus selecionados. Algumas ações podem não aparecer. Para receber também os atos do tribunal, ative o acompanhamento individual na carteira."}</p>
                    ${btn("Gerenciar Processos da Carteira", "visit('portfolio')", "textBtn", "folder")}
                </div>
            </details>
            ${btn("Ver Movimentações " + i("next"), "openInbox()", "textBtn")}
        </div>
    </div>`;
}
