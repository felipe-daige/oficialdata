window.navegacaoEstudio = (onThemeChange) => {
    const icons = {
        home: "M3 11l9-8 9 8v10h-7v-7h-4v7H3Z",
        folder: "M2 6q0-2 2-2h6l2 3h8q2 0 2 2v9q0 2-2 2H4q-2 0-2-2ZM2 10h20",
        users: "M15 21v-2a6 5 0 0 0-12 0v2M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0M17 4q6 3 0 7m1 4q4 1 4 6",
        list: "M8 6h13M8 12h13M8 18h13M3 6h1m-1 6h1m-1 6h1",
        processo: "M12 3v17m-6 0h12M3 6h18M6 6l-4 8q4 4 8 0L6 6m12 0-4 8q4 4 8 0Z",
        report: "M9 17v-2m3 2v-4m3 4v-6M7 3h7l5 5v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM14 3v5h5",
        doc: "M5 3h10l4 4v14H5zM9 11h6M9 15h5",
        link: "M9 14l6-6M9 8l3-3a5 5 0 0 1 7 7l-3 3m-1 1-3 3a5 5 0 0 1-7-7l3-3",
        back: "M20 12H4m7-7-7 7 7 7",
        menu: "M3 6h18M3 12h18M3 18h18",
        sun: "M17 12a5 5 0 1 1-10 0 5 5 0 1 1 10 0M12 2v2M12 20v2M2 12h2m16 0h2M5 5l1 1m12 12 1 1M5 19l1-1M18 6l1-1",
        moon: "M21 13A9 9 0 0 1 11 3a9.1 9.1 0 1 0 10 10Z",
    };
    const icon = (key) => `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${icons[key]}"/></svg>`;
    const $ = (selector) => document.querySelector(selector);
    const all = (selector) => document.querySelectorAll(selector);
    const base = location.pathname === "/app/investigacao/estudio" ? "" : "/app/investigacao/estudio";
    const heading = $("#studioHeading");
    const home = heading.querySelector(".studioHome");
    home.href = base + "#inicio";
    heading.querySelector("h1")?.setAttribute("aria-current", "page");
    // A largura livre depende do menu, da ação da tela e do texto de cada nível.
    function fitPath() {
        const current = heading.querySelector('[aria-current="page"]');
        if (!current || current === heading.firstElementChild) return;
        const back = heading.querySelector(".studioBack");
        home.hidden = false;
        back?.classList.remove("compact");
        if (current.scrollWidth > current.clientWidth) home.hidden = true;
        if (back && current.scrollWidth > current.clientWidth) back.classList.add("compact");
    }
    new ResizeObserver(fitPath).observe(heading);
    document.fonts.ready.then(fitPath);

    // O caminho permanece fora do conteúdo substituído ao trocar de rota, inclusive no catálogo.
    function setHeader(title, { back, actions = "", pageTitle = true, isHome = false } = {}) {
        heading.replaceChildren();
        if (!isHome) heading.append(home);
        if (back) {
            const link = document.createElement(back.href ? "a" : "button");
            link.className = "studioBack";
            if (back.href) link.href = back.href;
            else {
                link.type = "button";
                link.onclick = back.run;
            }
            if (back.id) link.id = back.id;
            link.title = back.label;
            link.setAttribute("aria-label", "Voltar para " + back.label);
            const label = document.createElement("span");
            label.textContent = back.label;
            link.innerHTML = icon("back");
            link.append(label);
            heading.append(link);
        }
        const current = document.createElement(pageTitle ? "h1" : "span");
        current.className = "studioTitle";
        current.setAttribute("aria-current", "page");
        current.textContent = title;
        current.title = title;
        heading.append(current);
        $("#studioActions").innerHTML = actions;
        fitPath();
    }
    const theme = $("#theme");
    function applyTheme(dark) {
        document.body.classList.toggle("dark", dark);
        theme.innerHTML = icon(dark ? "sun" : "moon");
        theme.title = dark ? "Tema claro" : "Tema escuro";
        theme.setAttribute("aria-label", theme.title);
    }
    let initialDark = false;
    try { initialDark = localStorage.getItem("od-estudio-tema") === "dark"; } catch {}
    applyTheme(initialDark);
    theme.onclick = () => {
        const dark = !document.body.classList.contains("dark");
        applyTheme(dark);
        try { localStorage.setItem("od-estudio-tema", dark ? "dark" : "light"); } catch {}
        onThemeChange?.(dark);
    };
    const processos = location.pathname === "/app/processos/studio";
    $("#routes").innerHTML = [
        ["home", "Início", base + "#inicio"],
        ["folder", "Casos", base + "#casos"],
        ["users", "Pessoas", base + "#pessoas"],
        ["list", "Consultas", base + "#consultas"],
        ["processo", "Processos", processos ? "#processos" : "/app/processos/studio"],
        ["report", "Relatórios", "/app/relatorios/historico?estudio=1"],
        ["doc", "Documentos", "/app/arquivos?estudio=1"],
        ["link", "Monitoramento", "/app/monitoramento?estudio=1"],
    ]
        .map(
            ([k, v, url]) =>
                `<a href="${url}" title="${v}">${icon(k)}<span>${v}</span></a>`,
        )
        .join("");

    $("#back").innerHTML = icon("back") + "<span>Versão atual</span>";
    $("#menu").innerHTML = icon("menu");
    const rail = $("#rail"),
        wide = matchMedia("(min-width:821px)");
    const pin = $("#railPin");
    const canPin = matchMedia("(min-width:1200px)");
    const desktop = matchMedia("(min-width:1600px)");
    const key = "od-estudio-menu-fixo";
    let preference = null;
    try { preference = localStorage.getItem(key); } catch {}
    let pinned = false;
    let menuOrigin;

    function updateRail() {
        const previous = pinned;
        pinned = canPin.matches && (preference === null ? desktop.matches : preference === "1");
        document.body.classList.toggle("railPinned", pinned);
        pin.setAttribute("aria-pressed", String(pinned));
        pin.title = pinned ? "Desafixar menu" : "Fixar menu";
        railOpen(pinned);
        if (previous !== pinned) window.dispatchEvent(new Event("estudio:rail"));
    }
    function togglePin() {
        preference = pinned ? "0" : "1";
        try { localStorage.setItem(key, preference); } catch {}
        updateRail();
    }
    pin.onclick = togglePin;
    function railOpen(open) {
        open = pinned || open;
        const mobileOpen = open && !wide.matches;
        if (mobileOpen && !document.body.classList.contains("expanded")) {
            menuOrigin = document.activeElement?.shadowRoot?.activeElement || document.activeElement;
        }
        if (!open && menuOrigin) {
            menuOrigin.focus({ preventScroll: true });
            menuOrigin = null;
        }
        $("#brand").setAttribute("aria-label", open ? "Fechar menu" : "Abrir menu");
        document.body.classList.toggle("expanded", open);
        if (mobileOpen) ($("#routes .selected") || $("#brand")).focus();
        for (const b of all("#brand, #menu")) {
            b.setAttribute("aria-expanded", String(open));
            b.setAttribute("aria-controls", "rail");
            b.title = open ? "Recolher menu" : "Expandir menu";
        }
    }
    updateRail();
    for (const query of [wide, canPin, desktop]) query.addEventListener("change", updateRail);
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
        if (wide.matches && !rail.contains(e.relatedTarget)) railOpen(false);
    };
    $("#brand").onclick = $("#menu").onclick = () =>
        pinned ? togglePin() : railOpen(!document.body.classList.contains("expanded"));
    document.addEventListener("keydown", (e) => {
        if (e.key === "Tab" && !wide.matches && document.body.classList.contains("expanded")) {
            const edge = e.shiftKey ? $("#brand") : $("#studioLogout");
            if (!rail.contains(document.activeElement) || document.activeElement === edge) {
                e.preventDefault();
                (e.shiftKey ? $("#studioLogout") : $("#brand")).focus();
            }
        }
        if (
            !pinned && e.key === "Escape" &&
            document.body.classList.contains("expanded")
        ) {
            e.stopImmediatePropagation();
            railOpen(false);
        }
    });
    document.addEventListener("click", (e) => {
        if (!e.target.closest("#rail,#menu")) railOpen(false);
    });
    return { railOpen, wide, setHeader };
};
