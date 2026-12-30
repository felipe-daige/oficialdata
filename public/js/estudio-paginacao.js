// O mesmo controle atende Blade, listas locais e o catálogo em Shadow DOM.
if (!customElements.get("od-paginacao")) customElements.define("od-paginacao", class extends HTMLElement {
    connectedCallback() {
        if (this.shadowRoot) return;
        const atual = Number(this.getAttribute("pagina"));
        const total = Number(this.getAttribute("total"));
        if (!Number.isSafeInteger(total) || total < 2 || !Number.isSafeInteger(atual) || atual < 1 || atual > total) {
            this.hidden = true;
            return;
        }
        const root = this.attachShadow({ mode: "open" });
        const seta = (delta, nome) => `
            <button type="button" aria-label="${nome}" title="${nome}" ${atual + delta < 1 || atual + delta > total ? "disabled" : ""}>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="${delta < 0 ? "M15 6l-6 6 6 6" : "M9 6l6 6-6 6"}"/></svg>
            </button>`;
        // Em acervos grandes, não renderizar milhares de opções.
        const campo = total <= 100
            ? `<select aria-label="Página">${Array.from({ length: total }, (_, i) =>
                `<option ${i + 1 === atual ? "selected" : ""}>${i + 1}</option>`).join("")}</select>`
            : `<input aria-label="Página" type="number" inputmode="numeric" min="1" max="${total}" value="${atual}" required>`;
        root.innerHTML = `<style>
            :host {display:inline-flex;vertical-align:middle;color:var(--ink);font:500 14px/1.2 Archivo,sans-serif}
            nav {display:flex;align-items:center;gap:5px;white-space:nowrap;font-variant-numeric:tabular-nums}
            button,select,input {height:var(--paginacao-toque, 30px);border:1px solid var(--edge);border-radius:9px;background:var(--paper);color:inherit;font:inherit;cursor:pointer;padding:0 5px}
            button {display:grid;place-items:center;width:var(--paginacao-toque, 30px);color:var(--blue)}
            svg {width:18px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
            input {width:6ch;text-align:center;cursor:text;appearance:textfield}
            input::-webkit-inner-spin-button {appearance:none}
            :is(button,select,input):enabled:hover {border-color:var(--blue)}
            :focus-visible {outline:2px solid var(--blue);outline-offset:1px}
            button:disabled {color:var(--sub);opacity:.48;cursor:default}
            @media(pointer:coarse){button,select,input {min-height:var(--paginacao-toque, 40px)} button {width:var(--paginacao-toque, 40px)}}
        </style><nav aria-label="Paginação">${seta(-1, "Página anterior")}${campo} de ${total}${seta(1, "Próxima página")}</nav>`;
        const ir = (pagina) => {
            if (pagina === atual) return;
            const url = this.querySelector("a")?.href;
            if (url) {
                const destino = new URL(url);
                destino.searchParams.set("page", pagina);
                location.assign(destino);
            } else {
                this.dispatchEvent(new CustomEvent("paginar", { detail: pagina, bubbles: true }));
            }
        };
        const campoPagina = root.querySelector("select,input");
        campoPagina.onchange = () => {
            if (campoPagina.checkValidity()) ir(Number(campoPagina.value));
            else campoPagina.value = atual;
        };
        campoPagina.onkeydown = (e) => {
            if (e.key === "Enter" && campoPagina.tagName === "INPUT") {
                e.preventDefault();
                campoPagina.blur();
            }
        };
        const [anterior, proxima] = root.querySelectorAll("button");
        anterior.onclick = () => ir(atual - 1);
        proxima.onclick = () => ir(atual + 1);
    }
});
window.paginacaoEstudio = (pagina, total) => total > 1
    ? `<od-paginacao pagina="${Number(pagina)}" total="${Number(total)}"></od-paginacao>`
    : "";
