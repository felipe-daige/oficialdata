// Planos do Estúdio: assinar, trocar e cancelar na gaveta. As regras e os preços são do servidor
// (AssinaturaController); aqui só se mostra o que muda e se escolhe como pagar.
(() => {
    const { atual, cartao, documento, gratuito, ofertas } = JSON.parse(document.getElementById("planosDados").dataset.planos);
    const painel = window.EstudioGaveta;
    const icone = window.iconeEstudio;
    const esc = (v) => String(v ?? "").replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const dinheiro = (v) => Number(v).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const etapas = (n) => '<ol class="saldoPassos" aria-label="Etapas da Assinatura">' + ["Conferir", "Pagamento", "Pronto"].map((nome, i) =>
        `<li class="${i < n ? "feito" : ""}"${i === n - 1 ? ' aria-current="step"' : ""}><span class="tr"><i></i></span>${nome}</li>`).join("") + "</ol>";
    const comparar = (antes, depois) => '<dl class="planoMuda">' + Object.entries(depois).map(([rotulo, valor]) =>
        `<div><dt>${esc(rotulo)}</dt>${antes?.[rotulo] == null ? "" : `<dd class="antes">${esc(antes[rotulo])}</dd>${icone("arrow")}`}<dd>${esc(valor)}</dd></div>`).join("") + "</dl>";
    const opcao = (grupo, valor, nome, apoio, marcada) => `<button type="button" class="odOpcao" role="radio" data-${grupo}="${valor}"
        aria-checked="${marcada}" tabindex="${marcada ? 0 : -1}"><span>${esc(nome)}<small>${esc(apoio)}</small></span></button>`;

    async function enviar(url, corpo) {
        let resposta;
        try {
            resposta = await fetch(url, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json",
                "X-CSRF-TOKEN": document.querySelector("meta[name=csrf-token]").content }, body: JSON.stringify(corpo) });
        } catch {
            // A cobrança pode ter chegado: repetir sem conferir assinaria duas vezes.
            throw Error("A conexão caiu. Atualize a página e confira seu plano antes de tentar de novo.");
        }
        const dados = await resposta.json().catch(() => ({}));
        if (!resposta.ok) throw Error(Object.values(dados.errors ?? {}).flat()[0] || dados.error || dados.message || "Não foi possível concluir. Tente novamente.");
        return dados;
    }
    function gaveta({ titulo, apoio, html, botoes, enviar: aoEnviar }) {
        const form = document.createElement("form");
        form.id = "planoForm";
        form.className = "odForm";
        form.innerHTML = html + '<p role="alert"></p>';
        const pe = document.createElement("div");
        pe.className = "odPeAcoes";
        for (const { nome, classe = "", acao, href } of botoes) {
            const botao = document.createElement(href ? "a" : "button");
            botao.className = "odBotao " + classe;
            botao.textContent = nome;
            if (href) Object.assign(botao, { href, target: "_blank", rel: "noopener noreferrer" });
            else if (acao) Object.assign(botao, { type: "button", onclick: acao });
            else { botao.type = "submit"; botao.setAttribute("form", form.id); }
            pe.append(botao);
        }
        form.onsubmit = async (e) => {
            e.preventDefault();
            const alerta = form.querySelector("[role=alert]"), acoes = [...pe.querySelectorAll("button")];
            if (acoes.some((b) => b.disabled)) return;
            alerta.textContent = "";
            for (const b of acoes) b.disabled = true;
            try { await aoEnviar(form); }
            catch (erro) { alerta.textContent = erro.message; }
            finally { for (const b of acoes) b.disabled = false; }
        };
        painel.abrir({ titulo, apoio, selo: "plano", corpo: form, pe, tamanho: "menor" });
        return form;
    }
    function escolher(form, grupo, aoMudar) {
        const radios = [...form.querySelectorAll(`[data-${grupo}]`)];
        const marcar = (alvo) => {
            for (const b of radios) {
                b.setAttribute("aria-checked", String(b === alvo));
                b.tabIndex = b === alvo ? 0 : -1;
            }
            aoMudar(alvo.dataset[grupo]);
        };
        radios.forEach((botao, i) => {
            botao.onclick = () => marcar(botao);
            botao.onkeydown = (e) => {
                const passo = { ArrowUp: -1, ArrowLeft: -1, ArrowDown: 1, ArrowRight: 1 }[e.key];
                if (!passo) return;
                e.preventDefault();
                const proximo = radios[(i + passo + radios.length) % radios.length];
                marcar(proximo);
                proximo.focus();
            };
        });
    }
    // Depois de mudar o plano, a tela inteira muda: cota, botões e data. Fechar traz a página nova.
    const recarregarAoFechar = () => painel.el.addEventListener("gaveta:fechada", () => location.reload(), { once: true });
    const fechar = (classe) => ({ nome: "Fechar", classe, acao: () => painel.fechar() });

    function conferir(codigo, ciclo = "mensal") {
        const oferta = ofertas[codigo];
        const troca = atual.assina;
        const aviso = `O ${oferta.nome} começa quando o pagamento for confirmado.` + (troca && atual.dias
            ? ` ${atual.dias === 1 ? "O dia que falta" : `Os ${atual.dias} dias que faltam`} do ${atual.nome} não ${atual.dias === 1 ? "é descontado" : "são descontados"}.` : "");
        const form = gaveta({
            titulo: oferta.nome, apoio: troca ? "De " + atual.nome + " para" : "Assinar Plano",
            html: etapas(1) + comparar(oferta.categoria === atual.categoria ? atual.linhas : null, oferta.linhas) +
                `<h3>Cobrança</h3><div class="odPar" role="radiogroup" aria-label="Cobrança">
                    ${opcao("ciclo", "mensal", "Todo Mês", dinheiro(oferta.mensal), ciclo === "mensal")}
                    ${oferta.anual > 0 ? opcao("ciclo", "anual", "Uma Vez por Ano", dinheiro(oferta.anual), ciclo === "anual") : ""}</div>
                <p class="planoAviso">${esc(aviso)}</p><div class="planoTotal"><span>Paga Agora</span><b>${dinheiro(oferta[ciclo])}</b></div>`,
            botoes: [{ nome: "Cancelar", acao: () => painel.fechar() }, { nome: "Continuar", classe: "principal" }],
            enviar: () => pagar(codigo, ciclo),
        });
        escolher(form, "ciclo", (novo) => {
            ciclo = novo;
            form.querySelector(".planoTotal b").textContent = dinheiro(oferta[ciclo]);
        });
    }
    function pagar(codigo, ciclo) {
        const oferta = ofertas[codigo];
        const total = dinheiro(oferta[ciclo]);
        let pagamento = cartao ? "cartao_salvo" : "fatura";
        const form = gaveta({
            titulo: oferta.nome, apoio: "Como Quer Pagar?",
            html: etapas(2) + `<div class="saldoOpcoes" role="radiogroup" aria-label="Forma de Pagamento">
                    ${cartao ? opcao("forma", "cartao_salvo", cartao, "Cobra agora. As próximas caem neste cartão.", true) : ""}
                    ${opcao("forma", "fatura", "Pix, Boleto ou Outro Cartão", "Abre a página segura de pagamento.", !cartao)}</div>
                ${documento ? '<label data-documento>CPF ou CNPJ de Quem Paga<input name="documento" class="odCampo" maxlength="32" inputmode="numeric" required></label>' : ""}
                <div class="planoTotal"><span>Paga Agora</span><b>${total}</b></div>`,
            botoes: [{ nome: "Voltar", acao: () => conferir(codigo, ciclo) }, { nome: "", classe: "principal" }],
            enviar: async () => {
                const r = await enviar(atual.assina ? "/app/assinatura/trocar" : "/app/assinatura", {
                    plano: codigo, ciclo, pagamento, ...(documento && pagamento === "fatura" ? { documento: form.elements.documento.value.trim() } : {}),
                });
                if (pagamento === "cartao_salvo") pronto(oferta, r);
                else fatura(oferta, total, r);
            },
        });
        const confirmar = painel.el.querySelector(".pe [type=submit]");
        const ajustar = (forma) => {
            pagamento = forma;
            confirmar.textContent = forma === "fatura" ? "Gerar Fatura" : "Pagar " + total;
            const campo = form.querySelector("[data-documento]");
            if (campo) {
                campo.hidden = forma !== "fatura";
                campo.querySelector("input").disabled = campo.hidden;
            }
        };
        ajustar(pagamento);
        escolher(form, "forma", ajustar);
    }
    function pronto(oferta, r) {
        gaveta({
            titulo: oferta.nome, apoio: "Assinatura",
            html: etapas(3) + `<div class="saldoPronto"><span>${icone(r.assinada ? "check" : "clock")}</span><h3>${r.assinada ? "Você Está no " + esc(oferta.nome) : "Cobrança Enviada"}</h3>
                <p>${esc(r.mensagem)}</p></div>`,
            botoes: [fechar("principal")], enviar: () => painel.fechar(),
        });
        recarregarAoFechar();
    }
    function fatura(oferta, total, r) {
        if (!String(r.invoice_url).startsWith("https://")) throw Error("A fatura não abriu. Tente de novo em instantes.");
        gaveta({
            titulo: oferta.nome, apoio: "Assinatura",
            html: etapas(2) + `<div class="saldoPronto"><span>${icone("clock")}</span><h3>Fatura de ${total} Pronta</h3>
                <p>Pague com Pix, boleto ou cartão. Pix e cartão confirmam em minutos; boleto, em até 3 dias úteis.</p></div>
                <p class="planoAviso">${esc(atual.assina ? `Até lá, você continua no ${atual.nome}.` : `O ${oferta.nome} começa assim que o pagamento for confirmado.`)}</p>`,
            botoes: [fechar(), { nome: "Abrir Pagamento", classe: "principal", href: r.invoice_url }], enviar: () => {},
        });
        recarregarAoFechar();
    }
    function cancelar() {
        gaveta({
            titulo: `Cancelar o ${atual.nome}?`, apoio: "Assinatura",
            html: (atual.renova ? `<p>Você continua com tudo do ${esc(atual.nome)} até <b>${atual.renova}</b>. Depois disso, a conta passa para o Gratuito e nada mais é cobrado.</p>`
                : `<p>O ${esc(atual.nome)} termina agora e nada mais é cobrado. A conta passa para o Gratuito.</p>`) +
                (atual.categoria === "juridico" ? "<h3>O Que Muda</h3>" + comparar(atual.linhas, gratuito) : "") +
                '<p class="planoAviso">Casos, fichas, relatórios e o saldo da conta continuam aqui.</p>',
            botoes: [{ nome: "Cancelar Plano", classe: "apagar" }, { nome: "Manter Plano", classe: "principal", acao: () => painel.fechar() }],
            enviar: async () => {
                const r = await enviar("/app/assinatura/cancelar", {});
                gaveta({
                    titulo: "Assinatura Cancelada", apoio: atual.nome,
                    html: `<div class="saldoPronto"><span>${icone("check")}</span><h3>Nada Mais Será Cobrado</h3><p>${esc(r.mensagem)}</p></div>`,
                    botoes: [fechar("principal")], enviar: () => painel.fechar(),
                });
                recarregarAoFechar();
            },
        });
    }

    document.querySelector("[data-categoria-plano]").outerHTML = categoriasEstudio.icone("plano");
    document.addEventListener("click", (e) => {
        const alvo = e.target.closest("[data-assinar-plano], [data-cancelar-plano], [data-grupo]");
        if (!alvo) return;
        if (alvo.dataset.assinarPlano) return conferir(alvo.dataset.assinarPlano);
        if (alvo.hasAttribute("data-cancelar-plano")) return cancelar();
        for (const b of document.querySelectorAll("[data-grupo]")) b.setAttribute("aria-pressed", String(b === alvo));
        for (const g of document.querySelectorAll("[data-planos]:not(script)")) g.hidden = g.dataset.planos !== alvo.dataset.grupo;
        document.querySelector("[data-planos-comparar]").hidden = alvo.dataset.grupo !== "juridico";
    });
})();
