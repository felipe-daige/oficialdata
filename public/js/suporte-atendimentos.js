(() => {
    "use strict";
    const estados = {
        em_andamento: ["Em Andamento", "neutro"],
        respondemos: ["Respondemos (Falta Você)", "atencao"],
        resolvido: ["Resolvido", "ok"],
    };
    const baseCliente = "/app/suporte/atendimentos";
    const baseAdmin = "/app/admin/atendimentos";
    const esc = v => String(v ?? "").replace(/[&<>"']/g, c => ({
        "&":"&amp;", "<":"&lt;", ">":"&gt;", '"':"&quot;", "'":"&#39;",
    })[c]);
    const status = '<div role="status"></div>';
    if (document.querySelector("[data-admin-atendimentos]")) {
        estados.em_andamento = ["Esperando Você", "atencao"];
        estados.respondemos = ["Aguardando Cliente", "neutro"];
    }
    const chip = estado => '<span class="odChip ' + estados[estado][1] + '">' + estados[estado][0] + '</span>';
    const msg = (el, texto) => { el.querySelector('[role=status]').textContent = texto; };
    async function pedir(url, dados) {
        const r = await fetch(url, {
            method: dados ? "POST" : "GET",
            cache:"no-store",
            headers: { Accept:"application/json", "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content },
            body:dados,
        });
        const json = await r.json().catch(() => null);
        if (!r.ok || !json) throw Error(Object.values(json?.errors || {}).flat()[0] || json?.message || "Não foi possível carregar. Tente novamente.");
        return json;
    }
    const anexo = '<label>Anexo <span class="suporteApoio">PDF, PNG, JPEG ou WebP até 10 MB</span>' +
        '<input class="odCampo" type="file" name="anexo" accept=".pdf,.png,.jpg,.jpeg,.webp"></label>';
    const campoMensagem = '<label>Mensagem<textarea class="odCampo" name="mensagem" maxlength="2000" required rows="4"></textarea></label>';
    function formEnviar(f, enviar) {
        f.onsubmit = async e => {
            e.preventDefault();
            if (f.dataset.enviando) return;
            f.dataset.enviando = "true";
            e.submitter.disabled = true;
            try { await enviar(new FormData(f)); }
            catch (erro) { msg(f, erro.message); }
            finally { e.submitter.disabled = false; delete f.dataset.enviando; }
        };
    }
    function conversa(caixa, item, base, atualizar, voltar) {
        caixa.onclick = null;
        caixa.innerHTML = '<div class="suporteConversa"><div class="suporteLinha suporteCabecalho">' +
            (voltar ? '<button type="button" class="odBotao" data-voltar>Voltar</button>' : "") +
            '<div><span>#' + item.id + ', enviado em ' + esc(item.data) + '</span><h3>' + esc(item.assunto) + '</h3></div>' + chip(item.status) + '</div>' +
            (item.conta ? '<div class="suporteLinha"><div>Conta<strong>' + esc(item.conta) + '</strong></div>' +
                '<div>Plano<strong>' + esc(item.plano) + '</strong></div></div>' : "") +
            (item.ficha || item.consulta ? '<div class="suporteLinha">' +
                (item.ficha ? '<a class="odBotao" href="' + esc(item.ficha) + '">Abrir Ficha da Conta</a>' : "") +
                (item.consulta_url ? '<a class="odBotao" href="' + esc(item.consulta_url) + '">Consulta #' + item.consulta + '</a>' :
                    item.consulta ? '<span>Consulta #' + item.consulta + '</span>' : "") +
                '</div>' : "") + '<div class="suporteMensagens" aria-label="Conversa">' + item.mensagens.map(m =>
                '<article class="suporteMensagem ' + (m.equipe ? "equipe" : "") + '"><div><strong>' +
                esc(m.autor ? m.autor + (m.equipe ? ", equipe OficialData" : "") : (m.equipe ? "Suporte" : document.querySelector("[data-admin-atendimentos]") ? "Cliente" : "Você")) + '</strong> <time>' + esc(m.hora) + '</time></div><p>' + esc(m.texto) + '</p>' +
                (m.anexo_url ? '<a class="odLink" href="' + esc(m.anexo_url) + '">' + esc(m.anexo_nome) + '</a>' : "") + '</article>').join("") +
            '</div>' + (item.status === "resolvido" ? "" :
                '<form class="contaForm">' + campoMensagem + anexo + '<div class="suporteAcoes"><button type="button" class="odBotao" data-resolver>Marcar Resolvido</button>' +
                '<button class="odBotao principal">Enviar Resposta</button></div>' + status + "</form>") + '</div>';
        const f = caixa.querySelector("form");
        if (voltar) caixa.querySelector("[data-voltar]").onclick = voltar;
        if (!f) return;
        const resposta = async (sufixo, d) => {
            const novo = await pedir(base + "/" + item.id + sufixo, d);
            if (caixa.isConnected && caixa.querySelector("form") === f) {
                conversa(caixa, novo, base, atualizar, voltar);
                caixa.querySelector("h3").setAttribute("tabindex", "-1");
                caixa.querySelector("h3").focus({ preventScroll:true });
            }
            atualizar?.();
        };
        formEnviar(f, d => resposta("/respostas", d));
        f.querySelector("[data-resolver]").onclick = async e => {
            const botao = e.currentTarget;
            if (f.dataset.enviando) return;
            f.dataset.enviando = "true";
            botao.disabled = true;
            try { await resposta("/resolver", new FormData()); }
            catch (erro) { msg(f, erro.message); }
            finally { botao.disabled = false; delete f.dataset.enviando; }
        };
    }
    function lista(caixa, dados, resolvidos) {
        caixa.innerHTML = '<div class="odPilulas suporteFiltros" aria-label="Mostrar Atendimentos">' +
            '<button class="odPilula" data-filtro="abertos" aria-pressed="' + !resolvidos + '">Abertos</button>' +
            '<button class="odPilula" data-filtro="resolvidos" aria-pressed="' + resolvidos + '">Resolvidos</button></div>' +
            dados.itens.map(t => '<div class="suporteLinha">' +
                (t.logo ? '<span class="odLogo"><img src="' + esc(t.logo) + '" alt="' + esc(t.orgao) + '"></span>' : "") +
                '<div><span>#' + t.id + ', enviado em ' + esc(t.data) + '</span><strong>' + esc(t.assunto) + '</strong></div>' +
                chip(t.status) + '<button type="button" class="odBotao" data-ver="' + t.id + '" aria-label="Ver Atendimento #' +
                t.id + '">Ver</button></div>').join("") +
            (dados.itens.length ? "" : '<p class="suporteVazio">Nenhum atendimento nesta vista.</p>') +
            (dados.ultima > 1 ? '<div class="suporteAcoes">' +
                (dados.pagina > 1 ? '<button class="odBotao" data-pagina="' + (dados.pagina - 1) + '">Anterior</button>' : "") +
                (dados.pagina < dados.ultima ? '<button class="odBotao" data-pagina="' + (dados.pagina + 1) + '">Próxima</button>' : "") + '</div>' : "") +
            status;
    }
    function navegador(caixa, base, abrir, aoListar = () => {}) {
        let resolvidos = false, pagina = 1, pedido = 0;
        async function carregar() {
            const n = ++pedido;
            try {
                const dados = await pedir(base + "?resolvidos=" + Number(resolvidos) + "&page=" + pagina);
                if (n !== pedido || !caixa.isConnected) return;
                lista(caixa, dados, resolvidos);
                caixa.onclick = clique;
                aoListar(dados);
            } catch (e) {
                if (n === pedido) msg(caixa, e.message);
            }
        }
        caixa.innerHTML = status;
        const clique = e => {
            const b = e.target.closest("button");
            if (!b) return;
            if (b.dataset.filtro) {
                resolvidos = b.dataset.filtro === "resolvidos";
                pagina = 1;
                carregar();
            }
            if (b.dataset.pagina) {
                pagina = Number(b.dataset.pagina);
                carregar();
            }
            if (b.dataset.ver && caixa.contains(b)) abrir(b.dataset.ver);
        };
        carregar.pronto = carregar();
        return carregar;
    }
    window.estudioSuporte = (raiz, { abas, bloco, icone, acao, atual, link }) => {
        const painel = window.EstudioGaveta;
        const origem = window.origemSuporte || "/app/investigacao/estudio";
        const abrirBotao = '<button type="button" class="odBotao principal" data-novo-atendimento>' +
            icone("suporte") + 'Abrir Atendimento</button>';
        raiz.innerHTML = abas("Suporte") + '<div class="contaGrade suporteStudio"><div>' +
            '<section class="contaBloco contaPessoa"><b>' + icone("suporte") + '</b><div><h2>Como Podemos Ajudar?</h2>' +
            'Fale pelo canal que preferir. Você pode acompanhar suas conversas aqui.</div></section>' +
            bloco("suporte", "Falar Agora", '<div id="suporteCanais"></div>') +
            bloco("list", "Seus Atendimentos", '<div id="suporteLista"></div>') + '</div><div>' +
            bloco("suporte", "Para Resolver Mais Rápido", [
                'Diga o CPF, o CNPJ ou o número da consulta.',
                'Conte o que esperava e o que apareceu.',
                'Se puder, mande um print da tela.',
            ].map((t, i) => '<div class="suporteLinha suporteDica"><b>' + (i + 1) + '</b><div>' + t + '</div></div>').join("") +
                '<div class="suporteLinha suporteApoio">Usamos o que você mandar só para responder ao seu pedido.</div>') +
            '</div></div><div class="odBarraCelular"><button type="button" class="odBotao" data-suporte-mais>Mais Ações</button>' +
            abrirBotao + '</div><dialog class="odFolha" aria-label="Mais Ações" closedby="any"><h2>Mais Ações</h2><button type="button" class="odBotao" data-suporte-fechar>Fechar</button></dialog>';
        const caixa = raiz.querySelector("#suporteLista");
        const folha = raiz.querySelector(".odFolha");
        const recarregar = navegador(caixa, baseCliente, abrir, dados => {
            const contatoEmail = link("Escrever", "mailto:" + esc(dados.email));
            const whatsapp = dados.whatsapp?.startsWith("https://") ? link("Abrir Conversa", esc(dados.whatsapp)) : "";
            raiz.querySelector("#suporteCanais").innerHTML =
                (whatsapp ? '<div class="suporteLinha"><div>WhatsApp<strong>' + esc(dados.telefone) + '</strong></div>' + whatsapp + '</div>' : "") +
                '<div class="suporteLinha"><div>E-mail<strong>' + esc(dados.email) + '</strong></div>' + contatoEmail + '</div>';
            folha.querySelectorAll("a").forEach(a => a.remove());
            folha.insertAdjacentHTML("beforeend", whatsapp + contatoEmail);
            window.dispatchEvent(new CustomEvent("estudio:suporte", { detail:dados.respondemos }));
        });
        function painelConteudo(titulo) {
            const el = document.createElement("div");
            el.className = "suportePainel";
            el.innerHTML = '<div role="status">Carregando atendimento…</div>';
            painel.abrir({ titulo, corpo:el, tamanho:"medio" });
            return el;
        }
        async function abrir(id) {
            const el = painelConteudo("Atendimento #" + id);
            try {
                const ticket = await pedir(baseCliente + "/" + id);
                if (atual() && el.isConnected) conversa(el, ticket, baseCliente, recarregar);
            } catch (erro) { msg(el, erro.message); }
        }
        function novo() {
            const el = painelConteudo("Abrir Atendimento");
            el.innerHTML = '<form class="contaForm"><label>Categoria<select class="odCampo" name="categoria" required>' +
                '<option value="duvida">Dúvida</option><option value="problema_tecnico">Problema Técnico</option>' +
                '<option value="cobranca">Cobrança</option><option value="sugestao">Sugestão</option></select></label>' +
                '<label>Assunto<input class="odCampo" name="assunto" required maxlength="150"></label>' +
                '<label>Número da Consulta<input class="odCampo" type="number" min="1" name="consulta_lote_id"></label>' +
                campoMensagem + anexo + '<button class="odBotao principal">Enviar Atendimento</button>' + status + '</form>';
            formEnviar(el.querySelector("form"), async dados => {
                dados.set('contexto', origem);
                const ticket = await pedir(baseCliente, dados);
                if (!atual() || !el.isConnected) return;
                recarregar();
                conversa(el, ticket, baseCliente, recarregar);
            });
        }
        const topo = document.querySelector("#studioActions");
        topo.innerHTML = abrirBotao;
        topo.firstChild.onclick = novo;
        raiz.addEventListener("click", e => {
            if (e.target.closest("[data-novo-atendimento]")) novo();
            if (e.target.closest("[data-suporte-mais]")) folha.showModal();
            if (e.target.closest("[data-suporte-fechar]")) folha.close();
        });
        if (/^\d+$/.test(acao || "")) abrir(acao);
        else if (acao === "abrir") novo();
    };
    function atendimentoEmGaveta(caixa, base, idInicial) {
        let carregar;
        async function abrir(id) {
            const n = await pedir(base + "/" + id).catch(erro => { msg(caixa, erro.message); });
            if (n) conversa(caixa, n, base, null, () => carregar());
        }
        carregar = navegador(caixa, base, abrir);
        if (+idInicial > 0) carregar.pronto.then(() => abrir(idInicial));
    }
    const admin = document.querySelector("[data-admin-atendimentos]");
    if (admin) {
        const dialog = admin.closest("dialog");
        const observar = new MutationObserver(() => {
            if (dialog.open) atendimentoEmGaveta(admin, baseAdmin);
        });
        observar.observe(dialog, { attributes:true, attributeFilter:["open"] });
        if (dialog.open) atendimentoEmGaveta(admin, baseAdmin);
    }
    function iniciarLegado() {
        for (const suporte of document.querySelectorAll("[data-sup-legado]:not([data-montado])")) {
            suporte.dataset.montado = "true";
            atendimentoEmGaveta(suporte, suporte.dataset.base || baseCliente, suporte.dataset.inicial);
        }
    }
    window.iniciarSuporteLegado = iniciarLegado;
    iniciarLegado();
})();
