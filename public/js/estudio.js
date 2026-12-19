(() => {
    "use strict";
    const $ = (s) => document.querySelector(s),
        all = (s) => [...document.querySelectorAll(s)],
        base = "/app/investigacao/estudio";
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
    const esc = (v) =>
        escapeHtml(String(v ?? "").replace(/skynet/gi, "Fonte privada"));
    const paths = {
        menu: "M3 6h18M3 12h18M3 18h18",
        plus: "M12 5v14M5 12h14",
        minus: "M5 12h14",
        home: "M3 11l9-8 9 8v10h-7v-7h-4v7H3Z",
        arrow: "m9 6 6 6-6 6",
        back: "M20 12H4m7-7-7 7 7 7",
        sun: "M17 12a5 5 0 1 1-10 0 5 5 0 1 1 10 0M12 2v2M12 20v2M2 12h2m16 0h2M5 5l1 1m12 12 1 1M5 19l1-1M18 6l1-1",
        rede: "M3 3h6v6H3zM15 3h6v6h-6zM9 15h6v6H9zM6 9v3h12V9m-6 3v3",
        pessoa: "M16 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21a8 7 0 0 1 16 0",
        empresa:
            "M3 21h18M5 21V3h10v18m0-12h4v12M8 7h1m2 0h1M8 11h1m2 0h1M8 15h1m2 0h1",
        doc: "M5 3h10l4 4v14H5zM9 11h6M9 15h5",
        busca: "M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0m-2 5 6 6",
        telefone: "M4 3h4l2 5-3 2q2 5 7 7l2-3 5 2v4q-1 2-5 1Q3 17 3 5Z",
        email: "M3 5h18v14H3zM3 6l9 7 9-7",
        processo:
            "M12 3v17m-6 0h12M3 6h18M6 6l-4 8q4 4 8 0L6 6m12 0-4 8q4 4 8 0Z",
        copiar: "M8 8h12v13H8zM4 16V3h11",
        organizar: "M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z",
        expandir: "M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6",
        link: "M9 14l6-6M9 8l3-3a5 5 0 0 1 7 7l-3 3m-1 1-3 3a5 5 0 0 1-7-7l3-3",
    };
    const icon = (k) =>
        `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${paths[k] || paths.doc}"/></svg>`;
    const badge = (v, t = "blue") => {
        let [bg, fg] = {
            blue: ["#e4efff", "#144da3"],
            green: ["#d6f6ed", "#00624d"],
            orange: ["#ffefd8", "#954707"],
            gray: ["#e9eef5", "#3e5570"],
        }[t];
        return `<span class="badge" style="background-color:${bg};color:${fg}">${esc(v)}</span>`;
    };
    const fmt = (d) =>
        (d || "").length === 11
            ? d.replace(/(...)(...)(...)(..)/, "$1.$2.$3-$4")
            : (d || "").replace(/(..)(...)(...)(....)(..)/, "$1.$2.$3/$4-$5");
    const initials = (v) =>
        String(v || "")
            .split(" ")
            .filter(Boolean)
            .slice(0, 2)
            .map((w) => w[0])
            .join("")
            .toUpperCase();
    const src = (v) =>
        ({
            cadastro_quod: "Quod",
            investigativa_cpf: "Fonte privada",
            cadastro: "Receita Federal",
        })[v] || String(v || "Acervo").replaceAll("_", " ");
    const btn = (k, v, attr = "", cl = "") =>
        `<button class="${cl}" title="${v}" ${attr}>${icon(k)}<span class="label">${v}</span></button>`;
    let synced = false;
    let ticket = 0,
        active = null,
        selected = null,
        tab = "Ficha",
        page = 1,
        q = "",
        type = "",
        zoom = 1,
        x = 0,
        y = 0,
        coords = {},
        filter = "Rede",
        timer,
        saveChain = Promise.resolve();
    const tabs = ["Ficha", "Consultas", "Análise", "Origens", "Notas"];
    let dark = localStorage.getItem("od-estudio-tema") === "dark";
    document.body.classList.toggle("dark", dark);
    $("#routes").innerHTML = [
        ["home", "Início", "#inicio"],
        ["rede", "Investigações", "#casos"],
        ["pessoa", "Pessoas", "#pessoas"],
        ["busca", "Consultas", "/app/consultas"],
        ["processo", "Processos", "/app/processos"],
        ["doc", "Documentos", "/app/arquivos"],
        ["link", "Monitoramento", "/app/monitoramento"],
    ]
        .map(
            ([k, v, url]) =>
                `<a href="${url}" title="${v}">${icon(k)}<span>${v}</span></a>`,
        )
        .join("");
    $("#theme").innerHTML = icon("sun") + "<span>Alternar tema</span>";
    $("#back").innerHTML = icon("back") + "<span>Versão atual</span>";
    $("#menu").innerHTML = icon("menu");
    $("#brand").onclick = $("#menu").onclick = () =>
        document.body.classList.toggle("expanded");
    $("#theme").onclick = () => {
        dark = document.body.classList.toggle("dark");
        localStorage.setItem("od-estudio-tema", dark ? "dark" : "light");
        document.body.classList.remove("expanded");
    };
    document.addEventListener("click", (e) => {
        if (!e.target.closest("#brand,#menu,#theme"))
            document.body.classList.remove("expanded");
    });
    function toast(msg) {
        clearTimeout(timer);
        $("#toast").textContent = msg;
        $("#toast").hidden = false;
        timer = setTimeout(() => ($("#toast").hidden = true), 4800);
    }
    async function api(path, data, method = data ? "POST" : "GET") {
        const r = await fetch(base + path, {
            method,
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": $("meta[name=csrf-token]").content,
            },
            body: data ? JSON.stringify(data) : undefined,
            cache: "no-store",
        });
        const v = await r.json().catch(() => ({}));
        if (!r.ok || r.redirected)
            throw Error(
                Object.values(v.errors || {}).flat()[0] ||
                    (r.status === 409
                        ? "O caso foi alterado em outra janela. Reabra para editar."
                        : "Não foi possível abrir. Confira sua sessão e tente novamente."),
            );
        return v;
    }
    function start(doc = "") {
        const form = $("#create");
        form.reset();
        form.elements.documento.value = doc;
        $("#invalid").textContent = "";
        $("#newCase").showModal();
        form.elements.documento.focus();
    }
    $(".close").onclick = () => $("#newCase").close();
    $("#create").onsubmit = async (e) => {
        e.preventDefault();
        const b = e.submitter;
        b.disabled = true;
        try {
            let data = await api(
                "/novo",
                Object.fromEntries(new FormData(e.target)),
            );
            $("#newCase").close();
            showCase(data);
        } catch (e) {
            $("#invalid").textContent = e.message;
        } finally {
            b.disabled = false;
        }
    };
    function topbar(label, title, board = false) {
        $("#title").innerHTML =
            `<small>${esc(label)}</small><h1>${esc(title)}</h1>`;
        $("#actions").innerHTML =
            (board ? btn("doc", "Caderno", 'id="notes"', "secondary") : "") +
            btn("plus", "Nova investigação", 'id="add"', "primary");
        $("#add").onclick = () => start();
        if (board)
            $("#notes").onclick = () => select(active.rede.raiz, "Notas");
    }
    function showCase(data) {
        history.pushState(null, "", "#caso/" + data.id);
        render(data);
    }
    function route() {
        render().catch((e) => toast(e.message));
    }
    window.addEventListener("hashchange", route);
    async function render(data) {
        const turn = ++ticket;
        const [name, id] = (location.hash.slice(1) || "inicio").split("/");
        all("#routes a").forEach((a) =>
            a.classList.toggle(
                "selected",
                a.hash === "#" + (name === "caso" ? "casos" : name),
            ),
        );
        const el = $("#content");
        el.innerHTML = '<div class="empty">Abrindo acervo…</div>';
        active = null;
        try {
            if (name === "caso" && /^\d+$/.test(id)) {
                const payload = data || (await api("/caso/" + id, {}));
                if (turn !== ticket) return;
                active = payload;
                board();
                return;
            }
            const people = name === "pessoas",
                home = name === "inicio";
            topbar(
                "OficialData · Piloto",
                people ? "Pessoas" : home ? "Início" : "Investigações",
            );
            el.innerHTML = `<div class="page">${home ? '<div class="hero"><small>Investigação</small><h1>Quem você quer investigar?</h1><form id="quick"><input required aria-label="CPF ou CNPJ" placeholder="Digite um CPF ou CNPJ" maxlength="20"><button class="primary">Abrir ficha ' + icon("arrow") + "</button></form></div>" : ""}
 <div class="line"><h2>${people ? "Pessoas e empresas" : "Casos recentes"}</h2><a class="link" href="${people ? "#casos" : "#pessoas"}">${people ? "Investigações" : "Ver pessoas"} ${icon("arrow")}</a></div>
 ${people ? `<div class="filter"><input id="search" placeholder="Nome, documento, origem ou caso" value="${esc(q)}"><select id="type" aria-label="Filtrar pessoas"><option value="">Todas</option><option value="PF">Pessoas físicas</option><option value="PJ">Empresas</option><option value="rede">Descobertas</option></select></div>` : ""}
 <div id="results"></div></div>`;
            if (home)
                $("#quick").onsubmit = (e) => {
                    e.preventDefault();
                    start($("#quick input").value);
                };
            let req = 0;
            async function list() {
                const n = ++req;
                const r = await api(
                    "/lista?" + new URLSearchParams({ q, tipo: type, page }),
                );
                if (ticket !== turn || req !== n) return;
                const items = people ? r.pessoas : r.casos;
                $("#results").innerHTML = `<div class="panel">${
                    items
                        .map((item, j) => {
                            const doc = fmt(
                                    item.documento || item.alvo_documento,
                                ),
                                nome = item.nome || doc;
                            return `<button class="row" data-row="${j}"><span class="avatar">${item.nome ? esc(initials(nome)) : icon(doc.length === 14 ? "pessoa" : "empresa")}</span><div><b>${esc(nome)}</b><small>${esc(people ? doc : "Caso " + item.id + " · " + doc)}</small></div>${people ? `<div>${esc(item.papel)}<small>${esc(src(item.fonte))} · ${item.origens} ${Number(item.origens) === 1 ? "registro" : "registros"}</small></div>` : ""}${icon("arrow")}</button>`;
                        })
                        .join("") ||
                    `<div class="empty">${people ? "Nenhuma ficha encontrada. Abra um caso para incluir suas descobertas." : "Abra uma investigação para começar."}</div>`
                }</div>
 ${people ? `<div class="line">${page > 1 ? '<button id="prev">Anterior</button>' : ""}${r.mais ? '<button id="next">Próxima</button>' : ""}</div>` : ""}`;
                all("[data-row]").forEach(
                    (b) =>
                        (b.onclick = async () => {
                            const item = items[b.dataset.row];
                            if (!people) {
                                if (item.alvo_tipo !== "documento")
                                    location.href =
                                        "/app/investigacao/" + item.id;
                                else location.hash = "caso/" + item.id;
                                return;
                            }
                            try {
                                const f = await api("/ficha/" + item.id);
                                const origin = f.origens.find(
                                    (o) => o.investigacao_id,
                                );
                                if (!origin) {
                                    standalone(f);
                                    return;
                                }
                                const data = await api(
                                    "/caso/" + origin.investigacao_id,
                                    {},
                                );
                                const node = Object.keys(data.pessoas).find(
                                    (k) =>
                                        data.pessoas[k] === item.id &&
                                        data.rede.nos.some((v) => v.id === k),
                                );
                                if (!node) {
                                    standalone(f);
                                    return;
                                }
                                data.open = node;
                                showCase(data);
                            } catch (e) {
                                toast(e.message);
                            }
                        }),
                );
                if ($("#prev"))
                    $("#prev").onclick = () => {
                        page--;
                        list().catch((e) => toast(e.message));
                    };
                if ($("#next"))
                    $("#next").onclick = () => {
                        page++;
                        list().catch((e) => toast(e.message));
                    };
            }
            if (people) {
                let delay;
                $("#type").value = type;
                $("#type").onchange = $("#search").oninput = () => {
                    q = $("#search").value;
                    type = $("#type").value;
                    page = 1;
                    clearTimeout(delay);
                    delay = setTimeout(
                        () => list().catch((e) => toast(e.message)),
                        200,
                    );
                };
            }
            if (people && !synced) {
                let cursor = { apos: 0, mais: true };
                while (cursor.mais && turn === ticket) {
                    $("#results").innerHTML =
                        '<div class="empty">Organizando as fichas do acervo…</div>';
                    cursor = await api("/sincronizar", { apos: cursor.apos });
                }
                if (turn !== ticket) return;
                synced = true;
            }
            await list();
        } catch (e) {
            if (turn === ticket)
                el.innerHTML = `<div class="empty">${esc(e.message)} <a class="link" href="/app/investigacao">Abrir versão atual</a></div>`;
        }
    }
    function standalone(f) {
        const p = f.p;
        const el = document.createElement("dialog");
        document.body.append(el);
        el.style.maxHeight = "85dvh";
        el.innerHTML =
            '<div class="line"><h2>' +
            esc(p.nome || fmt(p.documento)) +
            '</h2><button class="close" aria-label="Fechar">×</button></div><small>' +
            esc(fmt(p.documento)) +
            '</small><br><button class="primary">Abrir no quadro</button> <a class="link" href="/app/consultas?documento=' +
            encodeURIComponent(p.documento) +
            '">Consultar</a><h3 style="margin-top:20px">Identificação</h3>' +
            f.dados.identidade.map((v) => simple(v.label, v.valor)).join("") +
            '<h3 style="margin-top:20px">Origens</h3>' +
            f.origens
                .map(
                    (o) =>
                        '<a class="item" href="' +
                        (o.lote
                            ? "/app/consulta/lote/" + Number(o.lote)
                            : "#caso/" + Number(o.investigacao_id)) +
                        '"><div class="grow">' +
                        esc(o.papel) +
                        "<small>" +
                        esc(src(o.fonte)) +
                        " " +
                        esc(o.partida || fmt(o.partida_doc)) +
                        "</small></div>" +
                        icon("arrow") +
                        "</a>",
                )
                .join("");
        el.querySelector(".close").onclick = () => el.close();
        el.querySelector(".primary").onclick = () => {
            el.close();
            start(p.documento);
        };
        el.querySelectorAll("a").forEach((b) => (b.onclick = () => el.close()));
        el.onclose = () => el.remove();
        el.showModal();
    }
    const nodeBy = (id) => active.rede.nos.find((n) => n.id === id);
    const edges = (id) =>
        active.rede.arestas.filter((a) => a.de === id || a.para === id);
    const other = (a, id) => nodeBy(a.de === id ? a.para : a.de);
    const kind = (n) =>
        n.tipo_informacao === "localizacao"
            ? "home"
            : n.tipo_informacao ||
              (n.tipo_pessoa === "PJ"
                  ? "empresa"
                  : n.estado === "processo"
                    ? "processo"
                    : n.estado === "bem"
                      ? "doc"
                      : "pessoa");
    const label = (n) =>
        n.tipo_informacao &&
        ["telefone", "email", "localizacao"].includes(n.tipo_informacao)
            ? n.sub || n.rotulo
            : n.rotulo;
    const crossing = (id) => active.pistas.some((p) => p.meio === id);
    function board() {
        filter = "Rede";
        coords = {};
        const a = active;
        topbar(
            "Caso " + a.id + (a.rede.truncado ? " · Parcial" : ""),
            a.nome,
            true,
        );
        $("#content").innerHTML =
            `<div class="board"><div class="space"><div id="viewport"><div id="world"></div></div>
 <div class="tools top">${["Rede", "Conexões", "Endereços", "Bens", "Processos"].map((t) => `<button data-filter="${t}">${t}</button>`).join("")}</div>
 <div class="tools bottom"><button title="Diminuir" id="out">${icon("minus")}</button><span id="scale"></span><button title="Ampliar" id="in">${icon("plus")}</button><button title="Enquadrar" id="fit">${icon("expandir")}</button><button title="Organizar" id="organize">${icon("organizar")}</button></div>
 <div class="tools legend"><i></i>Registro <i></i>Pista</div></div><section id="drawer" hidden></section></div>`;
        all("[data-filter]").forEach(
            (b) =>
                (b.onclick = () => {
                    filter = b.dataset.filter;
                    draw();
                }),
        );
        $("#in").onclick = () => scale(1.18);
        $("#out").onclick = () => scale(0.85);
        $("#fit").onclick = fit;
        $("#organize").onclick = () => {
            a.layout.posicoes = {};
            draw();
            persist();
        };
        const vp = $("#viewport");
        let drag;
        vp.onwheel = (e) => {
            e.preventDefault();
            scale(e.deltaY > 0 ? 0.9 : 1.1);
        };
        vp.onpointerdown = (e) => {
            if (e.button !== 0) return;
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
            if (!drag) return;
            let dx = e.clientX - drag.x,
                dy = e.clientY - drag.y;
            if (Math.abs(dx) + Math.abs(dy) < 5 && !drag.moved) return;
            drag.moved = true;
            if (!drag.id) {
                x = drag.start.x + dx;
                y = drag.start.y + dy;
                transform();
                return;
            }
            coords[drag.id] = {
                x: Math.round(drag.start.x + dx / zoom),
                y: Math.round(drag.start.y + dy / zoom),
            };
            place(drag.node);
            lines();
        };
        vp.onpointerup = () => {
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
        vp.onpointercancel = () => (drag = null);
        selected = a.open || a.rede.raiz;
        if (innerWidth > 820 || a.open) select(selected);
        draw();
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
                        active.pistas.some((p) => p.pessoas.includes(n.id)))),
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
                        ? "Investigado"
                        : {
                              home: "Endereço",
                              pessoa: "Pessoa",
                              empresa: "Empresa",
                              processo: "Processo",
                              doc: "Bem",
                              telefone: "Telefone",
                              email: "E-mail",
                          }[k] || "Vínculo";
                    const sub = isRoot
                        ? n.sub
                        : n.estado === "processo"
                          ? n.meta["Valor da causa"] || n.sub
                          : edge?.visto_em || edge?.rotulo || n.sub;
                    const picture = n.previa?.dados?.fachada?.miniatura;
                    return `<button class="node ${isRoot ? "root" : ""} ${crossing(n.id) ? "pista" : ""} ${n.estado === "processo" ? "processo" : ""} ${n.id === selected ? "focused" : ""}" data-id="${esc(n.id)}">${picture ? `<img src="${esc(picture)}" style="height:40px;width:100%;object-fit:cover;border-radius:7px" alt="Vista da rua">` : ""}<span class="line" ${picture ? 'style="display:none"' : ""}><span class="ico">${icon(k)}</span>${type}</span><b class="clip">${esc(label(n))}</b><small class="clip">${esc(sub)}</small></button>`;
                })
                .join("");
        all(".node").forEach((el) => {
            place(el);
            el.onclick = (e) => {
                if (!e.detail) select(el.dataset.id);
            };
        });
        lines();
        fit();
    }
    function place(el) {
        const p = coords[el.dataset.id];
        el.style.transform = `translate(${p.x}px,${p.y}px)`;
    }
    function lines() {
        $("#world>svg").innerHTML = active.rede.arestas
            .map((a) => {
                const p = coords[a.de],
                    q = coords[a.para];
                if (!p || !q) return "";
                const m = (p.x + q.x) / 2 + 111,
                    weak = crossing(a.para) || a.hipotese || a.manual;
                return `<path d="M${p.x + 111} ${p.y + 64} C${m} ${p.y + 64} ${m} ${q.y + 64} ${q.x + 111} ${q.y + 64}" ${weak ? 'stroke="#dd8427" stroke-dasharray="6 6"' : ""}><title>${esc(a.rotulo)}</title></path>`;
            })
            .join("");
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
        transform();
    }
    window.addEventListener("resize", fit);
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
                toast("Alterações salvas");
            })
            .catch((e) => toast(e.message));
    }
    let requestId = 0;
    function simple(k, v) {
        return `<div class="item"><div class="grow"><small>${esc(k)}</small>${esc(v)}</div></div>`;
    }
    const entries = (obj) =>
        Object.entries(obj || {})
            .filter(([, v]) => v != null && v !== "" && typeof v !== "object")
            .map(([k, v]) => simple(src(k), v))
            .join("");
    function related(a, id) {
        const n = other(a, id);
        if (!n) return "";
        const status = active.layout.marcas?.[a.id];
        const value = label(n),
            source = a.fonte_rotulo || src(a.fonte || a.origem),
            desc = [
                a.manual ? "Manual · " + a.rotulo : a.rotulo,
                source,
                a.visto_em,
            ]
                .filter(Boolean)
                .join(" · ");
        return `<div class="item"><button data-go="${esc(n.id)}" class="grow" style="display:block;font-size:16px"><b>${esc(value)}</b><small>${esc(desc)}</small>${status ? badge(status === "confirmado" ? "Confirmado por você" : "Descartado", status === "confirmado" ? "green" : "gray") : ""}</button>
 ${["home", "telefone", "email"].includes(kind(n)) ? `<button title="Copiar" data-copy="${esc(value)}">${icon("copiar")}</button>` : ""}<button title="Ver detalhes" data-go="${esc(n.id)}">${icon("arrow")}</button></div>`;
    }
    function section(k, title, rows, search, open = false) {
        return `<details ${open ? "open" : ""}><summary><span class="ico">${icon(k)}</span><div class="grow">${title}<small>${rows.length ? rows.length + (rows.length === 1 ? " registro" : " registros") : "Consultar fontes"}</small></div>${icon("arrow")}</summary>${rows.join("")}<button class="link" data-query="${search}">${icon("busca")}Consultar ${title.toLowerCase()}</button></details>`;
    }
    async function select(id, t = "Ficha", query = "") {
        const a = active,
            n = nodeBy(id);
        if (!n) return;
        const req = ++requestId;
        selected = id;
        tab = t;
        all(".node").forEach((el) =>
            el.classList.toggle("focused", el.dataset.id === id),
        );
        const dr = $("#drawer"),
            closed = dr.hidden;
        dr.hidden = false;
        const pid = a.pessoas[id],
            title = label(n),
            doc = fmt(n.documento);
        dr.innerHTML = `<div class="head"><div class="line"><span class="avatar">${pid && n.rotulo !== doc ? esc(initials(n.rotulo)) : icon(kind(n))}</span><div class="grow"><h2>${esc(title)}</h2><small id="sub">${esc(doc || n.rotulo)}</small></div><button class="close" id="close" aria-label="Fechar ficha">×</button></div><div class="tags" id="tags"></div></div>
 <div class="tabs">${tabs
     .filter((v) => pid || !["Origens", "Consultas"].includes(v))
     .map(
         (v) =>
             `<button data-tab="${v}" class="${t === v ? "selected" : ""}">${v}</button>`,
     )
     .join("")}</div><div id="sheet">Carregando…</div>`;
        if (closed) fit();
        $("#close").onclick = () => {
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
                const sit = d.situacao || n.meta?.situacao_cadastral;
                $(".head h2").textContent = f.p.nome || d.resumo?.nome || title;
                $("#sub").textContent =
                    (n.tipo_pessoa === "PJ" ? "CNPJ " : "CPF ") +
                    doc +
                    (d.resumo?.idade ? " · " + d.resumo.idade + " anos" : "");
                tags.innerHTML =
                    badge(
                        sit || "Situação não consultada",
                        !sit
                            ? "gray"
                            : /^(regular|ativa)$/i.test(sit)
                              ? "green"
                              : "orange",
                    ) +
                    (n.tipo_pessoa === "PF"
                        ? badge(
                              d.obito || "Óbito não informado",
                              d.obito === "Óbito registrado"
                                  ? "orange"
                                  : "gray",
                          )
                        : "");
            }
            const notice = a.rede.truncado
                ? '<div class="notice">Quadro parcial. Consulte o acervo para ver outros resultados.</div>'
                : "";
            const history = (d.historico || []).map(
                (h) =>
                    `<a class="item" href="${escapeHtml(h.detalhes_url)}"><div class="grow">${esc(h.origem)}<small>${esc(h.consultado_em)}</small>${badge(h.resultado_rotulo || h.estado, /^(negativa|sem registros|nada consta)$/i.test(h.resultado_rotulo) ? "green" : "gray")}</div>${icon("arrow")}</a>`,
            );
            if (t === "Notas") {
                sheet.innerHTML = `<h3>Caderno do caso</h3><textarea id="note" maxlength="10000" aria-label="Anotações do caso" placeholder="Registre o que precisa verificar…">${esc(a.layout.nota)}</textarea><button class="primary" id="save">Salvar anotação</button>`;
                $("#save").onclick = () => {
                    a.layout.nota = $("#note").value;
                    persist();
                };
            } else if (t === "Origens") {
                sheet.innerHTML =
                    f.origens
                        .map(
                            (o) =>
                                `<a class="item" href="${o.lote ? "/app/consulta/lote/" + Number(o.lote) : "#caso/" + Number(o.investigacao_id)}"><div class="grow"><b>${esc(o.papel)}</b><small>${esc(src(o.fonte))} · ${esc(o.created_at.slice(0, 10).split("-").reverse().join("/"))}</small>${o.partida_doc ? "Via " + esc(o.partida || fmt(o.partida_doc)) : ""}<small>${esc(o.nome)}</small></div>${icon("arrow")}</a>`,
                        )
                        .join("") +
                    "<h3>Resultados de consultas</h3>" +
                    history.join("");
            } else if (t === "Análise") {
                const hits = a.pistas.filter(
                    (p) => p.meio === id || p.pessoas.includes(id),
                );
                sheet.innerHTML =
                    notice +
                    `<h3>Conexões em comum</h3>` +
                    (hits
                        .map(
                            (p) =>
                                `<div class="notice">Pista a verificar · ${esc(label(nodeBy(p.meio) || {}))}</div>${(p.outros_casos || []).map((o) => `<a class="item" href="#caso/${Number(o.id)}"><span class="ico">${icon("rede")}</span><div class="grow">${esc(o.nome)}<small>Outro caso · observado em ${esc(o.observado.slice(0, 10).split("-").reverse().join("/"))}</small></div>${icon("arrow")}</a>`).join("")}${p.pessoas
                                    .map(nodeBy)
                                    .filter(Boolean)
                                    .map(
                                        (v) =>
                                            `<button class="item" data-go="${esc(v.id)}">${esc(v.rotulo)} ${icon("arrow")}</button>`,
                                    )
                                    .join("")}`,
                        )
                        .join("") ||
                        "<small>Nenhum contato em comum neste quadro.</small>") +
                    "<h3>Histórico do caso</h3>" +
                    (a.historico
                        .map((h) =>
                            simple(
                                "Deixou de aparecer em " + h.data.slice(0, 10),
                                [
                                    h.registro.de,
                                    h.registro.rotulo,
                                    h.registro.para,
                                ].join(" · "),
                            ),
                        )
                        .join("") ||
                        "<small>Sem alterações anteriores.</small>");
                if (pid) {
                    const options = a.rede.nos.filter(
                        (v) => a.pessoas[v.id] && v.id !== id,
                    );
                    const manual = links.filter((v) => v.manual);
                    sheet.innerHTML +=
                        "<h3>Vínculos manuais</h3>" +
                        manual.map((v) => related(v, id)).join("") +
                        (options.length
                            ? `<form id="rel"><label>Relacionar com<select name="para">${options.map((v) => `<option value="${a.pessoas[v.id]}">${esc(v.rotulo)} · ${esc(fmt(v.documento))}</option>`).join("")}</select></label><label>Relação observada<input name="rotulo" required minlength="2" maxlength="120" placeholder="Descreva o vínculo"></label><button class="secondary">Adicionar ao caso</button></form>`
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
                                select(id, "Análise");
                                toast("Vínculo manual registrado");
                            } catch (err) {
                                toast(err.message);
                                e.submitter.disabled = false;
                            }
                        };
                }
            } else if (t === "Consultas") {
                sheet.innerHTML = `<input type="search" id="find" aria-label="Pesquisar fontes" placeholder="Buscar no catálogo" value="${esc(query)}"><div id="list"></div>`;
                const norm = (s) =>
                    s
                        .toLowerCase()
                        .normalize("NFD")
                        .replace(/[\u0300-\u036f]/g, "");
                const update = () => {
                    $("#list").innerHTML =
                        cat
                            .filter((c) =>
                                norm(
                                    c.nome + " " + c.grupo + " " + c.chave,
                                ).includes(norm($("#find").value)),
                            )
                            .map(
                                (c) =>
                                    `<a class="item" href="${escapeHtml(c.url)}"><span class="ico">${icon("doc")}</span><div class="grow">${esc(c.nome)}<small>${esc(c.grupo)}</small></div>${icon("arrow")}</a>`,
                            )
                            .join("") ||
                        '<div class="empty">Nenhuma consulta disponível para este filtro.</div>';
                };
                $("#find").oninput = update;
                update();
            } else if (pid) {
                const contacts = [],
                    family = [],
                    assets = [],
                    laws = [];
                for (const edge of links) {
                    const target = other(edge, id);
                    if (!target) continue;
                    const list = ["home", "telefone", "email"].includes(
                        kind(target),
                    )
                        ? contacts
                        : target.estado === "processo"
                          ? laws
                          : target.estado === "bem"
                            ? assets
                            : family;
                    list.push(related(edge, id));
                }
                const identity = (d.identidade || [])
                    .map((v) => simple(v.label, v.valor))
                    .concat(entries(n.meta) || []);
                if (d.renda)
                    identity.push(
                        simple("Renda presumida · estimativa", d.renda),
                    );
                const debts = history.filter((_, i) =>
                    /protesto|dívida|pgfn|restrição/i.test(
                        d.historico[i].origem,
                    ),
                );
                const cert = history.filter((_, i) =>
                    /certid|cnd|fgts/i.test(d.historico[i].origem),
                );
                const count = a.pistas.filter((p) =>
                    p.pessoas.includes(id),
                ).length;
                sheet.innerHTML =
                    notice +
                    `<div class="filter"><input id="find" type="search" placeholder="Buscar na ficha" aria-label="Buscar na ficha"><button class="link" data-query="certid">${icon("doc")}Certidões</button></div>` +
                    (count
                        ? `<button class="notice" id="hits">${icon("link")}${count} ${count === 1 ? "contato" : "contatos"} em comum · Ver pistas</button>`
                        : "") +
                    section(
                        "telefone",
                        "Contatos",
                        contacts,
                        "telefone",
                        !!contacts.length,
                    ) +
                    section(
                        "rede",
                        "Vínculos",
                        family,
                        "vinculo",
                        !contacts.length && !!family.length,
                    ) +
                    section(
                        "pessoa",
                        n.tipo_pessoa === "PJ"
                            ? "Cadastro empresarial"
                            : "Identificação e renda",
                        identity,
                        "cadastro",
                    ) +
                    section("home", "Bens", assets, "imovel") +
                    section(
                        "processo",
                        "Justiça e dívidas",
                        laws.concat(debts),
                        "processo",
                    ) +
                    section("doc", "Certidões", cert, "certid") +
                    `<a class="link" href="/app/investigacao/${a.id}">Abrir ferramentas da versão atual ${icon("arrow")}</a>`;
                if ($("#hits"))
                    $("#hits").onclick = () => select(id, "Análise");
                $("#find").oninput = (e) =>
                    all("#sheet details").forEach((el) => {
                        const term = e.target.value.trim().toLowerCase();
                        el.hidden = !el.textContent
                            .toLowerCase()
                            .includes(term);
                        el.open = !!term && !el.hidden;
                    });
            } else {
                const process =
                    n.estado === "processo" && /^processo_\d+$/.test(n.id);
                sheet.innerHTML =
                    entries(n.meta) +
                    (process
                        ? `<a class="link" href="/app/processos/${n.id.split("_")[1]}">Abrir processo ${icon("arrow")}</a>`
                        : "") +
                    (n.previa?.token
                        ? '<button class="secondary" id="photo">Ver fachada</button><div id="picture"></div>'
                        : "") +
                    "<h3>Ligações</h3>" +
                    links
                        .map(
                            (edge) =>
                                related(edge, id) +
                                `<small>${esc(edge.explicacao)}</small><div class="filter">${["confirmado", "descartado"].map((key, i) => `<button class="${a.layout.marcas?.[edge.id] === key ? "selected" : "secondary"}" data-mark="${key}" data-edge="${esc(edge.id)}">${i ? "Descartar" : "Confirmar"}</button>`).join("")}</div>`,
                        )
                        .join("") +
                    `<button class="link" data-go="${esc(a.rede.raiz)}">Voltar à ficha principal</button>`;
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
                            toast(e.message);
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
                        select(id, "Consultas", b.dataset.query)),
            );
            all("[data-go]").forEach(
                (b) => (b.onclick = () => select(b.dataset.go)),
            );
            all("[data-copy]").forEach(
                (b) =>
                    (b.onclick = async () => {
                        try {
                            await navigator.clipboard.writeText(b.dataset.copy);
                            toast("Copiado");
                        } catch {
                            toast("Não foi possível copiar");
                        }
                    }),
            );
        } catch (e) {
            if (req === requestId && $("#sheet"))
                $("#sheet").textContent = e.message;
        }
    }
    route();
})();
