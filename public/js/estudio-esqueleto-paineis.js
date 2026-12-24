// As páginas Blade substituem o documento inteiro. Durante a navegação use
// as grades do próprio destino, isoladas dos estilos da página ainda aberta.
(() => {
    "use strict";
    const { barra, caixa, repetir, anunciar } = esqueletoEstudio;
    const icone = nome => `<span data-icon="${nome}"></span>`;
    const destinos = {
        "/app/relatorios/historico": relatorios,
        "/app/arquivos": documentos,
        "/app/monitoramento": monitoramento,
        "/app/tarefas": tarefas,
        "/app/perfil/equipe": equipe,
        "/app/planos": planos,
    };
    const chave = caminho => "od-estudio-listas:" + caminho;
    // Só quantidades. Os filtros, os dados da conta e os valores não são copiados.
    if (document.body.dataset.painel && destinos[location.pathname] && location.search === "?estudio=1") {
        const contar = seletor => document.querySelectorAll(seletor).length;
        const quantidades = {
            itens: document.querySelector(".reportList")?.querySelectorAll("article").length
                ?? document.querySelector(".relPedidos")?.querySelectorAll(".relPedido").length ?? contar("#list .entry"),
            convites: contar(".reportList + h2 + .reportList article"),
            alertas: contar("#avisos > article"),
            ofertas: contar(".relCards article, .studioPlans article"),
            paginacao: contar(".pagination"),
        };
        try { sessionStorage.setItem(chave(location.pathname), JSON.stringify(quantidades)); } catch {}
    }
    function quantidades(caminho) {
        let ultima;
        try { ultima = JSON.parse(sessionStorage.getItem(chave(caminho))); } catch {}
        return (nome, padrao = 0) => {
            const n = ultima?.[nome];
            return Number.isSafeInteger(n) && n >= 0 && n <= 500 ? n : padrao;
        };
    }

    const acao = (simbolo, texto, longo) => `<a class="primary">${icone(simbolo)}${texto}<span class="studioWide">${longo}</span></a>`;
    const resumo = html => `<div id="summary">${html}</div>`;
    const busca = texto => `<label class="search">${icone("busca")}<input type="search" placeholder="${texto}"></label>`;
    const selecionar = (...opcoes) => `<select>${opcoes.map(texto => `<option>${texto}</option>`).join("")}</select>`;
    const pagina = n => n("paginacao") ? `<div class="pagination">${caixa(144, matchMedia("(pointer:coarse)").matches ? 40 : 30)}</div>` : "";
    const nome = j => barra([176, 142, 158, 131][j % 4], 13);
    const alvo = j => `<div class="reportTarget">${caixa(42)}<div><h2>${nome(j)}</h2><small>${barra(154)}</small></div></div>`;
    const linhas = (total, item) => total ? repetir(total, item) : `<div class="empty">${barra(197)}</div>`;

    function relatorios(n) {
        // Os seis pedidos na ordem da página. O valor de cada um vem da conta.
        const tipos = [
            ["Uma Empresa ou Uma Lista", "Checagem de Empresa", "Dívidas, cobranças, trabalhista e processos", "Por Empresa"],
            ["Pessoa ou Empresa", "Essencial", "Cadastro, certidões, processos e restrições"],
            ["Pessoa ou Empresa", "Completo", "O Essencial com score, negativações e renda"],
            ["Pessoa ou Empresa", "Busca de Bens", "Imóveis, veículos e empresas ligadas"],
            ["Imóvel", "Compra de Imóvel", "Matrícula, vendedor e riscos da compra"],
            ["Pessoa ou Empresa", "Inquilino", "Crédito, processos de locação e parecer"],
        ];
        const cartoes = tipos.slice(0, n("ofertas", tipos.length)).map(([para, nome, texto, rotulo], j) =>
            `<article class="relCard"><span class="relIco">${caixa(22)}</span>
            <div class="relNome"><p class="rot"${j ? "" : ' data-curto="Empresa ou Lista"'}><span>${para}</span></p><h3>${nome}</h3></div>${j ? "" : '<span class="selo and relNovo">Novo</span>'}
            <p class="relDesc">${texto}</p><div class="relPe"><div class="relPreco"><p class="rot">${rotulo || "A Partir de"}</p>
            <p class="dado">${barra(78)}</p></div>${j ? "" : '<div class="relPrazo"><p class="rot">Pronto em</p><p class="dado">Até 5 Min</p></div>'}
            <a class="primary relBotao">Pedir</a><span class="relSeta">${icone("arrow")}</span></div></article>`).join("");
        const total = n("itens", 20);
        const pedidos = total ? `<div class="relCabeca"><span>Pedido</span><span>Estado</span><span>Pedido em</span><span>Valor</span></div>`
            + repetir(total, j => `<a class="relPedido"><span class="relIco cinza">${caixa(20)}</span>
            <span class="relQuem"><span class="dado">${nome(j)}</span><span class="rot">${barra(120)}</span></span>
            <span class="relEstado">${caixa(96, 28, 99)}</span><span class="relQuando">${barra(96)}</span>
            <span class="relValor"><span class="dado">${barra(64)}</span></span><span class="relSeta">${icone("arrow")}</span></a>`)
            : `<div class="empty">${barra(197)}</div>`;
        return {
            actions: `<a class="secondary">Meus Pedidos (${barra(17)})</a>`,
            intro: "<p>Relatórios prontos de uma pessoa, empresa ou imóvel. O valor aparece antes de confirmar.</p>",
            conteudo: `<section class="relPedir"><h2>Pedir um Relatório</h2><div class="relCards">${cartoes}</div></section>
                <section id="pedidos" class="relMeus"><div class="relMeusTopo"><h2>Meus Pedidos</h2>
                <div class="relBusca">${busca("Nome, CPF ou CNPJ")}</div></div>
                <nav class="relChips"><a aria-current="page">Todos</a><a>Em Andamento</a><a>Prontos</a><a>Com Apontamentos</a></nav>
                <div class="relPedidos">${pedidos}</div>${pagina(n)}</section>`,
        };
    }
    const filtros = (itens, documento = false) => `<div class="flex" id="chips">${itens.map(([id, texto], j) =>
        `<button aria-pressed="${j === 0}">${icone(id)}${texto}${documento ? `<strong>${barra(16)}</strong>` : barra(16)}</button>`).join("")}</div>`;
    function documentos(n) {
        const itens = linhas(n("itens", 20), j => `<div class="entry">
            <button class="open">${caixa(42)}<span class="file-name"><b>${nome(j)}</b></span></button>
            <div class="context"><strong>${barra(96)}</strong><small>${barra(82)}</small></div>
            <time class="date">${barra(83)}</time><a class="down">${caixa(20)}<span class="pc">${barra(46)}</span></a></div>`);
        return {
            actions: acao("upload", "Enviar", "arquivos"),
            intro: resumo(`<div class="line"><span>Armazenamento</span><a>Gerenciar</a></div>
                <div><b>${barra(73)}</b> usados de ${barra(56)}</div><div class="track"></div>`),
            conteudo: `<form class="flex" id="bar"><div class="search"><input type="search" id="q" placeholder="Buscar documentos">
                <button>${icone("busca")}<span class="pc">Buscar</span></button></div>
                ${filtros([["folder", "Todos"], ["certificate", "Comprovantes"], ["list", "Relatórios"], ["upload", "Enviados"]], true)}
                </form><div class="line results">${barra(117)}<span>Mais recentes primeiro</span></div>
                <div id="list" class="panel"><div class="columns"><span>Documento</span><span>Detalhes</span><span>Modificação</span><span>Ações</span></div>
                ${itens}</div>${pagina(n)}`,
        };
    }
    function monitoramento(n) {
        const botao = '<a class="primary acompanhar">' + icone("plus") + 'Acompanhar Pessoa ou Empresa</a>';
        const indicadores = ["Acompanhando", "Por Mês", "Limite do Mês"].map((texto, i) => {
            const tag = i === 2 ? "button" : "div";
            return `<${tag}><span class="ico" data-icon="${["users", "wallet", "calendar"][i]}"></span>
                <span>${texto}</span><strong>${barra(89, 16)}</strong><span>${barra(96)}</span></${tag}>`;
        }).join("");
        const avisos = n("alertas");
        const novidades = avisos ? `<div id="avisos">${repetir(avisos, () => `<article class="panel monAviso">
            <div class="monChamada">${caixa(42)}<div><h3>${barra(148, 14)}</h3><b>${barra(184)}</b><small>${barra(157)}</small></div></div>
            <dl>${repetir(2, () => `<div><dt>${barra(84)}</dt><dd>${barra(91)}</dd></div>`)}</dl>
            <div class="monAcoes"><button>${barra(104)}</button><button>${barra(121)}</button></div></article>`)}</div>`
            : `<div class="panel monVazio">${caixa(42)}<div><b>${barra(171, 14)}</b><small>${barra(199)}</small></div></div>`;
        const colunas = ["Monitorado", "Itens", "Frequência", "Próxima", "Por Mês", "Situação"];
        const itens = linhas(n("itens", 7), j => `<div class="entry">
            <button class="open">${caixa(42)}<span><b>${nome(j)}</b><small>${barra(143)}</small></span></button>
            <div class="monIcones">${repetir(3, () => caixa(30))}</div>
            ${colunas.slice(2, 5).map(rotulo => `<div class="monDado"><small>${rotulo}</small>${barra(74)}</div>`).join("")}
            <div class="tag">${barra(73)}</div><span class="end">${caixa(17)}</span></div>`);
        return {
            actions: botao, intro: "",
            conteudo: `<section class="monResumo">${indicadores}</section>
                <section class="monMudancas"><h2>O Que Mudou</h2>${novidades}</section>
                <div class="flex" id="bar"><div class="flex" id="chips">${["Todos", "Com Aviso", "Pausados"].map((texto, i) =>
                    `<button aria-pressed="${i === 0}">${texto} <span>${barra(13)}</span></button>`).join("")}</div>
                <div class="search">${icone("busca")}<input type="search" placeholder="Nome, CPF ou CNPJ"></div></div>
                <div class="line results">${barra(140)}</div>
                <div id="list" class="panel mon"><div class="columns">${colunas.map(c => `<span>${c}</span>`).join("")}</div>
                ${itens}</div><div class="bottom"><a>${icone("clock")}Histórico</a><a>${icone("users")}Gerenciar Grupos e Limites</a></div>`,
        };
    }
    function tarefas(n) {
        const itens = linhas(n("itens", 20), j => `<article>
            <div class="reportTarget">${caixa(19, 19, "50%")}<div><b>${nome(j)}</b><small>${barra(107)}</small></div></div>
            <div>${barra(75)}<small>${barra(93)}</small></div><a class="secondary">Abrir tarefa</a></article>`);
        return {
            actions: acao("plus", "Nova", "tarefa"),
            intro: resumo(`<b>${barra(25)}</b> em aberto <b>${barra(22)}</b> em atraso`),
            conteudo: `<div class="reportFilters">${busca("Buscar tarefa")}${selecionar("Minhas tarefas", "Toda a equipe")}
                ${selecionar("Em aberto", "Em atraso", "Todas as situações")}
                <div class="flex"><button class="primary">Filtrar</button><a>Limpar</a></div></div>
                <div class="reportList">${itens}</div>${pagina(n)}`,
        };
    }
    function equipe(n) {
        const total = n("itens", 4);
        const membros = linhas(total, j =>
            `<article>${alvo(j)}<div>${barra(95)}</div><a class="secondary">Ver atividade</a></article>`);
        const convites = repetir(n("convites", 1), j =>
            `<article><b>${nome(j)}</b><div>${barra(94)}</div><small>${barra(116)}</small></article>`);
        return {
            actions: acao("plus", "Convidar", "membro"),
            intro: resumo(`<b>${barra(22)}</b> ${total === 1 ? "membro" : "membros"} <a class="link">Gerenciar equipe</a>`),
            conteudo: `<div class="reportList">${membros}</div>${convites ? `<h2>Convites pendentes</h2><div class="reportList">${convites}</div>` : ""}`,
        };
    }
    function planos(n) {
        // Não antecipe o plano vigente, as cotas, as condições ou os preços.
        const comuns = [1, 3, 2, 3, 1], escritorio = [1, 3, 2, 3, 3, 1], investigacao = [3, 2, 2, 3, 1];
        const ofertas = [
            ["Gratuito", [3, 2, 2, 1]], ["Essencial", comuns], ["Profissional", comuns],
            ["Escritório", escritorio], ["Comercial", escritorio],
            ["Investigação 5", investigacao], ["Investigação 15", investigacao], ["Investigação 50", investigacao],
        ];
        // Os benefícios médios só ocupam uma segunda linha em cartões estreitos.
        function beneficio(tamanho) {
            const extra = tamanho === 1 ? "" : `<span class="${tamanho === 2 ? "es-segunda" : ""}">${barra("53%")}</span>`;
            return `<li>${barra(tamanho === 1 ? "65%" : "92%")}${extra}</li>`;
        }
        const cartoes = repetir(n("ofertas", ofertas.length), j => {
            const [nome, itens] = ofertas[j] || [barra(132), comuns];
            return `<article><h2>${nome}</h2><p><b>${barra(111)}</b> / mês</p>
                <ul>${itens.map(beneficio).join("")}</ul><a class="secondary"><span>${barra(100)}</span></a></article>`;
        });
        return {
            actions: '<a class="primary">Assinatura</a>',
            intro: resumo(`Plano atual <b>${barra(101)}</b>`),
            conteudo: `<div class="studioPlans">${cartoes}</div>`,
        };
    }

    // Carregue a folha antes do clique, sem vazar as regras de .entry, .wrap e
    // dos formulários para o acervo, a carteira ou o catálogo de Consultas.
    const destino = document.createElement("div");
    destino.id = "esDestino";
    destino.hidden = true;
    const raiz = destino.attachShadow({ mode: "open" });
    const folha = document.createElement("link");
    folha.rel = "stylesheet";
    folha.href = document.currentScript.dataset.estilo;
    const estilo = nome => document.querySelector(`head > link[href^="/css/estudio-${nome}.css"]`).cloneNode();
    const painel = document.createElement("section");
    painel.className = "es-painel";
    raiz.append(estilo("base"), folha, estilo("esqueleto"), painel);
    document.body.append(destino);

    let restaurar;
    function limpar() {
        restaurar?.();
        restaurar = null;
    }
    window.addEventListener("click", evento => {
        if (evento.defaultPrevented || evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
        const link = evento.target.closest("#rail nav a[href]");
        if (!link || link.hasAttribute("download") || link.target && link.target !== "_self") return;
        const url = new URL(link.href);
        const montar = destinos[url.pathname];
        if (!montar || url.origin !== location.origin || url.searchParams.get("estudio") !== "1") return;
        limpar();
        const { railOpen, setHeader } = navegacaoEstudio.ativa;
        railOpen(false);
        const titulo = document.getElementById("studioHeading");
        const acoes = document.getElementById("studioActions");
        const caminho = [...titulo.childNodes], botoes = [...acoes.childNodes];
        const selecionados = [...document.querySelectorAll("#rail nav .selected")];
        const atuais = [...document.querySelectorAll("#rail nav [aria-current]")]
            .map(el => [el, el.getAttribute("aria-current")]);
        const inerte = acoes.inert;
        const inicio = titulo.querySelector(".studioHome");
        const oculto = inicio?.hidden;
        const conteudo = [...document.querySelectorAll("body > :is(main, #odstudio, .workspace):not([inert])")];
        const tela = montar(quantidades(url.pathname));
        painel.dataset.painel = link.title;
        painel.innerHTML = `<div class="wrap" inert><div class="line intro">${tela.intro}</div>${tela.conteudo}</div>`;
        iconeEstudio.aplicar(painel);
        setHeader(link.title, { actions: tela.actions });
        iconeEstudio.aplicar(acoes);
        acoes.inert = true;
        selecionados.forEach(el => el.classList.remove("selected"));
        atuais.forEach(([el]) => el.removeAttribute("aria-current"));
        link.setAttribute("aria-current", "page");
        link.classList.add("selected");
        conteudo.forEach(el => el.inert = true);
        destino.hidden = false;
        destino.scrollTop = 0;
        const { encerrar } = anunciar(painel, link.title);
        restaurar = () => {
            encerrar();
            destino.hidden = true;
            painel.replaceChildren();
            titulo.replaceChildren(...caminho);
            if (inicio) inicio.hidden = oculto;
            acoes.replaceChildren(...botoes);
            acoes.inert = inerte;
            link.classList.remove("selected");
            link.removeAttribute("aria-current");
            atuais.forEach(([el, valor]) => el.setAttribute("aria-current", valor));
            selecionados.forEach(el => el.classList.add("selected"));
            conteudo.forEach(el => el.inert = false);
        };
        // O navegador continua a abertura normal do link e controla o histórico.
    });
    window.addEventListener("pageshow", limpar);
    window.addEventListener("pagehide", limpar);
    window.addEventListener("hashchange", limpar, true);
    window.addEventListener("keydown", evento => { if (evento.key === "Escape") limpar(); });
})();
