(() => {
    "use strict";
    // Uma importação que falhou fica associada à URL até o fim da página.
    // Só uma nova tentativa após erro recebe outra URL. O download em curso é compartilhado.
    const modules = new Map();
    window.carregarModuloEstudio = (src) => {
        const previous = modules.get(src);
        if (previous?.promise) return previous.promise;
        const url = new URL(src, document.baseURI);
        const attempt = (previous?.attempt ?? 0) + 1;
        if (attempt > 1) url.searchParams.set("tentativa", attempt);
        const entry = { attempt };
        entry.promise = import(url.href).catch(() => {
            entry.promise = null;
            throw Error("Não foi possível carregar esta tela. Tente novamente.");
        });
        modules.set(src, entry);
        return entry.promise;
    };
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
    const displayText = (v) => String(v ?? "").replace(/skynet/gi, "Fonte privada");
    const esc = (v) => escapeHtml(displayText(v));
    const offerAmount = (source, fallback = "", compact = false) => source.cota
        ? window.seloCotaHtml(source.cota, { rotulo: source.preco_label, compacto: compact })
        : esc(source.preco_label || fallback);
    const paths = {
        pause: "M8 5h2v14H8zM14 5h2v14h-2z",
        play: "M7 4v16l13-8Z",
        upload: "M12 16V3m-5 5 5-5 5 5M4 16v4h16v-4",
        folder:'M2 6q0-2 2-2h6l2 3h8q2 0 2 2v9q0 2-2 2H4q-2 0-2-2ZM2 10h20',
        users:'M15 21v-2a6 5 0 0 0-12 0v2M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0M17 4q6 3 0 7m1 4q4 1 4 6',
        moon:'M21 13A9 9 0 0 1 11 3a9.1 9.1 0 1 0 10 10Z',
        flag:'M5 22V4q4-2 8 0t7 0v10q-3 2-7 0t-8 0',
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
        identidade: "M3 4h18v16H3zM13 9h5m-5 5h5M10 10a2 2 0 1 1-4 0 2 2 0 1 1 4 0M5 16a3 3 0 0 1 6 0",
        registro: "M5 3h14v18H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2M7 3v18M10 8h6m-6 4h5",
        renovar: "M3 12a9 9 0 1 0 2.6-6.4L3 8m0-5v5h5",
        indisponivel: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M5.64 5.64l12.72 12.72",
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
        processo:
            "M12 3v17m-6 0h12M3 6h18M6 6l-4 8q4 4 8 0L6 6m12 0-4 8q4 4 8 0Z",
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
    // Pares do tema autenticado (resources/css/dark-theme.css) no Estúdio independente.
    const badgeColors = {
        blue: ["#eff6ff", "#1d4ed8", "#14243b", "#93c5fd"],
        green: ["#f0fdf4", "#15803d", "#142a23", "#6ee7b7"],
        red: ["#fef2f2", "#b91c1c", "#30191f", "#fca5a5"],
        orange: ["#fffbeb", "#92400e", "#2d2414", "#f6c768"],
        gray: ["#f9fafb", "#6b7280", "#1e282f", "#a3b4bf"],
    };
    const badgeStyle = (tone) => {
        const colors = badgeColors[tone], i = document.body.classList.contains("dark") ? 2 : 0;
        return `background-color:${colors[i]};color:${colors[i + 1]}`;
    };
    const badge = (v, t = "blue") =>
        `<span class="badge" data-tone="${t}" style="${badgeStyle(t)}">${esc(v)}</span>`;
    function resultBadge(h, prefix = "") {
        const { estado, label, hex } = h.indicador || {};
        if (!label || !/^#[a-f0-9]{6}$/i.test(hex))
            return badge(h.resultado_rotulo || h.estado || "Histórico", "gray");
        return `<span class="sourceStatus" data-estado-visual="${esc(estado)}"><i aria-hidden="true" style="background-color:${hex}"></i>${esc(prefix + label)}</span>`;
    }
    const parentRoles = { mae_informada: "Mãe", pai_informado: "Pai" };
    const familyEdge = (edge) =>
        !!parentRoles[edge.vinculo] || /parente|familiar/.test(edge.vinculo);

    // Uma evidência por fonte, mesmo que apareça em vários lotes ou vínculos.
    function sourceKeys(edge) {
        if (edge.manual) return [];
        return [...new Set([edge.fonte, ...(edge.fontes || [])]
            .filter((key) => typeof key === "string" && key && key !== "manual")
            .map((key) => key === "cadastro_local" ? "cadastro" : key))];
    }
    function agreement(keys) {
        const unique = [...new Set(keys.filter(Boolean))];
        if (unique.length < 2) return "";
        const description = "Mesmo dado em " + unique.length + " fontes · " + unique.map(src).join(", ");
        return `<span class="badge pfAgreement" data-tone="green" style="${badgeStyle("green")}" title="${esc(description)}" aria-label="${esc(description)}">${icon("check")}${unique.length} fontes</span>`;
    }
    const fieldKey = (value) => normalizeText(value).trim().replace(/\s+/g, " ");
    const identityValue = ({ label, valor }) =>
        /^(?:nome|nome completo|nome empresarial|nome fantasia|razao social|mae|pai|nome da mae|nome do pai|representante legal)$/.test(fieldKey(label))
            ? tituloEstudio(valor) : valor;
    function identityFields(data, node, family, neighbor) {
        const seen = new Set();
        const fields = [];
        function add(label, valor, fontes = []) {
            if (valor == null || typeof valor === "object") return;
            const value = fieldKey(valor);
            if (!value || /^(sem descricao|nao informad[oa]|sem informacao|-)\.?$/.test(value)) return;
            const key = fieldKey(label) + "|" + value;
            if (seen.has(key)) return;
            seen.add(key);
            fields.push({ label, valor, fontes });
        }
        // A filiação continua acessível pelo vínculo direto, inclusive sem CPF.
        for (const edge of family) {
            const role = parentRoles[edge.vinculo];
            if (role && edge.de === node.id)
                seen.add(fieldKey(role) + "|" + fieldKey(neighbor(edge, node.id)?.rotulo));
        }
        for (const field of data.identidade || []) add(field.label, field.valor, field.fontes);
        const labels = {
            nome: "Nome", nascimento: "Nascimento", idade: "Idade", sexo: "Sexo",
            estado_civil: "Estado civil", profissao: "Profissão",
            fonte_renda: "Fonte de renda", data_nascimento: "Nascimento",
            mae: "Mãe", nome_mae: "Mãe", pai: "Pai", nome_pai: "Pai",
        };
        for (const [key, value] of Object.entries(node.meta || {})) {
            if (node.tipo_pessoa !== "PJ") {
                if (["situacao_cpf", "situacao_cadastral"].includes(key)) continue;
                if (key === "idade" && data.resumo?.idade) continue;
            }
            add(labels[key] || src(key), value);
        }
        return fields;
    }
    function identityBadges(pj, status, obito, interactive = false) {
        const tag = (key, glyph, label, tone) => interactive
            ? `<button class="badge pfCheck" type="button" data-check="${key}" aria-haspopup="dialog" data-tone="${tone}" style="${badgeStyle(tone)}">${icon(glyph)}${esc(label)}${icon("arrow")}</button>`
            : badge(label, tone);
        return (
            tag("cadastro", pj ? "empresa" : "identidade",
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
                : tag("obito", "registro",
                      obito || "Óbito não informado",
                      obito === "Óbito registrado" ? "orange" : "gray",
                  ))
        );
    }
    const fmt = (d) =>
        (d || "").length === 11
            ? d.replace(/(...)(...)(...)(..)/, "$1.$2.$3-$4")
            : (d || "").replace(/(..)(...)(...)(....)(..)/, "$1.$2.$3/$4-$5");
    const src = (v) =>
        ({
            cadastro_quod: "Quod",
            cadastro_pf: "Receita Federal",
            renda_presumida: "Sollos",
            confirmacao_veicular: "Confirmação Veicular",
            titular_telefone: "Titular do Telefone",
            investigativa_cpf: "Fonte privada",
            cadastro: "Receita Federal",
        })[v] || String(v || "Acervo").replaceAll("_", " ");
    let ticket = 0, timer;
    const profileTrail = [];
    const tabs = ["Ficha", "Consultas", "Análise", "Origens", "Notas"];
    // O navegador direciona o clique no fundo ao próprio dialog, inclusive nos painéis.
    function outsideDialog(e) {
        if (!(e.target instanceof HTMLDialogElement)) return null;
        const rect = e.target.getBoundingClientRect();
        return e.clientX < rect.left || e.clientX >= rect.right ||
            e.clientY < rect.top || e.clientY >= rect.bottom ? e.target : null;
    }
    let backdrop, boardClick;
    document.addEventListener("pointerdown", (e) => {
        backdrop = outsideDialog(e);
        boardClick = $(".board > #drawer:not([hidden])") &&
            !e.target.closest("#drawer, dialog, [data-id]") ? e : null;
    }, true);
    document.addEventListener("click", (e) => {
        if (backdrop && backdrop === outsideDialog(e)) backdrop.close();
        if (boardClick && !e.target.closest("#drawer, dialog") &&
            Math.hypot(e.clientX - boardClick.clientX, e.clientY - boardClick.clientY) < 6)
            $(".board > #drawer #close")?.click();
        backdrop = boardClick = null;
    }, true);
    const { railOpen, wide, setHeader } = window.navegacaoEstudio((dark) => {
        for (const tag of all(".badge[data-tone]"))
            tag.style.cssText = badgeStyle(tag.dataset.tone);
        $("#workspace")?.shadowRoot?.querySelector(".surface")?.classList.toggle("dark", dark);
    });
    $("#routes").addEventListener("click", (e) => {
        const link = e.target.closest('a[href^="#"]');
        if (!link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        const destination = link.hash;
        railOpen(false);
        if (location.hash !== destination) location.hash = destination;
        else window.scrollTo(0, 0);
    });
    if (document.body.dataset.painel) {
        for (const link of all("#rail nav a")) {
            if (link.title === document.body.dataset.painel) {
                link.classList.add("selected");
                link.setAttribute("aria-current", "page");
            }
        }
        window.iniciarPainelEstudio(icon);
        return;
    }
    function toast(msg) {
        clearTimeout(timer);
        $("#toast").textContent = msg;
        $("#toast").hidden = false;
        timer = setTimeout(() => ($("#toast").hidden = true), 4800);
    }
    // Acervo privado desta página. Nunca salvar fichas, preços ou resultados no navegador.
    const pending = new Map(), recent = new Map();
    let revision = 0;
    function invalidate() {
        revision++;
        recent.clear();
    }
    function clearReads() {
        for (const [key, item] of pending) {
            if (item.controller) {
                item.controller.abort();
                pending.delete(key);
            }
        }
    }
    document.addEventListener("visibilitychange", () => {
        if (document.hidden) invalidate();
    });
    window.addEventListener("pagehide", () => {
        invalidate();
        clearReads();
    });
    function remember(key, value) {
        if (recent.size >= 16) recent.delete(recent.keys().next().value);
        recent.set(key, { value, until: Date.now() + 20000 });
    }
    function saved(key) {
        const row = recent.get(key);
        if (row && row.until > Date.now()) return row.value;
        recent.delete(key);
    }
    function api(path, data, method = data ? "POST" : "GET") {
        const read = method === "GET" || method === "POST" &&
            (/^\/(perfil|caso)\/\d+$/.test(path) || /^\/resumo\/\d+\/ligacoes$/.test(path) || path === "/consultas/historico");
        if (!read) {
            return send(path, data, method).then((value) => {
                if (path !== "/sincronizar" || value.alterado) invalidate();
                return value;
            });
        }
        const key = method + " " + path + (data ? JSON.stringify(data) : "");
        const reusable = /^\/(caso|perfil|ficha|resumo)\/\d+($|\/ligacoes$)|^\/lista\?/.test(path);
        if (reusable) {
            const summary = path.match(/^\/resumo\/(\d+)(?:\/ligacoes)?$/);
            if (summary) {
                const board = saved("POST /caso/" + summary[1] + "{}");
                if (board?.fichas) return Promise.resolve(structuredClone(board));
            }
            const cached = saved(key);
            if (cached) return Promise.resolve(structuredClone(cached));
        }
        const existing = pending.get(key);
        if (existing && existing.revision === revision) return existing.promise;
        const item = { revision, controller: method === "GET" ? new AbortController() : null };
        item.promise = send(path, data, method, item.controller?.signal)
            .then((value) => {
                if (item.revision === revision && reusable) {
                    // O perfil e o quadro podem registrar origens que mudam as listagens.
                    if (method === "POST") {
                        const profile = path.match(/^\/perfil\/(\d+)$/);
                        for (const cached of recent.keys()) {
                            if (profile && cached === "GET /ficha/" + profile[1]) continue;
                            if (/^GET \/(lista\?|ficha\/)/.test(cached)) recent.delete(cached);
                        }
                        const summary = path.match(/^\/resumo\/(\d+)\/ligacoes$/);
                        if (summary) {
                            const previous = saved("GET /resumo/" + summary[1]);
                            if (previous) previous.fichas = value.fichas;
                        }
                    }
                    remember(key, structuredClone(value));
                }
                return value;
            })
            .finally(() => {
                if (pending.get(key) === item) pending.delete(key);
            });
        pending.set(key, item);
        return item.promise;
    }
    async function send(path, data, method, signal) {
        const r = await fetch(base + path, {
            signal,
            method,
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": $("meta[name=csrf-token]").content,
            },
            body: data ? JSON.stringify(data) : undefined,
            cache: "no-store",
        });
        signal?.throwIfAborted();
        const v = await r.json().catch(() => null);
        signal?.throwIfAborted();
        if (v === null) throw Error("Não foi possível abrir. Confira sua sessão e tente novamente.");
        if (!r.ok || r.redirected)
            throw Error(
                Object.values(v.errors || {}).flat()[0] ||
                    (r.status === 409
                        ? "Registro alterado em outra janela. Reabra para editar."
                        : "Não foi possível abrir. Confira sua sessão e tente novamente."),
            );
        // A ficha e a gaveta podem abrir após uma consulta feita em outra tela.
        if (path === "/consultas" || path.startsWith("/catalogo/")) {
            const vistos = new Set();
            for (const item of (Array.isArray(v) ? v : v.itens || [])) {
                if (!item.cota?.eixo || vistos.has(item.cota.eixo)) continue;
                vistos.add(item.cota.eixo);
                window.atualizarSaldoCota?.(item.cota);
            }
        }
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
        document.body.classList.toggle("creating", !$("#odstudio").hidden);
        form.dataset.goal = goal?.key || "";
        form.querySelector("h2").textContent =
            goal?.title || "Nova investigação";
        form.elements.documento.value = doc;
        FichaMascaras.aplicar(form.elements.documento);
        $("#invalid").textContent = "";
        $("#newCase").showModal();
        (doc && compactDocument(doc).length === 11
            ? form.elements.finalidade
            : form.elements.documento
        ).focus();
    }
    $(".close").onclick = () => $("#newCase").close();
    $("#create").onsubmit = async (e) => {
        if (e.defaultPrevented) return;
        e.preventDefault();
        const b = e.submitter || e.target.querySelector("button.primary");
        if (b.disabled) return;
        b.disabled = true;
        try {
            let data = await api(
                "/novo",
                Object.fromEntries(new FormData(e.target)),
            );
            $("#newCase").close();
            const goal = goalFor(e.target.dataset.goal);
            if (!$("#odstudio").hidden && !goal) location.hash = "#resumo/" + data.id;
            else showCase(data, goal);
        } catch (e) {
            $("#invalid").textContent = e.message;
        } finally {
            b.disabled = false;
        }
    };
    function showCase(data, goal) {
        history.pushState(null, "", caseHash(data.id, goal));
        render(data);
    }
    function route(event) {
        // Alternar o histórico não deve desmontar o pedido que está em edição.
        const catalog = $("#workspace");
        const tabs = ["#consultas", "#consultas/historico"];
        if (event?.oldURL && tabs.includes(new URL(event.oldURL).hash) && tabs.includes(location.hash)
            && catalog?.shadowRoot?.querySelector("#archive")) {
            catalog.shadowRoot.querySelector("dialog[open]")?.close();
            workspace.catalogHeader();
            catalog.dispatchEvent(new Event("estudio:historico"));
            $("#studioHeading .studioBack, #studioActions #history")?.focus({ preventScroll: true });
            return;
        }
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
                  razao_social: "Razão Social",
                  cpf_mascarado: "CPF Parcial",
                  telefone: "Telefone",
                  email: "E-mail",
                  placa: "Placa",
              }[item.alvo_tipo] || "Outro";
    const workspace = window.estudioAcervo({
        api, esc, fmt, src, goals, category, compactDocument, normalizeText,
        start, toast, icon, paths, setHeader,
    });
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
            const feedback = b.querySelector("i") || b;
            const original = feedback.innerHTML;
            feedback.innerHTML =
                icon("check") +
                (b.querySelector("span") ? "<span>Copiado</span>" : "");
            setTimeout(() => {
                b.classList.remove("copied");
                feedback.innerHTML = original;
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
    function nodeAvatar(n, classe = "nodeAvatar") {
        // O grafo também atribui PF a sementes como placas sem titular conhecido.
        if (n.raiz_provisoria || n.tipo_informacao || n.estado === "bem" || n.estado === "processo") return "";
        return identidadeEstudio.avatar(identidadeEstudio.tipo(n.tipo_pessoa, n.documento), classe);
    }
    const nodeIcon = (n) => nodeAvatar(n) || `<span class="ico">${icon(kind(n))}</span>`;
    function nodeDocument(n) {
        if (!n || n.tipo_informacao || n.estado === "bem" || n.estado === "processo") return "";
        const doc = compactDocument(String(n.documento || ""));
        if (/^(?:\d{11}|[A-Z0-9]{12}\d{2})$/.test(doc)) return fmt(doc);
        return n.mascara ? "CPF Parcial " + n.mascara : "";
    }
    const nodeDocumentLine = (n) => {
        const doc = nodeDocument(n);
        return doc && doc !== n.rotulo ? `<small class="nodeDoc">${esc(doc)}</small>` : "";
    };
    const label = (n) =>
        n.tipo_informacao &&
        ["telefone", "email", "localizacao"].includes(n.tipo_informacao)
            ? n.sub || n.rotulo
            : ["pessoa", "empresa"].includes(kind(n)) ? tituloEstudio(n.rotulo) : n.rotulo;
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
        if (edge.fontes?.length > 1) return edge.fonte_rotulo || sourceKeys(edge).map(src).join(" + ");
        if (key === "cadastro_local") return "Receita Federal";
        if (["investigativa_cpf", "cadastro", "cadastro_quod"].includes(key))
            return src(key);
        return edge.fonte_rotulo || src(key);
    }
    function dateKey(edge) {
        const date = edge.visto_em?.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        return date ? Number(date[3] + date[2] + date[1]) : 0;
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
            <div class="lookup">${icon("busca")}<input type="search" id="find" placeholder="Nome, Assunto ou Órgão" aria-label="Pesquisar fontes" value="${esc(query)}"></div>
            ${tabsFor([
                ["all", "Todas"],
                ["fav", "Favoritas"],
                ["past", "Histórico"],
            ])}
            <div class="pickers"><select id="category" aria-label="Categoria"><option value="">Todas as categorias</option>${options("grupo")}</select>
            <button id="refine" class="secondary" aria-expanded="false" aria-controls="extra">${icon("filter")}Filtros</button></div>
            <div id="extra" hidden><select id="scope" aria-label="Esfera"><option value="">Todas as esferas</option>${options("esfera")}</select>
            <select id="state" aria-label="Presença na Ficha"><option value="">Todas as fontes</option><option value="new">Sem histórico</option><option value="board">No quadro</option></select></div>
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
                    (!goal || (goal.accepts ? goal.accepts(c)
                        : goal.sources?.includes(c.chave) || goal.match.test(text))) &&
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
                              ? resultBadge(h)
                              : "";
                        return `<div class="sourceRow">
                <a class="sourceOpen" href="${escapeHtml(mode === "past" && h?.detalhes_url ? h.detalhes_url : c.url)}">
                ${mark(c.marca, /judic|process|justi/i.test(c.grupo) ? "processo" : "doc")}
                <span class="grow"><span class="sourceName" title="${esc(tituloEstudio(c.nome))}">${esc(tituloEstudio(c.nome))}</span><small>${esc(c.marca?.nome || tituloEstudio(c.grupo))}${mode === "past" && h?.consultado_em ? " · " + esc(h.consultado_em) : ""}</small>${mode !== "past" && c.preco_label ? `<small class="offerAmount">${offerAmount(c)}</small>` : ""}${tag}</span>${mode === "past" ? icon("arrow") : ""}</a>
                <button class="star" data-star="${esc(c.chave)}" aria-pressed="${saved}" aria-label="Favoritar ${esc(tituloEstudio(c.nome))}" title="${saved ? "Remover dos favoritos" : "Favoritar neste navegador"}">${icon("star")}</button></div>`;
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

    const assets = document.getElementById("investigacaoAssets").dataset;
    const styles = new Map();
    function stylesheet(href) {
        if (!styles.has(href)) {
            const link = document.createElement("link");
            link.rel = "stylesheet";
            link.href = href;
            styles.set(href, new Promise((resolve, reject) => {
                link.onload = resolve;
                link.onerror = () => {
                    styles.delete(href);
                    link.remove();
                    reject(Error("Não foi possível carregar os estilos."));
                };
            }));
            document.querySelector('link[href*="/estudio-acervo.css"]').before(link);
        }
        return styles.get(href);
    }
    const helpers = {
        $, all, setHeader, api, toast, esc, escapeHtml, displayText, fmt, icon, start, src, normalizeText,
        kind, label, nodeDocument, nodeDocumentLine, nodeAvatar, nodeIcon, contactActions, copyContact, contactText, seenDate, catalogSheet,
        mark, dateKey, familyEdge, identityFields, identityValue, identityBadges, badge, resultBadge, entries, shortDate, shortSource,
    };
    let board, profile;
    async function features(name) {
        const [module] = await Promise.all([window.carregarModuloEstudio(assets[name]), stylesheet(assets[name + "Css"])]);
        if (name === "perfil")
            return profile ??= module.createProfile({ ...helpers, profileTrail, wide, fieldKey, sourceKeys, agreement, parentRoles, badgeStyle, offerAmount });
        return board ??= module.createBoard({ ...helpers, render, goalFor, simple, heading, tabsFor, setMode, tabs });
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
        const section = name === "perfil" ? "pessoas" : ["caso", "resumo"].includes(name) ? "casos" : name;
        all("#routes a").forEach((a) => {
            const selected = a.hash === "#" + section;
            a.classList.toggle("selected", selected);
            if (selected) a.setAttribute("aria-current", "page");
            else a.removeAttribute("aria-current");
        });
        const el = $("#content");
        const legacy = ["perfil", "caso"].includes(name) && /^\d+$/.test(id);
        document.body.classList.toggle("acervo", !legacy);
        railOpen(false);
        workspace.leave();
        el.innerHTML = '<div class="empty">Abrindo acervo…</div>';
        clearReads();
        profile?.leave();
        const saving = board?.leave();
        if (saving) await saving;
        if (turn !== ticket) return;
        if (!legacy) return workspace.show(name, id);
        try {
            if (name === "perfil") {
                setHeader("Ficha", { back: { label: "Pessoas", href: "#pessoas" } });
                // Uma prévia do quadro ainda não tem o estado completo da ficha.
                if (!saved("POST /perfil/" + id + "{}")) recent.delete("GET /ficha/" + id);
                const basic = Promise.all([features("perfil"), api("/ficha/" + id)]);
                // As duas leituras são independentes. A ficha básica continua visível se a rede falhar.
                const details = api("/perfil/" + id, {}).then((info) => ({ info }), (error) => ({ error }));
                const [view, f] = await basic;
                if (turn !== ticket) return;
                el.scrollTop = 0;
                view.opening(el, f);
                const { info, error } = await details;
                if (turn !== ticket) return;
                if (error) throw error;
                view.show(el, f, info);
                return;
            }
            setHeader("Quadro", { back: { label: "Casos", href: "#casos" } });
            const [view, payload] = await Promise.all([features("quadro"), data || api("/caso/" + id, {})]);
            if (turn === ticket) view.show(payload, goalFor(objective));
        } catch (e) {
            if (turn !== ticket || e.name === "AbortError") return;
            const box = $("#profileWait") || el;
            box.innerHTML = '<div class="empty">' + esc(e.message) +
                ' <button class="link" type="button" data-retry>Tentar novamente</button></div>';
            box.querySelector("[data-retry]").onclick = () => render();
        }
    }
    route();
})();
