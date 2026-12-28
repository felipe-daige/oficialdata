// Carregado na primeira abertura de uma ficha.
// Preserve o texto original para a cópia e para as chaves de agrupamento.
const textoFicha = (valor) => String(valor ?? "").replace(/\s*[·—]\s*/g, ", ");

function iniciais(nome) {
    const palavras = nome.match(/\p{L}+/gu) || [];
    const [primeira, segunda] = palavras.filter((p, i) => !i || !/^(da|das|de|do|dos|e)$/i.test(p));
    if (!primeira) return "";
    return (primeira[0] + (segunda?.[0] || primeira[1] || "")).toUpperCase();
}

function tipoTelefone(numero) {
    // Só classificar linhas brasileiras completas. Não completar números parciais.
    if (!/^(?:\+55)?[\d\s().-]+$/.test(numero)) return "";
    const nacional = numero.replace(/\D/g, "").replace(/^55(?=\d{10,11}$)/, "");
    const local = nacional.replace(/^[1-9]\d(?=\d{8,9}$)/, "");
    if (/^9\d{8}$/.test(local)) return "Celular";
    if (/^[2-5]\d{7}$/.test(local)) return "Fixo";
    return "";
}

function camposContato(tipo, no, valor) {
    if (tipo === "email") return [["E-mail", valor]];
    if (tipo === "telefone") return [["Número", valor], ["Tipo", tipoTelefone(valor)]];
    if (!no.logradouro?.trim()) return [["Endereço", textoFicha(valor)]];
    return [
        ["Logradouro", [no.logradouro, no.numero].filter(Boolean).join(", ")],
        ["Complemento", no.complemento],
        ["Bairro", no.bairro],
        ["Cidade", [no.cidade, no.uf].filter(Boolean).join("/")],
        ["CEP", String(no.cep ?? "").replace(/^(\d{5})(\d{3})$/, "$1-$2")],
    ];
}

export function createProfile({
    $, all, setHeader, api, toast, esc, escapeHtml, fmt, icon, start, src, normalizeText,
    kind, label, nodeDocument, nodeDocumentLine, nodeAvatar, contactActions, copyContact, catalogSheet,
    mark, dateKey, familyEdge, identityFields, identityValue, identityBadges, badge, resultBadge, entries, shortDate, shortSource,
    profileTrail, fieldKey, sourceKeys, agreement, parentRoles, offerAmount, contextoPerfil, consultarPessoa: abrirConsulta, abrirResultado,
    proximoPasso,
}) {
    let observer, reload, passo;
    function leave() {
        observer?.disconnect();
        passo?.abort();
        observer = reload = passo = null;
    }
    const { barra, caixa, linha, repetir, aguardar } = esqueletoEstudio;
    // Sem caso, sem a aba Resumo. Com dois ou mais, o seletor diz qual deles ela abre.
    const completarIcone = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h8l5 5v4"/><path d="M14 3v5h5"/><path d="M8 13h5M8 17h3"/><path d="M18 15v6M15 18h6"/></svg>';
    const abas = (casos = [], caso) => {
        const botoes = ["Ficha", "Quadro", "Origens", "Anotações"].map((t, i) => `<button class="odAba ${i ? "" : "on"}" ${i ? "" : 'aria-current="page"'} data-view="${i}" aria-pressed="${!i}">${icon(["list", "rede", "doc", "note"][i])}${t}</button>`);
        if (caso) botoes.splice(1, 0, `<a class="odAba" id="pfResumo" href="#resumo/${Number(caso.id)}">${icon("report")}Resumo</a>`);
        const seletor = casos.length > 1 ? `<div class="pfCaso"><label for="pfCaso">Caso</label>
            <select id="pfCaso">${casos.map(c => `<option value="${Number(c.id)}"${c === caso ? " selected" : ""}>${esc(tituloEstudio(c.nome || "Caso " + c.id))}</option>`).join("")}</select>
            <span id="pfCasoConta">${casos.indexOf(caso) + 1} de ${casos.length} casos</span></div>` : "";
        return `<nav class="odAbas" aria-label="Vistas da ficha">${botoes.join("")}</nav>${seletor}`;
    };
    const filtros = () => `<div class="vBar pfFilters" id="pfNav">
        <div class="odPilulas" role="group" aria-label="Mostrar na ficha">
            <span class="odPilulasRotulo">Mostrar</span>
            ${[["all", "Tudo"], ["results", "Com Resultado"], ["new", "Falta Consultar"]].map(([mode, texto]) =>
                `<button class="odPilula" data-mode="${mode}" aria-pressed="${mode === "all"}">${texto} <span aria-hidden="true"></span></button>`).join("")}
        </div>
        <label class="vFind">${icon("busca")}<input type="search" id="pfFind" placeholder="Buscar na ficha" aria-label="Buscar na ficha"></label>
        <button class="indexBtn" data-index aria-label="Ir para uma seção" aria-haspopup="dialog">${icon("list")}</button>
        <button type="button" id="pfSummaryConsult" class="odBotao" aria-haspopup="dialog">${icon("plus")}Nova Consulta</button></div>`;
    const indice = () => `<section><h3 class="vFlex">${icon("list")}Nesta Ficha</h3><p class="pfProgress">Consultas feitas por seção.</p><nav class="pfIndex"></nav></section>`;
    function categorias(pj) {
        return [
            ["pin", "Onde Encontrar"],
            pj ? ["empresa", "Cadastro da Empresa"] : ["pessoa", "Identidade e Dados Pessoais"],
            ["users", pj ? "Relacionamentos" : "Família e Relacionamentos"],
            ["empresa", "Empresas e Vínculos"], ["home", "Patrimônio e Ativos"],
            ["wallet", "Perfil Econômico"], ["wallet", "Dívidas e Restrições"],
            ["doc", "Regularidade Fiscal"], ["processo", "Processos Judiciais"], ["list", "Integridade e Sanções"],
        ].map(([glyph, title], i) => `<button ${i ? "" : 'aria-current="location"'}>${icon(glyph)}${title}${barra(22)}</button>`).join("");
    }
    function contato(glyph, title, larguras) {
        const campos = larguras.map(largura => `<div><dt>${barra("4em")}</dt><dd>${barra(largura)}</dd></div>`).join("");
        return `<div class="pfRow">
            <div class="pfLabel"><span class="symbol">${icon(glyph)}</span>${title}</div>
            <div class="pfData"><div class="pfItem"><div class="pfContact">
                <div class="pfContactData">
                    <dl class="pfFields">${campos}</dl>
                    <div class="pfCredits">${caixa(34, 24)}${barra(34)}${barra(154)}</div>
                </div>
                <div class="pfTools">${caixa(32, 32)}${caixa(114, 36)}</div>
            </div></div>${glyph === "pin" ? `<div class="es-quod">${barra(130)}</div>` : ""}</div>
        </div>`;
    }
    const esperaCaso = () => `<div class="pfCaso" aria-hidden="true">${barra(38)}${caixa("min(14em, 60%)", 44, 8)}${barra(96)}</div>`;
    function opening(el, casos = []) {
        el.innerHTML = `<div id="pfV4" class="es-ficha"><div class="vMain">
            <article class="vHero"><div class="vFlex">
                <span class="vAvatar" aria-hidden="true">${caixa("100%", "100%", "inherit")}</span>
                <div class="es-identidade">
                    <small class="pfKicker">${barra(92)}</small>
                    <div class="pfName"><h1>${barra("10em")}</h1></div>
                    <div class="vDocument">${barra(148)}${caixa(32)}<small>${barra(53)}</small></div>
                </div>
                <span class="pfCompletar" aria-hidden="true">${caixa("100%", 44, 12)}</span>
                <div class="vOptions">${caixa(40, 40, 9)}</div>
            </div>
            <div class="pfSummary"><div class="pfSignals">${caixa(112, 44, 9)}${caixa(160, 44, 9)}</div>
            <div class="pfMeter"><span>${barra(144)}${barra(64)}</span><progress value="0" aria-hidden="true"></progress><small>${barra(180)}</small></div></div>
            ${abas()}
            ${casos.length > 1 ? esperaCaso() : ""}</article>
            <div id="profileWait">${filtros()}
                <div class="vLayout profile"><div class="pfPaper">
                    <article class="pfSection vSheet" data-kind="pin">
                        <div class="vHeading"><span class="pfBlockIcon">${icon("pin")}</span><h2>Onde Encontrar</h2><span class="pfSectionCount">${barra(42)}</span><button type="button" class="plain" inert>${icon("clock")} Histórico</button><button type="button" class="pfCategoria odBotao" disabled>${completarIcone}Completar</button></div>
                        ${contato("pin", "Endereços", ["12em", "5em", "7em", "8em", "6em"])}
                        ${contato("telefone", "Telefones", ["8em", "4em"])}
                        ${contato("email", "E-mails", ["15em"])}
                    </article>
                </div><aside>${indice()}</aside></div>
            </div>
        </div></div>`;
        el.querySelector(".pfIndex").innerHTML = categorias(false);
        el.querySelectorAll("button, input").forEach(c => c.inert = true);
    }
    function identify(el, { p, dados, casos = [] }) {
        const hero = el.querySelector(".vHero");
        const reserva = hero.querySelector(".pfCaso");
        if (casos.length > 1 && !reserva) hero.insertAdjacentHTML("beforeend", esperaCaso());
        else if (casos.length < 2) reserva?.remove();
        const pj = identidadeEstudio.tipo(p.tipo_pessoa, p.documento) === "PJ";
        el.querySelector(".es-identidade").dataset.pronta = "";
        el.querySelector(".pfKicker").textContent = pj ? "Pessoa Jurídica" : "Pessoa Física";
        el.querySelector("h1").textContent = nomeEstudio(p.nome || dados.resumo?.nome || fmt(p.documento), p.documento || p.tipo_pessoa);
        el.querySelector(".vDocument").innerHTML = `<b>${pj ? "CNPJ" : "CPF"} ${esc(fmt(p.documento))}</b>${caixa(32)}` +
            (dados.resumo?.idade ? `<small>${esc(dados.resumo.idade)} anos</small>` : "");
        if (pj) el.querySelector(".pfIndex").innerHTML = categorias(true);
    }
    // O catálogo da ficha não é paginado. A primeira abertura reserva os dez grupos complementares.
    let totalAssuntos = 10;

    function filterProfile() {
        const search = $("#pfFind");
        if (!search) return;
        const compact = (v) => normalizeText(v).replace(/[\s().,/-]/g, "");
        const q = compact(search.value);
        const mode = $(".pfFilters [aria-pressed=true]").dataset.mode;
        for (const section of all(".pfSection:not(.pfOffers)")) {
            const title = section.querySelector("h2").textContent;
            for (const row of section.querySelectorAll(".pfRow")) {
                const group =
                    title + " " + row.querySelector(".pfLabel").textContent;
                if (row.hasAttribute("data-offer")) {
                    row.hidden =
                        mode === "results" ||
                        !compact(group + row.textContent).includes(q);
                    continue;
                }
                const inlineAction = row.querySelector(".pfRowActions [data-check]");
                if (inlineAction) {
                    const matches = compact(group + " " + inlineAction.textContent).includes(q);
                    inlineAction.hidden = !matches || (mode === "results" && !inlineAction.hasAttribute("data-completed"));
                    if (mode === "new") {
                        for (const item of row.querySelectorAll(".pfItem, .pfMore")) item.hidden = true;
                        row.hidden = inlineAction.hidden;
                        continue;
                    }
                }
                if (q) {
                    for (const item of row.querySelectorAll(".pfItem"))
                        item.hidden = !compact(
                            group + " " + item.textContent,
                        ).includes(q);
                    const more = row.querySelector(".pfMore");
                    if (more) more.hidden = true;
                }
                row.hidden =
                    mode === "new" ||
                    !row.querySelector('.pfItem:not([hidden]), .pfRowActions [data-check]:not([hidden])');
            }
            section.hidden = !section.querySelector(".pfRow:not([hidden])");
        }
        const offline = $(".pfOffline");
        if (offline) {
            const rows = [...offline.querySelectorAll(".pfRow")];
            for (const row of rows) row.hidden = mode === "results" || !compact(row.textContent).includes(q);
            const n = rows.filter(row => !row.hidden).length;
            offline.hidden = !n;
            offline.querySelector("b").textContent = n === 1 ? "1 Fonte Fora do Ar Agora" : n + " Fontes Fora do Ar Agora";
            if (q) offline.open = !!n;
        }
        const extra = $(".pfOffers");
        const explore = $("#pfExplore");
        explore.closest("label").hidden = !!q || (!!extra.dataset.loaded && !$(".pfTopic"));
        const local = q ? "" : compact(explore.value);
        let matches = 0;
        for (const group of all(".pfTopic")) {
            let count = 0;
            const heading = group.querySelector("strong").textContent;
            for (const item of group.querySelectorAll(".pfOffer")) {
                const text = compact(heading + " " + item.textContent);
                const match = text.includes(q) && text.includes(local);
                if (match) count++;
                item.hidden = !match || (count > 5 && !group.hasAttribute("data-expanded"));
            }
            group.hidden = !count;
            group.querySelector("b").textContent = count;
            const more = group.querySelector("button.plain");
            more.hidden = count <= 5;
            more.textContent = group.hasAttribute("data-expanded") ? "Mostrar Menos" : `Ver Mais ${count - 5}`;
            if (q || local) group.open = !!count;
            else if (group.dataset.searching) group.open = false;
            group.dataset.searching = q || local ? "1" : "";
            matches += count;
        }
        const empty = $("#pfExtraEmpty");
        empty.hidden = matches > 0 || !extra.dataset.loaded;
        empty.textContent = local ? "Nenhuma fonte encontrada. Tente outro termo." : "Não há outras fontes disponíveis para esta ficha.";
        $("#pfExtraCount").textContent = matches ? matches + (matches === 1 ? " fonte" : " fontes") : "";
        extra.hidden = mode === "results" || (!!q && !matches);

        $("#pfEmpty").hidden = !!$(
            ".pfSection:not([hidden]), .pfOffers:not([hidden]), .pfOffline:not([hidden])",
        );
    }
    function profileNav() {
        const nav = $("#pfNav"),
            content = $("#content");
        const sections = all(".pfSection, .pfOffers");
        const targets = [];
        const sectionsByButton = new Map();
        const menu = $(".pfIndex");
        menu.replaceChildren();
        for (const section of sections) {
            const rows = [...section.querySelectorAll(".pfRow")];
            if (!rows.length && !section.classList.contains("pfOffers")) continue;
            const title = section.querySelector("h2").textContent;
            const b = document.createElement("button");
            const total = section.querySelectorAll("[data-preset]").length;
            const done = section.querySelectorAll("[data-completed]").length;
            const nome = {
                "Empresas e Vínculos Societários": "Empresas e Vínculos",
                "Regularidade Fiscal e Trabalhista": "Regularidade Fiscal",
            }[title] || title;
            b.title = total ? `${done} de ${total} consultas concluídas, incluindo indisponíveis no total` : title;
            b.innerHTML =
                icon(section.dataset.kind) + esc(nome) +
                (total ? `<span class="${done === total ? "pfComplete" : ""}">${done}/${total}</span>` : "");
            sectionsByButton.set(b, section);
            b.onclick = () => jump(section);
            menu.append(b);
            if (rows.some((r) => r.querySelector(".pfContact")))
                targets.push(...rows);
            else targets.push(section);
        }
        function jump(target) {
            if (target.closest("[hidden]")) $("#pfClear").click();
            content.scrollTop +=
                target.getBoundingClientRect().top -
                content.getBoundingClientRect().top -
                nav.offsetHeight -
                12;
        }
        nav.querySelector("[data-index]").onclick = (evento) => {
            const lista = document.createElement("nav");
            lista.className = "modoEstudio modoLista";
            lista.setAttribute("aria-label", "Nesta Ficha");
            lista.innerHTML = targets.map((t, i) =>
                `<button type="button" class="jumpTo" data-jump="${i}">${icon(t.dataset.kind || "doc")}
                 ${esc(t.querySelector("h2,.pfLabel").textContent)}${icon("arrow")}</button>`,
            ).join("");
            lista.onclick = e => {
                const b = e.target.closest("[data-jump]");
                if (!b) return;
                EstudioGaveta.dispensar();
                jump(targets[Number(b.dataset.jump)]);
            };
            EstudioGaveta.abrir({
                tamanho: "menor", titulo: "Nesta Ficha", selo: estudioModos.selo("list"),
                corpo: lista, origem: evento.currentTarget,
            });
        };
        const highlight = () => {
            const y = nav.getBoundingClientRect().bottom + 48;
            const atBottom = content.scrollHeight - content.scrollTop - content.clientHeight <= 2;
            const current =
                sections
                    .filter(
                        (s) => !s.hidden && (atBottom || s.getBoundingClientRect().top <= y),
                    )
                    .at(-1) || sections.find((s) => !s.hidden);
            for (const [button, section] of sectionsByButton) {
                if (section === current) button.setAttribute("aria-current", "location");
                else button.removeAttribute("aria-current");
            }
        };
        content.onscroll = highlight;
        highlight();
    }
    function profileLimits() {
        for (const row of all(".pfRow")) {
            // Linha só com o link (fonte fora do ar no bloco Fora do Ar) não tem o que recolher.
            if (row.hasAttribute("data-offer") || !row.querySelector(".pfData")) continue;
            const items = [...row.querySelectorAll(".pfItem")];
            const contact = !!row.querySelector(".pfContact");
            const limit = contact ? 1 : Number(row.dataset.limit);
            let button = row.querySelector(".pfMore");
            if (items.length <= limit) {
                items.forEach((el) => (el.hidden = false));
                if (button) button.hidden = true;
                continue;
            }
            if (!button) {
                button = document.createElement("button");
                button.className = "link pfMore";
                const actions = row.querySelector(".pfRowActions");
                if (actions) actions.prepend(button);
                else row.querySelector(".pfData").insertBefore(button, row.querySelector(".pfProximo"));
            }
            button.hidden = false;
            const update = (expanded) => {
                items.forEach((el, i) => (el.hidden = i >= limit && !expanded));
                button.setAttribute("aria-expanded", String(expanded));
                const more = `Ver Mais ${items.length - limit}`;
                button.innerHTML = `${expanded ? "Mostrar Menos" : more}${icon("arrow")}`;
            };
            update(button.getAttribute("aria-expanded") === "true");
            button.onclick = () => {
                const expand = button.getAttribute("aria-expanded") !== "true";
                update(expand);
                if (!expand) row.scrollIntoView({ block: "nearest" });
            };
        }
        filterProfile();
    }
    function dataOrigem(iso) {
        if (!iso) return "Data Não Registrada";
        return new Date(iso).toLocaleDateString("pt-BR", { timeZone: "America/Sao_Paulo" });
    }
    function procedencia(d) {
        if (!d) return "";
        const campo = (rotulo, html) => `<div><dt>${rotulo}</dt><dd>${html}</dd></div>`;
        const campos = [];
        if (d.tipo === "consulta") {
            campos.push(campo("Primeira Consulta", esc(dataOrigem(d.primeira))), campo("Última Consulta", esc(dataOrigem(d.em))));
        } else if (d.tipo === "alvo") {
            campos.push(campo("Caso", d.caso ? `<a class="odLink" href="#resumo/${Number(d.caso.id)}">${esc(tituloEstudio(d.caso.nome || "Abrir Caso"))}</a>` : "Caso Não Informado"));
        }
        if (d.partida) {
            const nome = d.partida.nome ? nomeEstudio(d.partida.nome, d.partida.documento) : fmt(d.partida.documento);
            campos.push(campo("Achada em", `<a class="odLink" href="#perfil/${Number(d.partida.id)}">${esc(nome)}</a>`),
                campo("Vínculo", esc(d.vinculo)));
            if (d.tipo === "origem") campos.push(campo("Fonte", esc(src(d.fonte, true))));
        } else if (d.tipo === "origem") campos.push(campo("Achada em", "Origem Não Registrada"));
        if (d.tipo !== "consulta") campos.push(campo("Data", esc(dataOrigem(d.em))));
        const outras = Number(d.outras), total = Number(d.total);
        const texto = outras ? "Mais " + outras + (outras === 1 ? " Pessoa" : " Pessoas") : total > 1 ? "Ver as " + total + " Origens" : "";
        return `<section class="pfProcedencia">
            <header><h2>${icon("rede")}${esc(d.titulo)}</h2>
                ${texto ? `<button class="odLink" type="button" id="pfVerOrigens">${texto}</button>` : ""}</header>
            <dl>${campos.join("")}</dl></section>`;
    }

    function profilePage(el, f, data, position, initialCatalog) {
        const { rede, pessoas, caso } = data,
            estado = data.estado || {},
            { p, dados: d } = f;
        const consultarPessoa = opcoes => abrirConsulta({
            pessoaId: p.id, casoId: caso, motivoCaso: caso ? data.finalidade_lgpd?.trim() : null, ...opcoes,
        });
        const nodes = new Map(rede.nos.map((n) => [n.id, n]));
        const root = nodes.get(rede.raiz) || {};
        const profileType = identidadeEstudio.tipo(p.tipo_pessoa || root.tipo_pessoa, p.documento);
        const pj = profileType === "PJ";
        const name =
            p.nome ||
            d.resumo?.nome ||
            root.rotulo ||
            (pj ? "Empresa" : "Pessoa");
        const displayName = nomeEstudio(name, profileType);
        const path = "/perfil/" + p.id,
            marks = { ...estado.marcas };
        const docType = pj ? "CNPJ" : "CPF";
        const titleDoc = docType + " " + fmt(p.documento);
        const initials = !pj && name !== "Pessoa" && iniciais(name);
        const avatar = initials ? esc(initials) : identidadeEstudio.icone(profileType);
        const groups = {
            home: [],
            telefone: [],
            email: [],
            family: [],
            company: [],
            others: [],
            law: [],
            asset: [],
        };
        const linksByNode = new Map();
        for (const e of rede.arestas) {
            for (const key of [e.de, e.para]) {
                if (!linksByNode.has(key)) linksByNode.set(key, []);
                linksByNode.get(key).push(e);
            }
        }
        const adjacent = (edge, key) =>
            nodes.get(edge.de === key ? edge.para : edge.de);
        for (const e of linksByNode.get(rede.raiz) || []) {
            const n = adjacent(e, rede.raiz);
            if (!n) continue;
            const k = kind(n);
            const group =
                n.estado === "bem"
                    ? "asset"
                    : n.estado === "processo"
                      ? "law"
                      : ["home", "telefone", "email"].includes(k)
                        ? k
                        : familyEdge(e)
                          ? "family"
                          : n.tipo_pessoa === "PJ" ||
                              /socio|societ|administrador/.test(e.vinculo)
                            ? "company"
                            : "others";
            groups[group].push({ e, n });
        }
        const info = (value, detail) =>
            `<span class="pfValue">${esc(value)}</span>${detail ? `<small>${esc(detail)}</small>` : ""}`;
        const hint = (text) =>
            `<span class="pfHint">${icon("link")}${esc(textoFicha(text))}</span>`;
        const row = (glyph, title, items, limit = 3, footer = "") =>
            items.length || footer
                ? `<div class="pfRow" data-kind="${glyph}" data-limit="${limit}"><div class="pfLabel"><span class="symbol">${icon(title === "Endereços" || title === "Sede" ? "pin" : glyph)}</span>${esc(title)}</div><div class="pfData">${items.map((item) => `<div class="pfItem">${item}</div>`).join("")}${footer}</div></div>`
                : "";
        // Completar abre a gaveta só com o que falta na categoria. O espaço fica
        // reservado e o botão aparece quando o catálogo confirma as fontes.
        const faltas = new Map();
        const section = (glyph, title, body, fontes = []) => {
            const faltam = fontes.filter(([chave]) => !["Consulta em andamento", "Consulta indisponível"].includes(results.get(chave)?.estado)
                && !window.consultaRecenteEstudio(completed.get(chave)?.consultado_em));
            if (faltam.length) faltas.set(title, faltam);
            const completar = faltam.length
                ? `<button type="button" class="pfCategoria odBotao" data-completar="${title}" aria-label="Completar ${title}" aria-haspopup="dialog" disabled>${completarIcone}Completar</button>` : "";
            return `<article class="pfSection vSheet" data-kind="${glyph}"><div class="vHeading"><span class="pfBlockIcon">${icon(glyph)}</span><h2>${title}</h2>${title === "Onde Encontrar" && groups.home.length ? `<button id="pfAddressHistory" class="plain">${icon("clock")} Histórico</button>` : ""}${completar}</div>${body}</article>`;
        };
        const sharedWith = (n) =>
            (linksByNode.get(n.id) || [])
                .map((edge) => adjacent(edge, n.id))
                .filter((v) => v && v.id !== rede.raiz && v.tipo_pessoa);
        const brandFor = (key) => data.marcas?.[key] || f.marcas?.[key];
        function sourceMarks(keys) {
            const logos = new Map();
            for (const key of keys) {
                const brand = brandFor(key);
                if (brand?.logo?.startsWith("/images/")) logos.set(brand.logo, brand);
            }
            const stamps = [...logos.values()].map((brand) => mark(brand)).join("");
            return logos.size > 1 ? `<span class="pfMarks">${stamps}</span>` : stamps;
        }
        function origemContato(chave, data, nome) {
            const marca = brandFor(chave);
            const quando = data ? "Visto em " + shortDate(data) : "Sem Data";
            return `<div class="pfOriginLine">${mark(marca)}<span>${esc(tituloEstudio(nome))}</span>
                <span class="seenDate">${icon("calendar")}${esc(quando)}</span></div>`;
        }
        function pistaContato(k, outros) {
            if (!outros.length) return "";
            const [outro] = outros;
            // O elo com o contato não informa parentesco. Só vale a filiação
            // que parte da ficha atual e aponta para a mesma pessoa do grafo.
            const familiar = groups.family.find(({ n, e }) =>
                n.id === outro.id && e.de === rede.raiz && !e.hipotese && parentRoles[e.vinculo]);
            const papel = familiar && parentRoles[familiar.e.vinculo];
            const de = papel === "Mãe" ? "da Mãe, " : papel === "Pai" ? "do Pai, " : "de ";
            const dado = { telefone: "Número", home: "Endereço", email: "E-mail" }[k];
            const mais = outros.length > 1 ? " e mais " + (outros.length - 1) : "";
            const pista = hint("Mesmo " + dado + " " + de + nomeEstudio(outro.rotulo, outro.documento || outro.tipo_pessoa || outro.id) + mais);
            return pessoas[outro.id] ? `<a href="#perfil/${Number(pessoas[outro.id])}">${pista}</a>` : pista;
        }
        const contacts = (k, title) => {
            const items = new Map();
            for (const { n, e } of groups[k].sort((a, b) => dateKey(b.e) - dateKey(a.e))) {
                const value = k === "email" ? String(label(n)).trim().toLowerCase() : fieldKey(label(n));
                const key = k === "telefone" ? value.replace(/[().\s-]/g, "") : value;
                // Não unir unidades, complementos ou números parciais por semelhança.
                const id = !key || /[*•]/.test(key) ? n.id : key;
                if (!items.has(id)) items.set(id, { n, e, sources: new Map(), others: new Map() });
                const item = items.get(id);
                if (marks[n.id] && !marks[item.n.id]) item.n = n;
                for (const source of sourceKeys(e)) {
                    const principal = e.fonte === "cadastro_local" ? "cadastro" : e.fonte;
                    const date = source === principal ? e.visto_em : null;
                    if (!item.sources.get(source)) item.sources.set(source, date);
                }
                for (const other of sharedWith(n)) item.others.set(other.id, other);
            }
            const values = [...items.values()].map(({ n, e, sources, others }) => {
                const campos = camposContato(k, n, label(n))
                    .filter(([, valor]) => valor != null && String(valor).trim())
                    .map(([rotulo, valor]) => `<div><dt>${rotulo}</dt><dd class="pfValue">${esc(valor)}</dd></div>`)
                    .join("");
                const origens = sources.size > 1
                    ? [...sources].map(([key, date]) => origemContato(key, date, src(key))).join("")
                    : origemContato(e.fonte || e.origem, e.visto_em, shortSource(e));
                return `<div class="pfContact" data-contact-id="${esc(n.id)}">
                    <div class="pfContactData">
                        <dl class="pfFields">${campos}</dl>
                        ${pistaContato(k, [...others.values()])}
                        <div class="pfCredits">${origens}${agreement([...sources.keys()])}</div>
                        <span class="pfState"></span>
                    </div>
                    ${contactActions(label(n))}
                </div>`;
            });
            if (k !== "home") return row(k, title, values);
            const key = "cadastro_quod";
            presets.add(key);
            const previous = completed.has(key);
            const pending = results.get(key)?.estado === "Consulta em andamento";
            const action = `<div class="pfRowActions"><button type="button" class="plain" data-check="quod" data-preset="${key}" ${previous ? "data-completed" : ""} aria-haspopup="dialog">${icon(pending ? "clock" : previous ? "doc" : "busca")}${pending ? "Quod em Andamento" : previous ? "Ver Consulta Quod" : "Consultar Quod"}</button></div>`;
            return row(k, title, values, 1, action);
        };
        const relatedRow = (k, title, ic, footer = "") =>
            row(
                ic,
                title,
                groups[k].map(({ n, e }) => {
                    const href = pessoas[n.id]
                        ? "#perfil/" + pessoas[n.id]
                        : n.estado === "processo" && /^processo_\d+$/.test(n.id)
                          ? "/app/processos/studio#trilha/" + n.id.split("_")[1]
                          : null;
                    const parent = k === "family" && e.de === root.id && parentRoles[e.vinculo]
                        ? d.identidade?.find((v) => v.label === parentRoles[e.vinculo] && sameValue(v.valor, n.rotulo)) : null;
                    const cited = new Set(parent?.fontes?.map((source) => source.chave));
                    const keys = sourceKeys(e);
                    const covered = keys.length && keys.every((key) => cited.has(key));
                    const duplicateRole = k === "family" && n.sub && [e.rotulo, parentRoles[e.vinculo]]
                        .some((role) => role && sameValue(role, n.sub));
                    const sub = [
                        e.rotulo,
                        n.estado === "processo"
                            ? n.meta?.Tribunal
                            : covered ? null : shortSource(e),
                        e.confianca_rotulo,
                        e.ate
                            ? "Até " + e.ate
                            : e.desde
                              ? "Desde " + e.desde
                              : null,
                    ].filter(Boolean);
                    const details = [
                        n.meta?.Assunto,
                        nodeDocument(n) || (duplicateRole ? null : n.sub),
                        n.meta?.["Valor da causa"],
                        href && n.tipo_pessoa === "PJ" ? "Cadastro e Sócios" : null,
                    ]
                        .filter(Boolean)
                        .join(", ");
                    const firm =
                        k === "family" &&
                        (linksByNode.get(n.id) || [])
                            .map((edge) => adjacent(edge, n.id))
                            .find(
                                (v) =>
                                    v?.tipo_pessoa === "PJ" &&
                                    v.id !== rede.raiz,
                            );
                    const tag = href ? "a" : "div";
                    const adicionar = ["family", "company", "others"].includes(k)
                        ? window.EstudioAlvos?.botaoAchado(nodeDocument(n), n.rotulo, title + " de " + displayName) || ""
                        : "";
                    return `<${tag} class="pfRelation" ${href ? `href="${href}"` : ""}><div class="grow">${info(label(n), sub.join(", "))}${details ? `<small>${esc(details)}</small>` : ""}${firm ? hint("Vínculo com " + firm.rotulo) : ""}</div>${href ? icon("arrow") : ""}</${tag}>${adicionar}${agreement([...keys, ...cited])}${evidence(parent)}`;
                }), 3, footer,
            );
        const status = pj ? root.meta?.situacao_cadastral : d.situacao;
        const tags = [
            identityBadges(pj, status, d.obito, true),
            groups.law.length && `<span class="pfPill" data-tone="orange">${groups.law.length} ${groups.law.length === 1 ? "Processo" : "Processos"}</span>`,
        ].filter(Boolean);
        const results = new Map();
        const completed = new Map();
        for (const h of d.historico || []) {
            if (!results.has(h.chave)) results.set(h.chave, h);
            if (h.estado === "Consultado" && !completed.has(h.chave))
                completed.set(h.chave, h);
        }
        // A última tentativa prevalece, inclusive se estiver pendente ou tiver falhado.
        const shortNames = new Map([["pgfn_devedores", "PGFN"], ["cadin_nacional", "CADIN"]]);
        const alerts = [...results.values()]
            .filter((h) => h.estado === "Consultado" && h.indicador?.estado === "irregular")
            .sort((a, b) => Number(shortNames.has(b.chave)) - Number(shortNames.has(a.chave)))
            .map((h) => {
                const title = [tituloEstudio(h.origem), h.consultado_em].filter(Boolean).join(", ");
                const name = shortNames.get(h.chave) || tituloEstudio(h.origem);
                return `<a class="pfSignal odChip atencao" data-source="${esc(h.chave)}" data-fonte="${esc(h.chave)}" href="${escapeHtml(h.detalhes_url)}" title="${esc(title)}">${sourceMarks([h.chave])}${resultBadge(h, name + " ")}</a>`;
            });
        const signals = alerts.slice(0, 3).join("") + (alerts.length > 3
            ? `<details><summary>+${alerts.length - 3} ${alerts.length === 4 ? "alerta" : "alertas"}</summary>${alerts.slice(3).join("")}</details>`
            : "");
        const resultLink = (h, title = tituloEstudio(h.origem)) => {
            const marca = brandFor(h.chave);
            const logo = marca?.logo ? `<span class="odLogo">${mark(marca)}</span>` : mark(marca);
            const value = h.resumo || h.indicador?.label || h.estado;
            return `<a class="pfRelation pfResult" data-fonte="${esc(h.chave)}" href="${escapeHtml(h.detalhes_url)}">
                ${logo}<div class="grow"><small>${esc(title)}</small>${info(tituloEstudio(value))}</div>
                <span class="pfResultMeta"><small>${esc(h.consultado_em)}</small>${resultBadge(h)}<span class="pfVer">Ver ${icon("arrow")}</span></span>
            </a>`;
        };
        // O Próximo Passo das matrículas fica abaixo dos imóveis achados na linha de Bens. Sem bens
        // no quadro, fica abaixo do resultado da pesquisa no cartório.
        const pesquisaBens = completed.get("pesquisa_previa_bens");
        const lugarProximo = '<div class="pfProximo" data-proximo-bens hidden></div>';
        const proximoEmBens = pesquisaBens && groups.asset.length ? lugarProximo : "";
        // A lista da ficha independe da vitrine. Apenas o catálogo atual libera a ação.
        const presets = new Set();
        function preset(key, title, glyph, source) {
            presets.add(key);
            const previous = completed.get(key);
            const marca = brandFor(key);
            const symbol = marca?.logo ? `<span class="odLogo">${mark(marca)}</span>` : `<span class="symbol">${icon(glyph)}</span>`;
            const label = `<div class="pfLabel">${symbol}<div><small>${title}</small><span class="pfValue">${esc(source)}</span></div></div>`;
            const proximo = key === "pesquisa_previa_bens" && !proximoEmBens ? lugarProximo : "";
            if (previous)
                return `<div class="pfRow pfAnswered" data-kind="${glyph}" data-preset="${key}" data-completed data-limit="1">${label}<div class="pfData"><div class="pfItem">${resultLink(previous, title)}<small class="pfAvailability"></small></div>${proximo}</div></div>`;
            return `<div class="pfRow offerLine" data-kind="${glyph}" data-preset="${key}" data-offer>${label}<span class="offerInfo" hidden></span><span class="pfAvailability"></span></div>`;
        }
        const familyHistory = !pj && groups.family.length > 0 && completed.has("investigativa_cpf");
        if (familyHistory) presets.add("investigativa_cpf");
        const familyAction = familyHistory
            ? `<div class="pfRowActions"><button type="button" class="plain" data-check="parentes" data-preset="investigativa_cpf" data-completed aria-haspopup="dialog">${icon("doc")}Contatos e Parentes${results.get("investigativa_cpf")?.estado === "Consulta em andamento" ? " em Andamento" : ""}</button></div>`
            : "";
        const identity = identityFields(d, root, groups.family.map(({ e }) => e), adjacent);
        const conflictingBirth = identity.filter((v) => v.label === "Nascimento").length > 1;
        const sameValue = (a, b) => fieldKey(a) === fieldKey(b);
        const headerName = !pj && identity.find((v) => v.label === "Nome" && sameValue(v.valor, name));
        const nameSources = [...new Map((headerName?.fontes || []).filter((source) => source.chave)
            .map((source) => [source.chave, source])).values()];
        function nameBadge() {
            const count = nameSources.length;
            if (!count) return "";
            const text = count === 1 ? "1 Fonte" : count + " Fontes";
            return `<button type="button" id="pfNameSources" class="pfPill" data-tone="gray" aria-label="${text} para o nome. Ver origens e datas" aria-haspopup="dialog">${text}</button>`;
        }
        const parents = new Set(groups.family.filter(({ e }) => e.de === root.id)
            .map(({ e }) => parentRoles[e.vinculo]).filter(Boolean));
        const present = new Set([...parents, ...identity.map((v) => v.label)]);
        if (p.nome || d.resumo?.nome) present.add("Nome");
        const complements = [
            ["cadastro_pf", "Receita Federal", ["Nome", "Nascimento", "Mãe", "Inscrição no CPF"]],
            ["cadastro_quod", "Quod", ["Nome", "Nascimento"]],
            ["investigativa_cpf", "Fonte Privada", ["Nome", "Nascimento", "Mãe", "Pai", "Profissão", "Estado civil", "Nacionalidade", "Escolaridade"]],
            ["renda_presumida", "Sollos (Estimativa)", ["Profissão", "Fonte de renda"]],
        ].flatMap(([key, title, fields]) => {
            const missing = fields.filter((label) => !present.has(label));
            return missing.length ? [[key, title, missing.map(tituloEstudio).join(", ")]] : [];
        });
        function evidence(field) {
            const sources = field?.fontes || [];
            if (!sources.length) return "";
            const links = sources.map((source) => {
                const date = source.consultado_em?.split(" ")[0] || "Data não informada";
                const text = tituloEstudio(source.origem) + ", " + date;
                return `<a data-fonte="${esc(source.chave)}" href="${escapeHtml(source.detalhes_url)}" title="${esc(source.consultado_em || text)}">${sourceMarks([source.chave])}<span>${esc(text)}</span>${icon("arrow")}</a>`;
            });
            return `<div class="pfEvidence">${links.join("")}</div>`;
        }
        function personalRows() {
            const counts = new Map();
            for (const field of identity) counts.set(field.label, (counts.get(field.label) || 0) + 1);
            // A filiação que já consta em Parentes não aparece de novo nesta lista.
            for (const role of parents) counts.set(role, (counts.get(role) || 0) + 1);
            const conflicts = (field) => field.label === "Nome" || counts.get(field.label) > 1;
            // O nome coincidente já está no cabeçalho, com as respectivas origens.
            const fields = identity.filter((v) => v !== headerName && (!conflictingBirth || v.label !== "Idade"))
                .sort((a, b) => Number(conflicts(b)) - Number(conflicts(a))
                    || (conflicts(a) ? a.label.localeCompare(b.label, "pt-BR") : 0));
            const values = fields.map((field) => {
                const { label, fontes } = field;
                const tags = [
                    conflicts(field) ? badge("Divergência", "orange") : "",
                    agreement(fontes.map((source) => source.chave)),
                    fontes.some((f) => f.chave === "renda_presumida") ? badge("Estimativa Sollos", "gray") : "",
                ].join("");
                return `<div class="pfFact"><div class="pfFactTitle">${esc(tituloEstudio(label))}${tags}</div>
                    ${info(identityValue(field, profileType))}
                    ${evidence(field) || "<small>Quadro, data não informada</small>"}</div>`;
            });
            const action = complements.length
                ? shortcuts("Campos Ausentes", "identidade", `<button type="button" data-check="complemento" aria-haspopup="dialog">${icon("busca")}Complementar Dados Pessoais</button>`) : "";
            return row("identidade", "Dados Pessoais", values, Math.max(4, fields.filter(conflicts).length)) + action;
        }
        const isJudicial = (key) => /^(tj|trf|pdpj_processos_|certidao_(tj|trf))/.test(key);
        const judicial = [
            ["Estadual", /^(tj|certidao_tj|pdpj_processos_tj)/],
            ["Federal", /^(trf|certidao_trf|pdpj_processos_trf)/],
            ["Execuções Fiscais", /execucao_fiscal/],
            ["Execuções Patrimoniais", /execucao_patrimonial/],
            ["Inventários", /inventario/],
            ["Falência e Insolvência", /falencia|insolvencia/],
            ["Cíveis", /civel/],
            ["Criminais", /criminal|folha_corrida/],
        ];
        const matchesCourt = (index, key) => isJudicial(key) && judicial[index][1].test(key);
        const shortcuts = (title, glyph, content, id = "") =>
            `<div class="pfRow pfChoices" data-offer data-kind="${glyph}"><div class="pfLabel"><span class="symbol">${icon(glyph)}</span>${title}</div><div class="pfLinks"${id ? ` id="${id}"` : ""}>${content}</div></div>`;
        const judicialLinks = judicial.map(([title], i) =>
            `<button type="button" disabled data-judicial="${i}" aria-haspopup="dialog">${title}${icon("arrow")}</button>`).join("");
        const localLinks = (data.locais || []).length
            ? shortcuts("CND por Região", "pin", "", "pfPlaces") : "";
        const debts = [
            ["pgfn_devedores", "PGFN", "Lista de devedores da União"],
            ["cadin_nacional", "CADIN Nacional", "Dívida ativa da União, FGTS e Previdência"],
            ["protestos", "Protestos", "Protestos nacionais"],
            [pj ? "credito_score_pj" : "credito_score_pf", "Crédito", "Score e negativações"],
        ];
        const fiscal = [
            ["cnd_federal", "CND Federal", "Receita Federal e PGFN"],
            ["cndt", "CNDT", "Justiça do Trabalho"],
            ["mte_certidao_debitos", "Débitos no MTE", "Ministério do Trabalho e Emprego"],
            ["cnd_estadual", "CND Estadual", "Selecione o estado"],
            ["cnd_municipal", "CND Municipal", "Selecione a UF e o município"],
        ];
        const assets = [
            ["sigef_parcelas", "SIGEF", "Parcelas rurais por titular"],
            ["inpi_marcas_titular", "Marcas", "INPI, Marcas por titular"],
            ["pesquisa_previa_bens", "Imóveis", "Pesquisa de matrículas por UF"],
        ];
        const integrity = [
            ["improbidade", "Improbidade", "CNJ"],
            ["ceis", "CEIS", "Inidôneos e suspensos"],
            ["cnep", "CNEP", "Empresas punidas"],
            ["tcu_contas_irregulares", "TCU", "Contas irregulares"],
        ];
        const privada = ["investigativa_cpf", "Contatos e Parentes", "Contatos, endereços e parentes pelo CPF"];
        const societaria = ["participacao_societaria", "Empresas", "Participação societária na base nacional da Receita"];
        const renda = ["renda_presumida", "Renda Presumida", "Renda Presumida e classe econômica"];
        const rowsFor = (entries, glyph) =>
            entries.map(([key, title, source]) => preset(key, title, glyph, source)).join("");
        // Fonte fora do ar sem resposta anterior fica só no bloco Fora do Ar, nunca repetida no Histórico.
        const indisponiveis = [...results.values()].filter(h => h.estado === "Consulta indisponível" && !completed.has(h.chave));
        const historyRows = (court) => row("doc", "Histórico", [...results.values()]
            .filter((h) => isJudicial(h.chave) === court && !indisponiveis.includes(h)
                && (!presets.has(h.chave) || completed.get(h.chave) !== h))
            .map(h => resultLink(h)));
        const body =
            section("pin", "Onde Encontrar",
                contacts("home", pj ? "Sede" : "Endereços") +
                contacts("telefone", "Telefones") + contacts("email", "E-mails"),
                [["cadastro_quod", "Endereços e Telefones", "Quod"], ...(pj ? [] : [privada])]) +
            section(pj ? "empresa" : "pessoa", pj ? "Cadastro da Empresa" : "Identidade e Dados Pessoais",
                (pj ? preset("cadastro", "CNPJ e Sócios", "doc", "Cadastro e quadro societário")
                    : preset("cadastro_pf", "Situação do CPF", "doc", "Receita Federal")) +
                (pj ? row("doc", "CNPJ", [
                    status ? info(status) : "",
                    ...identity.filter((v) => v.valor && !sameValue(v.valor, name)).map((v) => info(identityValue(v, profileType), tituloEstudio(v.label))),
                ].filter(Boolean), 1) : personalRows()),
                pj ? [["cadastro", "CNPJ e Sócios", "Cadastro e quadro societário"]]
                    : [["cadastro_pf", "Situação do CPF", "Receita Federal"], ...complements.filter(([chave]) => chave !== "cadastro_pf")]) +
            section("users", pj ? "Relacionamentos" : "Família e Relacionamentos",
                relatedRow("family", "Parentes", "pessoa", familyAction) +
                relatedRow("others", "Vínculos", "rede") +
                (pj || familyHistory ? "" : preset(privada[0], privada[1], "email", privada[2])),
                pj ? [] : [privada]) +
            section("empresa", "Empresas e Vínculos Societários",
                relatedRow("company", pj ? "Sócios e Empresas" : "Empresas", "empresa") +
                preset(societaria[0], societaria[1], "empresa", societaria[2]), [societaria]) +
            section("home", "Patrimônio e Ativos", relatedRow("asset", "Bens", "home", proximoEmBens) + rowsFor(assets, "home"), assets) +
            section("wallet", "Perfil Econômico",
                (d.renda != null ? row("wallet", "Renda Presumida", [info(d.renda, "Estimativa")]) : "") +
                (pj ? "" : preset(renda[0], renda[1], "wallet", renda[2])), pj ? [] : [renda]) +
            section("wallet", "Dívidas e Restrições", rowsFor(debts, "wallet"), debts) +
            section("doc", "Regularidade Fiscal e Trabalhista", rowsFor(fiscal, "doc") + localLinks, fiscal) +
            section("processo", "Processos Judiciais",
                relatedRow("law", "Processos", "processo") +
                preset("tjsp_eproc_distribuicao_primeiro_grau", "TJSP", "processo", "eproc, Distribuição de 1º grau") +
                historyRows(true) + shortcuts("Por Finalidade", "busca", judicialLinks),
                [["busca_processual_nacional", "Busca Nacional", "Uma consulta nos tribunais de todo o Brasil"]]) +
            section("list", "Integridade e Sanções", rowsFor(integrity, "doc"), integrity) +
            section("doc", "Outras Consultas", historyRows(false));
        const progress = [...presets].filter((key) => completed.has(key)).length;
        const remaining = presets.size - progress;
        const clear = [...results.values()].filter(h => h.estado === "Consultado"
            && (h.indicador?.estado === "nao_encontrado" || h.bloco?.nada_consta
                || /^(nada consta|sem protestos|consulta negativa|negativa)$/i.test(h.indicador?.label || h.resumo || ""))).length;
        const monitor = "/app/monitoramento?estudio=1#acompanhar/" + Number(p.id);
        const originLogo = (edge) =>
            sourceMarks([edge.fonte || edge.origem, ...(edge.fontes || [])]) ||
            mark(null, edge.investigacao_id ? "rede" : "doc");
        const originRows = f.origens
            .map(
                (o) =>
                    `<div class="pfOrigin">${originLogo(o)}<div class="grow">${info(tituloEstudio(o.papel), [src(o.fonte, true), o.created_at && dataOrigem(o.created_at.slice(0, 19).replace(" ", "T") + "Z"), o.partida && "Via " + tituloEstudio(o.partida)].filter(Boolean).join(", "))}${o.lote || o.investigacao_id ? `<a class="link" data-fonte="${esc(o.fonte)}" href="${o.lote ? "/app/consulta/lote/" + Number(o.lote) : "#caso/" + Number(o.investigacao_id)}">${esc(o.nome || "Ver consulta")} ${icon("arrow")}</a>` : ""}</div></div>`,
            )
            .join("");
        const graph = [
            groups.home[0],
            groups.telefone[0],
            groups.company[0] || groups.family[0] || groups.asset[0],
        ];
        const graphLabels = [
            "Endereços",
            "Telefones",
            groups.company.length
                ? "Empresas"
                : groups.family.length
                  ? "Parentes"
                  : "Bens",
        ];
        const sharedPhone = graph[1] && sharedWith(graph[1].n)[0];
        const sharedNode = sharedPhone
            ? `<div class="stem vShared"></div><div class="vNode">${nodeAvatar(sharedPhone)}<span class="warn">Telefone em comum</span><b>${esc(label(sharedPhone))}</b>${nodeDocumentLine(sharedPhone)}<small>Indício de vínculo</small>${pessoas[sharedPhone.id] ? `<a class="link" href="#perfil/${Number(pessoas[sharedPhone.id])}">Abrir Ficha</a>` : ""}</div>`
            : "";
        const graphNodes = graph
            .map(
                (item, i) =>
                    `<div><div class="stem"></div><div class="vNode">${item && nodeAvatar(item.n) || `<span class="symbol">${icon(["pin", "telefone", "doc"][i])}</span>`}<small>${graphLabels[i]}</small><b>${item ? esc(textoFicha(label(item.n))) : "Sem informação"}</b>${item ? `${nodeDocumentLine(item.n)}<small>${esc([shortSource(item.e), item.e.visto_em].filter(Boolean).join(", "))}</small><button data-evidence="${i}">Ver Origem</button>` : ""}</div>${i === 1 ? sharedNode : ""}</div>`,
            )
            .join("");
        const restore = position || (profileTrail.at(-1)?.from === location.hash ? profileTrail.pop() : null);
        const back = profileTrail.at(-1)?.to === location.hash
            ? { label: "Ficha Anterior", id: "pfReturn", run: () => history.back() }
            : { label: "Pessoas", href: "#pessoas" };
        const novaConsulta = () => consultarPessoa();
        function profileHeader(index) {
            // A primeira aba já mantém Nova Consulta ao lado da busca durante a rolagem.
            setHeader("Ficha", {
                pageTitle: false,
                back,
                actions: index === 0 ? "" :
                    `<button type="button" id="pfConsult" class="primary" aria-haspopup="dialog">${icon("busca")}Consultar</button>`,
            });
            if (index !== 0) $("#pfConsult").onclick = novaConsulta;
        }
        profileHeader(0);
        // O caso de onde a pessoa veio; sem ele, o que o perfil resolveu; por último, o primeiro da lista.
        const casoDe = id => f.casos?.find(c => c.id === Number(id));
        const casoAberto = casoDe(position?.caso) || casoDe(history.state?.caso) || casoDe(data.caso) || f.casos?.[0];
        el.innerHTML = `<div id="pfV4"><div class="vMain">
        <article class="vHero">
        <div class="vFlex"><span class="vAvatar" aria-hidden="true">${avatar}</span>
        <div class="pfIdentity">
            <small class="pfKicker">${pj ? "Pessoa Jurídica" : "Pessoa Física"}</small>
            <div class="pfName"><h1>${esc(displayName)}</h1>${nameBadge()}</div>
            <div class="vDocument">
                <b>${esc(titleDoc)}</b>
                <button type="button" data-copy="${esc(p.documento)}" title="Copiar sem pontuação" aria-label="Copiar ${docType}">${icon("copiar")}</button>
                ${!conflictingBirth && d.resumo?.idade ? "<small>" + esc(d.resumo.idade) + " anos</small>" : ""}
            </div>
        </div>
        <div class="pfActions">
            <button type="button" id="pfCompletar" class="odBotao principal" aria-haspopup="dialog">${completarIcone}Completar Ficha<span class="odBotaoPreco" hidden></span></button>
            <details class="vOptions"><summary class="odBotao icone" aria-label="Mais Ações">${icon("more")}</summary><div>
                <button id="pfPrint" class="odBotao">${icon("download")}Gerar PDF da Ficha</button>
                ${casoAberto ? `<button class="odBotao" id="pfAttach">${icon("plus")}Adicionar a um Caso</button>` : ""}
                <a href="${monitor}">${icon("bell")}Acompanhar Mudanças</a>

            </div></details>
        </div></div>
        ${procedencia(f.procedencia)}
        <div class="pfSummary">
            <div class="pfSignals" aria-label="Situação e resultados em destaque"><div class="vTags">${tags.join("")}</div>${signals}${clear ? `<span class="odChip ok">${icon("check")}Nada Consta em ${clear}</span>` : ""}</div>
            <div class="pfMeter"><span>Consultas Feitas <b>${progress} de ${presets.size}</b></span>
                <progress max="${presets.size}" value="${progress}" aria-label="Consultas feitas"></progress>
                <small id="pfMissing">${remaining ? "Faltam " + remaining : "Todas as consultas feitas"}.</small></div>
        </div>
        ${abas(f.casos, casoAberto)}</article>
        <div data-page="0">
        ${filtros()}
        <div class="vLayout profile"><div class="pfPaper">
        <div id="pfEmpty" hidden>Nenhum item neste filtro. <button id="pfClear">Mostrar Tudo</button></div>
        ${rede.truncado ? '<div class="notice">Dados parciais nesta ficha.</div>' : ""}
        ${body}
        <details class="pfOffline vSheet" hidden>
            <summary>${icon("clock")}<span><b></b><small>Nada foi cobrado</small></span>${icon("arrow")}</summary>
            <div></div>
        </details>
        <article class="pfOffers vSheet" data-kind="organizar">
            <div class="vHeading"><h2>Explorar por Assunto</h2><small id="pfExtraCount" role="status"></small></div>
            <p>Consultas disponíveis fora dos atalhos, sem histórico nesta ficha.</p>
            <label class="vFind">${icon("busca")}<input id="pfExplore" type="search" placeholder="Buscar por fonte ou órgão" aria-label="Buscar nas fontes complementares"></label>
            <div id="pfOptions"></div>
            <p id="pfExtraEmpty" hidden></p>
            <button id="allSources" class="plain">Catálogo Completo ${icon("arrow")}</button>
        </article>
        </div><aside>${indice()}
        <section class="vLog"><h3 class="vFlex">${icon("note")}Anotações</h3><div id="pfRecent"></div><button class="vInline odLink" id="openNotes">Abrir Anotações ${icon("arrow")}</button></section>
        </aside></div></div>
        <div data-page="1" hidden><div class="boardBar"><h2>Vínculos em Destaque</h2><button id="toBoard" class="primary">${icon("expandir")}Abrir Quadro Investigativo</button></div>
        <article class="vGraph"><div class="vNode center">${identidadeEstudio.avatar(profileType, "nodeAvatar")}<b>${esc(displayName)}</b><br>${esc(titleDoc)}</div><div class="stem"></div><div class="branches">${graphNodes}</div></article></div>
        <article data-page="2" class="vSheet more" id="pfSources" hidden><div class="vHeading"><h2>Origens por Informação</h2></div>${Object.values(
            groups,
        )
            .flat()
            .map(
                ({ n, e }) =>
                    `<div class="evidence" data-proof="${esc(n.id)}">${originLogo(e)}<div class="grow proofData"><div>${esc(textoFicha(label(n)))}<small>${esc(e.fonte_rotulo || shortSource(e))}</small></div>${e.visto_em ? `<small>${esc(e.visto_em)}</small>` : ""}</div></div>`,
            )
            .join("")}
        <h2 id="pfOrigens" tabindex="-1">Consultas e Casos</h2>${originRows || "<p>Nenhuma origem registrada.</p>"}</article>
        <article data-page="3" class="vSheet notebook" hidden><div class="vHeading"><h2>Anotações da Investigação</h2></div>
        <div id="pfHistory"></div><p>Registre tentativas de contato, visitas e próximos passos.</p><textarea id="pfNote" aria-label="Anotações da Ficha" maxlength="10000" placeholder="Escreva uma anotação…">${esc(estado.nota)}</textarea>
        <div class="line"><small id="pfSaved" role="status">Só na sua conta</small><button id="saveNote" class="primary">Salvar</button></div></article>
        </div>
        </div>`;
        profileNav();
        for (const section of all(".pfSection")) {
            const count = section.querySelectorAll("[data-preset]").length;
            if (!count) continue;
            const done = section.querySelectorAll("[data-completed]").length;
            const span = document.createElement("span");
            span.className = "pfSectionCount";
            span.textContent = done + " de " + count;
            section.querySelector("h2").after(span);
        }
        const offline = $(".pfOffline");
        const offlineRows = new Set();
        for (const item of el.querySelectorAll(".pfRow[data-preset]:not([data-completed])")) {
            const key = item.dataset.preset;
            if (results.get(key)?.estado !== "Consulta indisponível" || offlineRows.has(key)) continue;
            offlineRows.add(key);
            offline.querySelector("div").append(item);
        }
        for (const h of indisponiveis) {
            if (offlineRows.has(h.chave)) continue;
            const line = document.createElement("div");
            line.className = "pfRow";
            line.innerHTML = resultLink(h);
            offlineRows.add(h.chave);
            offline.querySelector("div").append(line);
        }
        const counts = { all: presets.size, results: progress, new: remaining };
        for (const button of all(".pfFilters [data-mode]"))
            button.querySelector("span").textContent = counts[button.dataset.mode];
        const seletorCaso = $("#pfCaso");
        if (seletorCaso) seletorCaso.onchange = () => {
            history.replaceState({ ...history.state, caso: Number(seletorCaso.value) }, "");
            $("#pfResumo").href = "#resumo/" + Number(seletorCaso.value);
            $("#pfCasoConta").textContent = `${seletorCaso.selectedIndex + 1} de ${seletorCaso.length} casos`;
        };
        const note = $("#pfNote"),
            saved = $("#pfSaved"),
            save = $("#saveNote");
        let revision = data.revisao;
        const find = $("#pfFind");
        const apply = (mode) => {
            for (const b of all(".pfFilters [data-mode]"))
                b.setAttribute("aria-pressed", String(b.dataset.mode === mode));
            profileLimits();
        };
        find.oninput = () => {
            $("#pfExplore").value = "";
            profileLimits();
        };
        $("#pfExplore").oninput = filterProfile;
        for (const b of all(".pfFilters [data-mode]"))
            b.onclick = () => apply(b.dataset.mode);
        $("#pfClear").onclick = () => {
            find.value = "";
            $("#pfExplore").value = "";
            apply("all");
        };
        passo?.abort();
        passo = new AbortController();
        const options = $(".vOptions");
        const nova = $("#pfSummaryConsult");
        const trigger = options.querySelector("summary");
        const backdrop = document.createElement("button");
        backdrop.type = "button";
        backdrop.className = "pfBackdrop";
        backdrop.hidden = true;
        backdrop.setAttribute("aria-label", "Fechar Mais Ações");
        backdrop.onclick = () => { options.open = false; trigger.focus(); };
        const footer = $("#pfNav");
        const sheet = options.querySelector("div");
        const actions = $(".pfActions");
        const hero = actions.parentElement;
        actions.prepend(backdrop);
        options.addEventListener("toggle", () => {
            backdrop.hidden = !options.open || !mobile.matches;
        });
        const mobile = matchMedia("(max-width: 720px)");
        // Mantém uma única instância de cada ação, inclusive após girar a tela.
        const layoutActions = () => {
            if (!actions.isConnected) return;
            actions.classList.toggle("odBarraCelular", mobile.matches);
            (mobile.matches ? $("#pfV4") : hero).append(actions);
            if (mobile.matches) sheet.prepend(nova);
            else footer.append(nova);
            sheet.classList.toggle("odFolha", mobile.matches);
            options.open = false;
        };
        layoutActions();
        mobile.addEventListener("change", layoutActions, { signal: passo.signal });
        options.onkeydown = (e) => {
            if (e.key === "Escape") {
                options.open = false;
                options.querySelector("summary").focus();
            }
        };
        el.querySelector("#pfV4").addEventListener("click", (event) => {
            if (!options.contains(event.target)) options.open = false;
            const achado = event.target.closest("[data-achado]");
            if (achado) return window.EstudioAlvos.abrirAchado(achado);
            const button = event.target.closest("[data-consultar]");
            if (button) {
                const { consultar: fonte, uf, municipio } = button.dataset;
                return consultarPessoa({ fonte, uf, municipio, familia: uf ? "certidoes" : undefined });
            }
            abrirResultado(event, consultarPessoa);
        });
        function view(index) {
            profileHeader(index);
            for (const screen of all("#pfV4 [data-page]"))
                screen.hidden = Number(screen.dataset.page) !== index;
            for (const b of all("#pfV4 [data-view]")) {
                const on = Number(b.dataset.view) === index;
                b.classList.toggle("on", on);
                if (on) b.setAttribute("aria-current", "page");
                else b.removeAttribute("aria-current");
                b.setAttribute("aria-pressed", String(on));
            }
            el.scrollTop = 0;
            // Nas outras vistas o principal é o do topo. Mais Ações continua à mão.
            $("#pfCompletar").hidden = index !== 0;
            if (index === 3) note.focus({ preventScroll: true });
        }
        for (const b of all("#pfV4 [data-view]"))
            b.onclick = () => view(Number(b.dataset.view));
        $("#openNotes").onclick = () => view(3);
        const verOrigens = $("#pfVerOrigens");
        if (verOrigens) verOrigens.onclick = () => {
            view(2);
            $("#pfOrigens").focus({ preventScroll: true });
            $("#pfOrigens").scrollIntoView({ block: "center" });
        };
        for (const b of all("[data-evidence]"))
            b.onclick = () => {
                view(2);
                const key = graph[Number(b.dataset.evidence)].n.id;
                all("[data-proof]")
                    .find((item) => item.dataset.proof === key)
                    ?.scrollIntoView({ block: "center" });
            };
        const historyButton = $("#pfAddressHistory");
        if (historyButton)
            historyButton.onclick = () => {
                const more = $(
                    ".pfRow[data-kind=home]:has(.pfContact) .pfMore",
                );
                if (more && !more.hidden) more.click();
                else view(2);
            };
        const capture = () => ({
            top: el.scrollTop,
            caso: $("#pfCaso")?.value,
            draft: note.value !== (estado.nota ?? "") ? note.value : undefined,
            revision,
            term: find.value,
            mode: $(".pfFilters [aria-pressed=true]").dataset.mode,
            expanded: all(".pfMore").map(b => b.getAttribute("aria-expanded") === "true"),
        });
        for (const link of all('#pfV4 a[href^="#perfil/"]'))
            link.addEventListener("click", (event) => {
                if (
                    event.ctrlKey ||
                    event.metaKey ||
                    event.shiftKey ||
                    event.altKey ||
                    link.hash === location.hash
                )
                    return;
                if (profileTrail.length >= 20) profileTrail.shift();
                profileTrail.push({ from: location.hash, to: link.hash, ...capture() });
            });
        for (const b of all("[data-register]")) {
            b.setAttribute("aria-haspopup", "dialog");
            b.onclick = () => tentativa(b);
        }
        function tentativa(origem) {
            const contato = origem.closest(".pfContact").dataset.contactId;
            const alvo = textoFicha(label(nodes.get(contato)));
            const vinculo = caso && f.origens?.find(o => Number(o.investigacao_id) === Number(caso));
            const form = document.createElement("form");
            form.id = "pfRegister";
            form.className = "modoEstudio";
            form.innerHTML = `<fieldset><legend>Como Foi o Contato?</legend><div class="mt">
                <button type="button" data-choice="confirmado" aria-pressed="false">Confirmado</button>
                <button type="button" data-choice="sem_resposta" aria-pressed="false">Sem Resposta</button>
                <button type="button" data-choice="descartado" aria-pressed="false">Descartado</button>
            </div></fieldset>
            <label>Anotação da Ficha<textarea maxlength="10000" rows="3" placeholder="O que você verificou?"></textarea></label>
            <p role="alert"></p>`;
            const texto = form.querySelector("textarea");
            texto.value = note.value;
            form.append(estudioModos.contexto(caso ? tituloEstudio(vinculo?.nome) || "#" + caso : "Sem Caso"));
            const salvar = estudioModos.botao(caso ? "Salvar no Caso" : "Salvar na Ficha", form);
            salvar.disabled = true;
            let escolha;
            const opcoes = form.querySelectorAll("[data-choice]");
            for (const opcao of opcoes) {
                opcao.onclick = () => {
                    escolha = opcao.dataset.choice;
                    for (const outra of opcoes) outra.setAttribute("aria-pressed", String(opcao === outra));
                    salvar.disabled = false;
                };
            }
            form.onsubmit = async e => {
                e.preventDefault();
                if (!escolha || salvar.disabled) return;
                salvar.disabled = true;
                texto.readOnly = true;
                form.querySelector("fieldset").disabled = true;
                const erro = form.querySelector("[role=alert]");
                erro.textContent = "";
                const ok = await storeProfile(contato, escolha, true, false, texto.value, erro);
                if (!form.isConnected) return;
                if (ok) return EstudioGaveta.fechar();
                form.querySelector("fieldset").disabled = false;
                texto.readOnly = false;
                salvar.disabled = false;
            };
            EstudioGaveta.abrir({
                tamanho: "menor", titulo: "Registrar Tentativa", apoio: alvo,
                selo: estudioModos.selo("note"), corpo: form, pe: salvar, origem,
            });
        }
        const statuses = {
            confirmado: "Você confirmou",
            descartado: "Descartado",
            sem_resposta: "Sem resposta",
        };
        let log = estado.tentativas || [];
        function displayMarks() {
            const last = log[0];
            for (const item of all(".pfContact")) {
                const key = item.dataset.contactId;
                const status = marks[key];
                item.dataset.status = status || "";
                const state = item.querySelector(".pfState");
                state.innerHTML = status
                    ? badge(
                          statuses[status],
                          status === "confirmado" ? "green" : "orange",
                      )
                    : "";
                if (key === last?.contato || status) {
                    const undo = document.createElement("button");
                    undo.className = "link pfUndo";
                    undo.textContent =
                        key === last?.contato ? "Desfazer" : "Limpar";
                    undo.onclick = () =>
                        storeProfile(
                            key,
                            key === last?.contato ? last.antes : null,
                            false,
                            key === last?.contato,
                        );
                    state.append(undo);
                }
            }
            $("#pfHistory").innerHTML = log
                .map((entry) => {
                    const node = nodes.get(entry.contato);
                    const date = new Date(entry.em).toLocaleString("pt-BR", {
                        dateStyle: "short",
                        timeStyle: "short",
                    });
                    return (
                        '<div class="pfEntry">' +
                        info(
                            statuses[entry.estado] || "Marcação removida",
                            date +
                                ", " +
                                (node ? textoFicha(label(node)) : "Contato indisponível"),
                        ) +
                        "</div>"
                    );
                })
                .join("");
            const recent = $("#pfRecent");
            recent.replaceChildren(
                ...all("#pfHistory .pfEntry")
                    .slice(0, 3)
                    .map((item) => item.cloneNode(true)),
            );
            if (!log.length)
                recent.innerHTML =
                    "<small>Registre uma tentativa no endereço ou no telefone para acompanhar o que já foi feito.</small>";
            if (note.value) {
                const excerpt = document.createElement("small");
                excerpt.textContent = note.value.slice(0, 100);
                recent.append(excerpt);
            }
        }
        async function storeProfile(
            key,
            value,
            registerAttempt = false,
            undoLast = false,
            text = note.value,
            aviso,
        ) {
            const old = marks[key];
            if (key) {
                if (!value) delete marks[key];
                else marks[key] = value;
                displayMarks();
            }
            const buttons = [save, ...all("[data-register], .pfUndo")];
            buttons.forEach((b) => (b.disabled = true));
            const original = note.value;
            saved.textContent = "Salvando…";
            try {
                const result = await api(
                    path,
                    {
                        nota: text,
                        marcas: marks,
                        revisao: revision,
                        tentativa: registerAttempt ? key : undefined,
                        desfazer: undoLast,
                    },
                    "PUT",
                );
                revision = result.revisao;
                if (registerAttempt && note.value === original) note.value = text;
                estado.nota = text;
                log = result.tentativas || [];
                if (saved.isConnected) displayMarks();
                saved.textContent =
                    note.value === text ? "Salvo" : "Alterações pendentes";
                return true;
            } catch (err) {
                if (key) {
                    if (old) marks[key] = old;
                    else delete marks[key];
                    if (saved.isConnected) displayMarks();
                }
                saved.textContent = "Não salvo";
                if (aviso?.isConnected) aviso.textContent = err.message;
                else toast(err.message);
                return false;
            } finally {
                buttons.forEach((b) => (b.disabled = false));
            }
        }
        displayMarks();
        note.oninput = () => (saved.textContent = "Alterações pendentes");
        save.onclick = () => storeProfile();
        all(".pfTools [data-copy], .vDocument [data-copy]").forEach(
            (b) => (b.onclick = () => copyContact(b)),
        );
        profileLimits();
        const attach = $("#pfAttach");
        if (attach) attach.onclick = () => {
            const selecionado = casoDe($("#pfCaso")?.value) || casoAberto;
            options.open = false;
            window.EstudioAlvos.abrir({ caso: selecionado, valor: p.documento, origem: "caso" });
        };
        // O PDF nasce no servidor, com os comprovantes anexados.
        $("#pfPrint").onclick = async ({ currentTarget: botao }) => {
            options.open = false;
            if (botao.disabled) return;
            botao.disabled = true;
            toast("Gerando o PDF da ficha.");
            try {
                const r = await fetch("/app/investigacao/estudio/ficha/" + p.id + "/pdf", { cache: "no-store" });
                if (!r.ok || !(r.headers.get("Content-Type") || "").includes("application/pdf")) throw Error();
                const a = Object.assign(document.createElement("a"), {
                    href: URL.createObjectURL(await r.blob()),
                    download: (r.headers.get("Content-Disposition") || "").match(/filename="([^"]+)"/)?.[1] || "ficha.pdf",
                });
                a.click();
                setTimeout(() => URL.revokeObjectURL(a.href), 1000);
            } catch {
                toast("Não foi possível gerar o PDF. Tente novamente.");
            } finally {
                botao.disabled = false;
            }
        };
        $("#toBoard").onclick = () => {
            if (caso) location.hash = "caso/" + caso;
            else start(p.documento);
        };
        const offers = $("#pfOptions");
        // A primeira leitura da ficha independe de orçamento, preços e ofertas.
        let stock;
        function loadCatalog() {
            if (stock) return stock;
            observer?.disconnect();
            const places = el.querySelector("#pfPlaces");
            const actions = el.querySelectorAll(".pfAvailability");
            const ocupados = [...actions, places].filter(Boolean);
            for (const item of ocupados) {
                item.setAttribute("aria-busy", "true");
                const aviso = document.createElement("span");
                aviso.className = "es-leitor";
                aviso.textContent = item === places ? "Carregando Regiões" : "Carregando Disponibilidade";
                item.replaceChildren(aviso);
            }
            stock = aguardar(offers, api("/catalogo/" + p.id), {
                nome: "Catálogo",
                desenhar() {
                    for (const item of actions) item.insertAdjacentHTML("beforeend", caixa("100%", "var(--action-height)"));
                    if (places) places.insertAdjacentHTML("beforeend", data.locais.map(({ municipio }) =>
                        `<span>${barra((municipio ? 6 + municipio.length * .54 : 5) + "em")}${caixa(16)}</span>`).join(""));
                    return repetir(totalAssuntos, i => linha(caixa(18) + barra(102 + i % 4 * 20) + barra(22), "es-assunto"));
                },
                pronto(catalog) {
                    updatePresets(catalog);
                    profileLimits();
                    return catalog;
                },
            }).catch((error) => {
                stock = null;
                if (offers.isConnected) {
                    for (const row of actions) row.textContent = "Catálogo não carregado";
                    if (places) places.textContent = "Catálogo não carregado";
                    offers.innerHTML = '<small role="alert">Não foi possível carregar as fontes.</small> <button type="button" class="plain">Tentar Novamente</button>';
                    offers.querySelector("button").onclick = requestCatalog;
                }
                throw error;
            }).finally(() => {
                for (const item of ocupados) item.removeAttribute("aria-busy");
            });
            return stock;
        }
        function requestCatalog() {
            if (offers.isConnected) loadCatalog().catch(() => {});
        }
        const nomeBotao = $("#pfNameSources");
        function fontesDoNome() {
            const corpo = document.createElement("div");
            corpo.className = "modoEstudio";
            corpo.innerHTML = `<dl class="modoDados"><div><dt>Nome</dt><dd>${esc(displayName)}</dd></div>
                <div><dt>${docType}</dt><dd>${esc(fmt(p.documento))}</dd></div></dl>${evidence({ fontes: nameSources })}`;
            const lista = corpo.querySelector(".pfEvidence");
            lista.className = "modoLista";
            for (const link of lista.querySelectorAll("a")) {
                if (!link.querySelector(".stamp")) link.prepend(estudioModos.selo("doc"));
            }
            lista.onclick = event => abrirResultado(event, consultarPessoa, fontesDoNome);
            EstudioGaveta.abrir({
                tamanho: "menor", titulo: "Fontes do Nome", selo: estudioModos.selo("identidade"),
                corpo, origem: nomeBotao,
            });
        }
        nomeBotao?.addEventListener("click", fontesDoNome);
        const cadastro = pj ? "Situação do CNPJ" : "Situação do CPF";
        const checks = {
            parentes: ["Contatos e Parentes", [["investigativa_cpf", "Fonte Privada"]]],
            quod: ["Cadastro Quod", [["cadastro_quod", "Endereços e Telefones"]]],
            complemento: ["Complementar Dados Pessoais", complements],
            obito: ["Consulta de Óbito", [["obito", "Óbito por CPF"], ["obito_registro", "Localizar Registro de Óbito"]]],
            cadastro: [cadastro, [[pj ? "cadastro" : "cadastro_pf", cadastro]]],
        };
        for (const button of el.querySelectorAll("[data-check]")) {
            button.onclick = async () => {
                const key = button.dataset.check;
                const [titulo, lista] = checks[key];
                const fontes = [...lista];
                if (key === "obito") {
                    const catalog = await loadCatalog().catch(() => null);
                    if (!button.isConnected) return;
                    if (completed.has("obito_parentescos"))
                        fontes.push(["obito_parentescos", "Óbito e Parentesco"]);
                    if (catalog?.some(c => c.chave === "cadastro_pf") || (d.obito && completed.has("cadastro_pf")))
                        fontes.push(["cadastro_pf", "CPF na Receita, indicação do ano de óbito"]);
                }
                consultarPessoa({
                    familia: "avulsa", titulo, fontes: fontes.map(([chave]) => chave),
                    rotulos: Object.fromEntries(fontes.map(([chave, ...detalhes]) => [chave, detalhes])),
                });
            };
        }
        // A região da CND vem dos endereços da ficha, de preferência com município.
        const regiao = (data.locais || []).find((l) => l.municipio) || data.locais?.[0];
        const semRegiao = {
            cnd_estadual: !data.locais?.some((l) => l.chave === "cnd_estadual" && l.uf === regiao?.uf),
            cnd_municipal: !regiao?.municipio,
        };
        function updateCategorias(byKey) {
            for (const button of el.querySelectorAll("[data-completar]")) {
                const title = button.dataset.completar;
                const fontes = faltas.get(title).filter(([chave]) => byKey.has(chave));
                // Sem fonte, o botão some e o espaço fica: a ficha não pula com o catálogo.
                button.disabled = !fontes.length;
                const chaves = fontes.map(([chave]) => chave);
                const local = chaves.some((chave) => chave in semRegiao) ? regiao : null;
                button.onclick = () => consultarPessoa({
                    familia: "avulsa", titulo: "Completar " + title, simbolo: "brilho", fontes: chaves,
                    uf: local?.uf, municipio: local?.municipio,
                    // O cartório cobra emolumento. A CND sem endereço na ficha não tem região.
                    desmarcadas: chaves.filter((chave) => chave === "pesquisa_previa_bens" || semRegiao[chave]),
                    rotulos: Object.fromEntries(fontes.map(([chave, ...detalhes]) => [chave, detalhes])),
                });
            }
        }
        function updateSummary(byKey) {
            const missing = [...presets].filter(key => !completed.has(key)
                && !["Consulta em andamento", "Consulta indisponível"].includes(results.get(key)?.estado));
            const pending = missing.map(key => byKey.get(key)).filter(Boolean);
            const estimation = window.estimarCotaConsultas?.(pending.map(source => ({
                alvo: 0, cota: source.cota, valor: source.valor == null ? null : Math.round(source.valor * 100),
            })));
            const covered = estimation?.cobertas || 0;
            const price = $("#pfCompletar .odBotaoPreco");
            price.hidden = !covered;
            price.textContent = covered ? covered + " na Cota" : "";
            if (remaining) {
                const count = remaining === 1 ? "Falta 1" : "Faltam " + remaining;
                $("#pfMissing").textContent = count + (covered === remaining
                    ? remaining === 1 ? ", cabe na cota de hoje." : ", todas cabem na cota de hoje."
                    : covered ? ", " + covered + " na cota de hoje." : ". Confira o valor ao completar.");
            }
        }
        function updatePresets(catalog) {
            const byKey = new Map(catalog?.map((c) => [c.chave, c]));
            updateCategorias(byKey);
            if (catalog) updateSummary(byKey);
            const quota = (source) => source?.cota ? offerAmount(source) : "";
            for (const button of el.querySelectorAll("[data-judicial]")) {
                const index = button.dataset.judicial;
                const fontes = catalog.filter(c => matchesCourt(index, c.chave)).map(c => c.chave);
                button.disabled = !fontes.length;
                button.onclick = () => consultarPessoa({ familia: "processos", fontes, titulo: judicial[index][0] });
                if (button.disabled) {
                    button.title = "Indisponível";
                    button.querySelector("svg")?.remove();
                    button.insertAdjacentHTML("beforeend", icon("indisponivel"));
                }
            }
            const places = el.querySelector("#pfPlaces");
            if (places) {
                const links = (data.locais || []).flatMap(({ chave, uf, municipio }) => {
                    const source = byKey.get(chave);
                    if (!source) return [];
                    const title = municipio ? municipio + "/" + uf : uf;
                    return [`<button type="button" data-consultar="${esc(chave)}" data-uf="${esc(uf)}" data-municipio="${esc(municipio)}" aria-haspopup="dialog">CND de ${esc(title)}${quota(source)}${icon("arrow")}</button>`];
                });
                if (links.length) places.innerHTML = links.join("");
                else places.closest(".pfRow").remove();
            }
            const quod = el.querySelector('[data-check="quod"]');
            if (quod && !completed.has("cadastro_quod") && results.get("cadastro_quod")?.estado !== "Consulta em andamento") {
                const source = byKey.get("cadastro_quod");
                if (source) {
                    // O selo compartilhado conserva o período, a descrição acessível e qualquer excedente.
                    quod.insertAdjacentHTML("beforeend", quota(source));
                } else {
                    quod.disabled = true;
                    quod.innerHTML = icon("indisponivel") + (catalog ? "Quod Indisponível" : "Catálogo não carregado");
                }
            }
            for (const item of el.querySelectorAll(".pfRow[data-preset]")) {
                const key = item.dataset.preset;
                const c = byKey.get(key);
                if (item.closest(".pfOffline")) {
                    item.querySelector(".pfAvailability").textContent = "Fora do Ar";
                    continue;
                }
                const state = item.querySelector(".pfAvailability");
                if (results.get(key)?.estado === "Consulta em andamento") {
                    state.textContent = "Em andamento";
                } else if (!catalog) {
                    state.textContent = "Catálogo não carregado";
                } else if (!c) {
                    state.outerHTML = `<button type="button" disabled class="offerPrice odBotao" title="Indisponível para nova consulta">${icon("indisponivel")}Indisponível</button>`;
                } else if (completed.has(key)) {
                    const price = offerAmount(c, "Reconsultar", true);
                    const label = esc(c.preco_label || "Reconsultar");
                    state.outerHTML = `<button class="offerPrice odBotao" type="button" data-consultar="${esc(key)}" aria-haspopup="dialog" title="Consultar Novamente, ${label}" aria-label="Consultar Novamente, ${esc(tituloEstudio(c.nome))}, ${label}">${icon("renovar")}<span class="odBotaoPreco">${price}</span></button>`;
                } else {
                    const name = item.querySelector(".offerInfo");
                    if (c.marca?.logo) {
                        const symbol = item.querySelector(".pfLabel .symbol");
                        if (symbol) symbol.outerHTML = `<span class="odLogo">${mark(c.marca)}</span>`;
                    }
                    name.title = tituloEstudio(c.nome);
                    name.textContent = tituloEstudio(c.nome);
                    // Título, órgão e marca da linha já identificam a fonte. O nome fica só para a busca da ficha.
                    name.hidden = true;
                    const label = esc(c.preco_label || "Consultar");
                    state.outerHTML = `<button class="offerPrice odBotao" type="button" data-consultar="${esc(key)}" aria-haspopup="dialog" title="${label}" aria-label="Consultar, ${esc(tituloEstudio(c.nome))}, ${label}">${icon("busca")}Consultar<span class="odBotaoPreco">${offerAmount(c, "", true)}</span></button>`;
                }
            }
            if (!catalog) {
                $("#allSources").hidden = true;
                offers.innerHTML = "<small>Não foi possível carregar as fontes.</small>";
                return;
            }
            // Disponíveis pelo catálogo completo, sem atalhos em “Mais consultas”.
            const catalogOnly = new Set([
                "registradores_matricula", "registradores_certidao", "bcb_valores_receber",
                "confirmacao_veicular", "jucesp_nire_socio", "pge_sp_divida_ativa",
                "sefaz_sp_cadin", "pref_sp_cadin", "sefaz_mg_cadin", "sefaz_mg_protesto",
                "pge_sp_cndt", "car_imovel", "car_demonstrativo",
            ]);
            const topics = new Map();
            for (const c of catalog) {
                if (presets.has(c.chave) || results.has(c.chave) || catalogOnly.has(c.chave)) continue;
                const title = c.grupo || "Outras Fontes";
                if (!topics.has(title)) topics.set(title, []);
                topics.get(title).push(c);
            }
            totalAssuntos = topics.size;
            $(".pfOffers").dataset.loaded = "1";
            offers.innerHTML = [...topics].sort(([a], [b]) => a.localeCompare(b, "pt-BR")).map(([title, items]) => {
                const glyph = /judic|process|justi/i.test(title) ? "processo"
                    : /imóv|rural|patrim/i.test(title) ? "home"
                    : /crédito|passivo|dívida/i.test(title) ? "wallet"
                    : /pessoa/i.test(title) ? "pessoa" : "doc";
                const links = items.map((c) =>
                    `<button type="button" class="pfOffer" title="${esc(tituloEstudio(c.nome))}" data-consultar="${esc(c.chave)}" aria-haspopup="dialog">${mark(c.marca)}<span class="grow">${info(tituloEstudio(c.nome), c.marca?.nome || c.esfera)}${c.preco_label ? `<small class="offerAmount">${offerAmount(c)}</small>` : ""}</span>${icon("arrow")}</button>`
                ).join("");
                return `<details class="pfTopic"><summary>${icon(glyph)}<strong>${esc(tituloEstudio(title))}</strong><b></b>${icon("arrow")}</summary>${links}<button class="plain" type="button"></button></details>`;
            }).join("");
            offers.onclick = (event) => {
                const button = event.target.closest(".pfTopic button.plain");
                if (!button) return;
                const topic = button.closest("details");
                if (!topic.toggleAttribute("data-expanded")) topic.querySelector("summary").focus();
                filterProfile();
            };
        }
        const needsCatalog = "[data-preset], [data-completar], [data-judicial], #pfPlaces, [data-check=quod], .pfOffers";
        if (initialCatalog) {
            stock = Promise.resolve(initialCatalog);
            updatePresets(initialCatalog);
            profileLimits();
        } else if ("IntersectionObserver" in window) {
            observer = new IntersectionObserver((rows) => {
                if (rows.some((row) => row.isIntersecting)) requestCatalog();
            }, { root: el, rootMargin: "240px" });
            for (const row of el.querySelectorAll(needsCatalog)) observer.observe(row);
        } else requestCatalog();
        for (const input of el.querySelectorAll("#pfFind, #pfExplore"))
            input.addEventListener("input", requestCatalog, { once: true });
        for (const button of el.querySelectorAll(".pfFilters [data-mode], [data-index]"))
            button.addEventListener("click", requestCatalog, { once: true });
        $("#pfSummaryConsult").onclick = () => {
            options.open = false;
            consultarPessoa({ nova: true });
        };
        $("#pfCompletar").onclick = () => consultarPessoa({ completar: true });
        // O mesmo Próximo Passo da gaveta, abaixo dos imóveis. Um pedido feito na gaveta muda a
        // revisão das leituras: ao fechar, a ficha relê o histórico e o passo some.
        const lugarPasso = $("[data-proximo-bens]");
        const lotePasso = pesquisaBens?.detalhes_url?.match(/\/consulta\/lote\/(\d+)/)?.[1];
        if (lugarPasso && lotePasso && proximoPasso) {
            let revisao = api.revisao();
            const detalhe = api("/consultas/lote/" + lotePasso);
            const mostrar = async (ficha) => {
                const card = await proximoPasso.matriculas(ficha, await detalhe);
                if (!lugarPasso.isConnected) return;
                lugarPasso.replaceChildren(...[card].filter(Boolean));
                lugarPasso.hidden = !card;
            };
            mostrar(f).catch(() => {});
            window.EstudioGaveta.el.addEventListener("gaveta:fechada", () => {
                if (api.revisao() === revisao) return;
                revisao = api.revisao();
                api("/ficha/" + p.id).then(mostrar).catch(() => {});
            }, { signal: passo.signal });
        }
        $("#allSources").onclick = async (evento) => {
            options.open = false;
            const origem = evento.currentTarget;
            const sheet = document.createElement("div");
            sheet.id = "sheet";
            const mostrar = () => consultarPessoa({
                listaFontes: sheet, titulo: "Todas as Fontes", origem,
            });
            mostrar();
            sheet.innerHTML = esqueletoEstudio.naGaveta("Fontes");
            try {
                const cat = await loadCatalog();
                if (!sheet.isConnected || !origem.isConnected) return;
                const voltar = () => {
                    mostrar();
                    sheet.querySelector("#find").focus({ preventScroll: true });
                };
                catalogSheet(sheet, cat, "", f, linksByNode.get(rede.raiz) || [], null, consultarPessoa, voltar);
                EstudioGaveta.chegar();
                sheet.querySelector("#find").focus({ preventScroll: true });
            } catch (e) {
                if (sheet.isConnected && e.name !== "AbortError") sheet.textContent = e.message;
            }
        };
        if (restore) {
            if (restore.draft !== undefined && (position || restore.revision === revision)) {
                note.value = restore.draft;
                saved.textContent = "Alterações pendentes";
            }
            find.value = restore.term;
            $("#pfExplore").value = restore.explore || "";
            for (const topic of all(".pfTopic")) {
                const state = restore.topics?.get(topic.querySelector("strong").textContent);
                topic.open = !!state;
                topic.toggleAttribute("data-expanded", !!state?.expanded);
            }
            apply(restore.mode);
            all(".pfMore").forEach((b, i) =>
                b.setAttribute("aria-expanded", String(!!restore.expanded[i])),
            );
            profileLimits();
            if (restore.view) view(restore.view);
            el.scrollTop = restore.top;
            el.onscroll?.();
            if (restore.focus) $(restore.focus)?.focus({ preventScroll: true });
        }
        // Mantém a ficha utilizável enquanto as leituras chegam. Capture a posição
        // só ao substituir o conteúdo e descarte respostas de uma ficha já fechada.
        reload = async () => {
            try {
                const [fresh, info, catalog] = await Promise.all([
                    api("/ficha/" + p.id), api(path, contextoPerfil()), api("/catalogo/" + p.id).catch(() => null),
                ]);
                if (!offers.isConnected) return;
                const active = document.activeElement;
                const keys = ["consultar", "uf", "municipio", "check", "judicial", "completar"].filter(k => k in active.dataset);
                const focus = active.id ? "#" + CSS.escape(active.id) :
                    keys.map(k => `[data-${k}="${CSS.escape(active.dataset[k])}"]`).join("");
                const state = {
                    ...capture(), focus, view: Number($(".odAbas .on").dataset.view), explore: $("#pfExplore").value,
                    topics: new Map(all(".pfTopic[open]").map(t => [
                        t.querySelector("strong").textContent, { expanded: t.hasAttribute("data-expanded") },
                    ])),
                };
                leave();
                profilePage(el, fresh, info, state, catalog);
            } catch (e) {
                if (offers.isConnected && e.name !== "AbortError") toast("Não foi possível atualizar a ficha. Tente novamente.");
            }
        };
    }
    return { opening, identify, show: profilePage, leave, refresh: () => reload?.() };
}
