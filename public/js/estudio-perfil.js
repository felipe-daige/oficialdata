// Carregado na primeira abertura de uma ficha.
export function createProfile({
    $, all, setHeader, api, toast, esc, escapeHtml, fmt, icon, start, src, normalizeText,
    kind, label, nodeDocument, nodeDocumentLine, nodeAvatar, contactActions, copyContact, contactText, seenDate, catalogSheet,
    mark, dateKey, familyEdge, identityFields, identityValue, identityBadges, badge, resultBadge, entries, shortDate, shortSource,
    profileTrail, wide, fieldKey, sourceKeys, agreement, parentRoles, badgeStyle, offerAmount,
}) {
    let observer;
    function leave() {
        observer?.disconnect();
        observer = null;
    }
    function opening(el, { p, dados }) {
        el.innerHTML = '<div id="pfV4"><div class="vMain"><article class="vHero">' +
            '<h1>' + esc(p.nome || dados.resumo?.nome || fmt(p.documento)) + '</h1>' +
            '<span>' + esc(fmt(p.documento)) + '</span>' +
            '<div id="profileWait" role="status">Atualizando a ficha…</div></article></div></div>';
    }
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
        const extra = $(".pfOffers");
        const explore = $("#pfExplore");
        explore.closest("label").hidden = !!q || !$(".pfTopic");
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
            const more = group.querySelector("button");
            more.hidden = count <= 5;
            more.textContent = group.hasAttribute("data-expanded") ? "Mostrar menos" : `Ver mais ${count - 5}`;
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
            ".pfSection:not([hidden]), .pfOffers:not([hidden])",
        );
    }
    function profileNav() {
        const nav = $("#pfNav"),
            dialog = $("#pfJump"),
            content = $("#content");
        const sections = all(".pfSection, .pfOffers");
        const targets = [];
        const menu = $(".pfIndex");
        menu.replaceChildren();
        for (const section of sections) {
            const rows = [...section.querySelectorAll(".pfRow")];
            if (!rows.length && !section.classList.contains("pfOffers")) continue;
            const title = section.querySelector("h2").textContent;
            const b = document.createElement("button");
            const total = section.querySelectorAll("[data-preset]").length;
            const done = section.querySelectorAll("[data-completed]").length;
            b.title = done + " de " + total + " consultas concluídas, incluindo indisponíveis no total";
            b.innerHTML =
                icon(section.dataset.kind) + esc(title) +
                (total ? `<span>${done}/${total}</span>` : "");
            if (!total) b.title = title;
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
        dialog.innerHTML =
            `<div class="line"><h2>Nesta ficha</h2><button aria-label="Fechar">${icon("cross")}</button></div>` +
            targets
                .map(
                    (t, i) =>
                        `<button class="jumpTo" data-jump="${i}">${icon(t.dataset.kind || "doc")}${esc(t.querySelector("h2,.pfLabel").textContent)}</button>`,
                )
                .join("");
        nav.querySelector("[data-index]").onclick = () => dialog.showModal();
        dialog.onclick = (e) => {
            const b = e.target.closest("button");
            if (!b) return;
            dialog.close();
            if (b.dataset.jump) jump(targets[Number(b.dataset.jump)]);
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
            for (const b of menu.children)
                b.classList.toggle(
                    "on",
                    !!current &&
                        b.textContent.startsWith(
                            current.querySelector("h2").textContent,
                        ),
                );
        };
        content.onscroll = highlight;
        highlight();
    }
    wide.addEventListener("change", profileLimits);
    function profileLimits() {
        for (const row of all(".pfRow")) {
            if (row.hasAttribute("data-offer")) continue;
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
                else row.querySelector(".pfData").append(button);
            }
            button.hidden = false;
            const noun = {
                home: "endereços",
                telefone: "telefones",
                email: "e-mails",
            }[row.dataset.kind];
            const update = (expanded) => {
                items.forEach((el, i) => (el.hidden = i >= limit && !expanded));
                button.setAttribute("aria-expanded", String(expanded));
                const more =
                    contact && !wide.matches
                        ? `Ver todos os ${items.length} ${noun}`
                        : `Ver mais ${items.length - limit}`;
                button.innerHTML = `${expanded ? "Mostrar menos" : more}${icon("arrow")}`;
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
    function profilePage(el, f, data) {
        const { rede, pessoas, caso } = data,
            estado = data.estado || {},
            { p, dados: d } = f;
        const nodes = new Map(rede.nos.map((n) => [n.id, n]));
        const root = nodes.get(rede.raiz) || {};
        const profileType = identidadeEstudio.tipo(p.tipo_pessoa || root.tipo_pessoa, p.documento);
        const pj = profileType === "PJ";
        const name =
            p.nome ||
            d.resumo?.nome ||
            root.rotulo ||
            (pj ? "Empresa" : "Pessoa");
        const displayName = tituloEstudio(name);
        const path = "/perfil/" + p.id,
            marks = { ...estado.marcas };
        const titleDoc = (pj ? "CNPJ " : "CPF ") + fmt(p.documento);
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
            `<span class="vInline">${icon("link")}${esc(text)}</span>`;
        const row = (glyph, title, items, limit = 3, footer = "") =>
            items.length || footer
                ? `<div class="pfRow" data-kind="${glyph}" data-limit="${limit}"><div class="pfLabel"><span class="symbol">${icon(title === "Endereços" || title === "Sede" ? "pin" : glyph)}</span>${esc(title)}</div><div class="pfData">${items.map((item) => `<div class="pfItem">${item}</div>`).join("")}${footer}</div></div>`
                : "";
        const section = (glyph, title, body) =>
            `<article class="pfSection vSheet" data-kind="${glyph}"><div class="vHeading"><h2>${title}</h2>${title === "Onde encontrar" && groups.home.length ? `<button id="pfAddressHistory" class="plain">${icon("clock")} Histórico</button>` : ""}</div>${body}</article>`;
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
                    const date = source === e.fonte ? e.visto_em : null;
                    if (!item.sources.get(source)) item.sources.set(source, date);
                }
                for (const other of sharedWith(n)) item.others.set(other.id, other);
            }
            const dateLabel = (date) => date ? ` · <span class="seenDate">${esc(date)}</span>` : "";
            const values = [...items.values()].map(({ n, e, sources, others: people }) => {
                const others = [...people.values()];
                const origins = sources.size > 1
                    ? [...sources].map(([key, date]) => esc(src(key)) + dateLabel(date)).join(" + ")
                    : esc(shortSource(e)) + dateLabel(e.visto_em);
                const shared = others.length
                    ? `${k === "telefone" ? "Telefone" : k === "home" ? "Endereço" : "E-mail"} em comum com ${tituloEstudio(others[0].rotulo)}${others.length > 1 ? " e mais " + (others.length - 1) : ""}`
                    : "";
                return `<div class="pfContact" data-contact-id="${esc(n.id)}">
                ${sourceMarks(sources.size ? sources.keys() : [e.fonte || e.origem])}
                <div class="grow"><span class="pfValue">${contactText(label(n), k === "home")}</span><small>${origins}</small>
                ${agreement([...sources.keys()])}${shared && pessoas[others[0].id] ? `<a href="#perfil/${Number(pessoas[others[0].id])}">${hint(shared)}${icon("arrow")}</a>` : shared ? hint(shared) : ""}<span class="pfState"></span></div>

                ${contactActions(label(n))}</div>`;
            });
            if (k !== "home") return row(k, title, values);
            const key = "cadastro_quod";
            presets.add(key);
            const previous = completed.has(key);
            const pending = results.get(key)?.estado === "Consulta em andamento";
            const action = `<div class="pfRowActions"><button type="button" class="plain" data-check="quod" data-preset="${key}" ${previous ? "data-completed" : ""} aria-haspopup="dialog">${icon(pending ? "clock" : previous ? "doc" : "busca")}${pending ? "Quod · Em andamento" : previous ? "Ver consulta Quod" : "Consultar Quod"}</button></div>`;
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
                        .join(" · ");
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
                    return `<${tag} class="pfRelation" ${href ? `href="${href}"` : ""}><div class="grow">${info(label(n), sub.join(" · "))}${details ? `<small>${esc(details)}</small>` : ""}${firm ? hint("Vínculo com " + firm.rotulo) : ""}</div>${href ? icon("arrow") : ""}</${tag}>${agreement([...keys, ...cited])}${evidence(parent)}`;
                }), 3, footer,
            );
        const status = pj ? root.meta?.situacao_cadastral : d.situacao;
        const tags = [
            identityBadges(pj, status, d.obito, true),
            groups.law.length &&
                badge(
                    groups.law.length +
                        (groups.law.length === 1 ? " processo" : " processos"),
                    "orange",
                ),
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
                const title = [tituloEstudio(h.origem), h.consultado_em].filter(Boolean).join(" · ");
                const name = shortNames.get(h.chave) || tituloEstudio(h.origem);
                return `<a class="pfSignal" data-source="${esc(h.chave)}" href="${escapeHtml(h.detalhes_url)}" title="${esc(title)}">${resultBadge(h, name + " · ")}</a>`;
            });
        const signals = alerts.slice(0, 3).join("") + (alerts.length > 3
            ? `<details><summary>+${alerts.length - 3} ${alerts.length === 4 ? "alerta" : "alertas"}</summary>${alerts.slice(3).join("")}</details>`
            : "");
        const resultLink = (h) => {
            return `<a class="pfRelation pfResult" href="${escapeHtml(h.detalhes_url)}">${mark(brandFor(h.chave))}<div class="grow">${info(tituloEstudio(h.origem), h.consultado_em)}${resultBadge(h)}</div>${icon("arrow")}</a>`;
        };
        // A lista da ficha independe da vitrine. Apenas o catálogo atual libera a ação.
        const presets = new Set();
        function preset(key, title, glyph, source) {
            presets.add(key);
            const previous = completed.get(key);
            const label = `<div class="pfLabel"><span class="symbol">${icon(glyph)}</span>${title}</div>`;
            if (previous)
                return `<div class="pfRow" data-kind="${glyph}" data-preset="${key}" data-completed data-limit="1">${label}<div class="pfData"><div class="pfItem">${resultLink(previous)}<small class="pfAvailability"></small></div></div></div>`;
            return `<div class="pfRow offerLine" data-kind="${glyph}" data-preset="${key}" data-offer>${label}<span class="offerInfo">${source}</span><span class="pfAvailability">Carregando…</span></div>`;
        }
        const familyHistory = !pj && groups.family.length > 0 && completed.has("investigativa_cpf");
        if (familyHistory) presets.add("investigativa_cpf");
        const familyAction = familyHistory
            ? `<div class="pfRowActions"><button type="button" class="plain" data-check="parentes" data-preset="investigativa_cpf" data-completed aria-haspopup="dialog">${icon("doc")}Contatos e Parentes${results.get("investigativa_cpf")?.estado === "Consulta em andamento" ? " · Em andamento" : ""}</button></div>`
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
            const tone = count > 1 ? "green" : "gray";
            const text = count === 1 ? "1 fonte" : count + " fontes";
            return `<button type="button" id="pfNameSources" class="badge" data-tone="${tone}" style="${badgeStyle(tone)}" aria-label="${text} para o nome. Ver origens e datas" aria-haspopup="dialog" aria-controls="pfCheckDialog">${icon(count > 1 ? "check" : "doc")}${text}${icon("arrow")}</button>`;
        }
        const parents = new Set(groups.family.filter(({ e }) => e.de === root.id)
            .map(({ e }) => parentRoles[e.vinculo]).filter(Boolean));
        const present = new Set([...parents, ...identity.map((v) => v.label)]);
        if (p.nome || d.resumo?.nome) present.add("Nome");
        const complements = [
            ["cadastro_pf", "Receita Federal", ["Nome", "Nascimento", "Mãe", "Inscrição no CPF"]],
            ["cadastro_quod", "Quod", ["Nome", "Nascimento"]],
            ["investigativa_cpf", "Fonte privada", ["Nome", "Nascimento", "Mãe", "Pai", "Profissão", "Estado civil", "Nacionalidade", "Escolaridade"]],
            ["renda_presumida", "Sollos · estimativa", ["Profissão", "Fonte de renda"]],
        ].flatMap(([key, title, fields]) => {
            const missing = fields.filter((label) => !present.has(label));
            return missing.length ? [[key, title, missing.map(tituloEstudio).join(" · ")]] : [];
        });
        function evidence(field) {
            const sources = field?.fontes || [];
            if (!sources.length) return "";
            const links = sources.map((source) => {
                const date = source.consultado_em?.split(" ")[0] || "Data não informada";
                const text = source.origem + " · " + date;
                return `<a href="${escapeHtml(source.detalhes_url)}" title="${esc(source.consultado_em || text)}">${sourceMarks([source.chave])}<span>${esc(text)}</span>${icon("arrow")}</a>`;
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
                    ${info(identityValue(field))}
                    ${evidence(field) || "<small>Quadro · data não informada</small>"}</div>`;
            });
            const action = complements.length
                ? shortcuts("Campos ausentes", "identidade", `<button type="button" data-check="complemento" aria-haspopup="dialog">${icon("busca")}Complementar dados pessoais</button>`) : "";
            return row("identidade", "Dados Pessoais", values, Math.max(4, fields.filter(conflicts).length)) + action;
        }
        const isJudicial = (key) => /^(tj|trf|pdpj_processos_|certidao_(tj|trf))/.test(key);
        const judicial = [
            ["Estadual", /^(tj|certidao_tj|pdpj_processos_tj)/],
            ["Federal", /^(trf|certidao_trf|pdpj_processos_trf)/],
            ["Execuções fiscais", /execucao_fiscal/],
            ["Execuções patrimoniais", /execucao_patrimonial/],
            ["Inventários", /inventario/],
            ["Falência e insolvência", /falencia|insolvencia/],
            ["Cíveis", /civel/],
            ["Criminais", /criminal|folha_corrida/],
        ];
        const matchesCourt = (index, key) => isJudicial(key) && judicial[index][1].test(key);
        const shortcuts = (title, glyph, content) =>
            `<div class="pfRow pfChoices" data-offer data-kind="${glyph}"><div class="pfLabel"><span class="symbol">${icon(glyph)}</span>${title}</div><div class="pfLinks">${content}</div></div>`;
        const judicialLinks = judicial.map(([title], i) =>
            `<button type="button" disabled data-judicial="${i}">${title}${icon("arrow")}</button>`).join("");
        const localLinks = (data.locais || []).length
            ? shortcuts("CND por região", "pin", '<span id="pfPlaces">Carregando regiões…</span>') : "";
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
            ["inpi_marcas_titular", "Marcas", "INPI · Marcas por titular"],
            ["pesquisa_previa_bens", "Imóveis", "Pesquisa de matrículas por UF"],
        ];
        const integrity = [
            ["improbidade", "Improbidade", "CNJ"],
            ["ceis", "CEIS", "Inidôneos e suspensos"],
            ["cnep", "CNEP", "Empresas punidas"],
            ["tcu_contas_irregulares", "TCU", "Contas irregulares"],
        ];
        const rowsFor = (entries, glyph) =>
            entries.map(([key, title, source]) => preset(key, title, glyph, source)).join("");
        const historyRows = (court) => row("doc", "Histórico", [...results.values()]
            .filter((h) => isJudicial(h.chave) === court && (!presets.has(h.chave) || completed.get(h.chave) !== h))
            .map(resultLink));
        const body =
            section("pin", "Onde encontrar",
                contacts("home", pj ? "Sede" : "Endereços") +
                contacts("telefone", "Telefones") + contacts("email", "E-mails")) +
            section(pj ? "empresa" : "pessoa", pj ? "Cadastro da Empresa" : "Identidade e Dados Pessoais",
                (pj ? preset("cadastro", "CNPJ e Sócios", "doc", "Cadastro e quadro societário")
                    : preset("cadastro_pf", "Situação do CPF", "doc", "Receita Federal")) +
                (pj ? row("doc", "CNPJ", [
                    status ? info(status) : "",
                    ...identity.filter((v) => v.valor && !sameValue(v.valor, name)).map((v) => info(identityValue(v), tituloEstudio(v.label))),
                ].filter(Boolean), 1) : personalRows())) +
            section("users", pj ? "Relacionamentos" : "Família e Relacionamentos",
                relatedRow("family", "Parentes", "pessoa", familyAction) +
                relatedRow("others", "Vínculos", "rede") +
                (pj || familyHistory ? "" : preset("investigativa_cpf", "Contatos e Parentes", "email", "Contatos, endereços e parentes pelo CPF"))) +
            section("empresa", "Empresas e Vínculos Societários",
                relatedRow("company", pj ? "Sócios e Empresas" : "Empresas", "empresa") +
                preset("participacao_societaria", "Empresas", "empresa", "Participação societária na base nacional da Receita")) +
            section("home", "Patrimônio e ativos", relatedRow("asset", "Bens", "home") + rowsFor(assets, "home")) +
            section("wallet", "Perfil econômico",
                (d.renda != null ? row("wallet", "Renda presumida", [info(d.renda, "Estimativa")]) : "") +
                (pj ? "" : preset("renda_presumida", "Renda presumida", "wallet", "Renda presumida e classe econômica"))) +
            section("wallet", "Dívidas e restrições", rowsFor(debts, "wallet")) +
            section("doc", "Regularidade fiscal e trabalhista", rowsFor(fiscal, "doc") + localLinks) +
            section("processo", "Processos judiciais",
                relatedRow("law", "Processos", "processo") +
                preset("tjsp_eproc_distribuicao_primeiro_grau", "TJSP", "processo", "eproc · Distribuição de 1º grau") +
                historyRows(true) + shortcuts("Por finalidade", "busca", judicialLinks)) +
            section("list", "Integridade e sanções", rowsFor(integrity, "doc")) +
            section("doc", "Outras consultas", historyRows(false));
        const progress = [...presets].filter((key) => completed.has(key)).length;
        const monitor =
            "/app/monitoramento/contratar?documento=" +
            encodeURIComponent(p.documento);
        const originLogo = (edge) =>
            sourceMarks([edge.fonte || edge.origem, ...(edge.fontes || [])]) ||
            mark(null, edge.investigacao_id ? "rede" : "doc");
        const originRows = f.origens
            .map(
                (o) =>
                    `<div class="pfOrigin">${originLogo(o)}<div class="grow">${info(tituloEstudio(o.papel), [src(o.fonte), shortDate(o.created_at), o.partida && "Via " + tituloEstudio(o.partida)].filter(Boolean).join(" · "))}${o.lote || o.investigacao_id ? `<a class="link" href="${o.lote ? "/app/consulta/lote/" + Number(o.lote) : "#caso/" + Number(o.investigacao_id)}">${esc(o.nome || "Ver consulta")} ${icon("arrow")}</a>` : ""}</div></div>`,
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
            ? `<div class="stem vShared"></div><div class="vNode">${nodeAvatar(sharedPhone)}<span class="warn">Telefone em comum</span><b>${esc(label(sharedPhone))}</b>${nodeDocumentLine(sharedPhone)}<small>Indício de vínculo</small>${pessoas[sharedPhone.id] ? `<a class="link" href="#perfil/${Number(pessoas[sharedPhone.id])}">Abrir ficha</a>` : ""}</div>`
            : "";
        const graphNodes = graph
            .map(
                (item, i) =>
                    `<div><div class="stem"></div><div class="vNode">${item && nodeAvatar(item.n) || `<span class="symbol">${icon(["pin", "telefone", "doc"][i])}</span>`}<small>${graphLabels[i]}</small><b>${item ? esc(label(item.n)) : "Sem informação"}</b>${item ? `${nodeDocumentLine(item.n)}<small>${esc([shortSource(item.e), item.e.visto_em].filter(Boolean).join(" · "))}</small><button data-evidence="${i}">Ver origem</button>` : ""}</div>${i === 1 ? sharedNode : ""}</div>`,
            )
            .join("");
        const restore = profileTrail.at(-1)?.from === location.hash ? profileTrail.pop() : null;
        const back = profileTrail.at(-1)?.to === location.hash
            ? { label: "Ficha Anterior", id: "pfReturn", run: () => history.back() }
            : { label: "Pessoas", href: "#pessoas" };
        function profileHeader(index) {
            // A primeira aba já mantém Nova consulta ao lado da busca durante a rolagem.
            setHeader("Ficha", {
                pageTitle: false,
                back,
                actions: index === 0 ? "" :
                    `<button type="button" id="pfConsult" class="primary" aria-haspopup="dialog">${icon("busca")}Consultar</button>`,
            });
            if (index !== 0) $("#pfConsult").onclick = () => openCatalog();
        }
        profileHeader(0);
        el.innerHTML = `<div id="pfV4"><div class="vMain">
        <article class="vHero">
        <div class="vFlex">${identidadeEstudio.avatar(profileType, "vAvatar")}
        <div class="pfIdentity"><small class="pfKicker">${pj ? "Pessoa Jurídica" : "Pessoa Física"}</small><div class="pfName"><h1>${esc(displayName)}</h1>${nameBadge()}</div><div class="vDocument"><button data-copy="${esc(p.documento)}" title="Copiar sem pontuação" aria-label="Copiar ${esc(titleDoc)} sem pontuação">${esc(titleDoc)}<i>${icon("copiar")}</i></button>${!conflictingBirth && d.resumo?.idade ? "<small>" + esc(d.resumo.idade) + " anos</small>" : ""}</div></div>
        <div class="pfOverview">
            <div class="vTags">${tags.join("")}</div>
        </div>
        <details class="vOptions"><summary aria-label="Mais ações">${icon("more")}</summary><div>
        <a href="${monitor}">${icon("bell")}Acompanhar</a>
        <button id="pfPrint">${icon("download")}PDF</button>
        <a href="#casos">Meus Casos</a><a href="#inicio">Início</a>
        </div></details>
        </div>
        ${signals ? `<div class="pfSignals" aria-label="Consultas com resultado irregular">${signals}</div>` : ""}
        <div class="pfMeter"><span><b>${progress} de ${presets.size}</b> consultas previstas concluídas</span>
            <progress max="${presets.size}" value="${progress}" aria-label="Consultas previstas concluídas"></progress></div>
        <div class="vTabs">${["Ficha", "Quadro", "Origens", "Anotações"].map((t, i) => `<button class="${i ? "" : "on"}" data-view="${i}" aria-pressed="${!i}">${icon(["list", "rede", "doc", "note"][i])}${t}</button>`).join("")}</div></article>
        <div data-page="0">
        <div class="vBar pfFilters" id="pfNav">
        <div class="modes" role="group" aria-label="Mostrar na ficha"><button data-mode="all" aria-pressed="true">Tudo</button><button data-mode="results" aria-pressed="false">Resultados</button><button data-mode="new" aria-pressed="false">Consultar</button></div>
        <label class="vFind">${icon("busca")}<input type="search" id="pfFind" placeholder="Buscar" aria-label="Buscar na ficha"></label>
        <button class="indexBtn" data-index aria-label="Ir para uma seção">${icon("list")}</button>
        <button type="button" id="pfSummaryConsult" class="primary" aria-haspopup="dialog">${icon("plus")}Nova consulta</button></div>
        <div class="vLayout profile"><div class="pfPaper">
        <div id="pfEmpty" hidden>Nenhum item neste filtro. <button id="pfClear">Mostrar tudo</button></div>
        ${rede.truncado ? '<div class="notice">Dados parciais nesta ficha.</div>' : ""}
        ${body}<article class="pfOffers vSheet" data-kind="organizar">
            <div class="vHeading"><h2>Explorar por assunto</h2><small id="pfExtraCount" role="status"></small></div>
            <p>Consultas disponíveis fora dos atalhos, sem histórico nesta ficha.</p>
            <label class="vFind">${icon("busca")}<input id="pfExplore" type="search" placeholder="Buscar por fonte ou órgão" aria-label="Buscar nas fontes complementares"></label>
            <div id="pfOptions">Carregando catálogo…</div>
            <p id="pfExtraEmpty" hidden></p>
            <button id="allSources" class="plain">Catálogo completo ${icon("arrow")}</button>
        </article>
        </div><aside><section><h3 class="vFlex">${icon("list")}Nesta ficha</h3><p class="pfProgress">Consultas concluídas / previstas, incluindo indisponíveis</p><nav class="pfIndex"></nav></section>
        <section class="vLog"><h3 class="vFlex">${icon("note")}Caderno</h3><div id="pfRecent"></div><button class="vInline" id="openNotes">Abrir anotações ${icon("arrow")}</button></section>
        </aside></div></div>
        <div data-page="1" hidden><div class="boardBar"><h2>Vínculos em Destaque</h2><button id="toBoard" class="primary">${icon("expandir")}Abrir quadro investigativo</button></div>
        <article class="vGraph"><div class="vNode center">${identidadeEstudio.avatar(profileType, "nodeAvatar")}<b>${esc(displayName)}</b><br>${esc(titleDoc)}</div><div class="stem"></div><div class="branches">${graphNodes}</div></article></div>
        <article data-page="2" class="vSheet more" id="pfSources" hidden><div class="vHeading"><h2>Origens por informação</h2></div>${Object.values(
            groups,
        )
            .flat()
            .map(
                ({ n, e }) =>
                    `<div class="evidence" data-proof="${esc(n.id)}">${originLogo(e)}<div class="grow proofData"><div>${esc(label(n))}<small>${esc(e.fonte_rotulo || shortSource(e))}</small></div>${e.visto_em ? `<small>${esc(e.visto_em)}</small>` : ""}</div></div>`,
            )
            .join("")}
        <h2>Consultas e Casos</h2>${originRows || "<p>Nenhuma origem registrada.</p>"}</article>
        <article data-page="3" class="vSheet notebook" hidden><div class="vHeading"><h2>Anotações da investigação</h2></div>
        <div id="pfHistory"></div><p>Registre tentativas de contato, visitas e próximos passos.</p><textarea id="pfNote" aria-label="Anotações da Ficha" maxlength="10000" placeholder="Escreva uma anotação…">${esc(estado.nota)}</textarea>
        <div class="line"><small id="pfSaved" role="status">Só na sua conta</small><button id="saveNote" class="primary">Salvar</button></div></article>
        </div>
        <dialog id="pfCheckDialog" aria-labelledby="pfCheckTitle">
            <form method="dialog" class="line"><h2 id="pfCheckTitle"></h2><button aria-label="Fechar">${icon("cross")}</button></form>
            <div id="pfCheckBody"></div>
        </dialog></div>
        <dialog id="pfJump" aria-label="Seções da Ficha"></dialog>
        <dialog id="pfRegister" aria-label="Registrar tentativa">
            <form method="dialog" class="line"><h2>Registrar tentativa</h2><button aria-label="Fechar">${icon("cross")}</button></form>
            <p id="pfTarget"></p>
            <button class="secondary" data-choice="confirmado">${icon("check")}Confirmar contato</button>
            <button class="secondary" data-choice="sem_resposta">${icon("calendar")}Sem resposta</button>
            <button class="secondary" data-choice="descartado">${icon("cross")}Descartar contato</button>
        </dialog>
        <dialog id="sourceDialog"><div class="line"><h2>Consultas</h2><button id="closeSources" aria-label="Fechar catálogo">${icon("cross")}</button></div><div id="sheet"></div></dialog>`;
        profileNav();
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
        const options = $(".vOptions");
        options.onkeydown = (e) => {
            if (e.key === "Escape") {
                options.open = false;
                options.querySelector("summary").focus();
            }
        };
        el.querySelector("#pfV4").addEventListener("click", (event) => {
            if (!options.contains(event.target)) options.open = false;
        });
        function view(index) {
            profileHeader(index);
            for (const screen of all("#pfV4 [data-page]"))
                screen.hidden = Number(screen.dataset.page) !== index;
            for (const b of all("#pfV4 [data-view]")) {
                const on = Number(b.dataset.view) === index;
                b.classList.toggle("on", on);
                b.setAttribute("aria-pressed", String(on));
            }
            el.scrollTop = 0;
            if (index === 3) note.focus({ preventScroll: true });
        }
        for (const b of all("#pfV4 [data-view]"))
            b.onclick = () => view(Number(b.dataset.view));
        $("#openNotes").onclick = () => view(3);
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
                profileTrail.push({
                    from: location.hash,
                    to: link.hash,
                    top: el.scrollTop,
                    draft:
                        note.value !== (estado.nota ?? "")
                            ? note.value
                            : undefined,
                    revision,
                    term: find.value,
                    mode: $(".pfFilters [aria-pressed=true]").dataset.mode,
                    expanded: all(".pfMore").map(
                        (b) => b.getAttribute("aria-expanded") === "true",
                    ),
                });
            });
        if (restore) {
            if (restore.draft !== undefined && restore.revision === revision) {
                note.value = restore.draft;
                saved.textContent = "Alterações pendentes";
            }
            find.value = restore.term;
            apply(restore.mode);
            all(".pfMore").forEach((b, i) =>
                b.setAttribute("aria-expanded", String(!!restore.expanded[i])),
            );
            profileLimits();
            el.scrollTop = restore.top;
        }
        const register = $("#pfRegister");
        let contact;
        for (const b of all("[data-register]"))
            b.onclick = () => {
                contact = b.closest(".pfContact").dataset.contactId;
                $("#pfTarget").textContent = label(nodes.get(contact));
                register.showModal();
            };
        for (const b of all("#pfRegister [data-choice]"))
            b.onclick = () => {
                register.close();
                storeProfile(contact, b.dataset.choice, true);
            };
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
                                " · " +
                                (node ? label(node) : "Contato indisponível"),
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
        ) {
            const old = marks[key];
            if (key) {
                if (!value) delete marks[key];
                else marks[key] = value;
                displayMarks();
            }
            const buttons = [save, ...all("[data-register], .pfUndo")];
            buttons.forEach((b) => (b.disabled = true));
            const text = note.value;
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
                estado.nota = text;
                log = result.tentativas || [];
                if (saved.isConnected) displayMarks();
                saved.textContent =
                    note.value === text ? "Salvo" : "Alterações pendentes";
            } catch (err) {
                if (key) {
                    if (old) marks[key] = old;
                    else delete marks[key];
                    if (saved.isConnected) displayMarks();
                }
                saved.textContent = "Não salvo";
                toast(err.message);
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
        $("#pfPrint").onclick = () => {
            options.open = false;
            view(0);
            window.print();
        };
        $("#toBoard").onclick = () => {
            if (caso) location.hash = "caso/" + caso;
            else start(p.documento);
        };
        const dialog = $("#sourceDialog"),
            offers = $("#pfOptions");
        // A primeira leitura da ficha independe de orçamento, preços e ofertas.
        let stock;
        function loadCatalog() {
            if (stock) return stock;
            observer?.disconnect();
            stock = api("/catalogo/" + p.id).then((catalog) => {
                if (offers.isConnected) {
                    updatePresets(catalog);
                    profileLimits();
                }
                return catalog;
            }).catch((error) => {
                stock = null;
                if (offers.isConnected) {
                    for (const row of el.querySelectorAll(".pfAvailability"))
                        row.textContent = "Catálogo não carregado";
                    offers.innerHTML = '<small>Não foi possível carregar as fontes.</small> <button type="button" class="plain">Tentar novamente</button>';
                    offers.querySelector("button").onclick = requestCatalog;
                }
                throw error;
            });
            return stock;
        }
        function requestCatalog() {
            if (offers.isConnected) loadCatalog().catch(() => {});
        }
        const checkDialog = $("#pfCheckDialog");
        const checkBody = $("#pfCheckBody");
        el.querySelector("#pfNameSources")?.addEventListener("click", () => {
            $("#pfCheckTitle").textContent = "Fontes do Nome";
            checkBody.innerHTML = `<p>${esc(displayName)}</p>${evidence({ fontes: nameSources })}`;
            checkDialog.showModal();
        });
        for (const button of el.querySelectorAll("[data-check]")) {
            button.onclick = async () => {
                const death = button.dataset.check === "obito";
                const complement = button.dataset.check === "complemento";
                const family = button.dataset.check === "parentes";
                const quod = button.dataset.check === "quod";
                const title = {
                    parentes: "Contatos e Parentes",
                    quod: "Cadastro Quod",
                    complemento: "Complementar dados pessoais",
                    obito: "Consulta de óbito",
                    cadastro: pj ? "Situação do CNPJ" : "Situação do CPF",
                }[button.dataset.check];
                $("#pfCheckTitle").textContent = title;
                checkBody.textContent = "Carregando…";
                checkDialog.showModal();
                const catalog = await loadCatalog().catch(() => null);
                if (!checkDialog.isConnected || !checkDialog.open || $("#pfCheckTitle").textContent !== title) return;
                const sources = family ? [["investigativa_cpf", "Fonte privada"]] : quod ? [["cadastro_quod", "Endereços e telefones"]] : complement ? complements : death
                    ? [["obito", "Óbito por CPF"], ["obito_registro", "Localizar registro de óbito"]]
                    : [[pj ? "cadastro" : "cadastro_pf", title]];
                if (death && completed.has("obito_parentescos"))
                    sources.push(["obito_parentescos", "Óbito e parentesco"]);
                if (death && (catalog?.some((c) => c.chave === "cadastro_pf") || (d.obito && completed.has("cadastro_pf"))))
                    sources.push(["cadastro_pf", "CPF na Receita · indicação do ano de óbito"]);
                const links = sources.map(([key, label, fields]) => {
                    const source = catalog?.find((c) => c.chave === key);
                    const past = completed.get(key);
                    const pending = results.get(key)?.estado === "Consulta em andamento";
                    const reason = pending ? "Em andamento" : catalog ? "Indisponível" : "Catálogo não carregado";
                    const action = source && !pending
                        ? `<a href="${escapeHtml(source.url)}">${icon("busca")}${past ? "Reconsultar" : "Consultar"}${source.preco_label ? (source.cota ? "" : " · ") + offerAmount(source) : ""}</a>`
                        : `<button disabled>${icon(pending ? "clock" : "indisponivel")}${reason}</button>`;
                    return `<section><strong>${esc(label)}</strong>${fields ? `<small>${esc(fields)}</small>` : ""}${past ? `<a href="${escapeHtml(past.detalhes_url)}">Ver resultado ${esc(past.consultado_em)}${icon("arrow")}</a>` : ""}${action}</section>`;
                });
                const help = family ? "Consulte o resultado anterior ou atualize os contatos e vínculos deste CPF." : quod ? "Consulte os contatos associados a este documento na base da Quod."
                    : complement ? "As fontes abaixo podem preencher os campos indicados. Confira os resultados anteriores antes de consultar novamente."
                    : button.textContent;
                checkBody.innerHTML = `<p>${esc(help)}</p>` + links.join("");
            };
        }
        function updatePresets(catalog) {
            const byKey = new Map(catalog?.map((c) => [c.chave, c]));
            const quota = (source) => source?.cota ? offerAmount(source) : "";
            for (const button of el.querySelectorAll("[data-judicial]")) {
                button.disabled = !catalog?.some((c) => matchesCourt(button.dataset.judicial, c.chave));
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
                    const url = new URL(source.url, location.origin);
                    url.searchParams.set("uf", uf);
                    if (municipio) url.searchParams.set("municipio", municipio);
                    const title = municipio ? municipio + "/" + uf : uf;
                    return [`<a href="${escapeHtml(url.pathname + url.search)}">CND · ${esc(title)}${quota(source)}${icon("arrow")}</a>`];
                });
                if (links.length) places.outerHTML = links.join("");
                else places.closest(".pfRow").remove();
            }
            const quod = el.querySelector('[data-check="quod"]');
            if (quod && !completed.has("cadastro_quod") && results.get("cadastro_quod")?.estado !== "Consulta em andamento") {
                const source = byKey.get("cadastro_quod");
                if (source) {
                    quod.insertAdjacentHTML("beforeend", quota(source));
                } else {
                    quod.disabled = true;
                    quod.innerHTML = icon("indisponivel") + (catalog ? "Quod · Indisponível" : "Catálogo não carregado");
                }
            }
            for (const item of el.querySelectorAll(".pfRow[data-preset]")) {
                const key = item.dataset.preset;
                const c = byKey.get(key);
                const state = item.querySelector(".pfAvailability");
                if (results.get(key)?.estado === "Consulta em andamento") {
                    state.textContent = "Em andamento";
                } else if (!catalog) {
                    state.textContent = "Catálogo não carregado";
                } else if (!c) {
                    state.outerHTML = `<button type="button" disabled class="offerPrice" title="Indisponível para nova consulta">${icon("indisponivel")}Indisponível</button>`;
                } else if (completed.has(key)) {
                    const price = offerAmount(c, "Reconsultar", true);
                    const label = esc(c.preco_label || "Reconsultar");
                    state.outerHTML = `<a class="offerPrice" href="${escapeHtml(c.url)}" title="Consultar novamente · ${label}" aria-label="Consultar novamente · ${esc(tituloEstudio(c.nome))} · ${label}">${icon("renovar")}${price}</a>`;
                } else {
                    const name = item.querySelector(".offerInfo");
                    name.title = tituloEstudio(c.nome);
                    name.innerHTML = `${c.marca?.logo ? mark(c.marca) : ""}<span>${esc(tituloEstudio(c.nome))}</span>`;
                    const label = esc(c.preco_label || "Consultar");
                    state.outerHTML = `<a class="offerPrice" href="${escapeHtml(c.url)}" title="${label}" aria-label="Consultar · ${esc(tituloEstudio(c.nome))} · ${label}">${icon("busca")}${offerAmount(c, "Consultar", true)}</a>`;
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
                const title = c.grupo || "Outras fontes";
                if (!topics.has(title)) topics.set(title, []);
                topics.get(title).push(c);
            }
            $(".pfOffers").dataset.loaded = "1";
            offers.innerHTML = [...topics].sort(([a], [b]) => a.localeCompare(b, "pt-BR")).map(([title, items]) => {
                const glyph = /judic|process|justi/i.test(title) ? "processo"
                    : /imóv|rural|patrim/i.test(title) ? "home"
                    : /crédito|passivo|dívida/i.test(title) ? "wallet"
                    : /pessoa/i.test(title) ? "pessoa" : "doc";
                const links = items.map((c) =>
                    `<a class="pfOffer" title="${esc(tituloEstudio(c.nome))}" href="${escapeHtml(c.url)}">${mark(c.marca)}<div class="grow">${info(tituloEstudio(c.nome), c.marca?.nome || c.esfera)}${c.preco_label ? `<small class="offerAmount">${offerAmount(c)}</small>` : ""}</div>${icon("arrow")}</a>`
                ).join("");
                return `<details class="pfTopic"><summary>${icon(glyph)}<strong>${esc(title)}</strong><b></b>${icon("arrow")}</summary>${links}<button class="plain" type="button"></button></details>`;
            }).join("");
            offers.onclick = (event) => {
                const button = event.target.closest(".pfTopic button");
                if (!button) return;
                const topic = button.closest("details");
                if (!topic.toggleAttribute("data-expanded")) topic.querySelector("summary").focus();
                filterProfile();
            };
        }
        const needsCatalog = "[data-preset], [data-judicial], #pfPlaces, [data-check=quod], .pfOffers";
        if ("IntersectionObserver" in window) {
            observer = new IntersectionObserver((rows) => {
                if (rows.some((row) => row.isIntersecting)) requestCatalog();
            }, { root: el, rootMargin: "240px" });
            for (const row of el.querySelectorAll(needsCatalog)) observer.observe(row);
        } else requestCatalog();
        for (const input of el.querySelectorAll("#pfFind, #pfExplore"))
            input.addEventListener("input", requestCatalog, { once: true });
        for (const button of el.querySelectorAll(".pfFilters [data-mode], [data-index]"))
            button.addEventListener("click", requestCatalog, { once: true });
        $("#closeSources").onclick = () => dialog.close();
        $("#allSources").onclick = $("#pfSummaryConsult").onclick = () => openCatalog();
        for (const button of el.querySelectorAll("[data-judicial]")) {
            const [title] = judicial[button.dataset.judicial];
            button.onclick = () => openCatalog({ title, icon: "processo", accepts: (c) =>
                matchesCourt(button.dataset.judicial, c.chave) });
        }
        async function openCatalog(goal) {
            options.open = false;
            try {
                const cat = await loadCatalog();
                if (!dialog.isConnected) return;
                catalogSheet(
                    dialog.querySelector("#sheet"),
                    cat,
                    "",
                    f,
                    linksByNode.get(rede.raiz) || [],
                    goal,
                );
                dialog.showModal();
                $("#find").focus();
            } catch (e) {
                if (dialog.isConnected && e.name !== "AbortError") toast(e.message);
            }
        };
    }
    return { opening, show: profilePage, leave };
}
