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
    // Os desenhos de categoria já vêm no boot, antes da primeira gaveta. Se falhar, a tela pede de novo.
    const desenhos = document.getElementById("consultasAssets")?.dataset.ilustracoes;
    if (desenhos) window.carregarModuloEstudio(desenhos).catch(() => {});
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
        ? window.seloCota(source.cota, { curto: compact })
        : esc(source.preco_label || fallback);
    const icon = window.iconeEstudio;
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
    // A leitura guardada de uma fonte vira o selo único. Fora do ar não é resultado: fica cinza.
    function resultBadge(h) {
        const { estado, label } = h.indicador || {};
        const texto = label || h.resultado_rotulo || h.estado || "Histórico";
        if (estado === "nao_encontrado" || /^(nada consta|sem protestos|(consulta )?negativa)$/i.test(texto)) return seloResultado({ estado: "ok", texto: "Nada Consta" });
        if (/fora do ar|sem resposta|indispon|não respondeu|falh/i.test(texto)) return seloResultado({ estado: "nao", texto: "Sem Resposta" });
        if (/em andamento|aguardando|processando/i.test(texto)) return seloResultado({ estado: "vai", texto: "Consultando" });
        const tom = /^(encontrad[oa]|consultado)$/i.test(texto) ? "achou" : { regular: "ok", documento: "ok", irregular: "at", atencao: "at" }[estado] || "nao";
        return seloResultado({ estado: tom, texto: tituloEstudio(texto) });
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
        const description = "Mesmo dado em " + unique.length + " fontes, " + unique.map(src).join(", ");
        return `<span class="badge pfAgreement" data-tone="green" style="${badgeStyle("green")}" title="${esc(description)}" aria-label="${esc(description)}">${icon("check")}${unique.length} fontes</span>`;
    }
    const fieldKey = (value) => normalizeText(value).trim().replace(/\s+/g, " ");
    const identityValue = ({ label, valor }, tipo) =>
        /^(?:nome|nome completo|nome empresarial|nome fantasia|razao social|mae|pai|nome da mae|nome do pai|representante legal)$/.test(fieldKey(label))
            ? nomeEstudio(valor, /^(?:nome empresarial|nome fantasia|razao social)$/.test(fieldKey(label)) ? "PJ"
                : /^(?:mae|pai|nome da mae|nome do pai|representante legal)$/.test(fieldKey(label)) ? "PF" : tipo) : valor;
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
    function identityBadges(pj, status, obito) {
        const situacao = badge(tituloEstudio(status ? (pj ? "CNPJ " : "CPF ") + status : "Situação não consultada"),
            !status ? "gray" : /^(regular|ativa)$/i.test(status) ? "green" : "orange");
        return pj ? situacao
            : situacao + badge(tituloEstudio(obito || "Óbito não informado"), obito === "Óbito registrado" ? "orange" : "gray");
    }
    const fmt = (d) =>
        (d || "").length === 11
            ? d.replace(/(...)(...)(...)(..)/, "$1.$2.$3-$4")
            : (d || "").replace(/(..)(...)(...)(....)(..)/, "$1.$2.$3/$4-$5");
    const src = (v, publica = false) => {
        if (publica) return ({
            investigativa_cpf: "Contatos e Parentes", cadastro: "Receita Federal", cadastro_local: "Cadastro",
            participacao_societaria: "Participação Societária", confirmacao_veicular: "Confirmação Veicular",
            titular_telefone: "Titular do Telefone", titular_email: "Titular do E-mail", nome_compativel: "Nome Compatível",
            cadastro_quod: "Dados Cadastrais", cadastro_pf: "Receita Federal", manual: "Cadastro Manual",
        })[v] || (/^(Consulta [0-9]+|Busca direta|Quadro|Cadastro manual|Caderno)$/.test(v) ? tituloEstudio(v) : "Acervo");
        return ({
            cadastro_quod: "Quod",
            cadastro_pf: "Receita Federal",
            renda_presumida: "Renda Presumida",
            confirmacao_veicular: "Confirmação Veicular",
            titular_telefone: "Titular do Telefone",
            investigativa_cpf: "Fonte privada",
            cadastro: "Receita Federal",
        })[v] || String(v || "Acervo").replaceAll("_", " ");
    };
    let ticket = 0;
    const profileTrail = [];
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
    const toast = window.avisoEstudio;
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
    function api(path, data, method = data ? "POST" : "GET", signal) {
        // Leituras canceláveis não compartilham a promessa nem invalidam a ficha.
        if (signal) return send(path, data, method, signal);
        const read = method === "GET" || method === "POST" &&
            (/^\/(perfil|caso)\/\d+$/.test(path) || path === "/consultas/historico");
        if (!read) {
            return send(path, data, method).then((value) => {
                if (path !== "/sincronizar" || value.alterado) invalidate();
                return value;
            });
        }
        const key = method + " " + path + (data ? JSON.stringify(data) : "");
        // Toda abertura de quadro registra a leitura. A lista de casos
        // precisa refletir esse marcador e o fim de lotes na próxima visita.
        const reusable = /^\/(perfil|ficha)\/\d+$|^\/lista\?(?!modo=casos\b)/.test(path);
        if (reusable) {
            const cached = saved(key);
            if (cached) return Promise.resolve(structuredClone(cached));
        }
        const existing = pending.get(key);
        if (existing && existing.revision === revision) return existing.promise;
        const item = { revision, controller: method === "GET" ? new AbortController() : null };
        item.promise = send(path, data, method, item.controller?.signal)
            .then((value) => {
                if (item.revision === revision) {
                    // O perfil e o quadro podem registrar origens que mudam as listagens.
                    if (method === "POST" && path !== "/consultas/historico") {
                        const profile = path.match(/^\/perfil\/(\d+)$/);
                        for (const cached of recent.keys()) {
                            if (profile && cached === "GET /ficha/" + profile[1]) continue;
                            if (/^GET \/(lista\?|ficha\/)/.test(cached)) recent.delete(cached);
                        }
                    }
                    if (reusable) remember(key, structuredClone(value));
                }
                return value;
            })
            .finally(() => {
                if (pending.get(key) === item) pending.delete(key);
            });
        pending.set(key, item);
        return item.promise;
    }
    // A gaveta guarda leituras por pessoa e as descarta quando o acervo muda.
    api.revisao = () => revision;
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
            throw Object.assign(Error(
                Object.values(v.errors || {}).flat()[0] ||
                    (r.status === 409
                        ? "Registro alterado em outra janela. Reabra para editar."
                        : "Não foi possível abrir. Confira sua sessão e tente novamente."),
            ), { status: r.status });
        // A ficha e a gaveta podem abrir após uma consulta feita em outra tela.
        if (path === "/consultas" || path.startsWith("/consultas?") || path.startsWith("/catalogo/")) {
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
    // Novo Caso abre a gaveta única de Adicionar: o caso nasce com o nome da pessoa ou do alvo.
    function start(termo = "", goal = null, voltar, gaveta = window.EstudioGaveta) {
        if (gaveta.el.open && !voltar) gaveta.dispensar();
        // O botão diz "Abrir o Caso": abre o caso que acabou de nascer, já com os dados da resposta.
        window.EstudioAlvos?.abrir({ valor: termo, origem: "novo", gaveta, voltar, abrirCaso: data => showCase(data, goal) });
    }
    function abrirFicha(id, caso) {
        history.pushState({ caso: Number(caso) }, "", "#perfil/" + Number(id));
        route();
    }
    // A mesma pessoa pode aparecer em mais de um caso. Só o ID acompanha a navegação.
    document.addEventListener("click", e => {
        if (e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.altKey || e.shiftKey) return;
        const link = e.target.closest('a[href^="#perfil/"]');
        if (!link || link.target || link.hasAttribute("download")) return;
        const linha = link.closest("tr[data-caso], tr[data-previa]")?.dataset;
        const caso = link.dataset.caso || linha?.caso || linha?.previa || location.hash.match(/^#caso\/(\d+)/)?.[1];
        if (!caso) return;
        e.preventDefault();
        abrirFicha(link.hash.split("/")[1], caso);
    });
    const contextoPerfil = () => history.state?.caso ? { caso: history.state.caso } : {};
    function showCase(data, goal) {
        history.pushState(null, "", caseHash(data.id, goal));
        render(data);
    }
    // A tela montada sob a gaveta. O resultado de uma consulta (#consulta/...) abre por cima dela.
    let fundo = null;
    function route(event) {
        // Fechar ou voltar de um resultado não remonta a tela que ficou por baixo.
        if (event?.oldURL && new URL(event.oldURL).hash.startsWith("#consulta/") && (location.hash || "#inicio") === fundo) return;
        // Alternar o histórico não deve desmontar o pedido que está em edição.
        const catalog = $("#workspace");
        const tabs = ["#consultas", "#consultas/historico"];
        if (event?.oldURL && tabs.includes(new URL(event.oldURL).hash) && tabs.includes(location.hash)
            && catalog?.dataset.catalogoPronto) {
            catalog.shadowRoot.querySelector("dialog[open]")?.close();
            workspace.catalogHeader();
            catalog.dispatchEvent(new Event("estudio:historico"));
            $("#studioHeading .studioBack, #studioActions #history")?.focus({ preventScroll: true });
            return;
        }
        render().catch((e) => toast(e.message, { estado: "falhou" }));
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
        start, toast, icon, setHeader, invalidar: invalidate,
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
            toast("Não foi possível copiar", { estado: "falhou" });
        }
    }
    function contactText(value, address) {
        if (!address) return esc(value);
        const pieces = String(value || "").split(
            /\s+·\s+(?=[^·]+\/[a-z]{2}(?:\s|$))/i,
        );
        const format = (part) =>
            esc(part).replaceAll(" · ", ", ").replace(
                /\b\d{5}-?\d{3}\b/g,
                '<span class="cep">$&</span>',
            );
        return (
            format(pieces[0]) +
            (pieces.length > 1
                ? `<span class="cityLine">${format(pieces.slice(1).join(", "))}</span>`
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
        const tipo = identidadeEstudio.tipo(n.tipo_pessoa, n.documento);
        const semNome = !n.rotulo || FichaMascaras.normalizarDocumento(n.rotulo) === n.documento;
        return tipo && identidadeEstudio.letras(semNome ? "" : n.rotulo, tipo, classe);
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
            : ["pessoa", "empresa"].includes(kind(n)) ? nomeEstudio(n.rotulo, n.documento || n.tipo_pessoa || n.id) : n.rotulo;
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
        return `<div class="odAbas">${list.map(([key, title], i) => `<button type="button" class="odAba" data-mode="${key}" aria-pressed="${!i}">${title}</button>`).join("")}</div>`;
    }
    function setMode(button) {
        for (const b of button.parentElement.children)
            b.setAttribute("aria-pressed", String(b === button));
        return button.dataset.mode;
    }
    function abrirResultado(event, consultar, voltar) {
        const link = event.target.closest("a[href]");
        if (!link || !/^\/app\/consulta\/lote\/\d+\/?$/.test(link.pathname)) return;
        event.preventDefault();
        consultar({ voltar, resultado: link.href, fonte: link.dataset.fonte || link.dataset.source });
    }
    function catalogSheet(sheet, cat, query, f, links, goal, consultar, voltar) {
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
            <button id="refine" class="odBotao" aria-expanded="false" aria-controls="extra">${icon("filter")}Filtros</button></div>
            <div id="extra" hidden><select id="scope" aria-label="Esfera"><option value="">Todas as esferas</option>${options("esfera")}</select>
            <select id="state" aria-label="Presença na Ficha"><option value="">Todas as fontes</option><option value="new">Sem histórico</option><option value="board">No quadro</option></select></div>
            </div><div class="line resultCount"><span id="match" role="status"></span><button class="link" id="reset">Limpar Filtros</button></div><div id="list"></div>`;
        let mode = "all";
        const list = $("#list"),
            category = $("#category"),
            scope = $("#scope"),
            state = $("#state"),
            find = $("#find");
        // O Escape nativo de um campo de busca só limpa o texto.
        find.onkeydown = e => {
            if (e.key === "Escape" && !e.isComposing) {
                e.preventDefault();
                window.EstudioGaveta.fechar();
            }
        };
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
                    (!goal || goal.sources?.includes(c.chave) || goal.match.test(text)) &&
                    terms.every((t) => text.includes(t))
                );
            });
            const contagem = selected.filter(c => c.estado !== "restrita").length;
            $("#match").textContent = contagem + (contagem === 1 ? " fonte" : " fontes");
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
                        if (c.estado === "restrita" && mode !== "past") return `<div class="sourceRow odLinhaRestrita">
                            ${mark(c.marca)}<span class="grow sourceName">${esc(tituloEstudio(c.nome))}</span>${window.acessoRestrito(c)}</div>`;
                        const h = past.get(c.chave),
                            saved = favorites.has(c.chave);
                        const tag = network.has(c.chave)
                            ? badge("No quadro", "green")
                            : h
                              ? resultBadge(h)
                              : "";
                        return `<div class="sourceRow">
                <button type="button" class="sourceOpen" data-fonte="${esc(c.chave)}" aria-haspopup="dialog">
                ${mark(c.marca, /judic|process|justi/i.test(c.grupo) ? "processo" : "doc")}
                <span class="grow"><span class="sourceName" title="${esc(tituloEstudio(c.nome))}">${esc(tituloEstudio(c.nome))}</span><small>${esc(c.marca?.nome || tituloEstudio(c.grupo))}${mode === "past" && h?.consultado_em ? ", " + esc(h.consultado_em) : ""}</small>${mode !== "past" && c.preco_label ? `<small class="offerAmount">${offerAmount(c)}</small>` : ""}${tag}</span>${mode === "past" ? icon("arrow") : ""}</button>
                <button class="star" data-star="${esc(c.chave)}" aria-pressed="${saved}" aria-label="Favoritar ${esc(tituloEstudio(c.nome))}" title="${saved ? "Remover dos favoritos" : "Favoritar neste navegador"}">${icon("star")}</button></div>`;
                    })
                    .join("") ||
                `<div class="quiet">${icon(mode === "fav" ? "star" : "busca")}${mode === "fav" && !favorites.size ? "Use a estrela para guardar uma fonte neste navegador." : mode === "past" ? "Nenhuma fonte disponível com histórico para esta seleção. Veja os resultados em Fontes e Comprovantes." : "Nenhuma fonte encontrada. Tente outro filtro."}</div>`;
            sheet.scrollTop = 0;
        }
        list.onclick = (e) => {
            const source = e.target.closest(".sourceOpen");
            if (source) {
                const fonte = source.dataset.fonte;
                const resultado = mode === "past" ? past.get(fonte)?.detalhes_url : null;
                return consultar({ fonte, resultado, voltar });
            }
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
        consultarPessoa: workspace.consultarPessoa, abrirResultado, proximoPasso: workspace.proximoPasso,
        $, all, setHeader, api, toast, esc, escapeHtml, displayText, fmt, icon, start, src, normalizeText,
        kind, label, nodeDocument, nodeDocumentLine, nodeAvatar, nodeIcon, contactActions, copyContact, contactText, seenDate, catalogSheet,
        mark, dateKey, familyEdge, identityFields, identityValue, identityBadges, badge, resultBadge, entries, shortDate, shortSource,
    };
    let board, solta, profile, alertas;
    window.EstudioGaveta.el.addEventListener("estudio:resultado-fechado", ({ detail }) => {
        // Com o resultado no endereço (#consulta/...), a ficha é a tela que ficou por baixo.
        const tela = location.hash.startsWith("#consulta/") ? fundo : location.hash;
        if (tela !== "#perfil/" + detail.pessoaId) return;
        invalidate();
        profile?.refresh();
    });
    async function features(name, fichaSolta = false) {
        const [module] = await Promise.all([window.carregarModuloEstudio(assets[name]), stylesheet(assets[name + "Css"])]);
        if (name === "perfil")
            return profile ??= module.createProfile({ ...helpers, contextoPerfil, profileTrail, wide, fieldKey, sourceKeys, agreement, parentRoles, badgeStyle, offerAmount });
        const criar = () => module.createBoard({
            ...helpers, render, goalFor, heading, tabsFor, setMode,
            ofertasQuadro: workspace.ofertasQuadro, observarLotes: workspace.observarLotes, anotacaoDo: workspace.anotacaoDo,
        });
        // A ficha na gaveta tem o próprio estado. Abrir por cima de um quadro não troca o caso dele.
        return fichaSolta ? solta ??= criar() : board ??= criar();
    }
    document.addEventListener("estudio:ver-ficha", async ({ detail }) => {
        const { nome, origem } = detail;
        const espera = window.EstudioGaveta.esperar({ nome: "Ficha", titulo: nome, apoio: "Ficha", origem });
        try {
            const quadro = await features("quadro", true);
            if (window.EstudioGaveta.vigente(espera)) quadro.abrirFicha(detail);
        } catch (erro) {
            window.EstudioGaveta.falhar(espera, erro.message,
                () => document.dispatchEvent(new CustomEvent("estudio:ver-ficha", { detail })));
        }
    });
    // O resultado da consulta em página própria. As fontes abrem na gaveta, por cima dela.
    async function abrirResultadoEmPagina(el, id, pessoa, atual) {
        setHeader("Resultado", { back: { label: "Consultas", href: "#consultas" },
            actions: `<button type="button" class="odBotao studioOpcional" id="copiarResultado" aria-label="Copiar Link">${icon("link")}<span class="studioWide">Copiar Link</span></button>` });
        $("#copiarResultado").onclick = () => navigator.clipboard.writeText(location.origin + location.pathname + "#resultado/" + id)
            .then(() => toast("Link Copiado"), () => toast("Não foi possível copiar", { estado: "falhou" }));
        el.innerHTML = '<div class="rpPagina"></div>';
        const area = el.firstElementChild;
        try {
            await esqueletoEstudio.aguardar(area, workspace.paginaResultado(area, id, { pessoa, atual }), {
                nome: "Resultado", atual, desenhar: () => esqueletoEstudio.categorias("Resultado"),
                pronto(montar) {
                    if (montar) return montar();
                    // Em andamento, vale a tela de processamento de sempre, na gaveta.
                    history.replaceState(null, "", "#consulta/" + id);
                    fundo = null;
                    return render();
                },
            });
        } catch (e) {
            if (!atual() || e.name === "AbortError") return;
            area.innerHTML = vazioEstudio({ icone: "falha", titulo: "Não Foi Possível Carregar", frase: "Não foi possível abrir o resultado desta consulta.",
                botao: '<button type="button" class="odBotao principal" data-retry>Tentar de Novo</button>' });
            area.querySelector("[data-retry]").onclick = () => render();
        }
    }
    async function render(data) {
        if (window.EstudioGaveta.el.querySelector("#create")) window.EstudioGaveta.dispensar();
        let [name, id, objective] = (
            location.hash.slice(1) || "inicio"
        ).split("/");
        // O Resumo do Caso saiu. Link antigo abre o Quadro.
        if (name === "resumo") {
            name = "caso";
            history.replaceState(history.state, "", "#caso/" + Number(id));
            objective = undefined;
        }
        if (name === "alertas" && alertas) {
            fundo = location.hash;
            return alertas.sincronizar();
        }
        alertas?.sair();
        alertas = null;
        // O resultado mantém a tela de baixo. Na entrada direta, o Início fica por baixo.
        const consulta = name === "consulta" && { id: Number(id), fonte: /^[\w:]+$/.test(objective || "") ? objective : undefined };
        if (consulta && fundo) return workspace.verConsulta(consulta.id, consulta.fonte, { fundo });
        if (consulta) [name, id, objective] = ["inicio"];
        fundo = consulta ? "#inicio" : location.hash || "#inicio";
        $("#content").onscroll = null;
        const turn = ++ticket;
        if (
            name !== "perfil" ||
            ![profileTrail.at(-1)?.from, profileTrail.at(-1)?.to].includes(
                location.hash,
            )
        )
            profileTrail.length = 0;
        const section = ["perfil", "imovel", "nome"].includes(name) ? "pessoas" : name === "caso" ? "casos" : ["resultado", "matricula"].includes(name) ? "consultas" : name;
        all("#routes a").forEach((a) => {
            const selected = a.hash === "#" + section;
            a.classList.toggle("selected", selected);
            if (selected) a.setAttribute("aria-current", "page");
            else a.removeAttribute("aria-current");
        });
        const el = $("#content");
        const legacy = ["perfil", "caso"].includes(name) && /^\d+$/.test(id);
        document.body.classList.toggle("acervo", !legacy && !["alertas", "conta", "resultado", "matricula", "imovel", "nome"].includes(name));
        railOpen(false);
        const saving = board?.leave();
        workspace.leave();
        workspace.sairDaPagina();
        el.innerHTML = legacy ? '<div class="es-abertura"><div></div></div>' : "";
        clearReads();
        profile?.leave();
        if (saving) await saving;
        if (turn !== ticket) return;
        if (window.EstudioGaveta.el.querySelector(".contaForm, .suportePainel")) window.EstudioGaveta.dispensar();
        if (name !== "conta" || id !== "suporte") window.origemSuporte = location.pathname + "#" + name;
        if (name === "alertas") {
            alertas = window.estudioAlertas(el, { esc: escapeHtml, setHeader });
            return alertas.sincronizar();
        }
        if (name === "conta") {
            setHeader(id === "saldo" ? "Saldo" : id === "suporte" ? "Suporte" : "Perfil", { back: { label: "Minha Conta", href: "#conta" } });
            return window.estudioConta(el, escapeHtml, () => turn === ticket, id, objective);
        }
        if (name === "resultado") return abrirResultadoEmPagina(el, Number(id), objective, () => turn === ticket);
        // Ficha só com o nome: a mesma aparência da ficha, com a Identidade por completar.
        if (name === "nome") {
            setHeader("Ficha", { back: { label: "Pessoas", href: "#pessoas" } });
            el.innerHTML = "<div></div>";
            el.scrollTop = 0;
            await Promise.all([features("perfil"), window.EstudioAlvos || new Promise(pronto => window.addEventListener("DOMContentLoaded", pronto, { once: true }))]);
            if (turn === ticket) window.EstudioAlvos.paginaFichaNome(el.firstElementChild, Number(id), () => turn === ticket);
            return;
        }
        if (["matricula", "imovel"].includes(name)) {
            el.innerHTML = "<div></div>";
            el.scrollTop = 0;
            return imovelEstudio.abrir(el.firstElementChild, name, Number(id), {
                atual: () => turn === ticket, api, setHeader, consultar: workspace.consultarPessoa,
                recarregar: () => render(), toast, start,
            });
        }
        if (!legacy) {
            const montada = workspace.show(name);
            if (consulta) workspace.verConsulta(consulta.id, consulta.fonte, { fundo });
            return montada;
        }
        try {
            const atual = () => turn === ticket;
            const abertura = el.firstElementChild;
            const area = abertura.firstElementChild;
            if (name === "perfil") {
                setHeader("Ficha", { back: { label: "Pessoas", href: "#pessoas" } });
                // Uma prévia do quadro ainda não tem o estado completo da ficha.
                const contexto = contextoPerfil();
                if (!saved("POST /perfil/" + id + JSON.stringify(contexto))) recent.delete("GET /ficha/" + id);
                const casosConhecidos = saved("GET /ficha/" + id)?.casos;
                const modulo = features("perfil").then(view => {
                    if (atual()) {
                        el.scrollTop = 0;
                        view.opening(area, casosConhecidos);
                    }
                    return view;
                });
                // O nome e o documento não dependem da rede de vínculos.
                const basic = Promise.all([modulo, api("/ficha/" + id)]).then(([view, f]) => {
                    if (atual()) view.identify(area, f);
                    return { view, f };
                });
                const details = api("/perfil/" + id, contexto).then(info => ({ info }), error => ({ error }));
                await esqueletoEstudio.aguardar(abertura, Promise.all([basic, details]), {
                    nome: "Ficha", atual,
                    pronto([{ view, f }, { info, error }]) {
                        if (error) throw error;
                        view.show(el, f, info);
                        if (objective === "bens") el.querySelector('.pfMenu [data-pf-ir="bens"]')?.click();
                    },
                });
                return;
            }
            setHeader("Quadro", { back: { label: "Casos", href: "#casos" } });
            const modulo = features("quadro").then(view => {
                if (atual()) view.opening(area, id);
                return view;
            });
            await esqueletoEstudio.aguardar(abertura, Promise.all([modulo, data || api("/caso/" + id, {})]), {
                nome: "Quadro", atual,
                pronto: ([view, payload]) => view.show(payload, goalFor(objective)),
            });
        } catch (e) {
            if (turn !== ticket || e.name === "AbortError") return;
            // Em caso de erro de vínculos só permanece a identificação já recebida.
            const identidade = el.querySelector(".es-identidade[data-pronta]");
            if (identidade) {
                const hero = identidade.closest(".vHero");
                hero.replaceChildren(identidade, $("#profileWait"));
                identidade.querySelector(".es-caixa")?.remove();
            }
            const box = identidade ? $("#profileWait") : el;
            // O 404 não é sessão nem rede: a ficha ou o caso é de outra conta, ou foi apagado. Tentar de novo não resolve.
            const sumiu = e.status === 404 && { perfil: ["Ficha Não Encontrada", "Ver Pessoas", "#pessoas", "Ela pode ser de outra conta ou ter sido apagada."],
                caso: ["Caso Não Encontrado", "Ver Casos", "#casos", "Ele pode ser de outra conta ou ter sido apagado."] }[name];
            box.innerHTML = vazioEstudio({ icone: "falha", titulo: sumiu ? sumiu[0] : "Não Foi Possível Carregar", frase: sumiu ? sumiu[3] : e.message,
                botao: sumiu ? `<a class="odBotao principal" href="${sumiu[2]}">${sumiu[1]}</a>`
                    : '<button type="button" class="odBotao principal" data-retry>Tentar de Novo</button>' });
            box.querySelector("[data-retry]")?.addEventListener("click", () => render());
        }
    }
    route();
})();
