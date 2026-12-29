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
        "/app/processos/studio": processos,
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
            produtos: contar(".conCard"),
            situacoes: contar(".conLinha"),
            paginacao: contar(".pagination"),
        };
        try { sessionStorage.setItem(chave(location.pathname), JSON.stringify(quantidades)); } catch {}
    }
    function quantidades(caminho) {
        let ultima;
        try { ultima = JSON.parse(sessionStorage.getItem(chave(caminho))); } catch {}
        const numero = (n, padrao) => Number.isSafeInteger(n) && n >= 0 && n <= 500 ? n : padrao;
        const ler = (nome, padrao = 0) => numero(ultima?.[nome], padrao);
        // As linhas de cada texto do Início de Processos, guardadas por estudio-processos.js.
        ler.linhas = (nome, padrao = []) => {
            const lista = ultima?.linhas?.[nome];
            if (!Array.isArray(lista)) return typeof lista === "number" ? numero(lista, padrao) : padrao;
            return lista.slice(0, 20).map(item => Array.isArray(item) ? item.slice(0, 2).map(n => numero(n, 1)) : numero(item, 1));
        };
        return ler;
    }

    const acao = (simbolo, texto, longo) => `<a class="odBotao principal">${icone(simbolo)}${texto}<span class="studioWide">${longo}</span></a>`;
    const resumo = html => `<div id="summary">${html}</div>`;
    const busca = texto => `<label class="search">${icone("busca")}<input type="search" placeholder="${texto}"></label>`;
    const selecionar = (...opcoes) => `<select>${opcoes.map(texto => `<option>${texto}</option>`).join("")}</select>`;
    const pagina = n => n("paginacao") ? `<div class="pagination">${caixa(144, matchMedia("(pointer:coarse)").matches ? 40 : 30)}</div>` : "";
    const nome = j => barra([176, 142, 158, 131][j % 4], 13);
    const alvo = j => `<div class="reportTarget">${caixa(42)}<div><h2>${nome(j)}</h2><small>${barra(154)}</small></div></div>`;
    const linhas = (total, item) => total ? repetir(total, item) : vazioEstudio.espera();

    // Relatórios com o Conhecer. O servidor marca o menu quando a conta já vê a página nova, e os
    // textos são os de _relatorios-conhecer.blade.php.
    const folhaConhecer = document.getElementById("rail")?.dataset.conhecerFolha;
    function conhecer(n) {
        const arte = nome => `<svg class="conArte" data-arte="${nome}"></svg>`;
        const seta = '<svg class="conSeta" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7"/></svg>';
        const certo = '<svg viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';
        const produtos = [
            ["PJ", "Conhecer Empresa", "Ela é confiável?", "empresa", "Resposta em uma palavra", "Processos, dívidas e sócios", "PDF com comprovantes"],
            ["PF", "Conhecer Pessoa", "Posso confiar nela?", "pessoa", "Resposta em uma palavra", "Processos e dívidas", "PDF com comprovantes"],
            ["bens", "Encontrar Bens", "O que ela tem para pagar?", "bens", "Imóveis, terras e marcas", "Empresas em que é sócia", "PDF com comprovantes"],
            ["imovel", "Conhecer Imóvel", "Posso comprar?", "imovel", "Dono e dívidas na matrícula", "Situação de quem vende", "O que fazer antes de assinar"],
        ];
        const situacoes = [["Contratar Fornecedor", "Está tudo em dia?", "fornecedor"], ["Aprovar Inquilino", "Vai pagar o aluguel?", "inquilino"],
            ["Cobrar Devedor", "Vale a pena cobrar?", "devedor"], ["Checagem de Empresa", "Tem uma lista de CNPJs?", "empresa"]];
        return `<div class="odPilulas conFiltro">${["Todos", "Empresa", "Pessoa", "Imóvel"].map((nome, j) => `<button class="odPilula" aria-pressed="${!j}">${nome}</button>`).join("")}</div>
            <div class="conOferta"><section class="conCards">${produtos.slice(0, n("produtos", produtos.length)).map(([tipo, nome, pergunta, cena, ...itens]) =>
                `<article class="conCard" data-tipo="${tipo}"><div class="conCena">${arte(cena)}</div><div class="conTexto"><h3>${nome}</h3><p class="conPergunta">${pergunta}</p>
                <ul>${itens.map(item => `<li>${certo}${item}</li>`).join("")}</ul><div class="conPreco"><p class="rot">${tipo === "bens" ? "A Partir de" : "Preço"}</p>
                <p class="conValor"><b>${barra(64)}</b></p><p class="conExtra">${barra(130)}</p></div></div>
                <a class="odBotao principal conPedir"><span>Pedir</span></a>${seta}</article>`).join("")}</section>
            <section class="conSituacoes"><h2>Para Cada Situação</h2><div class="conLinhas">${situacoes.slice(0, n("situacoes", situacoes.length)).map(([nome, pergunta, cena], j) =>
                `<button class="conLinha" ${j === 3 ? "data-checagem" : ""}><span class="conCena">${arte(cena)}</span><span class="conTexto"><b class="conNome">${nome}</b>
                <span class="conPergunta">${pergunta}</span><b class="conValor">${barra(56)}</b></span>${seta}</button>`).join("")}</div></section></div>
            <section class="conBreve"><h2>Em Breve</h2><ul><li>Acompanhar Carteira</li><li>Grupo Econômico</li><li>Comprar Empresa</li></ul></section>
            <section class="conRecebe"><div class="conRecebeTopo"><h2>O Que Você Recebe</h2><button class="odBotao">Ver Exemplo</button></div>
            <div class="conProvas">${repetir(3, () => `<article>${caixa("100%", 104, 12)}<div class="es-texto">${barra("80%")}${barra("95%")}</div></article>`)}</div></section>`;
    }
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
            <a class="odBotao relBotao">Pedir</a><span class="relSeta">${icone("arrow")}</span></div></article>`).join("");
        const total = n("itens", 20);
        const pedidos = total ? `<div class="relCabeca"><span>Pedido</span><span>Estado</span><span>Pedido em</span><span>Valor</span></div>`
            + repetir(total, j => `<a class="relPedido"><span class="relIco cinza">${caixa(20)}</span>
            <span class="relQuem"><span class="dado">${nome(j)}</span><span class="rot">${barra(120)}</span></span>
            <span class="relEstado">${caixa(96, 28, 99)}</span><span class="relQuando">${barra(96)}</span>
            <span class="relValor"><span class="dado">${barra(64)}</span></span><span class="relSeta">${icone("arrow")}</span></a>`)
            : vazioEstudio.espera();
        return {
            actions: `<a id="meusPedidos" class="odBotao"><span class="studioWide">Meus Pedidos (${barra(17)})</span><span class="studioShort">Pedidos</span></a>`,
            intro: folhaConhecer ? "" : "<p>Relatórios prontos de uma pessoa, empresa ou imóvel. O valor aparece antes de confirmar.</p>",
            conteudo: `${folhaConhecer ? conhecer(n) : `<section class="relPedir"><h2>Pedir um Relatório</h2><div class="relCards">${cartoes}</div></section>`}
                <section id="pedidos" class="relMeus"><div class="relMeusTopo"><h2>Meus Pedidos</h2>
                <div class="relBusca">${busca("Nome, CPF ou CNPJ")}</div></div>
                <nav class="odPilulas"><a class="odPilula" aria-current="true">Todos</a><a class="odPilula">Em Andamento</a><a class="odPilula">Prontos</a><a class="odPilula">Com Apontamentos</a></nav>
                <div class="relPedidos">${pedidos}</div>${pagina(n)}</section>`,
        };
    }
    // A tela do Conhecer, aberta por Meus Pedidos: a espera ou o resultado, com o nome que a linha já mostra.
    const esperando = pedido => /Na Fila|Em Andamento/.test(pedido.querySelector(".relEstado").textContent);
    function resultadoConhecer(pedido) {
        const pj = pedido.querySelector(".rot").textContent.includes("Empresa");
        const nomeDele = document.createElement("i");
        nomeDele.textContent = pedido.querySelector(".dado").textContent.trim();
        const quem = `<div class="crQuem"><span class="crIniciais"${pj ? "" : ' data-pessoa="PF"'}></span><div><p class="crNome">${nomeDele.innerHTML}</p><p class="crDoc">${barra(150)}</p></div></div>`;
        const quadro = `<div class="crQuadro" data-pessoa="${pj ? "PJ" : "PF"}"><div class="crDesenho">${caixa("100%", "100%", 20)}</div><div class="crLinhas">${repetir(6, () =>
            `<div class="crLinha"><span class="crTexto">${barra(130)}${barra(170, 18)}</span>${caixa(30, 30, "50%")}</div>`)}</div></div>`;
        // Quem falhou ou espera a data não tem resultado: o esqueleto é o do recado.
        const [tom, recado] = Object.entries({ "Aguardando Dados": ["conferir", "Falta a Data de Nascimento"], "Não Concluído": ["sem", "Relatório Não Concluído"] })
            .find(([estado]) => pedido.querySelector(".relEstado").textContent.includes(estado))?.[1] || [];
        if (recado) return { actions: "", html: `<div class="wrap" inert><div class="crTela" data-estado="${tom === "sem" ? "falhou" : "nascimento"}"><section class="crEspera">${quem}
            <div class="crPalco crRecado"><span class="crBola" data-tom="${tom}"></span><h2>${recado}</h2><p>${barra(260)}</p></div></section></div></div>` };
        const cartao = (titulo, corpo, classe = "") => `<section class="crCard ${classe}"><header><h2>${titulo}</h2></header>${corpo}</section>`;
        const texto = `<span class="crTexto">${barra(190, 16)}${barra(240)}</span>`;
        return { actions: "", html: `<div class="wrap" inert><div class="crTela" data-estado="${esperando(pedido) ? "espera" : "pronto"}">${esperando(pedido)
            ? `<section class="crEspera">${quem}<div class="crPalco"><div class="crPassoAPasso">${quadro}</div><div class="crLado"><div class="crAnel">${caixa("100%", "100%", "50%")}</div>
                <div class="crAgora"><h2>Consultando</h2>${barra(200)}</div></div></div></section>`
            : `<nav class="odAbas colunas crAbas">${["doc", "busca", "list", pj ? "users" : "empresa", "clock"].map((desenho, i) => `<span class="odAba"${i ? "" : ' aria-current="page"'}>${icone(desenho)}${
                ["Resposta", "Achados", "Fontes", pj ? "Sócios" : "Empresas", "Mudanças"][i]}</span>`).join("")}</nav>
              <section class="crPalco"><div class="crDentro"><div class="crResposta">${quem}<p class="crPergunta">${barra(220)}</p>
                <div class="crVeredito">${caixa("var(--cr-bola)", "var(--cr-bola)", "50%")}${barra(210, 34)}</div><p class="crFrase">${barra("88%")}<br>${barra("46%")}</p>
                <div class="crVidros">${caixa(146, 46, 12)}${caixa(148, 46, 12)}</div></div>${quadro}</div></section>
              <div class="crDentro crCorpo">${cartao("Próximos Passos", `<div>${repetir(3, () => `<div class="crPasso">${caixa(40, 38, 11)}${texto}</div>`)}</div>`, "crPassos")}
                <div data-fora>${cartao("Tudo Que Encontramos", `<div class="crItens">${repetir(3, () => `<div class="crItem">${caixa(52)}${texto}</div>`)}</div>`)}</div></div>`}</div></div>` };
    }
    const filtros = itens => `<div class="odPilulas" id="chips">${itens.map(([id, texto], j) =>
        `<button class="odPilula" aria-pressed="${j === 0}">${icone(id)}${texto} ${barra(16)}</button>`).join("")}</div>`;
    function documentos(n) {
        const itens = linhas(n("itens", 20), j => `<div class="entry">
            <button class="open">${caixa(42)}<span class="file-name"><b>${nome(j)}</b></span></button>
            <div class="context"><strong>${barra(96)}</strong><small>${barra(82)}</small></div>
            <time class="date">${barra(83)}</time><a class="down">${caixa(20)}<span class="pc">${barra(46)}</span></a></div>`);
        return {
            actions: acao("upload", "Enviar", "arquivos"),
            intro: resumo(`<div class="line"><span>Armazenamento</span><a>Gerenciar</a></div>
                <div><b>${barra(73)}</b> usados de ${barra(56)}</div><div class="track"></div>`),
            conteudo: `<form class="flex" id="bar"><div class="search">${icone("busca")}<input type="search" id="q" placeholder="Buscar documentos">
                <button class="odBotao">Buscar</button></div>
                ${filtros([["folder", "Todos"], ["certificate", "Comprovantes"], ["list", "Relatórios"], ["upload", "Enviados"]])}
                </form><div class="line results">${barra(117)}<span>Mais recentes primeiro</span></div>
                <div id="list" class="panel"><div class="columns"><span>Documento</span><span>Detalhes</span><span>Modificação</span><span>Ações</span></div>
                ${itens}</div>${pagina(n)}`,
        };
    }
    function monitoramento(n) {
        const botao = '<a class="odBotao principal principalEmbaixo">' + icone("plus") + 'Acompanhar Pessoa ou Empresa</a>';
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
            : vazioEstudio.espera(false, true);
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
                <div class="flex" id="bar"><div class="odPilulas" id="chips">${["Todos", "Com Aviso", "Pausados"].map((texto, i) =>
                    `<button class="odPilula" aria-pressed="${i === 0}">${texto} <span>${barra(13)}</span></button>`).join("")}</div>
                <div class="search">${icone("busca")}<input type="search" placeholder="Nome, CPF ou CNPJ"></div></div>
                <div class="line results">${barra(140)}</div>
                <div id="list" class="panel mon"><div class="columns">${colunas.map(c => `<span>${c}</span>`).join("")}</div>
                ${itens}</div><div class="bottom"><a>${icone("clock")}Histórico</a><a>${icone("users")}Gerenciar Grupos e Limites</a></div>`,
        };
    }
    function tarefas(n) {
        const itens = linhas(n("itens", 20), j => `<article>
            <div class="reportTarget">${caixa(19, 19, "50%")}<div><b>${nome(j)}</b><small>${barra(107)}</small></div></div>
            <div>${barra(75)}<small>${barra(93)}</small></div><a class="odBotao">Abrir tarefa</a></article>`);
        return {
            actions: acao("plus", "Nova", "tarefa"),
            intro: resumo(`<b>${barra(25)}</b> em aberto <b>${barra(22)}</b> em atraso`),
            conteudo: `<div class="reportFilters linhaUnica">${busca("Buscar tarefa")}${selecionar("Minhas tarefas", "Toda a equipe")}
                ${selecionar("Em aberto", "Em atraso", "Todas as situações")}
                <div class="flex"><button class="odBotao">Filtrar</button><a class="odLink">Limpar</a></div></div>
                <div class="reportList">${itens}</div>${pagina(n)}`,
        };
    }
    function equipe(n) {
        const total = n("itens", 4);
        const membros = linhas(total, j =>
            `<article>${alvo(j)}<div>${barra(95)}</div><a class="odBotao">Ver atividade</a></article>`);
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
                <ul>${itens.map(beneficio).join("")}</ul><a class="odBotao"><span>${barra(100)}</span></a></article>`;
        });
        return {
            actions: '<a class="odBotao principal principalEmbaixo">Assinatura</a>',
            intro: resumo(`Plano atual <b>${barra(101)}</b>`),
            conteudo: `<div class="studioPlans">${cartoes}</div>`,
        };
    }

    // O Início de Processos, na mesma marcação de estudio-processos.js. Datas da
    // semana vêm do calendário de São Paulo, e os dados da carteira viram barras.
    const tracosProcessos = {
        next: "M4 12h16m-7-7 7 7-7 7",
        outward: "M6 18 18 6M7 6h11v11",
        timeline: "M6 8v8M9 5a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM9 19a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM13 5h8M13 19h8M13 12h5",
        panelView: "M3 4h18v16H3zM14 4v16",
        inbox: "M3 13l3-9h12l3 9v7H3zM3 13h5l2 3h4l2-3h5",
        agenda: "M3 5h18v16H3ZM7 3v4m10-4v4M3 10h18M7 14h1m3 0h1m3 0h1m-9 3h1m3 0h1",
        map: "M10 6a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm11 6a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM10 18a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM10 7l5 4m-5 6 5-4",
    };
    const svg = nome => iconeEstudio(nome, tracosProcessos);
    const botao = (texto, classe = "odBotao", simbolo = "") => `<button type="button" class="${classe}">${simbolo ? svg(simbolo) : ""}${texto}</button>`;
    function linhasDe(total, ultima) {
        const linhas = Math.max(1, total || 1);
        return Array.from({ length: linhas }, (_, j) => barra(j < linhas - 1 ? "94%" : ultima)).join("<br>");
    }
    const pendente = acao => `<div class="empt" aria-hidden="true">${caixa(26)}<span>${barra(195)}</span>
        ${acao ? `<button type="button" class="odLink" inert>${barra(86)}</button>` : ""}</div>`;
    const semana = "domingo segunda-feira terça-feira quarta-feira quinta-feira sexta-feira sábado".split(" ");
    const meses = "jan fev mar abr mai jun jul ago set out nov dez".split(" ");
    function processos(n) {
        const hoje = new Intl.DateTimeFormat("en-CA", { timeZone: "America/Sao_Paulo", year: "numeric", month: "2-digit", day: "2-digit" }).format(new Date());
        const data = s => new Date(s + "T12:00:00");
        const dia = s => semana[data(s).getDay()];
        const curto = s => `${s.slice(-2)} ${meses[data(s).getMonth()]}`;
        const iso = d => [d.getFullYear(), String(d.getMonth() + 1).padStart(2, "0"), String(d.getDate()).padStart(2, "0")].join("-");
        const deslocar = (s, k) => { const d = data(s); d.setDate(d.getDate() + k); return iso(d); };
        const inicio = deslocar(hoje, -((data(hoje).getDay() + 6) % 7));
        const num = digitos => `<span class="num">${barra(digitos + 1 + "ch")}</span>`;
        const naoLidas = n("naoLidas"), foco = n("foco", 2), destaque = n("destaque");
        const [titulo = 1, texto = 2] = n.linhas("foco"), noticias = n.linhas("noticias", [[1, 1], [1, 1], [1, 1], [1, 1]]);
        const compromissos = n.linhas("compromissos", [1, 1, 1, 1]), [destaqueTitulo = 1, destaqueTexto = 1] = n.linhas("destaque");
        // As abas de updateBar(): ícone, rótulo e a contagem de não lidas.
        const abas = [["Visão geral", "panelView"], ["Movimentações", "inbox"], ["Processos", "timeline"], ["Prazos", "agenda"], ["Quadro", "map"]]
            .map(([aba, icone], j) => `<button type="button" class="odAba"${j ? "" : ' aria-current="page"'}>${svg(icone)}<span>${aba}</span>${j === 1 && naoLidas ? num(naoLidas) : ""}</button>`).join("");
        const resumo = n("resumo") ? `<p>${linhasDe(n.linhas("resumo", 1), Math.min(n("resumo") * 0.5, 40) + "em")}</p>` : "";
        const cartao = foco === 0
            ? `<div class="focusTask"><div class="stack"><h2>Comece sua carteira</h2><p>Encontre um processo ou acompanhe uma inscrição da OAB.</p><div class="flex">${botao("Buscar processos", "odBotao onNavy", "busca")}${botao("Cadastrar OAB", "odLink bareNavy")}</div></div></div>`
            : foco === 1
              ? `<div class="focusTask"><div class="stack"><h2>Agenda em dia</h2><p>Nenhum compromisso em aberto.</p>${botao("Novo compromisso", "odBotao onNavy", "plus")}</div></div>`
              : `<section class="focusTask"><div class="stack"><div class="priority">${svg("clock")}<span>${barra(146)}</span></div>
                <div><h2>${linhasDe(titulo, Math.min(n("titulo", 24), 46) * 0.55 + "em")}</h2><p>${linhasDe(texto, "58%")}</p></div>
                <div class="flex">${botao(barra(foco === 2 ? 92 : 112), "odBotao onNavy")}${botao("Abrir trilha " + svg("outward"), "odLink bareNavy")}</div></div></section>`;
        const linhasNoticias = noticias.length ? noticias.map(([t, s], j) => `<button type="button" class="newsRow" tabindex="-1"><span class="square es-caixa" aria-hidden="true"></span>
            <span class="grow"><b>${linhasDe(t, ["72%", "58%", "80%", "64%", "52%"][j % 5])}</b><small>${linhasDe(s, ["46%", "38%", "51%"][j % 3])}</small></span>
            <span class="briefTime">${barra(38)}</span>${svg("arrow")}</button>`).join("") : pendente(false);
        const dias = Array.from({ length: 7 }, (_, k) => {
            const d = deslocar(inicio, k), nome = dia(d);
            return `<button class="${d === hoje ? "current" : ""}" title="${nome[0].toUpperCase() + nome.slice(1)}, ${curto(d)}" aria-pressed="${d === hoje}">
  <span>${nome[0].toUpperCase() + nome.slice(1, 3)}</span><b>${d.slice(-2)}</b><span class="dots"></span></button>`;
        }).join("");
        const tarefas = compromissos.length ? compromissos.map((linhas, j) => `<div class="dayTask compact" aria-hidden="true">
            <button type="button" class="taskTime" tabindex="-1">${barra(38)}</button>
            <button type="button" class="taskName" tabindex="-1" style="--cat:var(--edge)"><b>${linhasDe(linhas, j % 2 ? "66%" : "83%")}</b><small>${barra("52%")}</small></button>
            <span class="odBotao icone ib complete"></span></div>`).join("") : pendente(true);
        // O controle de páginas cresce para 40 px com o toque (estudio-paginacao.js).
        const estreita = matchMedia("(max-width: 820px)").matches, toque = matchMedia("(pointer: coarse)").matches;
        const oab = `<span class="institution oabMark" aria-hidden="true" style="--logo-fundo:#ffffff">
            <span><img src="/images/orgaos/oab-nacional.png" alt="" decoding="async" draggable="false"></span>${svg("certificate")}</span>`;
        const favoritos = destaque === 2
            ? `<section class="surface pad stack gap12"><div class="between"><h2>Encontrado pela OAB</h2>${oab}</div><div><h3>${linhasDe(destaqueTitulo, "68%")}</h3><small>${linhasDe(destaqueTexto, "44%")}</small></div><p>Acompanhamento individual do tribunal desativado.</p><div class="flex">${botao("Ver processo", "odLink", "timeline")}${botao("Monitorar", "odBotao", "bell")}</div></section>`
            : `<section class="surface pad stack "><div class="between"><h2>Seus favoritos</h2>${botao("Ver carteira", "odLink")}</div>${destaque === 1
                ? botao(`<span>${linhasDe(destaqueTitulo, "60%")}</span>`, "summaryLink", "star") : pendente(false)}</section>`;
        const conteudo = `<div class="workspaceContent"><div class="stack roomy overview"><div class="between greeting"><div>${resumo}</div>
            ${botao("Minha carteira " + num(n("carteira", 1)), "odBotao", "folder")}</div>
            <div class="homeGrid"><div class="heroSlot">${cartao}</div>
            <div class="newsSlot"><section class="surface briefing"><div class="between insetHead"><h2>${naoLidas ? "Para ler " + num(naoLidas) : "Últimas movimentações "}</h2>${botao("Ver todas " + svg("next"), "odLink")}</div>${linhasNoticias}</section></div>
            <div class="diarySlot"><section class="surface pad stack dayPeek"><div class="between"><h2>Agenda</h2><button type="button" class="odBotao icone ib" aria-label="Novo compromisso" title="Novo compromisso">${svg("plus")}</button></div>
            <div class="weekStrip">${dias}</div>
            <div class="between"><b>Hoje, ${curto(hoje)}</b><div class="pageControls" id="dayPager">${n("paginas") ? caixa(estreita ? 104 : 96, toque ? 40 : 30) : ""}</div></div>
            <div class="dailyList">${tarefas}</div>${botao("Abrir agenda " + svg("next"), "odLink wide")}</section></div>
            <div class="oabSlot">${favoritos}</div></div></div></div>`;
        return {
            actions: `<button type="button" class="odBotao principal" aria-label="Buscar processos" title="Buscar processos">${svg("busca")}<span class="studioSearchLabel">Buscar</span><span class="studioWide">processos</span></button>`,
            html: `<main inert><nav id="appbar" aria-label="Processos"><div class="sectionNav odAbas">${abas}</div>
                <a class="prefs odAba" aria-label="OAB e Alertas" title="OAB e Alertas">${svg("bell")}<span>OAB e Alertas</span><span class="tiny">Alertas</span></a></nav>
                <section id="content" class="screen screen-home" data-screen="home" aria-label="Área de trabalho">${conteudo}</section></main>`,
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
    raiz.append(estilo("base"), folha, estilo("identidade"), estilo("esqueleto"), painel);
    if (folhaConhecer) folha.after(Object.assign(document.createElement("link"), { rel: "stylesheet", href: folhaConhecer }));
    const pedidos = document.querySelector(".relPedidos[data-folha-resultado]");
    if (pedidos && !folhaConhecer) folha.after(Object.assign(document.createElement("link"), { rel: "stylesheet", href: pedidos.dataset.folhaResultado }));
    document.body.append(destino);

    // Processos usa as próprias folhas. Elas descrevem a página inteira, então
    // :root, body e .dark passam a valer para a árvore isolada, e o esqueleto vem por último.
    const enderecosProcessos = (document.currentScript.dataset.processos || "").split(/\s+/).filter(Boolean);
    let folhasProcessos = null, pedidoFolhas = null;
    const isolar = css => css
        .replace(/(?:\bbody)?\.dark(?![\w-])/g, ":host(.dark)")
        .replace(/:root(?![\w-])/g, ":host")
        .replace(/(^|[\s,>+~(}])body(?![\w-])/g, "$1:host");
    const ajusteProcessos = ".es-processos { height: 100%; } .es-processos > main { margin-left: 0; height: 100%; }";
    function carregarProcessos() {
        if (pedidoFolhas || !enderecosProcessos.length || !("adoptedStyleSheets" in raiz)) return;
        const enderecos = [...enderecosProcessos, estilo("esqueleto").href];
        pedidoFolhas = Promise.all(enderecos.map(endereco => fetch(endereco, { credentials: "same-origin" })
            .then(resposta => resposta.ok ? resposta.text() : Promise.reject(Error(endereco)))))
            .then(textos => {
                folhasProcessos = [...textos, ajusteProcessos].map(texto => {
                    const folhaIsolada = new CSSStyleSheet();
                    folhaIsolada.replaceSync(isolar(texto));
                    return folhaIsolada;
                });
                destino.dataset.processos = "pronto";
            }, () => { pedidoFolhas = null; });
    }
    // Sem pressa: as folhas chegam quando a página fica livre, ou ao apontar para o menu.
    (window.requestIdleCallback || setTimeout)(carregarProcessos, { timeout: 4000 });
    document.getElementById("rail")?.addEventListener("pointerover", carregarProcessos, { once: true });

    let restaurar;
    function limpar() {
        restaurar?.();
        restaurar = null;
    }
    window.addEventListener("click", evento => {
        if (evento.defaultPrevented || evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
        const pedido = evento.target.closest('.relPedidos a[href*="/resultado"]');
        const link = pedido || evento.target.closest("#rail nav a[href]");
        if (!link || link.hasAttribute("download") || link.target && link.target !== "_self") return;
        const url = new URL(link.href);
        const montar = pedido ? resultadoConhecer : destinos[url.pathname];
        const deProcessos = montar === processos;
        if (!montar || url.origin !== location.origin) return;
        // Processos abre sem ?estudio=1. Com outra seção no endereço, não há o que desenhar.
        if (deProcessos ? !folhasProcessos || url.search || url.hash && url.hash !== "#inicio" || url.pathname === location.pathname
            : url.searchParams.get("estudio") !== "1") return;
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
        const tela = montar(pedido || quantidades(url.pathname));
        const nome = pedido ? pedido.querySelector(".rot").textContent.trim() : link.title;
        painel.dataset.painel = nome;
        painel.classList.toggle("es-processos", deProcessos);
        folha.disabled = deProcessos;
        raiz.adoptedStyleSheets = deProcessos ? folhasProcessos : [];
        destino.classList.toggle("dark", deProcessos && document.body.classList.contains("dark"));
        painel.innerHTML = tela.html ?? `<div class="wrap" inert><div class="line intro">${tela.intro}</div>${tela.conteudo}</div>`;
        iconeEstudio.aplicar(painel);
        setHeader(nome, { actions: tela.actions, back: pedido && { href: "/app/relatorios/historico?estudio=1", label: "Relatórios" } });
        iconeEstudio.aplicar(acoes);
        acoes.inert = true;
        if (!pedido) {
            selecionados.forEach(el => el.classList.remove("selected"));
            atuais.forEach(([el]) => el.removeAttribute("aria-current"));
            link.setAttribute("aria-current", "page");
            link.classList.add("selected");
        }
        conteudo.forEach(el => el.inert = true);
        destino.hidden = false;
        destino.scrollTop = 0;
        const { encerrar } = anunciar(painel, nome);
        restaurar = () => {
            encerrar();
            destino.hidden = true;
            painel.replaceChildren();
            painel.classList.remove("es-processos");
            folha.disabled = false;
            if ("adoptedStyleSheets" in raiz) raiz.adoptedStyleSheets = [];
            destino.classList.remove("dark");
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
