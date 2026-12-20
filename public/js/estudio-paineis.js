window.iniciarPainelEstudio = (icon) => {
    const $ = (s) => document.querySelector(s);
    const all = (s) => [...document.querySelectorAll(s)];
    // Os cartões de Documentos só saem do template quando o diálogo abre.
    function prepare(root) {
        for (const el of root.querySelectorAll("[data-titulo-estudio]"))
            el.textContent = tituloEstudio(el.textContent);
        for (const el of root.querySelectorAll("[data-icon]")) {
            const chave = el.dataset.icon;
            if (el.matches(".ico") && (chave === "pessoa" || chave === "empresa"))
                el.outerHTML = identidadeEstudio.avatar(chave, "ico");
            else el.innerHTML = icon(chave);
        }
    }
    prepare(document);
    for (const el of all("[data-close]")) {
        el.innerHTML = icon("cross");
        el.onclick = () => el.closest("dialog").close();
    }
    // Uma consulta pode ter muitos arquivos. Só buscar a prévia expandida.
    function preview(card) {
        const template = card.querySelector("template");
        if (!template) return;
        const loading = card.querySelector(".pdf-loading");
        if (loading) {
            const frame = template.content.querySelector("iframe");
            // Alguns visualizadores não sinalizam o fim da carga. Não cobrir o PDF indefinidamente.
            const timeout = setTimeout(() => loading.remove(), 20000);
            const finish = () => {
                clearTimeout(timeout);
                loading.remove();
            };
            frame.addEventListener("load", finish, { once: true });
            frame.addEventListener("error", finish, { once: true });
        }
        template.replaceWith(template.content);
    }
    document.addEventListener("toggle", (e) => {
        if (e.target.matches(".file-card[open]") && e.target.closest("dialog[open]"))
            preview(e.target);
    }, true);
    document.addEventListener("click", (e) => {
        if (e.target.closest("a")) return;
        const trigger =
            e.target.closest("[data-open]") ||
            e.target.closest(".entry")?.querySelector("[data-open]");
        if (!trigger) return;
        const d = document.getElementById(trigger.dataset.open);
        const files = d.querySelector("template[data-documentos]");
        if (files) {
            prepare(files.content);
            files.replaceWith(files.content);
        }
        d.querySelectorAll(".file-card[open]").forEach(preview);
        d.showModal();
        d.scrollTop = 0;
    });
    if (!$("#bar")) return;
    const q = $("#q");
    if ($("#bar").tagName === "FORM") {
        const files = $('#enviar input[type="file"]');
        const send = $('#enviar button[type="submit"]');
        const updateSend = () => {
            send.disabled = !files.files.length;
        };
        files.addEventListener("change", updateSend);
        updateSend();

        for (const button of all("[data-origin]"))
            button.onclick = () => {
                $("#bar").elements.origem.value = button.dataset.origin;
                $("#bar").requestSubmit();
            };
        q.onsearch = () => {
            if (!q.value && q.defaultValue) $("#bar").requestSubmit();
        };
        return;
    }
    const normalize = (s) =>
        s
            .toLowerCase()
            .normalize("NFD")
            .replace(/[\u0300-\u036f.\/-]/g, "");
    const entries = all(".entry");
    function filter() {
        const group = $("[data-filter][aria-pressed=true]").dataset.filter;
        const term = normalize(q.value.trim());
        for (const el of entries)
            el.hidden =
                (group !== "todos" && group !== el.dataset.state) ||
                !normalize(el.textContent).includes(term);
        const count = entries.filter((el) => !el.hidden).length;
        $(".empty").hidden = count > 0;
        $("#matches").textContent = count + (count === 1 ? " monitoramento" : " monitoramentos");
        $("#clearFilters").hidden = group === "todos" && !q.value;
    }
    $("#clearFilters").onclick = () => {
        q.value = "";
        $('[data-filter="todos"]').click();
        q.focus();
    };
    function updateEstimate(select) {
        const form = select.form;
        form.querySelector("output").textContent = select.selectedOptions[0].dataset.cost;
        form.querySelector("button").disabled = select.selectedOptions[0].defaultSelected;
    }
    for (const drawer of all(".mon dialog")) {
        drawer.onclose = () => {
            drawer.querySelector("[role=alert]").textContent = "";
            for (const select of drawer.querySelectorAll("select:enabled")) {
                select.form.reset();
                updateEstimate(select);
            }
        };
    }
    for (const select of all(".mon select")) {
        select.onchange = () => updateEstimate(select);
        updateEstimate(select);
    }
    q.oninput = filter;
    for (const b of all("[data-filter]"))
        b.onclick = () => {
            for (const other of all("[data-filter]"))
                other.setAttribute("aria-pressed", String(other === b));
            filter();
        };
    for (const form of all("[data-update]"))
        form.onsubmit = async (e) => {
            e.preventDefault();
            const dialog = form.closest("dialog");
            const error = dialog.querySelector("[role=alert]");
            const body = new FormData(form);
            const enabled = dialog.querySelectorAll("form button:enabled, form select:enabled");
            enabled.forEach((b) => (b.disabled = true));
            error.textContent = "";
            try {
                const res = await fetch(form.action, {
                    method: "POST",
                    body,
                    headers: { Accept: "application/json" },
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    location.reload();
                    return;
                }
                error.textContent =
                    data.error || data.message || "Não foi possível salvar.";
            } catch {
                error.textContent =
                    "Não foi possível confirmar a alteração. Recarregue a página.";
            }
            enabled.forEach((b) => (b.disabled = false));
            dialog.querySelectorAll("select").forEach(updateEstimate);
            error.scrollIntoView({ block: "nearest" });
        };
};
