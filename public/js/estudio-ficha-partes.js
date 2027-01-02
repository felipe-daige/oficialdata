const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;
const limpo = valor => String(valor ?? "").replace(/\s*[·—]\s*/g, ", ");
const busca = valor => limpo(valor).normalize("NFD").replace(/\p{Diacritic}/gu, "").toLocaleLowerCase("pt-BR");
const ordem = ["at", "in", "ok", "nao", "falta"];
const informado = valor => valor == null || valor === "" ? "Não Informado" : valor;
const selo = (tom, texto) => window.seloResultado({ estado: tom === "in" ? "achou" : tom, texto: informado(texto) });
// O selo fica do tamanho dele, no meio de uma coluna de largura fixa.
const coluna = html => `<span class="fqSelo">${html}</span>`;
const icone = (nome, icon = window.iconeEstudio) => nome ? `<span class="fqIcone" aria-hidden="true">${icon(nome)}</span>` : "";
const botao = (classe, atributos, html) => `<button type="button" class="${classe}" ${atributos}>${html}</button>`;
const texto = (esc, titulo, apoio) => `<span class="fqTexto"><b>${esc(informado(titulo))}</b>${apoio ? `<small>${esc(apoio)}</small>` : ""}</span>`;
// Na gaveta o preço fica em uma linha só: "Desde" no lugar de "A Partir de", que não cabe no botão do celular.
function preco(ctx, valor) {
    if (valor == null || valor === "") return "";
    const texto = String(typeof valor === "number" ? ctx.pecas.dinheiro(valor) : valor).replace(/^A Partir de /i, "Desde ");
    return `<span class="fqPreco">${ctx.pecas.esc(texto)}</span>`;
}
const atributo = (esc, valor) => esc(String(valor)).replace(/"/g, "&quot;");

// Toda linha tem figura: a logo oficial do órgão ou, sem ela, o ícone da categoria.
const logos = (ctx, itens, categoria) => itens.map(item => ctx.logo?.(item) || ctx.pecas.iconeCategoria?.(item.categoria || categoria || "doc") || "");

function quadro(ctx, chave, itens = ctx.quadros?.[chave] ?? [], lista = "") {
    const { esc, icon } = ctx.pecas;
    if (!itens.length && !lista) return "";
    const ordenados = [...itens].sort((a, b) => ordem.indexOf(a.tom) - ordem.indexOf(b.tom)), marcas = logos(ctx, ordenados, chave);
    const resultados = ordenados.map((item, i) => {
        const conteudo = marcas[i] + texto(esc, item.titulo, item.sub) + coluna(selo(item.tom, item.rotulo));
        return item.abre == null ? `<div class="fqLinha">${conteudo}</div>`
            : botao("fqLinha", `data-fq-abre="${atributo(esc, item.abre)}"`, conteudo + icone("arrow", icon));
    });
    return `<div class="fqQuadro">${lista}${resultados.length ? `<div class="fqCaixa">${resultados.join("")}</div>` : ""}</div>`;
}

// Cada situação é uma lista de uma coluna, com os nomes à vista. A lista longa termina em Ver Todas, que abre a gaveta com filtro.
function secoes(ctx, chave, lista) {
    const { esc, icon } = ctx.pecas;
    return lista.map(({ titulo, total, itens, todas, verTodas = "Ver Todas as", pe = "" }) => {
        const marcas = logos(ctx, itens, chave);
        return `<section class="fqGrupo">${titulo ? `<h3>${esc(titulo)}<span>${esc(total)}</span></h3>` : ""}<div class="fqCaixa">${itens.map((item, i) =>
            linha(ctx, { ...item, ...item.curto }, `data-fq-abre="${atributo(esc, item.id)}" aria-haspopup="dialog"`, marcas[i])).join("")
            + (todas ? botao("fqLink", `data-fq-abre="${atributo(esc, todas)}" aria-haspopup="dialog"`, `${verTodas} ${esc(total)}` + icone("arrow", icon)) : "")}</div>${pe}</section>`;
    }).join("");
}

// O que falta no assunto cabe em um toque e vem depois do resultado. A escolha, o preço e a confirmação ficam na gaveta.
function falta(ctx, chave) {
    const faltas = ctx.faltaNoAssunto?.(chave) ?? [], { esc, icon } = ctx.pecas;
    if (!faltas.length) return "";
    const abertas = faltas.some(f => f.estado === "disponivel");
    const nomes = faltas.map(f => f.nome);
    const marcas = [...new Map(faltas.map(f => ctx.logo?.(f) || "").filter(Boolean).map(l => [l.match(/src="([^"]+)"/)?.[1] ?? l, l])).values()].slice(0, 3);
    return botao("fqFalta", `data-fq-falta="${atributo(esc, chave)}" aria-haspopup="dialog"`,
        `<span class="fqLogos" aria-hidden="true">${marcas.join("") || ctx.pecas.iconeCategoria(chave)}</span>`
        + texto(esc, `Falta Consultar ${faltas.length}`, nomes.slice(0, 3).join(", ") + (nomes.length > 3 ? ` e mais ${nomes.length - 3}` : ""))
        + `<em>${abertas ? "Escolher" : faltas.some(f => f.estado === "restrita") ? "Pedir" : "Ver"}</em>` + icone("arrow", icon));
}

function linha(ctx, item, atributos, logo = "") {
    const { esc, icon } = ctx.pecas;
    const marca = item.selo ? coluna(selo(...item.selo)) : "";
    return botao("fqLinha", atributos, '<span class="odMarca" aria-hidden="true"></span>' + logo + texto(esc, item.titulo, item.apoio)
        + (item.valor != null ? `<b class="fqValor">${esc(item.valor)}</b>` : "") + marca + icone("arrow", icon));
}

function grupos(ctx, lista) {
    const { esc, icon } = ctx.pecas;
    const ativos = lista.filter(g => g.itens.length);
    const total = ativos.reduce((n, g) => n + g.itens.length, 0);
    if (!total) return "";
    if (total <= 5) return ativos.map(g => `<section class="fqGrupo"><h3>${esc(g.titulo)}</h3><div class="fqCaixa">${g.itens.map(item =>
        linha(ctx, item, `data-fq-item="${atributo(esc, item.id)}" aria-haspopup="dialog"`)).join("")}</div></section>`).join("");
    return `<div class="fqGrupos"><div class="fqCaixa">${ativos.map(g =>
        botao("fqLinha", `data-fq-grupo="${atributo(esc, g.id)}" aria-haspopup="dialog"`,
            (ctx.pecas.iconeCategoria?.(g.categoria) ?? "") + texto(esc, g.titulo) + `<b>${esc(g.itens.length)}</b>` + icone("arrow", icon))).join("")}</div></div>`;
}

// O que a ausência quer dizer em cada fonte e o que ela não cobre. A fonte vence a categoria.
const ausencias = {
    protestos: ["Nenhum protesto na central dos cartórios do Brasil.", ""],
    pgfn_devedores: ["Nenhum débito na lista de devedores da União.", "A lista não mostra débito parcelado, garantido ou suspenso."],
    cadin_nacional: ["Nenhuma pendência no cadastro federal de devedores.", ""],
    pge_sp_divida_ativa: ["Nenhum débito cobrado pelo Estado de São Paulo.", "Dívida em outro estado não aparece aqui."],
    pref_sp_cadin: ["Nenhuma pendência com a Prefeitura de São Paulo.", "Dívida em outra cidade não aparece aqui."],
    dividas: ["Nenhuma dívida nesta fonte.", ""],
    processos: ["Nenhum processo encontrado nesta fonte.", "Processo em segredo de justiça não aparece."],
    certidoes: ["Nenhuma pendência apontada por este órgão.", ""],
    integridade: ["O nome não está nesta lista.", ""],
    bens: ["Nenhum bem encontrado nesta fonte.", "Bem em nome de empresa ou de parente não aparece."],
    credito: ["Nenhum registro nesta base.", "Outra base pode ter registro que esta não tem."],
};
function conclusao(ctx, { chave, categoria, falhou }) {
    const { esc, icon } = ctx.pecas;
    const [frase, limite] = falhou ? ["A fonte não respondeu de forma conclusiva.", "Isso não quer dizer que não há registro."]
        : ausencias[chave] ?? ausencias[categoria] ?? ["Nenhum registro nesta fonte.", ""];
    return `<section class="fqConclusao" data-tom="${falhou ? "nao" : "ok"}">${icone(falhou ? "clock" : "check", icon)}<span><strong>${falhou ? "Sem Resposta" : "Nada Consta"}</strong>
        <span>${esc(frase)}</span>${limite ? `<small>${esc(limite)}</small>` : ""}</span></section>`;
}

function bloco(html, classe = "fqPainel") {
    const el = document.createElement("div");
    el.className = classe;
    el.innerHTML = html;
    return el;
}

function seloDoPainel(ctx, item, categoria) {
    const logo = ctx.logo?.(item);
    if (!logo) return item.categoria || categoria || "doc";
    const marca = document.createElement("div");
    marca.innerHTML = logo;
    return marca.firstElementChild;
}

function abrirItem(ctx, item, origem, voltar, categoria = origem?.closest("[data-categoria]")?.dataset.categoria) {
    const { esc, icon } = ctx.pecas;
    const acoes = (item.acoes ?? []).filter(a => typeof a?.fazer === "function");
    if (!acoes.length && item.url && ctx.abrirResultado) {
        acoes.push({ titulo: "Ver Consulta", icone: "doc", fazer: b => ctx.abrirResultado(item.url, b) });
    }
    const principal = acoes.find(a => a.principal) ?? acoes[0];
    const campos = item.dados ?? [];
    const dados = campos.length ? `<dl class="fqCaixa">${campos.map(([nome, valor]) =>
        `<div><dt>${esc(nome)}</dt><dd>${item.selo?.[1] === valor ? selo(...item.selo) : esc(informado(valor))}</dd></div>`).join("")}</dl>` : "";
    function acao(a) {
        const destaque = a === principal;
        return botao(destaque ? "fqPrincipal" : "fqLinha", `data-fq-acao="${acoes.indexOf(a)}"${a.espera ? " disabled" : ""}`,
            icone(a.icone, icon) + texto(esc, a.titulo, a.apoio) + preco(ctx, a.preco) + (destaque ? "" : icone("arrow", icon)));
    }
    const outras = acoes.filter(a => a !== principal);
    const corpo = bloco((item.topo ?? "") + (!item.topo && item.selo && !campos.some(([, valor]) => valor === item.selo[1]) ? selo(...item.selo) : "")
        // O que só o servidor sabe entra aqui depois, antes dos dados.
        + (item.extra ? '<div class="fqExtra"></div>' : "") + dados
        + (outras.length ? `<div class="fqCaixa">${outras.map(acao).join("")}</div>` : ""));
    // Item de uma lista: Anterior e Próximo trocam o conteúdo sem fechar a gaveta.
    const lista = item.lista?.() ?? [], posicao = lista.findIndex(x => x.id === item.id), varios = lista.length > 1 && posicao >= 0;
    const ir = (passo, rotulo) => `<button type="button" class="fqIr" data-fq-ir="${passo}" aria-label="${rotulo}"${lista[posicao + passo] ? "" : " disabled"}>${icone("arrow", icon)}</button>`;
    const setas = varios && bloco(ir(-1, "Imóvel Anterior") + ir(1, "Próximo Imóvel"), "fqSetas");
    const pe = principal && bloco(acao(principal), "fqPe");
    function executar(e) {
        const passo = Number(e.target.closest("[data-fq-ir]")?.dataset.fqIr);
        if (passo) {
            abrirItem(ctx, lista[posicao + passo], origem, voltar, categoria);
            const botoes = [...document.querySelectorAll(".gaveta[open] [data-fq-ir]:enabled")];
            return (botoes.find(x => Number(x.dataset.fqIr) === passo) ?? botoes[0])?.focus({ preventScroll: true });
        }
        const b = e.target.closest("[data-fq-acao]");
        if (b) acoes[b.dataset.fqAcao].fazer(b);
    }
    corpo.onclick = executar;
    if (pe) pe.onclick = executar;
    if (setas) setas.onclick = executar;
    const extra = corpo.querySelector(".fqExtra");
    window.EstudioGaveta.abrir({ tamanho: "menor", selo: seloDoPainel(ctx, item, categoria), titulo: informado(item.titulo), apoio: varios ? `Imóvel ${posicao + 1} de ${lista.length}` : item.tipo || item.apoio, corpo, pe, origem, voltar });
    // As setas ficam no topo, ao lado de fechar: o botão de baixo usa a largura toda e o preço cabe em uma linha.
    if (setas) window.EstudioGaveta.el.querySelector('[data-a="close"]').before(setas);
    if (extra) item.extra(extra, { principal: pe?.querySelector(".fqPrincipal"), vigente: () => window.EstudioGaveta.vigente(corpo),
        reabrir: () => abrirItem(ctx, item, origem, voltar, categoria) });
}

const normalizar = s => s.normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();

function abrirGrupo(ctx, grupo, origem, { massa, categoria = grupo.categoria || origem?.closest("[data-categoria]")?.dataset.categoria } = {}) {
    const { esc, icon } = ctx.pecas;
    const { itens } = grupo;
    const marcaGrupo = seloDoPainel(ctx, grupo, categoria);
    const gaveta = window.EstudioGaveta;
    const escolhidos = new Set();
    const corpo = bloco((itens.length > 8 ? '<input class="fqFiltro" type="search" placeholder="Filtrar" aria-label="Filtrar">' : "")
        + (massa?.fazer ? '<div class="fqEscolha"></div>' : "")
        + '<div class="fqLista"></div><span class="fqLeitor" role="status"></span>');
    const filtro = corpo.querySelector("input");
    const escolha = corpo.querySelector(".fqEscolha");
    const lista = corpo.querySelector(".fqLista");
    const aviso = corpo.querySelector("[role=status]");
    const pe = bloco(botao("fqPrincipal", "disabled", ""), "fqPe");
    const confirmar = pe.firstElementChild;
    // Na gaveta de pessoas ou de meses não há órgão: sem nenhuma logo, a lista fica só com o texto.
    const marcas = itens.some(item => ctx.logo?.(item)) ? logos(ctx, itens) : itens.map(() => "");
    let varios = false, vistos = 12, indices = [];

    function apoio() {
        return varios ? `${escolhidos.size} de ${itens.length} escolhidos` : itens.length === 1 ? "1 item" : itens.length + " itens";
    }
    function atualizar() {
        const n = escolhidos.size;
        gaveta.apoio(apoio());
        confirmar.disabled = !n;
        confirmar.innerHTML = n ? icone(massa.icone, icon) + esc(massa.titulo) + " " + esc(n)
            + preco(ctx, massa.preco?.([...escolhidos])) : "Escolha na Lista";
        aviso.textContent = apoio();
    }
    function listar() {
        const termo = normalizar(filtro?.value.trim() ?? "");
        indices = [];
        itens.forEach((item, i) => {
            if (!termo || normalizar([item.titulo, item.apoio, item.valor, item.selo?.[1]].join(" ")).includes(termo)) indices.push(i);
        });
        const linhas = indices.slice(0, vistos).map(i => linha(ctx, itens[i], `data-fq-indice="${i}" `
            + (varios ? `aria-pressed="${escolhidos.has(itens[i])}"` : 'aria-haspopup="dialog"'), marcas[i]));
        const resto = indices.length - vistos;
        lista.innerHTML = linhas.length ? `<div class="fqCaixa">${linhas.join("")}</div>`
            + (resto > 0 ? botao("fqLink", "data-fq-pagina", `Ver Mais ${Math.min(12, resto)} de ${resto}`) : "")
            : '<p role="status">Nada com esse nome.</p>';
        aviso.textContent = indices.length + " resultados";
    }
    function mostrar() {
        gaveta.abrir({ tamanho: "menor", selo: marcaGrupo, titulo: grupo.titulo, apoio: apoio(), corpo, pe: varios ? pe : null, origem });
    }
    function modo(ativo, focar = true) {
        varios = ativo;
        escolhidos.clear();
        escolha.innerHTML = (varios ? botao("fqLink", "data-fq-todos", "Escolher Todos") : "")
            + botao("fqLink", "data-fq-varios", varios ? "Cancelar" : "Escolher Vários");
        listar();
        gaveta.pe(varios ? pe : null);
        atualizar();
        if (focar) escolha.querySelector("button").focus();
    }
    if (filtro) filtro.oninput = () => {
        vistos = 12;
        listar();
    };
    function retorno(botao) {
        // A gaveta troca o corpo inteiro. Reanexar o mesmo nó preserva filtro, paginação e seleção.
        const y = corpo.parentElement.scrollTop;
        return () => {
            mostrar();
            corpo.parentElement.scrollTop = y;
            botao.focus({ preventScroll: true });
        };
    }
    confirmar.onclick = async () => {
        const voltar = retorno(confirmar);
        const pedido = massa.fazer([...escolhidos], confirmar);
        if (pedido?.then) await pedido;
        if (!corpo.isConnected && gaveta.el.open && gaveta.el.querySelector('[data-a="back"]')?.hidden) {
            gaveta.voltarPara(voltar);
        }
    };
    corpo.onclick = e => {
        const b = e.target.closest("button");
        if (!b) return;
        const d = b.dataset;
        if ("fqVarios" in d) return modo(!varios);
        if ("fqTodos" in d) {
            itens.forEach(item => escolhidos.add(item));
            const livres = lista.querySelectorAll('[data-fq-indice][aria-pressed="false"]');
            livres.forEach(el => el.setAttribute("aria-pressed", "true"));
            movimentoEstudio.onda([...livres].map(el => el.querySelector(".odMarca")));
            return atualizar();
        }
        if ("fqPagina" in d) {
            const primeiro = indices[vistos];
            vistos += 12;
            listar();
            lista.querySelector(`[data-fq-indice="${primeiro}"]`).focus();
            return;
        }
        if (!("fqIndice" in d)) return;
        const item = itens[d.fqIndice];
        if (varios) {
            if (!escolhidos.delete(item)) escolhidos.add(item);
            b.setAttribute("aria-pressed", String(escolhidos.has(item)));
            if (escolhidos.has(item)) movimentoEstudio.voar(b, confirmar);
            return atualizar();
        }
        if (item.fazer) return item.fazer(b, retorno(b));
        abrirItem(ctx, item, b, retorno(b), categoria);
    };
    mostrar();
    if (escolha) modo(false, false);
    else listar();
}

function chaveSugestao(ctx, chave) {
    return "fq:sugestao:" + (ctx.pessoa?.id ?? ctx.pessoaId ?? ctx.nome) + ":" + chave;
}

function sugestao(ctx, chave, acao) {
    if (!acao?.fazer) return "";
    try {
        if (sessionStorage.getItem(chaveSugestao(ctx, chave))) return "";
    } catch { /* O navegador pode bloquear armazenamento de sessão. */ }
    const { esc, icon } = ctx.pecas;
    return `<div class="fqSugestao">${botao("fqLinha", `data-fq-sugestao="${atributo(esc, chave)}"`,
        icone(acao.icone, icon) + texto(esc, acao.titulo, acao.motivo) + (preco(ctx, acao.preco) || icone("arrow", icon)))}
        ${botao("fqFechar", 'data-fq-fechar aria-label="Não Sugerir"', icone("cross", icon))}</div>`;
}

function passos(etapas, feitas) {
    const esc = valor => String(valor ?? "").replace(/[&<>"]/g, c => `&#${c.charCodeAt(0)};`);
    return `<ol class="fqPassos" aria-label="Etapas do Imóvel">${etapas.map((etapa, i) =>
        `<li${i < feitas ? " data-fq-feita" : i === feitas ? ' aria-current="step"' : ""}>
        <i aria-hidden="true">${i < feitas ? icone("check") : i + 1}</i>${i < feitas ? '<span class="fqLeitor">Concluída, </span>' : ""}${esc(etapa)}</li>`).join("")}</ol>`;
}

function ligar(el, ctx, mapa = {}) {
    const grupo = id => mapa.grupos?.find(g => String(g.id) === id);
    const itens = mapa.itens ?? mapa.grupos?.flatMap(g => g.itens) ?? [];
    function clicar(e) {
        const b = e.target.closest("button");
        if (!b || !el.contains(b)) return;
        const d = b.dataset;
        if ("fqAbre" in d && Object.hasOwn(mapa.abre ?? {}, d.fqAbre)) return mapa.abre[d.fqAbre]?.(b);
        if ("fqFalta" in d) ctx.completarAssunto(d.fqFalta, b);
        else if ("fqGrupo" in d) {
            const g = grupo(d.fqGrupo);
            if (g) abrirGrupo(ctx, g, b, { massa: g.massa });
        } else if ("fqItem" in d) {
            const item = itens.find(x => String(x.id) === d.fqItem);
            if (item) abrirItem(ctx, item, b);
        } else if ("fqSugestao" in d) {
            mapa.sugestao?.fazer?.(b);
        } else if ("fqFechar" in d) {
            const cartao = b.closest(".fqSugestao");
            const chave = cartao.querySelector("[data-fq-sugestao]").dataset.fqSugestao;
            try {
                sessionStorage.setItem(chaveSugestao(ctx, chave), "1");
            } catch { /* Ainda é possível fechar o cartão. */ }
            const botoes = [...el.querySelectorAll("button:enabled:not([hidden])")];
            const posicao = botoes.indexOf(b);
            const destino = botoes[posicao + 1] ?? botoes[posicao - 2] ?? ctx.botaoPrincipal?.();
            cartao.remove();
            destino?.focus({ preventScroll: true });
        }
    }
    el.addEventListener("click", clicar);
    return () => el.removeEventListener("click", clicar);
}

export const partes = { quadro, falta, secoes, grupos, abrirGrupo, abrirItem, sugestao, passos, preco, ligar, conclusao };
export { plural, busca, limpo as texto };
