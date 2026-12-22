(() => {
    "use strict";
    if (document.body.hasAttribute("data-painel-ativo")) return;
    document.body.setAttribute("data-painel-ativo", "");
    const icon = window.iconeEstudio;
    const $ = (s) => document.querySelector(s);
    const all = (s) => [...document.querySelectorAll(s)];
    if (!$("#bar")) return;
    function closeButtons(root) {
        for (const el of root.querySelectorAll("[data-close]")) {
            el.innerHTML = icon("cross");
            el.onclick = () => el.closest("dialog").close();
        }
    }
    closeButtons(document);
    // Uma consulta pode ter muitos arquivos. Só buscar a prévia expandida.
    function preview(card) {
        const alvo = card.querySelector(".file-preview");
        const template = alvo?.querySelector("template");
        if (!template || alvo.hasAttribute("aria-busy")) return;
        const frame = template.content.querySelector("iframe").cloneNode();
        const { aguardar, barra, caixa, repetir } = esqueletoEstudio;
        const arquivo = new Promise((resolve, reject) => {
            // Alguns visualizadores não emitem load. Libere a visualização como antes.
            const timeout = setTimeout(resolve, 20000);
            frame.addEventListener("load", () => { clearTimeout(timeout); resolve(); }, { once: true });
            frame.addEventListener("error", () => { clearTimeout(timeout); reject(); }, { once: true });
        });
        alvo.replaceChildren(template, frame);
        aguardar(alvo, arquivo, {
            nome: "Prévia do " + alvo.dataset.previa,
            atual: () => frame.isConnected,
            desenhar() {
                const pagina = `<div class="es-documento" aria-hidden="true">${barra("45%", 19)}
                    ${repetir(3, () => `<div class="es-texto">${barra("99%")}${barra("94%")}${barra("71%")}</div>`)}
                    ${caixa(104, 36)}</div>`;
                alvo.insertAdjacentHTML("beforeend", pagina);
            },
            pronto() {
                template.remove();
                alvo.querySelector(".es-documento")?.remove();
            },
            erro() {
                frame.remove();
                alvo.querySelector(".es-documento")?.remove();
                alvo.insertAdjacentHTML("beforeend", '<div role="alert">Não foi possível abrir a prévia. <button type="button" class="secondary">Tentar novamente</button></div>');
                alvo.querySelector("button").onclick = () => preview(card);
            },
        });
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
        if (!d || d.open) return;
        const template = d.querySelector("template[data-monitoramento], template[data-documentos]");
        if (template) {
            window.prepararPainelEstudio(template.content);
            closeButtons(template.content);
            template.replaceWith(template.content);
            if (template.hasAttribute("data-monitoramento")) prepareMonitor(d);
        }
        d.querySelectorAll(".file-card[open]").forEach(preview);
        d.showModal();
        d.scrollTop = 0;
    });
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
    const entries = all(".entry").map(el => [el, normalize(el.textContent)]);
    function filter() {
        const group = $("[data-filter][aria-pressed=true]").dataset.filter;
        const term = normalize(q.value.trim());
        let count = 0;
        for (const [el, name] of entries) {
            const hidden = (group !== "todos" && group !== el.dataset.state) || !name.includes(term);
            if (el.hidden !== hidden) el.hidden = hidden;
            if (!hidden) count++;
        }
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
    q.oninput = filter;
    for (const b of all("[data-filter]"))
        b.onclick = () => {
            for (const other of all("[data-filter]"))
                other.setAttribute("aria-pressed", String(other === b));
            filter();
        };
    function prepareMonitor(drawer) {
        drawer.onclose = () => {
            drawer.querySelector("[role=alert]").textContent = "";
            for (const select of drawer.querySelectorAll("select:enabled")) {
                select.form.reset();
                updateEstimate(select);
            }
        };
        for (const select of drawer.querySelectorAll("select")) {
            select.onchange = () => updateEstimate(select);
            updateEstimate(select);
        }
        for (const form of drawer.querySelectorAll("[data-update]")) {
            form.onsubmit = save;
        }
    }
    async function save(e) {
        const form = e.currentTarget;
        e.preventDefault();
        const dialog = form.closest("dialog");
        if (dialog.hasAttribute("aria-busy")) return;
        dialog.setAttribute("aria-busy", "true");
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
        dialog.removeAttribute("aria-busy");
        enabled.forEach((b) => (b.disabled = false));
        dialog.querySelectorAll("select").forEach(updateEstimate);
        error.scrollIntoView({ block: "nearest" });
    }
})();
