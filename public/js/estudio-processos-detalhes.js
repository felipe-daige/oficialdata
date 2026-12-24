"use strict";

function aplicarLido(e, value) {
    if (e.feed) {
        const change = value ? -1 : 1;
        payload.feed.unread = Math.max(0, unreadCount() + change);
        cases[e.ci].unread = Math.max(0, (cases[e.ci].unread || 0) + change);
    }
    e.read = value;
    if (view.key === "inbox" && view.id === e.id && value && view.by === "unread") view.id = null;
}
async function setRead(id, value, quiet = false) {
    const e = records[id];
    if (!e || e.read === value) return true;
    if (!(await flag(e.ci, { ato: e.ref, lido: value }))) return false;
    aplicarLido(e, value);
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
    if (!id || pinned) view.pageNotes = view.pageEventNotes = 1;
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
// Abrir um ato também o marca como lido. A tela atrás se atualiza, e a
// gaveta que espera o documento continua aberta.
async function lerAto(id) {
    const e = await readFull(id);
    if (!e) throw Error("Este documento não está mais disponível.");
    if (!e.read) {
        await send(pathOf(e.ci, "marcas"), { ato: e.ref, lido: true }, "PUT");
        invalidate();
        aplicarLido(e, true);
        manterGaveta = true;
        try {
            refresh();
        } finally {
            manterGaveta = false;
        }
    }
    return e;
}
async function atoVinculado(ci, ref) {
    acceptRows([await read("/atos?" + new URLSearchParams({ processo: cases[ci].key, ato: ref }), null, false)], true);
    for (const t of [...tasks, ...notes]) if (t.ci === ci && t.ref === ref) t.event = idFor(ci, ref);
    return lerAto(idFor(cases[ci].key, ref));
}
// O prefixo da referência já diz a origem: d: vem do DJEN.
const tituloAto = (e, ref = e?.ref) => (e ? e.source === "DJEN" : ref?.startsWith("d:")) ? "Publicação do DJEN" : "Documento do Processo";
// Na espera, o que a tela já conhece do processo e do ato marca as linhas.
// Título e inteiro teor desconhecidos seguem a forma do último documento.
function documentoHtml(ci, e, espera = false) {
    const c = cases[ci], id = e?.id ?? null;
    const dado = (texto) => dadoEspera(texto, espera);
    const { barra, caixa } = esProcessos;
    const forma = formasGaveta.documento;
    const titulo = e ? `<h2${dado(e.title)}</h2>` : `<h2>${linhasPendentes(forma.titulo, "56%")}</h2>`;
    // O resumo vem na lista. O inteiro teor só na leitura, com as linhas do último documento.
    const pendente = (n) => n ? `<p class="pre">${linhasPendentes(n, "48%")}</p>` : "";
    const resumo = !e ? pendente(forma.resumo) : e.summary && e.title !== e.summary ? `<p class="pre"${dado(e.summary)}</p>` : "";
    const texto = espera ? resumo + pendente(forma.corpo) : textOf(e);
    const data = fullDate(e?.date ?? TODAY);
    const fonte = e ? `<small${dado(e.source + ". Confira o ato na fonte oficial.")}</small>` : `<small>${barra("62%")}</small>`;
    // Sem o ato, o botão da agenda fica reservado na espera.
    const acoes = espera && !e ? `<span aria-hidden="true" style="display:flex;flex:1 1 0">${caixa("100%", 44, 10)}</span>` : taskActions(c.id, id, false, espera);
    return `<article class="docSheet">
 <div class="centerIcon">${i("court")}</div><h3${dado(c.unit?.replaceAll(" · ", ", ") ?? "")}</h3><small${dado(c.court + ", " + c.cnj)}</small>
 <hr><div class="stack gap8"><b${dado(c.caption)}</b><small${dado(c.type + ", " + data)}</small></div>
 ${titulo}${texto}<hr>${fonte}</article>
 <footer>${btn("Anotar", `noteEditor(${c.id},${id})`, "secondary", "note")}${acoes}</footer>`;
}
function mostrarAto(e, abrir) {
    const corpo = abrir(tituloAto(e), documentoHtml(e.ci, e));
    const [primeiro, segundo] = corpo.querySelectorAll(".docSheet > .pre");
    const resumo = e.summary && e.title !== e.summary ? primeiro : null;
    formasGaveta.documento = {
        titulo: linhasDe(corpo.querySelector(".docSheet > h2")),
        resumo: linhasDe(resumo), corpo: linhasDe(resumo ? segundo : primeiro),
    };
    return corpo;
}
function abrirAto(chave, ci, e, ref, pedido, refazer) {
    return gavetaComDado(chave, {
        titulo: tituloAto(e, ref), nome: "Documento do Processo",
        pedido, refazer, mostrar: mostrarAto,
        esqueleto: () => documentoHtml(ci, e, true),
    });
}
function openLinked(ci, ref) {
    return abrirAto("vinculo:" + ci + ":" + ref, ci, null, ref, () => atoVinculado(ci, ref), () => openLinked(ci, ref));
}
function readDoc(id) {
    const e = records[id];
    if (!e) return;
    return abrirAto("ato:" + id, e.ci, e, e.ref, () => lerAto(id), () => readDoc(id));
}

const inFolder = (c, id) => id === -1 || (!id ? !c.folders.length : c.folders.includes(id));
const folderNames = (c) => c.folders.map(folderTitle).join(", ") || "Sem Pasta";
const folderFrom = () => (view.key === "portfolio" && view.folder > 0 ? view.folder : null);
function folderMarker(c) {
    const first = c.folders.includes(folderFrom()) ? folderFrom() : c.folders[0];
    return `<button class="folderMarker" title="Mover ${esc(c.caption)}, ${esc(folderNames(c))}" onclick="moveDialog([${c.id}])">${fIcon(folderBy(first))}<span>${esc(folderTitle(first))}${c.folders.length > 1 ? " +" + (c.folders.length - 1) : ""}</span></button>`;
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
    for (const c of Object.values(cases)) c.folders = c.folders.filter((k) => k !== id);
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
            "Deixar Sem Pasta?",
            `<p>Esta ação remove os processos selecionados de todas as pastas. Acompanhamentos e anotações permanecem.</p>${confirmarAcao("Deixar Sem Pasta", `moveCases([${ids}],0,true)`)}`,
            "registrar",
        );
        return;
    }
    const data = movePayload(ids);
    if (data.de === id) data.de = null;
    if (!(await api("/mover", { ...data, para: id || null }))) return;
    moved(ids, id, data.de);
    refresh();
    toast("Destino, " + folderTitle(id));
}

// Na espera da gaveta, o rótulo já conhecido marca as linhas do botão.
function taskActions(ci, event, compact = false, espera = false) {
    const tied = tasks.filter((t) => t.event === event && !t.done);
    const rotulo = (texto) => espera ? `<span data-linhas>${texto}</span>` : texto;
    return tied.length
        ? btn(
              rotulo((compact ? "Prazo " : "Na Agenda ") + relative(tied[0].date) + " " + tied[0].time),
              `taskCard(${tied[0].id})`,
              "secondary",
              "calendar",
          )
        : btn(rotulo("Agendar Prazo"), `editTask(null,${ci},${event})`, "primary", "calendarPlus");
}
function calc(ci) {
    pop(
        "Simular Honorários",
        `<p>${esc(cases[ci].caption)}</p><form class="stack" onsubmit="event.preventDefault();this.querySelector('output').textContent=cash(this.base.value*this.rate.value/100)">${label("Valor Base (R$)", `<input name="base" type="number" step="0.01" min="0" required value="${cases[ci].value ?? ""}">`)}${label("Percentual (%)", '<input name="rate" type="number" step="0.01" min="0" required value="10">')}<footer data-enviar="Calcular"></footer><output class="inset">${cases[ci].value == null ? "Informe o valor base" : cash(cases[ci].value * 0.1)}</output></form>`,
        "registrar",
    );
}
const watchAction = (c, cls = "secondary") =>
    btn(
        tracked(c)
            ? "Pausar Acompanhamento"
            : c.state === "paused"
              ? "Retomar Acompanhamento"
              : "Monitorar Processo",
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
const caseNotes = (ci) => {
    const order = new Map(notes.map((n) => [n.id, n]));
    return (details.get(ci)?.notes || []).map((n) => order.get(n.id)).filter(Boolean);
};
const eventNotes = (id) => notes.filter((n) => n.event === id);
function noteEditor(ci, event = null, id = null) {
    const n = notes.find((n) => n.id === id);
    const corpo = pop(
        n ? "Editar Anotação" : "Nova Anotação",
        `<form class="stack" onsubmit="event.preventDefault();saveNote(this,${ci},${event},${id})">
            ${event == null ? "" : `<p>Sobre ${esc(records[event].title.toLowerCase())} de ${short(records[event].date)}.</p>`}
            <label>Texto da Anotação
                <textarea required maxlength="3000" autofocus name="text" rows="4"
                    placeholder="Registre uma decisão, dúvida ou próximo passo…" oninput="this.setCustomValidity('')">${esc(n?.text || "")}</textarea>
            </label>
            <label class="checkline"><input type="checkbox" name="pin" ${n?.pinned ? "checked" : ""}>Fixar no Início das Anotações</label>
            <small>Salva na trilha deste processo, dentro da sua conta.</small>
            ${actions("Salvar Anotação")}
        </form>`,
        "registrar",
    );
    corpo.append(estudioModos.contexto(cases[ci].caption));
}
function confirmNote(id) {
    const nota = notes.find(n => n.id === id);
    pop(
        "Excluir Anotação?",
        `<p>A anotação será removida da trilha deste processo.</p>
         <p class="inset pre">${esc(nota.text)}</p>
         ${confirmarAcao("Excluir", `removeNote(${id})`, true)}`,
        "registrar",
    );
}
function noteBlock(n, compact = false) {
    return `<div class="noteBlock ${compact ? "briefNote" : ""}"><div class="between"><div class="flex">${n.pinned ? i("pinNote") : ""}<small>${relative(n.date)}, ${esc(people[0])}</small></div><div class="flex tight">${ib("edit", "Editar anotação", `noteEditor(${n.ci},${n.event},${n.id})`)}${compact ? "" : ib("pinNote", n.pinned ? "Desafixar" : "Fixar", `pinNote(${n.id})`, n.pinned ? "selected" : "") + ib("trash", "Excluir anotação", `confirmNote(${n.id})`)}</div></div>
 <p class="pre">${esc(n.text)}</p>${n.event == null ? (n.ref ? btn("Ato de origem", `openLinked(${n.ci},notes.find(n=>n.id===${n.id}).ref)`, "textBtn", "link") : "") : btn(esc(records[n.event].title), `readDoc(${n.event})`, "textBtn smallBtn", "link")}</div>`;
}

function sourceTag(e) {
    return chip(
        e.source === "DJEN" ? "DJEN" : esc(e.source),
        e.source === "DJEN" ? "blue" : "teal",
        e.source === "DJEN" ? "book" : "court",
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
        `<div><small>Processo ${esc(c.cnj)}</small><h3>${esc(c.caption)}</h3><small>${esc(c.type)}</small></div>
        ${statusInfo(c)}
        <div class="modoLista">
            ${btn(c.star ? "Remover dos Favoritos" : "Favoritar Processo", `starCase(${id})`, "", "star")}
            ${saved(c) ? btn("Mover para Pasta", `moveDialog([${id}])`, "", "folder") : ""}
            ${btn("Ver no Quadro Investigativo", `showBoard(${id})`, "", "map")}
            ${btn("Agendar Compromisso", `editTask(null,${id})`, "", "calendarPlus")}
            ${btn("Editar Responsável", `ownerDialog(${id})`, "", "pessoa")}
            ${btn("Simular Honorários", `calc(${id})`, "", "calc")}
            ${watchAction(c, "")}
            ${btn("Ficha e Serviços do Processo", `location.assign(processUrl(${id}))`, "", "open")}
        </div>
        <footer>${btn("Abrir Trilha", `showCase(${id})`, "grande bp", "timeline")}</footer>`,
    );
}
function ownerDialog(id) {
    const c = cases[id];
    pop(
        "Responsável pelo Processo",
        `<h3>${esc(c.caption)}</h3><form class="stack" onsubmit="event.preventDefault();assignOwner(${id},Number(this.owner.value))">${label(
            "Advogado",
            select(
                "owner",
                people.map((p, j) => [j, p]),
                c.lawyer,
            ),
        )}<small>Compromissos já criados mantêm seus responsáveis.</small>${actions("Salvar Responsável")}</form>`,
        "registrar",
    );
}

const folderBy = (id) => directories.find((f) => f.id === id);
const folderTitle = (id) => folderBy(id)?.name || "Sem Pasta";
const fIcon = (f) => `<span class="folderSymbol f${f?.color ?? 4}">${i(f ? "folder" : "doc")}</span>`;
function folderForm(id = 0, ids = []) {
    const f = folderBy(id);
    pop(
        f ? "Editar Pasta" : "Nova Pasta",
        `<form class="stack" onsubmit="event.preventDefault();saveFolder(this,${id},[${ids}])">
 ${label("Nome da Pasta", `<input autofocus required maxlength="120" name="folderName" oninput="this.setCustomValidity('')" placeholder="Ex. Clientes de São Paulo" value="${esc(f?.name || "")}">`)}
 <fieldset><legend>Cor</legend><div class="flex folderColors">${["Azul", "Roxa", "Verde", "Laranja", "Cinza"].map((name, k) => `<label title="${name}"><input type="radio" aria-label="${name}" value="${k}" name="tone" ${k === (f?.color ?? 0) ? "checked" : ""}>${fIcon({ color: k })}</label>`).join("")}</div></fieldset>
 ${ids.length ? `<p>${count(ids.length, "processo será movido", "processos serão movidos")} para a nova pasta.</p>` : ""}
 ${f ? btn("Excluir Pasta", `confirmFolder(${id})`, "quiet", "trash") : ""}
 ${actions(f ? "Salvar" : "Criar Pasta")}</form>`,
        f ? "registrar" : "comecar",
    );
}
function confirmFolder(id) {
    pop(
        "Excluir Pasta?",
        `<p>Os processos de <b>${esc(folderTitle(id))}</b> mantêm seus outros vínculos, monitoramentos, prazos e anotações. Quem ficar sem pasta aparece em Sem Pasta.</p>${confirmarAcao("Excluir Pasta", `removeFolder(${id})`, true)}`,
        "registrar",
    );
}
function moveDialog(ids) {
    const dest = [{ id: 0, name: "Sem Pasta" }, ...directories];
    pop(
        ids.length === 1 ? "Mover Processo" : "Mover Processos",
        `<p>${ids.length === 1 ? esc(cases[ids[0]].caption) : count(ids.length, "selecionado", "selecionados")}</p>
 ${ids.some((k) => cases[k].folders.length > 1) && !folderFrom() ? "<small>Os processos em várias pastas manterão esses vínculos ao entrar em outra.</small>" : ""}<div class="modoLista">${dest.map((f) => btn(fIcon(folderBy(f.id)) + `<span class="grow wraptext">${esc(f.name)}</span>` + (ids.every((j) => inFolder(cases[j], f.id)) ? i("check") : ""), `moveCases([${ids}],${f.id})`, "summaryLink")).join("")}</div>
 <footer>${btn("Nova Pasta", `folderForm(0,[${ids}])`, "grande bp", "plus")}</footer>`,
        "registrar",
    );
}
// Pasta e pessoa são um recorte só da carteira. A troca limpa a busca e os filtros, e a espera
// desenha a carteira inteira com o recorte novo marcado, não só as linhas.
function selectGroup(folder, person) {
    Object.assign(view, {
        folder,
        person,
        selection: [],
        pageCases: 0,
        filter: {},
        query: "",
        fav: false,
        sourceKind: "",
    });
    trocaDeGrupo = true;
    refresh(true);
}
const selectFolder = (folder) => selectGroup(folder, "");
const selectPerson = (person) => selectGroup(-1, person);
// No celular, o seletor único guarda pastas, pessoas e o atalho para a lista completa.
function pickGroup(el) {
    const value = el.value;
    if (value === "todas") {
        el.value = groupValue();
        return peopleUI();
    }
    if (value.startsWith("p:")) selectPerson(value.slice(2));
    else selectFolder(+value);
}
const groupValue = () => (view.person ? "p:" + view.person : String(view.folder ?? -1));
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
// Quantas pastas e pessoas a carteira mostrou por último. A primeira espera da próxima
// abertura reserva as mesmas linhas, e o seletor não salta quando a meta chega.
const formaCarteira = (() => {
    try { return JSON.parse(sessionStorage.getItem("od-estudio-carteira:" + location.pathname)) || {}; } catch { return {}; }
})();
function guardarCarteira(set) {
    Object.assign(formaCarteira, {
        pastas: directories.length,
        pessoas: Math.min(set.people.length, PESSOAS_VISIVEIS),
        todas: set.people.length > PESSOAS_VISIVEIS,
    });
    try { sessionStorage.setItem("od-estudio-carteira:" + location.pathname, JSON.stringify(formaCarteira)); } catch {}
}
const PESSOAS_VISIVEIS = 8;
// Sem documento não há como dizer se é pessoa ou empresa: a marca fica neutra.
const personMark = (p) => identidadeEstudio.avatar(p.type || "", "personMark") || `<span class="folderSymbol">${i("identidade")}</span>`;
const personTitle = (p) => (p.key === "nenhuma" ? "Sem Pessoa" : tituloEstudio(p.name));
// Toda pessoa ocupa duas linhas, com ou sem documento: a lista e a espera têm a mesma altura.
function personLink(p) {
    const doc = `<small>${esc(p.doc || "Sem documento")}</small>`;
    return `<button class="folderLink personLink ${view.person === p.key ? "current" : ""}" onclick="selectPerson('${esc(p.key)}')" title="${esc([personTitle(p), p.doc, count(p.total, "processo", "processos")].filter(Boolean).join(", "))}">
        ${personMark(p)}<span class="grow folderName"><span>${esc(personTitle(p))}</span>${doc}</span><small>${p.total}</small></button>`;
}
// Uma linha de pessoa na espera: marca, nome, documento e contagem. É o mesmo botão da lista,
// inerte, e cada barra leva um espaço sem largura para ocupar a altura da linha de texto.
const textoPendente = (largura) => `${esProcessos.barra(largura)}&#8203;`;
const personPending = () => `<button type="button" class="folderLink personLink" aria-hidden="true" tabindex="-1" inert>${esProcessos.caixa(24, 24, 7)}<span class="grow folderName"><span>${textoPendente("78%")}</span><small>${textoPendente("58%")}</small></span><small>${textoPendente(14)}</small></button>`;
function peopleSection(set) {
    if (!set.people) {
        const n = formaCarteira.pessoas || 0;
        return `<div class="peoplePane"><div class="between fhead"><b>Pessoas</b></div>
            <div class="peopleList">${esProcessos.repetir(n, personPending)}</div>
            ${formaCarteira.todas ? `<button type="button" class="textBtn morePeople" aria-hidden="true" tabindex="-1" inert>${i("users")}<span>${textoPendente(86)}</span></button>` : ""}
            <button type="button" class="folderLink personLink" aria-hidden="true" tabindex="-1" inert><span class="folderSymbol">${i("users")}</span><span class="grow">Sem Pessoa</span><small>${textoPendente(14)}</small></button></div>`;
    }
    const visiveis = set.people.slice(0, PESSOAS_VISIVEIS);
    // A pessoa escolhida pela lista completa continua à vista, marcada.
    const escolhida = set.people.find((p) => p.key === view.person);
    if (escolhida && !visiveis.includes(escolhida)) visiveis.push(escolhida);
    const sem = { key: "nenhuma", name: "Sem Pessoa", total: set.unlinked };
    return `<div class="peoplePane"><div class="between fhead"><b>Pessoas</b></div>
        <div class="peopleList">${visiveis.map(personLink).join("")}</div>
        ${set.people.length > PESSOAS_VISIVEIS ? btn("Ver Todas (" + set.people.length + ")", "peopleUI()", "textBtn morePeople", "users") : ""}
        <button class="folderLink personLink ${view.person === "nenhuma" ? "current" : ""}" onclick="selectPerson('nenhuma')" title="Sem Pessoa, ${esc(count(sem.total, "processo sem cliente ou participante", "processos sem cliente ou participante"))}">
            <span class="folderSymbol">${i("users")}</span><span class="grow">Sem Pessoa</span><small>${sem.total}</small></button></div>`;
}
function groupSelect(set) {
    const opcao = (value, text) => `<option value="${esc(value)}" ${groupValue() === String(value) ? "selected" : ""}>${esc(text)}</option>`;
    const seguindo = set.tracked == null ? "" : ", " + set.tracked + " Seguindo";
    const pastas = [opcao(-1, "Todos, " + set.total + seguindo), opcao(0, "Sem Pasta, " + (set.loose ?? "")),
        ...directories.map((f) => opcao(f.id, f.name + ", " + f.total))];
    let pessoas = "";
    if (set.people) {
        const visiveis = set.people.slice(0, PESSOAS_VISIVEIS);
        const escolhida = set.people.find((p) => p.key === view.person);
        if (escolhida && !visiveis.includes(escolhida)) visiveis.push(escolhida);
        pessoas = `<optgroup label="Pessoas">${[
            ...visiveis.map((p) => opcao("p:" + p.key, [personTitle(p), p.doc, p.total].filter((v) => v != null).join(", "))),
            set.people.length > PESSOAS_VISIVEIS ? opcao("todas", "Ver Todas, " + set.people.length) : "",
            opcao("p:nenhuma", "Sem Pessoa, " + set.unlinked),
        ].join("")}</optgroup>`;
    }
    return `<select name="dir" aria-label="Pasta ou Pessoa" onchange="pickGroup(this)">${pastas.join("")}${pessoas}</select>`;
}
// A lista completa das pessoas da carteira, com filtro local. Os dados já vieram na meta.
function peopleUI() {
    const lista = portfolioMeta?.people || [];
    const el = pop(
        "Pessoas da Carteira",
        `<form class="stack" onsubmit="event.preventDefault()">
            ${label("Filtrar Pessoas", `<input type="search" name="people" maxlength="120" autofocus placeholder="Nome ou documento" oninput="filterPeople(this)">`)}
            <div class="modoLista peopleChoices">${lista.map((p) => btn(
                personMark(p) + `<span class="grow wraptext"><span>${esc(personTitle(p))}</span>${p.doc ? `<small>${esc(p.doc)}</small>` : ""}</span><small>${count(p.total, "processo", "processos")}</small>` + (view.person === p.key ? i("check") : ""),
                `closePop();selectPerson('${esc(p.key)}')`, "summaryLink",
            )).join("")}</div>
            <p class="empt" hidden>${i("users")}<span>Nenhuma pessoa encontrada.</span></p>
        </form>`,
        "registrar",
    );
    el.querySelectorAll(".peopleChoices button").forEach((b, j) => (b.dataset.busca = norm(personTitle(lista[j]) + (lista[j].doc || ""))));
}
function filterPeople(input) {
    const termo = norm(input.value);
    const botoes = all(".peopleChoices button");
    botoes.forEach((b) => (b.hidden = !!termo && !b.dataset.busca.includes(termo)));
    input.form.querySelector(".empt").hidden = botoes.some((b) => !b.hidden);
}
function folderSidebar(set) {
    const grupo = !view.person;
    const link = (id, title, glyph, amount, sub = "", tip = title) =>
        `<button class="folderLink ${grupo && view.folder === id ? "current" : ""}" onclick="selectFolder(${id})" title="${esc(tip)}" ${id >= 0 ? `ondragover="event.preventDefault();this.classList.add('dropHere')" ondragleave="this.classList.remove('dropHere')" ondrop="dropCases(event,${id})"` : ""}>${glyph}<span class="grow${sub ? " folderName" : ""}">${sub ? `<span>${esc(title)}</span>${sub}` : esc(title)}</span><small>${amount}</small></button>`;
    const conhecida = set.tracked != null;
    const seguindo = conhecida ? `<small>${set.tracked} Seguindo</small>` : `<small>${esProcessos.barra("64%", ".6em")}</small>`;
    const pastasPendentes = !directories.length && !set.people && formaCarteira.pastas
        ? esProcessos.repetir(formaCarteira.pastas, () => `<div class="folderRow" aria-hidden="true"><button type="button" class="folderLink" tabindex="-1" inert>${esProcessos.caixa(20, 20, 5)}<span class="grow">${textoPendente("70%")}</span><small>${textoPendente(14)}</small></button></div>`)
        : "";
    return `<aside class="surface folderPane">
 <div class="folderCompact">${groupSelect(set)}${view.folder > 0 && grupo ? ib("more", "Editar pasta", `folderForm(${view.folder})`) : ""}</div>
 ${link(-1, "Todos", i("layers"), set.total, seguindo, conhecida ? `Todos, ${count(set.total, "processo", "processos")}, ${set.tracked} Seguindo` : "Todos")}${link(0, "Sem Pasta", fIcon(), set.loose ?? esProcessos.barra(14))}
 <div class="folderScroll">
 <div class="between fhead"><b>Pastas</b>${ib("plus", "Criar pasta", "folderForm()")}</div>
 <div class="folderList">${pastasPendentes}${directories.map((f) => `<div class="folderRow">${link(f.id, f.name, fIcon(f), f.total)}${ib("more", "Editar pasta " + f.name, `folderForm(${f.id})`)}</div>`).join("")}</div>
 ${btn("Nova pasta", "folderForm()", "textBtn newF", "plus")}
 ${peopleSection(set)}
 </div>
 <small class="folderTip">Arraste os processos para uma pasta ou use as caixas de seleção.</small></aside>`;
}
const typesFor = (c) => unique(c.origins.map(originType));
function originButton(c) {
    const labels = typesFor(c).map((type) => {
        const extra = type === "OAB" && oabsOf(c).length > 1 ? " ×" + oabsOf(c).length : "";
        return `<span>${i(originIcon(type))}${esc(type)}${extra}</span>`;
    });
    return `<button class="caseOrigins" title="${esc(sourcesOf(c).join(", "))}" onclick="originDialog(${c.id})">${labels.join("")}</button>`;
}
function originLabel(c, k) {
    const type = originType(k);
    const icon = type === "OAB" ? oabMark() : i(originIcon(type));
    const prefix = c.linked.includes(k) ? "Vigilância vinculada a " : "";
    return `<span class="originLabel">${icon}<span>${prefix}${esc(sourceName(k))}</span></span>`;
}
function originDialog(ci) {
    const c = cases[ci];
    pop(
        "Origens do Processo",
        `<div><small>Processo ${esc(c.cnj)}</small><h3>${esc(c.caption)}</h3></div><div class="stack gap8">${c.origins
            .map((k) => {
                const s = src[k];
                return `<div class="between inset"><div class="wraptext"><b>${originLabel(c, k)}</b><small>${s ? esc(tituloEstudio(s.owner) || coberturaOrigem(s)) : k === "Nome" ? "Correspondência por nome. Confira a identidade da parte." : k === "CNJ" ? "Identificado pelo número do processo" : "Documento da Parte Vinculada"}</small></div>${s ? chip(s.on ? "Ativo" : s.ended ? "Encerrado" : "Pausado", s.on ? "teal" : "amber") : ""}</div>`;
            })
            .join("")}</div>
 <div class="between"><b>Acompanhamento Individual</b>${statusChip(c)}</div><footer>${btn("OAB e Alertas", "visit('sources')", "grande bp", "bell")}</footer>`,
    );
}

// Trilha completa e abas compartilhadas com o quadro
const caseTabs = ["Trilha", "Documentos", "Anotações", "Prazos", "Dados"];
const tabKeys = ["trail", "docs", "notes", "dates", "meta"];
function detailTabs(c, active) {
    const d = details.get(c.id);
    const totals = [0, pageState.get(c.id)?.total, d?.noteTotal, d?.openTotal, 0];
    return `<div class="detailTabs">${caseTabs
        .map((k, j) => btn(
            k + (totals[j] ? countLabel(totals[j]) : ""),
            `view.tab='${tabKeys[j]}';view.event=null;refresh(true)`,
            active === tabKeys[j] ? "selected" : "",
        )).join("")}</div>`;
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
 ${n.map((note) => (compact ? btn("Ver anotação", "drawDrawer('notes')", "textBtn", "note") : noteBlock(note, true))).join("")}
 <div class="flex trailActions">${btn(compact ? "Ler" : "Ler documento", `readDoc(${e.id})`, "textBtn", "doc")}
 ${expanded || st.length ? taskActions(e.ci, e.id, compact) : ib("calendarPlus", "Agendar prazo", `editTask(null,${e.ci},${e.id})`)}
 ${compact ? ib("note", "Anotar ato", `noteEditor(${e.ci},${e.id})`) : btn("Anotar", `noteEditor(${e.ci},${e.id})`, "quiet", "note")}</div>
 </div></section>`;
}
function timeline(c, compact = false) {
    const rows = pageEvents(c.id);
    return `${
        compact
            ? ""
            : `<div class="flex trailTools">${quickFind("history", "Buscar na trilha", view.historyQuery, "view.historyQuery=this.value;view.event=null;view.pageEvents=1;filterSoon()")}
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
     "view.trailFilter=this.value;view.event=null;view.pageEvents=1;refresh()",
     "Tipo de Ato",
 )}
 ${ib("sort", view.older ? "Mais recentes primeiro" : "Mais antigos primeiro", "view.older=!view.older;view.pageEvents=1;refresh()", "secondary")}</div>`
    }
 <div class="eventTrail ${compact ? "shortTrail" : ""}">${rows.map((e, j) => timelineBlock(e, j === 0, compact)).join("") || empty("Nenhum ato nesta seleção.", "view.trailFilter='';view.historyQuery='';refresh()", "Limpar filtros")}${eventControls(c.id)}</div>`;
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
                pageEvents(ci)
                    .map(
                        (e) =>
                            `<button class="documentLink" onclick="readDoc(${e.id})">${ico("doc")}<span class="grow">${esc(e.title)}<small>${short(e.date)} ${e.date.slice(0, 4)}, ${esc(e.source)}</small></span>${i("arrow")}</button>`,
                    )
                    .join("") || empty("Ainda não há documentos disponíveis.")
            }${eventControls(ci)}</div></div>`;
        case "notes":
            return `<div class="stack">${head("Anotações", btn("Nova anotação", `noteEditor(${ci})`, "primary", "plus"))}${ns.map((n) => noteBlock(n)).join("") || empty("Registre uma observação sobre o processo ou anote um ato da trilha.", "", "", "note")}${pager("pageNotes", details.get(ci)?.notePages)}</div>`;
        case "dates": {
            const done = processTasks(ci).filter((t) => t.done).sort((a, b) => compareTime(b, a));
            return `<div class="stack">${head("Prazos e agenda", btn("Novo", `editTask(null,${ci})`, "primary", "plus"))}${
                forCase(ci)
                    .map((t) => dayTask(t, { shortTitle: true, showDate: true }))
                    .join("") || (details.get(ci)?.openTotal ? "" : empty("Sem compromissos em aberto.", "", "", "calendar"))
            }${done.length ? "<h3>Concluídos</h3>" + done.map((t) => dayTask(t, { shortTitle: true, showDate: true })).join("") : ""}${pager("pageTasks", details.get(ci)?.taskPages)}</div>`;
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
            "Anotações " + countLabel(details.get(ci)?.noteTotal || 0),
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
            ? `<button class="caseNext" onclick="taskCard(${next.id})">${chip(relative(next.date) + (next.time ? ", " + next.time : ""), kindColor[next.kind], kindIcon[next.kind])}<b>${esc(next.title)}</b><small>${esc(people[next.owner])}</small></button>`
            : btn("Agendar compromisso", `editTask(null,${ci})`, "textBtn", "calendar"),
    );
    const summary = box(
        head("Ficha do Processo", btn("Ver dados", "view.tab='meta';refresh(true)", "textBtn")),
        `<div class="stack gap12"><div class="metaRow"><span>Cliente</span><b>${esc(clientLabel(c.client))}</b></div><div class="metaRow"><span>Valor</span><b>${cash(c.value)}</b></div><div class="metaRow"><span>Responsável</span><b>${esc(people[c.lawyer])}</b></div>${statusInfo(c)}</div>`,
    );
    return `<div class="stack sideCase">${tab === "notes" ? "" : blockNotes}${tab === "dates" ? "" : blockNext}${tab === "meta" ? "" : summary}</div>`;
}
function detalhesPendentes(ci, tab) {
    const { caixa, barra, repetir, linha } = esProcessos;
    const titulos = { docs: "Documentos do Processo", notes: "Anotações", dates: "Prazos e agenda" };
    const n = { notes: details.get(ci)?.notes?.length, dates: details.get(ci)?.tasks?.length,
        meta: 6, trail: pageState.get(ci)?.ids.length, docs: pageState.get(ci)?.ids.length }[tab];
    const item = j => linha((tab === "meta" ? "" : caixa(tab === "trail" ? 30 : 38))
        + `<span class="es-texto">${barra(tab === "meta" ? "33%" : j % 2 ? "78%" : "91%")}${barra("63%", 9)}</span>`, "pad");
    return `<div class="stack">${titulos[tab] ? head(titulos[tab]) : ""}${repetir(n || (["trail", "docs"].includes(tab) ? 100 : 20), item)}</div>`;
}
function detailView(espera) {
    const c = cases[view.id],
        tab = view.tab || "trail";
    if (espera) return `<div class="stack detailWrap">
        <section class="caseTop stack">${esProcessos.barra("52%", 22)}${esProcessos.barra(230)}${esProcessos.barra("70%")}</section>
        ${detailTabs({ id: view.id }, tab)}
        <div class="detailGrid"><div class="surface pad casePane">${detalhesPendentes(view.id, tab)}</div>
        <div class="stack sideCase">${box(head("Anotações"), esProcessos.barra("82%"))}${box(head("Próximo compromisso"), esProcessos.barra("63%"))}</div></div>
    </div>`;
    return `<div class="stack detailWrap"><div class="flex tight detailActions">${ib("open", "Ficha e Serviços do Processo", `location.assign(processUrl(${c.id}))`, "secondary")}${caseStar(c)}${ib("more", "Opções do Processo", `caseActions(${c.id})`, "secondary")}</div>
 <section class="caseTop between">
 <div class="stack gap8"><div class="flex"><h1>${esc(c.caption)}</h1>${statusChip(c)}</div>
 <div class="flex tight">${courtMark(c)}<b>${esc(c.court)}</b><span class="cnj">${esc(c.cnj)}</span>${ib("copiar", "Copiar número", `copyText(cases[${c.id}].cnj)`)}</div>
 <p>${esc(c.type)}, ${esc(c.unit)}</p></div>
 <div class="flex">${btn("Ver no quadro", `showBoard(${c.id})`, "secondary", "map")}${!tracked(c) ? watchAction(c, "primary") : btn("Nova anotação", `noteEditor(${c.id})`, "primary", "note")}</div></section>
 ${c.gap ? '<div class="inset">Este processo pode ter movimentações ausentes. Confira o histórico no tribunal.</div>' : ""}${detailTabs(c, tab)}<div class="detailGrid"><div class="surface pad casePane">${detailContent(c, tab)}</div>${caseSide(c, tab)}</div></div>`;
}
