// Motor e painel do quadro. O índice pertence somente ao caso aberto.
export function createBoard({
    $, all, setHeader, api, toast, esc, escapeHtml, displayText, fmt, icon, initials, start, src, normalizeText,
    kind, label, nodeDocument, nodeDocumentLine, contactActions, copyContact, contactText, seenDate, catalogSheet,
    mark, dateKey, familyEdge, identityFields, identityValue, identityBadges, badge, resultBadge, entries, shortDate, shortSource,
    render, goalFor, simple, heading, tabsFor, setMode, tabs,
}) {
    let active, selected, tab, zoom, x, y, filter, coords = {}, saveChain = Promise.resolve();
    const nodes = new Map(), byNode = new Map(), paths = new Map(), cards = new Map();
    const clues = new Set(), connected = new Set();
    const nodeBy = (id) => nodes.get(id);
    const edges = (id) => byNode.get(id) || [];
    let nextFrame = 0, viewportChanged = false;
    const moved = new Set();
    function indexNetwork(data) {
        for (const node of data.rede.nos) {
            nodes.set(node.id, node);
            byNode.set(node.id, []);
        }
        for (const edge of data.rede.arestas) {
            byNode.get(edge.de)?.push(edge);
            if (edge.de !== edge.para) byNode.get(edge.para)?.push(edge);
        }
        for (const p of data.pistas) {
            clues.add(p.meio);
            for (const id of p.pessoas) connected.add(id);
        }
    }
    const other = (a, id) => nodeBy(a.de === id ? a.para : a.de);
    const crossing = (id) => clues.has(id);
    function board(goal) {
        filter = "Rede";
        coords = {};
        const a = active;
        setHeader((a.rede.truncado ? "Parcial · " : "") + displayText(tituloEstudio(a.nome)), {
            back: {
                label: "Caso " + a.id,
                href: "#resumo/" + Number(a.id),
                id: "summaryCase",
            },
            actions: `<button type="button" class="secondary" id="notes" aria-label="Caderno" title="Caderno">${icon("doc")}<span class="studioWide">Caderno</span></button>
            <button type="button" class="primary" id="add" aria-label="Nova investigação" title="Nova investigação">${icon("plus")}<span class="studioWide">Nova investigação</span></button>`,
        });
        $("#add").onclick = () => start();
        $("#notes").onclick = () => select(a.rede.raiz, "Notas");
        $("#content").innerHTML =
            `<div class="board"><div class="space"><div id="viewport"><div id="world"></div></div>
 <div class="tools top">${["Rede", "Conexões", "Endereços", "Bens", "Processos"].map((t) => `<button data-filter="${t}">${t}</button>`).join("")}</div>
 <dialog id="nodePicker"><div class="line"><h2>Itens do quadro</h2><button aria-label="Fechar lista">${icon("cross")}</button></div>
 <div class="lookup">${icon("busca")}<input type="search" aria-label="Buscar no quadro" placeholder="Nome, CPF, CNPJ ou Contato"></div><div id="nodeResults"></div></dialog>
 <div class="tools bottom"><button id="browseNodes">${icon("list")}Lista</button><button title="Diminuir" id="out">${icon("minus")}</button><span id="scale"></span><button title="Ampliar" id="in">${icon("plus")}</button><button title="Enquadrar" id="fit">${icon("expandir")}</button><button title="Organizar" id="organize">${icon("organizar")}</button></div>
 <div class="tools legend"><i></i>Registro <i></i>Pista</div></div><section id="drawer" hidden></section></div>`;
        all("[data-filter]").forEach(
            (b) =>
                (b.onclick = () => {
                    if (filter === b.dataset.filter) return;
                    filter = b.dataset.filter;
                    draw();
                }),
        );
        const picker = $("#nodePicker"),
            input = picker.querySelector("input");
        function searchNodes() {
            const norm = (v) => normalizeText(v).replace(/[\s().,/-]/g, "");
            const query = norm(input.value);
            const results = a.rede.nos.filter((n) =>
                norm(
                    [
                        label(n),
                        n.rotulo,
                        n.sub,
                        n.documento,
                        n.meta?.Assunto,
                    ].join(" "),
                ).includes(query),
            );
            $("#nodeResults").innerHTML =
                results
                    .map(
                        (n) =>
                            `<button data-pick="${esc(n.id)}"><span class="ico">${icon(kind(n))}</span><span class="grow">${esc(label(n))}${nodeDocumentLine(n)}${n.id === a.rede.raiz ? "<small>Investigado</small>" : nodeDocument(n) ? "" : `<small>${esc(n.tipo_informacao ? n.rotulo : n.sub)}</small>`}</span>${icon("arrow")}</button>`,
                    )
                    .join("") ||
                '<div class="quiet">Nenhum item encontrado.</div>';
        }
        picker.querySelector("button").onclick = () => picker.close();
        input.oninput = searchNodes;
        $("#browseNodes").onclick = () => {
            input.value = "";
            searchNodes();
            picker.showModal();
        };
        $("#nodeResults").onclick = (e) => {
            const id = e.target.closest("[data-pick]")?.dataset.pick;
            if (!id) return;
            picker.close();
            if (!coords[id]) {
                filter = "Rede";
                draw();
            }
            select(id);
        };
        $("#in").onclick = () => scale(1.18);
        $("#out").onclick = () => scale(0.85);
        $("#fit").onclick = fit;
        $("#organize").onclick = () => {
            a.layout.posicoes = {};
            draw();
            persist();
        };
        const vp = $("#viewport");
        let drag, pinch;
        const touches = new Map();
        function gesture() {
            const [p, q] = [...touches.values()],
                box = vp.getBoundingClientRect();
            return {
                x: (p.x + q.x) / 2 - box.left,
                y: (p.y + q.y) / 2 - box.top,
                d: Math.max(1, Math.hypot(p.x - q.x, p.y - q.y)),
            };
        }
        function cancelDrag() {
            if (drag?.id && drag.moved) {
                coords[drag.id] = drag.start;
                schedule(drag.id);
            }
            drag = null;
        }
        vp.onwheel = (e) => {
            e.preventDefault();
            scale(e.deltaY > 0 ? 0.9 : 1.1);
        };
        vp.onpointerdown = (e) => {
            if (e.button !== 0) return;
            if (e.pointerType === "touch") {
                touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
                if (touches.size > 1) {
                    vp.setPointerCapture(e.pointerId);
                    cancelDrag();
                    const g = gesture();
                    pinch = {
                        d: g.d,
                        zoom,
                        u: (g.x - x) / zoom,
                        v: (g.y - y) / zoom,
                    };
                    return;
                }
            }
            const node = e.target.closest("[data-id]"),
                id = node?.dataset.id;
            drag = {
                id,
                node,
                x: e.clientX,
                y: e.clientY,
                start: id ? coords[id] : { x, y },
            };
            vp.setPointerCapture(e.pointerId);
        };
        vp.onpointermove = (e) => {
            if (touches.has(e.pointerId))
                touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
            if (pinch && touches.size >= 2) {
                const g = gesture();
                zoom = Math.max(
                    0.15,
                    Math.min(2, (pinch.zoom * g.d) / pinch.d),
                );
                x = g.x - pinch.u * zoom;
                y = g.y - pinch.v * zoom;
                schedule();
                return;
            }
            if (!drag) return;
            let dx = e.clientX - drag.x,
                dy = e.clientY - drag.y;
            if (Math.abs(dx) + Math.abs(dy) < 5 && !drag.moved) return;
            drag.moved = true;
            if (!drag.id) {
                x = drag.start.x + dx;
                y = drag.start.y + dy;
                schedule();
                return;
            }
            coords[drag.id] = {
                x: Math.round(drag.start.x + dx / zoom),
                y: Math.round(drag.start.y + dy / zoom),
            };
            schedule(drag.id);
        };
        vp.onpointerup = (e) => {
            touches.delete(e.pointerId);
            if (pinch) {
                if (!touches.size) pinch = null;
                return;
            }
            if (drag?.id) {
                if (drag.moved) {
                    a.layout.posicoes = {
                        ...a.layout.posicoes,
                        [drag.id]: coords[drag.id],
                    };
                    persist();
                } else select(drag.id);
            }
            drag = null;
        };
        vp.onpointercancel = (e) => {
            touches.delete(e.pointerId);
            if (!touches.size) pinch = null;
            cancelDrag();
        };
        selected = goal ? a.rede.raiz : a.open || a.rede.raiz;
        const open = goal || innerWidth > 820 || a.open;
        if (open) $("#drawer").hidden = false;
        draw();
        if (open) select(selected, "Ficha", "", goal);
    }
    function draw() {
        const nodes = active.rede.nos,
            root = active.rede.raiz;
        const chosen = nodes.filter(
            (n) =>
                n.id === root ||
                filter === "Rede" ||
                (filter === "Bens" && n.estado === "bem") ||
                (filter === "Processos" && n.estado === "processo") ||
                (filter === "Endereços" && kind(n) === "home") ||
                (filter === "Conexões" &&
                    (crossing(n.id) ||
                        connected.has(n.id))),
        );
        all("[data-filter]").forEach((b) =>
            b.classList.toggle("selected", b.dataset.filter === filter),
        );
        if (chosen.length === 1 && filter !== "Rede")
            toast("Nenhum registro nesta categoria");
        const cols = new Map();
        coords = {};
        chosen.forEach((n) => {
            const c =
                n.id === root
                    ? 0
                    : n.estado === "processo"
                      ? -1
                      : Math.min(5, Math.max(1, n.nivel || 1));
            if (!cols.has(c)) cols.set(c, []);
            cols.get(c).push(n);
        });
        for (const [col, list] of cols)
            list.forEach((n, i) => {
                coords[n.id] = active.layout.posicoes?.[n.id] || {
                    x: col * 310,
                    y: Math.round((i - (list.length - 1) / 2) * 174),
                };
            });
        $("#world").innerHTML =
            "<svg></svg>" +
            chosen
                .map((n) => {
                    const k = kind(n),
                        isRoot = n.id === root,
                        edge = edges(n.id)[0];
                    const type = isRoot
                        ? (n.raiz_provisoria ? "A identificar" : "Investigado")
                        : {
                              home: "Endereço",
                              pessoa: "Pessoa",
                              empresa: "Empresa",
                              processo: "Processo",
                              doc: "Bem",
                              telefone: "Telefone",
                              email: "E-mail",
                          }[k] || "Vínculo";
                    const doc = nodeDocument(n);
                    const sub = isRoot
                        ? n.sub
                        : n.estado === "processo"
                          ? n.meta["Valor da causa"] || n.sub
                          : edge?.visto_em || edge?.rotulo || n.sub;
                    const picture = n.previa?.dados?.fachada?.miniatura;
                    return `<button class="node ${isRoot ? "root" : ""} ${crossing(n.id) ? "pista" : ""} ${n.estado === "processo" ? "processo" : ""} ${n.id === selected ? "focused" : ""}" data-id="${esc(n.id)}">${picture ? `<img src="${esc(picture)}" style="height:40px;width:100%;object-fit:cover;border-radius:7px" alt="Vista da rua">` : ""}<span class="line" ${picture ? 'style="display:none"' : ""}><span class="ico">${icon(k)}</span><span class="clip">${esc(doc && !isRoot && edge?.rotulo || type)}</span></span><b class="clip">${esc(label(n))}</b>${doc ? `<small class="nodeDoc">${esc(doc)}</small>` : `<small class="clip">${esc(sub)}</small>`}</button>`;
                })
                .join("");
        moved.clear();
        cards.clear();
        for (const el of $("#world").querySelectorAll(".node")) {
            cards.set(el.dataset.id, el);
            place(el);
        }
        $("#world").onclick = (e) => {
            const node = e.target.closest(".node");
            if (!e.detail && node) select(node.dataset.id);
        };
        lines();
        fit();
    }
    function place(el) {
        const p = coords[el.dataset.id];
        el.style.transform = `translate(${p.x}px,${p.y}px)`;
    }
    function curve(a) {
        const p = coords[a.de], q = coords[a.para];
        const m = (p.x + q.x) / 2 + 111;
        return `M${p.x + 111} ${p.y + 64} C${m} ${p.y + 64} ${m} ${q.y + 64} ${q.x + 111} ${q.y + 64}`;
    }
    function lines() {
        paths.clear();
        const svg = $("#world>svg");
        const visible = active.rede.arestas.filter((a) => coords[a.de] && coords[a.para]);
        svg.innerHTML = visible.map((a) => {
            const weak = crossing(a.para) || a.hipotese || a.manual;
            return `<path d="${curve(a)}" ${weak ? 'stroke="#dd8427" stroke-dasharray="6 6"' : ""}><title>${esc(a.rotulo)}</title></path>`;
        }).join("");
        visible.forEach((edge, index) => paths.set(edge, svg.children[index]));
    }
    // Vários eventos de gesto podem chegar entre dois quadros. Um arraste só desloca
    // o cartão e as curvas que terminam nele, preservando os demais nós SVG e o foco.
    function schedule(id) {
        if (id) moved.add(id);
        else viewportChanged = true;
        if (nextFrame) return;
        nextFrame = requestAnimationFrame(() => {
            nextFrame = 0;
            if (!active) return;
            if (viewportChanged) transform();
            viewportChanged = false;
            for (const key of moved) {
                if (!cards.has(key)) continue;
                place(cards.get(key));
                for (const edge of edges(key)) paths.get(edge)?.setAttribute("d", curve(edge));
            }
            moved.clear();
        });
    }
    function transform() {
        $("#world").style.transform = `translate(${x}px,${y}px) scale(${zoom})`;
        $("#scale").textContent = Math.round(zoom * 100) + "%";
    }
    function fit() {
        const p = Object.values(coords),
            vp = $("#viewport");
        if (!p.length || !vp) return;
        const xs = p.map((v) => v.x),
            ys = p.map((v) => v.y),
            left = Math.min(...xs),
            top = Math.min(...ys),
            w = Math.max(...xs) - left + 222,
            h = Math.max(...ys) - top + 128;
        zoom = Math.max(
            0.55,
            Math.min(
                1.08,
                (vp.clientWidth - 44) / w,
                (vp.clientHeight - 180) / h,
            ),
        );
        x = (vp.clientWidth - w * zoom) / 2 - left * zoom;
        y = (vp.clientHeight - h * zoom) / 2 - top * zoom;
        if (w * zoom > vp.clientWidth || h * zoom > vp.clientHeight) {
            const r = coords[active.rede.raiz] || p[0];
            x = vp.clientWidth / 2 - (r.x + 111) * zoom;
            y = vp.clientHeight / 2 - (r.y + 64) * zoom;
        }
        transform();
    }
    function scale(f) {
        const vp = $("#viewport"),
            next = Math.max(0.15, Math.min(2, zoom * f));
        x = vp.clientWidth / 2 + ((x - vp.clientWidth / 2) * next) / zoom;
        y = vp.clientHeight / 2 + ((y - vp.clientHeight / 2) * next) / zoom;
        zoom = next;
        schedule();
    }
    window.addEventListener("resize", fit);
    window.addEventListener("estudio:rail", fit);
    function persist() {
        const a = active,
            layout = structuredClone(a.layout);
        saveChain = saveChain
            .then(async () => {
                const r = await api(
                    "/caso/" + a.id,
                    { layout, revisao: a.revisao },
                    "PUT",
                );
                a.revisao = r.revisao;
                if (active === a) toast("Alterações salvas");
            })
            .catch((e) => toast(e.message));
    }
    let requestId = 0;
    function related(edge, id) {
        const n = other(edge, id);
        if (!n) return "";
        const mark = active.layout.marcas?.[edge.id];
        const value = label(n);
        const contact = ["telefone", "home", "email"].includes(kind(n));
        const process = n.estado === "processo";
        const role = edge.manual ? "Manual · " + edge.rotulo : edge.rotulo;
        const source = process
            ? n.meta?.Tribunal || "Processos"
            : shortSource(edge);
        const via =
            edge.vinculo === "parente_possivel" && edge.para === id
                ? "Parentesco informado para " + value + " · " + role
                : role;
        const info = contact
            ? [source]
            : [
                  source,
                  edge.desde && "Desde " + edge.desde,
                  edge.ate && "Até " + edge.ate,
                  !process && edge.confianca_rotulo,
                  process && n.sub,
                  !process && n.estado === "bem" && n.sub,
              ];
        const amount = process && n.meta?.["Valor da causa"];
        return `<div class="item record">
        <button class="grow datum" data-go="${esc(n.id)}">
        ${!contact && via ? `<span class="role">${esc(via)}</span>` : ""}
        <span>${contactText(value, kind(n) === "home")}</span>${nodeDocumentLine(n)}
        ${process && n.meta?.Assunto ? `<small>${esc(n.meta.Assunto)}</small>` : ""}
        <small title="${esc(edge.fonte_rotulo || source)}">${esc(info.filter(Boolean).join(" · "))}</small>${contact && edge.visto_em ? seenDate(edge.visto_em) : ""}
        ${mark ? badge(mark === "confirmado" ? "Confirmado por você" : "Descartado", mark === "confirmado" ? "green" : "gray") : ""}</button>
        ${amount ? `<span class="money"><small>Valor da causa</small>${esc(amount)}</span>` : ""}
        ${contact ? `<button title="Copiar" aria-label="Copiar ${esc(value)}" data-copy="${esc(value)}">${icon("copiar")}</button>` : ""}
        <button title="Ver detalhes" aria-label="Detalhes de ${esc(value)}" data-go="${esc(n.id)}">${icon("arrow")}</button></div>`;
    }
    function section(k, title, groups, search, open = false) {
        const hints = {
            telefone: "Telefones, e-mails e endereços",
            rede: "Família e relações societárias",
            pessoa: "Nascimento, filiação e renda",
            empresa: "Dados cadastrais e atividade",
            home: "Imóveis, veículos e outros ativos",
            processo: "Processos, protestos e dívida ativa",
            doc: "Emissões e comprovantes",
        };
        const filled = groups.filter((g) => g[1].length);
        const hint =
            filled
                .filter(([name]) => name)
                .map(([name, rows]) => name + " (" + rows.length + ")")
                .join(" · ") || hints[k];
        return `<details data-kind="${k}" data-empty="${!filled.length}" ${open ? "open" : ""}>
        <summary><span class="ico">${icon(k)}</span><div class="grow">${title}<small>${esc(hint)}</small></div>${icon("arrow")}</summary>
        ${filled
            .map(
                ([
                    name,
                    rows,
                    limit = 4,
                ]) => `<div class="subset" data-limit="${limit}">
          ${name ? `<div class="subheading">${esc(name)} <span>${rows.length}</span></div>` : ""}
          <div class="records">${rows.join("")}</div>
          ${rows.length > limit ? `<button class="more" aria-expanded="false" data-label="Ver mais ${rows.length - limit}">Ver mais ${rows.length - limit}</button>` : ""}</div>`,
            )
            .join("")}
        <button class="link sources" data-query="${search}">${icon("busca")}Consultar ${title.toLowerCase()}${icon("arrow")}</button></details>`;
    }
    function setupSheet() {
        const groups = all("#sheet details");
        const initial = groups.map((el) => el.open);
        for (const el of groups)
            el.querySelector("summary").addEventListener("click", () => {
                if (
                    el.open ||
                    $("#find").value ||
                    $("#pending").getAttribute("aria-pressed") === "true"
                )
                    return;
                for (const sibling of groups)
                    if (sibling !== el) sibling.open = false;
                requestAnimationFrame(() =>
                    el
                        .querySelector("summary")
                        .scrollIntoView({ block: "nearest" }),
                );
            });
        const normalize = (s) => normalizeText(s).replace(/[\s().,/-]/g, "");
        $("#pending").hidden = !groups.some(
            (el) => el.dataset.empty === "true",
        );
        const empty = document.createElement("small");
        empty.textContent = "Nenhum resultado na ficha.";
        empty.hidden = true;
        groups.at(-1).after(empty);
        function filterRows(group, term) {
            const more = group.querySelector(".more");
            const heading =
                group.querySelector(".subheading")?.textContent || "";
            const rows = [...group.querySelector(".records").children];
            const expanded = more?.getAttribute("aria-expanded") === "true";
            let hits = 0;
            rows.forEach((row, i) => {
                const match =
                    !term ||
                    normalize(heading).includes(term) ||
                    normalize(row.textContent).includes(term);
                row.hidden = term
                    ? !match
                    : !expanded && i >= Number(group.dataset.limit);
                if (match) hits++;
            });
            group.hidden = !hits;
            if (more) more.hidden = !!term;
        }
        for (const group of all("#sheet .subset")) {
            const more = group.querySelector(".more");
            if (more)
                more.onclick = () => {
                    const expand =
                        more.getAttribute("aria-expanded") !== "true";
                    more.setAttribute("aria-expanded", String(expand));
                    more.textContent = expand
                        ? "Mostrar menos"
                        : more.dataset.label;
                    filterRows(group, "");
                    if (!expand) group.scrollIntoView({ block: "nearest" });
                };
            filterRows(group, "");
        }
        function applyFilter() {
            const term = normalize($("#find").value.trim());
            const pending =
                $("#pending").getAttribute("aria-pressed") === "true";
            groups.forEach((el, i) => {
                const title = normalize(
                    el.querySelector("summary .grow").firstChild.textContent,
                );
                const allMatch = !term || title.includes(term);
                const subsets = [...el.querySelectorAll(".subset")];
                subsets.forEach((g) => filterRows(g, allMatch ? "" : term));
                el.hidden =
                    (pending && el.dataset.empty !== "true") ||
                    (!allMatch &&
                        !subsets.some((g) => !g.hidden) &&
                        !normalize(
                            el.querySelector("summary").textContent,
                        ).includes(term));
                el.open = term || pending ? !el.hidden : initial[i];
            });
            empty.hidden = groups.some((el) => !el.hidden);
            $("#sheet").scrollTop = 0;
        }
        $("#find").oninput = applyFilter;
        $("#pending").onclick = (e) => {
            const b = e.currentTarget;
            b.setAttribute(
                "aria-pressed",
                String(b.getAttribute("aria-pressed") !== "true"),
            );
            applyFilter();
        };
    }
    function sourceTrail(sheet, f, history, activeId) {
        const groups = [
            ["case", "rede", "Casos e Vínculos", []],
            ["batch", "busca", "Consultas de origem", []],
            ["history", "doc", "Resultados e comprovantes", history],
        ];
        for (const o of f.origens) {
            const brand = f.marcas?.[o.fonte],
                batch = !!o.lote;
            const href = batch
                ? "/app/consulta/lote/" + Number(o.lote)
                : o.investigacao_id && o.investigacao_id !== activeId
                  ? "#caso/" + Number(o.investigacao_id)
                  : "";
            const title = tituloEstudio(o.nome || o.papel);
            const details = [
                o.nome && tituloEstudio(o.papel),
                brand?.nome || src(o.fonte),
                shortDate(o.created_at),
            ].filter(Boolean);
            const tag = href ? "a" : "div";
            groups[batch ? 1 : 0][3]
                .push(`<${tag} class="item trail" ${href ? `href="${href}"` : ""}>
                ${mark(brand, batch ? "busca" : o.partida_doc ? "link" : "rede")}
                <div class="grow">${esc(title)}
                ${o.partida_doc ? `<small>Via ${esc(tituloEstudio(o.partida) || fmt(o.partida_doc))}</small>` : ""}
                <small>${esc(details.join(" · "))}</small>
                ${o.investigacao_id === activeId ? badge("Neste caso") : ""}</div>${href ? icon("arrow") : ""}</${tag}>`);
        }
        sheet.innerHTML = `<div class="catalogTools">
            <div class="lookup">${icon("busca")}<input id="originFind" type="search" placeholder="Caso, Pessoa, Fonte ou Data" aria-label="Buscar origens"></div>
            ${tabsFor([
                ["all", "Tudo"],
                ["case", "Vínculos"],
                ["records", "Consultas"],
            ])}</div><div id="trailList">${groups.map(([key, k, title, items]) => `<section data-trail="${key}">${heading(k, title, items.length)}${items.join("")}</section>`).join("")}</div><div class="quiet" id="noOrigin" hidden>${icon("doc")}Nenhuma origem encontrada.</div>`;
        let mode = "all";
        function filter() {
            const compact = (v) => normalizeText(v).replace(/[.\s/-]/g, "");
            const term = compact($("#originFind").value);
            let total = 0;
            for (const section of all("[data-trail]")) {
                let count = 0;
                for (const row of section.querySelectorAll(".item")) {
                    row.hidden = !compact(row.textContent).includes(term);
                    if (!row.hidden) count++;
                }
                section.hidden =
                    !count ||
                    (mode !== "all" &&
                        (mode === "case") !==
                            (section.dataset.trail === "case"));
                section.querySelector(".partTitle span").textContent = count;
                if (!section.hidden) total += count;
            }
            $("#noOrigin").hidden = !!total;
            sheet.scrollTop = 0;
        }
        all("#sheet [data-mode]").forEach(
            (b) =>
                (b.onclick = () => {
                    mode = setMode(b);
                    filter();
                }),
        );
        $("#originFind").oninput = filter;
        filter();
    }
    function analysisSheet(id, hits, f) {
        const members = hits.map((p) => {
            const contact = nodeBy(p.meio);
            const joined = p.pessoas
                .map(nodeBy)
                .filter((v) => v && v.id !== id);
            const external = p.outros_casos || [];
            const facts = edges(p.meio).filter((e) =>
                p.pessoas.includes(other(e, p.meio)?.id),
            );
            const observedFor = (who) =>
                facts.filter((e) => other(e, p.meio)?.id === who);
            const context = (who) =>
                observedFor(who)
                    .map((e) =>
                        [shortSource(e), e.visto_em]
                            .filter(Boolean)
                            .join(" · "),
                    )
                    .join(" / ") || "Neste quadro";
            const evidence = new Map();
            for (const e of observedFor(id)) {
                const source = shortSource(e);
                if (
                    !evidence.has(source) ||
                    dateKey(e) > dateKey(evidence.get(source))
                )
                    evidence.set(source, e);
            }
            const identifier = contact
                ? label(contact)
                : "Contato Compartilhado";
            return `<article class="lead" data-contact="${esc(contact ? kind(contact) : "link")}">
                <div class="leadTop">${icon(contact ? kind(contact) : "link")}${esc(contact?.rotulo || "Contato")}${badge("Pista", "orange")}</div>
                <button class="contactValue" data-go="${esc(p.meio)}">${esc(identifier)}${icon("arrow")}</button>
                <div class="proof" ${evidence.size ? "" : "hidden"}>${[...evidence].map(([name, e]) => `<span>${mark(f?.marcas?.[e.fonte], "doc")}${esc(name)}${e.visto_em ? " · " + esc(e.visto_em) : ""}</span>`).join("")}</div>
                ${joined.map((v) => `<button class="item trail" data-go="${esc(v.id)}">${mark(null, kind(v))}<span class="grow">${esc(label(v))}<small>${esc(context(v.id))}</small></span>${icon("arrow")}</button>`).join("")}
                ${external.map((o) => `<a class="item trail" href="#caso/${Number(o.id)}">${mark(null, "rede")}<span class="grow">${esc(tituloEstudio(o.nome) || "Caso " + o.id)}<small>Outro caso · observado em ${esc(shortDate(o.observado))}</small></span>${icon("arrow")}</a>`).join("")}
            </article>`;
        });
        return (
            heading("link", "Contatos em Comum", hits.length) +
            (hits.length
                ? `<small class="explain">Um contato compartilhado é uma pista. Confira a fonte antes de registrar um vínculo.</small>${hits.length > 2 ? `<div class="leadFilters"><div class="lookup">${icon("busca")}<input type="search" id="leadFind" aria-label="Filtrar pistas" placeholder="Contato, Pessoa ou Caso"></div><select id="leadKind" aria-label="Tipo de contato"><option value="">Todos</option><option value="telefone">Telefones</option><option value="email">E-mails</option><option value="home">Endereços</option></select></div><small id="leadEmpty" hidden>Nenhuma pista com esses filtros.</small>` : ""}${members.join("")}`
                : `<div class="quiet">${icon("busca")}Nenhum telefone, e-mail ou endereço em comum encontrado nos quadros analisados.</div>`)
        );
    }
    function pastChanges(history) {
        return `<details class="changes"><summary>${icon("clock")}<span class="grow">Histórico do Caso</span>${badge(history.length, "gray")}${icon("arrow")}</summary>
        ${history.map((h) => `<div class="change"><small>${esc(shortDate(h.data))} · Deixou de aparecer</small>${esc(tituloEstudio(h.registro.de))}<span>${icon("link")}${esc(h.registro.rotulo)}</span>${esc(/^(?:mae|pai|parente|socio|empresa|familiar|administrador)/.test(h.tipo) ? tituloEstudio(h.registro.para) : h.registro.para)}</div>`).join("") || '<small class="quiet">Sem alterações anteriores.</small>'}</details>`;
    }
    async function select(id, t = "Ficha", query = "", goal = null) {
        const a = active,
            n = nodeBy(id);
        if (!n) return;
        const req = ++requestId;
        cards.get(selected)?.classList.remove("focused");
        selected = id;
        tab = t;
        cards.get(id)?.classList.add("focused");
        const dr = $("#drawer"),
            closed = dr.hidden;
        dr.hidden = false;
        const pid = a.pessoas[id],
            title = label(n),
            doc = nodeDocument(n);
        dr.innerHTML = `<div class="head"><div class="line"><span class="avatar">${pid && n.rotulo !== doc ? esc(initials(n.rotulo)) : icon(kind(n))}</span><div class="grow"><h2>${esc(title)}</h2><small id="sub">${esc(doc || n.rotulo)}</small></div>${pid ? `<a class="profileLink" href="#perfil/${Number(pid)}" title="Abrir perfil completo" aria-label="Abrir perfil completo">${icon("expandir")}<span>Perfil</span></a>` : ""}<button class="close" id="close" aria-label="Fechar ficha">×</button></div><div class="tags" id="tags"></div></div>
 <div class="tabs">${tabs
     .filter((v) => pid || !["Origens", "Consultas"].includes(v))
     .map(
         (v) =>
             `<button data-tab="${v}" class="${t === v ? "selected" : ""}">${v}</button>`,
     )
     .join("")}</div><div id="sheet">Carregando…</div>`;
        if (closed) fit();
        $("#close").onclick = () => {
            requestId++;
            dr.hidden = true;
            fit();
        };
        all("[data-tab]").forEach(
            (b) => (b.onclick = () => select(id, b.dataset.tab)),
        );
        try {
            const [f, cat] = await Promise.all([
                pid ? api("/ficha/" + pid) : null,
                t === "Consultas" && pid ? api("/catalogo/" + pid) : [],
            ]);
            if (req !== requestId || active !== a) return;
            const sheet = $("#sheet"),
                d = f?.dados || {},
                links = edges(id),
                tags = $("#tags");
            if (f) {
                if (f.p.documento !== n.documento)
                    throw Error("Documento divergente. Reabra o caso.");
                const sit = n.tipo_pessoa === "PJ" ? n.meta?.situacao_cadastral : d.situacao;
                $(".head h2").textContent = tituloEstudio(f.p.nome || d.resumo?.nome) || title;
                if (f.p.nome || d.resumo?.nome)
                    $(".head .avatar").textContent = initials(
                        $(".head h2").textContent,
                    );
                $("#sub").textContent =
                    (n.tipo_pessoa === "PJ" ? "CNPJ " : "CPF ") +
                    doc +
                    (d.resumo?.idade ? " · " + d.resumo.idade + " anos" : "");
                tags.innerHTML = identityBadges(
                    n.tipo_pessoa === "PJ",
                    sit,
                    d.obito,
                );
            }
            const notice = a.rede.truncado
                ? '<div class="notice">Quadro parcial. Consulte o acervo para ver outros resultados.</div>'
                : "";
            const history = (d.historico || []).map((h) => {
                return `<div class="item outcome">${mark(f?.marcas?.[h.chave])}<a class="grow" href="${escapeHtml(h.detalhes_url)}">${esc(tituloEstudio(h.origem))}<small>${esc(h.consultado_em)}</small>
                    ${resultBadge(h)}${h.comprovante_estado ? `<small>${esc(h.comprovante_estado)}</small>` : ""}</a>
                    ${h.comprovante_url ? `<a class="link" href="${escapeHtml(h.comprovante_url)}" target="_blank" rel="noopener">${icon("doc")}Comprovante</a>` : icon("arrow")}</div>`;
            });
            if (t === "Notas") {
                sheet.innerHTML = `<h3>Caderno do Caso</h3><textarea id="note" maxlength="10000" aria-label="Anotações do Caso" placeholder="Registre o que precisa verificar…">${esc(a.layout.nota)}</textarea><button class="primary" id="save">Salvar anotação</button>`;
                $("#save").onclick = () => {
                    a.layout.nota = $("#note").value;
                    persist();
                };
            } else if (t === "Origens") {
                sourceTrail(sheet, f, history, a.id);
            } else if (t === "Análise") {
                const hits = a.pistas.filter(
                    (p) => p.meio === id || p.pessoas.includes(id),
                );
                sheet.innerHTML = notice + analysisSheet(id, hits, f);
                if (pid) {
                    const options = a.rede.nos.filter(
                        (v) => a.pessoas[v.id] && v.id !== id,
                    );
                    const manual = links.filter((v) => v.manual);
                    sheet.innerHTML +=
                        heading("rede", "Vínculos Manuais", manual.length) +
                        manual.map((v) => related(v, id)).join("") +
                        (options.length
                            ? `<details class="newLink"><summary>${icon("plus")}Registrar vínculo</summary><form id="rel"><label>Relacionar com<select name="para">${options.map((v) => `<option value="${a.pessoas[v.id]}">${esc(label(v))} · ${esc(fmt(v.documento))}</option>`).join("")}</select></label><label>Relação observada<input name="rotulo" data-mascara="nome" required minlength="2" maxlength="120" placeholder="Descreva o vínculo"></label><button class="secondary">Adicionar ao caso</button></form></details>`
                            : "<small>É preciso ter duas pessoas no quadro para registrar uma ligação.</small>");
                    if ($("#rel"))
                        $("#rel").onsubmit = async (e) => {
                            e.preventDefault();
                            const form = e.target;
                            e.submitter.disabled = true;
                            try {
                                await saveChain;
                                const res = await api(
                                    "/caso/" + a.id + "/vinculo",
                                    {
                                        de: pid,
                                        ...Object.fromEntries(
                                            new FormData(form),
                                        ),
                                    },
                                );
                                if (a !== active) return;
                                res.open = id;
                                await render(res);
                                if (active !== res) return;
                                select(id, "Análise");
                                toast("Vínculo manual registrado");
                            } catch (err) {
                                toast(err.message);
                                e.submitter.disabled = false;
                            }
                        };
                }
                sheet.insertAdjacentHTML("beforeend", pastChanges(a.historico));
                if ($("#leadFind")) {
                    const term = (s) =>
                        normalizeText(s).replace(/[\s().,/-]/g, "");
                    $("#leadFind").oninput = $("#leadKind").onchange = () => {
                        const key = $("#leadKind").value,
                            q = term($("#leadFind").value);
                        const cards = all("#sheet .lead");
                        for (const el of cards)
                            el.hidden =
                                (key && el.dataset.contact !== key) ||
                                !term(el.textContent).includes(q);
                        $("#leadEmpty").hidden = cards.some((el) => !el.hidden);
                    };
                }
            } else if (t === "Consultas") {
                catalogSheet(sheet, cat, query, f, links, goal);
            } else if (pid) {
                const buckets = {
                    telefone: [],
                    email: [],
                    home: [],
                    family: [],
                    business: [],
                    other: [],
                    assets: [],
                    laws: [],
                };
                for (const edge of links) {
                    const target = other(edge, id);
                    if (!target) continue;
                    const k = kind(target);
                    const bucket =
                        target.estado === "processo"
                            ? "laws"
                            : target.estado === "bem"
                              ? "assets"
                              : ["telefone", "home", "email"].includes(k)
                                ? k
                                : familyEdge(edge)
                                  ? "family"
                                  : target.tipo_pessoa === "PJ" ||
                                      /socio|societ|administrador/.test(
                                          edge.vinculo,
                                      )
                                    ? "business"
                                    : "other";
                    buckets[bucket].push(edge);
                }
                const rows = (k) => buckets[k].map((e) => related(e, id));
                for (const k of ["telefone", "email", "home"])
                    buckets[k].sort((a, b) => dateKey(b) - dateKey(a));
                const contacts = [
                    ["Telefones", rows("telefone"), 2],
                    ["E-mails", rows("email"), 1],
                    ["Endereços", rows("home"), 1],
                ];
                if (goal?.key === "localizar") contacts.unshift(contacts.pop());
                const family = [
                    ["Família", rows("family")],
                    ["Empresas e Sócios", rows("business")],
                    ["Outros vínculos", rows("other")],
                ];
                const hasContacts = contacts.some((g) => g[1].length);
                const identity = identityFields(d, n, buckets.family, other)
                    .map((v) => simple(tituloEstudio(v.label), identityValue(v)));
                const income =
                    d.renda != null && d.renda !== ""
                        ? [simple("Renda presumida · estimativa", d.renda)]
                        : [];
                const debts = [],
                    cert = [],
                    protests = [];
                history.forEach((entry, i) => {
                    const h = d.historico[i],
                        key = normalizeText([h.origem, h.chave].join(" "));
                    if (/certid|cnd|fgts/.test(key)) cert.push(entry);
                    else if (/protesto|cenprot/.test(key)) protests.push(entry);
                    else if (
                        /divida|pgfn|restricao|negativacao|score/.test(key)
                    )
                        debts.push(entry);
                });
                const justice = [
                    ["Protestos", protests],
                    ["Dívidas e crédito", debts],
                ];
                const lawsuits = ["Processos", rows("laws")];
                if (goal?.key === "dividas") justice.push(lawsuits);
                else justice.unshift(lawsuits);
                const assets = new Map();
                for (const edge of buckets.assets) {
                    const asset = other(edge, id).bem;
                    const type = asset?.tipo_rotulo || "Outros bens";
                    if (!assets.has(type)) assets.set(type, []);
                    assets.get(type).push(related(edge, id));
                }
                const count = a.pistas.filter((p) =>
                    p.pessoas.includes(id),
                ).length;
                sheet.innerHTML =
                    notice +
                    `<div class="sheettools"><div class="lookup">${icon("busca")}<input id="find" type="search" placeholder="Buscar" aria-label="Buscar na ficha"></div><button id="pending" aria-pressed="false" title="Categorias sem dados na ficha">Sem dados</button><button class="link" data-query="certid">Certidões</button></div>` +
                    (count
                        ? `<button id="hits">${icon("link")}${count} ${count === 1 ? "contato em comum" : "contatos em comum"}${icon("arrow")}</button>`
                        : "") +
                    section(
                        "telefone",
                        "Contatos",
                        contacts,
                        "telefone",
                        hasContacts,
                    ) +
                    section(
                        "rede",
                        "Vínculos",
                        family,
                        "vinculo",
                        !hasContacts && family.some((g) => g[1].length),
                    ) +
                    section(
                        n.tipo_pessoa === "PJ" ? "empresa" : "pessoa",
                        n.tipo_pessoa === "PJ"
                            ? "Cadastro Empresarial"
                            : "Identificação e renda",
                        [
                            ["", identity, 6],
                            ["Renda", income],
                        ],
                        "cadastro",
                    ) +
                    section("home", "Bens", [...assets], "imovel") +
                    section(
                        "processo",
                        "Justiça e dívidas",
                        justice,
                        "processo",
                    ) +
                    section("doc", "Certidões", [["", cert]], "certid") +
                    `<a class="link" href="/app/investigacao/${a.id}">Abrir ferramentas da versão atual ${icon("arrow")}</a>`;
                if ($("#hits"))
                    $("#hits").onclick = () => select(id, "Análise");
                if (goal) {
                    const target = sheet.querySelector(
                        `details[data-kind="${goal.kind}"]`,
                    );
                    for (const group of sheet.querySelectorAll("details"))
                        group.open = group === target;
                    if (
                        (goal.key === "dividas" &&
                            !protests.length &&
                            !debts.length) ||
                        (goal.key === "processos" && !buckets.laws.length)
                    )
                        target
                            .querySelector("summary")
                            .after(target.querySelector(".sources"));
                    const button = target.querySelector(".sources");
                    button.innerHTML =
                        icon("busca") +
                        "Ver consultas de " +
                        {
                            dividas: "dívidas",
                            processos: "processos",
                            localizar: "localização",
                            bens: "bens",
                            vinculos: "vínculos",
                            certidoes: "certidões",
                        }[goal.key] +
                        icon("arrow");
                    button.dataset.objective = goal.key;
                    target
                        .querySelector("summary")
                        .focus({ preventScroll: true });
                    sheet.scrollTop =
                        target.getBoundingClientRect().top -
                        sheet.getBoundingClientRect().top -
                        sheet.querySelector(".sheettools").offsetHeight -
                        8;
                }
                setupSheet();
            } else {
                const process =
                    n.estado === "processo" && /^processo_\d+$/.test(n.id);
                sheet.innerHTML =
                    entries(n.meta) +
                    (process
                        ? `<a class="link" href="/app/processos/studio#trilha/${n.id.split("_")[1]}">Abrir processo ${icon("arrow")}</a>`
                        : "") +
                    (n.previa?.token
                        ? '<button class="secondary" id="photo">Ver fachada</button><div id="picture"></div>'
                        : "") +
                    "<h3>Ligações</h3>" +
                    links
                        .map(
                            (edge) =>
                                related(edge, id) +
                                `<small>${esc(edge.explicacao)}</small>${contactActions(["telefone", "email", "home"].includes(kind(n)) ? label(n) : "", edge.id, a.layout.marcas?.[edge.id])}`,
                        )
                        .join("") +
                    (n.raiz_provisoria && id === a.rede.raiz
                        ? `<a class="link" href="/app/investigacao/${Number(a.id)}">Continuar identificação no quadro clássico</a>`
                        : `<button class="link" data-go="${esc(a.rede.raiz)}">Voltar à ficha principal</button>`);
                if ($("#photo"))
                    $("#photo").onclick = async () => {
                        try {
                            const p = n.previa.dados?.fachada
                                ? n.previa.dados
                                : (
                                      await api(
                                          "/../" +
                                              a.id +
                                              "/localizacao/" +
                                              encodeURIComponent(
                                                  n.previa.token,
                                              ),
                                      )
                                  ).previa;
                            if (req !== requestId) return;
                            $("#picture").innerHTML = p?.fachada
                                ? `<img alt="Vista da rua" width="100%" src="${esc(p.fachada.preview)}"><small>Google Street View · ${esc(p.fachada.capturada_em_rotulo)}</small>`
                                : "<small>Fachada indisponível para este endereço.</small>";
                        } catch (e) {
                            if (req === requestId && e.name !== "AbortError") toast(e.message);
                        }
                    };
            }
            all("[data-mark]").forEach(
                (b) =>
                    (b.onclick = () => {
                        const m = (a.layout.marcas = { ...a.layout.marcas });
                        if (m[b.dataset.edge] === b.dataset.mark)
                            delete m[b.dataset.edge];
                        else m[b.dataset.edge] = b.dataset.mark;
                        persist();
                        select(id);
                    }),
            );
            all("[data-query]").forEach(
                (b) =>
                    (b.onclick = () =>
                        select(
                            id,
                            "Consultas",
                            b.dataset.objective ? "" : b.dataset.query,
                            goalFor(b.dataset.objective),
                        )),
            );
            all("[data-go]").forEach(
                (b) => (b.onclick = () => select(b.dataset.go)),
            );
            all("#sheet [data-copy]").forEach(
                (b) => (b.onclick = () => copyContact(b)),
            );
        } catch (e) {
            if (req !== requestId || active !== a || !$("#sheet") || e.name === "AbortError") return;
            $("#sheet").innerHTML = esc(e.message) + ' <button class="link" type="button">Tentar novamente</button>';
            $("#sheet button").onclick = () => select(id, t, query, goal);
        }
    }
    function leave() {
        requestId++;
        if (!active) return;
        active = null;
        coords = {};
        cancelAnimationFrame(nextFrame);
        nextFrame = 0;
        viewportChanged = false;
        for (const index of [nodes, byNode, cards, paths, clues, connected, moved]) index.clear();
        return saveChain;
    }
    return {
        leave,
        show(payload, goal) {
            active = payload;
            indexNetwork(active);
            board(goal);
        },
    };
}
