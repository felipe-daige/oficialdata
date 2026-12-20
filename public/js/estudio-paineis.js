window.iniciarPainelEstudio = (icon) => {
    const $ = (s) => document.querySelector(s);
    const all = (s) => [...document.querySelectorAll(s)];
    const mode = () => {
        $("#mode").innerHTML = icon(
            document.body.classList.contains("dark") ? "sun" : "moon",
        );
    };
    mode();
    $("#theme").addEventListener("click", mode);
    $("#mode").onclick = () => $("#theme").click();
    $("#acervoMenu").onclick = () => $("#menu").click();
    for (const el of all("[data-icon]")) el.innerHTML = icon(el.dataset.icon);
    for (const el of all("[data-close]")) {
        el.innerHTML = icon("cross");
        el.onclick = () => el.closest("dialog").close();
    }
    document.addEventListener("click", (e) => {
        if (e.target.closest("a")) return;
        const trigger =
            e.target.closest("[data-open]") ||
            e.target.closest(".entry")?.querySelector("[data-open]");
        if (!trigger) return;
        const d = document.getElementById(trigger.dataset.open);
        const frame = d.querySelector("iframe[data-src]");
        if (frame && !frame.src) frame.src = frame.dataset.src;
        d.showModal();
        d.scrollTop = 0;
    });
    const q = $("#q");
    if ($("#bar").tagName === "FORM") {
        const input = $("#enviar input[type=file]");
        const submit = $("#enviar .primary");
        const label = submit.querySelector("[aria-live]");
        const picker = input.closest("label");
        function updateSelection() {
            const files = [...input.files];
            const count = files.length;
            const limit = Number(input.dataset.limit);
            const mb = Number(input.dataset.mb);
            const formats = input.accept.toLowerCase().split(",");
            let error = "";
            if (count > limit) error = `Selecione até ${limit} arquivos.`;
            else if (files.some((file) => file.size > mb * 1024 * 1024))
                error = `Cada arquivo pode ter até ${mb} MB.`;
            else if (files.some((file) => !formats.some((ext) => file.name.toLowerCase().endsWith(ext))))
                error = "Selecione apenas arquivos nos formatos indicados.";
            $("#enviar [role=alert]").textContent = error;
            submit.disabled = !count || !!error;
            label.textContent = count ? `Enviar ${count} arquivo${count === 1 ? "" : "s"}` : "Enviar arquivos";
            $("#selection").replaceChildren(...files.map((file, index) => {
                const row = document.createElement("li");
                const remove = document.createElement("button");
                remove.type = "button";
                remove.setAttribute("aria-label", "Remover " + file.name);
                remove.innerHTML = icon("cross");
                remove.onclick = () => {
                    const transfer = new DataTransfer();
                    files.forEach((item, i) => {
                        if (i !== index) transfer.items.add(item);
                    });
                    input.files = transfer.files;
                    updateSelection();
                    const remaining = all("#selection button");
                    (remaining[index] || remaining.at(-1) || input).focus();
                };
                row.append(file.name, remove);
                return row;
            }));
        }
        input.onchange = updateSelection;
        picker.ondragover = () => picker.classList.add("dragging");
        picker.ondragleave = picker.ondrop = () => picker.classList.remove("dragging");
        input.form.onsubmit = () => {
            submit.disabled = true;
            label.textContent = "Enviando…";
        };
        for (const dialog of all("#list dialog")) {
            dialog.onclose = () => {
                for (const details of dialog.querySelectorAll("details")) details.open = false;
            };
        }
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
        $(".empty").hidden = entries.some((el) => !el.hidden);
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
            const buttons = dialog.querySelectorAll("form button");
            buttons.forEach((b) => (b.disabled = true));
            error.textContent = "";
            try {
                const res = await fetch(form.action, {
                    method: "POST",
                    body: new FormData(form),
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
            buttons.forEach((b) => (b.disabled = false));
            error.scrollIntoView({ block: "nearest" });
        };
};
