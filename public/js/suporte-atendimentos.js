(() => {
    "use strict";
    const baseCliente = "/app/suporte/atendimentos";
    const baseAdmin = "/app/admin/atendimentos";
    const equipe = !!document.querySelector("[data-admin-atendimentos]");
    // O Admin, o Suporte antigo e o portal da API usam este arquivo sem as peças do Estúdio.
    const simples = equipe || !window.vazioEstudio;
    const esc = v => String(v ?? "").replace(/[&<>"']/g, c => ({
        "&":"&amp;", "<":"&lt;", ">":"&gt;", '"':"&quot;", "'":"&#39;",
    })[c]);
    // O admin não carrega os ícones do Estúdio; estes são os do atendimento.
    const tracos = {
        balao: "M20.5 11.8a8.5 8.5 0 0 1-12.6 7.4L3.5 20.5l1.3-4.3A8.5 8.5 0 1 1 20.5 11.8Z",
        clipe: "m21.4 11.6-9.2 9.2a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5",
        check: "m5 12 5 5L20 7",
        relogio: "M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0M12 6v6l4 2",
        doc: "M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5",
        seta: "m9 18 6-6-6-6",
        x: "M18 6 6 18M6 6l12 12",
    };
    const ico = nome => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + tracos[nome] + '"/></svg>';
    const estados = equipe ? {
        em_andamento: ["Esperando Você", "atencao", "relogio"],
        respondemos: ["Respondemos, Falta o Cliente", "neutro", "balao"],
        resolvido: ["Resolvido", "ok", "check"],
    } : {
        em_andamento: ["Em Andamento", "neutro", "relogio"],
        respondemos: ["Respondemos, Falta Você", "atencao", "balao"],
        resolvido: ["Resolvido", "ok", "check"],
    };
    const chip = estado => '<span class="odChip ' + estados[estado][1] + '">' + ico(estados[estado][2]) + estados[estado][0] + '</span>';
    const status = '<div role="status"></div>';
    const msg = (el, texto) => { const alvo = el.querySelector('[role=status]'); if (alvo) alvo.textContent = texto; };
    function no(html) {
        const molde = document.createElement("template");
        molde.innerHTML = html;
        return molde.content.firstElementChild;
    }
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
    const campoAnexo = '<div class="suporteAnexo"><input type="file" name="anexo" hidden accept=".pdf,.png,.jpg,.jpeg,.webp">' +
        '<button type="button" class="odBotao" data-anexar title="PDF, PNG, JPEG ou WebP até 10 MB">' + ico("clipe") + 'Anexar Arquivo</button>' +
        '<span class="suporteArquivo" hidden><span></span><button type="button" class="odBotao icone" data-tirar aria-label="Tirar Arquivo">' + ico("x") + '</button></span></div>';
    function ligarAnexo(raiz) {
        const input = raiz.querySelector("input[type=file]");
        const nome = raiz.querySelector(".suporteArquivo");
        const mostrar = () => {
            nome.hidden = !input.files.length;
            nome.firstChild.textContent = input.files[0]?.name || "";
        };
        input.onchange = mostrar;
        raiz.querySelector("[data-anexar]").onclick = () => input.click();
        raiz.querySelector("[data-tirar]").onclick = () => { input.value = ""; mostrar(); };
    }
    function formEnviar(f, aviso, enviar) {
        f.onsubmit = async e => {
            e.preventDefault();
            if (f.dataset.enviando) return;
            f.dataset.enviando = "true";
            const botao = e.submitter;
            if (botao) botao.disabled = true;
            try { await enviar(new FormData(f)); }
            catch (erro) { msg(aviso, erro.message); }
            finally { if (botao) botao.disabled = false; delete f.dataset.enviando; }
        };
    }
    // Onde a tela aparece: a gaveta (Estúdio e admin) ou a própria caixa (tela antiga e portal da API).
    const naGaveta = {
        mostrar: tela => window.EstudioGaveta.abrir({ ...tela, selo: no(ico("balao")), tamanho: "medio" }),
        titulo: texto => { window.EstudioGaveta.el.querySelector(".gt h2").textContent = texto; },
    };
    const naCaixa = caixa => ({
        mostrar({ titulo, apoio, corpo, pe, voltar }) {
            const topo = no('<div class="suporteLinha">' + (voltar ? '<button type="button" class="odBotao">Voltar</button>' : "") +
                '<div><span>' + esc(apoio) + '</span><h3>' + esc(titulo) + '</h3></div></div>');
            if (voltar) topo.querySelector("button").onclick = voltar;
            caixa.onclick = null;
            caixa.replaceChildren(topo, corpo, ...(pe ? [pe] : []));
        },
        titulo() {},
    });
    function conversa(tela, item, base, opcoes = {}) {
        const cabeca = equipe
            ? '<div class="suporteDados"><div><span>Conta</span><strong>' + esc(item.conta) + '</strong></div><div><span>Plano</span><strong>' + esc(item.plano) + '</strong></div></div>' +
                '<div class="suporteEstado">' + chip(item.status) +
                (item.ficha ? '<a class="odLink" href="' + esc(item.ficha) + '">Abrir Ficha da Conta' + ico("seta") + '</a>' : "") +
                (item.consulta_url ? '<a class="odLink" href="' + esc(item.consulta_url) + '">Ver a Consulta nº ' + Number(item.consulta).toLocaleString("pt-BR") + ico("seta") + '</a>' : "") + '</div>'
            : '<div class="suporteEstado">' + chip(item.status) + '<span>Assunto: ' + esc(item.tipo) + '</span>' +
                (item.consulta ? '<span>Consulta nº ' + Number(item.consulta).toLocaleString("pt-BR") + '</span>' : "") + '</div>' +
                '<p class="suporteAssunto">' + esc(item.assunto) + '</p>';
        const autor = m => m.equipe ? (equipe ? (m.autor ? m.autor + ", equipe OficialData" : "Equipe OficialData") : "Suporte OficialData")
            : (equipe ? m.autor || "Cliente" : "Você");
        const corpo = no('<div class="suportePainel suporteConversa">' + cabeca + '<div class="suporteMensagens" aria-label="Conversa">' +
            item.mensagens.map(m => '<article class="suporteBalao ' + (m.equipe ? "equipe" : "") + '"><span><b>' + esc(autor(m)) + '</b>, ' + esc(m.hora) + '</span>' +
                '<p>' + esc(m.texto) + '</p>' +
                (m.anexo_url ? '<a class="odLink" href="' + esc(m.anexo_url) + '">' + ico("clipe") + esc(m.anexo_nome) + '</a>' : "") + '</article>').join("") +
            '</div></div>');
        let pe;
        if (item.status === "resolvido") {
            pe = no('<div class="suportePe"><strong>Resolvido' + (item.resolvido_por ? ' por ' + esc(item.resolvido_por) : "") +
                (item.resolvido_em ? ', ' + esc(item.resolvido_em) : "") + '</strong><span>' +
                (equipe ? "A conversa fica guardada. Se o cliente precisar de novo, abre outro atendimento."
                    : "A conversa fica guardada. Se precisar de novo, abra outro atendimento.") + '</span></div>');
        } else if (opcoes.enviado) {
            pe = no('<div class="suportePe"><span class="odChip ok">' + ico("check") + 'Resposta Enviada</span>' +
                '<span>O cliente recebeu por e-mail. Saiu de Precisa de Você até ele responder.</span></div>');
        } else {
            pe = no('<form class="suportePe"><textarea class="odCampo" name="mensagem" maxlength="2000" required rows="3" aria-label="Sua Resposta" placeholder="' +
                (equipe ? "Escreva a resposta ao cliente" : "Escreva aqui") + '"></textarea>' + campoAnexo +
                '<div class="suporteBotoes"><button type="button" class="odBotao" data-resolver>' + ico("check") + (equipe ? "Marcar como Resolvido" : "Marcar Resolvido") + '</button>' +
                '<button class="odBotao principal">Responder</button></div>' +
                (equipe ? '<span>O cliente recebe a resposta por e-mail e vê a conversa em Suporte.</span>' : "") + status + '</form>');
            ligarAnexo(pe);
            const resposta = async (sufixo, dados) => {
                const novo = await pedir(base + "/" + item.id + sufixo, dados);
                opcoes.mudou?.();
                if (corpo.isConnected) conversa(tela, novo, base, { ...opcoes, enviado: equipe && sufixo === "/respostas" });
            };
            formEnviar(pe, pe, dados => resposta("/respostas", dados));
            pe.querySelector("[data-resolver]").onclick = async e => {
                const botao = e.currentTarget;
                if (pe.dataset.enviando) return;
                pe.dataset.enviando = "true";
                botao.disabled = true;
                try { await resposta("/resolver", new FormData()); }
                catch (erro) { msg(pe, erro.message); }
                finally { botao.disabled = false; delete pe.dataset.enviando; }
            };
        }
        tela.mostrar({
            titulo: equipe ? item.assunto : "Atendimento #" + item.id,
            apoio: equipe ? "Atendimento nº " + item.id + ", aberto " + item.aberto : "",
            corpo, pe, voltar: opcoes.voltar,
        });
    }
    const linha = t => equipe
        ? '<button type="button" class="suporteItem" data-ver="' + t.id + '" aria-label="Ver Atendimento #' + t.id + '"><i>' + ico("balao") + '</i>' +
            '<div><span>nº ' + t.id + ', ' + esc(t.conta) + '</span><strong>' + esc(t.assunto) + '</strong></div>' +
            (t.espera ? '<span class="odChip atencao">' + esc(t.espera) + '</span>' : chip(t.status)) + ico("seta") + '</button>'
        : '<div class="suporteItem">' +
            (t.logo ? '<span class="odLogo"><img src="' + esc(t.logo) + '" alt="' + esc(t.orgao) + '"></span>' : '<i>' + ico("doc") + '</i>') +
            '<div><span>#' + t.id + ', enviado em ' + esc(t.data) + '</span><strong>' + esc(t.assunto) + '</strong></div>' +
            chip(t.status) + '<button type="button" class="odBotao" data-ver="' + t.id + '" aria-label="Ver Atendimento #' + t.id + '">Ver</button></div>';
    // Lista paginada; "filtros" é onde ficam as pílulas Abertos e Resolvidos (nulo na fila de Hoje).
    function navegador(caixa, base, abrir, { filtros = null, esperando = false, aoListar = () => {} } = {}) {
        let resolvidos = false, pagina = 1, pedido = 0;
        function pintar(dados) {
            if (filtros) {
                filtros.innerHTML = [["Abertos", false], ["Resolvidos", true]].map(([nome, valor]) =>
                    '<button type="button" class="odPilula" data-filtro="' + nome.toLowerCase() + '" aria-pressed="' + (valor === resolvidos) + '">' + nome + '</button>').join("");
            }
            caixa.innerHTML = dados.itens.map(linha).join("") +
                (dados.itens.length ? "" : simples ? '<p class="suporteVazio">Nenhum atendimento nesta vista.</p>' :
                    vazioEstudio(resolvidos ? {
                        icone: "busca", titulo: "Nenhum Atendimento Resolvido", frase: "Veja os atendimentos em aberto.",
                        botao: '<button type="button" class="odBotao" data-filtro="abertos">Limpar Filtros</button>',
                    } : {
                        icone: "identidade", titulo: "Nenhum Atendimento Aberto", frase: "Abra um atendimento para falar com a equipe.",
                        botao: '<button type="button" class="odBotao principal" data-novo-atendimento>Abrir Atendimento</button>',
                    })) +
                (dados.ultima > 1 ? '<div class="suporteAcoes">' +
                    (dados.pagina > 1 ? '<button class="odBotao" data-pagina="' + (dados.pagina - 1) + '">Anterior</button>' : "") +
                    (dados.pagina < dados.ultima ? '<button class="odBotao" data-pagina="' + (dados.pagina + 1) + '">Próxima</button>' : "") + '</div>' : "") +
                status;
        }
        async function carregar() {
            const n = ++pedido;
            try {
                const dados = await pedir(base + "?" + (esperando ? "esperando=1" : "resolvidos=" + Number(resolvidos)) + "&page=" + pagina);
                if (n !== pedido || !caixa.isConnected) return;
                pintar(dados);
                aoListar(dados);
            } catch (e) {
                if (n !== pedido || !caixa.isConnected) return;
                if (simples) msg(caixa, e.message);
                else {
                    caixa.innerHTML = vazioEstudio({ icone: "falha", titulo: "Não Foi Possível Carregar",
                        frase: e.message, botao: '<button type="button" class="odBotao principal">Tentar de Novo</button>' });
                    caixa.querySelector("button").onclick = carregar;
                }
            }
        }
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
            if (b.dataset.ver) abrir(b.dataset.ver);
        };
        caixa.innerHTML = status;
        caixa.onclick = clique;
        if (filtros && !caixa.contains(filtros)) filtros.onclick = clique;
        carregar.pronto = carregar();
        return carregar;
    }
    window.estudioSuporte = (raiz, { abas, bloco, icone, acao, atual, link }) => {
        const painel = window.EstudioGaveta;
        const origem = window.origemSuporte || "/app/investigacao/estudio";
        const abrirBotao = '<button type="button" class="odBotao principal" data-novo-atendimento>' +
            ico("balao") + 'Abrir Atendimento</button>';
        raiz.innerHTML = abas("Suporte") + '<div class="contaGrade suporteStudio"><div>' +
            '<section class="contaBloco contaPessoa"><b>' + icone("suporte") + '</b><div><h2>Como Podemos Ajudar?</h2>' +
            'Fale pelo canal que preferir. No atendimento aberto aqui, a tela de onde você veio já vai junto.</div></section>' +
            bloco("suporte", "Falar Agora", '<div id="suporteCanais"></div>') +
            bloco("list", "Seus Atendimentos", '<div id="suporteLista"></div>', '<span class="odPilulas suporteFiltros" aria-label="Mostrar Atendimentos"></span>') + '</div><div>' +
            bloco("suporte", "Para Resolver Mais Rápido", [
                'Diga o CPF, o CNPJ ou o número da consulta.',
                'Conte o que esperava e o que apareceu.',
                'Se puder, mande um print da tela.',
            ].map((t, i) => '<div class="suporteLinha suporteDica"><b>' + (i + 1) + '</b><div>' + t + '</div></div>').join("") +
                '<div class="suporteLinha suporteApoio">Usamos o que você mandar só para responder ao seu pedido.</div>') +
            '</div></div><div class="odBarraCelular">' + abrirBotao + '</div>';
        const caixa = raiz.querySelector("#suporteLista");
        const recarregar = navegador(caixa, baseCliente, abrir, {
            filtros: raiz.querySelector(".suporteFiltros"),
            aoListar(dados) {
                const whatsapp = dados.whatsapp?.startsWith("https://") ? link("Abrir Conversa", esc(dados.whatsapp)) : "";
                raiz.querySelector("#suporteCanais").innerHTML =
                    (whatsapp ? '<div class="suporteLinha"><div>WhatsApp<strong>' + esc(dados.telefone) + '</strong></div>' + whatsapp + '</div>' : "") +
                    '<div class="suporteLinha"><div>E-mail<strong>' + esc(dados.email) + '</strong></div>' + link("Escrever", "mailto:" + esc(dados.email)) + '</div>';
                window.dispatchEvent(new CustomEvent("estudio:suporte", { detail:dados.respondemos }));
            },
        });
        function carregando(titulo) {
            const el = no('<div class="suportePainel"><div role="status">Carregando atendimento…</div></div>');
            painel.abrir({ titulo, corpo:el, selo: no(ico("balao")), tamanho:"medio" });
            return el;
        }
        async function abrir(id) {
            const el = carregando("Atendimento #" + id);
            try {
                const ticket = await pedir(baseCliente + "/" + id);
                if (atual() && el.isConnected) conversa(naGaveta, ticket, baseCliente, { mudou: recarregar });
            } catch (erro) { msg(el, erro.message); }
        }
        function novo() {
            const tipos = [["duvida", "Dúvida"], ["problema_tecnico", "Problema"], ["cobranca", "Cobrança"], ["sugestao", "Sugestão"]];
            const form = no('<form class="suportePainel" id="suporteNovo"><div class="suporteCampo">Assunto<div class="odPilulas" role="group" aria-label="Assunto">' +
                tipos.map(([valor, nome], i) => '<button type="button" class="odPilula" data-tipo="' + valor + '" aria-pressed="' + !i + '">' + nome + '</button>').join("") +
                '</div><input type="hidden" name="categoria" value="duvida"></div>' +
                '<label class="suporteCampo">Em Uma Frase<input class="odCampo" name="assunto" required maxlength="150"></label>' +
                '<label class="suporteCampo">O Que Aconteceu<textarea class="odCampo" name="mensagem" maxlength="2000" required></textarea></label>' +
                '<label class="suporteCampo">Número da Consulta, se Tiver<input class="odCampo" type="number" min="1" name="consulta_lote_id"></label>' +
                campoAnexo + '<p class="suporteAviso">' + ico("clipe") + 'Vai junto, sem você fazer nada: a tela de onde você veio e o horário.</p>' +
                status + '</form>');
            const pe = no('<div class="suporteBotoes"><button type="button" class="odBotao">Cancelar</button>' +
                '<button class="odBotao principal" form="suporteNovo">Enviar</button></div>');
            form.querySelector(".odPilulas").onclick = e => {
                const escolhida = e.target.closest("[data-tipo]");
                if (!escolhida) return;
                form.elements.categoria.value = escolhida.dataset.tipo;
                for (const b of form.querySelectorAll("[data-tipo]")) b.setAttribute("aria-pressed", String(b === escolhida));
            };
            ligarAnexo(form);
            pe.firstChild.onclick = () => painel.fechar();
            painel.abrir({ titulo: "Abrir Atendimento", corpo: form, pe, selo: no(ico("balao")), tamanho: "medio" });
            formEnviar(form, form, async dados => {
                dados.set("contexto", origem);
                const ticket = await pedir(baseCliente, dados);
                if (!atual() || !form.isConnected) return;
                recarregar();
                conversa(naGaveta, ticket, baseCliente, { mudou: recarregar });
            });
        }
        const topo = document.querySelector("#studioActions");
        topo.innerHTML = abrirBotao;
        topo.firstChild.onclick = novo;
        raiz.addEventListener("click", e => {
            if (e.target.closest("[data-novo-atendimento]")) novo();
        });
        if (/^\d+$/.test(acao || "")) abrir(acao);
        else if (acao === "abrir") novo();
    };
    // Admin, tela Hoje: a fila (ou todos) abre na gaveta; tocar abre a conversa e a seta volta.
    function gavetaDaEquipe() {
        let mudou = false;
        function limpar() {
            const url = new URL(location.href);
            url.searchParams.delete("fila");
            url.searchParams.delete("atendimento");
            history.replaceState(history.state, "", url);
        }
        window.EstudioGaveta.el.addEventListener("gaveta:fechada", () => {
            limpar();
            // A linha "N atendimentos" mudou enquanto a gaveta estava aberta.
            if (mudou) location.reload();
        });
        async function abrir(id, caixa, voltar) {
            try {
                const item = await pedir(baseAdmin + "/" + id);
                if (!caixa || caixa.isConnected) conversa(naGaveta, item, baseAdmin, { voltar, mudou: () => { mudou = true; } });
            } catch (erro) { if (caixa) msg(caixa, erro.message); else alert(erro.message); }
        }
        function lista() {
            const corpo = no('<div class="suportePainel lista"><div></div></div>');
            const pe = no('<div class="suportePe">O mais antigo fica em cima. Respondidos e resolvidos saem desta lista.</div>');
            naGaveta.mostrar({ titulo: "Atendimentos", apoio: "Precisa de Você", corpo, pe });
            navegador(corpo.lastChild, baseAdmin, id => abrir(id, corpo, lista), {
                esperando: true,
                aoListar(dados) {
                    naGaveta.titulo(dados.total
                        ? dados.total + (dados.total === 1 ? " Atendimento Esperando Resposta" : " Atendimentos Esperando Resposta")
                        : "Ninguém Esperando Resposta");
                },
            });
        }
        document.addEventListener("click", e => {
            // Linha da tela Atendimentos: vai direto para a conversa.
            const linha = e.target.closest("[data-atendimento]");
            if (linha) return abrir(linha.dataset.atendimento);
            const gatilho = e.target.closest('[data-abrir="fila-atendimentos"]');
            if (!gatilho) return;
            e.preventDefault();
            lista();
        });
        const url = new URL(location.href);
        if (url.searchParams.get("fila") === "atendimentos") lista();
        else if (/^\d+$/.test(url.searchParams.get("atendimento") || "")) abrir(url.searchParams.get("atendimento"));
    }
    if (equipe) gavetaDaEquipe();
    function iniciarLegado() {
        for (const suporte of document.querySelectorAll("[data-sup-legado]:not([data-montado])")) {
            suporte.dataset.montado = "true";
            const base = suporte.dataset.base || baseCliente;
            const tela = naCaixa(suporte);
            let filtros, lista;
            const voltar = () => listar();
            const abrir = async id => {
                try { conversa(tela, await pedir(base + "/" + id), base, { voltar }); }
                catch (erro) { msg(suporte, erro.message); }
            };
            const listar = () => {
                filtros = no('<div class="odPilulas suporteFiltros" aria-label="Mostrar Atendimentos"></div>');
                lista = document.createElement("div");
                suporte.onclick = null;
                suporte.replaceChildren(filtros, lista);
                return navegador(lista, base, abrir, { filtros });
            };
            const carregar = listar();
            if (+suporte.dataset.inicial > 0) carregar.pronto.then(() => abrir(suporte.dataset.inicial));
        }
    }
    window.iniciarSuporteLegado = iniciarLegado;
    iniciarLegado();
})();
