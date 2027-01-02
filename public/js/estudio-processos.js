"use strict";

const esProcessos = globalThis.esqueletoEstudio;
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
const icon = (key) => window.iconeEstudio(key);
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
const short = (s) => `${s.slice(-2)}/${s.slice(5, 7)}`;
const fullDate = (s) => `${Number(s.slice(-2))} de ${mn(s)} de ${s.slice(0, 4)}`;
const relative = (s) =>
    s === TODAY
        ? "Hoje"
        : s === shift(TODAY, -1)
          ? "Ontem"
          : s === shift(TODAY, 1)
            ? "Amanhã"
            : short(s) + (s.slice(0, 4) !== TODAY.slice(0, 4) ? "/" + s.slice(0, 4) : "");
const cash = (n) =>
    n == null ? "Não informado" : moedaEstudio.formatarReais(n);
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
    !s.name || s.name === "-" || s.name === "Nome não informado" ? "Nome não informado" : tituloEstudio(s.name);
const partyDetail = (s) => {
    if (s.type === "Nome") return "Busca por Nome";
    return s.docSuffix ? `${s.type} final ${s.docSuffix}` : s.type;
};
const coberturaOrigem = (s) => s.coverage?.replaceAll(" · ", ", ");
const sourceName = (k) => {
    const s = src[k];
    if (!s) return k;
    return s.type === "OAB" ? "OAB " + s.name : [s.type, partyName(s), coberturaOrigem(s)].join(", ");
};
const sourcesOf = (c) => c.origins.map(sourceName);
const originType = (k) => (typeof k === "string" ? k : src[k].type);
const originIcon = (type) =>
    ({ OAB: "certificate", CPF: "pessoa", CNPJ: "empresa", Nome: "busca", CNJ: "hash" })[type] || "link";
const oabsOf = (c) => c.origins.filter((k) => src[k]?.type === "OAB");

// Cada processo e cada origem conserva sua chave persistida ao trocar de página.
const payload = JSON.parse($("#dados-estudio").textContent);
$("#dados-estudio").remove();
const TODAY = payload.today;
// Filtros e grupos comparam o cadastro original, mesmo quando duas grafias têm a mesma apresentação.
const clientLabel = (value) => value === "Sem cliente vinculado" ? value : tituloEstudio(value);
const cases = Object.create(null);
const src = Object.create(null);
const directories = [];
const people = payload.team.map((p) => tituloEstudio(p.name));
const ownerOf = (id) => Math.max(0, payload.team.findIndex((p) => p.id === id));
const records = [], byCase = new Map(), byRef = new Map(), lastByCase = new Map();
const notes = [], tasks = [], autoIds = new Map();
const compareTime = (a, b) =>
    ((a?.date || "") + (a?.time || "")).localeCompare((b?.date || "") + (b?.time || ""));
const trail = (ci) => byCase.get(ci) || [];
const latest = (c) => lastByCase.get(c.id) || trail(c.id)[0];
const inFeed = (e) => !!e?.feed;
const unreadCount = () => payload.feed.unread;
const categories = ["Prazo", "Audiência", "Reunião", "Tarefa"];
const idFor = (key, ref) => byRef.get(key + "/" + ref) ?? null;
const refOf = (event) => records[event]?.ref ?? null;
const endpoint = "/app/processos/studio";
const pathOf = (ci, kind) => "/" + ci + "/" + kind;
const processUrl = (ci) => "/app/processos/" + ci;
let sectionData = {}, overview = payload.agenda, currentAgenda, portfolioMeta = null, filterData = null;
// Verdadeiro entre a escolha de uma pasta ou pessoa e a carteira desenhada com ela.
let trocaDeGrupo = false;
const details = new Map();
function acceptRows(rows, full = false) {
    const changed = new Set();
    for (const row of rows) {
        const ci = row.process;
        if (!cases[ci]) continue;
        const prev = idFor(ci, row.ref);
        if (prev != null) {
            const e = records[prev];
            if (e.full && !full) Object.assign(e, { read: row.read, star: row.star });
            else Object.assign(e, row, { full });
            continue;
        }
        const id = records.length;
        const record = { summary: "", body: "", ...row, id, ci, full, time: "" };
        records.push(record);
        byRef.set(ci + "/" + row.ref, id);
        if (!byCase.has(ci)) byCase.set(ci, []);
        byCase.get(ci).push(record);
        changed.add(ci);
    }
    for (const ci of changed) trail(ci).sort((a, b) => compareTime(b, a));
}
// Os UIDs dos prazos e das audiências não se confundem com IDs de compromissos editáveis.
function taskId(uid) {
    if (typeof uid === "number") return uid;
    if (!autoIds.has(uid)) autoIds.set(uid, -1 - autoIds.size);
    return autoIds.get(uid);
}
function mergeLinked(items, target) {
    const ids = new Map(target.map((t) => [t.id, t]));
    for (const t of items || []) {
        if (!cases[t.process]) continue;
        const id = t.auto ? taskId(t.id) : t.id;
        const next = {
            ...t, id, uid: t.id, ci: t.process, event: idFor(t.process, t.ref),
            owner: t.owner ? ownerOf(t.owner) : cases[t.process].lawyer,
        };
        if (ids.has(id)) Object.assign(ids.get(id), next);
        else target.push(next);
    }
}
function accept(data) {
    if (!data) return;
    if (data.folders) directories.splice(0, directories.length, ...data.folders);
    Object.assign(payload.courtLogos ??= {}, data.courtLogos);
    if (data.portfolio) {
        portfolioMeta = { ...data.portfolio, types: data.types, people: data.people || [] };
        payload.total = portfolioMeta.total;
    }
    for (const s of data.sources || []) src[s.key] = s;
    for (const c of data.cases || []) {
        const row = (cases[c.key] ??= { id: c.key, origins: [], folders: [], linked: [] });
        Object.assign(row, c, { lawyer: ownerOf(c.owner), caption: tituloEstudio(c.name) });
    }
    if (data.items) acceptRows(data.items);
    if (data.feed) {
        Object.assign(payload, { feed: data.feed, highlight: data.highlight, total: data.total });
        acceptRows(data.feed.items);
        overview = data.agenda;
        mergeLinked(overview.tasks, tasks);
    }
    if (data.latest) {
        acceptRows(data.latest);
        for (const row of data.latest) lastByCase.set(row.process, records[idFor(row.process, row.ref)]);
    }
    mergeLinked(data.notes, notes);
    mergeLinked(data.tasks, tasks);
    for (const t of [...tasks, ...notes]) if (t.ref && t.event == null) t.event = idFor(t.ci, t.ref);
}
accept(payload);
const taskRows = (ids) => {
    const index = new Map(tasks.map((t) => [t.id, t]));
    return (ids || []).map((id) => index.get(taskId(id))).filter(Boolean);
};
const processTasks = (ci) => taskRows(details.get(ci)?.tasks?.map((t) => t.id));
const forCase = (ci) => processTasks(ci).filter((t) => !t.done).sort(compareTime);
function invalid(input, message) {
    input.setCustomValidity(message);
    input.reportValidity();
}
function showError(message) {
    const corpo = painelProcessos.querySelector(".modoEstudio");
    if (corpo) {
        let error = corpo.querySelector("[role=alert]");
        if (!error) {
            error = document.createElement("p");
            error.className = "inset errorBox";
            error.setAttribute("role", "alert");
            corpo.prepend(error);
        }
        error.textContent = message;
        error.scrollIntoView({ block: "nearest" });
    } else {
        toast(message, { estado: "falhou" });
    }
}
const pending = new Set(), reads = new Map(), recentPages = new Map();
let revision = 0, generation = 0, renewOverview = false;
function invalidate() {
    revision++;
    recentPages.clear();
    filterData = portfolioMeta = null;
    renewOverview = true;
}
async function send(path, data, method, signal) {
    const response = await fetch(path.startsWith("/app/") ? path : endpoint + path, {
        method,
        signal,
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
    const json = await response.json().catch(() => null);
    if (!response.ok || !json) {
        throw Object.assign(Error(
            response.status === 419 || response.status === 401
                ? "Sua sessão expirou. Entre novamente para continuar."
                : response.status === 404
                  ? "Este registro não está mais disponível. Atualize a página."
                  : json?.erro || (response.status === 422
                    ? Object.values(json?.errors || {})[0]?.[0] || "Confira os dados informados."
                    : "Não foi possível concluir a operação. Tente novamente."),
        ), { extra: json?.extra });
    }
    return json;
}
const errorText = (error) => error instanceof TypeError
    ? "Falha ao conectar. Confira sua conexão e tente novamente." : error.message;
// Somente leituras de tela podem ser reaproveitadas. Uma escrita sempre passa
// pelo servidor e invalida as páginas anteriores, inclusive respostas em trânsito.
function read(path, params = null, reuse = true) {
    const version = revision;
    // A primeira resposta da carteira inclui também totais e pastas.
    const fields = params && Object.keys(params).filter((k) => k !== "meta").sort();
    const key = version + ":" + path + JSON.stringify(params, fields);
    const prior = recentPages.get(key);
    if (reuse && prior?.until > Date.now()) return Promise.resolve(prior.value);
    if (!reads.has(key)) {
        reads.set(key, send(path, params, params ? "POST" : "GET").then((value) => {
            if (version === revision && reuse) {
                recentPages.set(key, { value, until: Date.now() + 20000 });
                if (recentPages.size > 12) recentPages.delete(recentPages.keys().next().value);
            }
            return value;
        }).finally(() => reads.delete(key)));
    }
    return reads.get(key);
}
async function api(path, data = null, method = data ? "POST" : "GET") {
    const key = method + path;
    const writing = method !== "GET";
    if (writing && pending.has(key)) return null;
    if (writing) pending.add(key);
    const current = view;
    try {
        const result = writing ? await send(path, data, method) : await read(path, null, false);
        if (writing) {
            invalidate();
            if (current !== view) refresh();
        }
        return current === view ? result : null;
    } catch (error) {
        if (current === view) showError(errorText(error));
        return null;
    } finally {
        pending.delete(key);
    }
}
async function flag(ci, fields) {
    return api(pathOf(ci, "marcas"), fields, "PUT");
}
// O inteiro teor chega só na leitura. A falha volta para a gaveta, que mostra o aviso no corpo.
async function readFull(id) {
    const e = records[id];
    if (!e || e.full) return e;
    acceptRows([await read("/atos?" + new URLSearchParams({ processo: e.ci, ato: e.ref }), null, false)], true);
    return e;
}
function textOf(e) {
    const summary = e.title === e.summary ? "" : e.summary;
    return `${summary ? `<p class="pre">${esc(summary)}</p>` : ""}${e.body && e.body !== summary ? `<p class="pre">${esc(e.body)}</p>` : ""}`;
}

const pageState = new Map();
function pageEvents(ci = null) {
    const state = pageState.get(ci);
    if (!state) return [];
    const events = state.ids.map((id) => records[id]).filter(Boolean);
    const active = ci === null ? view.id : view.event;
    if (active != null && !state.ids.includes(active) && records[active] &&
        (ci === null ? view.reading : records[active].ci === ci)) events.unshift(records[active]);
    return events;
}
function eventControls(ci = null) {
    const state = pageState.get(ci);
    if (!state || state.pages <= 1) return "";
    return `<div class="end" data-events="${ci ?? ""}">${paginacaoEstudio(state.page, state.pages)}</div>`;
}
function prepareEvents(data, ci, number) {
    accept(data);
    const ids = data.items.map((row) => idFor(row.process, row.ref));
    pageState.set(ci, { page: number, pages: data.pages, total: data.total, ids });
}
function eventParams(ci, page) {
    const params = { pagina: page, contexto: true };
    if (ci != null) {
        params.processo = ci;
        if (view.key === "case" && (view.tab || "trail") === "trail") {
            if (view.historyQuery) params.q = view.historyQuery;
            if (view.older) params.antigos = true;
            if (view.trailFilter === "star") params.filtro = "favoritos";
            if (view.trailFilter === "notes") params.filtro = "notas";
            if (view.trailFilter === "DJEN") params.channel = "DJEN";
            if (view.trailFilter === "court") params.channel = "Tribunais";
        }
    } else {
        Object.assign(params, view.filter);
        params.filtro = { star: "favoritos", unread: "pendentes" }[view.by] || "todas";
        if (view.query) params.q = view.query;
    }
    return params;
}
function loadEvents(ci = null, page = 1) {
    view.pageEvents = page;
    view.pageEventNotes = 1;
    if (ci == null) view.id = null;
    else view.event = null;
    refresh(true);
}
function detailPath(ci) {
    // A prévia lateral continua mostrando a primeira anotação e o próximo compromisso.
    const tab = view.tab;
    const notas = tab === "notes" ? view.pageNotes || 1 : 1;
    const tarefas = tab === "dates" ? view.pageTasks || 1 : 1;
    return "/" + ci + "/detalhes?" + new URLSearchParams({ notas, tarefas });
}
let eventRequest = 0;
async function contextForEvent(id) {
    const token = ++eventRequest;
    const e = records[id];
    if (!e) return;
    const turn = generation;
    const target = $(".readerBody .eventExtras");
    if (!target) return;
    const path = "/" + e.ci + "/detalhes?" + new URLSearchParams({ ato: e.ref, notas: view.pageEventNotes || 1 });
    const atual = () => turn === generation && token === eventRequest;
    const texto = target.closest(".readerBody").querySelector("[data-body]");
    let complemento;
    try {
        const data = await esProcessos.aguardar(target, read(path), {
            nome: "Anotações e Prazos", atual,
            desenhar() {
                // O inteiro teor chega com as notas e fica acima das ações.
                if (!e.body) {
                    complemento = document.createElement("p");
                    complemento.className = "pre";
                    complemento.innerHTML = esProcessos.barra("45%");
                    texto.append(complemento);
                }
                return eventExtras(e);
            },
            pronto: result => result,
        });
        if (!data || !atual() || !target.isConnected) return;
        if (adjustPage("pageEventNotes", data.notePages)) return contextForEvent(id);
        acceptRows([data.event], true);
        accept(data);
        texto.innerHTML = textOf(e);
        if (data.previous) {
            acceptRows([data.previous]);
            const previous = data.previous, link = $("#previousEvent");
            link.hidden = false;
            link.className = "metaRow";
            link.innerHTML = `<span>Ato anterior</span>${btn(short(previous.date) + ", " + esc(previous.title),
                `readDoc(${idFor(previous.process, previous.ref)})`, "textBtn")}`;
        }
        target.innerHTML = eventExtras(e, data);
    } catch (error) {
        if (target.isConnected && turn === generation && token === eventRequest)
            target.innerHTML = retryBlock(error, "contextForEvent(" + id + ")");
    } finally {
        complemento?.remove();
    }
}
function loadSelection() {
    if (view.key !== "inbox" || view.id == null || (smallScreen.matches && !view.reading)) return;
    contextForEvent(view.id);
}

// Navegação, filtros e componentes comuns
const main = $("#content");
const gavetaProcessos = EstudioGaveta.criar();
const painelProcessos = gavetaProcessos.el;
const smallScreen = matchMedia("(max-width:820px)");
const i = icon;
const btn = (label, cmd, cls = "", ic = "") => {
    const nomes = { primary: "principal", secondary: "", danger: "perigo", bp: "principal", quiet: "" };
    const classes = cls.split(" ");
    const base = classes.includes("textBtn") || classes.includes("bareNavy") ? "odLink" : "odBotao";
    const variantes = classes.filter(nome => nome !== "textBtn").map(nome => nomes[nome] ?? nome).filter(Boolean);
    return `<button type="button" class="${[base, ...variantes].join(" ")}" onclick="${esc(cmd)}">${ic ? i(ic) : ""}${label}</button>`;
};
const ib = (ic, title, cmd, cls = "") =>
    `<button type="button" class="odBotao icone ib${cls && cls !== "secondary" ? " " + cls : ""}" aria-label="${esc(title)}" title="${esc(title)}" onclick="${esc(cmd)}">${i(ic)}</button>`;
const chip = (s, color = "", ic = "") => `<span class="chip ${color}">${ic ? i(ic) : ""}${s}</span>`;
const empty = (titulo, frase = "", { icone = "processos", acao = "", rotulo = "", cria = false } = {}) =>
    vazioEstudio({ icone, titulo, frase, botao: acao && btn(rotulo, acao, cria ? "principal" : "") });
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
const avatar = (type, nome = "") => identidadeEstudio.tipo(type) ? identidadeEstudio.letras(nome, type) : "";
const countLabel = (n) => `<span class="num">${n}</span>`;
const statusChip = (c) =>
    chip(status(c), c.state === "on" ? "teal" : c.state === "paused" ? "amber" : "neutral");
const ico = (k) => `<span class="square">${i(k)}</span>`;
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
// O nome da página já está no topo. Aqui ficam só o resumo e as ações.
const titleBar = (desc, actions = "") =>
    `<div class="between pageTitle"><p>${desc}</p>${actions ? `<div class="flex">${actions}</div>` : ""}</div>`;
const head = (t, action = "") => `<div class="between"><h2>${t}</h2>${action}</div>`;
const box = (heading, html, cls = "") =>
    `<section class="surface pad stack ${cls}">${heading}${html}</section>`;
const menuBar = (items, active, code) =>
    `<div class="odPilulas">${items.map(([v, t]) => `<button type="button" class="odPilula" aria-pressed="${active === v}" onclick="${esc(code(v))}">${t}</button>`).join("")}</div>`;
const abas = (items, active, code, rotulo, cls = "") =>
    `<div class="odAbas${cls && " " + cls}" role="group" aria-label="${rotulo}">${items.map(([v, t]) =>
        `<button type="button" class="odAba" aria-pressed="${active === v}" onclick="${esc(code(v))}">${t}</button>`).join("")}</div>`;
const toast = window.avisoEstudio;
function hideToast() {
    const aviso = $("#toast");
    if (aviso.dataset.estado !== "feito") return;
    if (aviso.matches(":popover-open")) aviso.hidePopover();
    aviso.hidden = true;
}
// O formulário continua no corpo rolável. O botão do pé usa o vínculo nativo
// com o formulário, inclusive para Enter, validação e campos obrigatórios.
function acoesProcessos(corpo) {
    const pe = corpo.querySelector("footer");
    if (!pe) return "";
    const form = pe.closest("form");
    if (form) {
        form.id = "formProcessos";
        const enviar = estudioModos.botao(pe.dataset.enviar, form);
        enviar.classList.add("odBotao", "principal");
        enviar.disabled = pe.hasAttribute("data-desativado");
        pe.inert = form.inert;
        pe.append(enviar);
    }
    return pe;
}
function modoGaveta(cls) {
    painelProcessos.className = "gaveta painelProcessos " + cls;
    const registrar = painelProcessos.classList.contains("registrar");
    const comecar = painelProcessos.classList.contains("comecar");
    if (painelProcessos.classList.contains("inscricao")) return { apoio: "Acompanhamento por OAB", selo: "certidoes" };
    if (painelProcessos.classList.contains("parte")) return { apoio: "Parte Vigiada", selo: "identidade" };
    return {
        apoio: comecar ? "Começar" : registrar ? "Registrar" : "Ver um Item",
        selo: comecar ? "adicionar" : registrar ? "papel" : "processos",
    };
}
function corpoGaveta(html) {
    const corpo = document.createElement("div");
    corpo.className = "modoEstudio";
    corpo.innerHTML = html;
    return corpo;
}
function pop(title, html, cls = "", controls = "") {
    // Outra gaveta aberta no meio da espera vence a resposta que ainda vem.
    if (!abrindoPedida) gavetaPedida = null;
    hideToast();
    const corpo = corpoGaveta(controls + html);
    const { apoio, selo } = modoGaveta(cls);
    gavetaProcessos.abrir({
        titulo: title, apoio, tamanho: "menor", selo,
        corpo, pe: acoesProcessos(corpo),
    });
    corpo.querySelector("[autofocus]")?.focus({ preventScroll: true });
    return corpo;
}
function closePop() {
    gavetaProcessos.dispensar();
}
// Uma gaveta que depende de um pedido abre no clique, com o esqueleto único, e o dado
// chega no lugar. O que já está guardado abre pronto. Um segundo clique no mesmo item é ignorado.
let gavetaPedida = null, manterGaveta = false, abrindoPedida = false;
async function gavetaComDado(chave, { titulo, cls = "", nome = titulo, pedido, mostrar, refazer }) {
    if (gavetaPedida === chave) return;
    gavetaPedida = chave;
    const vista = view;
    let espera = null;
    const atual = () => gavetaPedida === chave && view === vista && (!espera || gavetaProcessos.vigente(espera));
    function abrir(title, html, c = cls) {
        abrindoPedida = true;
        try {
            return pop(title, html, c);
        } finally {
            abrindoPedida = false;
        }
    }
    try {
        let respondeu = false;
        const resposta = Promise.resolve().then(pedido).finally(() => { respondeu = true; });
        // O erro é tratado no await abaixo, mesmo quando a gaveta é trocada antes dele.
        resposta.catch(() => {});
        await new Promise((resolve) => setTimeout(resolve));
        if (!atual()) return;
        if (!respondeu) {
            hideToast();
            espera = gavetaProcessos.esperar({ ...modoGaveta(cls), titulo, nome, tamanho: "menor" });
        }
        const dado = await resposta;
        if (!atual()) return;
        if (dado == null) return espera && closePop();
        return mostrar(dado, abrir);
    } catch (error) {
        if (!atual()) return;
        if (!espera) return showError(errorText(error));
        gavetaProcessos.falhar(espera, errorText(error), refazer);
    } finally {
        if (gavetaPedida === chave) gavetaPedida = null;
    }
}
function confirmarAcao(rotulo, comando, excluir = false) {
    return `<footer>${btn("Cancelar", "closePop()", "quiet")}
        ${btn(rotulo, comando, excluir ? "danger" : "grande bp")}</footer>`;
}
function actions(yes = "Salvar", no = "Cancelar") {
    return `<footer data-enviar="${esc(yes)}">${btn(no, "closePop()", "quiet")}</footer>`;
}
async function copyText(value) {
    try {
        await navigator.clipboard.writeText(value);
        toast("Número copiado");
    } catch {
        window.EstudioAlvos.abrir({ tipo: "processo", valor: value, copiar: true });
        toast("Não Foi Possível Copiar", { estado: "falhou" });
    }
}
const pages = {
    home: "Visão Geral",
    inbox: "Movimentações",
    portfolio: "Processos",
    schedule: "Prazos",
    calculos: "Cálculos",
    search: "Buscar Processos",
    sources: "OAB e Alertas",
    case: "Trilha do Processo",
};
const tabs = { home: "panelView", inbox: "inbox", portfolio: "timeline", schedule: "agenda", calculos: "calc" };
let view = { key: "home", id: 0 },
    historyId = 0;
const breadcrumbs = new Map();
const viewLabel = (r) => (r.key === "case" ? cases[r.id]?.caption || pages.case : pages[r.key]);
function savePosition() {
    view.scroll = main.scrollTop;
    view.splits = {};
    all("#content [data-scroll]").forEach((el) => (view.splits[el.dataset.scroll] = el.scrollTop));
}
async function visit(key, id = 0, opts = {}) {
    if (typeof sairDeCalculos === "function" && !await sairDeCalculos()) return;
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
window.onpopstate = async (e) => {
    if (typeof sairDeCalculos === "function") {
        navegandoCalculos = true;
        const saiu = await sairDeCalculos();
        navegandoCalculos = false;
        if (!saiu) {
            history.pushState({ num: historyId }, "", routeHash(view));
            return;
        }
    }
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
    const calculoAberto = view.key === "calculos" && (view.id || view.fluxo);
    const detail = view.key === "case" || view.key === "search";
    const previous = breadcrumbs.get(view.prev);
    const tituloCalculo = calculoAberto && main.querySelector(".calcEditor:not([data-espera])")
        ? textoCalculo(sectionData.salvo?.titulo || nomesCalculo[sectionData.fluxo]) : "";
    const title = tituloCalculo || (calculoAberto ? "Cálculo" : { home: "Processos", portfolio: "Carteira", case: "Trilha" }[view.key]) || pages[view.key];
    const parent = view.key === "home" ? null : { label: "Processos", run: () => visit("home") };
    setHeader(title, {
        back: calculoAberto ? { label: "Cálculos", run: () => visit("calculos") } : detail ? { label: previous && previous.key !== "home" ? viewLabel(previous) : "Processos", run: back } : parent,
        pageTitle: !main.querySelector("h1"),
        actions: view.key === "calculos" ? (calculoAberto ? "" : btn("Novo Cálculo", "escolherCalculo()", "principal", "plus")) :
            view.key === "case" && view.tab === "calculos" ? btn("Novo Cálculo", "escolherCalculo(view.id)", "principal", "plus") :
            view.key === "case" && view.tab === "meta" ? `<a class="odBotao" href="${processUrl(view.id)}/relatorio.pdf">${i("download")}Gerar Relatório</a>` :
            view.key === "search" ? "" :
            `<button type="button" class="odBotao principal" aria-label="Buscar Processos" title="Buscar Processos" onclick="openSearch()">${i("busca")}<span class="studioSearchLabel">Buscar<span class="studioWide"> Processos</span></span></button>`,
    });
    sections.innerHTML = Object.entries(tabs).map(([chave, icone]) => `<button type="button" class="odAba"
        ${active === chave ? 'aria-current="page"' : ""} onclick="visit('${chave}')">
        ${i(icone)}<span>${pages[chave]}</span>${chave === "inbox" && unreadCount() ? countLabel(unreadCount()) : ""}
    </button>`).join("");
    if (active === "sources") alertsLink.setAttribute("aria-current", "page");
    else alertsLink.removeAttribute("aria-current");
    const selected = sections.querySelector("[aria-current=page]");
    if (selected) {
        sections.scrollLeft = selected.offsetLeft - sections.offsetLeft - (sections.clientWidth - selected.clientWidth) / 2;
    }
    sections.parentElement.classList.toggle("emCalculo", !!calculoAberto);
    markOverflow();
    document.title = viewLabel(view) + ", OficialData";
}
// Arquivos clássicos conservam os comandos dos botões e são avaliados uma única vez.
const resources = new Map();
const sectionsByFile = {
    detalhes: ["case", "inbox", "portfolio"],
    carteira: ["portfolio", "search", "sources", "inbox"],
    caixa: ["inbox"],
    agenda: ["schedule"],
    fontes: ["sources", "search"],
    busca: ["search"],
    calculos: ["calculos", "case"],
};
function loadResources(screen) {
    const template = $("#recursos-processos").content;
    const requests = [];
    for (const node of template.querySelectorAll("[data-section]")) {
        if (!sectionsByFile[node.dataset.section]?.includes(screen)) continue;
        const url = node.dataset.src || node.href;
        if (!resources.has(url)) {
            const request = new Promise((resolve, reject) => {
                const asset = node.dataset.src ? document.createElement("script") : node.cloneNode();
                asset.onload = resolve;
                asset.onerror = () => {
                    asset.remove();
                    resources.delete(url);
                    reject(Error("Não foi possível abrir esta seção."));
                };
                if (node.dataset.src) asset.src = url;
                document.head.insertBefore(asset, $("#ajustesProcessos"));
            });
            resources.set(url, request);
        }
        requests.push(resources.get(url));
    }
    return Promise.all(requests);
}
const retryBlock = (error, action) =>
    `<div class="inset errorBox" role="alert"><span>${esc(errorText(error))}</span> ${btn("Tentar de Novo", action, "textBtn")}</div>`;
const capacities = { pageCases: 8, pageHome: 4, pageAgenda: 5, pageList: 7 };
function paging(key, initial = 20) {
    const pagina = (view[key] || 0) + 1;
    return { pagina, tamanho: pagina === 1 ? Math.max(initial, capacities[key]) : capacities[key] };
}
function agendaPath(mode) {
    const slot = mode === "resumo" ? "pageHome" : mode === "list" ? "pageList" : "pageAgenda";
    const params = new URLSearchParams({ dia: view.day || TODAY, modo: mode, ...paging(slot, mode === "resumo" ? 8 : 20) });
    if (mode === "week") params.set("semana", view.pageWeek || 1);
    if (view.kind !== "" && view.kind != null) params.set("tipo", view.kind);
    if (view.owner !== "" && view.owner != null) params.set("responsavel", payload.team[view.owner].id);
    if (view.finished && view.finished !== "all") params.set("situacao", view.finished);
    return "/agenda?" + params;
}
const cleanFilters = (fields) => Object.fromEntries(
    Object.entries(fields).filter(([, v]) => v !== null && v !== undefined && v !== ""),
);
const calcListar = (pagina = 1, q = "", situacao = "todos", processo = null) =>
    "/calculos?" + new URLSearchParams(cleanFilters({ pagina, q, situacao, processo }));
function caminhoCalculos(r) {
    if (r.id) return "/calculos/" + r.id;
    if (r.fluxo) return "/calculos/novo?" + new URLSearchParams(cleanFilters({ fluxo: r.fluxo, processo: r.processo }));
    return calcListar(r.pageCalculos, r.q, r.situacao);
}
function requestSection() {
    switch (view.key) {
        case "home": {
            const initial = (!view.day || view.day === TODAY) && !view.pageHome && capacities.pageHome <= 8;
            // Com o resumo vigente e o dia de hoje não há pedido: o Início pinta na hora.
            if (!renewOverview && initial) return { home: null, agenda: null };
            return Promise.all([
                renewOverview ? read("/resumo") : null,
                initial ? null : read(agendaPath("resumo")),
            ]).then(([home, agenda]) => ({ home, agenda }));
        }
        case "portfolio":
            return read("/carteira", cleanFilters({
                ...paging("pageCases"), ...view.filter, q: view.query, ordem: view.sort || "latest", pasta: view.folder ?? -1,
                pessoa: view.person, favoritos: !!view.fav, origem: view.sourceKind, meta: !portfolioMeta,
            }));
        case "search":
            return view.submitted ? read("/carteira", cleanFilters({
                tipoBusca: view.type, q: view.q, court: view.court, pagina: view.pageSearch || 1,
            })) : {};
        case "schedule":
            return read(agendaPath(view.layout || "month"));
        case "sources":
            return read("/fontes?" + new URLSearchParams({ tipo: view.type || "oab", pagina: view.pageSources || 1 }));
        case "inbox": {
            const chosen = view.reading ? records[view.id] : null, turn = generation;
            return read("/atos", eventParams(null, view.pageEvents || 1)).then(async (data) => {
                if (!chosen || turn !== generation || cases[chosen.ci]?.unit ||
                    data.cases.some((c) => c.key === chosen.ci)) return data;
                // Uma pendência do Início pode ficar depois da primeira página da caixa.
                return { ...data, activeCase: await read(detailPath(chosen.ci)) };
            });
        }
        case "case":
            return readContext(view.id);
        case "calculos":
            return send(caminhoCalculos(view), null, "GET");
    }
}
function adjustPage(slot, last) {
    if (!last || !(view[slot] > last)) return false;
    view[slot] = last;
    return true;
}
async function readContext(ci) {
    const turn = generation;
    const [detail, events] = await Promise.all([
        read(detailPath(ci)), read("/atos", eventParams(ci, view.pageEvents || 1)),
    ]);
    if (turn === generation && view.key === "case" &&
        (adjustPage("pageNotes", detail.notePages) || adjustPage("pageTasks", detail.taskPages) ||
            adjustPage("pageEvents", events.pages))) return readContext(ci);
    return { detail, events };
}
function updateContext(ci, data) {
    accept(data.detail);
    prepareEvents(data.events, ci, view.pageEvents || 1);
    details.set(ci, data.detail);
}
function acceptSection(data) {
    sectionData = data;
    switch (view.key) {
        case "home":
            if (data.home) {
                accept(data.home);
                payload.agenda = data.home.agenda;
                renewOverview = false;
            }
            overview = data.agenda || payload.agenda;
            accept(overview);
            break;
        case "case":
            updateContext(view.id, data);
            break;
        case "inbox":
            accept(data.activeCase);
            prepareEvents(data, null, view.pageEvents || 1);
            break;
        case "schedule":
            currentAgenda = data;
            accept(data);
            break;
        default:
            accept(data);
    }
}
let searchDelay;
// Uma lista que voltou vazia reserva o lugar do aviso e da ação.
const avisoPendente = (acao = true, curta = false) => vazioEstudio.espera(acao, false, curta);
// Com as linhas do título da última resposta, a reserva repete a linha do
// compromisso: hora, título, processo e o círculo de concluir.
function compromissosPendentes(n, linhas = null) {
    if (!n) return avisoPendente(true, !!linhas);
    const { repetir, linha, caixa, barra } = esProcessos;
    if (linhas) return repetir(n, j => `<div class="dayTask compact" aria-hidden="true">
        <button type="button" class="taskTime" tabindex="-1">${barra(38)}</button>
        <button type="button" class="taskName" tabindex="-1" style="--cat:var(--edge)"><b>${linhasPendentes(linhas[j], j % 2 ? "66%" : "83%")}</b><small>${barra("52%")}</small></button>
        <span class="odBotao icone ib complete"></span></div>`);
    return repetir(n, j => linha(caixa(32) + `<span class="es-texto">${barra(j % 2 ? "66%" : "83%")}${barra("45%", 9)}</span>`, "dayTask compact"));
}
// Uma barra por linha do texto da última resposta. A última linha é mais curta.
function linhasPendentes(n = 1, ultima = "62%") {
    const total = Math.max(1, n || 1);
    return Array.from({ length: total }, (_, j) => esProcessos.barra(j < total - 1 ? "94%" : ultima)).join("<br>");
}
function filterSoon() {
    clearTimeout(searchDelay);
    generation++;
    const current = view;
    searchDelay = setTimeout(() => {
        if (view === current) refresh(true);
    }, 240);
}
async function paint() {
    clearTimeout(searchDelay);
    const turn = ++generation, version = revision;
    if (!manterGaveta) closePop();
    railOpen(false);
    const status = $("#sectionState");
    status.hidden = true;
    // A primeira visão geral já foi recebida e incorporada por accept(payload).
    // Monte a navegação uma só vez, junto com o conteúdo disponível.
    const initial = !main.dataset.screen && view.key === "home";
    const switching = main.dataset.screen !== view.key;
    const anterior = switching ? null : document.activeElement;
    const focoAnterior = anterior?.dataset?.focus;
    const selecaoAnterior = focoAnterior ? anterior.selectionStart : null;
    if (switching && !initial) {
        hideToast();
        updateBar();
        main.dataset.screen = "loading";
        main.replaceChildren();
    }
    try {
        if (!initial) {
            const atual = () => turn === generation;
            const pedido = requestSection();
            // O Início sem pedido pinta na hora, sem esqueleto nem aria-busy.
            const data = view.key === "home" && !(pedido instanceof Promise) ? pedido : await esProcessos.aguardar(main, Promise.all([
                loadResources(view.key).then(() => {
                    if (switching && atual() && main.hasAttribute("aria-busy")) prepararSecao();
                }),
                pedido,
            ]), {
                nome: view.key === "home" ? "Início" : pages[view.key], atual,
                desenhar() {
                    if (switching) return;
                    // A busca em andamento conserva o foco e o texto digitado. A troca de pasta ou
                    // de pessoa desenha a carteira inteira, com o recorte novo já marcado.
                    if (view.key === "portfolio" && $(".casePages") && !trocaDeGrupo) $(".casePages").innerHTML = processosPendentes();
                    else if (view.key === "inbox" && $("#messageList")) $("#messageList").innerHTML = atosPendentes();
                    else if (view.key === "home" && $(".dailyList")) $(".dailyList").innerHTML = compromissosPendentes(Math.min(overview.dayTasks.length, capacities.pageHome), formaInicio.compromissos);
                    else if (view.key === "case" && $(".eventTrail")) $(".eventTrail").innerHTML = detalhesPendentes(view.id, "trail");
                    else if (view.key === "calculos" && !view.id && !view.fluxo && $("[data-calc-lista]")) $("[data-calc-lista]").innerHTML = esqueletoCalculos();
                    else if (view.key !== "home") prepararSecao();
                },
                pronto: ([, result]) => result,
            });
            if (!atual()) return;
            if (version !== revision) return paint();
            acceptSection(data);
            if (view.key === "schedule" && view.layout === "week" && adjustPage("pageWeek", data.weekPages)) return paint();
            const slot = { portfolio: "pageCases", search: "pageSearch", sources: "pageSources", inbox: "pageEvents", calculos: "pageCalculos" }[view.key];
            const zero = slot === "pageCases";
            if (slot && data.pages && (view[slot] || 0) + Number(zero) > data.pages) {
                view[slot] = data.pages - Number(zero);
                return paint();
            }
        }
        const ativo = document.activeElement;
        const focus = switching ? null : ativo?.dataset?.focus || (ativo === document.body ? focoAnterior : null);
        const prior = ativo === document.body ? selecaoAnterior : ativo?.selectionStart;
        status.hidden = true;
        main.dataset.screen = view.key;
        renderSection();
        if (focus) {
            const target = main.querySelector(`[data-focus="${focus}"]`);
            target?.focus({ preventScroll: true });
            if (prior != null) target?.setSelectionRange(prior, prior);
        }
    } catch (error) {
        if (turn !== generation) return;
        trocaDeGrupo = false;
        if (error instanceof ReferenceError || error instanceof TypeError) console.error(error);
        if (main.dataset.screen === "loading" || main.querySelector(".es-barra")) {
            main.replaceChildren();
            main.dataset.screen = "error";
        }
        status.innerHTML = retryBlock(error, "paint()");
        status.hidden = false;
    }
}
function conteudoSecao(espera) {
    main.className = "screen screen-" + view.key;
    const html = {
        home: () => homeView(espera),
        inbox: () => inboxView(espera),
        portfolio: () => portfolioView(espera),
        schedule: () => calendarView(espera),
        calculos: () => telaCalculos(espera),
        search: () => searchView(espera),
        sources: () => sourcesView(espera),
        case: () => detailView(espera),
    }[view.key]();
    return view.key === "inbox" ? html : `<div class="workspaceContent">${html}</div>`;
}
function prepararSecao() {
    const html = conteudoSecao(true);
    main.dataset.screen = "loading";
    const aviso = main.querySelector(":scope > .es-leitor");
    main.innerHTML = html;
    main.firstElementChild.inert = true;
    if (aviso) main.append(aviso);
    // Abrir um cálculo a partir da lista já troca o topo, como na tela pronta.
    if (view.key === "calculos") updateBar();
    if (view.key === "home") ajustarNoticias();
    if (view.key === "portfolio" && !smallScreen.matches) {
        const area = $(".casePages");
        const altura = area.firstElementChild.getBoundingClientRect().height;
        const limite = Math.max(1, Math.floor((area.clientHeight + .25) / altura));
        while (area.childElementCount > limite) area.lastElementChild.remove();
    }
}
function renderSection() {
    main.innerHTML = conteudoSecao(false);
    trocaDeGrupo = false;
    updateBar();
    fitWorkspace();
    if (view.key === "inbox") setupInbox();
    if (view.key === "calculos" || view.key === "case") montarCalculosDaTela();
    loadSelection();
    if (view.key === "case" && view.event != null && !view.scroll)
        requestAnimationFrame(() => {
            if (view.key === "case") focusEvent();
        });
    main.scrollTop = view.scroll || 0;
    all("#content [data-scroll]").forEach((el) => (el.scrollTop = view.splits?.[el.dataset.scroll] || 0));
    const active = main.querySelector(".detailTabs [aria-pressed=true]");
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
    return paint();
}
function quickFind(key, placeholder, text, cmd) {
    return `<div class="qbox">${i("busca")}<input data-focus="${key}" type="search" autocomplete="off" aria-label="${esc(placeholder)}" placeholder="${esc(placeholder)}" value="${esc(text || "")}" oninput="${esc(cmd)}"></div>`;
}
function showCase(ci, tab = "trail", event = null) {
    visit("case", ci, { tab, event });
}
const trilhaUrl = id => endpoint + "#trilha/" + id;

main.addEventListener("click", e => {
    const origem = e.target.closest("a[data-abrir-processo]");
    const abrir = window.processoGaveta?.abrirProcesso;
    if (!origem || !abrir || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;

    e.preventDefault();
    const id = Number(origem.dataset.abrirProcesso);
    const ids = [...main.querySelectorAll("a[data-abrir-processo]")]
        .map(link => Number(link.dataset.abrirProcesso));
    const lista = view;
    abrir({
        ids, id, origem,
        ler: (processo, sinal) => send(pathOf(processo, "gaveta"), null, "GET", sinal),
        logo: item => courtMark({ court: item.tribunal }),
        tarefa: window.tarefaEstudio && ((valores, item) => window.tarefaEstudio({
            ...valores, ligados: [{ tipo: "processo", id: item.carteira.id }],
        })),
        aoMudar() {
            invalidate();
            if (view === lista) refresh();
        },
    });
});

EstudioGaveta.el.addEventListener("click", e => {
    const link = e.target.closest('a[href^="/app/processos/studio#trilha/"]');
    if (!link || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    const id = Number(link.hash.slice("#trilha/".length));
    if (!Number.isSafeInteger(id) || id < 1) return;

    e.preventDefault();
    EstudioGaveta.dispensar();
    showCase(id);
});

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

async function completeTask(id, undo = false) {
    const t = taskBy(id);
    if (!t || t.auto) return;
    const done = !t.done;
    if (!(await api(pathOf(t.ci, "compromissos/" + id), { concluido: done }, "PATCH"))) return;
    t.done = done;
    refresh();
    toast(t.done ? "Compromisso concluído" : "Compromisso reaberto", { desfazer: undo ? undefined : () => completeTask(id, true) });
}
async function moveTask(id, d, undo = false) {
    const t = taskBy(id);
    if (!t || t.auto) return;
    const prev = t.date;
    if (!(await api(pathOf(t.ci, "compromissos/" + id), { data: d }, "PATCH"))) return;
    t.date = d;
    changeDay(d);
    toast("Compromisso remarcado", { desfazer: undo ? undefined : () => moveTask(id, prev, true) });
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
            pageWeek: 1,
            kind: "",
            finished: "all",
            owner: "",
            pageList: 0,
            pageAgenda: 0,
        });
    refresh();
    toast((t ? "Atualizado" : "Agendado") + ", " + short(values.date) + " às " + values.time,
        { acao: { rotulo: "Ver", executar: () => taskCard(result.id) } });
}
const tituloOrigem = (t) => t.kind === 0 ? "Início de Prazo" : "Audiência";
const tituloCompromisso = (t) => t.auto ? tituloOrigem(t) : categories[t.kind];
// Prazos e audiências do tribunal.
function origemHtml(t) {
    const c = cases[t.ci];
    return `<div class="stack gap8">${chip(fullDate(t.date), kindColor[t.kind], kindIcon[t.kind])}
 <h2 class="large wraptext">${esc(t.title)}</h2><p>${esc(t.details)}</p></div>
 <div class="inset"><b>${esc(c.caption)}</b><small>${esc(c.cnj)}</small>${btn("Abrir Trilha", `showCase(${c.id})`, "textBtn", "timeline")}</div>
 <p>${t.kind === 0 ? "A data indica o início do prazo. Confira o vencimento no tribunal." : "Confirme a data e o horário com o tribunal."} Este registro vem da agenda processual.</p>
 <footer>${btn("Criar Compromisso", `editTask(null,${c.id},null,'${t.date}')`, "grande bp", "plus")}</footer>`;
}
function sourceTask(t, abrir = pop) {
    return abrir(tituloOrigem(t), origemHtml(t));
}

// Formulários e detalhes compartilhados
const kindIcon = ["flag", "processo", "users", "check"];
const kindColor = ["orange", "purple", "blue", "teal"];
const taskBy = (id) => tasks.find((t) => t.id === id);
function dayTask(t, { shortTitle = false, showDate = false, compact = false } = {}) {
    const c = cases[t.ci],
        overdue = !t.auto && !t.done && t.date < TODAY;
    return `<div class="dayTask ${t.done ? "finished" : ""} ${compact ? "compact" : ""}">
 <button class="taskTime" onclick="taskCard(${t.id})">${showDate ? `<small>${relative(t.date)}</small>` : ""}${t.time || "Sem hora"}</button>
 <button class="taskName cat${t.kind}" onclick="taskCard(${t.id})"><b>${esc(t.title)}</b>${!shortTitle ? `<small>${esc(c.caption)}</small>` : `<small>${categories[t.kind]}, ${esc(people[t.owner])}</small>`}${overdue ? chip("Em atraso", "orange") : ""}</button>
 ${t.auto ? ib("info", "Data do Tribunal", `taskCard(${t.id})`, "complete") : ib(t.done ? "dotcheck" : "check", t.done ? "Reabrir compromisso" : "Concluir compromisso", `completeTask(${t.id})`, "complete")}</div>`;
}
// O Ato de Origem abre no lugar do compromisso. A folha do documento vem
// com a Trilha, e o esqueleto só é desenhado com ela já carregada.
async function openTaskEvent(id) {
    const t = taskBy(id), turn = generation;
    try {
        await loadResources("case");
    } catch (error) {
        return turn === generation && showError(errorText(error));
    }
    if (turn !== generation || !painelProcessos.open) return;
    return abrirAto("origem:" + id, records[t.event] ?? null, t.ref, async () => {
        accept(await read(detailPath(t.ci)));
        const atual = taskBy(id);
        return atual.event != null ? lerAto(atual.event) : atoVinculado(atual.ci, atual.ref);
    }, () => openTaskEvent(id));
}
// As observações chegam só no detalhe. Sem elas, a gaveta espera o pedido.
async function fullTask(id) {
    const t = taskBy(id);
    if (!t || Object.hasOwn(t, "details")) return t;
    mergeLinked([await read(pathOf(t.ci, "compromissos/" + t.uid), null, false)], tasks);
    return taskBy(id);
}
function compromissoHtml(t) {
    const c = cases[t.ci], id = t.id;
    const quando = t.done ? "Concluído" : relative(t.date) + " às " + t.time;
    const origem = "Ato de Origem" + (t.event == null ? "" : ", " + records[t.event].title);
    return `<div class="stack gap8">${chip(quando, kindColor[t.kind], kindIcon[t.kind])}<h2 class="large wraptext">${esc(t.title)}</h2><p>${esc(`${cap(dayOf(t.date))}, ${fullDate(t.date)} às ${t.time}`)}</p></div>
 <div class="inset stack gap8"><div class="between"><b>${esc(c.caption)}</b>${btn("Abrir Trilha", `showCase(${t.ci})`, "textBtn", "timeline")}</div><small>${esc(c.cnj)}</small>${t.ref ? btn(esc(origem), `openTaskEvent(${id})`, "textBtn", "doc") : ""}</div>
 <div class="flex">${avatar("PF", people[t.owner])}<div><small>Responsável</small>${esc(people[t.owner])}</div></div>
 ${t.details ? `<p class="pre">${esc(t.details)}</p>` : ""}
 <footer>${btn("Editar ou Remarcar", `editTask(${id})`, "secondary", "edit")}${btn(t.done ? "Reabrir" : "Concluir", `completeTask(${id})`, "grande bp", t.done ? "undo" : "check")}</footer>`;
}
function taskCard(id) {
    const t = taskBy(id);
    if (!t) return;
    return gavetaComDado("compromisso:" + id, {
        titulo: tituloCompromisso(t), nome: "Compromisso",
        pedido: () => fullTask(id),
        mostrar(t, abrir) {
            if (t.auto) return sourceTask(t, abrir);
            // O Ato de Origem usa a folha da Trilha. Ela já vem enquanto se lê o compromisso.
            if (t.ref) loadResources("case").catch(() => {});
            return abrir(tituloCompromisso(t), compromissoHtml(t));
        },
        refazer: () => taskCard(id),
    });
}
function formTarefa(t, fixed, event, day, list) {
    const id = t?.id ?? null, e = records[event], isEdit = !!t;
    const owner = t?.owner ?? cases[fixed]?.lawyer ?? 0;
    const date = t?.date || day || (view.key === "schedule" ? view.day : TODAY) || TODAY;
    const initial = t?.title || (e ? "Revisar " + e.title.toLowerCase() : "");
    const origin = t?.event ?? event;
    // O filtro e a paginação aparecem quando a carteira tem mais de uma página de 30.
    return `<form class="stack" onsubmit="event.preventDefault();saveTask(this,${id},${origin})">
 ${
     fixed == null
         ? `<div class="stack gap8" id="taskCases">
               ${list.pages > 1 ? '<label>Filtrar Processos<input type="search" maxlength="200" placeholder="Nome, CNJ ou pasta"></label>' : ""}
               ${label("Processo", '<select name="ci" required onchange="this.form.owner.value=cases[+this.value].lawyer"></select>')}
               <div class="end caseOptions"></div>
           </div>`
         : `<div class="inset"><b>${esc(cases[fixed].caption)}</b><small>${origin != null ? "Vinculado a " + esc(records[origin].title.toLowerCase()) + ", " : ""}${esc(cases[fixed].cnj)}</small><input type="hidden" name="ci" value="${fixed}"></div>`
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
 ${actions(isEdit ? "Salvar Alterações" : "Adicionar à Agenda")}</form>`;
}
function editTask(id = null, ci = null, event = null, day = null) {
    const t = id == null ? null : taskBy(id);
    if (id != null && !t) return;
    if (t?.auto) return taskCard(id);
    if (!payload.total)
        return pop(
            "Novo Compromisso",
            empty("Nenhum Processo na Carteira", "Adicione um processo para vincular um compromisso.",
                { acao: "openSearch()", rotulo: "Buscar Processos", cria: true }),
            "comecar",
        );
    const fixed = t?.ci ?? ci;
    const titulo = t ? "Editar Compromisso" : "Novo Compromisso";
    return gavetaComDado(["editar", id, ci, event, day].join(":"), {
        titulo, cls: "registrar", nome: titulo,
        pedido: () => Promise.all([
            id == null ? null : fullTask(id),
            fixed == null ? read("/carteira", { seletor: true, pagina: 1, tamanho: 30 }) : null,
        ]),
        mostrar([t, list], abrir) {
            accept(list);
            const corpo = abrir(titulo, formTarefa(t, fixed, event, day, list), "registrar");
            if (list) caseOptions(corpo.querySelector("#taskCases"), list);
        },
        refazer: () => editTask(id, ci, event, day),
    });
}

// O seletor de compromissos e o de pastas consultam também processos que
// nunca apareceram na carteira local. A paginação conserva a seleção múltipla.
function caseOptions(root, initial, folder = null) {
    const form = root.closest("form"), button = painelProcessos.querySelector(".pe .principal");
    const search = root.querySelector("input[type=search]");
    const pager = root.querySelector(".caseOptions");
    const chosen = new Set();
    const choices = root.querySelector(".choices");
    let turn = 0, delay, quantidade = 30;
    if (folder != null) {
        form.onsubmit = (event) => {
            event.preventDefault();
            if (chosen.size) moveCases([...chosen], folder);
        };
        root.onchange = (event) => {
            const el = event.target;
            if (el.name !== "case") return;
            if (el.checked) chosen.add(+el.value);
            else chosen.delete(+el.value);
            button.disabled = !chosen.size;
        };
    }
    function show(data) {
        const items = data.cases.map((c) => cases[c.key]);
        pager.innerHTML = paginacaoEstudio(data.page, data.pages);
        if (folder != null) {
            quantidade = items.length;
            choices.innerHTML = items.map((c) =>
                `<label class="checkline"><input type="checkbox" class="odMarca" name="case" value="${c.id}" ${chosen.has(c.id) ? "checked" : ""}><span>${esc(c.caption)}<small>${esc(folderNames(c))}</small></span></label>`
            ).join("") || (search?.value ? empty("Nenhum Processo Encontrado", "", { icone: "busca" }) : empty("Todos os Processos Já Estão Nesta Pasta"));
            button.disabled = !chosen.size;
        } else {
            const select = form.elements.ci;
            select.innerHTML = options(items.map((c) => [c.id, c.caption + ", " + c.cnj]), items[0]?.id);
            select.disabled = !items.length;
            button.disabled = !items.length;
            if (items.length) form.elements.owner.value = items[0].lawyer;
            else pager.textContent = "Nenhum processo encontrado.";
        }
    }
    async function update(pagina) {
        const current = ++turn;
        const params = cleanFilters({ seletor: true, pagina, tamanho: 30, fora: folder, q: search?.value });
        button.disabled = true;
        const { repetir, linha, caixa, barra } = esProcessos;
        await esProcessos.aguardar(root, read("/carteira", params), {
            nome: "Processos", atual: () => painelProcessos.open && current === turn,
            desenhar() {
                if (choices) choices.innerHTML = !quantidade ? avisoPendente(false, true) : repetir(quantidade, () =>
                    linha(caixa(24, 24, "50%") + `<span class="es-texto">${barra("70%")}${barra(84, 9)}</span>`, "es-escolha"));
            },
            pronto(data) {
                accept(data);
                show(data);
            },
            erro(error) {
                if (choices) choices.replaceChildren();
                pager.innerHTML = retryBlock(error, "");
                pager.querySelector("button").onclick = () => update(pagina);
            },
        });
    }
    if (search) search.oninput = () => {
        clearTimeout(delay);
        turn++;
        button.disabled = true;
        delay = setTimeout(() => { if (root.isConnected && painelProcessos.open) update(1); }, 220);
    };
    pager.addEventListener("paginar", (event) => update(event.detail));
    if (initial) show(initial);
    else update(1);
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
// Na espera, os textos fixos ficam e cada dado vira uma barra com a forma
// da última resposta.
const numPendente = (texto) => `<span class="num">${esProcessos.barra(String(texto).length + 1 + "ch")}</span>`;
function focusCard(espera = false) {
    const t = taskRows(overview.next)[0];
    if (!payload.total)
        return `<div class="focusTask">${agendaArtwork()}<div class="stack"><h2>Comece sua carteira</h2><p>Encontre um processo ou acompanhe uma inscrição da OAB.</p><div class="flex">${btn("Buscar Processos", "openSearch()", "onNavy", "busca")}${btn("Cadastrar OAB", "sourceEditor()", "bareNavy")}</div></div></div>`;
    if (!t)
        return `<div class="focusTask">${agendaArtwork()}<div class="stack"><h2>Agenda em dia</h2><p>Nenhum compromisso em aberto.</p>${btn("Novo Compromisso", "editTask()", "onNavy", "plus")}</div></div>`;
    const c = cases[t.ci],
        deadline = t.kind === 0;
    if (espera) {
        const { barra } = esProcessos, [titulo, texto] = formaInicio.foco;
        return `<section class="focusTask">${agendaArtwork()}<div class="stack"><div class="priority">${i("clock")}<span>${barra(146)}</span></div>
 <div><h2>${linhasPendentes(titulo, Math.min(t.title.length, 46) * 0.55 + "em")}</h2><p>${linhasPendentes(texto, "58%")}</p></div>
 <div class="flex">${btn(barra(deadline ? 92 : 112), "", "onNavy")}${btn("Abrir Trilha " + i("outward"), "", "bareNavy")}</div></div></section>`;
    }
    const hint =
        t.date < TODAY
            ? "Em atraso"
            : deadline
              ? "Prazo, " + relative(t.date).toLowerCase()
              : "Próximo compromisso, " + relative(t.date).toLowerCase();
    return `<section class="focusTask">${agendaArtwork()}<div class="stack"><div class="priority">${i("clock")}${hint}${t.time ? " às " + t.time : ""}</div>
 <div><h2>${esc(t.title)}</h2><p>${esc(c.caption)}, ${esc(c.court)}, ${esc(c.type)}</p></div>
 <div class="flex">${btn(deadline ? "Revisar Prazo" : "Ver Compromisso", `taskCard(${t.id})`, "onNavy")}${btn("Abrir Trilha " + i("outward"), `showCase(${c.id})`, "bareNavy")}</div></div></section>`;
}
function eventIcon(e) {
    if (e.title.includes("Audiência")) return ico("calendar");
    if (e.title.includes("Decisão")) return ico("processo");
    return e.source === "DJEN" ? ico("mailOpen") : ico("doc");
}
function noticiasPendentes(n) {
    if (!n) return avisoPendente(false, true);
    const { barra, repetir } = esProcessos;
    return repetir(n, (j) => {
        const [titulo, texto] = formaInicio.noticias[j] || [];
        return `<button type="button" class="newsRow" tabindex="-1"><span class="square es-caixa" aria-hidden="true"></span>
 <span class="grow"><b>${linhasPendentes(titulo, ["72%", "58%", "80%", "64%", "52%"][j])}</b><small>${linhasPendentes(texto, ["46%", "38%", "51%"][j % 3])}</small></span>
 <span class="briefTime">${barra(38)}</span>${i("arrow")}</button>`;
    });
}
function todaysNews(espera = false) {
    const newOnes = unreadCount() > 0;
    const rows = payload.feed.items.map((row) => records[idFor(row.process, row.ref)]).filter(Boolean);
    const contagem = !newOnes ? "" : espera ? numPendente(unreadCount()) : countLabel(unreadCount());
    return `<section class="surface briefing"><div class="between insetHead"><h2>${newOnes ? "Para ler" : "Últimas movimentações"} ${contagem}</h2>${btn("Ver Todas " + i("next"), "openInbox()", "textBtn")}</div>
 ${
     espera ? noticiasPendentes(Math.min(5, rows.length)) : rows
         .slice(0, 5)
         .map(
             (e) => `<button class="newsRow" onclick="openInbox(${e.id})">${eventIcon(e)}
 <span class="grow"><b>${esc(e.title)}</b><small>${esc(cases[e.ci].caption)}, ${esc(e.source)}</small></span>
 <span class="briefTime">${relative(e.date)}</span>${i("arrow")}</button>`,
         )
         .join("") || empty("Nenhum Ato Ainda")
 }</section>`;
}
// Na espera, os pontos de cada dia são dado e ficam de fora.
function weekStrip(day, cmd, espera = false) {
    const start = shift(day, -((dateOf(day).getDay() + 6) % 7));
    return `<div class="weekStrip">${Array.from({ length: 7 }, (_, k) => {
        const d = shift(start, k),
            entry = espera ? null : (view.key === "home" ? overview : currentAgenda).days[d];
        return `<button class="${d === day ? "current" : d === TODAY ? "isToday" : ""}" onclick="${cmd}('${d}')" title="${cap(dayOf(d))}, ${short(d)}${espera ? "" : ", " + count(entry?.open || 0, "compromisso", "compromissos")}" aria-pressed="${d === day}">
  <span>${cap(dayOf(d).slice(0, 3))}</span><b>${d.slice(-2)}</b><span class="dots">${(entry?.dots || [])
      .slice(0, 3)
      .map((t) => `<i class="cat${t}"></i>`)
      .join("")}</span></button>`;
    }).join("")}</div>`;
}
function pickBriefDay(day) {
    view.day = day;
    view.pageHome = 0;
    refresh();
}
function briefAgenda(espera = false) {
    const day = view.day || TODAY,
        ts = espera ? [] : taskRows(overview.dayTasks);
    const visiveis = Math.min(overview.dayTasks.length, capacities.pageHome);
    // A paginação curta da agenda reserva o lugar das setas.
    const paginas = espera && overview.total > visiveis ? esProcessos.caixa(smallScreen.matches ? 104 : 96, smallScreen.matches ? 40 : 30) : "";
    return `<section class="surface pad stack dayPeek">
 ${head("Agenda", ib("plus", "Novo Compromisso", `editTask(null,null,null,'${day}')`, "secondary"))}
 ${weekStrip(day, "pickBriefDay", espera)}
 <div class="between"><b>${relative(day)}, ${short(day)}</b><div class="pageControls" id="dayPager">${paginas}</div></div>
 <div class="dailyList">${espera ? compromissosPendentes(visiveis, formaInicio.compromissos) : ts.map((t) => dayTask(t, { compact: true })).join("") || empty("Dia Livre", "", { icone: "tarefa", acao: "editTask(null,null,null,'" + day + "')", rotulo: "Novo Compromisso" })}</div>
 ${btn("Abrir Agenda " + i("next"), `showDay('${day}')`, "textBtn wide")}</section>`;
}
function pendingOAB(espera = false) {
    const c = cases[payload.highlight?.process];
    const { barra } = esProcessos;
    const [titulo, texto] = formaInicio.destaque;
    if (!c || !payload.highlight.name)
        return box(
            head("Seus Favoritos", btn("Ver Carteira", "visit('portfolio')", "textBtn")),
            !c ? (espera ? avisoPendente(false, true) : empty("Nenhum Favorito"))
                : btn(`<span>${espera ? linhasPendentes(titulo, Math.min(c.caption.length, 40) * 0.5 + "em") : esc(c.caption)}</span>`, `showCase(${c.id})`, "summaryLink", "star"),
        );
    return `<section class="surface pad stack gap12">${head("Encontrado pela OAB", oabMark())}<div><h3>${espera ? linhasPendentes(titulo, "68%") : esc(c.caption)}</h3><small>${espera ? linhasPendentes(texto, "44%") : esc(payload.highlight.name) + ", " + esc(c.court)}</small></div><p>Acompanhamento individual do tribunal desativado.</p><div class="flex">${btn("Ver Processo", `showCase(${c.id})`, "textBtn", "timeline")}${btn("Monitorar", `toggleWatch(${c.id})`, "secondary", "bell")}</div></section>`;
}
function homeView(espera = false) {
    const n = payload.agenda.days[TODAY]?.open || 0;
    const unread = unreadCount();
    const partes = [
        unread && [count(unread, "movimentação não lida", "movimentações não lidas"), "openInbox(null,'unread')"],
        n && [count(n, "compromisso hoje", "compromissos hoje"), "showDay()"],
    ].filter(Boolean);
    const frase = partes.map(([texto]) => texto).join(", ");
    const summary = espera ? frase && linhasPendentes(formaInicio.resumo, Math.min(frase.length * 0.5, 40) + "em") : partes.map(([texto, cmd]) => sub(texto, cmd)).join(", ");
    const total = payload.total.toLocaleString("pt-BR");
    return `<div class="stack roomy overview"><div class="between greeting"><div>${summary ? `<p>${summary}</p>` : ""}</div>
 ${btn("Minha Carteira " + (espera ? numPendente(total) : countLabel(total)), "visit('portfolio')", "secondary", "folder")}</div>
 <div class="homeGrid"><div class="heroSlot">${focusCard(espera)}</div><div class="newsSlot">${todaysNews(espera)}</div><div class="diarySlot">${briefAgenda(espera)}</div><div class="oabSlot">${pendingOAB(espera)}</div></div></div>`;
}
// As linhas de Para ler que cabem na caixa, iguais na espera e com os dados.
function ajustarNoticias() {
    const desk = innerWidth > 820;
    const h = $(".briefing").clientHeight - $(".briefing .insetHead").offsetHeight;
    const max = desk ? Math.max(1, Math.min(5, Math.floor(h / (innerHeight < 690 ? 45 : 51)))) : 4;
    all(".newsRow").forEach((el, j) => (el.hidden = j >= max));
}
// Quantas linhas cada texto ocupou na última resposta. A espera desenha uma
// barra por linha, e a caixa fica com a mesma altura no celular.
let formaInicio = { foco: [], noticias: [], compromissos: null, destaque: [] };
function linhasDe(el) {
    if (!el) return 0;
    const altura = parseFloat(getComputedStyle(el).lineHeight);
    return altura ? Math.max(1, Math.round(el.getBoundingClientRect().height / altura)) : 1;
}
// A entrada pelo menu do Estúdio desenha o Início com esta forma
// (estudio-esqueleto-paineis.js). Só contagens, nenhum dado da carteira.
function guardarInicio() {
    const digitos = (n) => (n ? n.toLocaleString("pt-BR").length : 0);
    const t = taskRows(overview.next)[0], destaque = cases[payload.highlight?.process];
    const visiveis = (seletor) => all(seletor).filter((el) => !el.hidden);
    formaInicio = {
        resumo: linhasDe($(".greeting p")),
        foco: [linhasDe($(".focusTask h2")), linhasDe($(".focusTask h2 + p"))],
        noticias: visiveis(".newsRow").map((el) => [linhasDe(el.querySelector("b")), linhasDe(el.querySelector("small"))]),
        compromissos: visiveis(".dailyList .dayTask").map((el) => linhasDe(el.querySelector(".taskName b"))),
        destaque: [linhasDe($(".oabSlot :is(h3, .summaryLink > span)")), linhasDe($(".oabSlot h3 + small"))],
    };
    const forma = {
        naoLidas: digitos(unreadCount()), carteira: digitos(payload.total) || 1,
        resumo: $(".greeting p")?.textContent.length || 0,
        foco: !payload.total ? 0 : !t ? 1 : t.kind === 0 ? 2 : 3,
        titulo: Math.min(t?.title.length || 0, 46),
        paginas: $("#dayPager")?.childElementCount ? 1 : 0,
        destaque: !destaque ? 0 : payload.highlight.name ? 2 : 1,
        largura: innerWidth,
        linhas: formaInicio,
    };
    try { sessionStorage.setItem("od-estudio-listas:" + location.pathname, JSON.stringify(forma)); } catch {}
}

// Paginação conforme a altura disponível
function pager(key, pages) {
    return pages > 1
        ? `<div class="end" data-slot="${key}">${paginacaoEstudio(view[key] || 1, pages)}</div>`
        : "";
}
function pageControls(items, target, key, capacity, shortMode = false, render = null) {
    const totalItems = key === "pageCases" ? sectionData.total
        : key === "pageHome" ? overview.total : currentAgenda.total;
    const size = Math.max(1, Math.min(100, capacity));
    const page = Math.min(view[key] || 0, Math.max(0, Math.ceil(totalItems / size) - 1));
    const previous = capacities[key];
    capacities[key] = size;
    if ((page && size !== previous) || (view[key] || 0) !== page ||
        (size > previous && items.length < Math.min(size, totalItems))) {
        view[key] = page;
        refresh();
        return;
    }
    if (render) render(items.slice(0, size));
    else items.forEach((r, j) => (r.hidden = j >= size));
    if (!target) return;
    target.innerHTML = totalItems > size
        ? paginacaoEstudio(page + 1, Math.ceil(totalItems / size))
        : shortMode ? "" : `<small>${totalItems ? 1 : 0}–${totalItems} de ${totalItems}</small>`;
    target.dataset.pageKey = key;
}
main.addEventListener("paginar", (event) => {
    const key = event.target.parentElement.dataset.pageKey;
    const slot = event.target.parentElement.dataset.slot;
    if (key) {
        view[key] = event.detail - 1;
        refresh();
    } else if (slot) {
        view[slot] = event.detail;
        if (slot === "pageEventNotes") contextForEvent(view.id);
        else refresh(true);
    } else if (event.target.closest("[data-events]")) {
        const ci = event.target.parentElement.dataset.events;
        loadEvents(ci === "" ? null : Number(ci), event.detail);
    }
});
function fitWorkspace() {
    if (main.dataset.screen !== view.key || main.hasAttribute("data-esqueleto")) return;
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
        if (portfolioMeta) guardarCarteira(portfolioMeta);
        const checks = all(".casePages .portfolioRow:not([hidden]) input");
        const master = $(".colnames input"),
            n = checks.filter((el) => el.checked).length;
        master.checked = n > 0 && n === checks.length;
        master.indeterminate = n > 0 && n < checks.length;
    }
    if (view.key === "home") {
        ajustarNoticias();
        const daily = all(".dailyList .dayTask");
        const cap = desk ? Math.floor($(".dailyList").clientHeight / 48) : 4;
        pageControls(daily, $("#dayPager"), "pageHome", cap, true);
        guardarInicio();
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
        "Pausar o Acompanhamento?",
        `<div><small>Processo ${esc(c.cnj)}</small><h3>${esc(c.caption)}</h3></div>
 <p>O histórico, as anotações e os compromissos permanecem. As novas verificações individuais serão interrompidas.</p>
 <div class="inset"><b>${count(p.prazos_futuros, "início de prazo registrado", "inícios de prazo registrados")}</b>
 <small>${p.vigilancia_parte ? "A vigilância de " + esc(tituloEstudio(p.vigilancia_parte)) + " continuará ativa." : ""} As publicações recebidas por OAB permanecem na caixa de entrada.</small></div>
 ${confirmarAcao("Pausar", `pauseWatch(${ci})`)}`,
        "registrar",
    );
}
async function pauseWatch(ci) {
    if (await api(processUrl(ci) + "/monitorar", null, "DELETE")) updatedLocation("trilha/" + cases[ci].key);
}
function quoteCNJ(number) {
    const numero = norm(number);
    return gavetaComDado("cobertura:" + numero, {
        // O título diz se o processo já é monitorado, o que só a resposta sabe.
        titulo: null, nome: "Cobertura do Tribunal",
        // A verificação é um POST e invalida as leituras guardadas, como antes.
        pedido: () => send("/app/processos/verificar-cobertura", { numero }, "POST").then((quote) => (invalidate(), quote)),
        mostrar: (quote, abrir) => mostrarCobertura(quote, number, numero, abrir),
        refazer: () => quoteCNJ(number),
    });
}
function mostrarCobertura(quote, number, numero, abrir) {
    const info = `<div><h3>${esc(quote.numero_formatado || number)}</h3><small>${esc(quote.tribunal)}</small></div>`;
    if (!quote.coberto || !quote.monitoramento) {
        return abrir(
            "Cobertura do Tribunal",
            info +
                `<p>${esc(quote.motivo || "O acompanhamento ainda não está disponível para este processo.")}</p><footer>${btn("Fechar", "closePop()", "grande bp")}</footer>`,
        );
    }
    if (quote.ja_monitorado)
        return abrir(
            "Processo Monitorado",
            info + `<footer>${btn("Ver Trilha", `updatedLocation('trilha/${Number(quote.processo_id)}')`, "grande bp")}</footer>`,
        );
    const m = quote.monitoramento;
    abrir(
        "Monitorar Processo?",
        `${info}<div class="inset stack gap8">
 <dl class="modoDados">
    <div><dt>Consulta Inicial</dt><dd>${cash(quote.preco_inicial)}</dd></div>
    <div><dt>Monitoramento</dt><dd>${cash(m.preco)} por ${esc(m.unidade)}</dd></div>
 </dl></div>
 <p>O processo entrará na carteira. As verificações serão recorrentes até você pausar o acompanhamento.</p>
 <small>${m.frequencia_minima_dias > 1 ? `Intervalo mínimo de ${Number(m.frequencia_minima_dias)} dias entre verificações.` : "A frequência pode variar conforme a atividade do processo."} Confira a cobertura e os valores antes de confirmar.</small>
 <footer>${btn("Cancelar", "closePop()", "quiet")}<button type="button" id="confirmWatch" class="odBotao principal grande">Confirmar Monitoramento</button></footer>`,
        "registrar",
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
        "comecar oabEditor",
    );
}
async function registerOab(form) {
    const submit = painelProcessos.querySelector(".pe .principal");
    submit.disabled = true;
    submit.textContent = "Cadastrando…";
    const inscricao = form.bar.value.trim();
    try {
        await send("/app/oab", { oab: inscricao }, "POST");
        updatedLocation("alertas");
    } catch (error) {
        if (!form.isConnected) return;
        if (error.extra?.disponivel) return oferecerInscricaoExtra(inscricao, error.extra);
        showError(errorText(error));
        submit.disabled = false;
        submit.textContent = "Cadastrar OAB";
    }
}

// Links diretos e inicialização
const sectionPaths = {
    home: "inicio",
    portfolio: "processos",
    case: "trilha",
    inbox: "movimentacoes",
    schedule: "prazos",
    calculos: "calculos",
    sources: "alertas",
    search: "buscar",
};
function routeHash(r) {
    const base = "#" + sectionPaths[r.key];
    if (r.key === "case") return base + "/" + r.id;
    if (r.key === "sources" && r.type === "people") return base + "?aba=partes";
    if (r.key !== "calculos") return base;
    const caminho = r.id ? "/" + r.id : r.fluxo ? "/novo/" + r.fluxo : "";
    const params = new URLSearchParams(cleanFilters({ processo: r.processo, etapa: r.etapa, chave: r.chave }));
    return base + caminho + (params.size ? "?" + params : "");
}
function initialSection() {
    const [hash, query] = location.hash.slice(1).split("?");
    const [section, value, fluxo] = hash.split("/");
    const key = Object.keys(sectionPaths).find((k) => sectionPaths[k] === section) || "home";
    const id = /^[1-9]\d*$/.test(value) && Number.isSafeInteger(+value) ? +value : null;
    if (section === "quadro") return id ? { key: "case", id } : { key: "portfolio" };
    if (key === "case" && id == null) return { key: "portfolio" };
    if (key === "calculos") {
        const params = new URLSearchParams(query);
        return { key, id, fluxo: value === "novo" && ["sentenca", "atualizacao"].includes(fluxo) ? fluxo : null,
            processo: Number(params.get("processo")) || null, etapa: params.get("etapa"), chave: params.get("chave") };
    }
    if (key === "search") return { key, type: "Parte", q: "" };
    if (key === "sources" && new URLSearchParams(query).get("aba") === "partes") return { key, id: 0, type: "people" };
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
        painelProcessos.open ||
        document.querySelector("dialog[open]") ||
        e.ctrlKey ||
        e.metaKey ||
        e.altKey ||
        e.target.closest("input,select,textarea,[contenteditable]")
    )
        return;
    if (main.dataset.screen !== view.key) return;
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
        if (main.dataset.screen !== view.key) return;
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
