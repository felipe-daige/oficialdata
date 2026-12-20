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
        note: "M13 5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8M9 15l4-1L22 5l-3-3-9 9-1 4Z",
        pin: "M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 1-6 0 3 3 0 1 1 6 0",
        wallet: "M4 7l14-4v4M4 7h16v13H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2ZM20 11h-5a2.5 2.5 0 1 0 0 5h5",
        certificate:
            "M13 21H4V3h14v7M8 8h6M8 12h3M21 15a4 4 0 1 1-8 0 4 4 0 1 1 8 0ZM15 19l-1 3 3-1 3 1-1-3",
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
    function identityBadges(pj, status, obito) {
        return (
            badge(
                status
                    ? (pj ? "CNPJ " : "CPF ") + status
                    : "Situação não consultada",
                !status
                    ? "gray"
                    : /^(regular|ativa)$/i.test(status)
                      ? "green"
                      : "orange",
            ) +
            (pj
                ? ""
                : badge(
                      obito || "Óbito não informado",
                      obito === "Óbito registrado" ? "orange" : "gray",
                  ))
        );
    }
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
        ["home", "Investigar", "#inicio"],
        ["rede", "Meus casos", "#casos"],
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
    const rail = $("#rail"),
        wide = matchMedia("(min-width:821px)");
    function railOpen(open) {
        document.body.classList.toggle("expanded", open);
        for (const b of all("#brand, #menu, #profileMenu")) {
            b.setAttribute("aria-expanded", String(open));
            b.setAttribute("aria-controls", "rail");
            b.title = open ? "Recolher menu" : "Expandir menu";
        }
    }
    railOpen(false);
    wide.addEventListener("change", () => railOpen(false));
    rail.onpointerenter = (e) => {
        if (wide.matches && e.pointerType === "mouse") railOpen(true);
    };
    rail.onpointerleave = (e) => {
        if (wide.matches && e.pointerType === "mouse") railOpen(false);
    };
    rail.onfocusin = (e) => {
        if (wide.matches && e.target.matches(":focus-visible")) railOpen(true);
    };
    rail.onfocusout = (e) => {
        if (!rail.contains(e.relatedTarget)) railOpen(false);
    };
    $("#brand").onclick = $("#menu").onclick = () =>
        railOpen(!document.body.classList.contains("expanded"));
    $("#theme").onclick = () => {
        dark = document.body.classList.toggle("dark");
        localStorage.setItem("od-estudio-tema", dark ? "dark" : "light");
        if (!wide.matches) railOpen(false);
    };
    document.addEventListener("keydown", (e) => {
        if (
            e.key === "Escape" &&
            document.body.classList.contains("expanded")
        ) {
            if (!wide.matches) ($("#profileMenu") || $("#menu")).focus();
            railOpen(false);
        }
    });
    document.addEventListener("click", (e) => {
        if (
            !e.target.closest("#rail,#menu,#profileMenu") ||
            (!wide.matches && e.target.closest("#routes a"))
        )
            railOpen(false);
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
                        ? "Registro alterado em outra janela. Reabra para editar."
                        : "Não foi possível abrir. Confira sua sessão e tente novamente."),
            );
        return v;
    }
    const goals = [
        {
            key: "localizar",
            title: "Onde está?",
            hint: "Endereços e contatos",
            icon: "pin",
            kind: "telefone",
            sources: ["cadastro_quod", "investigativa_cpf"],
            match: /enderec|telefone|localiza|contato/,
        },
        {
            key: "bens",
            title: "O que tem?",
            hint: "Imóveis e veículos",
            icon: "home",
            kind: "home",
            match: /imov|veicul|patrimon|matricula|bens|propriedade/,
        },
        {
            key: "dividas",
            title: "O que deve?",
            hint: "Dívida ativa e protestos",
            icon: "wallet",
            kind: "processo",
            match: /divida|debit|pgfn|protest|cenprot|negativacao|cadin|passivo/,
        },
        {
            key: "vinculos",
            title: "Vínculos",
            hint: "Parentes, sócios e empresas",
            icon: "rede",
            kind: "rede",
            sources: ["investigativa_cpf", "cadastro"],
            match: /parent|socio|societ|vincul|familia|qsa/,
        },
        {
            key: "processos",
            title: "Processos",
            hint: "Ações e valores",
            icon: "processo",
            kind: "processo",
            match: /process|acao judicial|acoes judicia/,
        },
        {
            key: "certidoes",
            title: "Certidões",
            hint: "Emissões e comprovantes",
            icon: "certificate",
            kind: "doc",
            match: /certid|cnd|fgts/,
        },
    ];
    const goalFor = (key) => goals.find((g) => g.key === key);
    const caseHash = (id, goal) =>
        "#caso/" + Number(id) + (goal ? "/" + goal.key : "");
    function start(doc = "", goal = null) {
        const form = $("#create");
        form.reset();
        form.dataset.goal = goal?.key || "";
        form.querySelector("h2").textContent =
            goal?.title || "Nova investigação";
        form.elements.documento.value = doc;
        $("#invalid").textContent = "";
        $("#newCase").showModal();
        (doc && compactDocument(doc).length === 11
            ? form.elements.finalidade
            : form.elements.documento
        ).focus();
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
            showCase(data, goalFor(e.target.dataset.goal));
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
    function showCase(data, goal) {
        history.pushState(null, "", caseHash(data.id, goal));
        render(data);
    }
    function route() {
        render().catch((e) => toast(e.message));
    }
    window.addEventListener("hashchange", route);

    const normalizeText = (value) =>
        String(value ?? "")
            .toLowerCase()
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "");
    const compactDocument = (value) =>
        value.replace(/[.\s/-]/g, "").toUpperCase();
    const category = (item) =>
        item.alvo_tipo === "documento"
            ? item.alvo_documento?.length === 11
                ? "CPF"
                : "CNPJ"
            : {
                  nome: "Nome",
                  razao_social: "Razão social",
                  cpf_mascarado: "CPF parcial",
                  telefone: "Telefone",
                  email: "E-mail",
                  placa: "Placa",
              }[item.alvo_tipo] || "Outro";
    function entrance(cases, home) {
        const pageEl = $("#content");
        pageEl.innerHTML = `<div class="page landing">
        ${
            home
                ? `<section class="launch"><h2>Quem você quer investigar?</h2>
        <form id="quick"><div class="lookup">${icon("busca")}<input type="search" maxlength="20" aria-label="CPF ou CNPJ" placeholder="CPF ou CNPJ" required autocomplete="off"></div><button class="primary">Buscar ${icon("arrow")}</button></form>
        <a class="link" href="/app/investigacao">Usar nome, telefone, e-mail ou placa ${icon("arrow")}</a>
        <div class="goalHeader"><h3>O que você quer descobrir?</h3><button id="clearGoal" hidden class="link">Limpar</button></div>
        <div class="goals">${goals.map((g) => `<button data-goal="${g.key}" aria-pressed="false"><span class="goalIcon">${icon(g.icon)}</span><span>${g.title}<small>${g.hint}</small></span><span class="goalTick">${icon("check")}</span></button>`).join("")}</div></section>`
                : ""
        }
        <div class="casebar"><h2>${home ? "Retomar investigação" : "Meus casos"} <span>${cases.length}</span></h2>
        <div class="casefilters"><div class="lookup">${icon("busca")}<input id="caseSearch" type="search" aria-label="Buscar casos" placeholder="Nome, CPF, CNPJ ou nº"></div>
        <select id="caseType" aria-label="Tipo de caso"><option value="">Todos</option>${[...new Set(cases.map(category))].map((v) => `<option>${v}</option>`).join("")}</select></div></div>
        <div id="results" aria-live="polite"></div></div>`;
        if (home && !cases.length) {
            $(".casebar").hidden = true;
            $("#results").hidden = true;
        }
        let goal;
        if (home) {
            const form = $("#quick"),
                input = $("#quick input");
            function choose(next) {
                goal = next;
                $(".launch h2").textContent =
                    goal?.title || "Quem você quer investigar?";
                $("#clearGoal").hidden = !goal;
                for (const b of all(".goals button"))
                    b.setAttribute(
                        "aria-pressed",
                        String(goal?.key === b.dataset.goal),
                    );
                filter();
            }
            $("#clearGoal").onclick = () => choose(null);
            for (const b of all(".goals button"))
                b.onclick = () => {
                    const next = goalFor(b.dataset.goal);
                    if (goal === next) return choose(null);
                    choose(next);
                    if ([11, 14].includes(compactDocument(input.value).length))
                        form.requestSubmit();
                    else input.focus();
                };
            form.onsubmit = (e) => {
                e.preventDefault();
                const value = input.value.trim();
                if (!value) return input.focus();
                const found = cases.find(
                    (c) =>
                        c.alvo_tipo === "documento" &&
                        c.alvo_documento === compactDocument(value),
                );
                if (found) location.hash = caseHash(found.id, goal);
                else start(value, goal);
            };
        }
        const date = new Intl.DateTimeFormat("pt-BR", {
            day: "2-digit",
            month: "short",
            year: "numeric",
            timeZone: "America/Sao_Paulo",
        });
        function filter() {
            const q = normalizeText($("#caseSearch").value.trim()),
                type = $("#caseType").value;
            const filtered = cases.filter(
                (c) =>
                    (!type || type === category(c)) &&
                    (normalizeText(c.nome).includes(q) ||
                        String(c.id) === q.replace(/^#/, "") ||
                        (c.alvo_documento &&
                            compactDocument(q) &&
                            c.alvo_documento.includes(compactDocument(q)))),
            );
            $("#results").innerHTML = `<div class="panel">${
                filtered
                    .map((c) => {
                        const doc = fmt(c.alvo_documento),
                            name = c.nome || doc || "Caso " + c.id,
                            kind = category(c);
                        const detail = [
                            kind,
                            doc && doc !== name ? doc : "",
                            "#" + c.id,
                        ]
                            .filter(Boolean)
                            .join(" · ");
                        return `<a class="row case" href="${c.alvo_tipo === "documento" ? caseHash(c.id, goal) : "/app/investigacao/" + Number(c.id)}">
                <span class="avatar">${icon(kind === "CNPJ" ? "empresa" : kind === "CPF" ? "pessoa" : "rede")}</span>
                <div><span>${esc(name)}</span><small>${esc(detail)}</small></div>
                ${Number(c.fichas) ? `<small class="total">${Number(c.fichas)} ${Number(c.fichas) === 1 ? "ficha" : "fichas"}</small>` : ""}
                <small class="when" title="Última atualização">${c.updated_at ? date.format(new Date(c.updated_at)) : ""}</small>${icon("arrow")}</a>`;
                    })
                    .join("") ||
                `<div class="empty">${cases.length ? "Nenhum caso com esses filtros." : "Seus casos vão aparecer aqui."}<button class="link" id="resetCases">${cases.length ? "Limpar filtros" : "Nova investigação"}</button></div>`
            }</div>`;
            if ($("#resetCases"))
                $("#resetCases").onclick = () => {
                    if (!cases.length) return start("", goal);
                    $("#caseSearch").value = "";
                    $("#caseType").value = "";
                    filter();
                };
        }
        $("#caseSearch").oninput = $("#caseType").onchange = filter;
        filter();
    }
    async function render(data) {
        $("#content").onscroll = null;
        const turn = ++ticket;
        const [name, id, objective] = (
            location.hash.slice(1) || "inicio"
        ).split("/");
        if (
            name !== "perfil" ||
            ![profileTrail.at(-1)?.from, profileTrail.at(-1)?.to].includes(
                location.hash,
            )
        )
            profileTrail.length = 0;
        all("#routes a").forEach((a) =>
            a.classList.toggle(
                "selected",
                a.hash ===
                    "#" +
                        (name === "perfil"
                            ? "pessoas"
                            : name === "caso"
                              ? "casos"
                              : name),
            ),
        );
        const el = $("#content");
        el.innerHTML = '<div class="empty">Abrindo acervo…</div>';
        active = null;
        try {
            if (name === "perfil" && /^\d+$/.test(id)) {
                topbar("Pessoas", "Perfil");
                const [f, profile] = await Promise.all([
                    api("/ficha/" + id),
                    api("/perfil/" + id, {}),
                ]);
                if (turn !== ticket) return;
                el.scrollTop = 0;
                profilePage(el, f, profile);
                return;
            }
            if (name === "caso" && /^\d+$/.test(id)) {
                const payload = data || (await api("/caso/" + id, {}));
                if (turn !== ticket) return;
                active = payload;
                board(goalFor(objective));
                return;
            }
            const people = name === "pessoas",
                home = name === "inicio";
            topbar(
                "OficialData · Piloto",
                people ? "Pessoas" : home ? "Investigações" : "Meus casos",
            );
            if (!people) {
                const r = await api("/lista");
                if (ticket === turn) entrance(r.casos, home);
                return;
            }
            el.innerHTML = `<div class="page"><div class="line"><h2>Pessoas e empresas</h2><a class="link" href="#casos">Investigações ${icon("arrow")}</a></div>
            <div class="filter"><input id="search" placeholder="Nome, documento, origem ou caso" value="${esc(q)}"><select id="type" aria-label="Filtrar pessoas"><option value="">Todas</option><option value="PF">Pessoas físicas</option><option value="PJ">Empresas</option><option value="rede">Descobertas</option></select></div><div id="results"></div></div>`;
            let req = 0;
            async function list() {
                const n = ++req;
                const r = await api(
                    "/lista?" + new URLSearchParams({ q, tipo: type, page }),
                );
                if (ticket !== turn || req !== n) return;
                const items = r.pessoas;
                $("#results").innerHTML = `<div class="panel">${
                    items
                        .map((item, j) => {
                            const doc = fmt(
                                    item.documento || item.alvo_documento,
                                ),
                                nome = item.nome || doc;
                            return `<a class="row" data-row="${j}" href="#perfil/${Number(item.id)}"><span class="avatar">${item.nome ? esc(initials(nome)) : icon(doc.length === 14 ? "pessoa" : "empresa")}</span><div><b>${esc(nome)}</b><small>${esc(doc)}</small></div><div>${esc(item.papel)}<small>${esc(src(item.fonte))} · ${item.origens} ${Number(item.origens) === 1 ? "registro" : "registros"}</small></div>${icon("arrow")}</a>`;
                        })
                        .join("") ||
                    `<div class="empty">${"Nenhuma ficha encontrada. Abra um caso para incluir suas descobertas."}</div>`
                }</div>
 <div class="line">${page > 1 ? '<button id="prev">Anterior</button>' : ""}${r.mais ? '<button id="next">Próxima</button>' : ""}</div>`;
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
            {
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
            if (!synced) {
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
    function contactActions(value, edge = null, status = null) {
        const action = (code, text, glyph) => {
            const marked = status === code;
            const title = marked ? "Desfazer marcação" : text;
            return `<button title="${title}" aria-label="${title} contato" aria-pressed="${marked}" ${edge ? `data-mark="${code}" data-edge="${esc(edge)}"` : `data-choice="${code}"`}>${icon(glyph)}<span>${text}</span></button>`;
        };
        return `<div class="pfTools" role="group" aria-label="Ações de ${esc(value)}">${value ? `<button title="Copiar" aria-label="Copiar ${esc(value)}" data-copy="${esc(value)}">${icon("copiar")}<span>Copiar</span></button>` : ""}${edge ? action("confirmado", "Confirmar", "check") + action("descartado", "Descartar", "cross") : `<button data-register>${icon("doc")}<span>Registrar</span></button>`}</div>`;
    }
    async function copyContact(b) {
        try {
            await navigator.clipboard.writeText(b.dataset.copy);
            if (!b.isConnected || b.classList.contains("copied")) return;
            b.classList.add("copied");
            const original = b.innerHTML;
            b.innerHTML =
                icon("check") +
                (b.querySelector("span") ? "<span>Copiado</span>" : "");
            setTimeout(() => {
                b.classList.remove("copied");
                b.innerHTML = original;
            }, 1600);
        } catch {
            toast("Não foi possível copiar");
        }
    }
    function contactText(value, address) {
        if (!address) return esc(value);
        const pieces = String(value || "").split(
            /\s+·\s+(?=[^·]+\/[a-z]{2}(?:\s|$))/i,
        );
        const format = (part) =>
            esc(part).replace(
                /\b\d{5}-?\d{3}\b/g,
                '<span class="cep">$&</span>',
            );
        return (
            format(pieces[0]) +
            (pieces.length > 1
                ? `<span class="cityLine">${format(pieces.slice(1).join(" · "))}</span>`
                : "")
        );
    }
    function seenDate(date, recent = false) {
        return date
            ? `<span class="seenDate ${recent ? "recent" : ""}" title="Data informada pela fonte">${icon("calendar")}${esc(date)}</span>`
            : '<span class="undated">Sem data</span>';
    }
    const profileTrail = [];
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
                    !row.querySelector(".pfItem:not([hidden])");
            }
            section.hidden = !section.querySelector(".pfRow:not([hidden])");
        }
        const list = all(".pfOffer");
        let matches = 0;
        for (const item of list) {
            const match = compact(item.textContent).includes(q);
            item.hidden = !match || (!q && mode === "all");
            if (match) matches++;
        }
        $(".pfOffers").hidden = mode === "results" || (!!q && !matches);

        $("#pfEmpty").hidden = !!$(
            ".pfSection:not([hidden]), .pfOffers:not([hidden])",
        );
    }
    function profileNav() {
        const nav = $("#pfNav"),
            dialog = $("#pfJump"),
            content = $("#content");
        const sections = all(".pfSection");
        const targets = [];
        const menu = $(".pfIndex");
        menu.replaceChildren();
        for (const section of sections) {
            const rows = [...section.querySelectorAll(".pfRow")];
            if (!rows.length) continue;
            const title = section.querySelector("h2").textContent;
            const b = document.createElement("button");
            b.innerHTML =
                icon(
                    ["pin", "pessoa", "home", "processo", "doc"][
                        sections.indexOf(section)
                    ],
                ) +
                esc(title) +
                "<span>" +
                rows.filter((r) => !r.hasAttribute("data-offer")).length +
                "/" +
                rows.length +
                "</span>";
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
            const current =
                sections
                    .filter(
                        (s) => !s.hidden && s.getBoundingClientRect().top <= y,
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
                row.querySelector(".pfData").append(button);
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
        const pj = p.documento.length === 14;
        const name =
            p.nome ||
            d.resumo?.nome ||
            root.rotulo ||
            (pj ? "Empresa" : "Pessoa");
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
                        : /parente|familiar/.test(e.vinculo)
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
        const row = (glyph, title, items, limit = 3) =>
            items.length
                ? `<div class="pfRow" data-kind="${glyph}" data-limit="${limit}"><div class="pfLabel"><span class="symbol">${icon(title === "Endereços" || title === "Sede" ? "pin" : glyph)}</span>${esc(title)}</div><div class="pfData">${items.map((item) => `<div class="pfItem">${item}</div>`).join("")}</div></div>`
                : "";
        const section = (title, body) =>
            `<article class="pfSection vSheet"><div class="vHeading"><h2>${title}</h2>${title === "Onde encontrar" && groups.home.length ? `<button id="pfAddressHistory" class="plain">${icon("clock")} Histórico</button>` : ""}</div>${body}</article>`;
        const sharedWith = (n) =>
            (linksByNode.get(n.id) || [])
                .map((edge) => adjacent(edge, n.id))
                .filter((v) => v && v.id !== rede.raiz && v.tipo_pessoa);
        const sourceLabel = (edge) => {
            const text = esc(shortSource(edge));
            const logo = f.marcas?.[edge.fonte]?.logo;
            return logo?.startsWith("/images/")
                ? `<span class="pfHeaderSource"><img src="${escapeHtml(logo)}" alt="">${text}</span>`
                : text;
        };
        const contacts = (k, title) => {
            const items = groups[k].sort((a, b) => dateKey(b.e) - dateKey(a.e));
            return row(
                k,
                title,
                items.map(({ n, e }) => {
                    const others = sharedWith(n);
                    const shared = others.length
                        ? `${k === "telefone" ? "Telefone" : k === "home" ? "Endereço" : "E-mail"} em comum com ${others[0].rotulo}${others.length > 1 ? " e mais " + (others.length - 1) : ""}`
                        : "";
                    return `<div class="pfContact" data-contact-id="${esc(n.id)}">
                    <div class="grow"><span class="pfValue">${contactText(label(n), k === "home")}</span><small>${sourceLabel(e)}${e.visto_em ? ` · <span class="seenDate">${esc(e.visto_em)}</span>` : ""}</small>
                    ${e.fontes?.length > 1 ? badge(e.fontes.length + " origens") : ""}${shared && pessoas[others[0].id] ? `<a href="#perfil/${Number(pessoas[others[0].id])}">${hint(shared)}${icon("arrow")}</a>` : shared ? hint(shared) : ""}<span class="pfState"></span></div>

                    ${contactActions(label(n))}</div>`;
                }),
            );
        };
        const relatedRow = (k, title, ic) =>
            row(
                ic,
                title,
                groups[k].map(({ n, e }) => {
                    const href = pessoas[n.id]
                        ? "#perfil/" + pessoas[n.id]
                        : n.estado === "processo" && /^processo_\d+$/.test(n.id)
                          ? "/app/processos/" + n.id.split("_")[1]
                          : null;
                    const sub = [
                        e.rotulo,
                        n.estado === "processo"
                            ? n.meta?.Tribunal
                            : shortSource(e),
                        e.confianca_rotulo,
                        e.ate
                            ? "Até " + e.ate
                            : e.desde
                              ? "Desde " + e.desde
                              : null,
                    ].filter(Boolean);
                    const details = [
                        n.meta?.Assunto,
                        n.sub,
                        n.meta?.["Valor da causa"],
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
                    return `<${tag} class="pfRelation" ${href ? `href="${href}"` : ""}><div class="grow">${info(n.rotulo, sub.join(" · "))}${details ? `<small>${esc(details)}</small>` : ""}${firm ? hint("Vínculo com " + firm.rotulo) : ""}</div>${href ? icon("arrow") : ""}</${tag}>`;
                }),
            );
        const status = d.situacao || root.meta?.situacao_cadastral;
        const tags = [
            identityBadges(pj, status, d.obito),
            groups.law.length &&
                badge(
                    groups.law.length +
                        (groups.law.length === 1 ? " processo" : " processos"),
                    "orange",
                ),
        ].filter(Boolean);
        const results = new Map();
        for (const h of d.historico || [])
            if (!results.has(h.chave)) results.set(h.chave, h);
        const resultRows = [...results.values()].map((h) => {
            const result = h.resultado_rotulo || h.estado;
            const ok =
                /^(consulta negativa|negativa|sem registros?|nada consta|sem inscrição)$/i.test(
                    result,
                );
            if (/pgfn|divida_ativa/.test(h.chave) && ok)
                tags.push(badge("Dívida ativa · " + result, "green"));
            return `<a class="pfRelation" href="${escapeHtml(h.detalhes_url)}">${mark(f.marcas?.[h.chave])}<div class="grow">${info(h.origem, h.consultado_em)}</div>${badge(result, ok ? "green" : "gray")}${icon("arrow")}</a>`;
        });
        const identity = [
            ...d.identidade,
            ...Object.entries(root.meta || {})
                .filter(([, v]) => v && typeof v !== "object")
                .map(([key, valor]) => ({ label: src(key), valor })),
        ];
        const body =
            section(
                "Onde encontrar",
                contacts("home", pj ? "Sede" : "Endereços") +
                    contacts("telefone", "Telefones") +
                    contacts("email", "E-mails"),
            ) +
            section(
                pj ? "Cadastro e sócios" : "Identidade e vínculos",
                row(
                    "doc",
                    pj ? "CNPJ" : "CPF",
                    [
                        status || d.obito
                            ? info(status || "Situação não informada", d.obito)
                            : "",
                        ...identity
                            .filter((v) => v.valor && v.valor !== name)
                            .map((v) => info(v.valor, v.label)),
                    ].filter(Boolean),
                    1,
                ) +
                    relatedRow("family", "Parentes", "pessoa") +
                    relatedRow(
                        "company",
                        pj ? "Sócios e empresas" : "Empresas",
                        "empresa",
                    ) +
                    relatedRow("others", "Vínculos", "rede"),
            ) +
            section("Patrimônio", relatedRow("asset", "Bens", "home")) +
            section(
                "Justiça e dívidas",
                relatedRow("law", "Processos", "processo"),
            ) +
            section(
                "Outras consultas",
                (d.renda != null
                    ? row("wallet", "Renda presumida", [
                          info(d.renda, "Estimativa"),
                      ])
                    : "") + row("doc", "Consultas", resultRows),
            );
        const monitor =
            "/app/monitoramento/contratar?documento=" +
            encodeURIComponent(p.documento);
        const masked = titleDoc
            .replace(/^(CPF )\d{3}(\.\d{3}\.\d{3}-)\d{2}/, "$1•••$2••")
            .replace(/^(CNPJ )\w{2}(\..*-)\d{2}/, "$1••$2••");
        const originLogo = (edge) => {
            const keys = [edge.fonte || edge.origem, ...(edge.fontes || [])];
            const logos = new Map();
            for (const key of keys) {
                const brand = data.marcas?.[key] || f.marcas?.[key];
                if (brand?.logo) logos.set(brand.logo, brand);
            }
            return logos.size
                ? [...logos.values()].map((brand) => mark(brand)).join("")
                : mark(null, edge.investigacao_id ? "rede" : "doc");
        };
        const originRows = f.origens
            .map(
                (o) =>
                    `<div class="pfOrigin">${originLogo(o)}<div class="grow">${info(o.papel, [src(o.fonte), shortDate(o.created_at), o.partida && "Via " + o.partida].filter(Boolean).join(" · "))}${o.lote || o.investigacao_id ? `<a class="link" href="${o.lote ? "/app/consulta/lote/" + Number(o.lote) : "#caso/" + Number(o.investigacao_id)}">${esc(o.nome || "Ver consulta")} ${icon("arrow")}</a>` : ""}</div></div>`,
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
            ? `<div class="stem vShared"></div><div class="vNode"><span class="warn">Telefone em comum</span><b>${esc(sharedPhone.rotulo)}</b><small>Indício de vínculo</small>${pessoas[sharedPhone.id] ? `<a class="link" href="#perfil/${Number(pessoas[sharedPhone.id])}">Abrir ficha</a>` : ""}</div>`
            : "";
        const graphNodes = graph
            .map(
                (item, i) =>
                    `<div><div class="stem"></div><div class="vNode"><span class="symbol">${icon(["pin", "telefone", "empresa"][i])}</span><small>${graphLabels[i]}</small><b>${item ? esc(label(item.n)) : "Sem informação"}</b>${item ? `<small>${esc([shortSource(item.e), item.e.visto_em].filter(Boolean).join(" · "))}</small><button data-evidence="${i}">Ver origem</button>` : ""}</div>${i === 1 ? sharedNode : ""}</div>`,
            )
            .join("");
        el.innerHTML = `<div id="pfV4"><div class="vHeader"><button id="profileMenu" aria-label="Menu" aria-controls="rail" aria-expanded="false">${icon("menu")}</button><img alt="OD" src="/binary_files/logo/oficialdata-symbol-white.png"><strong>OficialData</strong><small class="crumb">　/　 Pessoas　 /　 Ficha investigativa</small>
        <div class="push" id="vReturn"><a href="#pessoas">Pessoas</a></div>
        <details class="vOptions"><summary aria-label="Mais ações">${icon("more")}</summary><div>
        <button id="pfConsult">${icon("busca")}Consultar</button>
        <a href="${monitor}">${icon("bell")}Acompanhar</a>
        <button id="pfPrint">${icon("download")}PDF</button>
        <a href="#casos">Meus casos</a><a href="#inicio">Início</a>
        </div></details>
        <button id="vTheme" aria-label="Alternar tema">${icon("sun")}</button></div>
        <div class="vMain"><article class="vHero">
        <div class="vFlex"><div class="vAvatar">${/^\d/.test(name) ? icon(pj ? "empresa" : "pessoa") : esc(initials(name))}</div>
        <div><h1>${esc(name)}</h1><details class="vDocument"><summary title="Ver documento completo">${esc(masked)}${d.resumo?.idade ? "　·　" + esc(d.resumo.idade) + " anos" : ""}</summary>${esc(titleDoc)}</details></div>
        <div class="push vTags">${tags.join("")}</div></div>
        <div class="vTabs">${["Ficha", "Quadro", "Origens", "Anotações"].map((t, i) => `<button class="${i ? "" : "on"}" data-view="${i}" aria-pressed="${!i}">${icon(["list", "rede", "doc", "note"][i])}${t}</button>`).join("")}</div></article>
        <div data-page="0">
        <div class="vBar pfFilters" id="pfNav">
        <div class="modes" role="group" aria-label="Mostrar na ficha"><button data-mode="all" aria-pressed="true">Tudo</button><button data-mode="results" aria-pressed="false">Resultados</button><button data-mode="new" aria-pressed="false">Consultar</button></div>
        <label class="vFind">${icon("busca")}<input type="search" id="pfFind" placeholder="Buscar na ficha" aria-label="Buscar na ficha"></label>
        <button class="indexBtn" data-index aria-label="Ir para uma seção">${icon("list")}</button></div>
        <div class="vLayout profile"><div class="pfPaper">
        <div id="pfEmpty" hidden>Nenhum item neste filtro. <button id="pfClear">Mostrar tudo</button></div>
        ${rede.truncado ? '<div class="notice">Dados parciais nesta ficha.</div>' : ""}
        ${body}<article class="pfOffers vSheet"><div class="vHeading"><h2>Mais consultas</h2><button id="allSources" class="plain">Ver todas ${icon("arrow")}</button></div><div id="pfOptions">Carregando catálogo…</div></article>
        </div><aside><section><h3 class="vFlex">${icon("list")}Nesta ficha</h3><nav class="pfIndex"></nav></section>
        <section class="vLog"><h3 class="vFlex">${icon("note")}Caderno</h3><div id="pfRecent"></div><button class="vInline" id="openNotes">Abrir anotações ${icon("arrow")}</button></section>
        </aside></div></div>
        <div data-page="1" hidden><div class="boardBar"><h2>Vínculos em destaque</h2><button id="toBoard" class="primary">${icon("expandir")}Abrir quadro investigativo</button></div>
        <article class="vGraph"><div class="vNode center"><b>${esc(name)}</b><br>${esc(masked)}</div><div class="stem"></div><div class="branches">${graphNodes}</div></article></div>
        <article data-page="2" class="vSheet more" id="pfSources" hidden><div class="vHeading"><h2>Origens por informação</h2></div>${Object.values(
            groups,
        )
            .flat()
            .map(
                ({ n, e }) =>
                    `<div class="evidence" data-proof="${esc(n.id)}">${originLogo(e)}<div class="grow proofData"><div>${esc(label(n))}<small>${esc(e.fonte_rotulo || shortSource(e))}</small></div>${e.visto_em ? `<small>${esc(e.visto_em)}</small>` : ""}</div></div>`,
            )
            .join("")}
        <h2>Consultas e casos</h2>${originRows || "<p>Nenhuma origem registrada.</p>"}</article>
        <article data-page="3" class="vSheet notebook" hidden><div class="vHeading"><h2>Anotações da investigação</h2></div>
        <div id="pfHistory"></div><p>Registre tentativas de contato, visitas e próximos passos.</p><textarea id="pfNote" aria-label="Anotações da ficha" maxlength="10000" placeholder="Escreva uma anotação…">${esc(estado.nota)}</textarea>
        <div class="line"><small id="pfSaved" role="status">Só na sua conta</small><button id="saveNote" class="primary">Salvar</button></div></article>
        </div></div>
        <dialog id="pfJump" aria-label="Seções da ficha"></dialog>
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
        find.oninput = profileLimits;
        for (const b of all(".pfFilters [data-mode]"))
            b.onclick = () => apply(b.dataset.mode);
        $("#pfClear").onclick = () => {
            find.value = "";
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
        $("#profileMenu").onclick = () =>
            railOpen(!document.body.classList.contains("expanded"));
        $("#vTheme").onclick = () => $("#theme").click();
        function view(index) {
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
        const previous = profileTrail.at(-1);
        if (previous?.to === location.hash) {
            $("#vReturn").innerHTML =
                '<button class="link" id="pfReturn">' +
                icon("back") +
                "Ficha anterior</button>";
            $("#pfReturn").onclick = () => history.back();
        }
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
        const restore =
            previous?.from === location.hash ? profileTrail.pop() : null;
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
        all(".pfTools [data-copy]").forEach(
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
        const stock = api("/catalogo/" + p.id);
        stock
            .then((catalog) => {
                const available = catalog.filter((c) => !results.has(c.chave));
                if (!offers.isConnected) return;
                const blocks = all(".pfSection");
                const used = new Set();
                const selected = [
                    [
                        0,
                        "Localização",
                        "pin",
                        /^cadastro_quod$/,
                        !groups.home.length && !groups.telefone.length,
                    ],
                    [
                        0,
                        "E-mails",
                        "email",
                        /^investigativa_cpf$/,
                        !groups.email.length,
                    ],
                    [
                        1,
                        pj ? "CNPJ" : "CPF",
                        "doc",
                        /^(cadastro|cadastro_pf|receita_cpf|receita_cnpj)$/,
                        !status,
                    ],
                    [
                        1,
                        "Parentes",
                        "pessoa",
                        /^investigativa_cpf$/,
                        !pj && !groups.family.length,
                    ],
                    [
                        1,
                        "Empresas",
                        "empresa",
                        /^jucesp_nire_socio$/,
                        !groups.company.length,
                    ],
                    [2, "Imóveis", "home", /^pesquisa_previa_bens$/],

                    [
                        3,
                        "Processos",
                        "processo",
                        /^tjsp(_processos|_eproc_distribuicao)?$/,
                        !groups.law.length,
                    ],
                    [3, "Protestos", "wallet", /^protestos$/],
                    [3, "Dívida ativa", "doc", /^(pgfn_devedores|pgfn)$/],
                    [
                        4,
                        "Renda presumida",
                        "wallet",
                        /^renda_presumida$/,
                        d.renda == null,
                    ],
                    [4, "Certidões", "doc", /^cnd_federal(_direta)?$/],
                ];
                for (const [
                    index,
                    title,
                    glyph,
                    pattern,
                    show = true,
                ] of selected) {
                    if (!show) continue;
                    const c = available.find(
                        (c) => !used.has(c.chave) && pattern.test(c.chave),
                    );
                    if (!c) continue;
                    used.add(c.chave);
                    const item = document.createElement("div");
                    item.className = "pfRow offerLine";
                    item.dataset.kind = glyph;
                    item.dataset.offer = "";
                    item.innerHTML = `<div class="pfLabel"><span class="symbol">${icon(glyph)}</span>${title}</div><span class="offerInfo" title="${esc(c.nome)}">${c.marca?.logo ? mark(c.marca) : ""}<span>${esc(c.nome)}</span></span><a class="offerPrice" href="${escapeHtml(c.url)}">${icon("busca")}${esc(c.preco_label || "Consultar")}</a>`;
                    blocks[index].append(item);
                }
                offers.innerHTML = available
                    .filter((c) => !used.has(c.chave))
                    .map(
                        (c) =>
                            `<a class="pfOffer" title="${esc(c.nome)}" href="${escapeHtml(c.url)}">${mark(c.marca)}<div class="grow">${info(c.nome, c.marca?.nome || c.grupo)}${c.preco_label ? `<small class="offerAmount">${esc(c.preco_label)}</small>` : ""}</div>${icon("arrow")}</a>`,
                    )
                    .join("");
                profileNav();
                filterProfile();
            })
            .catch(
                () =>
                    (offers.innerHTML =
                        "<small>Não foi possível carregar as fontes.</small>"),
            );
        $("#closeSources").onclick = () => dialog.close();
        $("#allSources").onclick = $("#pfConsult").onclick = async () => {
            options.open = false;
            try {
                const cat = await stock;
                if (!dialog.isConnected) return;
                catalogSheet(
                    dialog.querySelector("#sheet"),
                    cat,
                    "",
                    f,
                    linksByNode.get(rede.raiz) || [],
                );
                dialog.showModal();
                $("#find").focus();
            } catch (e) {
                toast(e.message);
            }
        };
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
    function board(goal) {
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
 <dialog id="nodePicker"><div class="line"><h2>Itens do quadro</h2><button aria-label="Fechar lista">${icon("cross")}</button></div>
 <div class="lookup">${icon("busca")}<input type="search" aria-label="Buscar no quadro" placeholder="Nome, contato ou processo"></div><div id="nodeResults"></div></dialog>
 <div class="tools bottom"><button id="browseNodes">${icon("list")}Lista</button><button title="Diminuir" id="out">${icon("minus")}</button><span id="scale"></span><button title="Ampliar" id="in">${icon("plus")}</button><button title="Enquadrar" id="fit">${icon("expandir")}</button><button title="Organizar" id="organize">${icon("organizar")}</button></div>
 <div class="tools legend"><i></i>Registro <i></i>Pista</div></div><section id="drawer" hidden></section></div>`;
        all("[data-filter]").forEach(
            (b) =>
                (b.onclick = () => {
                    filter = b.dataset.filter;
                    draw();
                }),
        );
        const picker = $("#nodePicker"),
            input = picker.querySelector("input");
        function searchNodes() {
            const norm = (v) => normalizeText(v).replace(/[\s().,-]/g, "");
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
                            `<button data-pick="${esc(n.id)}"><span class="ico">${icon(kind(n))}</span><span class="grow">${esc(label(n))}<small>${esc(n.id === a.rede.raiz ? "Investigado" : n.tipo_informacao ? n.rotulo : n.sub)}</small></span>${icon("arrow")}</button>`,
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
                place(drag.node);
                lines();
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
                transform();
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
        if (goal || innerWidth > 820 || a.open)
            select(selected, "Ficha", "", goal);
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
        return `<div class="item identity"><small>${esc(k)}</small><span class="grow">${esc(v)}</span></div>`;
    }
    const entries = (obj) =>
        Object.entries(obj || {})
            .filter(([, v]) => v != null && v !== "" && typeof v !== "object")
            .map(([k, v]) => simple(src(k), v))
            .join("");

    function shortSource(edge) {
        const key = edge.fonte || edge.origem;
        if (edge.fontes?.length > 1) return edge.fonte_rotulo;
        if (key === "cadastro_local") return "Receita Federal";
        if (["investigativa_cpf", "cadastro", "cadastro_quod"].includes(key))
            return src(key);
        return edge.fonte_rotulo || src(key);
    }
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
        <span>${contactText(value, kind(n) === "home")}</span>
        ${process && n.meta?.Assunto ? `<small>${esc(n.meta.Assunto)}</small>` : ""}
        <small title="${esc(edge.fonte_rotulo || source)}">${esc(info.filter(Boolean).join(" · "))}</small>${contact && edge.visto_em ? seenDate(edge.visto_em) : ""}
        ${mark ? badge(mark === "confirmado" ? "Confirmado por você" : "Descartado", mark === "confirmado" ? "green" : "gray") : ""}</button>
        ${amount ? `<span class="money"><small>Valor da causa</small>${esc(amount)}</span>` : ""}
        ${contact ? `<button title="Copiar" aria-label="Copiar ${esc(value)}" data-copy="${esc(value)}">${icon("copiar")}</button>` : ""}
        <button title="Ver detalhes" aria-label="Detalhes de ${esc(value)}" data-go="${esc(n.id)}">${icon("arrow")}</button></div>`;
    }
    function dateKey(edge) {
        const date = edge.visto_em?.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        return date ? Number(date[3] + date[2] + date[1]) : 0;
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
    const shortDate = (value) =>
        String(value || "")
            .slice(0, 10)
            .replace(/^(\d{4})-(\d{2})-(\d{2})$/, "$3/$2/$1");
    const heading = (ico, title, count) =>
        `<div class="partTitle">${icon(ico)}${title}${count === undefined ? "" : `<span>${count}</span>`}</div>`;
    function mark(brand, k = "doc") {
        const bg = /^#[a-f0-9]{3,8}$/i.test(brand?.fundo)
            ? brand.fundo
            : "#ffffff";
        return `<span class="stamp" title="${esc(brand?.nome)}">${icon(k)}${brand?.logo?.startsWith("/images/") ? `<img alt="" loading="lazy" src="${escapeHtml(brand.logo)}" style="background-color:${bg}">` : ""}</span>`;
    }
    $("#content").addEventListener(
        "error",
        (e) => {
            if (e.target.matches?.(".stamp img")) e.target.hidden = true;
        },
        true,
    );
    function tabsFor(list) {
        return `<div class="switches">${list.map(([key, title], i) => `<button data-mode="${key}" aria-pressed="${!i}">${title}</button>`).join("")}</div>`;
    }
    function setMode(button) {
        for (const b of button.parentElement.children)
            b.setAttribute("aria-pressed", String(b === button));
        return button.dataset.mode;
    }
    function catalogSheet(sheet, cat, query, f, links, goal) {
        const storageKey =
            "od-estudio-favoritas-" + document.body.dataset.account;
        const favorites = new Set();
        try {
            for (const key of JSON.parse(
                localStorage.getItem(storageKey) || "[]",
            ))
                favorites.add(key);
        } catch {}
        const past = new Map();
        for (const h of f.dados.historico || [])
            if (!past.has(h.chave)) past.set(h.chave, h);
        const network = new Set(links.flatMap((e) => e.fontes || [e.fonte]));
        const options = (key) =>
            [...new Set(cat.map((c) => c[key]).filter(Boolean))]
                .sort((a, b) => a.localeCompare(b, "pt-BR"))
                .map((n) => `<option>${esc(n)}</option>`)
                .join("");
        sheet.innerHTML = `<div class="catalogTools">
            ${goal ? `<button class="link" id="goalFilter" aria-label="Remover filtro de objetivo">${icon(goal.icon)}${goal.title} ${icon("cross")}</button>` : ""}
            <div class="lookup">${icon("busca")}<input type="search" id="find" placeholder="Nome, assunto ou órgão" aria-label="Pesquisar fontes" value="${esc(query)}"></div>
            ${tabsFor([
                ["all", "Todas"],
                ["fav", "Favoritas"],
                ["past", "Histórico"],
            ])}
            <div class="pickers"><select id="category" aria-label="Categoria"><option value="">Todas as categorias</option>${options("grupo")}</select>
            <button id="refine" class="secondary" aria-expanded="false" aria-controls="extra">${icon("filter")}Filtros</button></div>
            <div id="extra" hidden><select id="scope" aria-label="Esfera"><option value="">Todas as esferas</option>${options("esfera")}</select>
            <select id="state" aria-label="Presença na ficha"><option value="">Todas as fontes</option><option value="new">Sem histórico</option><option value="board">No quadro</option></select></div>
            </div><div class="line resultCount"><span id="match" role="status"></span><button class="link" id="reset">Limpar filtros</button></div><div id="list"></div>`;
        let mode = "all";
        const list = $("#list"),
            category = $("#category"),
            scope = $("#scope"),
            state = $("#state"),
            find = $("#find");
        function update() {
            const terms = normalizeText(find.value.trim()).split(/\s+/);
            const selected = cat.filter((c) => {
                if (
                    (mode === "fav" && !favorites.has(c.chave)) ||
                    (mode === "past" && !past.has(c.chave))
                )
                    return false;
                if (
                    (category.value && category.value !== c.grupo) ||
                    (scope.value && scope.value !== c.esfera)
                )
                    return false;
                if (
                    (state.value === "new" && past.has(c.chave)) ||
                    (state.value === "board" && !network.has(c.chave))
                )
                    return false;
                const text = normalizeText(
                    [c.nome, c.grupo, c.chave, c.marca?.nome, c.esfera].join(
                        " ",
                    ),
                );
                return (
                    (!goal ||
                        goal.sources?.includes(c.chave) ||
                        goal.match.test(text)) &&
                    terms.every((t) => text.includes(t))
                );
            });
            $("#match").textContent =
                selected.length +
                (selected.length === 1 ? " fonte" : " fontes");
            $("#reset").hidden = !(
                goal ||
                category.value ||
                scope.value ||
                state.value ||
                find.value ||
                mode !== "all"
            );
            const extra = Number(!!scope.value) + Number(!!state.value);
            $("#refine").innerHTML =
                icon("filter") + "Filtros" + (extra ? ` (${extra})` : "");
            list.innerHTML =
                selected
                    .map((c) => {
                        const h = past.get(c.chave),
                            saved = favorites.has(c.chave);
                        const tag = network.has(c.chave)
                            ? badge("No quadro", "green")
                            : h
                              ? badge(h.estado || "Histórico", "gray")
                              : "";
                        return `<div class="sourceRow">
                <a class="sourceOpen" href="${escapeHtml(mode === "past" && h?.detalhes_url ? h.detalhes_url : c.url)}">
                ${mark(c.marca, /judic|process|justi/i.test(c.grupo) ? "processo" : "doc")}
                <span class="grow"><span class="sourceName" title="${esc(c.nome)}">${esc(c.nome)}</span><small>${esc(c.marca?.nome || c.grupo)}${mode === "past" && h?.consultado_em ? " · " + esc(h.consultado_em) : ""}</small>${mode !== "past" && c.preco_label ? `<small class="offerAmount">${esc(c.preco_label)}</small>` : ""}${tag}</span>${mode === "past" ? icon("arrow") : ""}</a>
                <button class="star" data-star="${esc(c.chave)}" aria-pressed="${saved}" aria-label="Favoritar ${esc(c.nome)}" title="${saved ? "Remover dos favoritos" : "Favoritar neste navegador"}">${icon("star")}</button></div>`;
                    })
                    .join("") ||
                `<div class="quiet">${icon(mode === "fav" ? "star" : "busca")}${mode === "fav" && !favorites.size ? "Use a estrela para guardar uma fonte neste navegador." : mode === "past" ? "Nenhuma fonte disponível com histórico para esta seleção. Veja todos os resultados em Origens." : "Nenhuma fonte encontrada. Tente outro filtro."}</div>`;
            sheet.scrollTop = 0;
        }
        list.onclick = (e) => {
            const b = e.target.closest("[data-star]");
            if (!b) return;
            const key = b.dataset.star;
            if (favorites.has(key)) favorites.delete(key);
            else favorites.add(key);
            try {
                localStorage.setItem(
                    storageKey,
                    JSON.stringify([...favorites]),
                );
            } catch {
                toast("Favoritos disponíveis só nesta sessão.");
            }
            if (mode === "fav") {
                const top = sheet.scrollTop;
                update();
                sheet.scrollTop = top;
            } else {
                b.setAttribute("aria-pressed", String(favorites.has(key)));
                b.title = favorites.has(key)
                    ? "Remover dos favoritos"
                    : "Favoritar neste navegador";
            }
        };
        $("#refine").onclick = (e) => {
            const extra = $("#extra");
            extra.hidden = !extra.hidden;
            e.currentTarget.setAttribute(
                "aria-expanded",
                String(!extra.hidden),
            );
        };
        all("#sheet [data-mode]").forEach(
            (b) =>
                (b.onclick = () => {
                    mode = setMode(b);
                    update();
                }),
        );
        function clearGoal() {
            goal = null;
            $("#goalFilter")?.remove();
        }
        if (goal)
            $("#goalFilter").onclick = () => {
                clearGoal();
                update();
            };
        $("#reset").onclick = () => {
            clearGoal();
            category.value = scope.value = state.value = find.value = "";
            mode = setMode($("#sheet [data-mode]"));
            update();
        };
        find.oninput =
            category.onchange =
            scope.onchange =
            state.onchange =
                update;
        update();
    }
    function sourceTrail(sheet, f, history, activeId) {
        const groups = [
            ["case", "rede", "Casos e vínculos", []],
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
            const title = o.nome || o.papel;
            const details = [
                o.nome && o.papel,
                brand?.nome || src(o.fonte),
                shortDate(o.created_at),
            ].filter(Boolean);
            const tag = href ? "a" : "div";
            groups[batch ? 1 : 0][3]
                .push(`<${tag} class="item trail" ${href ? `href="${href}"` : ""}>
                ${mark(brand, batch ? "busca" : o.partida_doc ? "link" : "rede")}
                <div class="grow">${esc(title)}
                ${o.partida_doc ? `<small>Via ${esc(o.partida || fmt(o.partida_doc))}</small>` : ""}
                <small>${esc(details.join(" · "))}</small>
                ${o.investigacao_id === activeId ? badge("Neste caso") : ""}</div>${href ? icon("arrow") : ""}</${tag}>`);
        }
        sheet.innerHTML = `<div class="catalogTools">
            <div class="lookup">${icon("busca")}<input id="originFind" type="search" placeholder="Caso, pessoa, fonte ou data" aria-label="Buscar origens"></div>
            ${tabsFor([
                ["all", "Tudo"],
                ["case", "Vínculos"],
                ["records", "Consultas"],
            ])}</div><div id="trailList">${groups.map(([key, k, title, items]) => `<section data-trail="${key}">${heading(k, title, items.length)}${items.join("")}</section>`).join("")}</div><div class="quiet" id="noOrigin" hidden>${icon("doc")}Nenhuma origem encontrada.</div>`;
        let mode = "all";
        function filter() {
            const term = normalizeText($("#originFind").value.trim());
            let total = 0;
            for (const section of all("[data-trail]")) {
                let count = 0;
                for (const row of section.querySelectorAll(".item")) {
                    row.hidden = !normalizeText(row.textContent).includes(term);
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
                : "Contato compartilhado";
            return `<article class="lead" data-contact="${esc(contact ? kind(contact) : "link")}">
                <div class="leadTop">${icon(contact ? kind(contact) : "link")}${esc(contact?.rotulo || "Contato")}${badge("Pista", "orange")}</div>
                <button class="contactValue" data-go="${esc(p.meio)}">${esc(identifier)}${icon("arrow")}</button>
                <div class="proof" ${evidence.size ? "" : "hidden"}>${[...evidence].map(([name, e]) => `<span>${mark(f?.marcas?.[e.fonte], "doc")}${esc(name)}${e.visto_em ? " · " + esc(e.visto_em) : ""}</span>`).join("")}</div>
                ${joined.map((v) => `<button class="item trail" data-go="${esc(v.id)}">${mark(null, kind(v))}<span class="grow">${esc(v.rotulo)}<small>${esc(context(v.id))}</small></span>${icon("arrow")}</button>`).join("")}
                ${external.map((o) => `<a class="item trail" href="#caso/${Number(o.id)}">${mark(null, "rede")}<span class="grow">${esc(o.nome || "Caso " + o.id)}<small>Outro caso · observado em ${esc(shortDate(o.observado))}</small></span>${icon("arrow")}</a>`).join("")}
            </article>`;
        });
        return (
            heading("link", "Contatos em comum", hits.length) +
            (hits.length
                ? `<small class="explain">Um contato compartilhado é uma pista. Confira a fonte antes de registrar um vínculo.</small>${hits.length > 2 ? `<div class="leadFilters"><div class="lookup">${icon("busca")}<input type="search" id="leadFind" aria-label="Filtrar pistas" placeholder="Contato, pessoa ou caso"></div><select id="leadKind" aria-label="Tipo de contato"><option value="">Todos</option><option value="telefone">Telefones</option><option value="email">E-mails</option><option value="home">Endereços</option></select></div><small id="leadEmpty" hidden>Nenhuma pista com esses filtros.</small>` : ""}${members.join("")}`
                : `<div class="quiet">${icon("busca")}Nenhum telefone, e-mail ou endereço em comum encontrado nos quadros analisados.</div>`)
        );
    }
    function pastChanges(history) {
        return `<details class="changes"><summary>${icon("clock")}<span class="grow">Histórico do caso</span>${badge(history.length, "gray")}${icon("arrow")}</summary>
        ${history.map((h) => `<div class="change"><small>${esc(shortDate(h.data))} · Deixou de aparecer</small>${esc(h.registro.de)}<span>${icon("link")}${esc(h.registro.rotulo)}</span>${esc(h.registro.para)}</div>`).join("") || '<small class="quiet">Sem alterações anteriores.</small>'}</details>`;
    }
    async function select(id, t = "Ficha", query = "", goal = null) {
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
                const result = h.resultado_rotulo || h.estado;
                const clear =
                    /^(consulta negativa|negativa|sem registros?|nada consta|sem inscrição)$/i.test(
                        result,
                    );
                return `<div class="item outcome">${mark(f?.marcas?.[h.chave])}<a class="grow" href="${escapeHtml(h.detalhes_url)}">${esc(h.origem)}<small>${esc(h.consultado_em)}</small>
                    ${badge(result, clear ? "green" : "gray")}${h.comprovante_estado ? `<small>${esc(h.comprovante_estado)}</small>` : ""}</a>
                    ${h.comprovante_url ? `<a class="link" href="${escapeHtml(h.comprovante_url)}" target="_blank" rel="noopener">${icon("doc")}Comprovante</a>` : icon("arrow")}</div>`;
            });
            if (t === "Notas") {
                sheet.innerHTML = `<h3>Caderno do caso</h3><textarea id="note" maxlength="10000" aria-label="Anotações do caso" placeholder="Registre o que precisa verificar…">${esc(a.layout.nota)}</textarea><button class="primary" id="save">Salvar anotação</button>`;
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
                        heading("rede", "Vínculos manuais", manual.length) +
                        manual.map((v) => related(v, id)).join("") +
                        (options.length
                            ? `<details class="newLink"><summary>${icon("plus")}Registrar vínculo</summary><form id="rel"><label>Relacionar com<select name="para">${options.map((v) => `<option value="${a.pessoas[v.id]}">${esc(v.rotulo)} · ${esc(fmt(v.documento))}</option>`).join("")}</select></label><label>Relação observada<input name="rotulo" required minlength="2" maxlength="120" placeholder="Descreva o vínculo"></label><button class="secondary">Adicionar ao caso</button></form></details>`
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
                sheet.insertAdjacentHTML("beforeend", pastChanges(a.historico));
                if ($("#leadFind")) {
                    const term = (s) =>
                        normalizeText(s).replace(/[\s().,-]/g, "");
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
                                : /parente|familiar/.test(edge.vinculo)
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
                    ["Empresas e sócios", rows("business")],
                    ["Outros vínculos", rows("other")],
                ];
                const hasContacts = contacts.some((g) => g[1].length);
                const identity = (d.identidade || [])
                    .map((v) => simple(v.label, v.valor))
                    .concat(
                        Object.entries(n.meta || {})
                            .filter(
                                ([, v]) =>
                                    v != null &&
                                    v !== "" &&
                                    typeof v !== "object",
                            )
                            .map(([k, v]) => simple(src(k), v)),
                    );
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
                            ? "Cadastro empresarial"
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
                                `<small>${esc(edge.explicacao)}</small>${contactActions(["telefone", "email", "home"].includes(kind(n)) ? label(n) : "", edge.id, a.layout.marcas?.[edge.id])}`,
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
            if (req === requestId && $("#sheet"))
                $("#sheet").textContent = e.message;
        }
    }
    route();
})();
