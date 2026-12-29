"use strict";

// Agenda mensal e semanal
async function changeDay(date, focus = false) {
    view.day = date;
    view.pageAgenda = 0;
    view.pageList = 0;
    view.pageWeek = 1;
    await refresh();
    if (focus && smallScreen.matches)
        $("#dayDetail")?.scrollIntoView({ block: "nearest", behavior: "smooth" });
}
function showMode(mode) {
    view.layout = mode;
    view.pageAgenda = view.pageList = 0;
    view.pageWeek = 1;
    refresh(true);
}
function goMonth(dir) {
    changeDay(monthShift(view.day, dir));
}
function monthsDay(d) {
    return cap(mn(d)) + " " + d.slice(0, 4);
}
function visibleTasks() {
    return taskRows(currentAgenda.tasks.map((t) => t.id));
}
function calendarCell(d, espera) {
    if (espera) return `<div class="cell" aria-hidden="true">${esProcessos.barra(18, 11)}</div>`;
    const current = d.slice(0, 7) === view.day.slice(0, 7),
        isToday = d === TODAY,
        chosen = d === view.day;
    const entry = currentAgenda.days[d] || { cells: [], dots: [], total: 0 };
    const items = taskRows(entry.cells);
    return `<div class="cell ${current ? "" : "other"} ${isToday ? "todayCell" : ""} ${chosen ? "chosenDay" : ""}" ondragover="event.preventDefault();this.classList.add('hoverDay')" ondragleave="if(!this.contains(event.relatedTarget))this.classList.remove('hoverDay')" ondrop="dropOn(event,'${d}')" onclick="changeDay('${d}',true)">
 <button class="cellNum" title="${fullDate(d)}, ${count(entry.total, "compromisso", "compromissos")}" aria-label="${fullDate(d)}" aria-pressed="${chosen}">${Number(d.slice(-2))}</button>
 ${items
     .slice(0, 2)
     .map(
         (t) =>
             `<button ${t.done || t.auto ? "" : 'draggable="true"'} ondragstart="dragTask(event,${t.id})" onclick="event.stopPropagation();taskCard(${t.id})" title="${t.time ? t.time + ", " : ""}${esc(t.title)}, ${esc(cases[t.ci].caption)}" class="appointment cat${t.kind} ${t.done ? "finished" : ""}"><span>${t.time || "Sem hora"}</span> ${esc((cases[t.ci].a || cases[t.ci].caption).split(" ")[0])}</button>`,
     )
     .join("")}
 ${entry.total > 1 ? `<span class="plusTasks" data-total="${entry.total}" data-plus="+${entry.total - 1}">${entry.total > 2 ? "+" + (entry.total - 2) : ""}</span>` : ""}
 <span class="dots">${entry.dots
     .slice(0, 3)
     .map((kind) => `<i class="cat${kind}"></i>`)
     .join("")}</span></div>`;
}
function calendarGrid(day, espera) {
    const first = day.slice(0, 7) + "-01",
        start = shift(first, -((dateOf(first).getDay() + 6) % 7));
    const num = Math.round((dateOf(monthShift(first, 1)) - dateOf(start)) / 86400000);
    return `<div class="stack"><div class="surface calendarBox">
 <div class="calendarHead between"><h2>${monthsDay(day)}</h2><div class="flex tight">${ib("prev", "Mês Anterior", "goMonth(-1)")}${btn("Hoje", "changeDay(TODAY)", "secondary")}${ib("arrow", "Próximo Mês", "goMonth(1)")}</div></div>
 <div class="calendarGrid" style="--weeks:${Math.ceil(num / 7)}">${["Seg", "Ter", "Qua", "Qui", "Sex", "Sáb", "Dom"].map((s) => `<div class="weekTitle">${s}</div>`).join("")}
 ${Array.from({ length: Math.ceil(num / 7) * 7 }, (_, j) => calendarCell(shift(start, j), espera)).join("")}</div></div>
 <div class="between"><div class="flex calendarLegend">${categories.map((s, k) => `<span class="cat${k}">${s}</span>`).join("")}</div><small class="desktopOnly">Arraste um compromisso para remarcar.</small></div></div>`;
}
function calendarView(espera) {
    const day = (view.day ??= TODAY),
        list = espera ? [] : visibleTasks(),
        layout = view.layout || "month";
    return `<div class="stack calendarPage layout-${layout}">
 ${titleBar("Prazos e agenda", "Datas do tribunal indicam início de prazo. Confira os vencimentos.", btn("Novo Compromisso", "editTask()", "primary", "plus"))}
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
 ${layout === "week" ? weekView(day, espera) : layout === "list" ? calendarList(day, list, espera) : `<div class="agendaGrid">${calendarGrid(day, espera)}${agendaDay(day, espera)}</div>`}</div>`;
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
        "Remarcar Compromisso?",
        `<h3>${esc(t.title)}</h3><p>De ${fullDate(t.date)} para <b>${fullDate(d)}</b>, às ${t.time}.</p><small>O horário e o responsável serão mantidos.</small>${confirmarAcao("Remarcar", `moveTask(${t.id},'${d}')`)}`,
        "registrar",
    );
}
function weekView(day, espera) {
    const start = shift(day, -((dateOf(day).getDay() + 6) % 7)),
        end = shift(start, 6);
    const wk = Array.from({ length: 7 }, (_, idx) => shift(start, idx));
    const rows = espera ? [] : taskRows(currentAgenda.weekTasks);
    const title =
        (mn(start) === mn(end) ? start.slice(-2) : short(start)) + " a " + short(end) + " " + end.slice(0, 4);
    const groups = [
        ["Sem hora / até 12h", "00:00", "12:00"],
        ["12h às 16h", "12:00", "16:00"],
        ["Após as 16h", "16:00", "24:00"],
    ];
    return `<section class="surface weekView">
 <div class="calendarHead between"><div><h2>${title}</h2><small>${espera ? esProcessos.barra(145) : count(Object.values(currentAgenda.days).reduce((n, day) => n + day.open, 0), "compromisso em aberto", "compromissos em aberto")}</small></div>
 <div class="flex tight">${espera ? "" : pager("pageWeek", currentAgenda.weekPages)}${ib("prev", "Semana Anterior", `changeDay('${shift(day, -7)}')`)}${btn("Hoje", "changeDay(TODAY)", "secondary")}${ib("arrow", "Próxima Semana", `changeDay('${shift(day, 7)}')`)}</div></div>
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
 ${espera ? esProcessos.barra("70%") : rows
     .filter((t) => t.date === d && ((!t.time && lo === "00:00") || (t.time >= lo && t.time < hi)))
     .map(
         (t) =>
             `<button ${t.done || t.auto ? "" : 'draggable="true"'} ondragstart="dragTask(event,${t.id})" onclick="taskCard(${t.id})" class="weekItem cat${t.kind} ${t.done ? "finished" : ""}"><b>${t.time || "Sem hora"}</b><span>${esc(t.title)}</span><small>${esc(cases[t.ci].client)}</small></button>`,
     )
     .join("")}</div>`,
                 )
                 .join("")}</div>`,
     )
     .join("")}</div>
 <div class="weekPhone">${weekStrip(day, "changeDay", espera)}${agendaDay(day, espera)}</div></section><div class="between"><div class="flex calendarLegend">${categories.map((s, k) => `<span class="cat${k}">${s}</span>`).join("")}</div><small class="weekHint">Ao arrastar para outro dia, o horário é mantido.</small></div>`;
}

function calendarList(day, list, espera) {
    const rows = list.filter((t) => t.date.slice(0, 7) === day.slice(0, 7));
    return `<div class="surface scheduleListPanel"><div class="calendarHead between"><h2>${monthsDay(day)}</h2><div class="flex tight">${ib("prev", "Mês Anterior", "goMonth(-1)")}${btn("Hoje", "changeDay(TODAY)")}${ib("arrow", "Próximo Mês", "goMonth(1)")}</div></div>
 <div class="scheduleList">${espera ? compromissosPendentes(Math.min(currentAgenda?.tasks.length ?? capacities.pageList, capacities.pageList)) : rows.map((t) => `<div class="agendaListRow"><div><b>${short(t.date)}</b><small>${cap(dayOf(t.date))}</small></div>${dayTask(t)}${chip(categories[t.kind], kindColor[t.kind])}${btn("<span class=caseLinkTitle>" + esc(cases[t.ci].caption) + "</span>", `showCase(${t.ci})`, "textBtn", "timeline")}${t.auto ? ib("info", "Ver Data do Tribunal", `taskCard(${t.id})`) : ib("edit", "Editar ou Remarcar", `editTask(${t.id})`)}</div>`).join("") || empty("Nenhum Compromisso Neste Mês", "Crie um compromisso para organizar o mês.", { icone: "tarefa", acao: "editTask()", rotulo: "Novo Compromisso", cria: true })}</div><div class="pageControls" id="listPager"></div></div>`;
}
// Na espera, o mesmo controle de páginas, inerte: ele muda de altura com o toque.
function paginasPendentes(total) {
    if (!(total > capacities.pageAgenda)) return "";
    return paginacaoEstudio(1, Math.ceil(total / capacities.pageAgenda)).replace("<od-paginacao ", '<od-paginacao inert aria-hidden="true" ');
}
function agendaDay(d, espera) {
    const dados = currentAgenda || overview;
    const daily = espera ? [] : taskRows(dados.dayTasks);
    const upcoming = taskRows(dados.next);
    return `<div class="surface pad stack sideDay" id="dayDetail">
 <div class="between"><div><small>${cap(dayOf(d))}</small><h2>${fullDate(d)}</h2></div>${ib("plus", "Adicionar a Esta Data", `editTask(null,null,null,'${d}')`, "secondary")}</div>
 <div class="between agendaCounter"><small>${espera ? esProcessos.barra(84) : count(currentAgenda.days[d]?.open || 0, "pendente", "pendentes")}</small><div class="pageControls" id="schedulePager">${espera ? paginasPendentes(dados.total) : ""}</div></div>
 <div class="scheduleItems">${espera
     ? compromissosPendentes(Math.min(dados.dayTasks.length, capacities.pageAgenda))
     : daily.map((t) => dayTask(t, { compact: true })).join("") || empty("Dia Livre", "", { icone: "tarefa", acao: `editTask(null,null,null,'${d}')`, rotulo: "Novo Compromisso" })}</div>
 ${
     upcoming.length
         ? `<div class="upcomingDays stack gap8"><div class="between"><h3>Próximos dias</h3>${btn("Ir ao Próximo", `changeDay('${upcoming[0].date}')`, "textBtn")}</div>${espera ? compromissosPendentes(Math.min(2, upcoming.length)) : upcoming
               .slice(0, 2)
               .map((t) => dayTask(t, { compact: true, showDate: true }))
               .join("")}</div>`
         : ""
 }</div>`;
}
