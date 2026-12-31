// Confirmação única do sistema, no lugar do confirm() do navegador.
// Em script: if (!await confirmarAcao("Remover o cartão? A recarga automática é desligada.", "Remover Cartão")) return;
// Na tela:   data-confirmar="Pergunta? Consequência." no formulário, no botão que envia (o do botão vence)
//            ou em qualquer botão. {campo} mostra o valor preenchido no formulário. data-confirmar-acao troca o texto do botão; sem ele vale o do próprio botão.
// A pergunta vira o título e o resto, a frase. O botão fica vermelho quando a ação apaga ou encerra algo.
(() => {
    if (window.confirmarAcao) return;
    const DESTRUTIVA = /^(anonimizar|arquivar|bloquear|cancelar|descartar|desligar|desativar|encerrar|excluir|parar|pedir cancelamento|remover|retirar|revogar|tirar)\b/i;
    const MENORES = /^(a|ao|as|da|das|de|do|dos|e|em|na|no|o|os|ou|para|por)$/i;
    const capital = (texto) => texto.replace(/\S+/g, (p, i) => i && MENORES.test(p) ? p : p[0].toLocaleUpperCase("pt-BR") + p.slice(1));
    const criar = (tag, classe, texto) => {
        const el = document.createElement(tag);
        el.className = classe;
        if (texto != null) el.textContent = texto;
        return el;
    };
    let aberta = null;

    window.confirmarAcao = (pergunta, acao = "Confirmar") => {
        aberta?.close();
        const corte = pergunta.search(/\?(\s|$)/) + 1;
        const titulo = corte ? pergunta.slice(0, corte) : pergunta;
        const texto = corte ? pergunta.slice(corte).trim() : "";
        const perigo = DESTRUTIVA.test(acao) || (acao === "Confirmar" && DESTRUTIVA.test(titulo));
        const caixa = aberta = criar("dialog", "confirmarAcao");
        const pe = criar("div", "confirmarPe");
        const nao = criar("button", "confirmarBotao", /^cancelar\b/i.test(acao) ? "Voltar" : "Cancelar");
        const sim = criar("button", "confirmarBotao " + (perigo ? "perigo" : "principal"), capital(acao));
        nao.type = sim.type = "button";
        caixa.setAttribute("role", "alertdialog");
        caixa.setAttribute("aria-label", titulo);
        caixa.append(criar("h2", "", titulo));
        if (texto) caixa.append(criar("p", "", texto));
        pe.append(nao, sim);
        caixa.append(pe);
        document.body.append(caixa);
        return new Promise((resolver) => {
            let aceitou = false;
            sim.onclick = () => { aceitou = true; caixa.close(); };
            nao.onclick = () => caixa.close();
            // O clique que começa dentro e termina fora não fecha.
            let fora = false;
            caixa.onpointerdown = (e) => { fora = e.target === caixa; };
            caixa.onclick = (e) => { e.stopPropagation(); if (fora && e.target === caixa) caixa.close(); };
            // O Esc é desta janela: a que está embaixo continua aberta.
            caixa.onkeydown = (e) => { if (e.key === "Escape") e.stopPropagation(); };
            caixa.onclose = () => {
                if (aberta === caixa) aberta = null;
                caixa.remove();
                resolver(aceitou);
            };
            caixa.showModal();
            (perigo ? nao : sim).focus();
        });
    };

    // Trocar de tela desiste da pergunta: ela era da tela anterior.
    document.addEventListener("spa:navegou", () => aberta?.close());

    const liberados = new WeakSet();
    const rotulo = (...els) => els.find((el) => el?.dataset.confirmarAcao)?.dataset.confirmarAcao;
    // {campo} na pergunta vira o que está preenchido no formulário; número sai como dinheiro.
    const preencher = (pergunta, form) => pergunta.replace(/\{([\w-]+)\}/g, (inteiro, nome) => {
        const campo = form.elements.namedItem(nome);
        if (campo?.value == null) return inteiro;
        return campo.type === "number" ? Number(campo.value).toLocaleString("pt-BR", { minimumFractionDigits: 2 }) : campo.value;
    });
    const textoDe = (botao) => (botao?.getAttribute("aria-label") || botao?.textContent || "").replace(/\s+/g, " ").trim() || undefined;

    // Na captura, antes de qualquer outra escuta de envio (SPA, download, trava de duplo envio).
    document.addEventListener("submit", async (evento) => {
        const form = evento.target, botao = evento.submitter;
        const dono = [botao, form].find((el) => el?.getAttribute("data-confirmar"));
        if (!dono || liberados.delete(form)) return;
        evento.preventDefault();
        evento.stopImmediatePropagation();
        if (!await window.confirmarAcao(preencher(dono.getAttribute("data-confirmar"), form), rotulo(botao, form) || textoDe(botao))) return;
        if (!form.isConnected) return;
        liberados.add(form);
        form.requestSubmit(botao?.isConnected ? botao : null);
        liberados.delete(form);
    }, true);

    document.addEventListener("click", async (evento) => {
        const botao = evento.target.closest?.("[data-confirmar]");
        if (!botao?.getAttribute("data-confirmar") || botao.matches("form") || (botao.form && botao.type === "submit")) return;
        if (liberados.delete(botao)) return;
        evento.preventDefault();
        evento.stopImmediatePropagation();
        if (!await window.confirmarAcao(botao.getAttribute("data-confirmar"), rotulo(botao) || textoDe(botao)) || !botao.isConnected) return;
        liberados.add(botao);
        botao.click();
        liberados.delete(botao);
    }, true);
})();
