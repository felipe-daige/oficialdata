"use strict";

const $ = (s) => document.querySelector(s),
    all = (s) => [...document.querySelectorAll(s)];
const escapeHtml = (v) =>
    String(v ?? "").replace(
        /[&<>"']/g,
        (c) =>
            ({
                "&": "&amp;",
                "<": "&lt;",
                ">": "&gt;",
                '"': "&quot;",
                "'": "&#39;",
            })[c],
    );
const esc = escapeHtml;
const paths = {
    upload: "M12 16V3m-5 5 5-5 5 5M4 16v4h16v-4",
    folder: "M2 6q0-2 2-2h6l2 3h8q2 0 2 2v9q0 2-2 2H4q-2 0-2-2ZM2 10h20",
    users: "M15 21v-2a6 5 0 0 0-12 0v2M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0M17 4q6 3 0 7m1 4q4 1 4 6",
    moon: "M21 13A9 9 0 0 1 11 3a9.1 9.1 0 1 0 10 10Z",
    flag: "M5 22V4q4-2 8 0t7 0v10q-3 2-7 0t-8 0",
    note: "M13 5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8M9 15l4-1L22 5l-3-3-9 9-1 4Z",
    pin: "M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 1-6 0 3 3 0 1 1 6 0",
    wallet: "M4 7l14-4v4M4 7h16v13H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2ZM20 11h-5a2.5 2.5 0 1 0 0 5h5",
    certificate: "M13 21H4V3h14v7M8 8h6M8 12h3M21 15a4 4 0 1 1-8 0 4 4 0 1 1 8 0ZM15 19l-1 3 3-1 3 1-1-3",
    calendar:
        "M5 5h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2M3 10h18M8 3v4m8-4v4M8 14h2m4 0h2m-8 3h2",
    list: "M8 6h13M8 12h13M8 18h13M3 6h1m-1 6h1m-1 6h1",

    check: "m4 12 5 5L20 6",
    cross: "m6 6 12 12M6 18 18 6",
    bell: "M18 9a6 6 0 0 0-12 0c0 6-3 7-3 7h18s-3-1-3-7M10 20q2 2 4 0",
    download: "M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4",

    star: "m12 3 2.8 5.8 6.4.9-4.6 4.5 1.1 6.3-5.7-3-5.7 3 1.1-6.3-4.6-4.5 6.4-.9Z",
    filter: "M3 7h4m4 0h10M3 17h10m4 0h4M9 5v4M15 15v4",
    clock: "M21 12A9 9 0 1 1 3 12a9 9 0 1 1 18 0M12 7v5l3 2",

    more: "M5 12h.1M12 12h.1M19 12h.1",
    menu: "M3 6h18M3 12h18M3 18h18",
    plus: "M12 5v14M5 12h14",
    minus: "M5 12h14",
    home: "M3 11l9-8 9 8v10h-7v-7h-4v7H3Z",
    arrow: "m9 6 6 6-6 6",
    back: "M20 12H4m7-7-7 7 7 7",
    sun: "M17 12a5 5 0 1 1-10 0 5 5 0 1 1 10 0M12 2v2M12 20v2M2 12h2m16 0h2M5 5l1 1m12 12 1 1M5 19l1-1M18 6l1-1",
    rede: "M3 3h6v6H3zM15 3h6v6h-6zM9 15h6v6H9zM6 9v3h12V9m-6 3v3",
    doc: "M5 3h10l4 4v14H5zM9 11h6M9 15h5",
    busca: "M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0m-2 5 6 6",
    telefone: "M4 3h4l2 5-3 2q2 5 7 7l2-3 5 2v4q-1 2-5 1Q3 17 3 5Z",
    email: "M3 5h18v14H3zM3 6l9 7 9-7",
    processo: "M12 3v17m-6 0h12M3 6h18M6 6l-4 8q4 4 8 0L6 6m12 0-4 8q4 4 8 0Z",
    copiar: "M8 8h12v13H8zM4 16V3h11",
    organizar: "M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z",
    expandir: "M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6",
    report: "M9 17v-2m3 2v-4m3 4v-6M7 3h7l5 5v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM14 3v5h5",
    link: "M9 14l6-6M9 8l3-3a5 5 0 0 1 7 7l-3 3m-1 1-3 3a5 5 0 0 1-7-7l3-3",
};
const icon = (k) =>
    k === "pessoa" || k === "empresa"
        ? identidadeEstudio.icone(k)
        : `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${paths[k] || paths.doc}"/></svg>`;
const { railOpen, setHeader } = window.navegacaoEstudio();

// Datas e rótulos da carteira
const months =
    "janeiro fevereiro março abril maio junho julho agosto setembro outubro novembro dezembro".split(" ");
const weekdays = "domingo segunda-feira terça-feira quarta-feira quinta-feira sexta-feira sábado".split(" ");
const pad = (v) => String(v).padStart(2, "0");
const dateOf = (s) => new Date(s + "T12:00:00");
const iso = (d) => [d.getFullYear(), pad(d.getMonth() + 1), pad(d.getDate())].join("-");
function shift(s, n) {
    let d = dateOf(s);
    d.setDate(d.getDate() + n);
    return iso(d);
}
function monthShift(s, n) {
    let d = dateOf(s);
    d.setDate(1);
    d.setMonth(d.getMonth() + n);
    return iso(d);
}
const cap = (s) => s[0].toUpperCase() + s.slice(1);
const dayOf = (s) => weekdays[dateOf(s).getDay()];
const mn = (s) => months[dateOf(s).getMonth()];
const short = (s) => `${s.slice(-2)} ${mn(s).slice(0, 3)}`;
const fullDate = (s) => `${Number(s.slice(-2))} de ${mn(s)} de ${s.slice(0, 4)}`;
const relative = (s) =>
    s === TODAY
        ? "Hoje"
        : s === shift(TODAY, -1)
          ? "Ontem"
          : s === shift(TODAY, 1)
            ? "Amanhã"
            : short(s) + (s.slice(0, 4) !== TODAY.slice(0, 4) ? " " + s.slice(0, 4) : "");
const cash = (n) =>
    n == null ? "Não informado" : Number(n).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
const norm = (s) =>
    String(s)
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .toLowerCase()
        .replace(/[^a-z0-9]/g, "");
const count = (n, a, b) => `${n} ${n === 1 ? a : b}`;
const unique = (items) => [...new Set(items)];
const saved = (c) => c.state !== "new";
const tracked = (c) => c.state === "on";
const status = (c) =>
    ({ on: "Monitorado", paused: "Pausado", saved: "Na carteira", new: "Fora da carteira" })[c.state];
const partyName = (s) =>
    !s.name || s.name === "-" || (s.doc && norm(s.name) === norm(s.doc)) ? "Nome não informado" : tituloEstudio(s.name);
const partyDetail = (s) => {
    if (s.type === "Nome") return "Busca por Nome";
    return s.docSuffix ? `${s.type} final ${s.docSuffix}` : s.type;
};
const sourceName = (k) => {
    const s = src[k];
    if (!s) return k;
    return s.type === "OAB" ? "OAB " + s.name : [s.type, partyName(s), s.coverage].join(" · ");
};
const sourcesOf = (c) => c.origins.map(sourceName);
const originType = (k) => (typeof k === "string" ? k : src[k].type);
const originIcon = (type) =>
    ({ OAB: "certificate", CPF: "pessoa", CNPJ: "empresa", Nome: "busca", CNJ: "hash" })[type] || "link";
const oabsOf = (c) => c.origins.filter((k) => src[k]?.type === "OAB");

// IDs numéricos na tela são posições locais. Só chaves persistidas atravessam a API.
const payload = JSON.parse($("#dados-estudio").textContent);
$("#dados-estudio").remove();
const TODAY = payload.today;
const src = payload.sources,
    directories = payload.folders,
    people = payload.team.map((p) => tituloEstudio(p.name));
const ownerOf = (id) =>
    Math.max(
        0,
        payload.team.findIndex((p) => p.id === id),
    );
// Filtros e grupos comparam o cadastro original, mesmo quando duas grafias têm a mesma apresentação.
const clientLabel = (value) => value === "Sem cliente vinculado" ? value : tituloEstudio(value);
const cases = payload.cases.map((c, id) => ({
    ...c, id, lawyer: ownerOf(c.owner),
    caption: tituloEstudio(c.name),
}));
const indices = new Map(cases.map((c) => [c.key, c.id]));
const records = [],
    byCase = new Map(),
    byRef = new Map();
const compareTime = (a, b) =>
    ((a?.date || "") + (a?.time || "")).localeCompare((b?.date || "") + (b?.time || ""));
const trail = (ci) => byCase.get(ci) || [];
const latest = (c) => trail(c.id)[0];
const inFeed = (e) => !!e?.feed;
const incoming = () => records.filter(inFeed).sort((a, b) => compareTime(b, a));
const unread = () => incoming().filter((e) => !e.read);
const unreadCount = () => cases.reduce((n, c) => n + c.unread, 0);
const categories = ["Prazo", "Audiência", "Reunião", "Tarefa"];
const openTasks = () => tasks.filter((t) => !t.done && (!t.auto || t.date >= TODAY)).sort(compareTime);
const forCase = (ci) => openTasks().filter((t) => t.ci === ci);
const idFor = (key, ref) => byRef.get(key + "/" + ref) ?? null;
function acceptRows(rows, full = false) {
    const changed = new Set();
    for (const row of rows) {
        const ci = indices.get(row.process);
        if (ci == null) continue;
        const prev = idFor(row.process, row.ref);
        if (prev != null) {
            if (full) Object.assign(records[prev], { summary: row.summary, body: row.body, full: true });
            continue;
        }
        const id = records.length;
        const record = { ...row, id, ci, full, time: "" };
        records.push(record);
        byRef.set(row.process + "/" + row.ref, id);
        if (!byCase.has(ci)) byCase.set(ci, []);
        byCase.get(ci).push(record);
        changed.add(ci);
    }
    for (const ci of changed) trail(ci).sort((a, b) => compareTime(b, a));
}
acceptRows(payload.feed.items);
acceptRows(payload.latest);
acceptRows(payload.unread);
function linked(list) {
    return list
        .filter((t) => indices.has(t.process))
        .map((t) => {
            const ci = indices.get(t.process);
            return {
                ...t,
                ci,
                event: idFor(t.process, t.ref),
                owner: t.owner ? ownerOf(t.owner) : cases[ci].lawyer,
            };
        });
}
const notes = linked(payload.notes),
    tasks = linked(payload.tasks);
function resolveLinks() {
    for (const t of [...tasks, ...notes]) if (t.ref) t.event = idFor(cases[t.ci].key, t.ref);
}
const refOf = (event) => records[event]?.ref ?? null;
const endpoint = "/app/processos/studio";
const pathOf = (ci, kind) => "/" + cases[ci].key + "/" + kind;
const processUrl = (ci) => "/app/processos/" + cases[ci].key;
function invalid(input, message) {
    input.setCustomValidity(message);
    input.reportValidity();
}
function showError(message) {
    const target = modal.open ? modal : $("#toast");
    if (modal.open) {
        let error = modal.querySelector("[role=alert]");
        if (!error) {
            error = document.createElement("p");
            error.className = "inset errorBox";
            error.setAttribute("role", "alert");
            modal.querySelector(".modalBody").prepend(error);
        }
        error.textContent = message;
        error.scrollIntoView({ block: "nearest" });
    } else {
        clearTimeout(toastTimer);
        target.textContent = message;
        target.hidden = false;
        toastTimer = setTimeout(hideToast, 6500);
    }
}
const pending = new Set();
async function api(path, data = null, method = data ? "POST" : "GET") {
    const key = method + path;
    if (method !== "GET" && pending.has(key)) return null;
    pending.add(key);
    try {
        const response = await fetch(path.startsWith("/app/") ? path : endpoint + path, {
            method,
            credentials: "same-origin",
            redirect: "error",
            cache: "no-store",
            headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": $("meta[name=csrf-token]").content,
            },
            body: data ? JSON.stringify(data) : undefined,
        });
        if (response.status === 204) return {};
        const json = await response.json();
        if (!response.ok) {
            showError(
                response.status === 419 || response.status === 401
                    ? "Sua sessão expirou. Entre novamente para continuar."
                    : response.status === 404
                      ? "Este registro não está mais disponível. Atualize a página."
                      : json.erro ||
                        (response.status === 422
                            ? Object.values(json.errors || {})[0]?.[0] || "Confira os dados informados."
                            : "Não foi possível concluir a operação. Tente novamente."),
            );
            return null;
        }
        return json;
    } catch {
        showError("Falha ao conectar. Confira sua conexão e tente novamente.");
        return null;
    } finally {
        pending.delete(key);
    }
}
async function flag(ci, fields) {
    return api(pathOf(ci, "marcas"), fields, "PUT");
}
const readers = new Map();
async function readFull(id) {
    const e = records[id];
    if (!e || e.full) return e;
    if (!readers.has(id)) {
        readers.set(
            id,
            api("/atos?" + new URLSearchParams({ processo: cases[e.ci].key, ato: e.ref })).then((row) => {
                if (row) acceptRows([row], true);
                readers.delete(id);
                return row ? e : null;
            }),
        );
    }
    return readers.get(id);
}
function textOf(e) {
    const summary = e.title === e.summary ? "" : e.summary;
    return `${summary ? `<p class="pre">${esc(summary)}</p>` : ""}${e.body && e.body !== summary ? `<p class="pre">${esc(e.body)}</p>` : ""}`;
}
async function loadBody(id) {
    const e = await readFull(id);
    const el = $(`[data-body="${id}"]`);
    if (el) el.innerHTML = e ? textOf(e) : btn("Tentar novamente", `loadBody(${id})`, "textBtn");
}
// Os registros ficam em cache para notas e atalhos. Cada lista exibe só os IDs da página pedida.
function eventPage(data, page) {
    return { page, pages: data.pages || 1, ids: new Set(data.items.map(row => idFor(row.process, row.ref))) };
}
const pageState = new Map([["all", eventPage(payload.feed, 1)]]);
function keyFor(ci) {
    return ci == null ? view.by || "all" : "case" + ci;
}
function pageEvents(rows, ci = null) {
    const state = pageState.get(keyFor(ci));
    if (!state?.ids) return rows;
    const active = ci == null ? view.id : view.event;
    return rows.filter(e => state.ids.has(e.id) || e.id === active);
}
function eventControls(ci = null) {
    const state = pageState.get(keyFor(ci));
    if (state?.error) return btn("Tentar novamente", `loadEvents(${ci},${state.error})`, "textBtn");
    if (!state || state.pages <= 1) return "";
    return `<div class="end" data-events="${ci ?? ""}">${paginacaoEstudio(state.page, state.pages)}</div>`;
}
async function loadEvents(ci = null, page = 1) {
    const key = keyFor(ci), state = pageState.get(key) || {};
    if (state.busy) return;
    state.busy = true;
    pageState.set(key, state);
    const params = new URLSearchParams({ pagina: page });
    if (ci != null) params.set("processo", cases[ci].key);
    else params.set("filtro", { star: "favoritos", unread: "pendentes" }[key] || "todas");
    const data = await api("/atos?" + params);
    state.busy = false;
    if (!data) {
        state.error = page;
        if (key === keyFor(ci) && !modal.open) refresh();
        return;
    }
    if (data.pages && page > data.pages) return loadEvents(ci, data.pages);
    acceptRows(data.items);
    pageState.set(key, eventPage(data, page));
    resolveLinks();
    if (modal.open) return;
    if (
        (view.key === "case" && view.id === ci) ||
        (view.key === "board" && view.picked === ci) ||
        (view.key === "inbox" && ci == null && key === keyFor(null))
    ) {
        if (state.ids) {
            if (ci == null) view.id = null;
            else view.event = null;
        }
        refresh(!!state.ids);
    }
}
function loadSelection() {
    const ci = view.key === "case" ? view.id : view.key === "board" ? view.picked : null;
    if (ci != null && !pageState.has(keyFor(ci))) loadEvents(ci);
    if (view.key === "inbox") {
        if (!pageState.has(keyFor(null))) loadEvents();
        if (view.id != null && (!smallScreen.matches || view.reading)) loadBody(view.id);
    }
}

// Navegação, filtros e componentes comuns
Object.assign(paths, {
    next: "M4 12h16m-7-7 7 7-7 7",
    prev: "m15 6-6 6 6 6",
    down: "m6 9 6 6 6-6",
    up: "m6 15 6-6 6 6",
    outward: "M6 18 18 6M7 6h11v11",
    open: "M14 4h6v6m0-6L10 14M9 5H5a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h13a1 1 0 0 0 1-1v-4",
    inbox: "M3 13l3-9h12l3 9v7H3zM3 13h5l2 3h4l2-3h5",
    map: "M10 6a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm11 6a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM10 18a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM10 7l5 4m-5 6 5-4",
    hash: "M10 3 6 21M18 3l-4 18M4 8h17M3 16h17",
    court: "m3 8 9-5 9 5H3Zm3 3v6m4-6v6m4-6v6m4-6v6M3 20h18",
    book: "M12 6c-3-2-7-2-10-1v14c3-1 7-1 10 1 3-2 7-2 10-1V5c-3-1-7-1-10 1v14",
    layers: "m12 3 10 5-10 5L2 8zM2 12l10 5 10-5M2 16l10 5 10-5",
    settings: "M5 5h14v14H5zM8 9h8m-8 3h5m-5 3h6",
    edit: "m14 5 5 5M3 21l1-6L16 3q1-1 2 0l3 3q1 1 0 2L9 20Z",
    trash: "M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15m-8 4v7m4-7v7",
    dotcheck: "M21 11v1a9 9 0 1 1-6-8m-7 7 4 4 9-10",
    pause: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0ZM10 9v6m4-6v6",
    ended: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0ZM8 12h8",
    pinNote: "M9 4h9l-1 2-1 5 3 3H5l3-3 1-5-1-2h1ZM12 14v7",
    info: "M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM12 11v5m0-9v.2",
    agenda: "M3 5h18v16H3ZM7 3v4m10-4v4M3 10h18M7 14h1m3 0h1m3 0h1m-9 3h1m3 0h1",
    rows: "M4 4h16v6H4zM4 14h16v6H4z",
    sort: "M7 20V4m-4 4 4-4 4 4m6-4v16m-4-4 4 4 4-4",
    print: "M6 9V3h12v6M6 17H3V9h18v8h-3M6 14h12v7H6zm10-2h1",
    calc: "M5 2h14v20H5zM8 6h8m-8 5h1m3 0h1m3 0h.1M8 16h1m3 0h1m3 0h.1",
    calendarPlus: "M4 5h16v16H4zM8 3v4m8-4v4M4 10h16m-8 3v5m-2.5-2.5h5",
    undo: "M4 10h11a5 5 0 0 1 0 10h-4m-7-10 5-5m-5 5 5 5",
    mute: "M3 3l18 18M9 4a6 6 0 0 1 9 5l1 5M6 8l-1 6-2 3h13m-6 3h4",
    timeline:
        "M6 8v8M9 5a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM9 19a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM13 5h8M13 19h8M13 12h5",
    panelView: "M3 4h18v16H3zM14 4v16",
    mailOpen: "M3 9l9-6 9 6v12H3zM3 9l9 6 9-6",
    keyboard: "M2 6h20v13H2zM6 10h.1m4 0h.1m4 0h.1m4 0h.1M8 15h8",
});
const main = $("#content"),
    modal = $("#modal");
const smallScreen = matchMedia("(max-width:820px)");
const i = icon;
const btn = (label, cmd, cls = "secondary", ic = "") =>
    `<button type="button" class="${cls}" onclick="${esc(cmd)}">${ic ? i(ic) : ""}${label}</button>`;
const ib = (ic, title, cmd, cls = "") =>
    `<button type="button" class="ib ${cls}" aria-label="${esc(title)}" title="${esc(title)}" onclick="${esc(cmd)}">${i(ic)}</button>`;
const chip = (s, color = "", ic = "") => `<span class="chip ${color}">${ic ? i(ic) : ""}${s}</span>`;
const empty = (text, cmd = "", label = "", ic = "inbox") =>
    `<div class="empt">${i(ic)}<span>${esc(text)}</span>${cmd ? btn(label, cmd, "textBtn") : ""}</div>`;
const options = (list, value) =>
    list
        .map(
            ([v, t]) =>
                `<option value="${esc(v)}" ${String(value) === String(v) ? "selected" : ""}>${esc(t)}</option>`,
        )
        .join("");
const select = (name, list, value, code = "", title = "") =>
    `<select name="${name}" aria-label="${esc(title || name)}" ${code ? `onchange="${esc(code)}"` : ""}>${options(list, value)}</select>`;
const label = (text, element) => `<label>${text}${element}</label>`;
const avatar = (type) => identidadeEstudio.avatar(type, "person");
const countLabel = (n) => `<span class="num">${n}</span>`;
const statusChip = (c) =>
    chip(status(c), c.state === "on" ? "teal" : c.state === "paused" ? "amber" : "neutral");
const ico = (k, v = "") => `<span class="square ${v}">${i(k)}</span>`;
// A sigla ou inscrição continua no texto. Só o catálogo local determina a imagem e o recorte.
function institution(brand, fallback, cls) {
    const image = brand?.logo;
    const width = brand?.simbolo_largura;
    const crop = width ? ` class="symbolOnly" style="width:${(width / 32) * 100}%"` : "";
    const plate = image ? ` style="--logo-fundo:${esc(brand.fundo)}"` : "";
    return `<span class="institution ${cls}" aria-hidden="true"${plate}>
        ${image ? `<span${crop}><img src="${esc(image)}" alt="" decoding="async" draggable="false"></span>` : ""}${i(fallback)}
    </span>`;
}
const courtMark = (c) => institution(payload.courtLogos?.[c.court], "court", "courtMark");
const oabMark = () =>
    institution({ logo: "/images/orgaos/oab-nacional.png", fundo: "#ffffff" }, "certificate", "oabMark");
document.addEventListener(
    "error",
    (e) => {
        if (e.target.matches?.(".institution img")) e.target.parentElement.remove();
    },
    true,
);
const formData = (f) => Object.fromEntries(new FormData(f).entries());
const sub = (s, code) => `<button class="inline" onclick="${esc(code)}">${s}</button>`;
const titleBar = (t, desc, actions = "") =>
    `<div class="between pageTitle"><div><h1>${t}</h1>${desc ? `<p>${desc}</p>` : ""}</div>${actions ? `<div class="flex">${actions}</div>` : ""}</div>`;
const head = (t, action = "") => `<div class="between"><h2>${t}</h2>${action}</div>`;
const box = (heading, html, cls = "") =>
    `<section class="surface pad stack ${cls}">${heading}${html}</section>`;
const menuBar = (items, active, code) =>
    `<div class="switch">${items.map(([v, t]) => btn(t, code(v), active === v ? "current" : "")).join("")}</div>`;
let toastTimer;
function toast(text, undo = "") {
    clearTimeout(toastTimer);
    const el = $("#toast");
    el.innerHTML =
        i("check") +
        `<span>${esc(text)}</span>` +
        (undo ? btn("Desfazer", undo + ";hideToast()", "undo") : "");
    el.hidden = false;
    toastTimer = setTimeout(hideToast, undo ? 6800 : 3000);
}
function hideToast() {
    $("#toast").hidden = true;
}
function pop(title, html, cls = "", controls = "") {
    hideToast();
    modal.className = cls;
    modal.innerHTML = `<div class="between modalHead"><h2 id="modalTitle">${title}</h2>${controls}${ib("cross", "Fechar janela", "closePop()")}</div><div class="modalBody stack">${html}</div>`;
    if (!modal.open) modal.showModal();
    modal.scrollTop = 0;
    modal.querySelector("[autofocus]")?.focus();
}
function closePop() {
    modal.close();
}
function actions(yes = "Salvar", no = "Cancelar") {
    return `<div class="end">${btn(no, "closePop()", "quiet")}<button class="primary">${yes}</button></div>`;
}
modal.addEventListener("click", (e) => {
    if (e.target !== modal) return;
    const r = modal.getBoundingClientRect();
    if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) closePop();
});
async function copyText(value) {
    try {
        await navigator.clipboard.writeText(value);
        toast("Número copiado");
    } catch {
        pop(
            "Número do Processo",
            `<input readonly onfocus="this.select()" autofocus value="${esc(value)}"><small>Selecione e copie o número.</small>`,
        );
    }
}
const pages = {
    home: "Visão geral",
    inbox: "Movimentações",
    portfolio: "Processos",
    schedule: "Prazos",
    board: "Quadro",
    search: "Buscar processos",
    sources: "OAB e Alertas",
    case: "Trilha do processo",
};
const tabs = ["home", "inbox", "portfolio", "schedule", "board"];
let view = { key: "home", id: 0 },
    historyId = 0;
const breadcrumbs = new Map();
const viewLabel = (r) => (r.key === "case" ? cases[r.id].caption : pages[r.key]);
function savePosition() {
    view.scroll = main.scrollTop;
    view.splits = {};
    all("#content [data-scroll]").forEach((el) => (view.splits[el.dataset.scroll] = el.scrollTop));
}
function visit(key, id = 0, opts = {}) {
    savePosition();
    breadcrumbs.set(historyId, structuredClone(view));
    let prev = historyId;
    historyId++;
    view = { key, id, prev, scroll: 0, ...opts };
    breadcrumbs.set(historyId, view);
    history.pushState({ num: historyId }, "", routeHash(view));
    paint();
}
function back() {
    if (view.prev != null && breadcrumbs.has(view.prev)) {
        history.back();
        return;
    }
    visit("home");
}
window.onpopstate = (e) => {
    savePosition();
    breadcrumbs.set(historyId, structuredClone(view));
    // Um link direto para outro fragmento da página não traz posição no histórico do Estúdio.
    if (e.state?.num == null) {
        view = { ...initialSection(), prev: historyId };
        historyId++;
        history.replaceState({ num: historyId }, "", routeHash(view));
    } else {
        historyId = e.state.num;
        view = structuredClone(breadcrumbs.get(historyId) || initialSection());
    }
    paint();
};
const sections = $("#appbar .sectionNav");
const alertsLink = $("#appbar .prefs");
alertsLink.insertAdjacentHTML("afterbegin", i("bell"));
function markOverflow() {
    sections.classList.toggle("moreLeft", sections.scrollLeft > 1);
    sections.classList.toggle("moreRight", sections.scrollLeft + sections.clientWidth < sections.scrollWidth - 1);
}
sections.addEventListener("scroll", markOverflow);
function updateBar() {
    const active = view.key === "case" ? "portfolio" : view.key;
    const detail = view.key === "case" || view.key === "search";
    const previous = breadcrumbs.get(view.prev);
    const title = { home: "Processos", portfolio: "Carteira", case: "Trilha" }[view.key] || pages[view.key];
    const parent = view.key === "home" ? null : { label: "Processos", run: () => visit("home") };
    setHeader(title, {
        back: detail ? { label: previous && previous.key !== "home" ? viewLabel(previous) : "Processos", run: back } : parent,
        pageTitle: !main.querySelector("h1"),
        actions: view.key === "search" ? "" :
            `<button type="button" class="primary" aria-label="Buscar processos" title="Buscar processos" onclick="openSearch()">${i("busca")}<span class="studioSearchLabel">Buscar</span><span class="studioWide">processos</span></button>`,
    });
    sections.innerHTML = tabs.map((t) => btn(pages[t] + (t === "inbox" && unreadCount() ? countLabel(unreadCount()) : ""), `visit('${t}')`, active === t ? "on" : "")).join("");
    if (active === "sources") alertsLink.setAttribute("aria-current", "page");
    else alertsLink.removeAttribute("aria-current");
    const selected = sections.querySelector(".on");
    if (selected) {
        selected.setAttribute("aria-current", "page");
        sections.scrollLeft = selected.offsetLeft - sections.offsetLeft - (sections.clientWidth - selected.clientWidth) / 2;
    }
    markOverflow();
    document.title = viewLabel(view) + " · OficialData";
}
function paint() {
    closePop();
    railOpen(false);
    hideToast();
    main.className = "screen screen-" + view.key;
    const html = {
        home: homeView,
        inbox: inboxView,
        portfolio: portfolioView,
        schedule: calendarView,
        board: boardView,
        search: searchView,
        sources: sourcesView,
        case: detailView,
    }[view.key]();
    main.innerHTML =
        view.key === "board" || view.key === "inbox" ? html : `<div class="workspaceContent">${html}</div>`;
    updateBar();
    fitWorkspace();
    if (view.key === "board") setupBoard();
    if (view.key === "inbox") setupInbox();
    loadSelection();
    if (view.key === "case" && view.event != null && !view.scroll)
        requestAnimationFrame(() => {
            if (view.key === "case") focusEvent();
        });
    main.scrollTop = view.scroll || 0;
    all("#content [data-scroll]").forEach((el) => (el.scrollTop = view.splits?.[el.dataset.scroll] || 0));
    const active = main.querySelector(".tabs .selected,.detailTabs .selected");
    if (active)
        active.parentElement.scrollLeft = Math.max(
            0,
            active.offsetLeft - active.parentElement.offsetLeft - 60,
        );
}
function refresh(reset = false) {
    savePosition();
    if (reset) {
        view.scroll = 0;
        view.splits = {};
    }
    const f = document.activeElement,
        focus = f?.dataset?.focus,
        prior = focus ? f.selectionStart : null;
    paint();
    if (focus) {
        const target = main.querySelector(`[data-focus="${focus}"]`);
        target?.focus({ preventScroll: true });
        if (prior != null) target?.setSelectionRange(prior, prior);
    }
}
function quickFind(key, placeholder, text, cmd) {
    return `<div class="qbox">${i("busca")}<input data-focus="${key}" type="search" autocomplete="off" aria-label="${esc(placeholder)}" placeholder="${esc(placeholder)}" value="${esc(text || "")}" oninput="${esc(cmd)}"></div>`;
}
function showCase(ci, tab = "trail", event = null) {
    visit("case", ci, { tab, event });
}
function showBoard(ci) {
    visit("board", ci, { picked: ci, hub: cases[ci].hub, drawerTab: "trail" });
}
function openInbox(id = null, by = "all", filter = {}) {
    visit("inbox", id, { reading: id != null, by, filter });
}
function openSearch(q = "", type = "Parte") {
    visit("search", 0, { q, type, submitted: !!q });
}
function showDay(d = TODAY) {
    visit("schedule", 0, { day: d });
}

// Mutações são aplicadas à tela após confirmação do servidor.

// Leitura, anotações, compromissos e organização da carteira
async function setRead(id, value, quiet = false) {
    const e = records[id];
    if (!e || e.read === value) return true;
    if (!(await flag(e.ci, { ato: e.ref, lido: value }))) return false;
    if (e.feed) cases[e.ci].unread = Math.max(0, cases[e.ci].unread + (value ? -1 : 1));
    e.read = value;
    if (view.key === "inbox" && view.id === id && value && view.by === "unread") view.id = null;
    refresh();
    if (!quiet) toast(value ? "Marcada como lida" : "Marcada como não lida", `setRead(${id},${!value},true)`);
    return true;
}
function markRead(id, flip = false) {
    return setRead(id, flip ? !records[id].read : true);
}
async function starEvent(id) {
    const e = records[id],
        favorite = !e.star;
    if (!(await flag(e.ci, { ato: e.ref, favorito: favorite }))) return;
    e.star = favorite;
    refresh();
    toast(e.star ? "Movimentação adicionada aos destaques" : "Removida dos destaques");
}
async function starCase(ci) {
    const favorite = !cases[ci].star;
    if (!(await flag(ci, { favorito: favorite }))) return;
    cases[ci].star = favorite;
    refresh();
    toast(favorite ? "Processo adicionado aos favoritos" : "Processo removido dos favoritos");
}
async function assignOwner(ci, owner) {
    if (!(await flag(ci, { responsavel_id: payload.team[owner].id }))) return;
    cases[ci].lawyer = owner;
    refresh();
    toast("Responsável atualizado");
}
async function updateNote(ci, event, id, text, pinned) {
    const result = await api(pathOf(ci, "anotacoes"), { id, ato: refOf(event), texto: text, fixada: pinned });
    if (!result) return;
    const n = notes.find((n) => n.id === id);
    if (n) Object.assign(n, { text, pinned, date: result.date });
    else notes.push({ ci, event, id: result.id, text, pinned, date: result.date, ref: refOf(event) });
    refresh();
    toast("Anotação salva no processo");
}
function saveNote(f, ci, event, id) {
    const text = f.text.value.trim();
    if (!text) return invalid(f.text, "Escreva uma anotação.");
    return updateNote(ci, event, id, text, f.pin.checked);
}
function pinNote(id) {
    const n = notes.find((n) => n.id === id);
    return updateNote(n.ci, n.event, id, n.text, !n.pinned);
}
async function removeNote(id) {
    const index = notes.findIndex((n) => n.id === id);
    if (index < 0 || !(await api(pathOf(notes[index].ci, "anotacoes/" + id), null, "DELETE"))) return;
    notes.splice(index, 1);
    refresh();
    toast("Anotação excluída");
}
async function openLinked(ci, ref) {
    const data = await api("/atos?" + new URLSearchParams({ processo: cases[ci].key, ato: ref }));
    if (!data) return;
    acceptRows([data], true);
    resolveLinks();
    return readDoc(idFor(cases[ci].key, ref));
}
async function readDoc(id) {
    const e = await readFull(id);
    if (!e) return;
    const c = cases[e.ci];
    if (!e.read && !(await setRead(id, true, true))) return;
    pop(
        e.source === "DJEN" ? "Publicação do DJEN" : "Documento do Processo",
        `<article class="docSheet">
 <div class="centerIcon">${i("court")}</div><h3>${esc(c.unit)}</h3><small>${esc(c.court)} · ${esc(c.cnj)}</small>
 <hr><div class="stack gap8"><b>${esc(c.caption)}</b><small>${esc(c.type)} · ${fullDate(e.date)}</small></div>
 <h2>${esc(e.title)}</h2>${textOf(e)}<hr><small>${esc(e.source)} · Confira o ato na fonte oficial.</small></article>
 <div class="between">${btn("Anotar", `noteEditor(${c.id},${id})`, "secondary", "note")}${taskActions(c.id, id)}</div>`,
        "modalWide",
    );
}
async function completeTask(id, undo = false) {
    const t = taskBy(id);
    if (!t || t.auto) return;
    const done = !t.done;
    if (!(await api(pathOf(t.ci, "compromissos/" + id), { concluido: done }, "PATCH"))) return;
    t.done = done;
    refresh();
    toast(t.done ? "Compromisso concluído" : "Compromisso reaberto", undo ? "" : `completeTask(${id},true)`);
}
async function moveTask(id, d, undo = false) {
    const t = taskBy(id);
    if (!t || t.auto) return;
    const prev = t.date;
    if (!(await api(pathOf(t.ci, "compromissos/" + id), { data: d }, "PATCH"))) return;
    t.date = d;
    changeDay(d);
    toast("Compromisso remarcado", undo ? "" : `moveTask(${id},'${prev}',true)`);
}
async function saveTask(form, id, event) {
    const f = formData(form),
        t = taskBy(id);
    const values = {
        ci: +f.ci,
        kind: +f.kind,
        owner: +f.owner,
        date: f.date,
        time: f.time,
        title: f.title.trim(),
        details: f.details.trim(),
        event,
    };
    if (!values.title) return invalid(form.elements.title, "Informe a providência.");
    const result = await api(pathOf(values.ci, "compromissos"), {
        id,
        ato: refOf(event),
        tipo: values.kind,
        responsavel_id: payload.team[values.owner].id,
        data: values.date,
        hora: values.time,
        titulo: values.title,
        observacoes: values.details,
    });
    if (!result) return;
    if (t) Object.assign(t, values);
    else tasks.push({ id: result.id, done: false, ...values, ref: refOf(event) });
    if (view.key === "schedule")
        Object.assign(view, {
            day: values.date,
            kind: "",
            finished: "all",
            owner: "",
            pageList: 0,
            pageAgenda: 0,
        });
    refresh();
    toast((t ? "Atualizado" : "Agendado") + " · " + short(values.date) + " às " + values.time);
    $("#toast").innerHTML += btn("Ver", `taskCard(${result.id})`, "undo");
}
function sourceTask(t) {
    const c = cases[t.ci];
    pop(
        t.kind === 0 ? "Início de prazo" : "Audiência",
        `<div class="stack gap8">${chip(fullDate(t.date), kindColor[t.kind], kindIcon[t.kind])}
 <h2 class="large wraptext">${esc(t.title)}</h2><p>${esc(t.details)}</p></div>
 <div class="inset"><b>${esc(c.caption)}</b><small>${esc(c.cnj)}</small>${btn("Abrir trilha", `showCase(${c.id})`, "textBtn", "timeline")}</div>
 <p>${t.kind === 0 ? "A data indica o início do prazo. Confira o vencimento no tribunal." : "Confirme a data e o horário com o tribunal."} Este registro vem da agenda processual.</p>
 <div class="end">${btn("Fechar", "closePop()", "quiet")}${btn("Criar compromisso", `editTask(null,${c.id},null,'${t.date}')`, "primary", "plus")}</div>`,
    );
}

const inFolder = (c, id) => id === -1 || (!id ? !c.folders.length : c.folders.includes(id));
const folderNames = (c) => c.folders.map(folderTitle).join(", ") || "Avulsos";
const folderFrom = () => (view.key === "portfolio" && view.folder > 0 ? view.folder : null);
function folderMarker(c) {
    const first = c.folders.includes(folderFrom()) ? folderFrom() : c.folders[0];
    return `<button class="folderMarker" title="Mover ${esc(c.caption)} · ${esc(folderNames(c))}" onclick="moveDialog([${c.id}])">${fIcon(folderBy(first))}<span>${esc(folderTitle(first))}${c.folders.length > 1 ? " +" + (c.folders.length - 1) : ""}</span></button>`;
}
function movePayload(ids) {
    return { processos: ids.map((id) => cases[id].key), de: folderFrom() };
}
function moved(ids, dest, from) {
    ids.forEach((id) => {
        const c = cases[id];
        const keep = from ? c.folders.filter((k) => k !== from) : c.folders.length > 1 ? c.folders : [];
        c.folders = dest ? unique([dest, ...keep]) : [];
    });
    view.selection = [];
}
async function saveFolder(form, id, ids) {
    const name = form.folderName.value.trim();
    if (!name || directories.some((f) => f.id !== id && f.name.toLowerCase() === name.toLowerCase()))
        return invalid(form.folderName, name ? "Esta pasta já existe." : "Digite o nome da pasta.");
    const move = movePayload(ids);
    const data = await api("/pastas", { id: id || null, nome: name, cor: +form.tone.value, ...move });
    if (!data) return;
    if (id) Object.assign(folderBy(id), data);
    else directories.push(data);
    if (ids.length) moved(ids, data.id, move.de);
    if (!id && view.key === "portfolio") selectFolder(data.id);
    else refresh();
    toast(id ? "Pasta atualizada" : "Pasta criada");
}
async function removeFolder(id) {
    if (!(await api("/pastas/" + id, null, "DELETE"))) return;
    for (const c of cases) c.folders = c.folders.filter((k) => k !== id);
    directories.splice(
        directories.findIndex((f) => f.id === id),
        1,
    );
    selectFolder(0);
    toast("Pasta excluída. Processos preservados.");
}
async function moveCases(ids, id, confirmed = false) {
    if (!ids.length || (id && !folderBy(id))) return;
    if (!id && !confirmed && ids.some((k) => cases[k].folders.length > 1)) {
        pop(
            "Mover para Avulsos?",
            `<p>Esta ação remove os processos selecionados de todas as pastas. Acompanhamentos e anotações permanecem.</p><div class="end">${btn("Cancelar", "closePop()")}${btn("Mover para Avulsos", `moveCases([${ids}],0,true)`, "primary")}</div>`,
        );
        return;
    }
    const data = movePayload(ids);
    if (data.de === id) data.de = null;
    if (!(await api("/mover", { ...data, para: id || null }))) return;
    moved(ids, id, data.de);
    refresh();
    toast("Destino · " + folderTitle(id));
}

// Formulários e detalhes compartilhados
const kindIcon = ["flag", "processo", "users", "check"];
const kindColor = ["orange", "purple", "blue", "teal"];
const taskBy = (id) => tasks.find((t) => t.id === id);
function dayTask(t, { shortTitle = false, showDate = false, compact = false } = {}) {
    const c = cases[t.ci],
        overdue = !t.auto && !t.done && t.date < TODAY;
    return `<div class="dayTask ${t.done ? "finished" : ""} ${compact ? "compact" : ""}">
 <button class="taskTime" onclick="taskCard(${t.id})">${showDate ? `<small>${relative(t.date)}</small>` : ""}${t.time || "—"}</button>
 <button class="taskName cat${t.kind}" onclick="taskCard(${t.id})"><b>${esc(t.title)}</b>${!shortTitle ? `<small>${esc(c.caption)}</small>` : `<small>${categories[t.kind]} · ${esc(people[t.owner])}</small>`}${overdue ? chip("Em atraso", "orange") : ""}</button>
 ${t.auto ? ib("info", "Data do tribunal", `taskCard(${t.id})`, "complete") : ib(t.done ? "dotcheck" : "check", t.done ? "Reabrir compromisso" : "Concluir compromisso", `completeTask(${t.id})`, "complete")}</div>`;
}
function taskCard(id) {
    const t = taskBy(id),
        c = cases[t.ci];
    if (t.auto) return sourceTask(t);
    pop(
        categories[t.kind],
        `<div class="stack gap8">${chip(t.done ? "Concluído" : relative(t.date) + " · " + t.time, kindColor[t.kind], kindIcon[t.kind])}<h2 class="large wraptext">${esc(t.title)}</h2><p>${cap(dayOf(t.date))}, ${fullDate(t.date)} às ${t.time}</p></div>
 <div class="inset stack gap8"><div class="between"><b>${esc(c.caption)}</b>${btn("Abrir trilha", `showCase(${t.ci})`, "textBtn", "timeline")}</div><small>${esc(c.cnj)}</small>${t.event != null ? btn("Ato de origem · " + esc(records[t.event].title), `readDoc(${t.event})`, "textBtn", "doc") : t.ref ? btn("Ato de origem", `openLinked(${t.ci},taskBy(${id}).ref)`, "textBtn", "doc") : ""}</div>
 <div class="flex">${avatar("PF")}<div><small>Responsável</small>${esc(people[t.owner])}</div></div>
 ${t.details ? `<p class="pre">${esc(t.details)}</p>` : ""}
 <div class="between">${btn("Editar ou remarcar", `editTask(${id})`, "secondary", "edit")}${btn(t.done ? "Reabrir" : "Concluir", `completeTask(${id})`, "primary", t.done ? "undo" : "check")}</div>`,
    );
}
function editTask(id = null, ci = null, event = null, day = null) {
    const t = taskBy(id),
        e = records[event],
        isEdit = !!t;
    if (t?.auto) return sourceTask(t);
    if (!cases.length)
        return pop(
            "Novo compromisso",
            empty(
                "Adicione um processo à carteira para vincular um compromisso.",
                "openSearch()",
                "Buscar processos",
                "busca",
            ),
        );
    const fixed = t?.ci ?? ci;
    const owner = t?.owner ?? cases[fixed]?.lawyer ?? 0;
    const list = cases.filter((c) => saved(c) || c.id === fixed);
    const date = t?.date || day || (view.key === "schedule" ? view.day : TODAY) || TODAY;
    const initial = t?.title || (e ? "Revisar " + e.title.toLowerCase() : "");
    const origin = t?.event ?? event;
    pop(
        isEdit ? "Editar compromisso" : "Novo compromisso",
        `<form class="stack" onsubmit="event.preventDefault();saveTask(this,${id},${origin})">
 ${
     fixed == null
         ? label(
               "Processo",
               select(
                   "ci",
                   list.map((c) => [c.id, c.caption + " · " + c.cnj]),
                   list[0].id,
                   "this.form.owner.value=cases[+this.value].lawyer",
               ),
           )
         : `<div class="inset"><b>${esc(cases[fixed].caption)}</b><small>${origin != null ? "Vinculado a " + esc(records[origin].title.toLowerCase()) + " · " : ""}${esc(cases[fixed].cnj)}</small><input type="hidden" name="ci" value="${fixed}"></div>`
 }
 ${label("Providência", `<input required autofocus name="title" maxlength="110" oninput="this.setCustomValidity('')" value="${esc(initial)}" placeholder="Ex. Conferir documentos" pattern=".*\\S.*">`)}
 <div class="twoFields">${label(
     "Tipo",
     select(
         "kind",
         categories.map((k, j) => [j, k]),
         t?.kind ?? (e?.title.startsWith("Audiência") ? 1 : 0),
     ),
 )}${label(
     "Responsável",
     select(
         "owner",
         people.map((k, j) => [j, k]),
         owner,
     ),
 )}</div>
 <div class="twoFields">${label("Data", `<input required type="date" name="date" min="2000-01-01" max="2099-12-31" value="${date}">`)}${label("Horário", `<input required type="time" name="time" value="${t?.time ?? "14:00"}">`)}</div>
 ${label("Observações", `<textarea name="details" maxlength="1200" placeholder="Opcional">${esc(t?.details || "")}</textarea>`)}
 <small>Confira a data no documento. Os prazos são registrados manualmente.</small>
 ${actions(isEdit ? "Salvar alterações" : "Adicionar à agenda")}</form>`,
        "modalWide",
    );
}
function taskActions(ci, event, compact = false) {
    const tied = tasks.filter((t) => t.event === event && !t.done);
    return tied.length
        ? btn(
              (compact ? "Prazo · " : "Na agenda · ") + relative(tied[0].date) + " " + tied[0].time,
              `taskCard(${tied[0].id})`,
              "secondary",
              "calendar",
          )
        : btn("Agendar prazo", `editTask(null,${ci},${event})`, "primary", "calendarPlus");
}
function calc(ci) {
    pop(
        "Simular honorários",
        `<p>${esc(cases[ci].caption)}</p><form class="stack" onsubmit="event.preventDefault();this.querySelector('output').textContent=cash(this.base.value*this.rate.value/100)">${label("Valor base (R$)", `<input name="base" type="number" step="0.01" min="0" required value="${cases[ci].value ?? ""}">`)}${label("Percentual (%)", '<input name="rate" type="number" step="0.01" min="0" required value="10">')}<button class="primary">Calcular</button><output class="inset">${cases[ci].value == null ? "Informe o valor base" : cash(cases[ci].value * 0.1)}</output></form>`,
    );
}
const watchAction = (c, cls = "secondary") =>
    btn(
        tracked(c)
            ? "Pausar acompanhamento"
            : c.state === "paused"
              ? "Retomar acompanhamento"
              : "Monitorar processo",
        `toggleWatch(${c.id})`,
        cls,
        "bell",
    );
const caseStar = (c) =>
    ib(
        "star",
        c.star ? "Remover dos favoritos" : "Favoritar processo",
        `starCase(${c.id})`,
        c.star ? "starred" : "",
    );
const caseNotes = (ci) =>
    notes.filter((n) => n.ci === ci).sort((a, b) => Number(b.pinned) - Number(a.pinned) || b.id - a.id);
const eventNotes = (id) => notes.filter((n) => n.event === id);
function noteEditor(ci, event = null, id = null) {
    const n = notes.find((n) => n.id === id);
    pop(
        n ? "Editar anotação" : "Nova anotação",
        `<form class="stack" onsubmit="event.preventDefault();saveNote(this,${ci},${event},${id})">
 <div><b>${esc(cases[ci].caption)}</b><small>${event != null ? "Sobre " + esc(records[event].title.toLowerCase()) + " · " + short(records[event].date) : "Anotação geral do processo"}</small></div>
 <textarea aria-label="Texto da anotação" required maxlength="3000" autofocus name="text" rows="6" placeholder="Registre uma decisão, dúvida ou próximo passo…" oninput="this.setCustomValidity('')">${esc(n?.text || "")}</textarea>
 <label class="checkline"><input type="checkbox" name="pin" ${n?.pinned ? "checked" : ""}>Fixar no início das anotações</label>
 <small>Salva na trilha deste processo, dentro da sua conta.</small>
 ${actions("Salvar anotação")}</form>`,
        "modalWide",
    );
}
function confirmNote(id) {
    pop(
        "Excluir anotação?",
        `<p class="pre">${esc(notes.find((n) => n.id === id).text)}</p><div class="end">${btn("Cancelar", "closePop()")}${btn("Excluir", `removeNote(${id})`, "danger", "trash")}</div>`,
    );
}
function noteBlock(n, compact = false) {
    return `<div class="noteBlock ${compact ? "briefNote" : ""}"><div class="between"><div class="flex">${n.pinned ? i("pinNote") : ""}<small>${relative(n.date)} · ${esc(people[0])}</small></div><div class="flex tight">${ib("edit", "Editar anotação", `noteEditor(${n.ci},${n.event},${n.id})`)}${compact ? "" : ib("pinNote", n.pinned ? "Desafixar" : "Fixar", `pinNote(${n.id})`, n.pinned ? "selected" : "") + ib("trash", "Excluir anotação", `confirmNote(${n.id})`)}</div></div>
 <p class="pre">${esc(n.text)}</p>${n.event == null ? (n.ref ? btn("Ato de origem", `openLinked(${n.ci},notes.find(n=>n.id===${n.id}).ref)`, "textBtn", "link") : "") : btn(esc(records[n.event].title), `readDoc(${n.event})`, "textBtn smallBtn", "link")}</div>`;
}

// The illustration is local SVG so the overview remains usable from a file URL.

// Visão geral
function agendaArtwork() {
    return `<svg aria-hidden="true" class="agendaArt" viewBox="0 0 300 210" fill="none">
 <defs><pattern id="graph" width="16" height="16" patternUnits="userSpaceOnUse"><circle cx="8" cy="8" r=".9" fill="#bfdfff" opacity=".34"/></pattern>
 <linearGradient id="paperblue" x1="0" x2="1" y1="1" y2="0"><stop stop-color="#1e488b"/><stop offset="1" stop-color="#3268ba"/></linearGradient>
 <linearGradient id="fold" x1="0" y1="0" x2=".8" y2=".85"><stop stop-color="#dcedff"/><stop offset="1" stop-color="#70a3fb"/></linearGradient></defs>
 <rect width="300" height="210" fill="url(#graph)"/>
 <g stroke="#6799e9" stroke-width=".8" opacity=".7" fill="none"><circle cx="160" cy="105" r="101"/><circle cx="160" cy="105" r="85" stroke-dasharray="3 6"/><path d="M8 123h42l22 22h45M185 24h46l22 22h37M197 171h47l17-17h43" />
 <g fill="#82d2ff"><circle cx="50" cy="123" r="3"/><circle cx="231" cy="24" r="3"/><circle cx="244" cy="171" r="3"/></g></g>
 <g transform="rotate(14 170 94)"><rect x="119" y="39" width="94" height="125" rx="9" fill="#183c75" stroke="#81abf9" stroke-width="1.3"/></g>
 <g transform="rotate(-10 144 102)"><path d="M106 39h62l26 27v89q0 10-10 10h-78q-10 0-10-10V49q0-10 10-10Z" stroke="#a1c8ff" stroke-width="1.6" fill="url(#paperblue)"/><path d="M168 39v20q0 7 7 7h19Z" fill="url(#fold)"/>
 <g fill="none" stroke-linecap="round"><path d="M112 61h24m-24 7h14" stroke="#ddedff" stroke-width="3.1"/><path d="M112 85h65m-65 9h65m-65 9h46m-46 22h40m-40 9h30" stroke="#99c0ff" stroke-width="2.5"/><path d="M112 114h49" stroke="#5bd7d4" stroke-width="4"/></g></g>
 <g transform="translate(193 143)"><circle r="35" fill="#102f63" stroke="#70a4ef" stroke-width="2"/><circle r="28" fill="#e9f5ff"/><path d="M0-16V0l12 7" fill="none" stroke="#134ba0" stroke-linecap="round" stroke-width="3.5"/><circle r="3.5" fill="#2370db"/></g>
 </svg>`;
}
function focusCard() {
    const todos = openTasks(),
        t = todos[0];
    if (!cases.length)
        return `<div class="focusTask">${agendaArtwork()}<div class="stack"><h2>Comece sua carteira</h2><p>Encontre um processo ou acompanhe uma inscrição da OAB.</p><div class="flex">${btn("Buscar processos", "openSearch()", "onNavy", "busca")}${btn("Cadastrar OAB", "sourceEditor()", "bareNavy")}</div></div></div>`;
    if (!t)
        return `<div class="focusTask">${agendaArtwork()}<div class="stack"><h2>Agenda em dia</h2><p>Nenhum compromisso em aberto.</p>${btn("Novo compromisso", "editTask()", "onNavy", "plus")}</div></div>`;
    const c = cases[t.ci],
        deadline = t.kind === 0;
    const hint =
        t.date < TODAY
            ? "Em atraso"
            : deadline
              ? "Prazo · " + relative(t.date).toLowerCase()
              : "Próximo compromisso · " + relative(t.date).toLowerCase();
    return `<section class="focusTask">${agendaArtwork()}<div class="stack"><div class="priority">${i("clock")}${hint}${t.time ? " às " + t.time : ""}</div>
 <div><h2>${esc(t.title)}</h2><p>${esc(c.caption)} <span>·</span> ${esc(c.court)} <span>·</span> ${esc(c.type)}</p></div>
 <div class="flex">${btn(deadline ? "Revisar prazo" : "Ver compromisso", `taskCard(${t.id})`, "onNavy")}${btn("Abrir trilha " + i("outward"), `showCase(${c.id})`, "bareNavy")}</div></div></section>`;
}
function eventIcon(e) {
    if (e.title.includes("Audiência")) return ico("calendar", "purple");
    if (e.title.includes("Decisão")) return ico("processo", "teal");
    return e.source === "DJEN" ? ico("mailOpen", "blue") : ico("doc", "neutral");
}
function todaysNews() {
    const newOnes = unread(),
        rows = newOnes.length ? newOnes : incoming();
    return `<section class="surface briefing"><div class="between insetHead"><h2>${newOnes.length ? "Para ler" : "Últimas movimentações"} ${newOnes.length ? countLabel(unreadCount()) : ""}</h2>${btn("Ver todas " + i("next"), "openInbox()", "textBtn")}</div>
 ${
     rows
         .slice(0, 5)
         .map(
             (e) => `<button class="newsRow" onclick="openInbox(${e.id})">${eventIcon(e)}
 <span class="grow"><b>${esc(e.title)}</b><small>${esc(cases[e.ci].caption)} · ${esc(e.source)}</small></span>
 <span class="briefTime">${relative(e.date)}</span>${i("arrow")}</button>`,
         )
         .join("") || empty("Nenhum ato disponível.")
 }</section>`;
}
function weekStrip(day, cmd) {
    const start = shift(day, -((dateOf(day).getDay() + 6) % 7));
    return `<div class="weekStrip">${Array.from({ length: 7 }, (_, k) => {
        const d = shift(start, k),
            ts = tasks.filter((t) => t.date === d && !t.done);
        return `<button class="${d === day ? "current" : d === TODAY ? "isToday" : ""}" onclick="${cmd}('${d}')" title="${cap(dayOf(d))}, ${short(d)} · ${count(ts.length, "compromisso", "compromissos")}" aria-pressed="${d === day}">
  <span>${cap(dayOf(d).slice(0, 3))}</span><b>${d.slice(-2)}</b><span class="dots">${ts
      .slice(0, 3)
      .map((t) => `<i class="cat${t.kind}"></i>`)
      .join("")}</span></button>`;
    }).join("")}</div>`;
}
function pickBriefDay(day) {
    view.day = day;
    view.pageHome = 0;
    refresh();
}
function briefAgenda() {
    const day = view.day || TODAY,
        ts = tasks.filter((t) => t.date === day).sort(compareTime);
    return `<section class="surface pad stack dayPeek">
 ${head("Agenda", ib("plus", "Novo compromisso", `editTask(null,null,null,'${day}')`, "secondary"))}
 ${weekStrip(day, "pickBriefDay")}
 <div class="between"><b>${relative(day)} · ${short(day)}</b><div class="pageControls" id="dayPager"></div></div>
 <div class="dailyList">${ts.map((t) => dayTask(t, { compact: true })).join("") || empty("Dia livre.", "editTask(null,null,null,'" + day + "')", "Adicionar compromisso", "calendar")}</div>
 ${btn("Abrir agenda " + i("next"), `showDay('${day}')`, "textBtn wide")}</section>`;
}
function pendingOAB() {
    const c = cases.find((c) => c.state === "saved" && oabsOf(c).some((k) => src[k].on));
    if (!c)
        return box(
            head("Seus favoritos", btn("Ver carteira", "visit('portfolio')", "textBtn")),
            cases
                .filter((c) => c.star && saved(c))
                .slice(0, 1)
                .map((c) => btn(esc(c.caption), `showCase(${c.id})`, "summaryLink", "star"))
                .join("") || empty("Nenhum favorito."),
        );
    return `<section class="surface pad stack gap12">${head("Encontrado pela OAB", oabMark())}<div><h3>${esc(c.caption)}</h3><small>${esc(sourceName(oabsOf(c)[0]))} · ${esc(c.court)}</small></div><p>Acompanhamento individual do tribunal desativado.</p><div class="flex">${btn("Ver processo", `showCase(${c.id})`, "textBtn", "timeline")}${btn("Monitorar", `toggleWatch(${c.id})`, "secondary", "bell")}</div></section>`;
}
function homeView() {
    const n = openTasks().filter((t) => t.date === TODAY).length;
    const unread = unreadCount();
    const summary = [
        unread && sub(count(unread, "movimentação não lida", "movimentações não lidas"), "openInbox(null,'unread')"),
        n && sub(count(n, "compromisso hoje", "compromissos hoje"), "showDay()"),
    ].filter(Boolean).join(" · ");
    return `<div class="stack roomy overview"><div class="between greeting"><div>${summary ? `<p>${summary}</p>` : ""}</div>
 ${btn("Minha carteira " + countLabel(cases.filter(saved).length.toLocaleString("pt-BR")), "visit('portfolio')", "secondary", "folder")}</div>
 <div class="homeGrid"><div class="heroSlot">${focusCard()}</div><div class="newsSlot">${todaysNews()}</div><div class="diarySlot">${briefAgenda()}</div><div class="oabSlot">${pendingOAB()}</div></div></div>`;
}

// Caixa de movimentações do DJEN e dos tribunais
const filterNames = {
    origin: "Origem do Processo",
    court: "Tribunal",
    lawyer: "Responsável",
    client: "Cliente",
    channel: "Fonte do ato",
    status: "Acompanhamento",
    range: "Período",
};
// A origem é o índice local da inscrição ou vigilância, ou uma origem avulsa (CNJ, Nome...).
// Duas vigilâncias com o mesmo nome e tribunal continuam distintas no filtro.
function filterLabel(key, value) {
    if (key === "client") return clientLabel(value);
    if (key === "lawyer") return tituloEstudio(value);
    if (key !== "origin") return value;
    const s = src[value];
    return s?.docSuffix ? [partyDetail(s), partyName(s), s.coverage].join(" · ") : sourceName(value);
}
function availableFilters() {
    const values = {
        origin: unique(cases.flatMap((c) => c.origins)),
        court: unique(cases.map((c) => c.court)),
        lawyer: payload.team.map((p) => p.name),
        client: unique(cases.filter(saved).map((c) => c.client)),
        channel: ["DJEN", "Tribunais"],
        status: ["Monitorado", "Na carteira", "Pausado"],
        range: ["Hoje", "Últimos 7 dias", "Últimos 30 dias"],
    };
    for (const k of view.key === "portfolio" ? ["channel", "range"] : ["status"]) delete values[k];
    return values;
}
function filtersUI() {
    const list = Object.entries(availableFilters())
        .map(([key, values]) =>
            label(
                filterNames[key],
                select(key, [["", "Todos"], ...values.map((o) => [o, filterLabel(key, o)])], view.filter?.[key]),
            ),
        )
        .join("");
    pop(
        "Filtrar " + (view.key === "inbox" ? "movimentações" : "processos"),
        `<form class="stack" onsubmit="event.preventDefault();applyFilters(formData(this))"><div class="twoFields">${list}</div>
 <small>Uma publicação da OAB e um ato do tribunal podem pertencer ao mesmo processo.</small><div class="between">${btn("Limpar filtros", "applyFilters({})", "textBtn")}<button class="primary">Aplicar filtros</button></div></form>`,
        "modalWide",
    );
}
function applyFilters(filters) {
    view.pageCases = 0;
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
        return `<button type="button" class="removeChip" aria-label="Remover filtro de ${filterNames[key].toLowerCase()} — ${label}"
            onclick="delete view.filter['${key}'];refresh(true)"><span>${label}</span>${i("cross")}</button>`;
    });
    return `<div class="flex tight chipsRow">${chips.join("")}</div>`;
}
function filtersBtn() {
    const n = Object.keys(view.filter || {}).length;
    return ib("filter", "Filtros", `filtersUI()`, "secondary" + (n ? " selected" : ""));
}
function matchFilter(c, e = null) {
    const f = view.filter || {};
    if (
        (f.origin && !c.origins.some((k) => String(k) === f.origin)) ||
        (f.court && f.court !== c.court) ||
        (f.lawyer && f.lawyer !== payload.team[c.lawyer].name) ||
        (f.client && f.client !== c.client) ||
        (f.status && f.status !== status(c))
    )
        return false;
    if (e) {
        if (f.channel && f.channel !== (e.source === "DJEN" ? "DJEN" : "Tribunais")) return false;
        if (
            f.range &&
            e.date < shift(TODAY, -{ Hoje: 0, "Últimos 7 dias": 6, "Últimos 30 dias": 29 }[f.range])
        )
            return false;
    }
    return true;
}
function clearInbox() {
    Object.assign(view, { by: "all", filter: {}, query: "", id: null, reading: false });
    refresh(true);
}
function readQueue() {
    const by = view.by || "all",
        q = norm(view.query || "");
    return pageEvents(incoming()).filter((e) => {
        const c = cases[e.ci];
        return (
            (by === "all" || (by === "unread" && !e.read) || (by === "star" && e.star)) &&
            matchFilter(c, e) &&
            (!q ||
                norm(
                    [e.title, e.summary, e.body, c.cnj, c.name, e.source, ...sourcesOf(c)].join(" "),
                ).includes(q))
        );
    });
}
function setQueue(by) {
    view.by = by;
    view.id = null;
    view.reading = false;
    refresh(true);
}
function pickEvent(id) {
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
function sourceTag(e) {
    return chip(
        e.source === "DJEN" ? "DJEN" : esc(e.source),
        e.source === "DJEN" ? "blue" : "teal",
        e.source === "DJEN" ? "book" : "court",
    );
}
function messageLink(e, idx, queue) {
    const c = cases[e.ci];
    return (
        (e.date !== queue[idx - 1]?.date
            ? `<div class="dateGroup">${relative(e.date)} ${["Hoje", "Ontem"].includes(relative(e.date)) ? " · " + short(e.date) : ""}</div>`
            : "") +
        `<div class="msg ${view.id === e.id ? "selected" : ""} ${e.read ? "seen" : ""}"><button class="msgMain" ${view.id === e.id ? 'aria-current="true"' : ""} onclick="pickEvent(${e.id})">
 <span class="between"><b>${esc(e.title)}</b></span>
 <span class="clip">${esc(c.caption)}</span><small>${e.source === "DJEN" ? "DJEN · " + esc(c.court) : esc(c.court) + " · Tribunal"}${tasks.some((t) => t.event === e.id && !t.done) ? " · Agendado" : ""}</small>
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
    const previous = trail(e.ci).find((a) => compareTime(a, e) < 0);
    return `<article class="reader">
 <div class="readerTop between"><div class="flex tight">${ib("back", "Todas as movimentações", "toQueue()", "phoneOnly")}<span>${pos + 1} de ${q.length}</span>${ctl("up", "Anterior (K)", -1)}${ctl("down", "Próxima (J)", 1)}</div>
 <div class="flex tight">${ib("star", e.star ? "Remover destaque" : "Destacar movimentação", `starEvent(${e.id})`, e.star ? "starred" : "")}${btn(e.read ? "Marcar como não lida" : "Marcar como lida", `markRead(${e.id},true)`, "textBtn", e.read ? "email" : "check")}</div></div>
 <div class="readerBody" data-scroll="reader"><div class="readingWidth stack roomy">
 <div class="stack gap12"><div class="flex">${sourceTag(e)}<small>${fullDate(e.date)}</small>${!e.read ? '<span class="fresh">Não lida</span>' : ""}</div>
 <h1>${esc(e.title)}</h1>
 <div class="associated">${courtMark(c)}<div class="grow"><button class="headlineBtn" onclick="showCase(${c.id})">${esc(c.caption)} ${i("outward")}</button><small>${esc(c.cnj)} · ${esc(c.court)}</small></div>${ib("copiar", "Copiar número", `copyText(cases[${c.id}].cnj)`)}</div></div>
 <section class="extract"><div class="eyebrow">${e.source === "DJEN" ? "Texto da publicação" : "Movimentação do tribunal"}</div><div data-body="${e.id}">${textOf(e)}</div>
 ${btn("Ver documento", `readDoc(${e.id})`, "textBtn", "doc")}</section>
 <div class="flex readActions">${taskActions(c.id, e.id)}${btn("Anotar", `noteEditor(${c.id},${e.id})`, "secondary", "note")}${btn("Ver trilha", `showCase(${c.id},'trail',${e.id})`, "textBtn", "timeline")}</div>
 ${eventNotes(e.id)
     .map((n) => noteBlock(n, true))
     .join("")}
 <div class="caseContext stack gap12"><div class="between"><h3>Contexto do Processo</h3>${btn("Quadro", `showBoard(${c.id})`, "textBtn", "map")}</div>
 <div class="metaRow"><span>Unidade</span><b>${esc(c.unit)}</b></div><div class="metaRow"><span>Responsável</span><b>${esc(people[c.lawyer])}</b></div>
 ${e.source === "DJEN" && oabsOf(c).length ? `<div class="metaRow"><span>Inscrição</span><b>${esc(oabsOf(c).map(sourceName).join(" · "))}</b></div>` : ""}
 ${previous ? `<div class="metaRow"><span>Ato anterior</span>${btn(short(previous.date) + " · " + esc(previous.title), `readDoc(${previous.id})`, "textBtn")}</div>` : ""}
 ${!tracked(c) && oabsOf(c).length ? `<div class="inset stack gap8"><p>As publicações chegam pela OAB. Ative o acompanhamento para receber também os atos do tribunal.</p>${watchAction(c)}</div>` : ""}</div>
 </div></div></article>`;
}
function inboxView() {
    const q = readQueue();
    let e = q.find((e) => e.id === view.id) || q[0];
    view.id = e?.id ?? null;
    if (!e) view.reading = false;
    return `<div class="mailbox ${view.reading ? "is-reading" : ""}"><section class="messages">
 <div class="messageHead stack gap12">${head("Movimentações", ib("keyboard", "Atalhos do teclado", "shortcutHelp()", "desktopOnly"))}
 <div class="flex nowrap">${quickFind("msgSearch", "Buscar nos atos", view.query, "view.query=this.value;view.id=null;refresh(true)")}${filtersBtn()}</div>${filterChips()}
 <div class="miniTabs">${[
     ["all", "Todas"],
     ["unread", "Não lidas " + countLabel(unreadCount())],
     ["star", i("star") + " Destaques"],
 ]
     .map(([k, t]) => btn(t, `setQueue('${k}')`, (view.by || "all") === k ? "active" : ""))
     .join("")}</div></div>
 <div id="messageList" data-scroll="messages">${q.map(messageLink).join("") || empty("Nenhuma movimentação nesta seleção.", "clearInbox()", "Ver todas")}${eventControls()}</div></section>
 ${e ? readingPane(e, q) : `<div class="reader">${empty("Selecione uma movimentação para ler o documento.")}</div>`}</div>`;
}
function shortcutHelp() {
    pop(
        "Atalhos de leitura",
        `<div class="metaRow"><kbd>J / K</kbd> Próxima ou anterior</div><div class="metaRow"><kbd>L</kbd> Alternar leitura</div><div class="metaRow"><kbd>D</kbd> Destacar movimentação</div><div class="metaRow"><kbd>/</kbd> Buscar nos atos</div>`,
    );
}

// Carteira e pastas
function statusInfo(c) {
    return `<div class="originRow">${c.origins
        .map((k) => {
            const type = originType(k);
            return chip(esc(sourceName(k)), type === "OAB" ? "blue" : "neutral", originIcon(type));
        })
        .join("")}</div>`;
}
function caseActions(id) {
    const c = cases[id];
    pop(
        "Opções do Processo",
        `<div><h3>${esc(c.caption)}</h3><small>${esc(c.cnj)} · ${esc(c.type)}</small></div>${statusInfo(c)}
 ${caseStar(c)}${saved(c) ? btn("Mover para pasta", "moveDialog([" + id + "])", "secondary", "folder") : ""}
 ${btn("Abrir trilha", `showCase(${id})`, "secondary", "timeline")}${btn("Ver no quadro investigativo", `showBoard(${id})`, "secondary", "map")}
 ${btn("Agendar compromisso", `editTask(null,${id})`, "secondary", "calendarPlus")}${btn("Editar responsável", `ownerDialog(${id})`, "secondary", "pessoa")}${btn("Simular honorários", `calc(${id})`, "secondary", "calc")}${watchAction(c)}${btn("Ficha e Serviços do Processo", `location.assign(processUrl(${id}))`, "secondary", "open")}`,
    );
}
function ownerDialog(id) {
    const c = cases[id];
    pop(
        "Responsável pelo processo",
        `<h3>${esc(c.caption)}</h3><form class="stack" onsubmit="event.preventDefault();assignOwner(${id},Number(this.owner.value))">${label(
            "Advogado",
            select(
                "owner",
                people.map((p, j) => [j, p]),
                c.lawyer,
            ),
        )}<small>Compromissos já criados mantêm seus responsáveis.</small>${actions()}</form>`,
    );
}

const folderBy = (id) => directories.find((f) => f.id === id);
const folderTitle = (id) => folderBy(id)?.name || "Avulsos";
const fIcon = (f) => `<span class="folderSymbol f${f?.color ?? 4}">${i(f ? "folder" : "doc")}</span>`;
function folderForm(id = 0, ids = []) {
    const f = folderBy(id);
    pop(
        f ? "Editar pasta" : "Nova pasta",
        `<form class="stack" onsubmit="event.preventDefault();saveFolder(this,${id},[${ids}])">
 ${label("Nome da Pasta", `<input autofocus required maxlength="120" name="folderName" oninput="this.setCustomValidity('')" placeholder="Ex. Clientes de São Paulo" value="${esc(f?.name || "")}">`)}
 <div><b>Cor</b><div class="flex folderColors">${["Azul", "Roxa", "Verde", "Laranja", "Cinza"].map((name, k) => `<label title="${name}"><input type="radio" aria-label="${name}" value="${k}" name="tone" ${k === (f?.color ?? 0) ? "checked" : ""}>${fIcon({ color: k })}</label>`).join("")}</div></div>
 ${ids.length ? `<p>${count(ids.length, "processo será movido", "processos serão movidos")} para a nova pasta.</p>` : ""}
 <div class="between">${f ? btn("Excluir pasta", `confirmFolder(${id})`, "quiet", "trash") : "<span></span>"}${actions(f ? "Salvar" : "Criar pasta")}</div></form>`,
    );
}
function confirmFolder(id) {
    pop(
        "Excluir pasta?",
        `<p>Os processos de <b>${esc(folderTitle(id))}</b> mantêm seus outros vínculos, monitoramentos, prazos e anotações. Quem ficar sem pasta irá para Avulsos.</p><div class="end">${btn("Cancelar", "closePop()")}${btn("Excluir pasta", `removeFolder(${id})`, "danger")}</div>`,
    );
}
function moveDialog(ids) {
    const dest = [{ id: 0, name: "Avulsos" }, ...directories];
    pop(
        ids.length === 1 ? "Mover processo" : "Mover processos",
        `<p>${ids.length === 1 ? esc(cases[ids[0]].caption) : count(ids.length, "selecionado", "selecionados")}</p>
 ${ids.some((k) => cases[k].folders.length > 1) && !folderFrom() ? "<small>Os processos em várias pastas manterão esses vínculos ao entrar em outra.</small>" : ""}<div class="miniList">${dest.map((f) => btn(fIcon(folderBy(f.id)) + `<span class="grow wraptext">${esc(f.name)}</span>` + (ids.every((j) => inFolder(cases[j], f.id)) ? i("check") : ""), `moveCases([${ids}],${f.id})`, "summaryLink")).join("")}</div>
 ${btn("Nova pasta", `folderForm(0,[${ids}])`, "textBtn", "plus")}`,
    );
}
function selectFolder(folder) {
    Object.assign(view, {
        folder,
        selection: [],
        pageCases: 0,
        filter: {},
        query: "",
        fav: false,
        sourceKind: "",
    });
    refresh(true);
}
function dragCase(ev, id) {
    const selected = view.selection || [];
    ev.dataTransfer.setData("application/x-case-list", (selected.includes(id) ? selected : [id]).join(","));
    ev.dataTransfer.effectAllowed = "move";
}
function dropCases(e, id) {
    e.preventDefault();
    e.currentTarget.classList.remove("dropHere");
    const input = e.dataTransfer.getData("application/x-case-list");
    if (input && /^\d+(,\d+)*$/.test(input))
        moveCases(
            input
                .split(",")
                .map(Number)
                .filter((j) => cases[j] && saved(cases[j])),
            id,
        );
}
function selectCaseRow(id, on) {
    view.selection = on ? unique([...(view.selection || []), id]) : view.selection.filter((j) => j !== id);
    refresh();
}
function pickAll(on) {
    const ids = all(".casePages .portfolioRow:not([hidden]) input").map((el) => Number(el.value));
    view.selection = on
        ? unique([...(view.selection || []), ...ids])
        : (view.selection || []).filter((k) => !ids.includes(k));
    refresh();
}
function folderSidebar(set) {
    const link = (id, title, glyph, amount) =>
        `<button class="folderLink ${view.folder === id ? "current" : ""}" onclick="selectFolder(${id})" title="${esc(title)}" ${id >= 0 ? `ondragover="event.preventDefault();this.classList.add('dropHere')" ondragleave="this.classList.remove('dropHere')" ondrop="dropCases(event,${id})"` : ""}>${glyph}<span class="grow">${esc(title)}</span><small>${amount}</small></button>`;
    return `<aside class="surface folderPane">
 <div class="folderCompact">${select("dir", [[-1, "Todos · " + set.length], [0, "Avulsos · " + set.filter((c) => !c.folders.length).length], ...directories.map((f) => [f.id, f.name + " · " + set.filter((c) => inFolder(c, f.id)).length])], view.folder, "selectFolder(+this.value)", "Pasta")}${view.folder > 0 ? ib("more", "Editar pasta", `folderForm(${view.folder})`) : ""}</div>
 ${link(-1, "Todos", i("layers"), set.length)}${link(0, "Avulsos", fIcon(), set.filter((c) => !c.folders.length).length)}
 <div class="between fhead"><b>Pastas</b>${ib("plus", "Criar pasta", "folderForm()")}</div>
 <div class="folderList">${directories.map((f) => `<div class="folderRow">${link(f.id, f.name, fIcon(f), set.filter((c) => inFolder(c, f.id)).length)}${ib("more", "Editar pasta " + f.name, `folderForm(${f.id})`)}</div>`).join("")}</div>
 ${btn("Nova pasta", "folderForm()", "textBtn newF", "plus")}
 <small class="folderTip">Arraste os processos para uma pasta ou use as caixas de seleção.</small></aside>`;
}
const typesFor = (c) => unique(c.origins.map(originType));
function originButton(c) {
    const labels = typesFor(c).map((type) => {
        const extra = type === "OAB" && oabsOf(c).length > 1 ? " ×" + oabsOf(c).length : "";
        return `<span>${i(originIcon(type))}${esc(type)}${extra}</span>`;
    });
    return `<button class="caseOrigins" title="${esc(sourcesOf(c).join(" · "))}" onclick="originDialog(${c.id})">${labels.join("")}</button>`;
}
function originLabel(c, k) {
    const type = originType(k);
    const icon = type === "OAB" ? oabMark() : i(originIcon(type));
    const prefix = c.linked.includes(k) ? "Vigilância vinculada · " : "";
    return `<span class="originLabel">${icon}<span>${prefix}${esc(sourceName(k))}</span></span>`;
}
function originDialog(ci) {
    const c = cases[ci];
    pop(
        "Origens do Processo",
        `<div><h3>${esc(c.caption)}</h3><small>${esc(c.cnj)}</small></div><div class="stack gap8">${c.origins
            .map((k) => {
                const s = src[k];
                return `<div class="between inset"><div class="wraptext"><b>${originLabel(c, k)}</b><small>${s ? esc(tituloEstudio(s.owner) || s.coverage) : k === "Nome" ? "Correspondência por nome. Confira a identidade da parte." : k === "CNJ" ? "Identificado pelo número do processo" : "Documento da Parte Vinculada"}</small></div>${s ? chip(s.on ? "Ativo" : s.ended ? "Encerrado" : "Pausado", s.on ? "teal" : "amber") : ""}</div>`;
            })
            .join("")}</div>
 <div class="between"><b>Acompanhamento individual</b>${statusChip(c)}</div>${btn("OAB e Alertas", "visit('sources')", "secondary", "bell")}`,
    );
}
function portfolioItem(c) {
    const e = latest(c),
        newItems = c.unread;
    return `<article class="portfolioRow" draggable="true" ondragstart="dragCase(event,${c.id})">
 <div class="who"><input type="checkbox" ${view.selection.includes(c.id) ? "checked" : ""} value="${c.id}" aria-label="Selecionar ${esc(c.caption)}" onchange="selectCaseRow(${c.id},this.checked)">
 ${courtMark(c)}<div class="grow"><button class="headlineBtn" title="${esc(c.caption)}" onclick="showCase(${c.id})">${esc(c.caption)}</button><small title="${esc(c.court)} · ${esc(c.cnj)}">${esc(c.court)} · ${esc(c.cnj)}</small></div></div>
 <div class="dirColumn">${folderMarker(c)}</div>
 <div class="caseTrace">${originButton(c)}<small class="watchText ${tracked(c) ? "live" : ""}">${status(c)}</small></div>
 ${e ? `<button class="latestEvent" title="${esc(e.title)}" onclick="${inFeed(e) ? `openInbox(${e.id})` : `readDoc(${e.id})`}"><b>${esc(e.title)}</b><small>${relative(e.date)}${newItems ? " · " + newItems + " nova" + (newItems > 1 ? "s" : "") : ""}</small></button>` : '<small class="latestEvent">Sem movimentações</small>'}
 <div class="caseTools">${btn("Abrir trilha", `showCase(${c.id})`, "trailBtn")}${ib("map", "Ver no quadro", `showBoard(${c.id})`)}${ib("more", "Opções do Processo", `caseActions(${c.id})`)}</div></article>`;
}
// A carteira é pesquisável por inteiro. Só a página atual cria elementos no DOM.
let portfolioRows = [];
function portfolioView() {
    view.folder ??= -1;
    if (view.folder > 0 && !folderBy(view.folder)) view.folder = -1;
    view.selection ??= [];
    const set = cases.filter(saved);
    const rows = set.filter(
        (c) =>
            inFolder(c, view.folder) &&
            (!view.sourceKind || typesFor(c).includes(view.sourceKind)) &&
            (!view.fav || c.star) &&
            matchFilter(c) &&
            norm(
                [
                    c.cnj,
                    c.name,
                    c.type,
                    c.unit,
                    c.court,
                    people[c.lawyer],
                    folderNames(c),
                    ...sourcesOf(c),
                ].join(" "),
            ).includes(norm(view.query || "")),
    );
    rows.sort((a, b) =>
        view.sort === "client"
            ? a.client.localeCompare(b.client, "pt-BR")
            : compareTime(latest(b), latest(a)),
    );
    portfolioRows = rows;
    const chosen = view.selection;
    const originOptions = unique(set.flatMap(typesFor));
    const typeFilter = select(
        "sourceKind",
        [["", "Todas as origens"], ...originOptions.map((k) => [k, k])],
        view.sourceKind || "",
        "view.sourceKind=this.value;view.pageCases=0;refresh()",
        "Origem do Processo",
    );
    return `<div class="portfolio">
 ${titleBar("Minha carteira", count(set.length, "processo", "processos") + " · " + set.filter(tracked).length + " monitorados", view.folder > 0 ? btn("Adicionar à pasta", `fillFolder(${view.folder})`, "primary", "plus") : btn("Adicionar por CNJ", "openSearch('','CNJ')", "secondary", "plus"))}
 <div class="libraryBody">${folderSidebar(set)}
 <div class="libraryMain"><div class="portfolioTools flex">
 ${quickFind("portfolio", "Filtrar por nome, CNJ ou pasta", view.query, "view.query=this.value;view.pageCases=0;refresh()")}${typeFilter}
 ${ib("star", "Favoritos", "view.fav=!view.fav;view.pageCases=0;refresh()", view.fav ? "secondary starred selected" : "secondary")}
 ${btn("Filtros", "filtersUI()", "secondary", "filter")}</div>
 ${filterChips()}
 <section class="surface collection">
 <div class="portfolioRow colnames"><span><input aria-label="Selecionar página" type="checkbox" onchange="pickAll(this.checked)">Processo</span><span>Pasta</span><span>Origem · Situação</span><span>Último ato</span><span></span></div>
 <div class="casePages">${rows.slice(0, 1).map(portfolioItem).join("") || (view.folder > 0 && !set.some((c) => inFolder(c, view.folder)) ? empty("Pasta vazia.", `fillFolder(${view.folder})`, "Escolher processos", "folder") : empty("Nenhum processo nesta seleção.", "selectFolder(-1)", "Ver todos"))}</div>
 <div class="between portfolioFooter">${
     chosen.length
         ? `<div class="flex tight">${btn("Mover (" + chosen.length + ")", `moveDialog([${chosen}])`, "primary", "folder")}${ib("cross", "Limpar seleção", "view.selection=[];refresh()")}</div>`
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
 }<div class="pageControls" id="casePager"></div></div></section>
 </div></div></div>`;
}

function fillFolder(id) {
    const items = cases.filter((c) => saved(c) && !inFolder(c, id));
    pop(
        "Adicionar à pasta",
        `<p>Selecione os processos para mover para <b>${esc(folderTitle(id))}</b>.</p>
 <form class="stack" onsubmit="event.preventDefault();moveCases([...this.querySelectorAll('input:checked')].map(el=>+el.value),${id})">
 ${items.map((c) => `<label class="checkline"><input type="checkbox" name="case" value="${c.id}" onchange="this.form.querySelector('.primary').disabled=!this.form.querySelector('input:checked')"><span>${esc(c.caption)}<small>${esc(folderNames(c))}</small></span></label>`).join("") || empty("Todos os processos já estão nesta pasta.")}
 <div class="end">${btn("Cancelar", "closePop()", "quiet")}<button class="primary" disabled>Mover para a pasta</button></div></form>`,
    );
}

// Trilha completa e abas compartilhadas com o quadro
const caseTabs = ["Trilha", "Documentos", "Anotações", "Prazos", "Dados"];
const tabKeys = ["trail", "docs", "notes", "dates", "meta"];
function detailTabs(c, active, canvas = false) {
    return `<div class="${canvas ? "tabs" : "detailTabs"}">${caseTabs
        .map((k, j) => {
            const n = [0, trail(c.id).length, caseNotes(c.id).length, forCase(c.id).length, 0][j];
            return btn(
                canvas ? [k, "Docs", "Notas", "Prazos", "Ficha", ""][j] : k + (n ? countLabel(n) : ""),
                canvas
                    ? `view.drawerTab='${tabKeys[j]}';drawDrawer();`
                    : `view.tab='${tabKeys[j]}';view.event=null;refresh(true)`,
                active === tabKeys[j] ? "selected" : "",
            );
        })
        .join("")}</div>`;
}
function showEvent(ci, id) {
    view.tab = "trail";
    view.event = id;
    view.trailFilter = "";
    view.historyQuery = "";
    refresh();
    focusEvent();
}
function focusEvent() {
    if (view.event == null) return;
    const el = $(`[data-actid="${view.event}"]`);
    if (
        el &&
        el.getBoundingClientRect().top > main.getBoundingClientRect().top + 160 &&
        el.getBoundingClientRect().bottom > main.getBoundingClientRect().bottom
    )
        el.scrollIntoView({ block: "center" });
}
function timelineBlock(e, first, compact) {
    const active = view.event === e.id,
        n = eventNotes(e.id),
        st = tasks.filter((t) => t.event === e.id && !t.done);
    const expanded = compact ? first || view.openEvent === e.id : active || first || view.openEvent === e.id;
    const time = `${short(e.date)} ${e.date.slice(0, 4)}`;
    return `<section class="eventItem ${active ? "jumpToEvent" : ""} ${expanded ? "expandedEvent" : ""}" data-actid="${e.id}">
 <div class="markerIcon">${eventIcon(e)}</div>
 <div class="eventBox stack gap8">
 <div class="flex when">${sourceTag(e)}<small>${time}</small>${!e.read && e.feed ? '<span class="fresh">Não lida</span>' : ""}</div>
 <div class="between"><button class="headlineBtn" onclick="readDoc(${e.id})">${esc(e.title)}</button>${compact ? "" : ib("star", e.star ? "Remover destaque" : "Destacar ato", `starEvent(${e.id})`, e.star ? "starred" : "")}</div>
 <p>${e.summary === e.title ? "" : esc(e.summary)}</p>${expanded && !compact ? `<p>${esc(e.body)}</p>` : ""}
 ${n.map((note) => (compact ? btn("Ver anotação", 'view.drawerTab="notes";drawDrawer()', "textBtn", "note") : noteBlock(note, true))).join("")}
 <div class="flex trailActions">${btn(compact ? "Ler" : "Ler documento", `readDoc(${e.id})`, "textBtn", "doc")}
 ${expanded || st.length ? taskActions(e.ci, e.id, compact) : ib("calendarPlus", "Agendar prazo", `editTask(null,${e.ci},${e.id})`)}
 ${compact ? ib("note", "Anotar ato", `noteEditor(${e.ci},${e.id})`) : btn("Anotar", `noteEditor(${e.ci},${e.id})`, "quiet", "note")}</div>
 </div></section>`;
}
function timeline(c, compact = false) {
    const items = pageEvents(trail(c.id), c.id),
        q = norm(view.historyQuery || "");
    const rows = compact
        ? items
        : items.filter(
              (e) =>
                  (!view.trailFilter ||
                      (view.trailFilter === "DJEN" && e.source === "DJEN") ||
                      (view.trailFilter === "court" && e.source !== "DJEN") ||
                      (view.trailFilter === "star" && e.star) ||
                      (view.trailFilter === "notes" && eventNotes(e.id).length)) &&
                  (!q ||
                      norm(
                          [e.title, e.summary, e.body, e.source, ...eventNotes(e.id).map((n) => n.text)].join(
                              " ",
                          ),
                      ).includes(q)),
          );
    return `${
        compact
            ? ""
            : `<div class="flex trailTools">${quickFind("history", "Buscar na trilha", view.historyQuery, "view.historyQuery=this.value;view.event=null;refresh()")}
 ${select(
     "trailFilter",
     [
         ["", "Todos os atos"],
         ["DJEN", "DJEN"],
         ["court", "Tribunal"],
         ["star", "Destaques"],
         ["notes", "Com anotações"],
     ],
     view.trailFilter || "",
     "view.trailFilter=this.value;view.event=null;refresh()",
     "Tipo de Ato",
 )}
 ${ib("sort", view.older ? "Mais recentes primeiro" : "Mais antigos primeiro", "view.older=!view.older;refresh()", "secondary")}</div>`
    }
 <div class="eventTrail ${compact ? "shortTrail" : ""}">${(!compact && view.older ? rows.reverse() : rows).map((e, j) => timelineBlock(e, j === 0, compact)).join("") || empty("Nenhum ato nesta seleção.", "view.trailFilter='';view.historyQuery='';refresh()", "Limpar filtros")}${eventControls(c.id)}</div>`;
}
function processMeta(c) {
    const field = (k, v) =>
        `<div class="fieldPair"><small>${k}</small><b>${esc(v || "Não informado")}</b></div>`;
    return `<div class="stack">${saved(c) ? folderMarker(c) : ""}${field("Parte Autora", tituloEstudio(c.a))}${field("Parte Ré", tituloEstudio(c.b))}${field("Cliente", clientLabel(c.client))}${field("Classe", c.type)}${field("Unidade", c.unit)}
 ${field("Valor da causa", cash(c.value))}${btn("Simular honorários", `calc(${c.id})`, "secondary", "calc")}
 <hr><div class="between"><div class="flex">${avatar("PF")}<div><small>Responsável</small>${esc(people[c.lawyer])}</div></div>${ib("edit", "Editar responsável", `ownerDialog(${c.id})`)}</div>
 <div class="stack gap8"><small>Origens do Processo</small>${statusInfo(c) || "Pesquisa"}</div>
 ${btn("Ficha e Serviços do Processo", `location.assign(processUrl(${c.id}))`, "secondary", "open")}
 ${watchAction(c)}</div>`;
}
function detailContent(c, key, compact = false) {
    const ns = caseNotes(c.id),
        ci = c.id;
    switch (key) {
        case "docs":
            return `<div class="stack">${head("Documentos do Processo")}<div>${
                pageEvents(trail(ci), ci)
                    .map(
                        (e) =>
                            `<button class="documentLink" onclick="readDoc(${e.id})">${ico("doc")}<span class="grow">${esc(e.title)}<small>${short(e.date)} ${e.date.slice(0, 4)} · ${esc(e.source)}</small></span>${i("arrow")}</button>`,
                    )
                    .join("") || empty("Ainda não há documentos disponíveis.")
            }${eventControls(ci)}</div></div>`;
        case "notes":
            return `<div class="stack">${head("Anotações", btn("Nova anotação", `noteEditor(${ci})`, "primary", "plus"))}${ns.map((n) => noteBlock(n)).join("") || empty("Registre uma observação sobre o processo ou anote um ato da trilha.", "", "", "note")}</div>`;
        case "dates": {
            const done = tasks.filter((t) => t.done && t.ci === ci).sort((a, b) => compareTime(b, a));
            return `<div class="stack">${head("Prazos e agenda", btn("Novo", `editTask(null,${ci})`, "primary", "plus"))}${
                forCase(ci)
                    .map((t) => dayTask(t, { shortTitle: true, showDate: true }))
                    .join("") || empty("Sem compromissos em aberto.", "", "", "calendar")
            }${done.length ? "<h3>Concluídos</h3>" + done.map((t) => dayTask(t, { shortTitle: true, showDate: true })).join("") : ""}</div>`;
        }
        case "meta":
            return processMeta(c);
        default:
            return timeline(c, compact);
    }
}
function caseSide(c, tab) {
    const ci = c.id,
        ns = caseNotes(ci),
        next = forCase(ci)[0];
    const blockNotes = box(
        head(
            "Anotações " + countLabel(ns.length),
            ib("plus", "Nova anotação", `noteEditor(${ci})`, "secondary"),
        ),
        ns.length
            ? noteBlock(ns[0], true) +
                  btn("Todas as anotações " + i("arrow"), "view.tab='notes';refresh(true)", "textBtn")
            : btn("Adicionar anotação", `noteEditor(${ci})`, "textBtn", "note"),
    );
    const blockNext = box(
        head("Próximo compromisso", ib("plus", "Novo compromisso", `editTask(null,${ci})`)),
        next
            ? `<button class="caseNext" onclick="taskCard(${next.id})">${chip(relative(next.date) + (next.time ? " · " + next.time : ""), kindColor[next.kind], kindIcon[next.kind])}<b>${esc(next.title)}</b><small>${esc(people[next.owner])}</small></button>`
            : btn("Agendar compromisso", `editTask(null,${ci})`, "textBtn", "calendar"),
    );
    const summary = box(
        head("Ficha do Processo", btn("Ver dados", "view.tab='meta';refresh(true)", "textBtn")),
        `<div class="stack gap12"><div class="metaRow"><span>Cliente</span><b>${esc(clientLabel(c.client))}</b></div><div class="metaRow"><span>Valor</span><b>${cash(c.value)}</b></div><div class="metaRow"><span>Responsável</span><b>${esc(people[c.lawyer])}</b></div>${statusInfo(c)}</div>`,
    );
    return `<div class="stack sideCase">${tab === "notes" ? "" : blockNotes}${tab === "dates" ? "" : blockNext}${tab === "meta" ? "" : summary}</div>`;
}
function detailView() {
    const c = cases[view.id],
        tab = view.tab || "trail";
    return `<div class="stack detailWrap"><div class="flex tight detailActions">${ib("open", "Ficha e Serviços do Processo", `location.assign(processUrl(${c.id}))`, "secondary")}${caseStar(c)}${ib("more", "Opções do Processo", `caseActions(${c.id})`, "secondary")}</div>
 <section class="caseTop between">
 <div class="stack gap8"><div class="flex"><h1>${esc(c.caption)}</h1>${statusChip(c)}</div>
 <div class="flex tight">${courtMark(c)}<b>${esc(c.court)}</b><span class="cnj">${esc(c.cnj)}</span>${ib("copiar", "Copiar número", `copyText(cases[${c.id}].cnj)`)}</div>
 <p>${esc(c.type)} · ${esc(c.unit)}</p></div>
 <div class="flex">${btn("Ver no quadro", `showBoard(${c.id})`, "secondary", "map")}${!tracked(c) ? watchAction(c, "primary") : btn("Nova anotação", `noteEditor(${c.id})`, "primary", "note")}</div></section>
 ${c.gap ? '<div class="inset">Este processo pode ter movimentações ausentes. Confira o histórico no tribunal.</div>' : ""}${detailTabs(c, tab)}<div class="detailGrid"><div class="surface pad casePane">${detailContent(c, tab)}</div>${caseSide(c, tab)}</div></div>`;
}

// Agenda mensal e semanal
function changeDay(date, focus = false) {
    view.day = date;
    view.pageAgenda = 0;
    view.pageList = 0;
    refresh();
    if (focus && smallScreen.matches)
        $("#dayDetail")?.scrollIntoView({ block: "nearest", behavior: "smooth" });
}
function showMode(mode) {
    view.layout = mode;
    refresh(true);
}
function goMonth(dir) {
    changeDay(monthShift(view.day, dir));
}
function monthsDay(d) {
    return cap(mn(d)) + " " + d.slice(0, 4);
}
function visibleTasks() {
    return tasks
        .filter(
            (t) =>
                (view.kind == null || view.kind === "" || +view.kind === t.kind) &&
                (!view.owner || +view.owner === t.owner) &&
                (!view.finished || view.finished === "all" || (view.finished === "open" ? !t.done : t.done)),
        )
        .sort(compareTime);
}
function calendarCell(d, list) {
    const current = d.slice(0, 7) === view.day.slice(0, 7),
        isToday = d === TODAY,
        chosen = d === view.day;
    const items = list.filter((t) => t.date === d);
    return `<div class="cell ${current ? "" : "other"} ${isToday ? "todayCell" : ""} ${chosen ? "chosenDay" : ""}" ondragover="event.preventDefault();this.classList.add('hoverDay')" ondragleave="if(!this.contains(event.relatedTarget))this.classList.remove('hoverDay')" ondrop="dropOn(event,'${d}')" onclick="changeDay('${d}',true)">
 <button class="cellNum" title="${fullDate(d)} · ${count(items.length, "compromisso", "compromissos")}" aria-label="${fullDate(d)}" aria-pressed="${chosen}">${Number(d.slice(-2))}</button>
 ${items
     .slice(0, 2)
     .map(
         (t) =>
             `<button ${t.done || t.auto ? "" : 'draggable="true"'} ondragstart="dragTask(event,${t.id})" onclick="event.stopPropagation();taskCard(${t.id})" title="${t.time ? t.time + " · " : ""}${esc(t.title)} · ${esc(cases[t.ci].caption)}" class="appointment cat${t.kind} ${t.done ? "finished" : ""}"><span>${t.time || "—"}</span> ${esc((cases[t.ci].a || cases[t.ci].caption).split(" ")[0])}</button>`,
     )
     .join("")}
 ${items.length > 1 ? `<span class="plusTasks" data-total="${items.length}" data-plus="+${items.length - 1}">${items.length > 2 ? "+" + (items.length - 2) : ""}</span>` : ""}
 <span class="dots">${items
     .slice(0, 3)
     .map((t) => `<i class="cat${t.kind}"></i>`)
     .join("")}</span></div>`;
}
function calendarGrid(day, list) {
    const first = day.slice(0, 7) + "-01",
        start = shift(first, -((dateOf(first).getDay() + 6) % 7));
    const num = Math.round((dateOf(monthShift(first, 1)) - dateOf(start)) / 86400000);
    return `<div class="stack"><div class="surface calendarBox">
 <div class="calendarHead between"><h2>${monthsDay(day)}</h2><div class="flex tight">${ib("prev", "Mês anterior", "goMonth(-1)")}${btn("Hoje", "changeDay(TODAY)", "secondary")}${ib("arrow", "Próximo mês", "goMonth(1)")}</div></div>
 <div class="calendarGrid" style="--weeks:${Math.ceil(num / 7)}">${["Seg", "Ter", "Qua", "Qui", "Sex", "Sáb", "Dom"].map((s) => `<div class="weekTitle">${s}</div>`).join("")}
 ${Array.from({ length: Math.ceil(num / 7) * 7 }, (_, j) => calendarCell(shift(start, j), list)).join("")}</div></div>
 <div class="between"><div class="flex calendarLegend">${categories.map((s, k) => `<span class="cat${k}">${s}</span>`).join("")}</div><small class="desktopOnly">Arraste um compromisso para remarcar.</small></div></div>`;
}
function calendarView() {
    const day = (view.day ??= TODAY),
        list = visibleTasks(),
        layout = view.layout || "month";
    return `<div class="stack calendarPage layout-${layout}">
 ${titleBar("Prazos e agenda", "Datas do tribunal indicam início de prazo. Confira os vencimentos.", btn("Novo compromisso", "editTask()", "primary", "plus"))}
 <div class="between agendaTools">
 ${menuBar(
     [
         ["month", i("agenda") + " Calendário"],
         ["week", i("rows") + " Semana"],
         ["list", i("list") + " Lista"],
     ],
     layout,
     (v) => `showMode('${v}')`,
 )}
 <div class="flex">
 ${select("kind", [["", "Tipo"], ...categories.map((s, k) => [k, s])], view.kind ?? "", "view.kind=this.value;changeDay(view.day)", "Tipo")}
 ${select("owner", [["", "Equipe"], ...people.map((s, k) => [k, s])], view.owner ?? "", "view.owner=this.value;changeDay(view.day)", "Responsável")}
 ${select(
     "done",
     [
         ["all", "Situação"],
         ["open", "Pendentes"],
         ["done", "Concluídos"],
     ],
     view.finished || "all",
     "view.finished=this.value;changeDay(view.day)",
     "Situação",
 )}</div></div>
 ${layout === "week" ? weekView(day, list) : layout === "list" ? calendarList(day, list) : `<div class="agendaGrid">${calendarGrid(day, list)}${agendaDay(day, list)}</div>`}</div>`;
}
function dragTask(e, id) {
    e.dataTransfer.setData("application/x-od-task", String(id));
    e.dataTransfer.effectAllowed = "move";
}
function dropOn(e, d) {
    e.preventDefault();
    e.currentTarget.classList.remove("hoverDay");
    const str = e.dataTransfer.getData("application/x-od-task");
    if (!str) return;
    const t = taskBy(+str);
    if (!t || t.auto || t.done || t.date === d) return;
    pop(
        "Remarcar compromisso?",
        `<h3>${esc(t.title)}</h3><p>De ${fullDate(t.date)} para <b>${fullDate(d)}</b>, às ${t.time}.</p><small>O horário e o responsável serão mantidos.</small><div class="end">${btn("Cancelar", "closePop()")}${btn("Remarcar", `moveTask(${t.id},'${d}')`, "primary")}</div>`,
    );
}
function weekView(day, list) {
    const start = shift(day, -((dateOf(day).getDay() + 6) % 7)),
        end = shift(start, 6);
    const wk = Array.from({ length: 7 }, (_, idx) => shift(start, idx));
    const rows = list.filter((t) => wk.includes(t.date));
    const title =
        (mn(start) === mn(end) ? start.slice(-2) : short(start)) + " a " + short(end) + " " + end.slice(0, 4);
    const groups = [
        ["Sem hora / até 12h", "00:00", "12:00"],
        ["12h às 16h", "12:00", "16:00"],
        ["Após as 16h", "16:00", "24:00"],
    ];
    return `<section class="surface weekView">
 <div class="calendarHead between"><div><h2>${title}</h2><small>${count(rows.filter((t) => !t.done).length, "compromisso em aberto", "compromissos em aberto")}</small></div>
 <div class="flex tight">${ib("prev", "Semana anterior", `changeDay('${shift(day, -7)}')`)}${btn("Hoje", "changeDay(TODAY)", "secondary")}${ib("arrow", "Próxima semana", `changeDay('${shift(day, 7)}')`)}</div></div>
 <div class="weekDesktop"><div class="weekGridHead"><div class="slotLegend">Horário</div>
 ${wk.map((d) => `<div class="dayColumn ${d === day ? "chosenColumn" : ""}"><button class="weekDayBtn" onclick="changeDay('${d}')">${cap(dayOf(d).slice(0, 3))} <b>${d.slice(-2)}</b></button>${ib("plus", "Adicionar em " + short(d), `editTask(null,null,null,'${d}')`)}</div>`).join("")}</div>
 ${groups
     .map(
         ([name, lo, hi]) =>
             `<div class="slotRow"><div class="slotLegend">${name}</div>${wk
                 .map(
                     (
                         d,
                     ) => `<div class="slot ${d === day ? "chosenColumn" : ""}" ondragover="event.preventDefault();this.classList.add('hoverDay')" ondragleave="if(!this.contains(event.relatedTarget))this.classList.remove('hoverDay')" ondrop="dropOn(event,'${d}')">
 ${rows
     .filter((t) => t.date === d && ((!t.time && lo === "00:00") || (t.time >= lo && t.time < hi)))
     .map(
         (t) =>
             `<button ${t.done || t.auto ? "" : 'draggable="true"'} ondragstart="dragTask(event,${t.id})" onclick="taskCard(${t.id})" class="weekItem cat${t.kind} ${t.done ? "finished" : ""}"><b>${t.time || "—"}</b><span>${esc(t.title)}</span><small>${esc(cases[t.ci].client)}</small></button>`,
     )
     .join("")}</div>`,
                 )
                 .join("")}</div>`,
     )
     .join("")}</div>
 <div class="weekPhone">${weekStrip(day, "changeDay")}${agendaDay(day, list)}</div></section><div class="between"><div class="flex calendarLegend">${categories.map((s, k) => `<span class="cat${k}">${s}</span>`).join("")}</div><small class="weekHint">Ao arrastar para outro dia, o horário é mantido.</small></div>`;
}

// Paginação conforme a altura disponível
function pageControls(items, target, key, capacity, shortMode = false, render = null) {
    const totalItems = items.length;
    const size = Math.max(1, capacity);
    const page = (view[key] = Math.min(view[key] || 0, Math.max(0, Math.ceil(totalItems / size) - 1)));
    const start = page * size;
    if (render) render(items.slice(start, start + size));
    else items.forEach((r, j) => (r.hidden = j < start || j >= start + size));
    if (!target) return;
    target.innerHTML = totalItems > size
        ? paginacaoEstudio(page + 1, Math.ceil(totalItems / size))
        : shortMode ? "" : `<small>${totalItems ? 1 : 0}–${totalItems} de ${totalItems}</small>`;
    target.dataset.pageKey = key;
}
main.addEventListener("paginar", (event) => {
    const key = event.target.parentElement.dataset.pageKey;
    if (key) {
        view[key] = event.detail - 1;
        fitWorkspace();
    } else if (event.target.closest("[data-events]")) {
        const ci = event.target.parentElement.dataset.events;
        loadEvents(ci === "" ? null : Number(ci), event.detail);
    } else if (event.target.closest("#graphPager")) {
        const picked = graphCases()[(event.detail - 1) * 6];
        if (picked) selectNode(picked.id);
    }
});
function fitWorkspace() {
    const desk = innerWidth > 820;
    if (view.key === "portfolio") {
        const space = $(".casePages");
        if (!space) return;
        const row = space.querySelector(".portfolioRow");
        const size =
            desk && row ? Math.floor((space.clientHeight + 0.25) / row.getBoundingClientRect().height) : 6;
        pageControls(portfolioRows, $("#casePager"), "pageCases", size, false, (rows) => {
            if (rows.length) space.innerHTML = rows.map(portfolioItem).join("");
        });
        const checks = all(".casePages .portfolioRow:not([hidden]) input");
        const master = $(".colnames input"),
            n = checks.filter((el) => el.checked).length;
        master.checked = n > 0 && n === checks.length;
        master.indeterminate = n > 0 && n < checks.length;
    }
    if (view.key === "home") {
        const news = all(".newsRow");

        const h = $(".briefing").clientHeight - $(".briefing .insetHead").offsetHeight;
        const max = desk ? Math.max(1, Math.min(5, Math.floor(h / (innerHeight < 690 ? 45 : 51)))) : 4;
        news.forEach((el, j) => (el.hidden = j >= max));
        const daily = all(".dailyList .dayTask");
        const cap = desk ? Math.floor($(".dailyList").clientHeight / (innerHeight < 580 ? 37 : 46)) : 4;
        pageControls(daily, $("#dayPager"), "pageHome", cap, true);
    }
    if (view.key === "schedule") {
        const rows = all(".scheduleList .agendaListRow");
        if (rows.length)
            pageControls(
                rows,
                $("#listPager"),
                "pageList",
                desk ? Math.floor($(".scheduleList").clientHeight / 59) : 7,
            );
        const grid = $(".calendarGrid");
        if (grid) {
            const cell = $(".cell"),
                small = cell.clientHeight < 76;
            grid.classList.toggle("denseCells", desk && small);
            grid.classList.toggle("dotCells", desk && cell.clientHeight < 54);
        }
        const dayRows = all(".scheduleItems .dayTask");
        if (dayRows.length) {
            const pane = $(".scheduleItems");
            pageControls(
                dayRows,
                $("#schedulePager"),
                "pageAgenda",
                desk && grid ? Math.floor((pane.clientHeight - 6) / 56) : 5,
                true,
            );
        }
    }
}
function calendarList(day, list) {
    const rows = list.filter((t) => t.date.slice(0, 7) === day.slice(0, 7));
    return `<div class="surface scheduleListPanel"><div class="calendarHead between"><h2>${monthsDay(day)}</h2><div class="flex tight">${ib("prev", "Mês anterior", "goMonth(-1)")}${btn("Hoje", "changeDay(TODAY)")}${ib("arrow", "Próximo mês", "goMonth(1)")}</div></div>
 <div class="scheduleList">${rows.map((t) => `<div class="agendaListRow"><div><b>${short(t.date)}</b><small>${cap(dayOf(t.date))}</small></div>${dayTask(t)}${chip(categories[t.kind], kindColor[t.kind])}${btn("<span class=caseLinkTitle>" + esc(cases[t.ci].caption) + "</span>", `showCase(${t.ci})`, "textBtn", "timeline")}${t.auto ? ib("info", "Ver data do tribunal", `taskCard(${t.id})`) : ib("edit", "Editar ou remarcar", `editTask(${t.id})`)}</div>`).join("") || empty("Nenhum compromisso neste mês.", "editTask()", "Adicionar compromisso", "calendar")}</div><div class="pageControls" id="listPager"></div></div>`;
}
function agendaDay(d, list) {
    const daily = list.filter((t) => t.date === d);
    const upcoming = list.filter((t) => t.date > d && !t.done);
    return `<div class="surface pad stack sideDay" id="dayDetail">
 <div class="between"><div><small>${cap(dayOf(d))}</small><h2>${fullDate(d)}</h2></div>${ib("plus", "Adicionar a esta data", `editTask(null,null,null,'${d}')`, "secondary")}</div>
 <div class="between agendaCounter"><small>${count(daily.filter((t) => !t.done).length, "pendente", "pendentes")}</small><div class="pageControls" id="schedulePager"></div></div>
 <div class="scheduleItems">${daily.map((t) => dayTask(t, { compact: true })).join("") || empty("Sem compromissos nesta seleção.", `editTask(null,null,null,'${d}')`, "Agendar", "calendar")}</div>
 ${
     upcoming.length
         ? `<div class="upcomingDays stack gap8"><div class="between"><h3>Próximos dias</h3>${btn("Ir ao próximo", `changeDay('${upcoming[0].date}')`, "textBtn")}</div>${upcoming
               .slice(0, 2)
               .map((t) => dayTask(t, { compact: true, showDate: true }))
               .join("")}</div>`
         : ""
 }</div>`;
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
    view.submitted = true;
    view.court = "";
    refresh(true);
}
function queryMatches(c) {
    const q = norm(view.q);
    const fields = {
        Parte: [c.a, c.b, c.name, c.client, ...sides(c).ativo, ...sides(c).passivo],
        OAB: oabsOf(c).map((k) => src[k].name),
        "CPF ou CNPJ": [c.doc, ...c.origins.map((k) => src[k]?.doc)],
        CNJ: [c.cnj],
    };
    return (
        (!view.court || view.court === c.court) &&
        fields[view.type]
            .filter(Boolean)
            .some((x) => (["CNJ", "CPF ou CNPJ"].includes(view.type) ? norm(x) === q : norm(x).includes(q)))
    );
}
function caseResult(c) {
    const e = latest(c);
    return `<article class="searchResult"><div class="stack gap8 grow">
 <div class="flex"><button class="headlineBtn" onclick="showCase(${c.id})">${esc(c.caption)} ${i("outward")}</button>${statusChip(c)}</div>
 <small class="resultCourt">${courtMark(c)}${esc(c.court)} · ${esc(c.cnj)} · ${esc(c.type)}</small><p>${e ? esc(e.title) + " · " + short(e.date) : "Sem movimentações"}</p></div>
 <div class="flex">${tracked(c) ? btn("Ver trilha", `showCase(${c.id})`, "secondary", "timeline") : btn("Monitorar", `toggleWatch(${c.id})`, "primary", "bell")}</div></article>`;
}
function furtherSearch() {
    if (view.type === "OAB") return btn("Cadastrar OAB", "sourceEditor(view.q)", "primary", "plus");
    if (view.type === "CNJ")
        return cases.some((c) => norm(c.cnj) === norm(view.q))
            ? ""
            : btn("Verificar cobertura e preço", "quoteCNJ(view.q)", "primary", "busca");
    return `<form method="post" action="${endpoint}/busca"><input type="hidden" name="_token" value="${esc($("meta[name=csrf-token]").content)}"><input type="hidden" name="termo" value="${esc(view.q)}"><button class="primary">${i("court")}Buscar nos tribunais</button></form>`;
}
function searchView() {
    const mode = searches[view.type];
    const rows = view.submitted ? cases.filter(queryMatches) : [];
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
 <form class="lookupCase" onsubmit="event.preventDefault();runSearch(this.term.value)">${i("busca")}<input type="search" name="term" id="term" oninput="this.setCustomValidity('');view.draft=this.value" required maxlength="90" aria-label="${mode}" placeholder="${mode}" value="${esc(view.draft ?? view.q)}"><button class="primary">Buscar</button></form></div>
 <small>Buscar na carteira é grátis. Confira os valores antes de confirmar uma consulta externa.</small>
 </section>
 ${
     view.submitted
         ? `<section class="stack"><div class="between"><h2>${count(rows.length, "resultado", "resultados")} na carteira</h2><div class="flex">
 ${select("court", [["", "Todos os tribunais"], ...unique(cases.map((c) => c.court)).map((t) => [t, t])], view.court || "", "view.court=this.value;refresh()", "Tribunal")}${furtherSearch()}</div></div>
 <div class="surface">${rows.map(caseResult).join("") || empty("Nenhum processo encontrado na carteira para esta seleção.", "view.submitted=false;view.court='';view.q='';view.draft=null;refresh()", "Nova busca", "busca")}</div></section>`
         : `<div class="searchHelp"><div>${ico("folder")}<div><h3>Já faz parte da carteira?</h3><p>Pesquise nos processos que o escritório salvou.</p>${btn("Filtrar minha carteira " + i("next"), "visit('portfolio')", "textBtn")}</div></div>
 <div>${ico("bell", "purple")}<div><h3>Quer receber novas ocorrências?</h3><p>Cadastre uma OAB ou acompanhe uma parte.</p>${btn("Configurar alertas " + i("next"), "visit('sources')", "textBtn")}</div></div></div>`
 }</div>`;
}
function updatedLocation(fragment) {
    history.replaceState(null, "", "#" + fragment);
    location.reload();
}
async function toggleWatch(ci) {
    const c = cases[ci];
    if (!tracked(c)) return quoteCNJ(c.cnj);
    const p = await api(processUrl(ci) + "/desmonitorar/previa");
    if (!p) return;
    if (!p.monitorado) return showError("Este processo já está pausado. Atualize a página.");
    pop(
        "Pausar acompanhamento?",
        `<div><h3>${esc(c.caption)}</h3><small>${esc(c.cnj)}</small></div>
 <p>O histórico, as anotações e os compromissos permanecem. As novas verificações individuais serão interrompidas.</p>
 <div class="inset"><b>${count(p.prazos_futuros, "início de prazo registrado", "inícios de prazo registrados")}</b>
 <small>${p.vigilancia_parte ? "A vigilância de " + esc(tituloEstudio(p.vigilancia_parte)) + " continuará ativa." : ""} As publicações recebidas por OAB permanecem na caixa de entrada.</small></div>
 <div class="end">${btn("Cancelar", "closePop()", "quiet")}${btn("Pausar", `pauseWatch(${ci})`, "danger")}</div>`,
    );
}
async function pauseWatch(ci) {
    if (await api(processUrl(ci) + "/monitorar", null, "DELETE")) updatedLocation("trilha/" + cases[ci].key);
}
async function quoteCNJ(number) {
    const numero = norm(number);
    const quote = await api("/app/processos/verificar-cobertura", { numero });
    if (!quote) return;
    const info = `<div><h3>${esc(quote.numero_formatado || number)}</h3><small>${esc(quote.tribunal)}</small></div>`;
    if (!quote.coberto || !quote.monitoramento) {
        return pop(
            "Cobertura do tribunal",
            info +
                `<p>${esc(quote.motivo || "O acompanhamento ainda não está disponível para este processo.")}</p>${btn("Fechar", "closePop()")}`,
        );
    }
    if (quote.ja_monitorado)
        return pop(
            "Processo monitorado",
            info + btn("Ver trilha", `updatedLocation('trilha/${Number(quote.processo_id)}')`, "primary"),
        );
    const m = quote.monitoramento;
    pop(
        "Monitorar processo?",
        `${info}<div class="inset stack gap8">
 <div class="between">Consulta inicial<b>${cash(quote.preco_inicial)}</b></div>
 <div class="between">Monitoramento<b>${cash(m.preco)} por ${esc(m.unidade)}</b></div></div>
 <p>O processo entrará na carteira. As verificações serão recorrentes até você pausar o acompanhamento.</p>
 <small>${m.frequencia_minima_dias > 1 ? `Intervalo mínimo de ${Number(m.frequencia_minima_dias)} dias entre verificações.` : "A frequência pode variar conforme a atividade do processo."} Confira a cobertura e os valores antes de confirmar.</small>
 <div class="end">${btn("Cancelar", "closePop()", "quiet")}<button id="confirmWatch" class="primary">Confirmar monitoramento</button></div>`,
    );
    $("#confirmWatch").onclick = async function () {
        this.disabled = true;
        const result = await api("/app/processos/monitorar", {
            numero,
            preco_confirmado: quote.preco_verificacao,
            preco_monitoramento_confirmado: m.preco,
        });
        if (result?.ok) updatedLocation("trilha/" + result.processo_id);
        else this.disabled = false;
    };
}
function viewSource(k) {
    visit("portfolio", 0, { filter: { origin: String(k) } });
}
function sourceEditor(value = "") {
    pop(
        "Cadastrar OAB",
        `<form class="stack" onsubmit="event.preventDefault();registerOab(this)">
 ${label("Inscrição com UF", `<input name="bar" autofocus placeholder="Ex. GO 47081A" title="Informe UF e número da OAB" maxlength="17" required value="${esc(value)}">`)}
 <p>As publicações do DJEN encontradas para esta inscrição aparecerão em Movimentações.</p>
 <small>O cadastro usa o limite do plano. A busca da carteira nos tribunais depende da cobertura da conta.</small>
 ${actions("Cadastrar OAB")}</form>`,
        "oabEditor",
    );
}
async function registerOab(form) {
    const submit = form.querySelector(".primary");
    submit.disabled = true;
    submit.textContent = "Cadastrando…";
    const result = await api("/app/oab", { oab: form.bar.value.trim() });
    if (result?.ok) updatedLocation("alertas");
    else {
        submit.disabled = false;
        submit.textContent = "Cadastrar OAB";
    }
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
        ? `<button type="button" class="textBtn" onclick="viewSource(${k})" aria-label="Ver ${quantity} na carteira de ${esc(bar ? registration : name + " · " + detail + " · " + coverage)}">${quantity}${i("arrow")}</button>`
        : "<small>Sem processos</small>";
    return `<tr>
        <th scope="row"><div class="sourceIdentity">
            ${avatar(identidadeEstudio.tipo(s.type, s.doc)) || ico(originIcon(s.type))}
            <div><b>${esc(name)}</b><small>${esc(detail)}</small></div>
        </div></th>
        <td><span class="chip ${status.tone}" style="background-color: ${status.background}">${i(status.icon)}${status.label}</span></td>
        <td><span class="sourceCoverage">${i(bar ? "pin" : "processo")}<span>${esc(coverage)}</span></span></td>
        <td>${link}</td>
    </tr>`;
}

function sourceTable(bars, indices) {
    if (!indices.length) {
        const title = bars ? "Nenhuma OAB cadastrada" : "Nenhuma parte acompanhada";
        const text = bars
            ? "Cadastre sua inscrição para acompanhar as publicações do DJEN em Movimentações."
            : "Adicione uma pessoa ou empresa para buscar novos processos por amostragem.";
        return `<div class="empt">${i(bars ? "certificate" : "users")}<h2>${title}</h2><p>${text}</p></div>`;
    }
    // Uma passagem pela carteira preserva cada vínculo, inclusive a origem de índice zero.
    const totals = src.map(() => 0);
    for (const c of cases) {
        if (!saved(c)) continue;
        for (const k of c.origins) if (Number.isInteger(k)) totals[k]++;
    }
    return `<table class="sourceTable" aria-label="${bars ? "Inscrições da OAB" : "Vigilâncias de Pessoas e Empresas"}">
        <thead><tr>
            <th scope="col">${bars ? "Titular e Inscrição" : "Pessoa ou Empresa"}</th>
            <th scope="col">Situação</th>
            <th scope="col">${bars ? "Estados Selecionados" : "Tribunal e Grau"}</th>
            <th scope="col">Na carteira</th>
        </tr></thead>
        <tbody>${indices.map((k) => sourceRow(src[k], k, totals[k])).join("")}</tbody>
    </table>`;
}

function sourcesView() {
    const bars = view.type !== "people";
    const groups = { oab: [], people: [] };
    src.forEach((s, k) => groups[s.type === "OAB" ? "oab" : "people"].push(k));
    const indices = bars ? groups.oab : groups.people;
    const summary = Object.entries(sourceStatuses).map(([key, status]) => {
        const n = indices.filter((k) => sourceStatus(src[k]) === key).length;
        const label = status.label.toLowerCase();
        return n ? count(n, label, label + "s") : "";
    }).filter(Boolean).join(" · ");
    const toggle = (key, label) =>
        `<button type="button" data-focus="sources-${key}" aria-pressed="${key === (bars ? "oab" : "people")}"
             aria-controls="sourceList" onclick="view.type='${key}';refresh(true)">${label}${countLabel(groups[key].length)}</button>`;
    const actionStyle = indices.length ? "secondary" : "primary";
    const manage = bars
        ? btn("Cadastrar OAB", "sourceEditor()", actionStyle, "plus")
        : `<a class="${actionStyle}" href="/app/vigilancia">${indices.length ? i("users") + "Gerenciar partes" : i("plus") + "Adicionar parte"}</a>`;
    return `<div class="sourcePage">
        <h1 class="barTitle">${bars ? oabMark() : ico("users")}Acompanhamentos</h1>
        <div class="sourceActions">
            ${manage}
            <a class="${indices.length ? "primary" : "secondary"}" href="/app/processos/avisos">${i("bell")}Configurar avisos</a>
        </div>
        <div class="switch sourceTabs" role="group" aria-label="Tipo de Acompanhamento">
            ${toggle("oab", oabMark() + '<span><span class="sourceLong">Inscrições </span>OAB</span>')}
            ${toggle("people", "Pessoas e Empresas")}
        </div>
        ${indices.length ? `<div class="sourceTools">
            <span role="status">${summary}</span>
            ${bars ? `<a href="/app/oab">Gerenciar OABs${i("outward")}</a>` : ""}
        </div>` : ""}
        <div class="surface" id="sourceList">${sourceTable(bars, indices)}</div>
        <div class="sourceFooter">
            <details>
                <summary><span>${i("info")}${bars ? "DJEN e busca nos tribunais" : "Como funciona a busca por amostragem?"}</span>${i("arrow")}</summary>
                <div class="surface">
                    <p>${bars
                        ? "As publicações do DJEN aparecem em Movimentações. A busca nos tribunais depende do plano e da cobertura de cada estado. Se duas inscrições apontarem para o mesmo processo, ele aparece uma vez na carteira. Os avisos por e-mail e WhatsApp dependem das suas preferências."
                        : "A vigilância busca novos processos por amostragem nos tribunais e graus selecionados. Algumas ações podem não aparecer. Para receber também os atos do tribunal, ative o acompanhamento individual na carteira."}</p>
                    ${btn("Gerenciar processos da carteira", "visit('portfolio')", "textBtn", "folder")}
                </div>
            </details>
            ${btn("Ver movimentações " + i("next"), "openInbox()", "textBtn")}
        </div>
    </div>`;
}

// Quadro investigativo
function boardView() {
    if (!cases.length)
        return empty(
            "Adicione um processo à carteira para montar o quadro.",
            "openSearch()",
            "Buscar processos",
            "map",
        );
    view.hub ??= cases[0].hub;
    if (view.picked === undefined) view.picked = smallScreen.matches ? null : (graphCases()[0]?.id ?? null);
    return `<div class="board"><div class="space"><div id="viewport"><div id="world"></div></div>
 <div class="tools top">${view.prev != null ? ib("back", "Voltar", "back()") : ""}<button type="button" class="boardName" title="Quadros da carteira" aria-haspopup="dialog" onclick="boardPicker()">${i("map")}<span>${esc(boardIndex().get(view.hub).label)}</span>${i("down")}</button>${btn("Lista", "boardPicker(true)", "", "list")}</div>
 <div id="graphPager" class="tools graphPager" hidden></div><div class="tools bottom">${ib("minus", "Diminuir zoom", "zoomBoard(-.1)")}<span id="scale"></span>${ib("plus", "Aumentar zoom", "zoomBoard(.1)")}${ib("expandir", "Enquadrar", "fitGraph()")}${ib("organizar", "Organizar quadro", "arrange(true)")}</div>
 <div class="tools legend">${i("map")} Arraste para organizar</div></div>
 <section id="drawer" hidden></section></div>`;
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
let boards;
function boardIndex() {
    if (boards) return boards;
    boards = new Map();
    for (const c of cases) {
        const { ativo, passivo } = sides(c);
        const attributes = [c.cnj, c.court, c.type, c.unit, c.subject, c.shortType, c.shortUnit]
            .filter(Boolean)
            .map(norm);
        c.boardSearch = attributes.join(" ");
        c.boardPeople = [c.hub, ...ativo, ...passivo].map(norm).join(" ");
        for (const name of new Set([c.hub, ...ativo, ...passivo])) {
            if (!boards.has(name))
                boards.set(name, {
                    name,
                    search: norm(name),
                    label: name === c.cnj ? boardLabel(c) : tituloEstudio(name),
                    unnamed: name === c.cnj,
                    rows: [],
                });
            const group = boards.get(name);
            // O documento é do cadastro vinculado, nunca de todos os nomes dos polos.
            const linked = name === c.hub && c.client && norm(c.client) === group.search;
            const type = linked ? identidadeEstudio.tipo("", c.doc) : "";
            if (!group.rows.length) group.personType = type;
            else if (group.personType !== type) group.personType = "";
            group.rows.push(c);
        }
    }
    return boards;
}
function graphCases() {
    return boardIndex().get(view.hub).rows;
}

function boardMark(group) {
    if (group.unnamed) return courtMark(group.rows[0]);
    return avatar(group.personType) || `<span class="ico">${i("map")}</span>`;
}

function boardChoice(group, index, selected) {
    const { label, rows, unnamed } = group;
    const courts = unique(rows.map((c) => c.court).filter(Boolean));
    const subtitle = unnamed
        ? rows[0].cnj
        : [
              count(rows.length, "processo", "processos"),
              courts.slice(0, 2).join(", ") + (courts.length > 2 ? " +" + (courts.length - 2) : ""),
          ]
              .filter(Boolean)
              .join(" · ");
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
        </dl><button type="button" class="secondary" data-case="${c.id}">${i("panelView")} Ver no quadro</button>
    </div>`;
}
function boardEntry(c, hub) {
    const e = latest(c),
        title = caseCaption(c, hub),
        type = c.shortType || c.type,
        unit = c.shortUnit || c.unit;
    const { ativo, passivo } = sides(c);
    const court = [c.court, c.degree ? c.degree + "º grau" : ""].filter(Boolean).join(" · ");
    const fields = [
        ["processo", "Classe", type !== title && type !== "Classe não informada" && type],
        ["pin", "Unidade", unit !== "Unidade não informada" && unit],
        ["wallet", "Valor da causa", c.value != null && cash(c.value)],
    ].filter(([, , value]) => value);
    if (!ativo.length && !passivo.length) fields.unshift(["users", "Partes", "Partes não informadas"]);
    const selected = view.picked === c.id && view.hub === hub;
    return `<article class="boardEntry${selected ? " boardFocused" : ""}">
        <div class="boardRef">
            <b>${courtMark(c)}${esc(court)}</b>
            <button class="boardCopy" type="button" data-copy="${c.id}" aria-label="Copiar número ${esc(c.cnj)}" title="Copiar número do processo"><span>${esc(c.cnj)}</span>${i("copiar")}</button>
            <span class="boardState ${tracked(c) ? "teal" : c.state === "paused" ? "amber" : ""}">${status(c)}</span>
        </div>
        <h4><button type="button" class="boardOpen" data-case="${c.id}" title="Ver no quadro e abrir o painel do processo">${esc(title)}</button></h4>
        ${fields.length ? `<p class="boardMeta">${fields
            .map(([icon, label, value]) => `<span title="${label}">${i(icon)}${esc(value)}</span>`)
            .join("")}</p>` : ""}
        <div class="boardFoot">
            <span class="boardEvent${c.unread ? " hasNews" : ""}" title="${esc(e?.title || "")}">${e ? `<time datetime="${esc(e.date)}">${relative(e.date)}</time> <span>${esc(e.title)}</span>` : "Sem movimentações visíveis"}</span>
            <button type="button" class="boardToggle" aria-expanded="false" aria-controls="boardFacts-${c.id}">Detalhes ${i("down")}</button>
            ${btn("Abrir trilha" + i("outward"), `showCase(${c.id})`, "textBtn")}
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

// A busca considera o índice inteiro, mesmo quando só uma página está visível.
function boardRows(el, rows, render, page = 1) {
    const offset = (page - 1) * 30;
    el.scrollTop = 0;
    el.innerHTML = rows.slice(offset, offset + 30).map((entry, j) => render(entry, offset + j)).join("") +
        paginacaoEstudio(page, Math.ceil(rows.length / 30));
    el.querySelector("od-paginacao")?.addEventListener("paginar", (event) =>
        boardRows(el, rows, render, event.detail));
}

function boardPicker(listOnly = false) {
    const current = boardIndex().get(view.hub);
    const groups = listOnly
        ? [current]
        : [
              current,
              ...[...boards.values()]
                  .filter((g) => g !== current)
                  .sort(
                      (a, b) =>
                          a.unnamed - b.unnamed ||
                          b.rows.length - a.rows.length ||
                          a.label.localeCompare(b.label, "pt-BR"),
                  ),
          ];
    const label = listOnly ? "Processos do quadro" : "Quadros da carteira";
    const placeholder = "Parte, CNJ, Tribunal ou Classe";
    pop(
        i(listOnly ? "list" : "map") +
            `<span ${smallScreen.matches ? 'autofocus tabindex="-1"' : ""}>${label}</span>`,
        `<div class="boardPanels">
            ${
                listOnly
                    ? ""
                    : `<section class="boardNames" aria-label="Quadros">
                <div class="boardCount"><b>Quadros</b><span id="boardTotal"></span></div>
                <div id="boardGroups"></div>
            </section>`
            }
            <section id="boardPreview" aria-label="Processos do quadro">
                <div id="boardHeading"></div>
                <div id="boardGroup"></div>
            </section>
        </div>
        <div class="boardEmpty" hidden>${i("busca")}<b role="status">Nenhum processo encontrado</b>
            <span>Tente outro nome, tribunal ou número de processo.</span><button type="button" class="secondary">Limpar busca</button></div>
        <div class="boardHint">${i("info")}<span>Confira os dados das partes para distinguir homônimos.</span>
        <span id="boardMessage" role="status"></span></div>`,
        "boardPicker" +
            (listOnly ? " boardOnly" : "") +
            (groups.length <= 2 && current.rows.length <= 2 ? " boardShort" : ""),
        `<div class="qbox">${i("busca")}<input type="search" id="boardQuery" aria-label="Buscar por parte, CNJ, tribunal ou classe" placeholder="${placeholder}" autocomplete="off" ${smallScreen.matches ? "" : "autofocus"}></div>`,
    );
    const input = $("#boardQuery"),
        names = $("#boardGroups"),
        entries = $("#boardGroup");
    let matches, selected;
    function show(index) {
        selected = matches[index];
        const { group, rows } = selected;
        const amount = count(rows.length, "processo", "processos");
        const summary =
            rows.length === group.rows.length
                ? amount
                : rows.length + " de " + count(group.rows.length, "processo", "processos");
        names
            ?.querySelectorAll("[data-group]")
            .forEach((el) => el.setAttribute("aria-pressed", +el.dataset.group === index));
        $("#boardHeading").innerHTML =
            `${listOnly ? "" : `<button type="button" class="ib boardReturn" aria-label="Voltar aos quadros">${i("back")}</button>`}
            <div class="boardWho"><h3>${esc(group.label)}</h3><small role="status">${summary}</small></div>
            ${listOnly ? "" : `<button type="button" class="primary" id="boardGo">${i("map")} Abrir quadro</button>`}`;
        if (!listOnly) {
            $("#boardGo").onclick = () => open(group, rows.length < group.rows.length ? rows[0].id : null);
            $(".boardReturn").onclick = () => {
                modal.classList.remove("boardDetail");
                names.querySelector('[aria-pressed="true"]')?.focus({ preventScroll: true });
            };
        }
        boardRows(entries, rows, (c) => boardEntry(c, group.name));
    }
    function open(group, id) {
        closePop();
        if (group === current) {
            if (id != null) selectNode(id);
            return;
        }
        const first = id ?? selected.rows[0].id;
        visit("board", first, { hub: group.name, picked: id ?? (smallScreen.matches ? null : first) });
    }
    function filter() {
        const query = norm(input.value);
        matches = [];
        for (const group of groups) {
            const rows =
                !query || group.search.includes(query)
                    ? group.rows
                    : group.rows.filter(
                          (c) => c.boardSearch.includes(query) || (listOnly && c.boardPeople.includes(query)),
                      );
            if (rows.length) matches.push({ group, rows });
        }
        modal.classList.remove("boardDetail");
        $(".boardEmpty").hidden = matches.length > 0;
        $(".boardPanels").hidden = !matches.length;
        if (!matches.length) return;
        if (names) {
            $("#boardTotal").textContent = matches.length;
            boardRows(names, matches, (m, j) => boardChoice(m.group, j, m === selected || (!selected && j === 0)));
        }
        show(0);
    }
    input.oninput = filter;
    $(".boardEmpty button").onclick = () => {
        input.value = "";
        filter();
        input.focus();
    };
    if (names)
        names.onclick = (e) => {
            const choice = e.target.closest("[data-group]");
            if (!choice) return;
            show(+choice.dataset.group);
            modal.classList.add("boardDetail");
            if (smallScreen.matches) $(".boardReturn").focus({ preventScroll: true });
        };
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
        if (el) open(selected.group, +el.dataset.case);
    };
    filter();
}
function graphWindow() {
    const cs = graphCases();
    if (view.picked != null)
        view.graphPage = Math.max(0, Math.floor(cs.findIndex((c) => c.id === view.picked) / 6));
    const page = (view.graphPage ??= 0);
    const pager = $("#graphPager");
    pager.hidden = cs.length <= 6;
    if (!pager.hidden) {
        pager.innerHTML = paginacaoEstudio(page + 1, Math.ceil(cs.length / 6));
    }
    return cs.slice(page * 6, page * 6 + 6);
}

function setupBoard() {
    if (!cases.length) return;
    drawDrawer();
    arrange();
    const v = $("#viewport");
    let start = null;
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
            placeNodes();
        } else {
            view.x = start.point[0] + dx;
            view.y = start.point[1] + dy;
            transformGraph();
        }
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
        openSearch(view.hub, boardIndex().get(view.hub).unnamed ? "CNJ" : "Parte");
        return;
    }
    view.picked = id;
    history.replaceState({ num: historyId }, "", routeHash(view));
    view.drawerTab = "trail";
    drawDrawer();
    arrange();
    loadSelection();
}
document.addEventListener("click", (e) => {
    if (view.key === "board" && view.picked != null && !tasksMoved &&
        !e.target.closest("#drawer, dialog, [data-node]")) closeDrawer();
}, true);
function closeDrawer() {
    view.picked = null;
    drawDrawer();
    arrange();
}
function drawDrawer() {
    const drawer = $("#drawer"),
        c = cases[view.picked];
    drawer.hidden = !c;
    if (!c) {
        drawer.innerHTML = "";
        return;
    }
    const tab = view.drawerTab || "trail";
    drawer.innerHTML = `<div class="head"><div class="line">${courtMark(c)}<div class="grow"><h2>${esc(caseCaption(c, view.hub))}</h2><small>${esc(c.cnj)}</small></div>${ib("cross", "Fechar trilha", "closeDrawer()")}</div>
 <div class="tags">${chip(esc(c.court), "blue")}${chip(esc(c.shortType || c.type), "neutral")}${statusChip(c)}</div>
 ${btn((tab === "trail" ? "Abrir trilha completa" : "Abrir página do processo") + " " + i("outward"), `showCase(${c.id},'${tab}')`, "textBtn fullTrail")}</div>
 ${detailTabs(c, tab, true)}<section id="sheet" data-scroll="drawer">${detailContent(c, tab, true)}</section>`;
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
    const group = boardIndex().get(view.hub);
    const nodes = [
        [
            "root",
            group.label,
            group.unnamed ? "Por Número" : "Por Nome",
            group.unnamed ? group.name : count(group.rows.length, "processo", "processos"),
            boardMark(group),
        ],
        ...cs.map((c) => [
            String(c.id),
            nodeCaption(c, view.hub),
            c.court + " · " + (c.shortType || c.type),
            latest(c)?.title || status(c),
            courtMark(c),
        ]),
    ];
    $("#world").innerHTML =
        '<svg id="edges" aria-hidden="true"></svg>' +
        nodes
            .map(([id, name, t, sub, mark], j) => {
                view.pos[id] ??= coords[j];
                const label = j ? caseCaption(cases[id], view.hub) + " · " + cases[id].cnj : name;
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
    view.zoom = Math.max(0.25, Math.min(1.15, (v.clientWidth - 35) / w, (v.clientHeight - 160) / h));
    view.x = (v.clientWidth - w * view.zoom) / 2 - l * view.zoom;
    view.y = (v.clientHeight - h * view.zoom) / 2 - t * view.zoom;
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

// Links diretos e inicialização
const sectionPaths = {
    home: "inicio",
    portfolio: "processos",
    case: "trilha",
    inbox: "movimentacoes",
    schedule: "prazos",
    board: "quadro",
    sources: "alertas",
    search: "buscar",
};
function routeHash(r) {
    const detail = r.key === "case" || (r.key === "board" && r.picked != null);
    return "#" + sectionPaths[r.key] + (detail ? "/" + cases[r.key === "case" ? r.id : r.picked].key : "");
}
function initialSection() {
    const [section, value] = location.hash.slice(1).split("/");
    const key = Object.keys(sectionPaths).find((k) => sectionPaths[k] === section) || "home";
    const id = indices.get(+value);
    if (key === "case" && id == null) return { key: "portfolio" };
    if (key === "board" && id != null) return { key, id, picked: id, hub: cases[id].hub };
    if (key === "search") return { key, type: "Parte", q: "" };
    return { key, id: id ?? (key === "inbox" ? null : 0) };
}
const portfolioLink = $('#routes a[href="#processos"]');
portfolioLink.classList.add("selected");
portfolioLink.setAttribute("aria-current", "location");
portfolioLink.onclick = (e) => {
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    visit("portfolio");
};

window.addEventListener("keydown", (e) => {
    if (
        modal.open ||
        e.ctrlKey ||
        e.metaKey ||
        e.altKey ||
        e.target.closest("input,select,textarea,[contenteditable]")
    )
        return;
    if (e.key === "Escape" && view.key === "board" && view.picked != null) closeDrawer();
    if (view.key === "inbox") {
        switch (e.key.toLowerCase()) {
            case "j":
                stepEvent(1);
                break;
            case "k":
                stepEvent(-1);
                break;
            case "d":
                if (view.id != null) starEvent(view.id);
                break;
            case "l":
                if (view.id != null) markRead(view.id, true);
                break;
            case "/":
                e.preventDefault();
                $('input[data-focus="msgSearch"]')?.focus();
                break;
            case "escape":
                if (view.reading && smallScreen.matches) toQueue();
                break;
        }
    }
});
let resized;
function resizeWorkspace() {
    clearTimeout(resized);
    resized = setTimeout(() => {
        markOverflow();
        fitWorkspace();
        if (view.key === "board" && $("#viewport")) arrange();
        if (view.key === "inbox" && !smallScreen.matches) revealMessage();
    }, 120);
}
window.addEventListener("resize", resizeWorkspace);
window.addEventListener("estudio:rail", resizeWorkspace);

view = initialSection();
history.replaceState({ num: 0 }, "", routeHash(view));
history.scrollRestoration = "manual";
document.fonts.ready.then(fitWorkspace);
breadcrumbs.set(0, view);
paint();
