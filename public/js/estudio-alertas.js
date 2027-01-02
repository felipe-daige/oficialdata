(() => {
    "use strict";

    const base = "/app/investigacao/estudio/alertas";
    const configuracao = document.currentScript?.dataset;
    const tribunais = configuracao?.tribunais ? JSON.parse(configuracao.tribunais) : null;
    const familias = { tudo: "Tudo", processos: "Processos", certidoes: "Certidões", monitoramento: "Monitoramento", pessoas: "Pessoas", conta: "Conta" };
    const grupos = { hoje: "Hoje", semana: "Esta Semana", mes: "Este Mês", antes: "Antes" };
    const frequencias = {
        imediato: "Na Hora", diario: "Resumo do Dia", semanal: "Resumo da Semana", desligado: "Não Avisar", personalizado: "Personalizado",
    };
    const aviso = window.avisoEstudio;
    const icone = nome => window.iconeEstudio(nome);
    const blocoIcone = nome => {
        if (nome === "processo" || nome === "certificate")
            return categoriasEstudio.icone(nome === "processo" ? "processos" : "certidoes");
        const traco = iconeEstudio.traco(nome === "trilha" ? "list" : nome);
        return `<span class="odCategoria" aria-hidden="true"><svg class="odCategoriaTraco" viewBox="0 0 24 24"><path d="${traco}"/></svg></span>`;
    };
    const desenhos = new Set(["processo", "trilha", "certificate", "olho", "wallet", "rede"]);
    const contador = total => window.dispatchEvent(new CustomEvent("estudio:alertas", { detail: total }));
    const elementos = (html) => {
        const molde = document.createElement("template");
        molde.innerHTML = html;
        return molde.content.firstElementChild;
    };

    async function pedir(caminho = "", method = "GET", dados, signal) {
        const resposta = await fetch(caminho.startsWith("/app/") ? caminho : base + caminho, {
            method, signal, cache: "no-store",
            headers: {
                Accept: "application/json", "Content-Type": "application/json",
                "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify(dados),
        });
        const json = await resposta.json().catch(() => null);
        if (!resposta.ok || resposta.redirected || !json)
            throw Object.assign(new Error(json?.message || "Não foi possível concluir. Tente de novo."), { campos: json?.errors });
        return json;
    }

    function hrefLocal(href) {
        if (typeof href !== "string" || !href) return "";
        try {
            const url = new URL(href, location.href);
            return url.origin === location.origin && /^https?:$/.test(url.protocol) && !url.pathname.startsWith("//")
                ? url.pathname + url.search + url.hash : "";
        } catch {
            return "";
        }
    }

    function logoProcesso({ tribunal }) {
        const marca = Object.hasOwn(tribunais, tribunal) ? tribunais[tribunal] : null;
        if (!marca) return blocoIcone("processo");
        const logo = elementos('<span class="odLogo" aria-hidden="true"><img alt=""></span>');
        logo.style.backgroundColor = marca.fundo;
        logo.firstElementChild.src = marca.logo;
        return logo.outerHTML;
    }

    function confirmarAcao(gaveta, total, executar, origem) {
        const corpo = elementos('<div class="passo"><p></p></div>');
        corpo.firstElementChild.textContent = total === 1
            ? "Marcar 1 alerta como visto?"
            : `Marcar ${total} alertas como vistos?`;
        const pe = elementos('<div class="alertasConfirmar"><button type="button" class="odBotao">Cancelar</button><button type="button" class="odBotao principal">Marcar Tudo como Visto</button></div>');
        pe.firstElementChild.onclick = gaveta.fechar;
        pe.lastElementChild.onclick = () => {
            gaveta.dispensar();
            executar();
        };
        gaveta.abrir({ titulo: "Marcar Tudo como Visto", selo: "aviso", corpo, pe, origem });
    }

    function configurarAvisos({ esc, origem }) {
        const gaveta = EstudioGaveta.criar();
        gaveta.el.classList.add("alertasGaveta");
        let alterado = () => false;
        let enviando = false;
        const secao = (titulo, linhas) => `<section><h3>${titulo}</h3><div class="alertasCartao">${linhas}</div></section>`;
        const linha = (svg, titulo, apoio, controle) => `<div class="alertasPreferencia">${blocoIcone(svg)}
            <div class="alertasDados"><b>${titulo}</b>${apoio ? `<span>${apoio}</span>` : ""}</div>
            <div class="alertasControle">${controle}</div></div>`;
        const campo = (nome, controle) => `${controle}<span class="alertasCampoErro" id="alertas-erro-${nome}" data-erro="${nome}" hidden></span>`;
        const chave = (nome, titulo, ligado, disponivel = true) => campo(nome, `<button type="button" role="switch" aria-label="${titulo}" aria-checked="${Boolean(ligado)}"
            aria-describedby="alertas-erro-${nome}" data-chave="${nome}" class="odChave"${disponivel ? "" : ' disabled title="Indisponível"'}></button>`);
        const frequencia = (nome, titulo, valor) => campo(nome, `<select name="${nome}" class="odCampo" aria-label="${titulo}" aria-describedby="alertas-erro-${nome}">
            ${Object.entries(frequencias).filter(([k]) => k !== "personalizado" || valor === k)
                .map(([k, rotulo]) => `<option value="${k}"${valor === k ? " selected" : ""}>${rotulo}</option>`).join("")}</select>`);
        const horario = (nome, titulo, valor, erro = nome) => `<label>${titulo}<input class="odCampo" type="time" name="${nome}"
            aria-describedby="alertas-erro-${erro}" value="${esc(valor)}"></label>`;
        const editar = (href, titulo) => `<a class="odBotao" href="${href}" aria-label="Editar ${titulo}">Editar</a>`;
        const opcoes = () => ({ titulo: "Configurar Avisos", apoio: "Alertas", selo: "aviso", origem });

        function montar(dados) {
            const { email, whatsapp, processos, monitoramento, oabs, partes, pode_editar: editavel } = dados;
            const linkCelular = '<a class="odBotao" href="/app/investigacao/estudio#conta">Confirmar Celular</a>';
            const controleWhats = whatsapp.confirmado
                ? chave("whatsapp_ligado", "WhatsApp", whatsapp.ligado, whatsapp.disponivel) : linkCelular;
            const urgentes = "Intimações, Decisões e Audiências";
            const outras = "Outras Movimentações";
            const form = elementos(`<form id="alertasPreferencias" class="passo">
                ${secao("Onde Avisar",
                    linha("email", "E-mail", esc(email.endereco), chave("email_ligado", "E-mail", email.ligado)) +
                    linha("telefone", "WhatsApp", esc(whatsapp.numero), controleWhats))}
                ${secao("O Que Avisar",
                    (processos ? linha("processo", urgentes, "", frequencia("urgentes", urgentes, processos.urgentes)) +
                        linha("trilha", outras, "", frequencia("outras", outras, processos.outras)) : "") +
                    linha("olho", "Certidões e Monitoramento", "", frequencia("frequencia_monitoramento", "Certidões e Monitoramento", monitoramento.frequencia)))}
                ${processos ? `<div class="alertasHorarios">
                    ${campo("hora", horario("hora", "Horário do Resumo", processos.hora))}
                    <fieldset><legend>Não Incomodar</legend><div class="alertasSilencio">
                        ${horario("inicio", "De", processos.silencio?.inicio, "inicio")}
                        ${horario("fim", "Até", processos.silencio?.fim, "fim")}
                        ${campo("silencio", "")}${campo("inicio", "")}${campo("fim", "")}
                    </div></fieldset>
                </div>` : ""}
                ${processos ? secao("Quem Acompanhar",
                    linha("identidade", "OABs", esc(oabs.join(", ") || "Nenhuma OAB Cadastrada"), editavel ? editar("/app/processos/studio#alertas", "OABs") : "") +
                    linha("users", "Partes Vigiadas", `${esc(partes.pessoas)} ${partes.pessoas === 1 ? "pessoa" : "pessoas"}, ${esc(partes.tribunais)} ${partes.tribunais === 1 ? "tribunal" : "tribunais"}`,
                        editavel ? editar("/app/processos/studio#alertas?aba=partes", "Partes Vigiadas") : "")) : ""}
                <p role="alert" data-erro-geral hidden></p>
            </form>`);
            const salvar = editavel && elementos(`<button class="odBotao principal grande" type="submit" form="alertasPreferencias">${icone("check")}Salvar</button>`);
            const controles = [...form.querySelectorAll(":is(button, select, input):enabled")];
            controles.forEach(controle => { controle.disabled = !editavel; });
            function valores() {
                const dados = Object.fromEntries(new FormData(form));
                for (const botao of form.querySelectorAll("[data-chave]"))
                    dados[botao.dataset.chave] = botao.getAttribute("aria-checked") === "true";
                if (processos) {
                    const { inicio, fim } = dados;
                    delete dados.inicio;
                    delete dados.fim;
                    dados.silencio = inicio || fim ? { inicio, fim } : null;
                }
                return dados;
            }
            const inicial = valores();
            const mudancas = () => Object.fromEntries(Object.entries(valores()).filter(([k, v]) =>
                v !== "personalizado" && JSON.stringify(v) !== JSON.stringify(inicial[k])));
            alterado = () => Object.keys(mudancas()).length > 0;
            form.onclick = e => {
                const controle = e.target.closest("[data-chave]");
                if (!controle) return;
                const ligou = controle.getAttribute("aria-checked") !== "true";
                controle.setAttribute("aria-checked", ligou);
                if (ligou) movimentoEstudio.acender(controle);
            };
            const geral = form.querySelector("[data-erro-geral]");
            function erros(campos = {}) {
                for (const saida of form.querySelectorAll("[data-erro]")) {
                    const nome = saida.dataset.erro;
                    const entrada = campos[nome] || campos["silencio." + nome];
                    saida.textContent = Array.isArray(entrada) ? entrada[0] : entrada || "";
                    saida.hidden = !entrada;
                    const controle = form.querySelector(`[name="${nome}"], [data-chave="${nome}"]`);
                    if (entrada) controle?.setAttribute("aria-invalid", "true");
                    else controle?.removeAttribute("aria-invalid");
                }
            }
            form.onsubmit = async e => {
                e.preventDefault();
                if (!editavel || enviando) return;
                const dados = mudancas();
                geral.hidden = true;
                erros();
                if (dados.silencio && (!dados.silencio.inicio || !dados.silencio.fim)) {
                    erros({ [dados.silencio.inicio ? "fim" : "inicio"]: "Informe os dois horários de Não Incomodar." });
                    form.querySelector('[aria-invalid="true"]').focus();
                    return;
                }
                if (!Object.keys(dados).length) return gaveta.fechar();
                enviando = true;
                salvar.textContent = "Salvando…";
                form.setAttribute("aria-busy", "true");
                controles.forEach(controle => { controle.disabled = true; });
                salvar.disabled = true;
                try {
                    await pedir("/avisos", "PUT", dados);
                    if (gaveta.vigente(form)) {
                        alterado = () => false;
                        gaveta.dispensar();
                    }
                    aviso("Avisos Salvos");
                } catch (erro) {
                    if (!gaveta.vigente(form)) {
                        aviso(erro.message, { estado: "falhou" });
                        return;
                    }
                    erros(erro.campos);
                    geral.textContent = erro.campos ? "Confira os campos indicados." : erro.message;
                    geral.hidden = false;
                    controles.forEach(controle => { controle.disabled = false; });
                    form.querySelector('[aria-invalid="true"]')?.focus();
                } finally {
                    enviando = false;
                    form.removeAttribute("aria-busy");
                    salvar.disabled = false;
                    salvar.innerHTML = icone("check") + "Salvar";
                }
            };
            gaveta.abrir({ ...opcoes(), corpo: form, pe: salvar || null });
        }

        async function abrir() {
            if (enviando) return;
            const espera = gaveta.esperar({ ...opcoes(), nome: "Configurar Avisos" });
            try {
                const dados = await pedir("/avisos");
                if (gaveta.vigente(espera)) montar(dados);
            } catch (erro) {
                gaveta.falhar(espera, erro.message, abrir);
            }
        }

        gaveta.el.addEventListener("gaveta:fechada", () => {
            if (alterado() && !enviando) aviso("Alterações de Avisos Não Salvas");
            alterado = () => false;
            if (location.hash === "#alertas/avisos") history.replaceState(history.state, "", "#alertas");
        });
        return { ...gaveta, carregar: abrir };
    }

    window.estudioAlertas = (el, { esc, setHeader }) => {
        setHeader("Alertas", { pageTitle: false, actions: `
            <button type="button" class="odBotao" id="alertasConfigurar" aria-label="Configurar Avisos">${icone("bell")}<span>Configurar Avisos</span></button>
            <button type="button" class="odBotao" id="alertasTodos" aria-label="Marcar Tudo como Visto" disabled>${icone("check")}<span>Marcar Tudo como Visto</span></button>` });
        el.innerHTML = `<div class="alertasPagina"><h1>Alertas</h1>
            <div class="alertasFiltros">
                <div class="odPilulas alertasPilulas" role="group" aria-label="Família de Alerta"></div>
                <label class="search alertasBusca"><span data-icon="busca">${icone("busca")}</span><input type="search" maxlength="200" placeholder="Buscar Alertas" aria-label="Buscar Alertas"></label>
            </div>
            <div class="alertasLista"></div>
        </div>`;
        el.scrollTop = 0;
        const raiz = el.firstElementChild;
        const lista = raiz.querySelector(".alertasLista");
        const pilulas = raiz.querySelector(".alertasPilulas");
        const busca = raiz.querySelector("input");
        const configurar = document.getElementById("alertasConfigurar");
        const todos = document.getElementById("alertasTodos");
        const avisos = configurarAvisos({ esc, origem: configurar });
        const confirmacao = EstudioGaveta.criar();
        confirmacao.el.classList.add("alertasGaveta");

        let familia = "tudo", q = "", pagina = 1, dados, pendente = false, carregando = false;
        let leitura, atraso, ativo = true;

        function atualizarPilulas(contagens = {}) {
            const foco = pilulas.contains(document.activeElement) ? document.activeElement.dataset.familia : null;
            pilulas.innerHTML = Object.entries(familias).filter(([k]) => k === "tudo" || contagens[k] > 0)
                .map(([k, titulo]) => `<button type="button" class="odPilula" data-familia="${k}" aria-pressed="${familia === k}">${titulo} <span>${Number(contagens[k]) || 0}</span></button>`)
                .join("");
            if (foco) pilulas.querySelector(`[data-familia="${foco}"]`)?.focus({ preventScroll: true });
        }

        function linha(row) {
            const titulo = esc(row.titulo);
            const href = hrefLocal(row.acao?.href);
            const id = row.acao?.processo;
            const processo = tribunais && window.processoGaveta?.abrirProcesso && Number.isSafeInteger(id) && id > 0 ? id : null;
            const rotulo = processo ? "Ver Processo" : esc(row.acao?.rotulo);
            const dialogo = processo ? ` data-alerta-processo="${processo}" aria-haspopup="dialog"`
                : row.acao?.consulta ? ` data-renovar="${Number(row.id)}" aria-haspopup="dialog"` : "";
            const conteudo = `${blocoIcone(desenhos.has(row.icone) ? row.icone : "olho")}
                <div class="alertasDados"><b>${titulo}</b>${row.apoio ? `<span>${esc(row.apoio)}</span>` : ""}</div>
                ${row.novo ? '<span class="odChip atencao">Novo</span>' : ""}
                ${href ? `<span class="odBotao alertasAcao" aria-hidden="true">${rotulo}</span>` : ""}`;
            return `<li class="alertasLinha">
                ${href ? `<a class="alertasDadosLinha" href="${esc(href)}"${dialogo} aria-label="${rotulo}: ${titulo}">${conteudo}</a>` : `<div class="alertasDadosLinha">${conteudo}</div>`}
                <button type="button" class="odBotao icone alertasVisto" aria-label="Marcar como Visto: ${titulo}" data-visto="${Number(row.id)}"${pendente ? " disabled" : ""}>${icone("check")}</button>
            </li>`;
        }
        function desenhar() {
            if (!dados) return;
            atualizarPilulas(dados.contagens);
            todos.disabled = carregando || pendente || dados.total < 1;
            const gruposHtml = Object.entries(grupos).map(([chave, titulo]) => {
                const itens = dados.rows.filter(row => row.grupo === chave);
                return itens.length ? `<section><h2>${titulo}</h2><ul class="alertasCartao">${itens.map(linha).join("")}</ul></section>` : "";
            }).join("");
            lista.innerHTML = gruposHtml ? gruposHtml + paginacaoEstudio(dados.page, dados.pages) : vazioEstudio({
                icone: "tarefa", titulo: "Nenhum Alerta", frase: q ? "Nenhum alerta corresponde à busca." : "",
            });
        }
        const { barra, caixa, repetir } = esqueletoEstudio;
        const esqueleto = () => `<section aria-hidden="true"><h2>${barra(64)}</h2><div class="alertasCartao">${repetir(4, i => `<div class="alertasLinha es-linha">
            <div class="alertasDadosLinha">${caixa(40, 38, 11)}<div class="alertasDados"><b>${barra([168, 210, 146, 188][i])}</b><span>${barra([116, 98, 132, 104][i])}</span></div>
                <span class="odChip neutro">${barra(34)}</span><span class="odBotao alertasAcao">${barra(72)}</span></div>${caixa(44, 44, "50%")}</div>`)}</div></section>`;

        function interromper() {
            leitura?.abort();
            clearTimeout(atraso);
        }
        function carregar() {
            interromper();
            if (pendente) return;
            const consulta = leitura = new AbortController();
            const atual = () => ativo && consulta === leitura && !consulta.signal.aborted;
            carregando = true;
            todos.disabled = true;
            lista.querySelectorAll("[data-visto]").forEach(botao => { botao.disabled = true; });
            const params = new URLSearchParams({ familia: familia === "tudo" ? "" : familia, q, pagina });
            return esqueletoEstudio.aguardar(lista, pedir("?" + params, "GET", undefined, consulta.signal), {
                nome: "Alertas", atual, desenhar: esqueleto,
                pronto(resposta) {
                    if (!q) contador(resposta.contagens.tudo);
                    if (familia !== "tudo" && !resposta.contagens[familia]) {
                        familia = "tudo";
                        pagina = 1;
                        atualizarPilulas(resposta.contagens);
                        void carregar();
                        return;
                    }
                    if (pagina > Math.max(1, resposta.pages)) {
                        pagina = Math.max(1, resposta.pages);
                        void carregar();
                        return;
                    }
                    carregando = false;
                    dados = resposta;
                    desenhar();
                },
                erro() {
                    carregando = false;
                    dados = null;
                    lista.innerHTML = vazioEstudio({ icone: "falha", titulo: "Não Foi Possível Carregar os Alertas",
                        botao: '<button type="button" class="odBotao principal" data-tentar>Tentar de Novo</button>' });
                },
            });
        }

        async function alterar(caminho, corpo, origem) {
            if (pendente) return;
            const anterior = dados;
            const filtros = JSON.stringify([familia, q, pagina]);
            const corresponde = () => filtros === JSON.stringify([familia, q, pagina]);
            const tinhaBusca = Boolean(corpo.q);
            interromper();
            pendente = true;
            const ids = new Set(corpo.ids);
            const podeDesfazer = caminho === "/vistos";
            const focoVisivel = origem?.matches(":focus-visible");
            if (podeDesfazer && anterior && (!corpo.tudo || (corpo.familia || "tudo") === familia && corpo.q === q)) {
                const rows = corpo.tudo ? [] : anterior.rows.filter(row => !ids.has(row.id));
                dados = { ...anterior, rows, total: corpo.tudo ? 0 : anterior.total - (anterior.rows.length - rows.length) };
                desenhar();
                if (focoVisivel) busca.focus({ preventScroll: true });
            }
            try {
                let resposta;
                let alterados = [];
                if (podeDesfazer) {
                    resposta = await pedir(caminho, "POST", corpo);
                    alterados = resposta.ids;
                } else {
                    const ids = [...corpo.ids];
                    while (ids.length) {
                        resposta = await pedir(caminho, "POST", { ids: ids.splice(0, 1000) });
                        alterados.push(...resposta.ids);
                    }
                }
                if (tinhaBusca) {
                    const geral = await pedir().catch(() => null);
                    if (geral) contador(geral.contagens.tudo);
                } else contador(resposta.contagens.tudo);
                const restaurar = () => alterar("/desfazer", { ids: alterados });
                if (alterados.length) aviso(podeDesfazer ? "Alertas Marcados como Vistos" : "Alertas Restaurados",
                    { desfazer: podeDesfazer ? restaurar : undefined });
            } catch (erro) {
                if (ativo && corresponde() && podeDesfazer) {
                    dados = anterior;
                    pendente = carregando = false;
                    desenhar();
                }
                aviso(erro.message, { estado: "falhou", tentar: () => alterar(caminho, corpo) });
            } finally {
                pendente = false;
            }
            if (ativo) carregar();
            else window.dispatchEvent(new Event("estudio:alertas-recarregar"));
        }

        configurar.onclick = () => { location.hash = "#alertas/avisos"; };
        todos.onclick = () => {
            const corpo = { tudo: true, familia: familia === "tudo" ? "" : familia, q };
            confirmarAcao(confirmacao, dados.total, () => alterar("/vistos", corpo), todos);
        };
        raiz.onclick = e => {
            const processo = e.target.closest("[data-alerta-processo]");
            if (processo && !e.defaultPrevented && e.button === 0 && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey) {
                e.preventDefault();
                const ids = [...new Set([...lista.querySelectorAll("[data-alerta-processo]")]
                    .map(link => Number(link.dataset.alertaProcesso)))];
                window.processoGaveta.abrirProcesso({
                    ids, id: Number(processo.dataset.alertaProcesso), origem: processo,
                    ler: (id, sinal) => pedir(`/app/processos/studio/${id}/gaveta`, "GET", undefined, sinal),
                    logo: logoProcesso,
                    tarefa: "tarefaProcesso" in configuracao && window.tarefaEstudio
                        ? (valores, item) => window.tarefaEstudio({
                            ...valores, ligados: [{ tipo: "processo", id: item.carteira.id }],
                        }) : undefined,
                    aoMudar: () => { if (ativo) carregar(); },
                });
                return;
            }
            const filtro = e.target.closest("[data-familia]");
            const visto = e.target.closest("[data-visto]");
            if (filtro && filtro.dataset.familia !== familia) {
                familia = filtro.dataset.familia;
                pagina = 1;
                atualizarPilulas(dados?.contagens);
                carregar();
            }
            const renovar = e.target.closest("[data-renovar]");
            const alvos = window.estudioAcervo?.alvos;
            // A gaveta mostra o preço e pede a confirmação. Nada é consultado neste clique.
            if (renovar && alvos && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
                e.preventDefault();
                const { consulta } = dados.rows.find(row => row.id === Number(renovar.dataset.renovar)).acao;
                alvos.consultarPessoa({ ...consulta, origem: renovar });
            }
            if (visto) alterar("/vistos", { ids: [Number(visto.dataset.visto)] }, visto);
            if (e.target.closest("[data-tentar]")) carregar();
        };
        raiz.addEventListener("paginar", e => {
            pagina = e.detail;
            carregar();
        });
        busca.oninput = () => {
            q = busca.value.trim();
            pagina = 1;
            interromper();
            todos.disabled = true;
            lista.querySelectorAll("[data-visto]").forEach(botao => { botao.disabled = true; });
            atraso = setTimeout(carregar, 200);
        };
        atualizarPilulas();
        void carregar();
        window.addEventListener("estudio:alertas-recarregar", carregar);
        return {
            sincronizar() {
                if (location.hash === "#alertas/avisos") {
                    if (!avisos.el.open) avisos.carregar();
                } else avisos.dispensar();
            },
            sair() {
                ativo = false;
                interromper();
                window.removeEventListener("estudio:alertas-recarregar", carregar);
                for (const painel of [avisos, confirmacao]) {
                    painel.dispensar();
                    painel.el.remove();
                }
            },
        };
    };
})();
