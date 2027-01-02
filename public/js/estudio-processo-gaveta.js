"use strict";

(() => {
    const gaveta = window.EstudioGaveta;
    const configuracao = document.currentScript?.dataset || {};
    const esc = valor => String(valor ?? "").replace(/[&<>"]/g, c => `&#${c.charCodeAt(0)};`);
    const numero = n => n.toLocaleString("pt-BR");
    const reais = n => Number(n).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const quantidade = (n, um, varios) => numero(n) + " " + (n === 1 ? um : varios);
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
    const limiteLote = 100;
    const depositar = '<a class="fqPrincipal" href="/app/investigacao/estudio#conta/saldo/depositar">Recarregar o Saldo</a>';
    const precoConsulta = valor => valor === 0 ? "Grátis" : reais(valor);
    const urlProcesso = id => "/app/processos/studio#trilha/" + Number(id);
    const cotar = (numero, signal) => requisitar("verificar-cobertura", { numero }, signal);
    const requisitar = (acao, dados, signal) => pedir("/app/processos/" + acao, dados, signal);
    async function pedir(caminho, dados, signal) {
        const headers = { Accept: "application/json" };
        const opcoes = { signal, cache: "no-store", headers };
        if (dados) {
            headers["Content-Type"] = "application/json";
            headers["X-CSRF-TOKEN"] = document.querySelector('meta[name="csrf-token"]').content;
            opcoes.method = "POST";
            opcoes.body = JSON.stringify(dados);
        }
        const resposta = await fetch(caminho, opcoes);
        const json = await resposta.json().catch(() => null);
        if (!resposta.ok || resposta.redirected || !json || json.ok === false)
            throw Object.assign(Error(json?.erro || Object.values(json?.errors || {}).flat()[0] || json?.message || "Não foi possível concluir. Tente de novo."), { status: resposta.status });
        return json;
    }
    function aguardar(signal) {
        return new Promise(resolve => {
            const parar = () => { clearTimeout(timer); resolve(); };
            const timer = setTimeout(() => {
                signal.removeEventListener("abort", parar);
                resolve();
            }, 2000);
            signal.addEventListener("abort", parar, { once: true });
        });
    }

    function abrirLista({ titulo = "Processos", recorte = {}, buscar, logo, verConsulta, tarefa, pessoa, nomes, tipo, origem, voltar, inicial, caso, depois }) {
        const lados = nomesDosLados(nomes, tipo);
        const opcoes = { titulo, selo: "processos", tamanho: "medio", origem, voltar };
        const cotacoes = new Map();
        const escolhidos = new Set(), elegibilidade = new Map();
        const pedido = { ...recorte, ordem: "valor", busca: "" };
        let dados, itens, timer, leitura, conferencia, posicao, rolagem = 0, selecionado, ocupado = false, varios = false;
        const corpo = bloco("pgLista fqPainel", `
            <div class="pgFiltros">
                <input type="search" class="fqFiltro" maxlength="80" aria-label="Buscar Processo" placeholder="Nome, número ou assunto">
                <div class="odPilulas" role="group" aria-label="Filtrar Processos"></div>
            </div>
            <div class="pgResumo" role="group" aria-label="Resumo"></div>
            <div class="pgAvisos"></div>
            <div class="fqEscolha"></div>
            <div class="pgEscolhaAviso" role="status" hidden></div>
            <div class="pgAchados fqLista"></div>
            <span class="fqLeitor" role="status"></span>`);
        const campo = corpo.querySelector("input"), pilulas = corpo.querySelector(".odPilulas");
        const resumo = corpo.querySelector(".pgResumo"), achados = corpo.querySelector(".pgAchados");
        const escolha = corpo.querySelector(".fqEscolha"), escolhaAviso = corpo.querySelector(".pgEscolhaAviso");
        const aviso = corpo.querySelector(".fqLeitor");
        const peLista = bloco("fqPe", '<button type="button" class="fqPrincipal" disabled>Acompanhar 0</button>');
        const acompanharLista = peLista.firstElementChild;
        const contagem = () => (dados.achados === dados.total ? "" : numero(dados.achados) + " de ")
            + numero(dados.total) + (dados.total === 1 ? " Processo" : " Processos");
        const marcas = new Map();
        function marca(item) {
            if (!marcas.has(item.fonte)) marcas.set(item.fonte, logo?.(item) || categoriasEstudio.icone("processos"));
            return marcas.get(item.fonte);
        }

        const detalhe = criarDetalhe({ opcoes, lados, marca, tarefa, verConsulta, cotacoes, pessoa, tipo, caso, atualizarDepoisDaConsulta });
        const { confirmar, valores, proximoPasso } = detalhe;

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
            const motivo = varios ? motivoEscolha(p) : "";
            const situacao = p.carteira?.monitorado ? "Acompanhando" : p.ativo == null ? "" : p.ativo ? "Em Andamento" : "Encerrado";
            // No celular o valor divide a linha com o ato: o começo da frase sai.
            const ato = p.ato_em ? `<span>${situacao && situacao + ", "}último </span>ato ${tempo(p.ato_em)}` : situacao;
            return `<button type="button" class="fqLinha pgLinha" data-pg-item="${i}" ${varios
                ? `aria-pressed="${escolhidos.has(p.cnj)}" ${motivo ? `disabled title="${esc(motivo)}"` : ""}` : 'aria-haspopup="dialog"'}>
                ${marca(p)}<span class="fqTexto"><b>${esc(principal)}</b>${apoio ? `<small>${esc(apoio)}</small>` : ""}
                ${motivo || ato ? `<small class="pgSituacao">${motivo ? esc(motivo) : ato}</small>` : ""}</span>
                ${p.valor && !motivo ? `<b class="pgValor">${reais(p.valor)}</b>` : ""}<span class="odMarca" aria-hidden="true"></span>${icone("arrow")}</button>`;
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
            const inteira = itens.length === dados.total && !varios && !pedido.busca && !pedido.filtro && !pedido.filtro_lado && !pedido.tribunal;
            if (depois && inteira) achados.insertAdjacentHTML("beforeend", depois.html());
            const select = achados.querySelector("select");
            if (select) select.value = pedido.ordem;
            const candidatos = itens.filter(p => p.cnj && !p.carteira?.monitorado);
            escolha.innerHTML = varios ? '<button type="button" class="fqLink" data-fq-todos>Escolher os Listados</button>'
                + '<button type="button" class="fqLink" data-fq-varios>Cancelar</button>'
                : candidatos.length >= 2 ? '<button type="button" class="fqLink" data-fq-varios>Escolher Vários</button>' : "";
            atualizarEscolha();
        }

        function motivoEscolha(p) {
            if (!p.cnj) return "Sem Número CNJ";
            if (p.carteira?.monitorado) return "Já Acompanhado";
            return elegibilidade.get(p.cnj) ?? "Verificando Cobertura…";
        }
        function atualizarEscolha() {
            aviso.textContent = varios ? contagem() + ", " + numero(escolhidos.size) + " escolhidos" : contagem();
            if (gaveta.vigente(corpo)) gaveta.apoio(aviso.textContent);
            acompanharLista.textContent = "Acompanhar " + numero(escolhidos.size);
            acompanharLista.disabled = !escolhidos.size;
            const todos = escolha.querySelector("[data-fq-todos]");
            if (todos) todos.disabled = escolhidos.size >= limiteLote || !itens.some(p => !motivoEscolha(p) && !escolhidos.has(p.cnj));
        }
        function limparEscolha() {
            varios = false;
            escolhidos.clear();
            escolhaAviso.hidden = true;
            escolhaAviso.replaceChildren();
        }
        async function conferirListados() {
            const numeros = [...new Set(itens.filter(p => p.cnj && !p.carteira?.monitorado && !elegibilidade.has(p.cnj)).map(p => p.cnj))];
            if (!varios || !numeros.length) return;
            conferencia?.abort();
            const { signal } = conferencia = new AbortController();
            escolhaAviso.textContent = "Verificando Cobertura…";
            escolhaAviso.hidden = false;
            try {
                for (let i = 0; i < numeros.length; i += limiteLote) {
                    const texto = numeros.slice(i, i + limiteLote).join("\n");
                    const r = await requisitar("lote-cnj/conferir", { texto }, signal);
                    signal.throwIfAborted();
                    if (!gaveta.vigente(corpo)) return;
                    for (const p of r.itens) {
                        elegibilidade.set(p.numero, ["buscar", "religar"].includes(p.grupo) ? ""
                            : p.grupo === "monitorado" ? "Já Acompanhado" : p.grupo === "invalido" ? "CNJ Inválido" : "Sem Cobertura");
                    }
                }
                const tinhaFoco = document.activeElement?.closest("[data-pg-item], [data-fq-varios], [data-fq-todos]");
                const item = tinhaFoco?.dataset.pgItem;
                listar();
                if (tinhaFoco) foco((item != null && achados.querySelector(`[data-pg-item="${item}"]:enabled`))
                    || escolha.querySelector("[data-fq-varios]"));
                escolhaAviso.hidden = true;
                escolhaAviso.replaceChildren();
            } catch (erro) {
                if (signal.aborted || !gaveta.vigente(corpo)) return;
                listar();
                escolhaAviso.innerHTML = `<p>${esc(erro.message)}</p><button type="button" class="fqLink">Tentar de Novo</button>`;
                escolhaAviso.querySelector("button").onclick = conferirListados;
            }
        }
        function modoEscolha(ativo) {
            conferencia?.abort();
            limparEscolha();
            varios = ativo;
            listar();
            gaveta.pe(varios ? peLista : null);
            foco(escolha.querySelector("[data-fq-varios]"));
            conferirListados();
        }

        function cancelar() {
            clearTimeout(timer);
            leitura?.abort();
            detalhe.cancelar();
            conferencia?.abort();
        }
        function mostrarLista() {
            cancelar();
            gaveta.abrir({ ...opcoes, apoio: contagem(), corpo, pe: varios ? peLista : null });
            corpo.parentElement.scrollTop = rolagem;
            foco(corpo.querySelector(`[data-pg-item="${selecionado}"]`));
            atualizarEscolha();
            conferirListados();
        }
        async function pagina(inicio, sinal, ate) {
            const resposta = await buscar({ ...pedido, inicio, ...(ate && { ate }) }, sinal);
            sinal.throwIfAborted();
            if (!resposta.itens.length && inicio < resposta.achados) throw Error("A lista mudou. Tente novamente.");
            dados = resposta;
            if (!inicio) itens = [];
            itens.push(...dados.itens.map(formatarItem));
        }
        async function atualizarLista(signal, ate) {
            const tamanho = itens.length;
            const id = itens[selecionado]?.id;
            const ultimo = itens.at(-1);
            await pagina(0, signal, ate || ultimo?.cnj || ultimo?.numero);
            while (itens.length < Math.min(tamanho, dados.achados)) await pagina(itens.length, signal);
            selecionado = itens.findIndex(p => p.id === id);
            filtros();
            listar();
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
            limparEscolha();
            escolha.replaceChildren();
            gaveta.pe(null);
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
            if ("fqVarios" in d) return modoEscolha(!varios);
            if ("fqFalta" in d) {
                rolagem = corpo.parentElement.scrollTop;
                selecionado = undefined;
                cancelar();
                return depois.tocar(b, mostrarLista);
            }
            if ("fqTodos" in d) {
                const marcas = [];
                for (const linha of achados.querySelectorAll('[data-pg-item][aria-pressed="false"]:enabled')) {
                    if (escolhidos.size >= limiteLote) break;
                    escolhidos.add(itens[linha.dataset.pgItem].cnj);
                    linha.setAttribute("aria-pressed", "true");
                    marcas.push(linha.querySelector(".odMarca"));
                }
                movimentoEstudio.onda(marcas);
                atualizarEscolha();
                if (b.disabled) foco(acompanharLista);
                return;
            }
            if ("pgItem" in d) {
                if (!varios) return abrirItem(Number(d.pgItem));
                const cnj = itens[d.pgItem].cnj;
                if (b.disabled) return;
                if (!escolhidos.delete(cnj)) {
                    if (escolhidos.size >= limiteLote) {
                        escolhaAviso.textContent = `Escolha até ${limiteLote} processos por vez.`;
                        escolhaAviso.hidden = false;
                        return;
                    }
                    escolhidos.add(cnj);
                    movimentoEstudio.voar(b, acompanharLista);
                }
                b.setAttribute("aria-pressed", String(escolhidos.has(cnj)));
                return atualizarEscolha();
            }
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
                conferirListados();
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

        function processo(i, passo, aviso = "", p = itens[i]) {
            cancelar();
            posicao = i;
            detalhe.processo(p, { i, total: dados.achados, andar, passo }, () => {
                listar();
                mostrarLista();
            }, aviso);
        }

        async function atualizarDepoisDaConsulta(p, signal, espera) {
            await atualizarLista(signal, p.cnj);
            const i = itens.findIndex(item => item.cnj === p.cnj);
            let item = itens[i];
            if (!item) {
                // A leitura pode tirar o item do filtro atual. Abra-o preservando a lista filtrada.
                const r = await buscar({ ...recorte, ordem: pedido.ordem, inicio: 0, ate: p.cnj }, signal);
                item = r.itens.find(item => item.cnj === p.cnj);
                if (!item) throw Error("Processo não encontrado na lista.");
                formatarItem(item);
            }
            if (!gaveta.vigente(espera) || signal.aborted) return;
            if (i >= 0) selecionado = i;
            processo(i, 0, "", item);
        }

        async function conferirLote(texto, aviso = "") {
            cancelar();
            const { signal } = conferencia = new AbortController();
            const espera = gaveta.esperar({ ...opcoes, titulo: "Conferir Acompanhamento", nome: "Preços", pe: null, voltar: mostrarLista });
            try {
                const q = await requisitar("lote-cnj/conferir", { texto }, signal);
                if (signal.aborted || !gaveta.vigente(espera)) return;
                const fora = q.itens.filter(p => !["buscar", "religar", "monitorado"].includes(p.grupo));
                const entram = q.itens.length - fora.length;
                const insuficiente = !q.saldo_suficiente;
                const numeros = texto.split("\n");
                confirmar({
                    titulo: "Acompanhar Processos", numeros, voltar: mostrarLista, aviso,
                    rotulo: entram && !insuficiente ? "Confirmar Acompanhamento" : "",
                    recarga: insuficiente && q.saldo_motivo === "saldo",
                    conteudo: `<b>${quantidade(entram, "processo entra", "processos entram")}${fora.length ? ", " + quantidade(fora.length, "fica fora", "ficam fora") : ""}</b>`
                        + (fora.length ? `<ul>${fora.map(p => `<li>${esc(p.numero_formatado)}. ${esc(p.motivo)}</li>`).join("")}</ul>` : "")
                        + valores([["Agora", reais(q.custo_agora)], ["Por Mês (Estimado)", reais(q.custo_mensal_estimado)]])
                        + (insuficiente ? `<p role="status">${esc(q.saldo_mensagem || "Saldo insuficiente.")}</p>` : ""),
                    revisar: mensagem => conferirLote(texto, mensagem),
                    async enviar(tela) {
                        const nome = String(pessoa?.nome ?? "").trim();
                        const pasta = nome ? "Processos de " + nome : "Processos";
                        const r = await requisitar("lote-cnj", {
                            texto, pasta_nome: Array.from(pasta).slice(0, 120).join("").trim(), preco_confirmado: q.custo_agora,
                        });
                        for (const cnj of numeros) {
                            cotacoes.delete(cnj);
                            elegibilidade.delete(cnj);
                        }
                        window.consumoEstudio?.recarregar();
                        if (gaveta.vigente(tela)) concluirLote(r, q.itens, numeros);
                    },
                });
            } catch (erro) {
                if (!signal.aborted) gaveta.falhar(espera, erro.message, () => conferirLote(texto, aviso));
            }
        }
        function concluirLote(r, conferidos, numeros) {
            limparEscolha();
            const falhas = r.falhas || [];
            const entraram = (r.processo_ids?.length || 0) + conferidos.filter(p => p.grupo === "monitorado").length;
            const url = r.acompanhamento_url || r.pasta_url;
            const tela = bloco("fqPainel pgConfirmar", `<b>${quantidade(entraram, "processo entrou", "processos entraram")}${falhas.length ? ", " + quantidade(falhas.length, "falhou", "falharam") : ""}</b>`
                + (r.pausados_saldo ? `<p>${quantidade(r.pausados_saldo, "pausado por falta de saldo", "pausados por falta de saldo")}.</p>` : "")
                + (falhas.length ? `<ul>${falhas.map(f => `<li>${esc(f.numero)}. ${esc(f.erro)}</li>`).join("")}</ul>` : ""));
            const pe = bloco("fqPe pgPe");
            if (url && new URL(url, location.origin).origin === location.origin)
                pe.innerHTML = `<a class="fqPrincipal" href="${esc(url)}">${r.acompanhamento_url ? "Ver Acompanhamento" : "Abrir Pasta"}</a>`;
            let atualizada = false;
            async function atualizar(voltar) {
                conferencia?.abort();
                const { signal } = conferencia = new AbortController();
                tela.querySelector(".pgErro")?.remove();
                try {
                    await atualizarLista(signal);
                    atualizada = true;
                    if (voltar && gaveta.vigente(tela)) mostrarLista();
                } catch (erro) {
                    if (signal.aborted || !gaveta.vigente(tela)) return;
                    const mensagem = bloco("pgErro", `<p role="alert">${esc(erro.message)}</p>
                        <button type="button" class="odBotao">Atualizar Lista</button>`);
                    tela.append(mensagem);
                    mensagem.querySelector("button").onclick = () => atualizar(voltar);
                }
            }
            function mostrarRetorno() {
                gaveta.abrir({ ...opcoes, titulo: "Resultado do Acompanhamento", corpo: tela,
                    pe: pe.childElementCount ? pe : null, voltar: () => atualizada ? mostrarLista() : atualizar(true) });
            }
            mostrarRetorno();
            if ((r.processo_ids?.length || 0) > (r.pausados_saldo || 0)) {
                const falharam = new Set(falhas.map(f => String(f.numero ?? "").replace(/\D/g, "")));
                const incluidos = new Set(conferidos.filter(p => ["buscar", "religar"].includes(p.grupo)).map(p => p.numero));
                proximoPasso(tela, numeros.filter(cnj => incluidos.has(cnj) && !falharam.has(cnj)).map(cnj => itens.find(p => p.cnj === cnj)).filter(Boolean), mostrarRetorno);
            }
            atualizar(false);
        }
        acompanharLista.onclick = () => {
            if (!escolhidos.size || !gaveta.vigente(corpo)) return;
            rolagem = corpo.parentElement.scrollTop;
            selecionado = undefined;
            conferirLote([...escolhidos].join("\n"));
        };
        gaveta.el.addEventListener("gaveta:fechada", cancelar, { once: true });
        abrir();
    }

    const pendentes = new Map();
    const posicaoDe = (i, total) => i >= 0 && total > 1 ? `Processo ${numero(i + 1)} de ${numero(total)}` : "";
    const dataBr = data => data?.slice(0, 10).split("-").reverse().join("/");
    function nomesDosLados(nomes, tipo) {
        return { ...(nomes || (tipo === "PJ" ? { re: "Ré", autora: "Autora" } : { re: "Parte Ré", autora: "Parte Autora" })),
            sem_lado: "Lado Não Informado" };
    }
    function formatarItem(item) {
        // Há tribunal que escreve tudo em maiúsculas.
        for (const campo of ["classe", "assunto", "vara", "juiz", "contra", "partes"]) item[campo] &&= tituloEstudio(item[campo]);
        item.contrapartes &&= item.contrapartes.map(nome => tituloEstudio(nome));
        return item;
    }

    function navegacao(tela, { i, total, andar, passo }, signal) {
        if (i < 0 || total < 2) return;
        tela.classList.add("pgNavegavel");
        const setas = bloco("fqSetas pgSetas", [[-1, "Anterior"], [1, "Próximo"]].map(([dir, nome]) =>
            `<button type="button" class="fqIr" aria-label="${nome}" title="${nome}" data-pg-ir="${dir}"
                ${i + dir < 0 || i + dir >= total ? "disabled" : ""}>${icone("arrow")}</button>`).join(""));
        const estreita = matchMedia("(max-width: 600px)");
        function posicionar() {
            const faixa = tela.querySelector(".pgFaixa");
            if (estreita.matches && faixa) faixa.append(setas);
            else gaveta.el.querySelector('[data-a="close"]').before(setas);
        }
        posicionar();
        estreita.addEventListener("change", posicionar, { signal });
        if (passo) foco(setas.querySelector(`[data-pg-ir="${passo}"]:enabled`) || setas.querySelector(":enabled"));
        setas.onclick = e => {
            const b = e.target.closest("[data-pg-ir]:enabled");
            if (b) andar(Number(b.dataset.pgIr));
        };
        signal.addEventListener("abort", () => setas.remove(), { once: true });
        gaveta.el.addEventListener("keydown", e => {
            if (!gaveta.vigente(tela) || e.altKey || e.metaKey || e.ctrlKey) return;
            if (e.key === "ArrowRight" || e.key === "ArrowLeft") {
                e.preventDefault();
                andar(e.key === "ArrowRight" ? 1 : -1);
            }
        }, { signal });
        gesto(tela, andar);
    }

    function gesto(tela, andar) {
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


    function contraQuem(p) {
        const contrapartes = p.contrapartes?.filter(Boolean) || [];
        if (!p.contra && !contrapartes.length) return p.partes ? `<div><dt>Partes</dt><dd>${esc(p.partes)}</dd></div>` : "";
        const nomes = contrapartes.length ? contrapartes : [p.contra];
        return `<div><dt>Contra Quem</dt><dd>${nomes.map((nome, i) => window.EstudioAlvos && contrapartes.length
            ? `<button type="button" class="odLink pgContra" data-pg-contra="${i}">${esc(nome)}${icone("arrow")}</button>`
            : `<span class="pgContraTexto">${esc(nome)}</span>`).join("")}</dd></div>`;
    }

    function mostrarAcompanhamento(a) {
        if (!a || ![a.prazo, a.responsavel, a.anotacao].some(Boolean)) return "";
        const hoje = new Intl.DateTimeFormat("sv-SE", { timeZone: "America/Sao_Paulo" }).format(new Date());
        const p = a.prazo;
        const dias = p ? Math.round((Date.parse(p.data.slice(0, 10)) - Date.parse(hoje)) / 86400000) : 0;
        const quando = [dataBr(p?.data), p?.hora?.slice(0, 5), dias > 0 ? "em " + quantidade(dias, "dia", "dias") : dias === 0 ? "hoje" : ""].filter(Boolean).join(", ");
        return `<section class="pgAcompanhamento"><h3>Seu Acompanhamento</h3><dl class="fqCaixa">
            ${p ? `<div><dt>Próximo Prazo</dt><dd>${esc(p.titulo)} <small>${esc(quando)}</small></dd></div>` : ""}
            ${a.responsavel ? `<div><dt>Responsável</dt><dd>${esc(a.responsavel)}</dd></div>` : ""}
            ${a.anotacao ? `<div><dt>Anotação</dt><dd class="pgAnotacao">${esc(a.anotacao)}</dd></div>` : ""}</dl></section>`;
    }

    function criarDetalhe({ opcoes, lados, marca, tarefa, verConsulta, cotacoes, pessoa, tipo, caso, atualizarDepoisDaConsulta, aoMudar, acoesDe }) {
        let detalhe;
        const cancelar = () => detalhe?.abort();
        function mudou(id) {
            try { Promise.resolve(aoMudar?.(id)).catch(() => {}); } catch { /* A leitura pode ser refeita pela tela de origem. */ }
        }
        const proximoPasso = (tela, itens, voltar) => sugerirVigilancia({ tela, itens, pessoa, tipo, opcoes, voltar, cancelar });
        function retornoAcompanhamento(p, reabrir) {
            const tela = bloco("fqPainel pgConfirmar", "<p>O acompanhamento foi ativado.</p>");
            const pe = bloco("fqPe pgPe", `<a class="fqPrincipal" href="${urlProcesso(p.carteira.id)}">Abrir Processo</a>`);
            const mostrar = () => gaveta.abrir({ ...opcoes, titulo: "Processo Acompanhado", apoio: p.numero, corpo: tela, pe, voltar: () => reabrir() });
            if (proximoPasso(tela, [p], mostrar)) mostrar();
            else reabrir();
        }

        function processo(p, { i, total, andar, passo }, voltar, aviso = "", acompanhamento) {
            cancelar();
            detalhe = new AbortController();
            const { signal } = detalhe;
            const titulo = p.classe || p.tribunal || "Processo";
            const selos = (lados[p.lado] ? selo(p.lado === "re" ? "at" : p.lado === "autora" ? "achou" : "nao", lados[p.lado]) : "")
                + (p.ativo == null ? "" : selo(p.ativo ? "achou" : "nao", p.ativo ? "Em Andamento" : "Encerrado"))
                + (p.carteira?.monitorado ? selo("ok", "Acompanhando") : "")
                + (acompanhamento?.novidades > 0 ? window.seloResultado({ estado: "achou", numero: numero(acompanhamento.novidades), texto: acompanhamento.novidades === 1 ? "Novo" : "Novos", icone: "mais" }) : "");
            const frase = [p.distribuido_em && (p.ativo ? "Corre " : "Começou ") + tempo(p.distribuido_em),
                p.ato_em && !p.ato && "último ato " + tempo(p.ato_em)].filter(Boolean).join(", ");
            const campos = [["Assunto", p.assunto],
                ["Vara", p.vara], ["Juiz", p.juiz], ["Tribunal", p.classe && p.tribunal],
                ["Distribuição", p.distribuido_em?.split("-").reverse().join("/")]];
            const tela = bloco("pgDetalhe fqPainel", `
                <div class="pgFaixa"><div class="pgSelos">${selos}</div></div>
                ${p.valor ? `<div class="pgCausa"><b>${reais(p.valor)}</b> Valor da Causa</div>` : ""}
                ${frase ? `<p>${esc(frase[0].toUpperCase() + frase.slice(1))}.</p>` : ""}
                ${p.ato ? `<div class="pgAto"><small>Último Andamento${p.ato_em ? ", " + esc(p.ato_em.split("-").reverse().join("/")) : ""}</small>
                    <b class="${p.valor ? "" : "pgDestaque"}">${esc(p.ato)}</b></div>` : ""}
                ${mostrarAcompanhamento(acompanhamento)}
                ${!p.detalhado ? '<b class="pgFalta">Detalhes Não Consultados</b>' : ""}
                <div class="fqCaixa">
                    ${p.numero ? `<div class="pgNumero"><span class="fqTexto"><small>Número</small><b>${esc(p.numero)}</b></span>
                        <button type="button" class="odLink" aria-label="Copiar Número" data-pg-copiar>Copiar</button><span class="fqLeitor" role="status"></span></div>` : ""}
                    <dl>${contraQuem(p)}${campos.filter(([, v]) => v).map(([k, v]) => `<div><dt>${k}</dt><dd>${esc(v)}</dd></div>`).join("")}</dl>
                </div>
                <div class="fqCaixa pgAcoes">
                    ${tarefa ? `<button type="button" class="fqLinha" data-pg-tarefa>${icone("tarefa")}Criar Tarefa</button>` : ""}
                    ${p.url && verConsulta ? `<button type="button" class="fqLinha" data-pg-consulta>${icone("doc")}Ver Consulta</button>` : ""}
                    ${acoesDe?.(p) || ""}
                </div>`);
            const acoes = tela.querySelector(".pgAcoes");
            const pe = bloco("fqPe pgPe");
            pe.setAttribute("role", "status");
            gaveta.abrir({ ...opcoes, titulo, apoio: posicaoDe(i, total),
                corpo: tela, selo: bloco("pgMarca", marca(p)).firstElementChild, pe, voltar });
            navegacao(tela, { i, total, andar, passo }, signal);
            const reabrir = mensagem => processo(p, { i, total, andar }, voltar, mensagem, acompanhamento);
            tela.onclick = async e => {
                const b = e.target.closest("button");
                if (!b) return;
                if ("pgCopiar" in b.dataset) {
                    try {
                        await navigator.clipboard.writeText(p.numero);
                        b.textContent = "Copiado";
                    } catch { b.textContent = "Falha ao Copiar"; }
                    b.nextElementSibling.textContent = b.textContent;
                } else if ("pgContra" in b.dataset) {
                    cancelar();
                    window.EstudioAlvos.abrir({ valor: p.contrapartes[Number(b.dataset.pgContra)], origem: b, voltar: () => {
                        reabrir();
                        foco(gaveta.el.querySelector(`[data-pg-contra="${b.dataset.pgContra}"]`));
                    }, caso });
                } else if ("pgTarefa" in b.dataset) {
                    cancelar();
                    tarefa({ titulo: "Conferir " + (p.numero || titulo), descricao: [p.classe, p.tribunal, p.contra || p.partes].filter(Boolean).join(", "),
                        origem: b, voltar: () => reabrir() }, p);
                } else if ("pgConsulta" in b.dataset) {
                    cancelar();
                    verConsulta(p.url, b, () => reabrir(), p);
                }
            };
            cobertura(p, acoes, pe, signal, reabrir, aviso);
        }

        async function cobertura(p, acoes, pe, signal, reabrir, aviso = "") {
            const cnj = p.cnj;
            const mostrarCarteira = () => {
                if (!p.carteira?.id) return false;
                const url = urlProcesso(p.carteira.id);
                if (p.carteira.monitorado) {
                    pe.innerHTML = `<a class="fqPrincipal" href="${url}">Abrir Processo</a>`;
                    return true;
                }
                if (!acoes.querySelector("a")) {
                    acoes.insertAdjacentHTML("beforeend", `<a class="fqLinha" href="${url}">${icone("arrow")}Abrir Processo</a>`);
                }
                return false;
            };
            if (mostrarCarteira()) return;
            if (!cnj) {
                pe.textContent = "Sem número CNJ válido para consulta ou acompanhamento.";
                return;
            }
            if (pendentes.has(cnj)) {
                pe.innerHTML = '<button type="button" class="fqPrincipal">Ver Andamento da Consulta</button>';
                pe.firstElementChild.onclick = () => esperarConsulta(p, pendentes.get(cnj), reabrir);
                return;
            }
            pe.textContent = "Verificando cobertura…";
            try {
                const q = cotacoes.get(cnj) || await cotar(cnj, signal);
                if (signal.aborted || !gaveta.vigente(pe)) return;
                if (Number(q.processo_id) > 0 && (!p.carteira || q.ja_monitorado)) {
                    p.carteira = { ...p.carteira, id: q.processo_id, monitorado: q.ja_monitorado };
                    if (p.carteira.monitorado) return reabrir();
                    mostrarCarteira();
                }
                const mensagem = aviso ? `<p role="alert">${esc(aviso)}</p>` : "";
                if (q.coberto === false) {
                    cotacoes.set(cnj, q);
                    pe.innerHTML = mensagem + `<p>${esc(q.motivo || "Sem cobertura para este processo.")}</p>`;
                    return;
                }
                const m = q.monitoramento;
                if (!q.coberto || !m?.unidade || [m.preco, q.preco_inicial, q.preco_verificacao].some(v => !Number.isFinite(v) || v < 0))
                    throw Error("Não foi possível verificar o preço.");
                cotacoes.set(cnj, q);
                const consultar = !p.detalhado && !p.carteira?.lido;
                const preco = reais(m.preco) + " por " + m.unidade;
                pe.innerHTML = mensagem + (consultar ? `<button class="fqPrincipal" type="button" data-pg-agora>
                    Consultar Agora <span class="pgPreco">${precoConsulta(q.preco_verificacao)}</span></button>` : "")
                    + `<button class="${consultar ? "odBotao" : "fqPrincipal"}" type="button" data-pg-acompanhar>
                    Acompanhar Processo <span class="pgPreco">${esc(preco)}</span></button>`;
                pe.querySelector("[data-pg-agora]")?.addEventListener("click", () => confirmarProcesso(p, q, reabrir, true));
                pe.querySelector("[data-pg-acompanhar]").onclick = () => confirmarProcesso(p, q, reabrir, false, preco);
            } catch (erro) {
                if (signal.aborted || !gaveta.vigente(pe)) return;
                pe.innerHTML = `<p role="alert">${esc(erro.message)}</p><button type="button" class="odBotao">Tentar de Novo</button>`;
                pe.querySelector("button").onclick = () => cobertura(p, acoes, pe, signal, reabrir, aviso);
            }
        }

        const valores = linhas => `<dl class="fqCaixa">${linhas.map(([titulo, valor]) =>
            `<div><dt>${titulo}</dt><dd>${esc(valor)}</dd></div>`).join("")}</dl>`;

        function confirmar({ titulo, conteudo, rotulo, voltar, numeros, enviar, revisar, aviso = "", recarga }) {
            cancelar();
            const corpo = bloco("fqPainel pgConfirmar", conteudo + `<p role="alert">${esc(aviso)}</p>`);
            const pe = bloco("fqPe pgPe", recarga ? depositar : rotulo
                ? `<button type="button" class="fqPrincipal">${rotulo}</button>` : "");
            gaveta.abrir({ ...opcoes, titulo, corpo, pe: pe.childElementCount ? pe : null, voltar });
            const b = pe.querySelector("button");
            if (!b) return;
            b.onclick = async () => {
                if (b.disabled) return;
                const alerta = corpo.querySelector('[role="alert"]');
                if (numeros.some(cnj => envios.has(cnj))) {
                    alerta.textContent = "Já há um envio em andamento para este processo.";
                    return;
                }
                numeros.forEach(cnj => envios.add(cnj));
                b.disabled = true;
                b.setAttribute("aria-busy", "true");
                alerta.textContent = "";
                gaveta.voltarPara(null);
                try {
                    await enviar(corpo);
                } catch (erro) {
                    if (!gaveta.vigente(corpo)) return;
                    if (erro.status === 409) return revisar(erro.message);
                    alerta.textContent = erro.message;
                    b.disabled = false;
                    b.removeAttribute("aria-busy");
                    gaveta.voltarPara(voltar);
                    foco(b);
                } finally {
                    numeros.forEach(cnj => envios.delete(cnj));
                }
            };
        }

        function confirmarProcesso(p, q, reabrir, consultar, preco) {
            const { cnj } = p;
            const titulo = consultar ? "Consultar Agora" : "Acompanhar Processo";
            confirmar({
                titulo, rotulo: consultar ? "Confirmar Consulta" : "Confirmar Acompanhamento", numeros: [cnj],
                conteudo: `<b>${esc(p.numero)}</b>` + (consultar
                    ? valores([["Agora", reais(q.preco_verificacao)]])
                        + "<p>Traz classe, valor, vara e andamentos. Se o tribunal não responder, o valor volta ao saldo.</p>"
                        + "<p>Este processo passa a aparecer na sua Carteira.</p>"
                    : valores([["Agora", reais(q.preco_inicial)], ["Acompanhamento", preco]])
                        + "<p>As verificações se repetem até você pausar o acompanhamento.</p>"),
                voltar: () => reabrir(),
                revisar: mensagem => {
                    cotacoes.delete(cnj);
                    reabrir(mensagem);
                },
                async enviar(tela) {
                    const r = await requisitar(consultar ? "consultar-numero" : "monitorar", {
                        numero: cnj, preco_confirmado: q.preco_verificacao,
                        ...(!consultar && { preco_monitoramento_confirmado: q.monitoramento.preco }),
                    });
                    if (!r.ok || !r.processo_id) throw Error("Não foi possível confirmar o pedido.");
                    p.carteira = { ...p.carteira, id: r.processo_id, monitorado: !consultar || !!p.carteira?.monitorado };
                    cotacoes.delete(cnj);
                    window.consumoEstudio?.recarregar();
                    if (consultar) pendentes.set(cnj, r);
                    mudou(r.processo_id);
                    if (!gaveta.vigente(tela)) return;
                    if (consultar) esperarConsulta(p, r, reabrir);
                    else retornoAcompanhamento(p, reabrir);
                },
            });
        }

        async function esperarConsulta(p, r, reabrir) {
            cancelar();
            const { signal } = detalhe = new AbortController();
            const voltar = () => reabrir();
            const espera = gaveta.esperar({ ...opcoes, titulo: "Consulta ao Tribunal", apoio: p.numero,
                nome: "Consulta ao Tribunal", pe: null, voltar });
            const mensagem = document.createElement("p");
            mensagem.textContent = "Aguardando andamento da consulta…";
            espera.querySelector(".es-leitor").remove();
            espera.prepend(mensagem);
            let terminou = false;
            try {
                const inicio = Date.now();
                while (gaveta.vigente(espera) && !signal.aborted) {
                    const status = await requisitar("status?ids=" + Number(r.processo_id), null, signal);
                    if (!gaveta.vigente(espera) || signal.aborted) return;
                    const progresso = status.processos?.[0]?.progresso;
                    if (progresso?.concluido) {
                        terminou = true;
                        pendentes.delete(p.cnj);
                        mudou(r.processo_id);
                        window.consumoEstudio?.recarregar();
                        if (progresso.estado === "concluido") {
                            await atualizarDepoisDaConsulta(p, signal, espera);
                            return;
                        }
                        const texto = progresso.mensagem || {
                            sem_leitura: "O tribunal não abriu este processo.",
                            nao_localizado: "O tribunal não localizou este processo.",
                            indisponivel: "O tribunal está indisponível.",
                        }[progresso.estado] || "A consulta ao tribunal foi interrompida.";
                        gaveta.falhar(espera, progresso.estornado && !/saldo|estorn/i.test(texto)
                            ? texto + " O valor voltou ao saldo." : texto, () => repetirConsulta(p, reabrir));
                        return;
                    }
                    const etapa = progresso?.etapa;
                    if (etapa && status.etapas?.length && mensagem.dataset.etapa !== String(etapa)) {
                        const etapas = ["Na Fila", ...status.etapas.slice(1)];
                        if (etapa > 1 && progresso.etapa_label) etapas[etapa - 1] = progresso.etapa_label;
                        gaveta.etapasDe(etapas, etapa - 1);
                        mensagem.textContent = "Você pode fechar esta gaveta enquanto a consulta continua.";
                        mensagem.dataset.etapa = etapa;
                    }
                    if (Date.now() - inicio > (progresso ? 900000 : 80000) || progresso?.idade_segundos > 900)
                        throw Error("A consulta ainda está em segundo plano.");
                    await aguardar(signal);
                }
            } catch (erro) {
                if (signal.aborted || !gaveta.vigente(espera)) return;
                gaveta.falhar(espera, terminou ? "A consulta terminou. Não foi possível atualizar o processo." : erro.message,
                    terminou ? () => recarregarConsultado(p, reabrir) : () => esperarConsulta(p, r, reabrir));
            }
        }

        async function repetirConsulta(p, reabrir) {
            cancelar();
            const { signal } = detalhe = new AbortController();
            const espera = gaveta.esperar({ ...opcoes, titulo: "Consultar Agora", nome: "Preço", pe: null, voltar: () => reabrir() });
            try {
                const q = await cotar(p.cnj, signal);
                if (signal.aborted || !gaveta.vigente(espera)) return;
                if (q.ja_monitorado || !q.coberto || !Number.isFinite(q.preco_verificacao) || q.preco_verificacao < 0)
                    return reabrir(q.motivo);
                confirmarProcesso(p, q, reabrir, true);
            } catch (erro) {
                if (!signal.aborted) gaveta.falhar(espera, erro.message, () => repetirConsulta(p, reabrir));
            }
        }

        async function recarregarConsultado(p, reabrir) {
            cancelar();
            const { signal } = detalhe = new AbortController();
            const espera = gaveta.esperar({ ...opcoes, titulo: "Atualizar Processo", nome: "Processo", pe: null, voltar: () => reabrir() });
            try {
                await atualizarDepoisDaConsulta(p, signal, espera);
            } catch (erro) {
                if (!signal.aborted) gaveta.falhar(espera, erro.message, () => recarregarConsultado(p, reabrir));
            }
        }

        return { processo, cancelar, confirmar, valores, proximoPasso };
    }

    const sugestaoVigilancia = "processos:avisar_processo_novo";
    const dispensasVigilancia = new Set();
    function sugestoesDispensadas() {
        try { return JSON.parse(document.body.dataset.sugestoesDispensadas || "[]"); }
        catch { return []; }
    }

    function sugerirVigilancia({ tela, itens, pessoa, tipo, opcoes, voltar, cancelar }) {
        const documento = pessoa?.documento?.replace(/[.\/\s-]/g, "").toUpperCase();
        if (!/^(?:\d{11}|[A-Z0-9]{12}\d{2})$/.test(documento || "")) return false;
        const alvo = pessoa.id ? "p:" + pessoa.id : pessoa.resultadoId ? "r:" + pessoa.resultadoId : null;
        const marca = sugestaoVigilancia + "|" + (alvo || documento);
        if (dispensasVigilancia.has(marca) || sugestoesDispensadas().includes(marca) || tela.querySelector(".proximoPasso")) return false;
        const pf = tipo ? tipo === "PF" : documento.length === 11;
        const card = bloco("proximoPasso proximoLinha pgProximo", `
            <span class="iconeProximo" aria-hidden="true">${categoriasEstudio.icone("processos")}</span>
            <div><span class="rotuloProximo">Próximo Passo</span><b>Avisar de Processo Novo</b>
                <span class="apoio">Vigia o ${pf ? "CPF" : "CNPJ"}</span></div>
            <button type="button" aria-label="Avisar de Processo Novo">Configurar</button>
            <div class="linksProximo"><button type="button" class="odLink naoProximo">Agora Não</button></div>
            <p role="alert" hidden></p>`);
        const abrir = card.querySelector(":scope > button"), nao = card.querySelector(".naoProximo");
        abrir.onclick = () => {
            cancelar();
            configurarVigilancia({ pessoa, documento, pf, itens, opcoes, voltar });
        };
        nao.onclick = async () => {
            const aviso = card.querySelector('[role="alert"]');
            nao.disabled = true;
            aviso.hidden = true;
            try {
                if (alvo) {
                    const headers = { "Content-Type": "application/json",
                        "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content };
                    const resposta = await fetch("/app/eventos-uso", { method: "POST", headers, keepalive: true,
                        body: JSON.stringify({ eventos: [{ tela: location.pathname, tipo: "sugestao_dispensada", sugestao: sugestaoVigilancia, alvo }] }) });
                    if (!resposta.ok) throw Error("Não foi possível guardar. Tente de novo.");
                }
                dispensasVigilancia.add(marca);
                if (gaveta.vigente(card)) {
                    card.remove();
                    foco(gaveta.el.querySelector("h2"));
                }
            } catch (erro) {
                aviso.textContent = erro.message;
                aviso.hidden = false;
                nao.disabled = false;
            }
        };
        tela.append(card);
        return true;
    }

    const mensal = (valor, estimado) => valor > 0 ? reais(valor) + " por mês" + (estimado ? ", estimado" : "") : "Sem custo";
    const maiusculaInicial = texto => texto?.replace(/^./, letra => letra.toUpperCase()) || "";
    function configurarVigilancia({ pessoa, documento, pf, itens, opcoes, voltar }) {
        const titulo = "Avisar de Processo Novo";
        const casca = { ...opcoes, titulo, voltar };
        const escolhas = new Set();
        const minimo = Number(document.body.dataset.minimo || document.querySelector('meta[name="finalidade-min"]')?.content) || 10;
        let opcoesAcervo, dias, finalidade = "", alvo;
        const paraProcesso = new Set(itens.filter(p => /^\d{20}$/.test(p.cnj)).map(p => {
            const seg = p.cnj[13] + "." + p.cnj.slice(14, 16);
            const grau = /segundo[_-]grau|_g2$/.test(p.fonte || "") || p.cnj.endsWith("0000") ? 2 : 1;
            return seg + "|" + grau;
        }));

        function mostrar(titulo, conteudo, voltar, rotulo, acao) {
            const corpo = bloco("fqPainel pgConfirmar pgVig", conteudo + '<p role="alert"></p>');
            const pe = bloco("fqPe pgPe", rotulo ? `<button type="button" class="fqPrincipal">${rotulo}</button>` : "");
            gaveta.abrir({ ...casca, titulo, corpo, pe: rotulo ? pe : null, voltar });
            const botao = pe.firstElementChild;
            if (botao && acao) botao.onclick = () => acao(corpo, botao);
            return { corpo, botao };
        }

        // As cotações pertencem à tela que as pediu. A ativação confirmada pode terminar com a gaveta fechada.
        async function enquantoAberta(tela, acao) {
            const controller = new AbortController();
            const cancelar = () => controller.abort();
            const observar = new MutationObserver(() => { if (!gaveta.vigente(tela)) cancelar(); });
            observar.observe(gaveta.el, { childList: true, subtree: true, attributes: true, attributeFilter: ["open", "class"] });
            try {
                const resposta = await acao(controller.signal);
                if (gaveta.vigente(tela)) return resposta;
            } catch (erro) {
                if (!controller.signal.aborted && gaveta.vigente(tela)) throw erro;
            } finally { observar.disconnect(); }
        }

        async function abrir() {
            const espera = gaveta.esperar({ ...casca, nome: "Tribunais e Frequências" });
            try {
                const o = await enquantoAberta(espera, sinal => pedir("/app/vigilancia/opcoes-acervo", null, sinal));
                if (!o) return;
                if (!o.habilitada || !o.destinos.length) {
                    gaveta.falhar(espera, "A vigilância de partes não está disponível no momento. Tente novamente mais tarde.");
                    return;
                }
                opcoesAcervo = o;
                dias = o.padrao;
                for (const d of o.destinos) if (paraProcesso.has(d.chave)) escolhas.add(d.chave);
                escolher();
            } catch (erro) { gaveta.falhar(espera, erro.message, abrir); }
        }

        function escolher(mensagem = "") {
            const { destinos, cadencias } = opcoesAcervo;
            const tribunais = new Map();
            for (const d of destinos) {
                const [sigla, grau] = d.rotulo.split(" · ");
                if (!tribunais.has(sigla)) tribunais.set(sigla, []);
                tribunais.get(sigla).push({ ...d, grau });
            }
            const { corpo, botao } = mostrar(titulo, `
                <fieldset><legend>Onde Buscar</legend><div class="pgVigTribunais">${[...tribunais].map(([sigla, graus]) =>
                    `<div><b>${esc(sigla)}</b><div class="odPilulas">${graus.map(d => `<button type="button" class="odPilula" data-pg-destino="${esc(d.chave)}"
                        aria-pressed="${escolhas.has(d.chave)}" aria-label="${esc(d.rotulo)}">${esc(d.grau?.split(" ")[0] || d.rotulo)}</button>`).join("")}</div></div>`).join("")}</div>
                    <small>1º e 2º são os graus. Processo fora dos tribunais marcados não é detectado.</small></fieldset>
                <fieldset><legend>Frequência da Busca</legend><div class="odPilulas">${cadencias.map(c => `
                    <button type="button" class="odPilula" data-pg-dias="${esc(c.dias)}" aria-pressed="${Number(c.dias) === Number(dias)}">${esc(maiusculaInicial(c.rotulo))}</button>`).join("")}</div></fieldset>`,
                voltar, "Conferir Valores", (tela, b) => pf && !alvo && finalidade.length < minimo ? justificar() : cotarVigilancia(tela, b));
            corpo.querySelector('[role="alert"]').textContent = mensagem;
            botao.disabled = !escolhas.size;
            corpo.onclick = ({ target }) => {
                const b = target.closest("button");
                if (b?.dataset.pgDestino) {
                    const chave = b.dataset.pgDestino;
                    if (!escolhas.delete(chave)) escolhas.add(chave);
                    b.setAttribute("aria-pressed", escolhas.has(chave));
                    botao.disabled = !escolhas.size;
                }
                if (b?.dataset.pgDias) {
                    dias = Number(b.dataset.pgDias);
                    for (const opcao of b.parentElement.children) opcao.setAttribute("aria-pressed", opcao === b);
                }
            };
        }

        async function justificar() {
            const espera = gaveta.esperar({ ...casca, titulo: "Justificar", nome: "Motivo", voltar: escolher });
            try {
                const { escolherMotivo } = await import("./estudio-alvo-ui.js");
                if (!gaveta.vigente(espera)) return;
                const { corpo, botao } = mostrar("Justificar", '<div class="alvoUnica"></div>', escolher, "Continuar", cotarVigilancia);
                gaveta.etapasDe(["Escolher", "Justificar", "Conferir"], 1);
                const mudar = texto => { finalidade = texto.trim(); botao.disabled = finalidade.length < minimo; };
                escolherMotivo(corpo.firstElementChild, { motivo: finalidade, minimo, pergunta: "Para que é este acompanhamento?", aoMudar: mudar });
                mudar(finalidade);
            } catch (erro) { gaveta.falhar(espera, erro.message, justificar); }
        }

        async function cotarVigilancia(tela, botao) {
            const campos = [...tela.querySelectorAll("button:enabled, textarea:enabled")];
            campos.forEach(campo => { campo.disabled = true; });
            botao.disabled = true;
            const alerta = tela.querySelector('[role="alert"]');
            alerta.textContent = "";
            try {
                const cotacao = await enquantoAberta(tela, async sinal => {
                    if (!alvo) {
                        const r = await pedir("/app/investigacao/estudio/consultas/alvos", {
                            previa: false, pessoas: [{ id: pessoa.id || null, documento }], finalidade,
                        }, sinal);
                        const encontrado = r.encontrados?.[0];
                        if (!encontrado) throw Error("Não foi possível encontrar a parte.");
                        alvo = encontrado.tipo + ":" + encontrado.id;
                    }
                    const entrada = { alvos: [alvo], destinos: [...escolhas], frequencia_dias: dias };
                    const previa = await pedir("/app/vigilancia/previa", entrada, sinal);
                    return { entrada, previa };
                });
                if (cotacao) conferir(cotacao.entrada, cotacao.previa);
            } catch (erro) {
                alerta.textContent = erro.message;
                campos.forEach(campo => { campo.disabled = false; });
                botao.disabled = false;
            }
        }

        function conferir(entrada, p) {
            const ativavel = p.novas > 0 && !!p.token;
            const rotulos = new Map(p.linhas.map(l => [l.destino, l.rotulo.replace(" · ", ", ")]));
            const estado = l => l.estado === "existente" ? "Já vigiada" : l.estado === "recusada" ? l.motivo
                : l.inclusa ? "Incluída no plano" : mensal(l.mensal, l.por_verificacao);
            const { corpo, botao } = mostrar("Conferir Vigilância", `
                ${pessoa.nome ? `<b>${esc(pessoa.nome)}</b>` : ""}
                <dl class="fqCaixa"><div><dt>Frequência</dt><dd>${esc(maiusculaInicial(p.cadencia))}</dd></div>
                    <div><dt>Primeira Busca</dt><dd>${reais(p.primeiro_ciclo)}</dd></div>
                    <div><dt>Total</dt><dd>${mensal(p.mensal_novo, p.por_verificacao)}</dd></div>
                    <div><dt>Seu Saldo</dt><dd>${reais(p.saldo)}</dd></div></dl>
                <dl class="fqCaixa">${p.linhas.map(l => `<div><dt>${esc(rotulos.get(l.destino))}</dt><dd>${esc(estado(l))}</dd></div>`).join("")}</dl>
                <p>${p.por_verificacao ? "O valor é cobrado do saldo a cada verificação." : "A mensalidade sai do saldo enquanto a vigilância estiver ativa."}
                    Você pode parar quando quiser. A busca é por amostragem, e a falta de aviso não prova que não existe ação.</p>
                ${ativavel ? '<label class="pgAceite"><input type="checkbox" class="odMarca" name="aceite">Conferi as partes, os tribunais e os valores e autorizo esta cobrança recorrente</label>'
                    : "<p>Nenhuma combinação nova para ativar.</p>"}`, escolher, ativavel ? "Ativar Vigilância" : "", ativar);
            if (!botao) return;
            const aceite = corpo.querySelector("[name=aceite]");
            botao.disabled = true;
            aceite.onchange = () => { botao.disabled = !aceite.checked; };

            async function ativar(tela, b) {
                if (b.disabled || !aceite.checked) return;
                const alerta = tela.querySelector('[role="alert"]');
                alerta.textContent = "";
                b.disabled = aceite.disabled = true;
                gaveta.voltarPara(null);
                try {
                    const r = await pedir("/app/vigilancia/lote", { ...entrada, previa_token: p.token, aceite: true });
                    window.consumoEstudio?.recarregar();
                    if (!gaveta.vigente(tela)) return;
                    mostrar("Resultado da Vigilância", (r.criadas ? "<p>Vigilância ativada. A primeira busca já começou.</p>" : "")
                        + (r.ja_ativas ? "<p>Parte já vigiada em destinos selecionados.</p>" : "")
                        + (r.falhas?.length ? `<ul>${r.falhas.map(f => `<li>${esc(rotulos.get(f.tribunal + "|" + f.grau))}. ${esc(f.motivo)}</li>`).join("")}</ul>` : ""),
                        voltar);
                } catch (erro) {
                    if (!gaveta.vigente(tela)) return;
                    if (erro.status === 409) return escolher(erro.message);
                    alerta.textContent = erro.message;
                    aceite.disabled = false;
                    aceite.checked = false;
                    gaveta.voltarPara(escolher);
                }
            }
        }
        abrir();
    }

    function abrirProcesso({ ids = [], id, ler, logo, tarefa, tipo, origem, voltar, aoMudar, caso, acoes }) {
        const ordem = [...new Map((ids.length ? ids : [id]).map(chave => [String(chave), chave])).values()];
        const inicial = ordem.findIndex(chave => String(chave) === String(id));
        if (inicial < 0) return;
        const opcoes = { selo: "processos", tamanho: "medio", origem, voltar };
        const cache = new Map();
        let leitura, posicao = inicial;
        const detalhe = criarDetalhe({ opcoes, lados: nomesDosLados(null, tipo), tarefa, caso, cotacoes: new Map(), aoMudar, acoesDe: acoes,
            marca: item => logo?.(item) || categoriasEstudio.icone("processos"),
            async atualizarDepoisDaConsulta(p, signal, espera) {
                const i = posicao;
                cache.delete(ordem[i]);
                const dado = await ler(ordem[i], signal);
                signal.throwIfAborted();
                if (!dado?.item) throw Error("Processo não encontrado.");
                if (gaveta.vigente(espera)) mostrar(i, dado);
            },
        });
        const cancelar = () => { leitura?.abort(); detalhe.cancelar(); };

        function navegacaoDe(i, passo) {
            return { i, total: ordem.length, passo, andar: dir => abrir(i + dir, dir) };
        }
        function mostrar(i, dado, passo) {
            const { item, acompanhamento } = dado;
            cache.set(ordem[i], dado);
            detalhe.processo(formatarItem(item), navegacaoDe(i, passo), voltar, "", acompanhamento);
        }
        async function abrir(i, passo) {
            if (i < 0 || i >= ordem.length) return;
            cancelar();
            posicao = i;
            const id = ordem[i];
            if (cache.has(id)) return mostrar(i, cache.get(id), passo);
            const { signal } = leitura = new AbortController();
            const espera = gaveta.esperar({ ...opcoes, apoio: posicaoDe(i, ordem.length), nome: "Processo" });
            navegacao(espera, navegacaoDe(i, passo), signal);
            try {
                const dado = await ler(id, signal);
                signal.throwIfAborted();
                if (!gaveta.vigente(espera)) return;
                if (!dado?.item) throw Error("Processo não encontrado.");
                leitura.abort();
                mostrar(i, dado, passo);
            } catch (erro) {
                if (!signal.aborted) gaveta.falhar(espera, erro.message, () => abrir(i, passo));
            }
        }
        gaveta.el.addEventListener("gaveta:fechada", cancelar, { once: true });
        abrir(inicial);
    }

    // O processo da Carteira, aberto pelos Alertas e pelo Quadro. Sem a permissão de Processos, a peça não oferece.
    const tribunais = configuracao.tribunais && JSON.parse(configuracao.tribunais);
    const daCarteira = tribunais && (opcoes => abrirProcesso({
        ler: (id, sinal) => pedir(`/app/processos/studio/${id}/gaveta`, undefined, sinal),
        logo({ tribunal }) {
            const marca = Object.hasOwn(tribunais, tribunal) && tribunais[tribunal];
            if (!marca) return "";
            const logo = bloco("odLogo", '<img alt="">');
            logo.style.backgroundColor = marca.fundo;
            logo.firstElementChild.src = marca.logo;
            return logo.outerHTML;
        },
        tarefa: "tarefaProcesso" in configuracao && window.tarefaEstudio
            ? (valores, item) => window.tarefaEstudio({ ...valores, ligados: [{ tipo: "processo", id: item.carteira.id }] }) : undefined,
        ...opcoes,
    }));

    window.processoGaveta = { abrirLista, abrirProcesso, daCarteira };
})();
