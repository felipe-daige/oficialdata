window.navegacaoEstudio = (icon) => {
    const $ = (selector) => document.querySelector(selector);
    const all = (selector) => document.querySelectorAll(selector);
    const base = location.pathname === "/app/investigacao/estudio" ? "" : "/app/investigacao/estudio";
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
        if (!open) rail.scrollTop = 0;
        for (const b of all("#brand, #menu, #profileMenu, #acervoMenu")) {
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
        if (!e.target.closest("#rail,#menu,#profileMenu,#acervoMenu") && !e.composedPath().some(el => el.id === "catalogMenu")) railOpen(false);
    });
    return { railOpen, wide };
};
