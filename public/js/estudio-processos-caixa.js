"use strict";

function clearInbox() {
    Object.assign(view, { pageEvents: 1, by: "all", filter: {}, query: "", id: null, reading: false });
    refresh(true);
}
function readQueue() {
    return pageEvents(null);
}
function setQueue(by) {
    view.pageEvents = 1;
    view.by = by;
    view.id = null;
    view.reading = false;
    refresh(true);
}
function pickEvent(id) {
    view.pageEventNotes = 1;
    if (!smallScreen.matches || view.reading) {
        view.id = id;
        view.reading = true;
        refresh();
        const el = $(".readerBody");
        if (el) el.scrollTop = 0;
    } else {
        const { prev, scroll, splits, key, ...rest } = view;
        visit("inbox", id, {
            ...rest,
            id,
            reading: true,
            splits: { messages: $("#messageList")?.scrollTop || 0 },
        });
    }
    revealMessage();
}
function revealMessage() {
    const el = $(".msg.selected");
    if (el) el.scrollIntoView({ block: "nearest" });
}
function setupInbox() {
    if (!view.splits?.messages && !smallScreen.matches) revealMessage();
}
function stepEvent(dir) {
    const q = readQueue(),
        idx = q.findIndex((e) => e.id === view.id);
    if (idx >= 0 && q[idx + dir]) pickEvent(q[idx + dir].id);
}
function toQueue() {
    if (breadcrumbs.get(view.prev)?.key === "inbox") {
        back();
        return;
    }
    view.reading = false;
    refresh();
}

function messageLink(e, idx, queue) {
    const c = cases[e.ci];
    return (
        (e.date !== queue[idx - 1]?.date
            ? `<div class="dateGroup">${relative(e.date)}${["Hoje", "Ontem"].includes(relative(e.date)) ? ", " + short(e.date) : ""}</div>`
            : "") +
        `<div class="msg ${view.id === e.id ? "selected" : ""} ${e.read ? "seen" : ""}"><button class="msgMain" ${view.id === e.id ? 'aria-current="true"' : ""} onclick="pickEvent(${e.id})">
 <span class="between"><b>${esc(e.title)}</b></span>
 <span class="clip">${esc(c.caption)}</span><small>${e.source === "DJEN" ? "DJEN, " + esc(c.court) : esc(c.court) + ", Tribunal"}${tasks.some((t) => t.event === e.id && !t.done) ? ", Agendado" : ""}</small>
 </button>${ib("star", e.star ? "Remover destaque" : "Destacar movimentação", `starEvent(${e.id})`, e.star ? "starred" : "")}</div>`
    );
}
function readingPane(e, q) {
    const c = cases[e.ci],
        pos = q.indexOf(e);
    const ctl = (ic, title, dir) =>
        q[pos + dir]
            ? ib(ic, title, `stepEvent(${dir})`)
            : `<button class="ib" aria-label="${title}" disabled>${i(ic)}</button>`;

    return `<article class="reader">
 <div class="readerTop between"><div class="flex tight">${ib("back", "Todas as Movimentações", "toQueue()", "phoneOnly")}<span>${pos + 1} de ${q.length}</span>${ctl("up", "Anterior (K)", -1)}${ctl("down", "Próxima (J)", 1)}</div>
 <div class="flex tight">${ib("star", e.star ? "Remover destaque" : "Destacar movimentação", `starEvent(${e.id})`, e.star ? "starred" : "")}${btn(e.read ? "Marcar como não lida" : "Marcar como lida", `markRead(${e.id},true)`, "textBtn", e.read ? "email" : "check")}</div></div>
 <div class="readerBody" data-scroll="reader"><div class="readingWidth stack roomy">
 <div class="stack gap12"><div class="flex">${sourceTag(e)}<small>${fullDate(e.date)}</small>${!e.read ? '<span class="fresh">Não lida</span>' : ""}</div>
 <h1>${esc(e.title)}</h1>
 <div class="associated">${courtMark(c)}<div class="grow"><button class="headlineBtn" onclick="showCase(${c.id})">${esc(c.caption)} ${i("outward")}</button><small>${esc(c.cnj)}, ${esc(c.court)}</small></div>${ib("copiar", "Copiar Número", `copyText(cases[${c.id}].cnj)`)}</div></div>
 <section class="extract"><div class="eyebrow">${e.source === "DJEN" ? "Texto da publicação" : "Movimentação do tribunal"}</div><div data-body="${e.id}">${textOf(e)}</div>
 ${btn("Ver Documento", `readDoc(${e.id})`, "textBtn", "doc")}</section>
 <div class="eventExtras stack gap12">${eventExtras(e)}</div>
 <div class="caseContext stack gap12"><div class="between"><h3>Contexto do Processo</h3>${btn("Quadro", `showBoard(${c.id})`, "textBtn", "map")}</div>
 <div class="metaRow"><span>Unidade</span><b>${esc(c.unit)}</b></div><div class="metaRow"><span>Responsável</span><b>${esc(people[c.lawyer])}</b></div>
 ${e.source === "DJEN" && oabsOf(c).length ? `<div class="metaRow"><span>Inscrição</span><b>${oabsOf(c).map(sourceName).map(esc).join("<br>")}</b></div>` : ""}
 <div id="previousEvent" hidden></div>
 ${!tracked(c) && oabsOf(c).length ? `<div class="inset stack gap8"><p>As publicações chegam pela OAB. Ative o acompanhamento para receber também os atos do tribunal.</p>${watchAction(c)}</div>` : ""}</div>
 </div></div></article>`;
}
function eventExtras(e, data) {
    const c = cases[e.ci];
    const ids = new Set(data?.notes.map((n) => n.id));
    return ` <div class="flex readActions"${data ? "" : " inert"}>${data ? taskActions(c.id, e.id) : esProcessos.caixa(148, "var(--od-altura)", 12)}${btn("Anotar", `noteEditor(${c.id},${e.id})`, "secondary", "note")}${btn("Ver Trilha", `showCase(${c.id},'trail',${e.id})`, "textBtn", "timeline")}</div>
 ${eventNotes(e.id).filter((n) => ids.has(n.id))
     .map((n) => noteBlock(n, true))
     .join("")}
        ${pager("pageEventNotes", data?.notePages)}`;
}
function atosPendentes() {
    const { barra, caixa, repetir, linha } = esProcessos;
    const n = pageState.get(null)?.ids.length ?? 100;
    if (!n) return avisoPendente();
    return repetir(n, j =>
        linha(`<span class="es-texto">${barra(j % 2 ? "57%" : "75%")}${barra("90%")}${barra(92, 9)}</span>${caixa(28)}`, "pad"));
}
function inboxView(espera) {
    const q = espera ? [] : readQueue();
    let e = q.find((e) => e.id === view.id) || q[0];
    if (!espera) {
        view.id = e?.id ?? null;
        if (!e) view.reading = false;
    }
    return `<div class="mailbox ${view.reading ? "is-reading" : ""}"><section class="messages">
 <div class="messageHead stack gap12">${head("Movimentações", ib("keyboard", "Atalhos do Teclado", "shortcutHelp()", "desktopOnly"))}
 <div class="flex nowrap">${quickFind("msgSearch", "Buscar nos atos", view.query, "view.query=this.value;view.id=null;view.pageEvents=1;filterSoon()")}${filtersBtn()}</div>${filterChips()}
 ${abas([
     ["all", "Todas"],
     ["unread", "Não Lidas" + countLabel(unreadCount())],
     ["star", i("star") + "Destaques"],
 ], view.by || "all", k => `setQueue('${k}')`, "Movimentações")}</div>
 <div id="messageList" data-scroll="messages">${espera ? atosPendentes() : q.map(messageLink).join("") || empty("Nenhuma Movimentação Encontrada", "Veja todas as movimentações da carteira.", { icone: "busca", acao: "clearInbox()", rotulo: "Limpar Filtros" })}${eventControls()}</div></section>
 ${espera ? `<div class="reader pad stack"><div class="readerTop">${esProcessos.barra(94)}</div>
 <div class="readingWidth stack roomy">${esProcessos.barra("50%", 22)}${esProcessos.linha(esProcessos.caixa(44) + esProcessos.barra("65%"))}
 ${esProcessos.repetir(4, j => esProcessos.barra(j === 3 ? "43%" : "95%"))}</div></div>` : e ? readingPane(e, q) : `<div class="reader">${empty("Escolha uma Movimentação", "O documento abre aqui.")}</div>`}</div>`;
}
function shortcutHelp() {
    pop(
        "Atalhos de Leitura",
        `<div class="metaRow"><kbd>J / K</kbd> Próxima ou anterior</div><div class="metaRow"><kbd>L</kbd> Alternar leitura</div><div class="metaRow"><kbd>D</kbd> Destacar movimentação</div><div class="metaRow"><kbd>/</kbd> Buscar nos atos</div>`,
    );
}
