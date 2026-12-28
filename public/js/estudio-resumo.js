"use strict";
// Resumo do Caso: a leitura que o servidor faz do caso (`leitura`), ao vivo e sem cobrar.
// O estado do caso, a gaveta e as ações de Próxima Ação, Anotações, Arquivar e Responsável
// continuam em estudio-acervo.js; aqui só se desenha a tela e o que é dela.
// As abas do caso, no Resumo e no Quadro.
window.estudioAbasCaso = function (id, atual) {
    const simbolos = {
        resumo: '<path d="M6 3h9l3 3v15H6zM9 10h6m-6 4h6m-6 4h4"/>',
        quadro: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M12 4v16M3 12h9"/>',
    };
    const aba = (chave, rotulo, href) =>
        `<a class="odAba" href="${href}"${chave === atual ? ' aria-current="page"' : ""}><svg viewBox="0 0 24 24" aria-hidden="true">${simbolos[chave]}</svg>${rotulo}</a>`;
    return `<nav class="rsmAbas odAbas" aria-label="Vista do Caso">${aba("resumo", "Resumo", "#resumo/" + Number(id))}${aba("quadro", "Quadro", "#caso/" + Number(id))}</nav>`;
};

window.estudioResumo = function ({ api, esc, icon, toast, membros, atual, consultas }) {
    const P = {
        alfinete: "M20 10c0 5-8 12-8 12s-8-7-8-12a8 8 0 0 1 16 0Z M12 13a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z",
        casa: "M3 10l9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1Z",
        cadeado: "M5 11h14v10H5Z M8 11V7a4 4 0 0 1 8 0v4",
        dinheiro: "M2 6h20v12H2Z M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z M6 12h.01 M18 12h.01",
        documento: "M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9Z M14 3v6h6 M8 13h8 M8 17h5",
        balanca: "M12 3v18 M7 21h10 M4 7h16 M7 7l-3 7a3 3 0 0 0 6 0Z M17 7l-3 7a3 3 0 0 0 6 0Z",
        pessoas: "M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z M22 21v-2a4 4 0 0 0-3-3.87 M16 3.13a4 4 0 0 1 0 7.75",
        porcento: "M19 5L5 19 M7 9a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z M17 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z",
        certificado: "M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9Z M14 3v6h6 M9 15l2 2 4-4",
        mapa: "M3 20h18 M4 20c2-4 4-6 8-6s6 2 8 6 M12 14V9 M12 9c0-3 2-5 5-5 0 3-2 5-5 5Z",
        carro: "M5 17h14 M3 13l2-6a2 2 0 0 1 2-1h10a2 2 0 0 1 2 1l2 6v4H3Z M7 13h.01 M17 13h.01",
        banco: "M3 21h18 M5 21V10 M19 21V10 M9 21V10 M15 21V10 M2 10l10-6 10 6Z",
        predio: "M3 21h18M5 21V3h10v18m0-12h4v12M8 7h1m2 0h1M8 11h1m2 0h1M8 15h1m2 0h1",
        chave: "M14 10a5 5 0 1 0-4 4.9V22h3v-2h2v-3h-2v-2.1A5 5 0 0 0 14 10Z M9 9h.01",
        cartao: "M2 5h20v14H2Z M2 10h20 M6 15h4",
        relogio: "M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20Z M12 6v6l4 2",
        alerta: "M12 3 2 21h20Z M12 10v5 M12 18h.01",
        escudo: "M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z",
        carteira: "M19 7V5a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3v3a1 1 0 0 1-1 1H5a2 2 0 0 1-2-2V6",
        busca: "M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16Z M21 21l-4.3-4.3",
        bandeira: "M4 22V4 M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1",
        pasta: "M4 20h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.7-.9l-.8-1.2A2 2 0 0 0 7.9 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z",
        link: "M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7 M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7",
        lapis: "M12 20h9 M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z",
        alvo: "M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20Z M12 18a6 6 0 1 0 0-12 6 6 0 0 0 0 12Z M12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z",
        lampada: "M9 18h6 M10 22h4 M12 2a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2Z",
        calendario: "M3 4h18v18H3Z M16 2v4 M8 2v4 M3 10h18",
        ampulheta: "M5 22h14 M5 2h14 M17 22v-4.2a2 2 0 0 0-.6-1.4L12 12l-4.4 4.4a2 2 0 0 0-.6 1.4V22 M7 2v4.2a2 2 0 0 0 .6 1.4L12 12l4.4-4.4a2 2 0 0 0 .6-1.4V2",
        seta: "M9 18l6-6-6-6",
        mais: "M12 5v14 M5 12h14",
    };
    const ico = (nome) => `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${P[nome] || P.documento}"/></svg>`;
    const MOTIVOS = {
        "Cobrança de Dívida": ["carteira", "as perguntas da cobrança, sempre sobre o devedor"],
        "Localizar Parte de Processo": ["alfinete", "as perguntas para achar a parte"],
        "Análise de Risco": ["escudo", "as perguntas da análise de risco"],
    };
    const celular = matchMedia("(max-width: 720px)");
    let area = null, aberto = {};

    const reais = (centavos) =>
        (centavos / 100).toLocaleString("pt-BR", { style: "currency", currency: "BRL" }).replace(/\u00a0/g, " ");
    const ligacoes = new Set(["de", "da", "do", "das", "dos", "e"]);
    const iniciais = (nome) => String(nome || "").trim().split(/\s+/).filter((p) => !ligacoes.has(p.toLowerCase()))
        .filter((p, i, todas) => i === 0 || i === todas.length - 1).map((p) => p[0]).join("").toUpperCase();
    const avatar = (nome, pj = false) =>
        `<span class="rsmAvatar"${pj ? ' data-pj' : ""} aria-hidden="true">${esc(iniciais(nome))}</span>`;
    const primeiroNome = (nome) => tituloEstudio(String(nome || "").trim().split(/\s+/)[0]);
    // Do ano corrente basta o dia e o mês, como no desenho ("Quod, 19/12").
    const anoAtual = String(new Date().getFullYear());
    const curta = (data) => (data && data.endsWith("/" + anoAtual) ? data.slice(0, 5) : data || "");
    const hoje = new Date().toLocaleDateString("pt-BR", { timeZone: "America/Sao_Paulo" });
    const quantos = (n, um, varios) => n + " " + (n === 1 ? um : varios);

    function selo(texto, tom, titulo = texto) {
        return `<span class="rsmSelo" data-tom="${esc(tom || "neutro")}" title="${esc(titulo)}">${esc(texto)}</span>`;
    }

    // A gaveta única do Estúdio: a da consulta e a do resultado, para o Voltar funcionar.
    const gaveta = window.EstudioGaveta;
    const ICONE_DO_BEM = { imovel: "casa", veiculo: "carro", empresa: "predio" };
    const porFamilia = (l, familia) => [...l.perguntas, ...l.mais_perguntas].find((p) => p.familia === familia);
    const fichaDe = (c, documento) => c.fichas.find((f) => f.documento === documento);
    // Só a busca de imóveis em parte dos estados se amplia. Fonte que falhou se consulta de novo.
    const cobertura = (alcance) => alcance?.parcial ?? /^Só .*pesquisad/.test(alcance?.texto || "");
    // Com fonte ainda respondendo não há botão: ele convidaria a pagar o mesmo pedido de novo.
    const esperando = (p) => p.consultas.some((q) => q.estado === "Em Andamento");
    const rotuloAlcance = (p) => (esperando(p) ? null : cobertura(p.alcance) ? "Ampliar a Busca" : p.consultas.length ? "Nova Consulta" : "Consultar");
    const fonteDoAlcance = (alcance) => (alcance && cobertura(alcance) ? "pesquisa_previa_bens" : undefined);
    const no = (html) => {
        const t = document.createElement("template");
        t.innerHTML = html.trim();
        return t.content.firstElementChild;
    };
    const selado = (nome) => no(`<span class="rsmSeloGaveta">${ico(nome)}</span>`);
    const aberta = (node) => node.isConnected && gaveta.el.open && !gaveta.el.classList.contains("sai");

    // O mesmo caminho da Ficha: o resultado salvo abre pelo lote, na gaveta.
    function verProva(c, prova, voltar, provas = c.leitura.provas) {
        const [id, fonte] = String(prova).split(":");
        const dono = provas?.[id];
        if (!dono?.lote) return toast("Este resultado não está mais disponível.");
        consultas.consultarPessoa({
            pessoaId: fichaDe(c, dono.documento)?.id, casoId: c.id, fonte, voltar,
            resultado: "/app/consulta/lote/" + Number(dono.lote) + "?fonte=" + encodeURIComponent(fonte),
        });
    }

    // A gaveta de consulta que já existe, para a raiz do caso. Sem ficha, ela nasce na hora do pedido.
    function consultar(c, familia, fonte, voltar) {
        const { raiz } = c.leitura;
        consultas.consultarPessoa({
            pessoaId: fichaDe(c, raiz.documento)?.id, casoId: c.id, documento: raiz.documento, nome: raiz.nome,
            familia, fonte, voltar,
        });
    }

    // Texto livre do usuário. O editor e o title recebem o original, inclusive quebras de linha.
    function previa(texto, limite) {
        const palavras = texto.trim().split(/\s+/u);
        let linha = "";
        for (const palavra of palavras) {
            const candidata = linha ? linha + " " + palavra : palavra;
            if (candidata.length > limite) break;
            linha = candidata;
        }
        return linha.replace(/[,;:]?\s+(?:e|a|o|as|os|para|de|do|da|dos|das|em|no|na|com)$/i, "").replace(/[,;:]$/, "");
    }

    function linhaDaGaveta({ classe = "", icone, titulo, detalhe, meta = "", inteiro, acao = "" }) {
        const tag = acao ? "button" : "div";
        return `<${tag} class="rsmBem ${classe}"${acao ? ' type="button" ' + acao : ""} title="${esc(inteiro || junte(titulo, detalhe))}">
            <span class="rsmIco">${ico(icone)}</span>
            <b class="odReticencias">${esc(previa(titulo, 28) || "Ver Detalhes")}</b>
            <span class="rsmBemOnde"><span class="odReticencias">${esc(detalhe)}</span>${meta}</span>
            ${acao ? ico("seta") : ""}</${tag}>`;
    }

    function detalheBem(bem) {
        return junte(bem.onde, bem.detalhe, fonteBem(bem), ...bem.selos.map((s) => s.texto));
    }

    const fonteBem = (bem) => junte(bem.fonte, bem.data && curta(bem.data));
    const estadoBem = (bem, grupo) => bem.livre === true ? "Livre"
        : grupo === "em_nome" && bem.tipo === "imovel" && bem.matricula_lida === false ? "Matrícula Não Lida" : "";

    function bemDaGaveta(bem, grupo, indice) {
        const estado = estadoBem(bem, grupo);
        const primeiroSelo = bem.selos[0];
        const seloBreve = primeiroSelo?.texto.length > 22 ? "Ver Estado" : primeiroSelo?.texto;
        const seloPrincipal = estado ? selo(estado, bem.livre ? "ok" : "neutro")
            : primeiroSelo ? selo(seloBreve, primeiroSelo.tom, primeiroSelo.texto) : "";
        const fonte = bem.fonte_curta ?? bem.fonte;
        const origem = fonte && junte(fonte, bem.data && (!seloPrincipal || fonte.length <= 14) && curta(bem.data));
        return linhaDaGaveta({ icone: ICONE_DO_BEM[bem.tipo] || "documento", titulo: bem.titulo,
            detalhe: origem || previa(bem.detalhe || bem.onde || "", 18) || "Ver Detalhes", meta: seloPrincipal,
            inteiro: junte(bem.titulo, detalheBem(bem), estado), acao: `data-bem="${grupo}:${indice}"` });
    }

    function bensDaGaveta(l) {
        const dele = l.raiz.tipo === "PJ" ? "da Empresa" : "Dele";
        return [["em_nome", "Em Nome " + dele], ["saiu", "Saiu do Nome " + dele], ["outros", "De Outros no Caso"]]
            .filter(([chave]) => l.bens[chave].length)
            .map(([chave, titulo]) => `<section class="rsmGrupo"><h3>${titulo}</h3>${l.bens[chave].map((b, i) => bemDaGaveta(b, chave, i)).join("")}</section>`)
            .join("");
    }

    function abrirBem(c, referencia, voltar) {
        const [grupo, indice] = referencia.split(":");
        const bem = c.leitura.bens[grupo][indice];
        abrirDetalhe(c, { ...bem, detalhe: junte(detalheBem(bem), estadoBem(bem, grupo)), apoio: fonteBem(bem),
            icone: ICONE_DO_BEM[bem.tipo] || "documento" }, () => abrirBem(c, referencia, voltar), voltar);
    }

    const falhou = (consulta) => !!consulta && EstudioTela.estadoFonte(consulta.estado).pendencia === "falhou";

    function consultasDaGaveta(p) {
        const linhas = p.consultas.map((q) => {
            const estado = EstudioTela.estadoFonte(q.estado);
            const acao = falhou(q) ? `data-fonte="${esc(q.fonte)}"` : q.prova ? `data-prova="${esc(q.prova)}"` : "";
            const acaoTexto = falhou(q) ? "Tentar de Novo" : q.prova ? "Ver Prova" : "";
            return linhaDaGaveta({ icone: p.icone, titulo: q.nome_curto ?? tituloEstudio(q.nome),
                detalhe: junte(estado.rotulo, falhou(q) ? acaoTexto : q.data),
                inteiro: junte(q.nome, estado.rotulo, q.data, acaoTexto), acao });
        });
        return `<section class="rsmGrupo"><h3>Respostas</h3>${linhas.join("")}</section>`;
    }

    function chip(nome, consulta, fonte) {
        const estado = consulta && EstudioTela.estadoFonte(consulta.estado);
        const acao = consulta?.prova && !falhou(consulta) ? `data-prova="${esc(consulta.prova)}"`
            : `data-fonte="${esc(consulta?.fonte || fonte)}"`;
        const detalhe = junte(estado?.rotulo, falhou(consulta) ? "Tentar de Novo" : !estado ? "Consultar" : "");
        return linhaDaGaveta({ classe: "rsmFonteChip", icone: estado ? estado.pendencia ? "alerta" : "documento" : "mais",
            titulo: consulta?.nome_curto ?? tituloEstudio(nome), inteiro: junte(consulta?.nome || nome, detalhe),
            acao, detalhe: detalhe || "Ver Consulta" });
    }

    function abrirPergunta(c, familia) {
        const l = c.leitura, p = porFamilia(l, familia);
        const voltar = () => abrirPergunta(atual() || c, familia);
        const bens = familia === "bens" ? bensDaGaveta(l) : "";
        const fato = p.fato_completo ?? p.fato, detalhe = p.detalhe_completo ?? p.detalhe;
        const resposta = `<p class="rsmRespostaGaveta"><b>${esc(fato)}</b>${detalhe && !p.nomes?.length ? " " + esc(detalhe) : ""}</p>`;
        const nomes = p.nomes?.length ? `<section class="rsmGrupo"><h3>Empresas Encontradas</h3>
            <ul>${p.nomes.map((nome) => `<li>${esc(nome)}</li>`).join("")}</ul></section>` : "";
        const principal = rotuloAlcance(p), parcial = cobertura(p.alcance);
        const acao = principal ? `<button type="button" class="odBotao principal" data-principal>${principal}</button>`
            : '<span class="rsmAguardando">Aguardando a Resposta</span>';
        const acaoNoTopo = parcial || !principal;
        const estados = estadosVisiveis(p);
        const corpo = no(`<div class="rsmGaveta"><div class="rsmGavetaResumo">${resposta}
            ${estados.length ? `<div class="rsmEstadosGaveta">${estados.map(([texto, tom, inteiro]) => selo(texto, tom, inteiro)).join("")}</div>` : ""}
            ${p.alcance ? `<p class="rsmAlcanceGaveta">${esc(p.alcance.texto)}</p>` : ""}
            ${acaoNoTopo ? acao : ""}</div>
            ${nomes}${bens}${p.consultas.length ? consultasDaGaveta(p) : ""}
            <section class="rsmGrupo" data-fontes${p.consultas.length ? "" : " hidden"}><h3>Consultas desta Pergunta</h3>
                <div class="rsmFontes">${p.consultas.map((q) => chip(q.nome, q)).join("")}</div></section></div>`);
        const ficha = fichaDe(c, l.raiz.documento);
        const pe = no(`<div class="rsmGaveta rsmGavetaPe">
            ${acaoNoTopo ? "" : acao}
            ${ficha ? `<a class="odBotao" href="#perfil/${Number(ficha.id)}">Ver na Ficha</a>` : ""}</div>`);
        corpo.onclick = (e) => {
            const alvo = e.target.closest("button");
            if (alvo?.hasAttribute("data-principal")) consultar(c, familia, fonteDoAlcance(p.alcance), voltar);
            else if (alvo?.dataset.bem) abrirBem(c, alvo.dataset.bem, voltar);
            else if (alvo?.dataset.prova) verProva(c, alvo.dataset.prova, voltar);
            else if (alvo?.dataset.fonte) consultar(c, familia, alvo.dataset.fonte, voltar);
        };
        pe.onclick = (e) => {
            if (e.target.closest("[data-principal]")) consultar(c, familia, fonteDoAlcance(p.alcance), voltar);
            else if (e.target.closest("a")) gaveta.dispensar();
        };
        gaveta.abrir({
            titulo: p.pergunta, selo: selado(p.icone), corpo, pe,
            apoio: (nomeEstudio(l.raiz.nome, l.raiz.tipo) || l.raiz.documento_formatado) + ", " + l.papel.toLowerCase(),
        });
        // As que faltam dependem do catálogo da conta, que diz o que ela pode consultar para este tipo.
        const feitas = new Map();
        for (const registro of rastro(l)) {
            if (registro.tipo !== "consulta" || !registro.prova) continue;
            const fonte = registro.prova.split(":")[1];
            feitas.set(fonte, { fonte, estado: registro.selo?.estado, prova: registro.prova, nome_curto: registro.titulo_curto });
        }
        consultas.familias.opcoesDe(familia, l.raiz.tipo, ficha?.id).then((opcoes) => {
            if (!corpo.isConnected) return;
            const nomes = new Map(opcoes);
            const daPergunta = new Set(p.consultas.map((q) => q.fonte));
            // O nome curto da família vale também para o que já foi feito.
            const chips = p.consultas.map((q) => chip(nomes.get(q.fonte) || q.nome, q))
                .concat(opcoes.filter(([chave]) => !daPergunta.has(chave))
                    .map(([chave, titulo]) => chip(titulo, feitas.get(chave), chave)));
            corpo.querySelector(".rsmFontes").innerHTML = chips.join("");
            corpo.querySelector("[data-fontes]").hidden = !chips.length;
        }).catch(() => {
            if (!corpo.isConnected) return;
            corpo.querySelector("[data-fontes]").hidden = false;
            corpo.querySelector(".rsmFontes").insertAdjacentHTML("afterend", '<p class="rsmVazio" role="status">As outras fontes não carregaram agora.</p>');
        });
    }

    function eventoDaLinha(e, tag = "div", atributos = "") {
        return `<span class="rsmData">${esc(e.data)}</span>
            <${tag} class="rsmEvento"${atributos}><b>${esc(e.titulo)}</b><span class="rsmEventoFonte">${esc(e.fonte)}</span>
            ${e.marca ? `<span class="rsmMarca">${esc(e.marca)}</span>` : ""}</${tag}>`;
    }
    const donoDaLinha = (l) => (l.raiz.tipo === "PJ" ? "da Empresa" : l.raiz.nome ? "de " + primeiroNome(l.raiz.nome) : "do Caso");

    async function abrirLinhaInteira(c) {
        const l = c.leitura;
        const corpo = no('<div class="rsmGaveta"><p class="rsmVazio" role="status">Buscando os fatos…</p></div>');
        gaveta.abrir({
            titulo: "Linha do Tempo " + donoDaLinha(l), apoio: quantos(l.linha.total, "fato", "fatos") + ", pela data de cada um",
            selo: selado("calendario"), corpo,
        });
        try {
            const r = await api("/resumo/" + c.id + "/linha");
            if (!aberta(corpo)) return;
            corpo.innerHTML = `<ol class="rsmTempo">${r.eventos.map((e) => `<li data-tom="${esc(e.tom)}">${e.prova
                ? eventoDaLinha(e, "button", ` type="button" data-prova="${esc(e.prova)}"`) : eventoDaLinha(e)}</li>`).join("")}</ol>`;
            corpo.onclick = (e) => {
                const alvo = e.target.closest("[data-prova]");
                if (alvo) verProva(c, alvo.dataset.prova, () => abrirLinhaInteira(c), r.provas);
            };
        } catch (erro) {
            if (!aberta(corpo)) return;
            corpo.innerHTML = `<p class="rsmVazio" role="alert">${esc(erro.message)}</p><button type="button" class="odBotao">Tentar Novamente</button>`;
            corpo.querySelector("button").onclick = () => abrirLinhaInteira(c);
        }
    }

    function topo(c) {
        const dossie = document.body.dataset.dossie === "1"
            ? `<a class="odBotao rsmDossie" href="/app/investigacao/${Number(c.id)}/dossie">${ico("documento")}Gerar Dossiê em PDF</a>` : "";
        const item = (acao, rotulo, simbolo, extra = "") =>
            `<button type="button" data-act="${acao}" ${extra}>${icon(simbolo)}${rotulo}</button>`;
        return `<div class="rsmTopo">${window.estudioAbasCaso(c.id, "resumo")}<div class="rsmTopoAcoes">${dossie}
            <details class="resumoMais"><summary aria-label="Mais Ações">${icon("more")}</summary><div>
            ${dossie ? `<a class="rsmSoCelular" href="/app/investigacao/${Number(c.id)}/dossie">${icon("report")}Gerar Dossiê em PDF</a>` : ""}
            ${c.membros ? item("responsavel", "Definir Responsável", "users", 'aria-haspopup="dialog"') : ""}
            ${item(c.arquivado ? "desarquivar" : "arquivar", c.arquivado ? "Desarquivar Caso" : "Arquivar Caso", "arquivo")}
            </div></details></div></div>`;
    }

    function ultimaConsulta(l) {
        if (!l?.ultima_consulta) return "Nenhuma consulta ainda";
        const [data, hora] = l.ultima_consulta.split(" ");
        return data === hoje ? "Última consulta hoje, " + hora : "Última consulta em " + data + ", " + hora;
    }
    function novos(l) {
        return [...l.perguntas, ...l.mais_perguntas].filter((p) => p.novo === true).length;
    }

    function cabecalho(c, l) {
        const motivo = l ? (l.motivo === "Outro Motivo" && l.motivo_livre ? l.motivo_livre : l.motivo) : "";
        const meta = [
            motivo && `<span>${ico(MOTIVOS[l.motivo]?.[0] || "documento")}${esc(tituloEstudio(motivo))}</span>`,
            c.responsavel && `<span>${avatar(c.responsavel.nome)}${esc(tituloEstudio(c.responsavel.nome))}, responsável</span>`,
            l && `<span>${ico("relogio")}${esc(ultimaConsulta(l))}</span>`,
            c.arquivado ? selo("Arquivado", "neutro") : c.layout.situacao === "concluido" ? selo("Concluído", "ok") : "",
        ].filter(Boolean).join("");
        const n = l ? novos(l) : 0;
        const raiz = l?.raiz;
        const ficha = raiz && c.fichas.find((f) => f.documento === raiz.documento);
        const nomeRaiz = raiz && esc(nomeEstudio(raiz.nome, raiz.tipo));
        const quem = raiz ? `<div><dt>${esc(l.papel)}</dt><dd>${avatar(raiz.nome, raiz.tipo === "PJ")}<span class="rsmQuem">
            ${ficha ? `<a href="#perfil/${Number(ficha.id)}">${nomeRaiz}</a>` : `<b>${nomeRaiz}</b>`}
            <span class="rsmDoc">${esc(raiz.documento_formatado)}</span></span></dd></div>` : "";
        return `<header class="rsmCab">
            <div class="rsmCabTopo">
                <div class="rsmIdent"><span class="rsmPasta">${ico("pasta")}</span>
                    <div class="rsmIdentTexto"><h1 id="rsmTitulo">${esc(tituloEstudio(c.nome))}</h1>${meta ? `<div class="rsmMeta">${meta}</div>` : ""}</div></div>
                ${n ? `<div class="rsmNovos"><span class="rsmSeloNovo">${quantos(n, "Resultado Novo", "Resultados Novos")}</span><span>desde a sua última visita</span></div>` : ""}
            </div>
            <dl class="rsmFichas">${quem}<div><dt>No Caso</dt><dd id="rsmNoCaso">${noCaso(c)}</dd></div></dl>
            <div class="rsmPessoas" id="rsmPessoas"${aberto.pessoas ? "" : " hidden"}>
                <div class="box paths" id="casePeople" aria-live="polite"></div>
                <div class="rsmPessoasAcoes">
                    <button type="button" class="odBotao" data-act="addCaseTarget" aria-haspopup="dialog">${ico("mais")}Adicionar ao Caso</button>
                    <button type="button" class="odBotao" data-act="attach" aria-haspopup="dialog">${ico("busca")}Escolher Ficha Existente</button>
                </div>
            </div>
        </header>`;
    }
    function noCaso(c) {
        const fichas = c.fichas || [];
        const extras = c.outros_alvos?.itens?.length || 0;
        const total = fichas.length + extras;
        const pilha = fichas.slice(0, 3).map((f) => avatar(f.nome || f.documento, String(f.documento).length === 14)).join("");
        const rotulo = total ? quantos(total, "Pessoa", "Pessoas") : "Ninguém Ainda";
        return `${pilha ? `<span class="rsmPilha">${pilha}</span>` : ""}<button type="button" class="odLink" data-rsm="pessoas"
            aria-expanded="${!!aberto.pessoas}" aria-controls="rsmPessoas">${rotulo}</button>`;
    }

    function numero(n, i) {
        const editar = n.acao === "valor_divida";
        const rotuloAcao = n.valor === "Informar" ? "Informar" : "Editar";
        const valorCompleto = n.valor_completo ?? n.valor;
        const apoio = editar ? (n.valor === "Informar" ? "" : "Editar") : n.apoio || "";
        return `<div class="odCartao rsmNumero" data-tom="${esc(n.tom)}" title="${esc(junte(n.rotulo, valorCompleto, n.apoio))}">
            <dt>${esc(n.rotulo)}</dt>
            <dd class="rsmValor">${esc(n.valor)}</dd>
            <dd class="rsmNumeroApoio"><span>${esc(apoio)}</span>
                <button type="button" class="rsmNumeroAcao" data-rsm="${editar ? "valor" : "numero"}" data-numero="${i}"
                    aria-label="${esc(editar ? rotuloAcao + " " + n.rotulo : junte(n.rotulo, valorCompleto))}"></button></dd></div>`;
    }

    function formValor(l) {
        const atual = l.valor_divida ? reais(l.valor_divida.centavos) : "";
        return `<form class="rsmValorForm" data-rsm-form="valor">
            <input id="rsmValorCampo" inputmode="numeric" autocomplete="off" aria-label="Dívida a Recuperar" placeholder="R$ 0,00" value="${esc(atual)}">
            <button type="submit" class="odBotao principal">Salvar</button>
            <button type="button" class="odLink" data-rsm="valorCancelar">Cancelar</button>
            <span class="rsmErro" role="alert"></span></form>`;
    }

    function itemConclusao(item, i) {
        return { classe: "rsmItem", tag: "button", atributos: ` data-rsm="item" data-item="${i}" aria-haspopup="dialog"`,
            simbolo: `<span class="rsmIco" data-tom="${esc(item.tom)}">${ico(item.icone)}</span>`, rotulo: esc(item.titulo),
            detalhe: esc(item.detalhe), selos: item.selo ? selo(item.selo, item.tom) : "",
            titulo: junte(item.titulo_completo ?? item.titulo, item.detalhe_completo ?? item.detalhe, item.selo) };
    }

    function abrirDetalhe(c, { titulo, detalhe, apoio, icone, prova }, voltar, voltarAnterior) {
        const corpo = no(`<div class="rsmGaveta"><p class="rsmDetalheInteiro">${esc(detalhe)}</p>
            ${prova ? '<button type="button" class="odBotao">Ver Prova</button>' : ""}</div>`);
        if (prova) corpo.querySelector("button").onclick = () => verProva(c, prova, voltar);
        gaveta.abrir({ titulo, apoio, selo: selado(icone), corpo, voltar: voltarAnterior });
    }

    function abrirItem(c, indice) {
        const item = c.leitura.conclusao.itens[indice];
        abrirDetalhe(c, { ...item, titulo: item.titulo_completo ?? item.titulo, detalhe: item.detalhe_completo ?? item.detalhe, apoio: item.selo }, () => abrirItem(c, indice));
    }

    function conclusao(l) {
        const k = l.conclusao;
        const comece = k.tipo === "comece";
        const visiveis = aberto.itens ? k.itens : k.itens.slice(0, 3);
        const resto = k.itens.length - 3;
        const corpo = comece
            ? `<p class="rsmComece">Nada foi consultado ainda sobre ${esc(nomeEstudio(l.raiz.nome, l.raiz.tipo) || l.raiz.documento_formatado)}. Comece por uma das perguntas abaixo: cada uma tem o seu Consultar.</p>`
            : `${k.numeros.length ? `<dl class="rsmNumeros">${k.numeros.map(numero).join("")}</dl>` : ""}
               ${aberto.valor ? formValor(l) : ""}
               ${linhasDeDados(visiveis.map(itemConclusao)).join("") || '<p class="rsmVazio">Nada grave no acervo do caso até agora.</p>'}
               ${resto > 0 ? `<button type="button" class="rsmMaisItens" data-rsm="itens" aria-expanded="${!!aberto.itens}">${aberto.itens ? "Ver Menos" : "Ver Mais " + resto}</button>` : ""}`;
        return `<section class="rsmConclusao${comece ? " comece" : ""}" aria-labelledby="rsmTConclusao">
            <div class="rsmConclusaoCab"><span class="rsmIco">${ico("alvo")}</span><h2 id="rsmTConclusao">${esc(k.titulo)}</h2>
                <span class="rsmApoio">${comece ? "o caso ainda não tem consulta" : "a leitura do caso, refeita a cada consulta"}</span></div>
            ${corpo}</section>`;
    }

    function proxima(c, l) {
        const tarefa = c.layout.tarefa;
        const rotulo = c.layout.situacao === "concluido" ? "Encerramento" : "Próxima Ação";
        const texto = tarefa || "Defina o Próximo Passo do Caso";
        const editar = `<button type="button" class="odBotao${tarefa ? "" : " principal"}" data-act="task" aria-haspopup="dialog">${tarefa ? "Editar" : "Definir"}</button>`;
        const check = '<button type="button" class="rsmCheck" data-rsm="feita" aria-label="Marcar como Feita"></button>';
        const [proximaLinha] = linhasDeDados([{ classe: "rsmTarefa", titulo: texto, rotulo, detalhe: esc(previa(texto, 26) || "Ver Próxima Ação"), acao: editar,
            simbolo: tarefa ? check : `<span class="rsmIco">${ico("bandeira")}</span>` }]);
        const espera = (l?.esperando || []).map((e, i) => {
            const desde = e.desde ? "Desde " + e.desde : "";
            return { classe: "rsmEspera", tag: "button", atributos: ` data-rsm="espera" data-espera="${i}" aria-haspopup="dialog"`,
                simbolo: `<span class="rsmIco">${ico("ampulheta")}</span>`,
                rotulo: "Esperando", detalhe: esc(e.titulo), meta: esc(desde),
                titulo: junte(e.titulo_completo ?? e.titulo, desde, e.detalhe_completo ?? e.detalhe) };
        });
        return `<div class="rsmProxima">${proximaLinha}${linhasDeDados(espera).join("")}</div>`;
    }

    function linhasDeDados(registros) {
        const temFato = registros.some((r) => r.fato);
        const temDetalhe = registros.some((r) => r.detalhe);
        const temFonte = registros.some((r) => r.meta);
        const temSelos = registros.some((r) => r.selos);
        return registros.map(({ classe, simbolo, rotulo, fato = "", detalhe = "", meta = "", selos = "", acao = "",
            titulo, atributos = "", tag = "div", fonteNoRotulo = false, metaReticencias = true }) => {
            const dados = temFato || temDetalhe ? `<span class="odLinhaDados">
                ${temFato ? `<b class="odLinhaFato">${fato}</b>` : ""}
                ${temDetalhe ? `<span class="odLinhaDetalhe odReticencias">${detalhe}</span>` : ""}</span>` : "";
            const informacoes = temFonte || temSelos ? `<span class="odLinhaMeta">
                ${temFonte ? `<span class="odLinhaFonte${metaReticencias ? " odReticencias" : ""}">${meta}</span>` : ""}
                ${temSelos ? `<span class="odLinhaSelos">${selos}</span>` : ""}</span>` : "";
            return `<${tag} class="odLinha${temFato ? "" : " odLinhaEmpilhada"} ${classe}"${tag === "button" ? ' type="button"' : ""}${atributos} title="${esc(titulo)}">
                <span class="odLinhaIcone">${simbolo}</span>
                <span class="odLinhaRotulo${fonteNoRotulo ? " odReticencias" : ""}">${rotulo}</span>
                ${dados}${informacoes}
                ${acao ? `<span class="odLinhaAcao">${acao}</span>` : `<span class="odLinhaSeta">${tag !== "div" ? ico("seta") : ""}</span>`}</${tag}>`;
        });
    }

    const junte = (...textos) => textos.filter(Boolean).join(", ");

    function estadosVisiveis({ novo, sem_resposta, indicio, alcance }) {
        const parcial = cobertura(alcance);
        const uf = parcial && alcance.texto.match(/^Só o estado de ([A-Z]{2})\b/)?.[1];
        return [
            novo && ["Novo", "info"],
            sem_resposta && ["Sem Resposta", "alerta"],
            indicio && ["Indício", "neutro"],
            parcial && [uf ? "Só " + uf : "Busca Parcial", "alerta", alcance.texto],
        ].filter(Boolean);
    }

    const nomesDosEstados = (estados) => estados.map(([texto, , inteiro]) => junte(texto, inteiro)).join(", ");

    function selosDaLinha(estados, limite = 2) {
        const extras = estados.slice(limite);
        return estados.slice(0, limite).map(([texto, tom, inteiro]) => selo(texto, tom, inteiro)).join("")
            + (extras.length ? selo("+" + extras.length, "neutro", nomesDosEstados(extras)) : "");
    }

    function pergunta(p) {
        const consultada = p.respondida || p.consultas.length > 0;
        const data = p.fonte && curta(p.consultado_em);
        const fonte = p.fonte ? `<span class="rsmMetaFonte"><span class="odReticencias">${esc(p.fonte)}</span>
            ${data ? `<span class="rsmDataFonte">${esc(data)}</span>` : ""}</span>` : "";
        const estados = estadosVisiveis(p);
        const fato = p.fato_completo ?? p.fato, detalhe = p.detalhe_completo ?? p.detalhe;
        return { classe: "rsmPerg" + (consultada ? "" : " vazia"), tag: "button",
            atributos: ` data-rsm="pergunta" data-familia="${esc(p.familia)}" aria-label="${esc(p.pergunta)}" aria-haspopup="dialog"`,
            simbolo: `<span class="rsmIco">${ico(p.icone)}</span>`, rotulo: esc(p.pergunta),
            fato: esc(p.fato), detalhe: esc(p.detalhe), selos: selosDaLinha(estados, celular.matches && p.fonte ? 1 : 2),
            meta: consultada ? fonte : '<span class="rsmConsultar">Consultar</span>', metaReticencias: false,
            titulo: junte(p.pergunta, fato, detalhe, nomesDosEstados(estados), p.consultas.find(q => q.prova === p.prova)?.nome ?? p.fonte, data) };
    }

    function sabemos(l) {
        const apoio = MOTIVOS[l.motivo]?.[1] || "o que já foi consultado sobre " + (l.raiz.tipo === "PJ" ? "a empresa" : "a pessoa");
        const mais = l.mais_perguntas.map((p) => {
            const consultada = p.respondida || p.consultas.length > 0;
            const semResposta = p.sem_resposta ? quantos(p.sem_resposta, "Fonte Sem Resposta", "Fontes Sem Resposta") : "";
            return `<button type="button" class="odChip rsmChip${consultada ? " consultada" : ""}" data-rsm="pergunta"
                data-familia="${esc(p.familia)}" aria-haspopup="dialog" title="${esc(junte(p.pergunta, semResposta, p.novo && "Novo"))}">
                ${ico(p.icone)}<span class="rsmChipRotulo">${esc(p.pergunta)}</span>
                ${semResposta ? `<span class="rsmChipAlerta" title="Sem Resposta" role="img" aria-label="Sem Resposta">${ico("alerta")}</span>` : ""}
                ${p.novo ? selo("Novo", "info") : ""}</button>`;
        }).join("");
        return `<section class="rsmSecao" aria-labelledby="rsmTSabemos">
            <div class="rsmSecaoCab"><span class="rsmIco">${ico("lampada")}</span><h2 id="rsmTSabemos">O Que Já Sabemos</h2><span class="rsmApoio">${esc(apoio)}</span></div>
            <div class="rsmPerguntas">${linhasDeDados(l.perguntas.map(pergunta)).join("")}</div>
            ${mais ? `<div class="rsmMaisPerguntas"><h3>Mais Perguntas</h3><div class="odGradeChips">${mais}</div></div>` : ""}
            ${l.sisbajud ? `<p class="rsmSisbajud">${ico("banco")}Conta bancária e aplicação não aparecem aqui: só saem por Sisbajud, pedido no processo.</p>` : ""}
        </section>`;
    }

    function linha(l) {
        const { eventos, total } = l.linha;
        const inteira = total > eventos.length
            ? `<button type="button" class="odLink" data-rsm="linha">Ver Linha do Tempo Inteira, ${quantos(total, "Fato", "Fatos")}</button>` : "";
        const lista = eventos.map((e, i) => `<li data-tom="${esc(e.tom)}"><button type="button" class="odCartao rsmEventoCartao"
            data-rsm="evento" data-evento="${i}" aria-haspopup="dialog" title="${esc(junte(e.data, e.titulo_completo ?? e.titulo, e.fonte_completa ?? e.fonte, e.marca))}">
            <span class="rsmDataCartao">${esc(e.data)}</span><b class="rsmEventoTitulo">${esc(e.titulo)}</b>
            <span class="rsmEventoFonte">${esc(e.fonte)}</span></button></li>`).join("");
        return `<section class="rsmSecao" aria-labelledby="rsmTTempo">
            <div class="rsmSecaoCab"><span class="rsmIco">${ico("calendario")}</span><h2 id="rsmTTempo">Linha do Tempo ${esc(donoDaLinha(l))}</h2>
                <span class="rsmApoio">Data dos Fatos</span>${inteira}</div>
            ${lista ? `<ol class="rsmTempo">${lista}</ol>` : '<p class="rsmVazio">Nenhum Fato com Data no Caso Até Agora</p>'}
        </section>`;
    }

    function abrirEvento(c, indice) {
        const e = c.leitura.linha.eventos[indice];
        abrirDetalhe(c, { ...e, titulo: e.titulo_completo ?? e.titulo, detalhe: junte(e.fonte_completa ?? e.fonte, e.marca),
            apoio: e.data, icone: "calendario" }, () => abrirEvento(c, indice));
    }

    const iconeRastro = { consulta: "busca", pessoa_entrou: "rede", pessoa_saiu: "rede",
        anotacao: "note", dossie: "documento", matricula_lida: "documento", caso_criado: "pasta" };

    function rastro(l) {
        return l.rastro || [];
    }

    // No celular as três últimas seções viram linhas que abrem no lugar.
    function dobra(chave, simbolo, titulo, qtd, corpo) {
        const id = "rsmCorpo" + chave;
        const aberta = !celular.matches || aberto[chave];
        const cab = celular.matches
            ? `<button type="button" class="rsmDobrar" data-rsm="dobra" data-dobra="${chave}" aria-expanded="${!!aberto[chave]}" aria-controls="${id}">
                <span class="rsmIco">${ico(simbolo)}</span><b>${titulo}</b><span class="rsmQtd">${qtd}</span>${ico("seta")}</button>`
            : `<div class="rsmSecaoCab"><span class="rsmIco">${ico(simbolo)}</span><h2>${titulo}</h2></div>`;
        return `<section class="rsmSecao rsmDobra" aria-label="${titulo}">${cab}
            <div class="rsmDobraCorpo" id="${id}"${aberta ? "" : " hidden"}>${corpo}</div></section>`;
    }

    function metaRegistro(q, estados) {
        const [data, hora] = q.quando.split(" ");
        const compacta = celular.matches && estados.length > 1;
        const dataHora = celular.matches && estados.length ? hora : [curta(data), hora].filter(Boolean).join(" ");
        if (!q.quem) return dataHora;
        const primeiro = primeiroNome(q.quem);
        if (compacta) {
            const curto = primeiro.length <= 6 && estados.length === 2 ? "por " + primeiro : iniciais(q.quem);
            return junte(dataHora, curto);
        }
        const nome = q.autor ?? q.quem;
        const limite = celular.matches && estados.length ? 14 : 16;
        const autor = nome.length <= limite ? nome : primeiro.length <= limite ? primeiro : iniciais(q.quem);
        return junte(dataHora, "por " + autor);
    }

    function rodape(c, l) {
        const todos = l ? rastro(l) : [];
        const visiveis = aberto.rastro ? todos : todos.slice(0, 3);
        const linhas = visiveis.map((q, i) => {
            const estados = estadosVisiveis(q);
            const meta = metaRegistro(q, estados);
            return { classe: "rsmRastroItem", tag: "button",
                atributos: ` data-rsm="registro" data-registro="${i}" data-tipo="${esc(q.tipo)}" aria-haspopup="dialog"`,
                simbolo: `<span class="rsmIco">${icon(iconeRastro[q.tipo], P)}</span>`,
                rotulo: esc(q.titulo_curto ?? tituloRegistro(q)), fonteNoRotulo: q.tipo === "consulta",
                detalhe: esc(q.detalhe_curto ?? detalheRegistro(q)), meta: esc(meta), metaReticencias: false, selos: selosDaLinha(estados),
                titulo: junte(tituloRegistro(q), detalheRegistro(q), q.quando, q.quem && "por " + q.quem, nomesDosEstados(estados)) };
        });
        const registros = linhasDeDados(linhas).map((html) => `<li>${html}</li>`).join("");
        const inteiro = todos.length > 3
            ? `<button type="button" class="odLink rsmRastroTodos" data-rsm="rastro" aria-expanded="${!!aberto.rastro}">${aberto.rastro ? "Ver Menos" : "Ver Rastro Inteiro, " + quantos(todos.length, "registro", "registros")}</button>` : "";
        const nota = c.layout.nota;
        const pistas = c.rede ? c.pistas.length + c.pistas.reduce((n, p) => n + (p.outros_casos?.length || 0), 0) : "";
        return `${l ? dobra("Pistas", "link", "Pistas", pistas, `<div class="rsmPistas" id="caseLinks" aria-live="polite">${conteudoPistas(c)}</div>`) : ""}
            <div class="rsmRodape">
            ${l ? dobra("Rastro", "relogio", "Rastro do Caso", todos.length,
                registros ? `<ol class="rsmRastro">${registros}</ol>${inteiro}` : '<p class="rsmVazio">Nenhum registro datado no caso ainda.</p>') : ""}
            ${dobra("Notas", "lapis", "Anotações", nota ? 1 : 0, linhasDeDados([{ classe: "rsmNota", tag: "button",
                atributos: ' data-act="note" aria-haspopup="dialog"', simbolo: `<span class="rsmIco">${ico("note")}</span>`,
                rotulo: "Anotação do Caso", detalhe: esc(nota ? previa(nota, 32) || "Ver Anotação" : "Registre o Que Já Foi Verificado"),
                meta: esc(nota ? "Editar" : "Anotar"), titulo: nota || "Anotar" }])[0])}
            </div>`;
    }

    const tituloRegistro = (q) => q.tipo === "consulta" ? tituloEstudio(q.titulo) : q.titulo;
    const detalheRegistro = (q) => q.tipo === "consulta" ? (q.detalhe ?? q.selo?.texto ?? "") : junte(q.detalhe, q.meta);

    function abrirRegistro(c, indice) {
        const q = rastro(c.leitura)[indice];
        abrirDetalhe(c, { ...q, titulo: tituloRegistro(q), detalhe: junte(detalheRegistro(q), q.tipo === "consulta" && q.meta, nomesDosEstados(estadosVisiveis(q))),
            apoio: junte(q.quando, q.quem && "por " + q.quem), icone: iconeRastro[q.tipo] }, () => abrirRegistro(c, indice));
    }

    // Contato em comum entre as pessoas do caso, e o mesmo contato em outro caso da conta.
    function compararFontes(c, i) {
        const p = c.pistas[i];
        const nos = new Map(c.rede.nos.map((n) => [n.id, n]));
        const contato = nos.get(p.meio);
        const voltar = () => compararFontes(casoAtual(c.id) || c, i);
        const provas = [];
        const grupos = p.pessoas.map((id) => {
            const apoios = c.rede.arestas.filter((a) => a.de === id && a.para === p.meio)
                .flatMap((a) => a.apoios || []);
            const vistos = new Set();
            const linhas = apoios.filter((a) => {
                const chave = JSON.stringify(a);
                if (vistos.has(chave)) return false;
                vistos.add(chave);
                return true;
            }).map((a) => {
                const prova = a.lote ? provas.push({ ...a, pessoaId: c.pessoas[id] }) - 1 : null;
                return linhaDaGaveta({ icone: "documento", titulo: tituloEstudio(a.nome),
                    detalhe: junte(a.data || "Sem Data Registrada", prova !== null && "Ver Prova"),
                    acao: prova === null ? "" : `data-apoio="${prova}"` });
            }).join("");
            return `<section class="rsmGrupo"><h3>${esc(nomeEstudio(nos.get(id)?.rotulo, id))}</h3>${linhas}</section>`;
        }).join("");
        const corpo = no(`<div class="rsmGaveta"><p class="rsmRespostaGaveta">O contato em comum é uma pista. Confira as fontes de cada pessoa.</p>${grupos}</div>`);
        corpo.onclick = (e) => {
            const alvo = e.target.closest("[data-apoio]");
            if (!alvo) return;
            const { pessoaId, fonte, lote } = provas[alvo.dataset.apoio];
            consultas.consultarPessoa({ pessoaId, casoId: c.id, fonte, voltar,
                resultado: "/app/consulta/lote/" + Number(lote) + "?fonte=" + encodeURIComponent(fonte) });
        };
        gaveta.abrir({ titulo: "Comparar Fontes", apoio: contato?.sub || contato?.rotulo, selo: selado("link"), corpo });
    }

    function conteudoPistas(c) {
        if (!c.rede) return '<p class="rsmVazio">Atualizando ligações…</p>';
        const nos = new Map(c.rede.nos.map((n) => [n.id, n]));
        const tipos = { telefone: "Telefone", email: "E-mail", localizacao: "Endereço", endereco: "Endereço" };
        const linhas = c.pistas.flatMap((p, i) => {
            const meio = nos.get(p.meio);
            const nomes = p.pessoas.map((id) => ({ id, nome: nos.get(id)?.rotulo })).filter((pessoa) => pessoa.nome);
            const contato = meio?.sub || meio?.rotulo || "";
            const tipo = tipos[p.tipo] || "Contato";
            const rotulo = tipo + " em Comum";
            const pessoas = nomes.map(({ id, nome }) => nomeEstudio(nome, id)).join(", ");
            const comum = nomes.length > 1 ? [{ classe: "rsmPista", tag: "button",
                atributos: ` data-act="clue:${i}" aria-haspopup="dialog"`, simbolo: `<span class="rsmIco">${ico("link")}</span>`,
                rotulo, detalhe: esc(previa(contato, 32) || quantos(nomes.length, "Pessoa", "Pessoas")), titulo: junte(rotulo, contato, pessoas, p.indicio && "Indício"),
                selos: p.indicio ? selo("Indício", "neutro", "Base Comercial, sem Fé Pública") : "", meta: "Comparar Fontes" }] : [];
            return comum.concat((p.outros_casos || []).map((o) => ({ classe: "rsmPista outroCaso", tag: "a",
                atributos: ` href="#resumo/${Number(o.id)}"`, simbolo: `<span class="rsmIco">${ico("pasta")}</span>`,
                rotulo: tipo + " em Outro Caso", detalhe: esc(previa(tituloEstudio(o.nome), 32) || "Ver Caso"), meta: "Abrir Caso",
                titulo: junte(tituloEstudio(o.nome), contato) })));
        });
        return linhasDeDados(linhas).join("") || '<p class="rsmVazio">Nenhuma pista até agora. Contato em comum entre as pessoas do caso aparece aqui.</p>';
    }

    function semDocumento(c) {
        return `<section class="rsmConclusao comece" aria-labelledby="rsmTSemDoc">
            <div class="rsmConclusaoCab"><span class="rsmIco">${ico("alvo")}</span><h2 id="rsmTSemDoc">Este Caso Ainda Não Tem CPF ou CNPJ</h2></div>
            <p class="rsmComece">A leitura do caso parte de um CPF ou CNPJ. Adicione a pessoa ou a empresa para ver o que já sabemos.</p>
            <div class="rsmPessoasAcoes rsmSemDocAcoes">
                <button type="button" class="odBotao principal" data-act="addCaseTarget" aria-haspopup="dialog">${ico("mais")}Adicionar ao Caso</button>
                <button type="button" class="odBotao" data-act="attach" aria-haspopup="dialog">${ico("busca")}Escolher Ficha Existente</button>
            </div><div class="rsmPessoasAcoes rsmSemDocAcoes" id="rsmLigacoesFalha" aria-live="polite"></div></section>`;
    }

    // A folha do caso em barras: abas e títulos fixos já valem, as linhas chegam em cascata.
    function abertura(destino, id) {
        const { barra, caixa, repetir } = esqueletoEstudio;
        const linhas = (n, classe = "") => linhasDeDados(Array.from({ length: n }, (_, i) => ({ classe: "rsmEsp " + classe, titulo: "",
            atributos: ` style="--i:${i}"`, simbolo: caixa(32, 32, 8), rotulo: barra(i % 2 ? 128 : 160),
            fato: barra(i % 2 ? "56%" : "72%"), meta: barra(112) }))).join("");
        destino.innerHTML = `${topo({ id })}<article class="rsm rsmAbertura">
            <header class="rsmCab"><div class="rsmCabTopo"><div class="rsmIdent"><span class="rsmPasta">${ico("pasta")}</span>
                <div class="rsmIdentTexto"><h1>${barra("9em")}</h1><div class="rsmMeta">${barra(148)}${barra(176)}</div></div></div></div>
                <dl class="rsmFichas">${repetir(2, () => `<div><dt>${barra(72)}</dt><dd>${caixa(32, 32, 16)}<span class="rsmQuem">${barra(168)}</span></dd></div>`)}</dl>
            </header>
            <section class="rsmConclusao"><div class="rsmConclusaoCab"><span class="rsmIco">${ico("alvo")}</span><h2>${barra("11em")}</h2></div>
                <dl class="rsmNumeros">${repetir(4, () => `<div class="rsmNumero"><dt>${barra("70%")}</dt><dd class="rsmValor">${barra("50%")}</dd><dd class="rsmNumeroApoio">${barra("84%")}</dd></div>`)}</dl>
                ${linhas(3, "rsmItem")}</section>
            <section class="rsmSecao"><div class="rsmSecaoCab"><span class="rsmIco">${ico("lampada")}</span><h2>O Que Já Sabemos</h2></div>${linhas(5)}</section>
        </article>`;
        destino.querySelector(".rsmTopoAcoes").inert = true;
    }

    function desenhar(destino = area) {
        const c = atual();
        area = destino;
        if (aberto.id !== c.id) aberto = { id: c.id };
        const l = c.leitura;
        area.innerHTML = `${topo(c)}<article class="rsm" aria-labelledby="rsmTitulo" data-caso-atual="${Number(c.id)}" data-caso-nome="${esc(c.nome)}">
            ${cabecalho(c, l)}
            ${l ? conclusao(l) : semDocumento(c)}
            ${proxima(c, l)}
            ${l ? sabemos(l) + linha(l) : ""}
            ${rodape(c, l)}
        </article>`;
        area.onclick = clique;
        area.onsubmit = enviar;
        area.oninput = (e) => {
            if (e.target.id !== "rsmValorCampo") return;
            const digitos = e.target.value.replace(/\D/g, "").replace(/^0+/, "").slice(0, 12);
            e.target.value = digitos ? reais(Number(digitos)) : "";
        };
        area.onkeydown = (e) => {
            if (e.key === "Escape" && e.target.id === "rsmValorCampo") fecharValor();
        };
        const menu = area.querySelector(".resumoMais");
        menu.onkeydown = (e) => {
            if (e.key !== "Escape" || !menu.open) return;
            menu.open = false;
            menu.querySelector("summary").focus();
        };
        membros(c);
    }
    const montado = () => area?.isConnected && atual();
    celular.addEventListener("change", () => {
        if (montado()) desenhar();
    });

    // Depois das ligações: pistas, quantas pessoas e o contador do celular.
    function atualizarLigacoes(c) {
        if (montado() !== c) return;
        const caixa = area.querySelector("#caseLinks");
        if (caixa) caixa.innerHTML = conteudoPistas(c);
        const qtd = area.querySelector('[data-dobra="Pistas"] .rsmQtd');
        if (qtd) qtd.textContent = c.pistas.length + c.pistas.reduce((n, p) => n + (p.outros_casos?.length || 0), 0);
        area.querySelector("#rsmNoCaso").innerHTML = noCaso(c);
    }

    function fecharValor() {
        aberto.valor = false;
        desenhar();
        area.querySelector('[data-rsm="valor"]')?.focus({ preventScroll: true });
    }
    // O acervo troca o caso por uma cópia quando as pessoas mudam: leia o atual a cada passo, pelo id.
    const casoAtual = (id) => (atual()?.id === id ? atual() : null);

    async function enviar(e) {
        if (e.target.dataset.rsmForm !== "valor") return;
        e.preventDefault();
        const id = atual().id, form = e.target, campo = form.querySelector("input");
        const digitos = campo.value.replace(/\D/g, "");
        form.inert = true;
        try {
            const r = await api("/caso/" + id, { valor_divida: digitos ? Number(digitos) : null }, "PATCH");
            const c = casoAtual(id);
            if (!c) return;
            const l = c.leitura;
            l.valor_divida = r.valor_divida;
            const n = l.conclusao.numeros.find((x) => x.acao === "valor_divida");
            if (n) n.valor = r.valor_divida ? reais(r.valor_divida.centavos) : "Informar";
            if (montado() === c) fecharValor();
        } catch (err) {
            form.inert = false;
            form.querySelector(".rsmErro").textContent = err.message;
        }
    }

    async function marcarFeita(botao) {
        const { id, layout: { tarefa } } = atual();
        botao.disabled = true;
        const gravar = async (valor) => {
            const antes = casoAtual(id);
            if (!antes) throw new Error("Abra o caso de novo para desfazer.");
            const r = await api("/caso/" + id, { layout: { tarefa: valor }, revisao: antes.revisao, resumo: true }, "PUT");
            const c = casoAtual(id);
            if (!c) return;
            c.layout.tarefa = valor;
            c.revisao = r.revisao;
            if (montado() === c) desenhar();
        };
        try {
            await gravar("");
            toast("Próxima ação feita", () => gravar(tarefa).catch((err) => toast(err.message)));
        } catch (err) {
            botao.disabled = false;
            toast(err.message);
        }
    }

    function clique(e) {
        const alvo = e.target.closest("[data-rsm]");
        if (!alvo) return;
        const c = atual(), familia = alvo.dataset.familia;
        switch (alvo.dataset.rsm) {
            case "pessoas": {
                aberto.pessoas = !aberto.pessoas;
                area.querySelector("#rsmPessoas").hidden = !aberto.pessoas;
                alvo.setAttribute("aria-expanded", String(aberto.pessoas));
                break;
            }
            case "itens":
            case "rastro":
            case "dobra": {
                const chave = alvo.dataset.dobra || alvo.dataset.rsm;
                aberto[chave] = !aberto[chave];
                desenhar();
                area.querySelector(alvo.dataset.dobra ? `[data-dobra="${chave}"]` : `[data-rsm="${chave}"]`)?.focus({ preventScroll: true });
                break;
            }
            case "numero": {
                const n = c.leitura.conclusao.numeros[Number(alvo.dataset.numero)];
                abrirDetalhe(c, { titulo: n.rotulo, detalhe: n.valor_completo ?? n.valor, apoio: n.apoio, icone: "alvo" });
                break;
            }
            case "valor":
                aberto.valor = true;
                desenhar();
                area.querySelector("#rsmValorCampo").focus();
                break;
            case "valorCancelar":
                fecharValor();
                break;
            case "espera": {
                const pedido = c.leitura.esperando[Number(alvo.dataset.espera)];
                abrirDetalhe(c, { titulo: pedido.titulo_completo ?? pedido.titulo, detalhe: pedido.detalhe_completo ?? pedido.detalhe,
                    apoio: pedido.desde && "Desde " + pedido.desde, icone: "ampulheta" });
                break;
            }
            case "feita":
                marcarFeita(alvo);
                break;
            case "item":
                abrirItem(c, Number(alvo.dataset.item));
                break;
            case "pergunta":
                abrirPergunta(c, familia);
                break;
            case "registro":
                abrirRegistro(c, Number(alvo.dataset.registro));
                break;
            case "evento":
                abrirEvento(c, Number(alvo.dataset.evento));
                break;
            case "linha":
                abrirLinhaInteira(c);
                break;
        }
    }

    return { abertura, desenhar, atualizarLigacoes, compararFontes };
};
