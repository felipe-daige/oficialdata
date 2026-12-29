"use strict";

// Quadro investigativo
function boardView(espera) {
    if (!espera && !sectionData.cases.length)
        return vazioEstudio({ icone: "processos", titulo: "Nenhum Processo Ainda",
            frase: "Adicione um processo à carteira para montar o quadro.",
            botao: btn("Buscar Processos", "openSearch()", "principal") });
    if (!espera && view.picked === undefined) view.picked = smallScreen.matches ? null : (graphCases()[0]?.id ?? null);
    return `<div class="board"><div class="space"><div id="viewport">${espera
     ? `<div class="es-mapa">${esProcessos.repetir(sectionData.cases?.length && sectionData.hub ? sectionData.cases.length : 6,
         () => `<div class="surface stack pad">${esProcessos.barra("80%")}${esProcessos.barra("60%")}</div>`)}</div>`
     : '<div id="world"></div>'}</div>
 <div class="tools top">${view.prev != null ? ib("back", "Voltar", "back()") : ""}<button type="button" class="boardName" title="Quadros da carteira" aria-label="Quadros da Carteira" aria-haspopup="dialog" onclick="boardPicker()">${i("map")}<span>${espera ? esProcessos.barra(140) : esc(groupTitle(sectionData.groups[0]))}</span>${i("down")}</button><button type="button" aria-label="Lista" title="Lista" onclick="boardPicker(true)">${i("list")}<span>Lista</span></button></div>
 <div id="graphPager" class="tools graphPager" hidden></div><div class="tools bottom">${ib("minus", "Diminuir Zoom", "zoomBoard(-.1)")}<span id="scale"></span>${ib("plus", "Aumentar Zoom", "zoomBoard(.1)")}${ib("expandir", "Enquadrar", "fitGraph()")}${ib("organizar", "Organizar Quadro", "arrange(true)")}</div>
 <div class="tools legend">${i("map")} Arraste para organizar</div></div></div>`;
}
const graphMemory = new Map();
let tasksMoved = false;

// Os nomes agrupam processos, sem presumir que homônimos sejam a mesma pessoa.
function sides(c) {
    return c.parties || { ativo: [c.a].filter(Boolean), passivo: [c.b].filter(Boolean) };
}
function caseCaption(c, hub) {
    const { ativo, passivo } = sides(c);
    const side = (names) => {
        if (!names.length) return "";
        const main = names.includes(hub) ? hub : names[0];
        const display = tituloEstudio(main);
        if (names.length === 1) return display;
        if (names.length === 2) return display + " e " + tituloEstudio(names.find((name) => name !== main));
        return display + " e mais " + (names.length - 1) + " partes";
    };
    return [side(ativo), side(passivo)].filter(Boolean).join(" × ") || boardLabel(c);
}
// O nome no centro já identifica o quadro. Priorize o outro polo no espaço curto do cartão.
function nodeCaption(c, hub) {
    const { ativo, passivo } = sides(c);
    if (ativo.includes(hub) && passivo.length && !passivo.includes(hub)) return tituloEstudio(passivo[0]);
    if (passivo.includes(hub) && ativo.length && !ativo.includes(hub)) return tituloEstudio(ativo[0]);
    return caseCaption(c, hub);
}
function boardLabel(c) {
    if (c.hub !== c.cnj) return tituloEstudio(c.hub);
    if (c.shortType) return c.shortType;
    if (c.type && c.type !== "Classe não informada") return c.type;
    return c.court && c.court !== "Tribunal não informado"
        ? "Processo do " + c.court
        : "Processo sem partes informadas";
}
function graphCases() {
    return sectionData.cases.map((c) => cases[c.key]);
}

function groupTitle(group) {
    return group.unnamed ? group.label : tituloEstudio(group.label);
}
function boardMark(group) {
    if (group.unnamed) return courtMark(group.first);
    return avatar(group.personType, group.label) || `<span class="ico">${i("map")}</span>`;
}

function boardChoice(group, index, selected) {
    const { unnamed, first, courts } = group;
    const label = groupTitle(group);
    const subtitle = unnamed
        ? first.cnj
        : [
              count(group.count, "processo", "processos"),
              courts.slice(0, 2).join(", ") + (courts.length > 2 ? " +" + (courts.length - 2) : ""),
          ]
              .filter(Boolean)
              .join(", ");

    return `<button type="button" class="boardChoice" data-group="${index}" aria-pressed="${selected}" aria-controls="boardPreview">
        ${boardMark(group)}
        <span><b>${esc(label)}</b><small>${esc(subtitle)}</small></span>${i("arrow")}
    </button>`;
}
function boardFacts(c) {
    const { ativo, passivo } = sides(c);
    const fields = [
        ["Polo Ativo", ativo.map(tituloEstudio)],
        ["Polo Passivo", passivo.map(tituloEstudio)],
        ["Assunto", [c.subject].filter(Boolean)],
    ];
    return `<div id="boardFacts-${c.id}" class="boardFacts" hidden><dl>
        ${fields
            .filter(([, values]) => values.length)
            .map(([label, values]) => `<dt>${label}</dt><dd>${values.map(esc).join("<br>")}</dd>`)
            .join("")}
        ${c.origins.length ? `<dt>Origens</dt><dd>${c.origins.map((k) => originLabel(c, k)).join("")}</dd>` : ""}
        </dl><button type="button" class="odBotao" data-case="${c.id}">${i("panelView")} Ver no Quadro</button>
    </div>`;
}
function boardEntry(c, hub) {
    const e = latest(c),
        title = caseCaption(c, hub),
        type = c.shortType || c.type,
        unit = (c.shortUnit || c.unit)?.replaceAll(" · ", ", ");
    const { ativo, passivo } = sides(c);
    const court = [c.court, c.degree ? c.degree + "º grau" : ""].filter(Boolean).join(", ");
    const fields = [
        ["processo", "Classe", type !== title && type !== "Classe não informada" && type],
        ["pin", "Unidade", unit !== "Unidade não informada" && unit],
        ["wallet", "Valor da Causa", c.value != null && cash(c.value)],
    ].filter(([, , value]) => value);
    if (!ativo.length && !passivo.length) fields.unshift(["users", "Partes", "Partes não informadas"]);
    const selected = view.picked === c.id && view.hub === hub;
    return `<article class="boardEntry${selected ? " boardFocused" : ""}">
        <div class="boardRef">
            <b>${courtMark(c)}${esc(court)}</b>
            <button class="boardCopy" type="button" data-copy="${c.id}" aria-label="Copiar Número ${esc(c.cnj)}" title="Copiar Número do Processo"><span>${esc(c.cnj)}</span>${i("copiar")}</button>
            <span class="boardState ${tracked(c) ? "teal" : c.state === "paused" ? "amber" : ""}">${status(c)}</span>
        </div>
        <h4><button type="button" class="boardOpen" data-case="${c.id}" title="Ver no Quadro e Abrir o Painel do Processo">${esc(title)}</button></h4>
        ${fields.length ? `<p class="boardMeta">${fields
            .map(([icon, label, value]) => `<span title="${label}">${i(icon)}${esc(value)}</span>`)
            .join("")}</p>` : ""}
        <div class="boardFoot">
            <span class="boardEvent${c.unread ? " hasNews" : ""}" title="${esc(e?.title || "")}">${e ? `<time datetime="${esc(e.date)}">${relative(e.date)}</time> <span>${esc(e.title)}</span>` : "Sem movimentações visíveis"}</span>
            <button type="button" class="boardToggle" aria-expanded="false" aria-controls="boardFacts-${c.id}">Detalhes ${i("down")}</button>
            ${btn("Abrir Trilha" + i("outward"), `showCase(${c.id})`, "textBtn")}
        </div>
        ${boardFacts(c)}
    </article>`;
}
async function copyBoardNumber(button) {
    const number = button.querySelector("span");
    const message = $("#boardMessage");
    try {
        await navigator.clipboard.writeText(number.textContent);
        button.querySelector("svg").outerHTML = i("check");
        message.textContent = "Número copiado";
        setTimeout(() => (button.querySelector("svg").outerHTML = i("copiar")), 1800);
    } catch {
        window.getSelection().selectAllChildren(number);
        message.textContent = "Número selecionado. Use a opção de copiar do dispositivo.";
    }
    setTimeout(() => (message.textContent = ""), 2600);
}
// A seleção e a busca abrangem a carteira inteira. O servidor pagina os dois painéis.
function boardPicker(listOnly = false) {
    const label = listOnly ? "Processos do Quadro" : "Quadros da Carteira";
    const placeholder = "Parte, CNJ, Tribunal ou Classe";
    pop(
        label,
        `<div class="boardPanels">
            ${
                listOnly
                    ? ""
                    : `<section class="boardNames" aria-label="Quadros">
                <div class="boardCount"><b>Quadros</b><span id="boardTotal"></span></div>
                <div id="boardGroups"></div>
            </section>`
            }
            <section id="boardPreview" aria-label="Processos do Quadro">
                <div id="boardHeading"></div>
                <div id="boardGroup"></div>
            </section>
        </div>
        ${vazioEstudio({ id: "boardVazio", icone: "busca", titulo: "Nenhum Processo Encontrado", oculto: true,
            frase: "Tente outro nome, tribunal ou número de processo.",
            botao: '<button type="button" class="odBotao">Limpar Filtros</button>' })}
        <div id="boardFalha" hidden></div>
        <div class="boardHint">${i("info")}<span>Confira os dados das partes para distinguir homônimos.</span>
        <span id="boardMessage" role="status"></span></div>`,
        listOnly ? "boardPicker boardOnly" : "boardPicker",
        `<div class="qbox">${i("busca")}<input type="search" id="boardQuery" aria-label="Buscar por Parte, CNJ, Tribunal ou Classe" placeholder="${placeholder}" autocomplete="off" ${smallScreen.matches ? "" : "autofocus"}></div>`,
    );
    const input = $("#boardQuery"),
        names = $("#boardGroups"),
        entries = $("#boardGroup");
    let request = 0, delay, selected, groups = [], groupPage = 1;
    const display = $(".boardPanels"), message = $("#boardMessage");
    function open(id) {
        closePop();
        if (selected.hub === view.hub && (!id || graphCases().some((c) => c.id === id))) {
            if (id) selectNode(id);
            return;
        }
        const first = id ?? selected.cases[0].key;
        visit("board", first, { hub: selected.hub, anchor: first, picked: id ?? (smallScreen.matches ? null : first) });
    }
    function show(data) {
        selected = data;
        groups = data.groups;
        $("#boardVazio").hidden = !!data.total;
        display.hidden = !data.total;
        if (!data.total) return;
        if (names) {
            $("#boardTotal").textContent = data.groupTotal;
            names.innerHTML = groups.map((g, j) => boardChoice(g, j, g.name === data.hub)).join("") +
                paginacaoEstudio(groupPage, data.groupPages);
        }
        const summary = (data.total === data.count ? "" : data.total + " de ") +
            count(data.count, "processo", "processos");
        $("#boardHeading").innerHTML =
            `${listOnly ? "" : `<button type="button" class="odBotao icone ib boardReturn" aria-label="Voltar aos Quadros">${i("back")}</button>`}
            <div class="boardWho"><h3>${esc(groupTitle(data.groups.find((g) => g.name === data.hub) || {label: data.label}))}</h3><small role="status">${summary}</small></div>
            ${listOnly ? "" : `<button type="button" class="odBotao principal" id="boardGo">${i("map")} Abrir Quadro</button>`}`;
        if (!listOnly) {
            $("#boardGo").onclick = () => open(data.total < data.count ? data.cases[0].key : null);
            $(".boardReturn").onclick = () => {
                painelProcessos.classList.remove("boardDetail");
                names.querySelector('[aria-pressed="true"]')?.focus({ preventScroll: true });
            };
        }
        entries.scrollTop = 0;
        entries.innerHTML = data.cases.map((c) => boardEntry(cases[c.key], data.hub)).join("") +
            paginacaoEstudio(data.page, data.pages);
    }
    async function load(group = null, page = 1, detail = false) {
        const token = ++request;
        const active = () => token === request && input.isConnected && painelProcessos.open;
        const heading = $("#boardHeading");
        const { barra, caixa, repetir, linha } = esProcessos;
        display.inert = false;
        for (const panel of display.children) panel.inert = true;
        message.textContent = "";
        $("#boardFalha").hidden = true;
        try {
            const consulta = read("/quadro", cleanFilters({
                seletor: true, centro: view.hub, lista: listOnly, q: input.value.trim(),
                grupos: groupPage, pagina: page, grupo: group,
            }));
            const data = await esProcessos.aguardar(display, consulta, {
                nome: "Quadros da Carteira", atual: active,
                desenhar() {
                    $("#boardVazio").hidden = true;
                    display.hidden = false;
                    if (names) {
                        $("#boardTotal").innerHTML = barra(24);
                        names.innerHTML = repetir(selected ? groups.length : 30, () =>
                            linha(caixa(36) + `<span class="es-texto">${barra("84%")}${barra("58%", 9)}</span>`, "boardChoice"));
                    }
                    heading.innerHTML = `<div class="boardWho es-texto">${barra("64%", 17)}${barra(96)}</div>`;
                    entries.innerHTML = repetir(selected?.cases.length ?? 30, () =>
                        `<div class="boardEntry stack">${linha(caixa(36) + barra("63%"))}${barra("78%")}${barra("58%")}${barra("38%")}</div>`);
                },
                pronto: result => result,
            });
            if (!data || !active()) return;
            accept(data);
            show(data);
            if (detail && data.total) {
                painelProcessos.classList.add("boardDetail");
                $(".boardReturn").focus({ preventScroll: true });
            }
        } catch (error) {
            if (!active()) return;
            display.hidden = true;
            $("#boardVazio").hidden = true;
            const falha = $("#boardFalha");
            falha.hidden = false;
            falha.innerHTML = vazioEstudio({ icone: "falha", titulo: "Não Foi Possível Carregar",
                frase: errorText(error), botao: '<button type="button" class="odBotao principal">Tentar de Novo</button>' });
            falha.querySelector("button").onclick = () => load(group, page, detail);
        } finally {
            if (active()) for (const panel of display.children) panel.inert = false;
        }
    }
    function filter() {
        request++;
        display.inert = true;
        groupPage = 1;
        if (names) names.scrollTop = 0;
        painelProcessos.classList.remove("boardDetail");
        clearTimeout(delay);
        delay = setTimeout(() => { if (input.isConnected && painelProcessos.open) load(); }, 200);
    }
    input.oninput = filter;
    $("#boardVazio button").onclick = () => {
        input.value = "";
        filter();
        input.focus();
    };
    if (names) {
        names.onclick = (e) => {
            const choice = e.target.closest("[data-group]");
            if (choice) load(groups[+choice.dataset.group].name, 1, true);
        };
        names.addEventListener("paginar", (e) => {
            groupPage = e.detail;
            names.scrollTop = 0;
            load();
        });
    }
    entries.addEventListener("paginar", (e) => load(selected.hub, e.detail));
    entries.onclick = (e) => {
        const toggle = e.target.closest(".boardToggle");
        if (toggle) {
            const details = document.getElementById(toggle.getAttribute("aria-controls"));
            details.hidden = !details.hidden;
            toggle.setAttribute("aria-expanded", String(!details.hidden));
            if (!details.hidden) details.scrollIntoView({ block: "nearest" });
            return;
        }
        const copy = e.target.closest("[data-copy]");
        if (copy) return copyBoardNumber(copy);
        const el = e.target.closest("[data-case]");
        if (el) open(+el.dataset.case);
    };
    load();
}
function graphWindow() {
    const pager = $("#graphPager");
    pager.hidden = sectionData.pages <= 1;
    if (!pager.hidden) pager.innerHTML = paginacaoEstudio(sectionData.page, sectionData.pages);
    return graphCases();
}

function setupBoard() {
    if (!sectionData.cases.length) return;
    drawDrawer();
    arrange();
    const v = $("#viewport");
    let start = null, frame;
    function scheduleDraw() {
        if (frame) return;
        frame = requestAnimationFrame(() => {
            frame = null;
            if (!v.isConnected || view.key !== "board") return;
            placeNodes();
            transformGraph();
        });
    }
    v.onpointerdown = (e) => {
        if (e.button !== 0) return;
        const node = e.target.closest(".node");
        const id = node?.dataset.node;
        tasksMoved = false;
        start = { id, x: e.clientX, y: e.clientY, point: id ? [...view.pos[id]] : [view.x, view.y] };
    };
    v.onpointermove = (e) => {
        if (!start || (!e.buttons && e.pointerType === "mouse")) return;
        const dx = e.clientX - start.x,
            dy = e.clientY - start.y;
        if (!tasksMoved && Math.hypot(dx, dy) < 5) return;
        tasksMoved = true;
        v.setPointerCapture(e.pointerId);
        if (start.id) {
            view.pos[start.id] = [start.point[0] + dx / view.zoom, start.point[1] + dy / view.zoom];
            graphMemory.set(view.memoryKey, view.pos);
        } else {
            view.x = start.point[0] + dx;
            view.y = start.point[1] + dy;
        }
        scheduleDraw();
    };
    v.onpointerup = v.onpointercancel = () => {
        start = null;
        setTimeout(() => (tasksMoved = false), 40);
    };
    v.onwheel = (e) => {
        e.preventDefault();
        zoomBoard(e.deltaY > 0 ? -0.08 : 0.08);
    };
}
function selectNode(id) {
    if (tasksMoved) return;
    if (id < 0) {
        openSearch(view.hub, sectionData.groups[0].unnamed ? "CNJ" : "Parte");
        return;
    }
    if (view.splits) view.splits.drawer = 0;
    Object.assign(view, { picked: id, anchor: null, pageNotes: 1, pageEvents: 1, pageTasks: 1, drawerTab: "trail" });
    history.replaceState({ num: historyId }, "", routeHash(view));
    drawDrawer();
    arrange();
}
const painelQuadro = gavetaQuadro.el;
painelQuadro.classList.add("painelQuadro");
document.addEventListener("click", (e) => {
    if (painelQuadro.open && !tasksMoved && !e.target.closest("dialog, [data-node]")) closeDrawer();
}, true);

// Desmontar a seção ou abrir um formulário preserva a seleção no histórico.
// Só uma dispensa pelo usuário limpa o processo da URL.
function recolherPainel() {
    painelQuadro.removeEventListener("gaveta:fechada", closeDrawer);
    gavetaQuadro.dispensar();
}
function closeDrawer() {
    recolherPainel();
    const id = view.picked;
    view.picked = view.anchor = null;
    history.replaceState({ num: historyId }, "", routeHash(view));
    arrange();
    $(`[data-node="${id}"]`)?.focus({ preventScroll: true });
}
function suspenderPainel() {
    const turn = generation;
    if (painelQuadro.open) {
        savePosition();
        recolherPainel();
        arrange();
    }
    painelProcessos.addEventListener("gaveta:fechada", () => {
        if (generation !== turn || view.key !== "board" || view.picked == null) return;
        drawDrawer();
        arrange();
    }, { once: true });
}
function abrirPainel(c) {
    const selo = document.createElement("template");
    selo.innerHTML = courtMark(c);
    const corpo = document.createElement("template");
    corpo.innerHTML = `<div class="abasProcesso odAbas" role="group" aria-label="Detalhes do Processo">
        ${["Trilha", "Docs", "Notas", "Prazos", "Ficha"].map((label, j) =>
            `<button type="button" class="odAba" data-aba="${tabKeys[j]}" onclick="drawDrawer(this.dataset.aba)">${label}</button>`
        ).join("")}
    </div>
    <section id="sheet" data-scroll="drawer">
        <div class="tags">${chip(esc(c.court), "blue")}${chip(esc(c.shortType || c.type), "neutral")}${statusChip(c)}</div>
        <div class="conteudoAba"></div>
    </section>`;
    painelQuadro.dataset.case = c.id;
    painelQuadro.addEventListener("gaveta:fechada", closeDrawer);
    gavetaQuadro.abrir({
        titulo: caseCaption(c, view.hub), apoio: c.cnj, selo: selo.content,
        tamanho: "largo", aoLado: $(".board"), corpo: corpo.content,
    });
}
async function drawDrawer(tab = view.drawerTab || "trail") {
    const c = cases[view.picked];
    if (!c || view.key !== "board") return;
    // Marcar um ato como lido pode remontar o quadro com o documento já aberto.
    if (painelProcessos.open) return suspenderPainel();
    if (!painelQuadro.open || painelQuadro.dataset.case !== String(c.id)) abrirPainel(c);
    if (tab !== view.drawerTab && view.splits) view.splits.drawer = 0;
    view.drawerTab = tab;
    for (const botao of painelQuadro.querySelectorAll("[data-aba]")) {
        botao.setAttribute("aria-pressed", String(botao.dataset.aba === tab));
        if (botao.dataset.aba === tab) botao.setAttribute("aria-current", "page");
        else botao.removeAttribute("aria-current");
    }
    const abrir = estudioModos.botao(tab === "trail" ? "Abrir Trilha Completa" : "Abrir Página do Processo");
    abrir.classList.add("fullTrail");
    abrir.onclick = () => showCase(c.id, tab);
    gavetaQuadro.pe(abrir);

    const turn = generation;
    const sheet = painelQuadro.querySelector("#sheet");
    const conteudo = sheet.querySelector(".conteudoAba");
    conteudo.innerHTML = esProcessos.naGaveta("Detalhes do Processo");
    await esProcessos.aguardar(painelQuadro, readContext(c.id), {
        nome: "Detalhes do Processo",
        atual: () => turn === generation && painelQuadro.open && sheet.isConnected,
        pronto(data) {
            updateContext(c.id, data);
            conteudo.innerHTML = detailContent(c, tab, true);
            sheet.scrollTop = view.splits?.drawer || 0;
        },
        erro(error) { conteudo.innerHTML = retryBlock(error, "drawDrawer()"); },
    });
}
function arrange(reset = false) {
    const v = $("#viewport"),
        cs = graphWindow(),
        w = v.clientWidth,
        h = v.clientHeight;
    const portrait = w < 565 && h > w,
        vertical = cs.length >= 4;
    const key = view.hub + "-" + cs.map((c) => c.id).join("_") + portrait;
    const preserve = !reset && view.memoryKey === key && view.size === w + "x" + h;
    view.size = w + "x" + h;
    view.pos = (!reset && (view.memoryKey === key ? view.pos : graphMemory.get(key))) || {};
    view.memoryKey = key;
    let coords;
    if (cs.length > 4) {
        const cols = portrait ? 2 : Math.max(3, Math.ceil(Math.sqrt(cs.length)));
        coords = [
            [(cols - 1) * 143, 0],
            ...cs.map((c, k) => [286 * (k % cols), 190 * (1 + Math.floor(k / cols))]),
        ];
    } else if (vertical)
        coords = portrait
            ? [
                  [132, 220],
                  [0, 0],
                  [265, 0],
                  [0, 435],
                  [265, 435],
              ]
            : [
                  [323, 145],
                  [0, 0],
                  [646, 0],
                  [0, 290],
                  [646, 290],
              ];
    else if (portrait)
        coords =
            cs.length === 3
                ? [
                      [132, 0],
                      [0, 203],
                      [264, 203],
                      [132, 410],
                  ]
                : [
                      [0, 0],
                      [0, 207],
                      [0, 414],
                  ];
    else
        coords = [
            [0, 96 * (cs.length - 1)],
            [376, 0],
            [376, 192],
            [376, 384],
        ];
    const group = sectionData.groups[0];
    const nodes = [
        [
            "root",
            groupTitle(group),
            group.unnamed ? "Por Número" : "Por Nome",
            group.unnamed ? group.name : count(group.count, "processo", "processos"),
            boardMark(group),
        ],
        ...cs.map((c) => [
            String(c.id),
            nodeCaption(c, view.hub),
            c.court + ", " + (c.shortType || c.type),
            latest(c)?.title || status(c),
            courtMark(c),
        ]),
    ];
    $("#world").innerHTML =
        '<svg id="edges" aria-hidden="true"></svg>' +
        nodes
            .map(([id, name, t, sub, mark], j) => {
                view.pos[id] ??= coords[j];
                const label = j ? caseCaption(cases[id], view.hub) + ", " + cases[id].cnj : name;
                return `<button title="${esc(label)}" aria-label="${esc(label)}" data-node="${id}" class="node ${j ? "processo" : "root"} ${Number(id) === view.picked ? "focused" : ""}" onclick="selectNode(${j ? id : -1})"><span class="line">${mark}<span class="clip">${esc(t)}</span></span><b class="clip">${esc(name)}</b><small class="clip">${esc(sub)}</small></button>`;
            })
            .join("");
    graphMemory.set(key, view.pos);
    placeNodes();
    if (!preserve) fitGraph();
    else transformGraph();
}
function placeNodes() {
    const [x, y] = view.pos.root;
    let html = "";
    all("#world .node").forEach((el, j) => {
        const id = el.dataset.node,
            [u, v] = view.pos[id];
        el.style.left = u + "px";
        el.style.top = v + "px";
        if (!j) return;
        const tx = x + 111,
            ty = y + 64,
            ux = u + 111,
            uy = v + 64;
        const bend =
            Math.abs(tx - ux) > Math.abs(ty - uy)
                ? `${(tx + ux) / 2} ${ty} ${(tx + ux) / 2} ${uy}`
                : `${tx} ${(ty + uy) / 2} ${ux} ${(ty + uy) / 2}`;
        html += `<path d="M${tx} ${ty} C${bend} ${ux} ${uy}" ${Number(id) === view.picked ? 'stroke="var(--blue)"' : ""}/>`;
    });
    $("#edges").innerHTML = html;
}
function fitGraph() {
    const v = $("#viewport"),
        xs = Object.values(view.pos).map((p) => p[0]),
        ys = Object.values(view.pos).map((p) => p[1]),
        l = Math.min(...xs),
        t = Math.min(...ys),
        w = Math.max(...xs) + 222 - l,
        h = Math.max(...ys) + 128 - t;
    // Com a gaveta ao lado ou embaixo, a paginação pode mudar de linha.
    let topo = 80, altura = v.clientHeight - 160;
    if (painelQuadro.open) {
        const barras = v.parentElement.querySelectorAll(".tools.top, .graphPager");
        topo = Math.max(...Array.from(barras, el => el.offsetTop + el.offsetHeight)) + 8;
        altura = v.parentElement.querySelector(".tools.bottom").offsetTop - topo - 8;
    }
    view.zoom = Math.max(painelQuadro.open ? 0.15 : 0.25, Math.min(1.15, (v.clientWidth - 35) / w, altura / h));
    view.x = (v.clientWidth - w * view.zoom) / 2 - l * view.zoom;
    view.y = topo + (altura - h * view.zoom) / 2 - t * view.zoom;
    transformGraph();
}
function transformGraph() {
    $("#world").style.transform = `translate(${view.x}px,${view.y}px) scale(${view.zoom})`;
    $("#scale").textContent = Math.round(view.zoom * 100) + "%";
}
function zoomBoard(diff) {
    const v = $("#viewport"),
        prev = view.zoom;
    view.zoom = Math.max(0.25, Math.min(2.5, prev + diff));
    view.x = ((view.x - v.clientWidth / 2) * view.zoom) / prev + v.clientWidth / 2;
    view.y = ((view.y - v.clientHeight / 2) * view.zoom) / prev + v.clientHeight / 2;
    transformGraph();
}
