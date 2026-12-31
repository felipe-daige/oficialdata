(() => {
    "use strict";
    if (document.body.hasAttribute("data-painel-ativo")) return;
    document.body.setAttribute("data-painel-ativo", "");
    const $ = (s) => document.querySelector(s);
    const all = (s) => [...document.querySelectorAll(s)];
    if (!$("#bar")) return;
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
                alvo.insertAdjacentHTML("beforeend", '<div role="alert">Não foi possível abrir a prévia. <button type="button" class="odBotao">Tentar de Novo</button></div>');
                alvo.querySelector("button").onclick = () => preview(card);
            },
        });
    }
    // O arquivo aberto é o único que pode emprestar seu download ao rodapé.
    // Havendo mais de um, cada ação continua no cartão do próprio arquivo.
    function documentos(corpo) {
        const acoes = [...corpo.querySelectorAll(".file-card")].map(card => ({
            card, caixa: card.querySelector(".file-actions"), baixar: card.querySelector(".file-actions a[data-baixar]"),
        }));
        function atualizar() {
            if (!corpo.isConnected) return;
            const abertos = acoes.filter(item => item.card.open);
            let pe;
            for (const { card, caixa, baixar } of acoes) {
                if (card.open) preview(card);
                if (!baixar) continue;
                const unico = abertos.length === 1 && card.open;
                baixar.className = unico ? "odBotao principal grande" : "odBotao";
                if (unico) pe = baixar;
                else if (baixar.parentElement !== caixa) caixa.prepend(baixar);
            }
            EstudioGaveta.pe(pe);
        }
        corpo.addEventListener("toggle", e => {
            if (e.target.matches(".file-card")) atualizar();
        }, true);
        atualizar();
    }

    // O botão continua submetendo o formulário original, inclusive validação e CSRF.
    function fixarAcao(botao, id) {
        const form = botao.form;
        form.id = "acao-" + id;
        botao.setAttribute("form", form.id);
        botao.className = "odBotao principal grande";
        EstudioGaveta.pe(botao);
    }

    const ativos = new WeakMap();
    document.addEventListener("click", e => {
        if (e.target.closest("a, dialog")) return;
        const origem = e.target.closest("[data-open]") || e.target.closest(".entry")?.querySelector("[data-open]");
        if (!origem) return;
        const modelo = document.getElementById(origem.dataset.open);
        if (!(modelo instanceof HTMLTemplateElement)) return;
        abrirModelo(modelo, origem);
    });
    function abrirModelo(modelo, origem, aoSalvar = null) {
        const { titulo, apoio, selo } = modelo.dataset;
        const monitor = modelo.hasAttribute("data-monitoramento");
        const corpo = document.createElement("div");
        corpo.className = "modoEstudio painelItem" + (monitor ? " mon" : "");
        corpo.style.setProperty("--c", modelo.style.getPropertyValue("--c"));
        corpo.append(modelo.content.cloneNode(true));
        window.prepararPainelEstudio(corpo);
        EstudioGaveta.abrir({
            tamanho: "menor", titulo: monitor ? tituloEstudio(titulo) : titulo,
            apoio, selo, corpo, origem, voltar: aoSalvar ? () => aoSalvar() : null,
        });
        if (modelo.hasAttribute("data-documentos")) documentos(corpo);
        else if (monitor) prepareMonitor(corpo, modelo, origem);
        else if (modelo.hasAttribute("data-limite")) prepareLimit(corpo, modelo, aoSalvar);
        else if (modelo.id === "enviar") {
            const files = corpo.querySelector('input[type="file"]');
            const send = corpo.querySelector('button[type="submit"]');
            fixarAcao(send, modelo.id);
            files.onchange = () => {
                send.disabled = !files.files.length;
                corpo.querySelector("[data-selecao]").textContent = Array.from(files.files, f => f.name).join(", ");
            };
            send.disabled = true;
        }
    }
    const q = $("#q");
    if ($("#bar").tagName === "FORM") {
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

    function filter() {
        const group = $("[data-filter][aria-pressed=true]").dataset.filter;
        const term = normalize(q.value.trim());
        let count = 0;
        for (const el of all(".entry")) {
            const name = normalize((el.querySelector(".open") || el).textContent);
            const matches = group === "alerta" ? el.hasAttribute("data-aviso") : group === "todos" || group === el.dataset.state;
            const hidden = !matches || !name.includes(term);
            if (el.hidden !== hidden) el.hidden = hidden;
            if (!hidden) count++;
        }
        const filtrado = group !== "todos" || !!q.value;
        $("#monSemFichas").hidden = count > 0 || filtrado;
        $("#monSemResultado").hidden = count > 0 || !filtrado;
        $("#matches").textContent = count + (count === 1 ? " monitoramento" : " monitoramentos");
        $("#clearFilters").hidden = group === "todos" && !q.value;
    }
    $("#clearFilters").onclick = () => {
        q.value = "";
        $('[data-filter="todos"]').click();
        q.focus();
    };
    document.addEventListener("click", e => {
        if (e.target.closest("[data-mon-limpar]")) $("#clearFilters").click();
        if (e.target.closest("[data-mon-novo]")) $("#add").click();
    });
    q.oninput = filter;
    for (const b of all("[data-filter]"))
        b.onclick = () => {
            for (const other of all("[data-filter]"))
                other.setAttribute("aria-pressed", String(other === b));
            filter();
        };
    window.estudioCarteiraMonitoramento = {
        alterarLimite(origem, voltar) {
            abrirModelo($("#mon-limite"), origem, voltar);
        },
        async atualizar() {
            const res = await fetch(location.pathname + location.search, { cache: "no-store" });
            const nova = new DOMParser().parseFromString(res.ok ? await res.text() : "", "text/html");
            if (!nova.querySelector("#list")) throw Error("Não foi possível atualizar a lista. Tente novamente.");
            for (const seletor of [".monResumo", "#mon-limite", "#list"]) {
                const trecho = nova.querySelector(seletor);
                window.prepararPainelEstudio(trecho);
                $(seletor).replaceWith(trecho);
            }
            for (const b of all("[data-filter] span")) {
                const chave = b.parentElement.dataset.filter;
                b.textContent = nova.querySelector(`[data-filter="${chave}"] span`).textContent;
            }
            $("#monSemAvisos p").textContent = nova.querySelector("#monSemAvisos").dataset.frase;
            filter();
        },
        ver(id) {
            q.value = "";
            $('[data-filter="todos"]').click();
            const linha = $(`#list .entry[data-id="${Number(id)}"] .open`);
            if (!linha) return;
            EstudioGaveta.el.addEventListener("gaveta:fechada", () => {
                linha.scrollIntoView({ block: "nearest" });
                linha.focus({ preventScroll: true });
            }, { once: true });
            EstudioGaveta.fechar();
        },
    };

    function prepareLimit(corpo, modelo, aoSalvar) {
        const form = corpo.querySelector("form");
        const campo = form.elements.limite;
        const botao = form.querySelector("button");
        const erro = form.querySelector("[role=alert]");
        fixarAcao(botao, modelo.id);
        function aguardar(pedido) {
            botao.disabled = campo.disabled = true;
            pedido.then(mensagem => {
                if (!corpo.isConnected) return;
                botao.disabled = campo.disabled = false;
                erro.textContent = mensagem || "";
            });
        }
        if (ativos.has(modelo)) aguardar(ativos.get(modelo));
        form.onsubmit = e => {
            e.preventDefault();
            if (ativos.has(modelo)) return;
            const valor = campo.value.trim().replace(/^R\$\s*/, "");
            const decimal = valor.includes(",") || /^\d{1,3}(?:\.\d{3})+$/.test(valor)
                ? valor.replace(/\./g, "").replace(",", ".") : valor;
            if (valor && (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,2})?$|^\d+\.\d{1,2}$/.test(valor)
                || Number(decimal) > 1000000)) {
                erro.textContent = "Informe um valor entre R$ 0,00 e R$ 1.000.000,00.";
                campo.focus();
                return;
            }
            erro.textContent = "";
            const body = new FormData(form);
            body.set("limite", decimal);
            const pedido = save(form.action, body, !aoSalvar).then(mensagem => {
                if (!mensagem && aoSalvar && corpo.isConnected) aoSalvar(true);
                return mensagem;
            }).finally(() => ativos.delete(modelo));
            ativos.set(modelo, pedido);
            aguardar(pedido);
        };
    }

    for (const botao of all("[data-visto]")) {
        botao.onclick = async () => {
            const cartao = botao.closest(".monAviso");
            const id = cartao.dataset.ficha;
            const erro = cartao.querySelector("[role=alert]");
            erro.textContent = "";
            botao.disabled = true;
            const body = new FormData();
            body.set("_token", $('meta[name="csrf-token"]').content);
            const mensagem = await save(botao.dataset.visto, body, false);
            if (mensagem) {
                erro.textContent = mensagem;
                botao.disabled = false;
                return;
            }
            const linha = $('.entry[data-id="' + id + '"]');
            const destino = (cartao.nextElementSibling || cartao.previousElementSibling)?.querySelector("[data-open]");
            const mudanca = cartao.querySelector("[data-ocorrencia]").dataset.ocorrencia;
            const detalhe = document.getElementById("mon-" + id).content;
            const visto = detalhe.querySelector('[data-mudanca="' + mudanca + '"] [data-lido]');
            if (visto) visto.hidden = false;
            cartao.remove();
            if (!$('.monAviso[data-ficha="' + id + '"]') && !linha.hasAttribute("data-aguardando")) {
                linha.removeAttribute("data-aviso");
                if (linha.dataset.state === "alerta") {
                    linha.dataset.state = "ativo";
                    const selo = linha.querySelector(".tag");
                    selo.style.setProperty("--c", "var(--green)");
                    selo.innerHTML = iconeEstudio("check") + "Ativo";
                }
                $('[data-filter="alerta"] span').textContent = all(".entry[data-aviso]").length;
            }
            $("#monSemAvisos").hidden = !!$(".monAviso");
            $("#monConfirmacao").textContent = "Mudança marcada como vista.";
            filter();
            (destino || (linha.hidden ? $('[data-filter="todos"]') : linha.querySelector(".open"))).focus({ preventScroll: true });
        };
    }

    function prepareMonitor(corpo, modelo, origem) {
        const pe = corpo.querySelector(".monPe");
        const formularios = [...pe.querySelectorAll("[data-update]"), ...corpo.querySelectorAll("[data-encerrar]")];
        const selecao = corpo.querySelector("[data-renovacao]");
        const erro = pe.querySelector("[role=alert]");
        const situacao = corpo.querySelector("[data-situacao]");
        const linha = modelo.previousElementSibling;
        if (situacao && linha?.dataset.state === "ativo") {
            // O último aviso pode ter sido lido desde que o servidor enviou o template.
            situacao.style.setProperty("--c", "var(--green)");
            situacao.innerHTML = iconeEstudio("check") + "Ativo";
        }
        EstudioGaveta.pe(pe);
        if (origem.dataset.ocorrencia) {
            const item = corpo.querySelector('[data-mudanca="' + origem.dataset.ocorrencia + '"]');
            item?.setAttribute("aria-current", "true");
            // A leitura mais recente também está no topo. Localize no histórico apenas avisos anteriores.
            if (item?.previousElementSibling) item.scrollIntoView({ block: "nearest" });
        }
        function selecionar() {
            if (!selecao) return;
            erro.textContent = "";
            for (const form of formularios) form.hidden = (form.dataset.update || form.dataset.encerrar) !== selecao.value;
        }
        if (selecao) selecao.onchange = selecionar;

        function aguardar({ pedido, assinatura }) {
            // Reabrir uma ficha agrupada deve manter a certidão que iniciou a requisição.
            if (selecao) {
                selecao.value = assinatura;
                selecionar();
                selecao.disabled = true;
            }
            erro.textContent = "";
            corpo.setAttribute("aria-busy", "true");
            if (mudar) mudar.inert = true;
            for (const form of formularios) form.querySelector("button").disabled = true;
            pedido.then(mensagem => {
                if (!corpo.isConnected) return;
                corpo.removeAttribute("aria-busy");
                if (selecao) selecao.disabled = false;
                if (mudar) mudar.inert = false;
                for (const form of formularios) form.querySelector("button").disabled = false;
                erro.textContent = mensagem || "";
            });
        }
        const mudar = pe.querySelector("[data-mudar-acompanhamento]");
        if (mudar) mudar.onclick = () => window.EstudioAcompanhamento.editar(mudar.dataset.mudarAcompanhamento, origem);
        if (ativos.has(modelo)) aguardar(ativos.get(modelo));
        for (const form of formularios) {
            form.onsubmit = async e => {
                e.preventDefault();
                if (ativos.has(modelo) || form.hidden) return;
                const { pergunta } = form.dataset;
                if (pergunta && (!await window.confirmarAcao(pergunta, form.innerText.trim()) || ativos.has(modelo))) return;
                const pedido = save(form.action, new FormData(form)).finally(() => ativos.delete(modelo));
                const operacao = { pedido, assinatura: form.dataset.update || form.dataset.encerrar };
                ativos.set(modelo, operacao);
                aguardar(operacao);
            };
        }
    }
    // O Início leva direto à mudança: #mudanca/{id} abre a ficha nela, como o botão do aviso.
    const mudanca = location.hash.match(/^#mudanca\/([\w-]+)$/);
    if (mudanca) document.addEventListener("DOMContentLoaded", () => {
        history.replaceState(history.state, "", location.pathname + location.search);
        $('#avisos [data-ocorrencia="' + mudanca[1] + '"]')?.click();
    }, { once: true });
    async function save(url, body, reload = true) {
        try {
            const res = await fetch(url, {
                method: "POST",
                body,
                headers: { Accept: "application/json" },
            });
            const data = await res.json();
            if (res.ok && data.success) {
                if (reload) location.reload();
                return;
            }
            return data.error || data.message || "Não foi possível salvar.";
        } catch {
            return "Não foi possível confirmar a alteração. Recarregue a página.";
        }
    }
})();
