"use strict";

(() => {
    const gaveta = window.EstudioGaveta;
    const esc = valor => String(valor ?? "").replace(/[&<>"]/g, c => `&#${c.charCodeAt(0)};`);
    const numero = n => n.toLocaleString("pt-BR");
    const reais = n => Number(n).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const icone = chave => `<span class="fqIcone" aria-hidden="true">${iconeEstudio(chave)}</span>`;
    const selo = (estado, texto) => window.seloResultado({ estado, texto });
    const foco = el => el?.focus({ preventScroll: true });
    function bloco(classe, html = "") {
        const el = document.createElement("div");
        el.className = classe;
        el.innerHTML = html;
        return el;
    }

    function tempo(data) {
        const hoje = new Date();
        const dias = Math.round((Date.UTC(hoje.getFullYear(), hoje.getMonth(), hoje.getDate()) - Date.parse(data)) / 86400000);
        if (dias < 0) return "em " + data.split("-").reverse().join("/");
        if (!dias) return "hoje";
        if (dias < 60) return dias === 1 ? "há 1 dia" : `há ${dias} dias`;
        if (dias < 365) return `há ${Math.floor(dias / 30)} meses`;
        return dias < 730 ? "há 1 ano" : `há ${Math.floor(dias / 365)} anos`;
    }

    const envios = new Set();
    async function postar(acao, numero, dados, signal) {
        const resposta = await fetch("/app/processos/" + acao, {
            signal, method: "POST", cache: "no-store",
            headers: { Accept: "application/json", "Content-Type": "application/json",
                "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify({ numero, ...dados }),
        });
        const json = await resposta.json().catch(() => null);
        if (!resposta.ok || resposta.redirected || !json || json.ok === false)
            throw Object.assign(Error(json?.erro || Object.values(json?.errors || {}).flat()[0] || json?.message || "Não foi possível concluir. Tente de novo."), { status: resposta.status });
        return json;
    }

    function abrirLista({ titulo = "Processos", recorte = {}, buscar, logo, verConsulta, tarefa, nomes, tipo, origem, voltar, inicial }) {
        nomes ||= tipo === "PJ" ? { re: "Ré", autora: "Autora" } : { re: "Parte Ré", autora: "Parte Autora" };
        const lados = { ...nomes, sem_lado: "Lado Não Informado" };
        const opcoes = { titulo, selo: "processos", tamanho: "medio", origem, voltar };
        const cotacoes = new Map(), carteiras = new Map();
        const pedido = { ...recorte, ordem: "valor", busca: "" };
        let dados, itens, timer, leitura, detalhe, posicao, rolagem = 0, selecionado, ocupado = false;
        const corpo = bloco("pgLista fqPainel", `
            <div class="pgFiltros">
                <input type="search" class="fqFiltro" maxlength="80" aria-label="Buscar Processo" placeholder="Nome, número ou assunto">
                <div class="odPilulas" role="group" aria-label="Filtrar Processos"></div>
            </div>
            <div class="pgResumo" role="group" aria-label="Resumo"></div>
            <div class="pgAvisos"></div>
            <div class="pgAchados fqLista"></div>
            <span class="fqLeitor" role="status"></span>`);
        const campo = corpo.querySelector("input"), pilulas = corpo.querySelector(".odPilulas");
        const resumo = corpo.querySelector(".pgResumo"), achados = corpo.querySelector(".pgAchados");
        const aviso = corpo.querySelector('[role="status"]');
        const contagem = () => (dados.achados === dados.total ? "" : numero(dados.achados) + " de ")
            + numero(dados.total) + (dados.total === 1 ? " Processo" : " Processos");
        const marcas = new Map();
        function marca(item) {
            if (!marcas.has(item.fonte)) marcas.set(item.fonte, logo?.(item) || categoriasEstudio.icone("processos"));
            return marcas.get(item.fonte);
        }

        function filtros() {
            const { total, contagens: c, resumo: r, publicado } = dados;
            const opcoes = [["", "Todos", total], ["ativos", "Em Andamento", c.ativos],
                ...Object.entries(lados).map(([id, nome]) => [id, nome, c[id]]),
                ...c.tribunais.map(t => ["tribunal:" + t.nome, t.nome, t.n])];
            pilulas.innerHTML = opcoes.filter(([id, , n]) => !id || n && n < total).map(([id, nome, n]) =>
                `<button type="button" class="odPilula" data-pg-filtro="${esc(id)}">${esc(nome)} <span class="num">${numero(n)}</span></button>`).join("");
            resumo.innerHTML = [["recentes", "Com Ato em 30 Dias", r.recentes], ["parados", "Parados Há 1 Ano", r.parados],
                ["mesmo_nome", "Com o Mesmo Nome", r.mesmo_nome?.n]].filter(([, , n]) => n).map(([id, texto, n]) =>
                `<button type="button" data-pg-filtro="${id}"><b>${numero(n)}</b>${texto}</button>`).join("");
            resumo.hidden = !resumo.childElementCount;
            corpo.querySelector(".pgAvisos").innerHTML =
                ((r.recentes || r.parados) && r.detalhados < total ? `<p>Atos contados só nos ${numero(r.detalhados)} com detalhes.</p>` : "")
                + (publicado != null ? `<p>O tribunal informou ${numero(publicado)}; ${numero(total)} vieram na lista.</p>` : "");
            marcar();
        }

        function marcar() {
            const atual = pedido.tribunal ? "tribunal:" + pedido.tribunal : pedido.filtro_lado || pedido.filtro || "";
            for (const b of corpo.querySelectorAll("[data-pg-filtro]")) b.setAttribute("aria-pressed", String(b.dataset.pgFiltro === atual));
        }

        function linha(p, i) {
            const parte = p.contra ? "Contra " + p.contra : p.partes;
            const principal = p.classe || parte || p.numero || p.tribunal || "Processo";
            const apoio = [parte, p.numero].find(x => x && x !== principal);
            const situacao = p.carteira?.monitorado ? "Acompanhando" : p.ativo == null ? "" : p.ativo ? "Em Andamento" : "Encerrado";
            // No celular o valor divide a linha com o ato: o começo da frase sai.
            const ato = p.ato_em ? `<span>${situacao && situacao + ", "}último </span>ato ${tempo(p.ato_em)}` : situacao;
            return `<button type="button" class="fqLinha pgLinha" data-pg-item="${i}" aria-haspopup="dialog">
                ${marca(p)}<span class="fqTexto"><b>${esc(principal)}</b>${apoio ? `<small>${esc(apoio)}</small>` : ""}
                ${ato ? `<small class="pgSituacao">${ato}</small>` : ""}</span>
                ${p.valor ? `<b class="pgValor">${reais(p.valor)}</b>` : ""}${icone("arrow")}</button>`;
        }

        function listar() {
            const ordem = `<select aria-label="Ordenar Processos" class="pgOrdem">
                <option value="valor">Maior Valor</option><option value="ato">Ato Mais Recente</option><option value="novo">Mais Novo</option></select>`;
            const grupo = (nome, n, inicio, lista, ordenar) => lista.length ? `<section class="fqLista">
                <div class="pgFaixa"><h3>${nome} <span>${numero(n)}</span></h3>${ordenar ? ordem : ""}</div>
                <div class="fqCaixa">${lista.map((p, i) => linha(p, i + inicio)).join("")}</div></section>` : "";
            const n = dados.detalhados;
            achados.innerHTML = grupo("Com Detalhes", n, 0, itens.slice(0, n), true)
                + grupo("Só Número e Partes", dados.achados - n, n, itens.slice(n), !n)
                + (itens.length < dados.achados ? '<button type="button" class="odBotao" data-pg-mais>Ver Mais</button>' : "")
                + (!itens.length ? '<p>Nenhum Processo Encontrado</p><button type="button" class="odBotao" data-pg-limpar>Limpar Filtros</button>' : "");
            const select = achados.querySelector("select");
            if (select) select.value = pedido.ordem;
            aviso.textContent = contagem();
            gaveta.apoio(aviso.textContent);
        }

        function cancelar() {
            clearTimeout(timer);
            leitura?.abort();
            detalhe?.abort();
        }
        function mostrarLista() {
            cancelar();
            gaveta.abrir({ ...opcoes, apoio: contagem(), corpo });
            corpo.parentElement.scrollTop = rolagem;
            foco(corpo.querySelector(`[data-pg-item="${selecionado}"]`));
        }
        async function pagina(inicio, sinal, ate) {
            const resposta = await buscar({ ...pedido, inicio, ...(ate && { ate }) }, sinal);
            sinal.throwIfAborted();
            if (!resposta.itens.length && inicio < resposta.achados) throw Error("A lista mudou. Tente novamente.");
            dados = resposta;
            if (!inicio) itens = [];
            // Há tribunal que escreve tudo em maiúsculas.
            for (const item of dados.itens) for (const campo of ["classe", "assunto", "vara", "juiz", "contra", "partes"]) item[campo] &&= tituloEstudio(item[campo]);
            itens.push(...dados.itens);
        }

        async function abrir() {
            cancelar();
            const espera = gaveta.esperar({ ...opcoes, nome: "Processos" });
            leitura = new AbortController();
            const { signal } = leitura;
            try {
                // O resultado pode ter outra ordem. O servidor é quem define a posição e os vizinhos.
                await pagina(0, signal, inicial && (inicial.cnj || inicial.numero));
                const indice = inicial ? itens.findIndex(p => inicial.cnj ? p.cnj === inicial.cnj
                    : p.fonte === inicial.fonte && p.numero === inicial.numero) : -1;
                if (!gaveta.vigente(espera)) return;
                filtros();
                mostrarLista();
                listar();
                if (indice >= 0) {
                    corpo.querySelector(`[data-pg-item="${indice}"]`).scrollIntoView({ block: "nearest" });
                    abrirItem(indice);
                }
            } catch (erro) {
                if (!signal.aborted) gaveta.falhar(espera, erro.message, abrir);
            }
        }

        function refinar(atraso = 0) {
            cancelar();
            const ordenando = document.activeElement?.matches(".pgOrdem");
            corpo.parentElement.scrollTop = 0;
            marcar();
            selecionado = undefined;
            achados.setAttribute("aria-busy", "true");
            achados.innerHTML = esqueletoEstudio.naGaveta("Processos");
            const controller = leitura = new AbortController();
            timer = setTimeout(async () => {
                try {
                    await pagina(0, controller.signal);
                    if (!gaveta.vigente(corpo)) return;
                    listar();
                    if (ordenando && document.activeElement === document.body) foco(achados.querySelector("select") || campo);
                } catch (erro) {
                    if (!controller.signal.aborted && gaveta.vigente(corpo)) {
                        achados.innerHTML = `<p role="alert">${esc(erro.message)}</p><button type="button" class="odBotao">Tentar de Novo</button>`;
                        achados.querySelector("button").onclick = () => refinar();
                    }
                } finally {
                    if (!controller.signal.aborted) achados.removeAttribute("aria-busy");
                }
            }, atraso);
        }
        campo.oninput = () => {
            pedido.busca = campo.value;
            refinar(250);
        };
        corpo.onchange = e => {
            if (!e.target.matches("select")) return;
            pedido.ordem = e.target.value;
            refinar();
        };
        corpo.onclick = e => {
            const b = e.target.closest("button");
            if (!b) return;
            const d = b.dataset;
            if ("pgItem" in d) return abrirItem(Number(d.pgItem));
            if ("pgMais" in d) return carregarMais(false);
            if ("pgLimpar" in d) {
                pedido.busca = campo.value = "";
                foco(campo);
            } else if (!("pgFiltro" in d)) return;
            const filtro = b.getAttribute("aria-pressed") === "true" ? "" : d.pgFiltro || "";
            delete pedido.filtro;
            delete pedido.filtro_lado;
            delete pedido.tribunal;
            if (filtro.startsWith("tribunal:")) pedido.tribunal = filtro.slice(9);
            else if (Object.hasOwn(lados, filtro)) pedido.filtro_lado = filtro;
            else if (filtro) pedido.filtro = filtro;
            refinar();
        };

        async function carregarMais(andar) {
            if (ocupado) return;
            const i = itens.length;
            const tela = andar ? gaveta.el.querySelector(".pgDetalhe") : corpo;
            const botao = andar ? gaveta.el.querySelector('[data-pg-ir="1"]:enabled') : corpo.querySelector("[data-pg-mais]");
            tela.querySelector(".pgErro")?.remove();
            botao.setAttribute("aria-busy", "true");
            ocupado = true;
            const controller = leitura = new AbortController();
            try {
                await pagina(i, controller.signal);
                if (!gaveta.vigente(tela)) return;
                if (andar) return processo(i, 1);
                listar();
                corpo.querySelector(`[data-pg-item="${i}"]`)?.focus();
            } catch (erro) {
                if (controller.signal.aborted || !gaveta.vigente(tela)) return;
                const mensagem = bloco("pgErro", `<p role="alert">${esc(erro.message)}</p><button class="odBotao">Tentar de Novo</button>`);
                (andar ? tela : botao.parentElement).append(mensagem);
                mensagem.querySelector("button").focus();
                mensagem.querySelector("button").onclick = () => { mensagem.remove(); carregarMais(andar); };
            } finally {
                ocupado = false;
                botao.removeAttribute("aria-busy");
            }
        }

        function abrirItem(i) {
            rolagem = corpo.parentElement.scrollTop;
            selecionado = i;
            processo(i);
        }
        function andar(passo) {
            const proximo = posicao + passo;
            if (ocupado || proximo < 0 || proximo >= dados.achados) return;
            if (proximo === itens.length) return carregarMais(true);
            processo(proximo, passo);
        }

        function processo(i, passo, aviso = "") {
            cancelar();
            posicao = i;
            detalhe = new AbortController();
            const { signal } = detalhe, p = itens[i];
            p.carteira ||= carteiras.get(p.cnj);
            const titulo = p.classe || p.tribunal || "Processo";
            const setas = bloco("fqSetas pgSetas", [[-1, "Anterior"], [1, "Próximo"]].map(([dir, nome]) =>
                `<button type="button" class="fqIr" aria-label="${nome}" title="${nome}" data-pg-ir="${dir}"
                    ${i + dir < 0 || i + dir >= dados.achados ? "disabled" : ""}>${icone("arrow")}</button>`).join(""));
            const selos = (lados[p.lado] ? selo(p.lado === "re" ? "at" : p.lado === "autora" ? "achou" : "nao", lados[p.lado]) : "")
                + (p.ativo == null ? "" : selo(p.ativo ? "achou" : "nao", p.ativo ? "Em Andamento" : "Encerrado"))
                + (p.carteira?.monitorado ? selo("ok", "Acompanhando") : "");
            const frase = [p.distribuido_em && (p.ativo ? "Corre " : "Começou ") + tempo(p.distribuido_em),
                p.ato_em && "último ato " + tempo(p.ato_em)].filter(Boolean).join(", ");
            const campos = [[p.contra ? "Contra Quem" : "Partes", p.contra || p.partes], ["Assunto", p.assunto],
                ["Vara", p.vara], ["Juiz", p.juiz], ["Tribunal", p.classe && p.tribunal],
                ["Distribuição", p.distribuido_em?.split("-").reverse().join("/")]];
            const tela = bloco("pgDetalhe fqPainel", `
                <div class="pgFaixa"><div class="pgSelos">${selos}</div></div>
                ${p.valor ? `<div class="pgCausa"><b>${reais(p.valor)}</b> Valor da Causa</div>` : ""}
                ${frase ? `<p>${esc(frase[0].toUpperCase() + frase.slice(1))}.</p>` : ""}
                ${p.ato ? `<div class="pgAto"><small>Último Andamento${p.ato_em ? ", " + esc(p.ato_em.split("-").reverse().join("/")) : ""}</small>
                    <b class="${p.valor ? "" : "pgDestaque"}">${esc(p.ato)}</b></div>` : ""}
                ${!p.detalhado ? '<b class="pgFalta">Detalhes Não Consultados</b>' : ""}
                <div class="fqCaixa">
                    ${p.numero ? `<div class="pgNumero"><span class="fqTexto"><small>Número</small><b>${esc(p.numero)}</b></span>
                        <button type="button" class="odLink" aria-label="Copiar Número" data-pg-copiar>Copiar</button><span class="fqLeitor" role="status"></span></div>` : ""}
                    <dl>${campos.filter(([, v]) => v).map(([k, v]) => `<div><dt>${k}</dt><dd>${esc(v)}</dd></div>`).join("")}</dl>
                </div>
                <div class="fqCaixa pgAcoes">
                    ${tarefa ? `<button type="button" class="fqLinha" data-pg-tarefa>${icone("tarefa")}Criar Tarefa</button>` : ""}
                    ${p.url && verConsulta ? `<button type="button" class="fqLinha" data-pg-consulta>${icone("doc")}Ver Consulta</button>` : ""}
                </div>`);
            const pe = bloco("fqPe pgPe");
            pe.setAttribute("role", "status");
            function voltarLista() {
                listar();
                mostrarLista();
            }
            gaveta.abrir({ ...opcoes, titulo, apoio: `Processo ${numero(i + 1)} de ${numero(dados.achados)}`,
                corpo: tela, selo: bloco("pgMarca", marca(p)).firstElementChild, pe, voltar: voltarLista });
            const estreita = matchMedia("(max-width: 600px)");
            function posicionar() {
                if (estreita.matches) tela.querySelector(".pgFaixa").append(setas);
                else gaveta.el.querySelector('[data-a="close"]').before(setas);
            }
            posicionar();
            estreita.addEventListener("change", posicionar, { signal });
            if (passo) foco(setas.querySelector(`[data-pg-ir="${passo}"]:enabled`) || setas.querySelector(":enabled"));
            setas.onclick = e => {
                const b = e.target.closest("[data-pg-ir]");
                if (b) andar(Number(b.dataset.pgIr));
            };
            gaveta.el.addEventListener("keydown", e => {
                if (!gaveta.vigente(tela) || e.altKey || e.metaKey || e.ctrlKey) return;
                if (e.key === "ArrowRight" || e.key === "ArrowLeft") {
                    e.preventDefault();
                    andar(e.key === "ArrowRight" ? 1 : -1);
                }
            }, { signal });
            gesto(tela);
            const reabrir = () => processo(i);
            tela.onclick = async e => {
                const b = e.target.closest("button");
                if (!b) return;
                if ("pgCopiar" in b.dataset) {
                    try {
                        await navigator.clipboard.writeText(p.numero);
                        b.textContent = "Copiado";
                    } catch { b.textContent = "Falha ao Copiar"; }
                    b.nextElementSibling.textContent = b.textContent;
                } else if ("pgTarefa" in b.dataset) {
                    cancelar();
                    tarefa({ titulo: "Conferir " + (p.numero || titulo), descricao: [p.classe, p.tribunal, p.contra || p.partes].filter(Boolean).join(", "),
                        origem: b, voltar: reabrir });
                } else if ("pgConsulta" in b.dataset) {
                    cancelar();
                    verConsulta(p.url, b, reabrir, p);
                }
            };
            cobertura(p, pe, signal, reabrir, aviso);
        }

        function gesto(tela) {
            let inicio, ignorar = false;
            tela.onpointerdown = e => {
                ignorar = false;
                inicio = e.isPrimary && e.pointerType === "touch" && e.clientX >= 24 && innerWidth - e.clientX >= 24
                    && !e.target.closest("button,a") ? e : null;
            };
            tela.onpointercancel = () => { inicio = null; };
            tela.onpointerup = e => {
                if (!inicio || inicio.pointerId !== e.pointerId) return;
                const dx = e.clientX - inicio.clientX, dy = e.clientY - inicio.clientY;
                inicio = null;
                if (Math.abs(dx) > 60 && Math.abs(dx) > 1.5 * Math.abs(dy)) {
                    ignorar = true;
                    andar(dx < 0 ? 1 : -1);
                }
            };
            tela.addEventListener("click", e => {
                if (ignorar && e.detail) { e.preventDefault(); e.stopPropagation(); }
            }, true);
        }

        async function cobertura(p, pe, signal, reabrir, aviso = "") {
            const numero = p.cnj;
            const carteira = p.carteira || carteiras.get(numero);
            if (carteira?.id) {
                pe.innerHTML = `<a class="fqPrincipal" href="/app/processos/studio#trilha/${Number(carteira.id)}">Abrir Processo</a>`;
                return;
            }
            if (!numero) {
                pe.textContent = "O tribunal não informou um número CNJ válido para acompanhar.";
                return;
            }
            pe.textContent = "Verificando cobertura…";
            try {
                const q = cotacoes.get(numero) || await postar("verificar-cobertura", numero, {}, signal);
                if (signal.aborted || !gaveta.vigente(pe)) return;
                if (Number(q.processo_id) > 0) {
                    p.carteira = { id: q.processo_id, monitorado: q.ja_monitorado };
                    carteiras.set(numero, p.carteira);
                    return cobertura(p, pe, signal, reabrir);
                }
                if (q.coberto === false) {
                    cotacoes.set(numero, q);
                    pe.textContent = q.motivo || "Sem cobertura para este processo.";
                    return;
                }
                const m = q.monitoramento;
                if (!q.coberto || !m?.unidade || [m.preco, q.preco_inicial, q.preco_verificacao].some(v => !Number.isFinite(v) || v < 0))
                    throw Error("Não foi possível verificar o preço.");
                cotacoes.set(numero, q);
                const preco = reais(m.preco) + " por " + m.unidade;
                pe.innerHTML = (aviso ? `<p role="alert">${esc(aviso)}</p>` : "")
                    + `<button class="fqPrincipal" type="button">Acompanhar Processo <span class="pgPreco">${esc(preco)}</span></button>`;
                pe.querySelector("button").onclick = () => confirmar(p, q, preco, reabrir);
            } catch (erro) {
                if (signal.aborted || !gaveta.vigente(pe)) return;
                pe.innerHTML = `<p role="alert">${esc(erro.message)}</p><button type="button" class="odBotao">Tentar de Novo</button>`;
                pe.querySelector("button").onclick = () => cobertura(p, pe, signal, reabrir, aviso);
            }
        }

        function confirmar(p, q, preco, reabrir) {
            cancelar();
            const corpo = bloco("fqPainel pgConfirmar", `
                <b>${esc(p.numero)}</b><dl class="fqCaixa">
                <div><dt>Agora</dt><dd>${reais(q.preco_inicial)}</dd></div>
                <div><dt>Acompanhamento</dt><dd>${esc(preco)}</dd></div></dl>
                <p>As verificações se repetem até você pausar o acompanhamento.</p>
                <p role="alert"></p>`);
            const pe = bloco("fqPe", '<button type="button" class="fqPrincipal">Confirmar Acompanhamento</button>');
            gaveta.abrir({ ...opcoes, titulo: "Acompanhar Processo", corpo, pe, voltar: reabrir });
            const b = pe.querySelector("button");
            b.onclick = async () => {
                if (b.disabled || envios.has(p.cnj)) return;
                envios.add(p.cnj);
                b.disabled = true;
                b.setAttribute("aria-busy", "true");
                gaveta.voltarPara(null);
                try {
                    const r = await postar("monitorar", p.cnj, {
                        preco_confirmado: q.preco_verificacao, preco_monitoramento_confirmado: q.monitoramento.preco,
                    });
                    if (!r.ok || !r.processo_id) throw Error(r.erro || "Não foi possível confirmar o acompanhamento.");
                    p.carteira = { id: r.processo_id, monitorado: true };
                    carteiras.set(p.cnj, p.carteira);
                    if (gaveta.vigente(corpo)) reabrir();
                } catch (erro) {
                    if (erro.status === 409) cotacoes.delete(p.cnj);
                    if (!gaveta.vigente(corpo)) return;
                    if (erro.status === 409) return processo(posicao, 0, erro.message);
                    corpo.querySelector('[role="alert"]').textContent = erro.message;
                    b.disabled = false;
                    b.removeAttribute("aria-busy");
                    b.textContent = "Tentar de Novo";
                    gaveta.voltarPara(reabrir);
                    foco(b);
                } finally {
                    envios.delete(p.cnj);
                }
            };
        }
        gaveta.el.addEventListener("gaveta:fechada", cancelar, { once: true });
        abrir();
    }

    window.processoGaveta = { abrirLista };
})();
