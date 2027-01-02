"use strict";

window.imovelEstudio = (() => {
    const esc = valor => String(valor ?? "").replace(/[&<>"']/g, c => "&#" + c.charCodeAt(0) + ";").replaceAll("—", ",");
    const icone = chave => categoriasEstudio.icone(chave === "doc" ? "certidoes" : chave);
    const id = valor => Number.isSafeInteger(Number(valor)) && Number(valor) > 0 ? Number(valor) : "";
    const ficha = pessoa => id(pessoa) ? "#perfil/" + id(pessoa) : "";
    const imovel = bem => id(bem) ? "#imovel/" + id(bem) : "";
    function endereco(valor) {
        if (typeof valor !== "string" || !valor.trim()) return "";
        try {
            const url = new URL(valor, location.href);
            return url.origin === location.origin && /^https?:$/.test(url.protocol) ? valor : "";
        } catch { return ""; }
    }
    const link = (titulo, href, classe = "", atributos = "") => href
        ? `<a class="odBotao ${classe}" href="${esc(href)}" ${atributos}>${titulo}</a>` : "";
    const botao = (titulo, acao, indice = 0, classe = "", atributos = "") =>
        `<button type="button" class="odBotao ${classe}" data-im-acao="${acao}" data-indice="${indice}" ${atributos}>${titulo}</button>`;
    const selo = (texto, tom = "") => texto ? `<span class="imSelo ${tom}">${esc(texto)}</span>` : "";
    const camposEditaveis = new Set(["cib", "codigo_incra", "inscricao_iptu", "car"]);
    const avatar = p => `<span class="imAvatar" aria-hidden="true">${esc(p.iniciais || identidadeEstudio.iniciais(p.nome, p.empresa ? "PJ" : "PF"))}</span>`;
    const texto = (titulo, apoio) => `<div class="imTexto"><strong>${esc(titulo)}</strong>${apoio ? `<small>${esc(apoio)}</small>` : ""}</div>`;
    const fato = (rotulo, valor, atencao = false) =>
        `<div${atencao ? ' class="at"' : ""}><dt>${esc(rotulo)}</dt><dd>${esc(valor ?? "Não Informado")}</dd></div>`;
    const fatos = lista => lista.map(f => fato(f.rotulo, f.valor, f.tom === "at")).join("");
    const linha = (figura, titulo, apoio, acao = "", marca = "", classe = "") =>
        `<div class="imLinha ${classe}">${figura}${texto(titulo, apoio)}${marca || acao ? `<div class="imAcoes">${marca}${acao}</div>` : ""}</div>`;
    const cabecalho = (titulo, apoio) => `<header class="imCab"><h2 tabindex="-1">${esc(titulo)}</h2>${apoio ? `<small>${esc(apoio)}</small>` : ""}</header>`;
    const cartao = (titulo, apoio, conteudo) => `<section class="imCartao">${cabecalho(titulo, apoio)}${conteudo}</section>`;
    const quantidade = (n, singular, plural) => n + " " + (n === 1 ? singular : plural);

    function hero(titulo, tipo, dados, resumo, onus = "") {
        return `<section class="imHero"><div class="imHeroTopo"><div><h2>${esc(titulo)}</h2><dl class="imFatos">${fatos(dados)}</dl></div>
            <div class="imCena">${onus ? `<span class="imPlaca">${iconeEstudio("cadeado")}${esc(onus)}</span>` : ""}${maqueteEstudio(tipo)}</div></div>
            <dl class="imFaixa">${fatos(resumo)}</dl></section>`;
    }

    function cartoesBens(bens) {
        if (!bens.length) return "";
        const situacoes = { confirmado: ["Confirmado na Matrícula", "ok"], falta: ["Falta Confirmar", "at"], foi: ["Já Foi Dono", ""] };
        return `<div class="imBens">${bens.map((bem, i) => `<article class="imCartao imBem">
            <div class="imPalco">${selo(...(Object.hasOwn(situacoes, bem.situacao) ? situacoes[bem.situacao] : situacoes.falta))}${maqueteEstudio(bem.desenho)}</div>
            <div class="imBemCorpo"><h3>${esc(bem.titulo)}</h3><small>${esc(bem.endereco)}</small>
                <dl>${fatos((bem.linhas || []).slice(0, 3))}</dl>
                <div class="imBotoes">${link("Abrir Imóvel", imovel(bem.bem_id))}
                    ${bem.atalho?.chave ? botao(esc(bem.atalho.titulo), "bem", i) : ""}</div></div></article>`).join("")}</div>`;
    }

    function barra(donos) {
        if (!donos.length) return "";
        const partes = donos.map(d => d.parte?.texto ? d.parte.valor : null);
        const conhecida = partes.every(p => Number.isFinite(p) && p >= 0 && p <= 100)
            && Math.abs(partes.reduce((soma, parte) => soma + parte, 0) - 100) <= .5;
        return `<div class="imPartes${conhecida ? "" : " hachurada"}" role="img" aria-label="${esc(conhecida
            ? donos.map(d => d.nome + " " + d.parte.texto).join(", ") : "Partes a Conferir")}">
            ${conhecida ? partes.map(p => `<span style="flex-grow:${p}"></span>`).join("") : ""}</div>`;
    }

    function donosAtuais(donos) {
        return `<div class="imTitulares" data-quantidade="${donos.length}">${donos.map((d, i) => {
            const marca = d.nova ? selo("Ficha Nova", "ok") : d.consultas > 0
                ? selo(quantidade(d.consultas, "Consulta na Ficha", "Consultas na Ficha")) : "";
            return `<article class="imTitular"><div class="imNome">${avatar(d)}${texto(d.nome, [d.apoio, d.falecido && "Falecido"].filter(Boolean).join(", "))}
                <strong class="imParte${d.parte?.texto ? "" : " indefinida"}">${esc(d.parte?.texto || "A Conferir")}</strong></div>
                <dl class="imDadosDono"><div><dt>${d.empresa ? "CNPJ" : "CPF"}</dt><dd>${esc(d.documento || "Não Informado")}
                    ${d.documento ? botao(iconeEstudio("copy"), "copiar", i, "imCopia", 'aria-label="Copiar Documento"') : ""}</dd></div>
                    ${fato("Como Adquiriu", d.aquisicao)}</dl>
                <div class="imBotoes">${link("Abrir Ficha", ficha(d.pessoa_id)) || botao(d.documento ? "Criar Ficha" : d.empresa ? "Informar CNPJ" : "Informar CPF", "dono", i)}${marca}</div></article>`;
        }).join("")}</div>`;
    }

    const periodo = faixa => [faixa.de, faixa.atual ? "Hoje" : faixa.ate].filter(Boolean).join(" a ");
    function atos(faixa) {
        if (!faixa) return "";
        return `<h3>${esc([faixa.nomes, periodo(faixa)].filter(Boolean).join(", "))}</h3>${faixa.atos.map(a => `<div class="imAto">
            ${linha(icone(a.icone), a.titulo, a.data, "", a.aberto ? selo("Em Aberto", "at") : "")}
            ${a.trecho ? `<details><summary>Ver o Texto do Cartório</summary><blockquote>${esc(a.trecho)}</blockquote></details>` : ""}</div>`).join("")}`;
    }

    function matricula(d) {
        const m = d.imovel || {};
        const donos = d.donos || [];
        const pronta = d.status === "concluida";
        const garantias = d.garantias || [];
        const passos = (d.passos || []).slice(0, 3);
        const historia = d.historia || [];
        const inicial = Math.max(0, historia.findIndex(f => f.atual));
        const dados = [
            { rotulo: "Imóvel", valor: [m.titulo, m.area].filter(Boolean).join(", ") || null },
            { rotulo: "Endereço", valor: m.endereco || m.cidade }, { rotulo: "Matrícula", valor: m.matricula },
            { rotulo: "Cartório", valor: m.cartorio },
        ];
        const titulo = ["Matrícula", m.matricula].filter(Boolean).join(" ");
        const topo = hero(pronta ? d.frase || titulo : titulo, m.tipo, dados, pronta ? [
            { rotulo: "Pode Ser Vendida?", valor: d.vendida?.texto, tom: d.vendida?.tom },
            { rotulo: "Quem Assina", valor: d.assinam }, { rotulo: "Dívida Registrada", valor: d.divida },
            { rotulo: "Data do Documento", valor: d.data },
        ] : [], garantias.length ? /garantia|hipoteca|fiduciária/i.test([d.frase, ...garantias.map(g => g.titulo)].join(" "))
            ? "Em Garantia" : "Ônus Registrado" : "");
        if (!pronta) {
            const lendo = ["pendente", "processando"].includes(d.status);
            const falhou = ["falhou", "ilegivel"].includes(d.status);
            const custo = d.preco === 0 ? "Na Cota" : Number.isFinite(d.preco) ? moedaEstudio.formatarReais(d.preco) : "";
            const pedido = lendo ? '<p class="lendoMatricula" role="status">Lendo a Matrícula</p>'
                : window.pedidoLeituraMatriculaEstudio && custo ? pedidoLeituraMatriculaEstudio(esc(custo)) : "";
            return topo + `<div class="imCorpo">${cartao("Matrícula Explicada", "", `<div class="imLeitura">
                ${falhou ? '<p role="status">Não foi possível ler este documento. O valor voltou para o saldo.</p>' : ""}
                ${link("Abrir Documento da Matrícula", endereco(d.pdf), "", 'target="_blank" rel="noopener"')}
                ${pedido || (!falhou ? "<p>Leitura Indisponível</p>" : "")}<p class="erroLeitura" role="alert" hidden></p>
                <div data-im-preco hidden></div></div>`)}</div>`;
        }
        const bens = ficha((donos.find(p => id(p.pessoa_id) === id(d.pessoa_id)) || donos.find(p => id(p.pessoa_id)))?.pessoa_id);
        const avisos = garantias.map((g, i) => linha(icone("cadeado"), g.titulo, g.texto,
            g.trecho ? botao("Ver o Texto do Cartório", "garantia", i) : "", "", "imGarantia")).join("");
        const verBem = m.bem_id ? linha(icone("bens"), "Imóvel em Bens", "",
            link("Ver em Bens", bens ? bens + "/bens" : imovel(m.bem_id))) : "";
        const recomendacoes = passos.map((p, i) => {
            let acao = "";
            if (p.acao === "tarefa" && p.tarefa && typeof window.tarefaEstudio === "function")
                acao = botao("Criar Tarefa", "passo", i);
            if (p.acao === "consultas" && p.chaves?.length && (p.pessoas?.length || d.pessoa_id))
                acao = botao("Ver Consultas", "passo", i);
            if (p.acao === "matricula" && p.chaves?.length && (p.pessoas?.length || d.pessoa_id))
                acao = botao("Pedir Matrícula", "passo", i);
            return linha(icone(p.icone), p.titulo, p.motivo, acao);
        }).join("");
        const outras = (d.outras || []).map((p, i) => {
            const doc = p.empresa ? "CNPJ" : "CPF";
            return linha(avatar(p), p.nome, p.papel, link("Abrir Ficha", ficha(p.pessoa_id)) ||
                botao(p.tem_documento ? "Criar Ficha" : "Informar " + doc, "pessoa", i),
                selo(p.tem_documento ? doc + " na Matrícula" : "Sem " + doc + " na Matrícula", p.tem_documento ? "" : "at"));
        }).join("");
        const historico = historia.length ? cartao("De Dono em Dono", quantidade(historia.length, "Período", "Períodos"),
            `<div class="imHistoria"><div class="imPeriodos" role="group" aria-label="Períodos de Propriedade">${historia.map((f, i) =>
                botao(`<span><small>${esc(periodo(f))}</small><strong>${esc(f.nomes)}</strong></span>`, "periodo", i, "odOpcao", `aria-pressed="${i === inicial}"`)).join("")}
                </div><div data-im-atos>${atos(historia[inicial])}</div></div>`) : "";
        return `${topo}<div class="imCorpo">
            ${cartao("Quem É Dono Hoje", d.desde && "Desde " + d.desde,
                barra(donos) + (donos.length ? donosAtuais(donos) : '<p class="imSemDados">Donos Não Identificados</p>') + avisos + verBem)}
            ${recomendacoes ? cartao("Próximos Passos", quantidade(passos.length, "Sugestão", "Sugestões"), recomendacoes) : ""}
            ${outras ? `<section class="imOutras"><h2>Outras Pessoas da Matrícula</h2><div class="imCartao">${outras}</div></section>` : ""}
            ${historico}${(d.alertas || []).length ? cartao("Alertas da Leitura", "", `<ul>${d.alertas.map(a => `<li>${esc(a)}</li>`).join("")}</ul>`) : ""}</div>`;
    }

    function paginaBem(d) {
        const consultas = d.consultas || [], donos = d.donos || [];
        const linhas = consultas.map((c, i) => {
            const abrir = endereco(c.abrir);
            const temAlvo = c.fontes?.length && id(d.pessoa?.id);
            let acao = "";
            if (c.estado === "pronta") acao = link("Abrir", abrir);
            if (c.estado === "consultar" && temAlvo) acao = botao(iconeEstudio("consultar") + "Consultar", "consulta", i, "principal");
            if (c.estado === "falta" && c.falta) {
                const informar = "Informar " + esc(c.falta.rotulo);
                if (camposEditaveis.has(c.falta.campo)) acao = botao(informar, "campo", i);
                else if (temAlvo) acao = botao(informar, "consulta", i);
            }
            return linha(icone(c.icone), c.titulo, c.apoio, acao, selo(c.selo, c.estado === "pronta" ? "ok" : c.estado === "falta" ? "at" : ""));
        }).join("");
        return hero(d.titulo, d.tipo, d.fatos || [], d.situacao || []) + `<div class="imCorpo">
            ${cartao("Consultas deste Imóvel", (d.feitas || 0) + " de " + consultas.length + " feitas",
                linhas || '<p class="imSemDados">Nenhuma Consulta Disponível</p>')}
            ${cartao(donos.length === 1 ? "Dono" : "Donos", quantidade(donos.length, "pessoa", "pessoas"),
                donos.map(p => linha(avatar(p), p.nome, (p.parte?.texto || p.parte) ? "Parte de " + (p.parte.texto || p.parte) : "Parte a Conferir", link("Abrir Ficha", ficha(p.pessoa_id)))).join("")
                    || '<p class="imSemDados">Donos Não Identificados</p>')}</div>`;
    }

    function gaveta(titulo, apoio, html, chave, origem) {
        const corpo = document.createElement("div");
        corpo.className = "imGaveta";
        corpo.innerHTML = html;
        const marca = document.createElement("div");
        marca.innerHTML = icone(chave);
        EstudioGaveta.abrir({ titulo, apoio, corpo, selo: marca.firstElementChild, tamanho: "medio", origem });
        return corpo;
    }

    function formulario({ titulo, apoio, rotulo, resumo = "", chave, origem, atual, salvar }) {
        const corpo = gaveta(titulo, apoio, `<form>${resumo}${rotulo ?
            `<label>${esc(rotulo)}<input class="odCampo" name="valor" required maxlength="${chave === "identidade" ? 32 : 80}" autocomplete="off"></label>` : ""}
            <p class="imErro" role="alert" hidden></p><button type="submit" class="odBotao principal">Salvar</button></form>`, chave, origem);
        const form = corpo.querySelector("form"), campo = form.elements.valor, botao = form.querySelector("button");
        form.onsubmit = async e => {
            e.preventDefault();
            if (botao.disabled) return;
            const valor = campo?.value.trim();
            if (campo && !valor) return campo.focus();
            const erro = form.querySelector(".imErro");
            erro.hidden = true;
            botao.disabled = true;
            try {
                const resposta = await salvar(valor);
                if (atual() && EstudioGaveta.vigente(corpo)) {
                    EstudioGaveta.dispensar();
                    resposta();
                }
            } catch (e) {
                erro.textContent = String(e.message).replaceAll("—", ",");
                erro.hidden = false;
                botao.disabled = false;
            }
        };
    }

    // Os rótulos fixos aparecem na hora. Só o que vem do cartório ou da conta espera.
    function esqueleto(leitura) {
        const { barra, caixa, repetir } = esqueletoEstudio;
        const campos = (rotulos, larguras) => rotulos.map((rotulo, i) => `<div><dt>${rotulo}</dt><dd>${barra(larguras[i % larguras.length])}</dd></div>`).join("");
        const bloco = (titulo, conteudo) => `<section class="imCartao"><header class="imCab"><h2>${titulo}</h2><small>${barra(96)}</small></header>${conteudo}</section>`;
        const item = (figura, i = 0, selo = caixa(92, 28, 8)) => `<div class="imLinha">${figura}<div class="imTexto"><strong>${barra([150, 118, 136][i])}</strong><small>${barra([112, 140, 96][i])}</small></div>
            <div class="imAcoes">${selo}<span class="odBotao">${barra(76)}</span></div></div>`;
        const dono = `<article class="imTitular"><div class="imNome">${caixa(56, 56, 14)}<div class="imTexto"><strong>${barra(140)}</strong><small>${barra(72)}</small></div>${barra(64, 26)}</div>
            <dl class="imDadosDono">${campos([barra(32), "Como Adquiriu"], [124, 80])}</dl><div class="imBotoes"><span class="odBotao">${barra(84)}</span></div></article>`;
        return `<div data-im-esqueleto aria-hidden="true">
            <section class="imHero"><div class="imHeroTopo"><div><h2>${barra("72%", ".8em")}</h2><dl class="imFatos">${leitura
                ? campos(["Imóvel", "Endereço", "Matrícula", "Cartório"], [150, 168, 72, 140]) : campos([barra(56), "Área", "Matrícula", "Cartório"], [108, 72, 80, 140])}</dl></div>
                <div class="imCena">${caixa("100%", "auto", 16)}</div></div>
                <dl class="imFaixa">${leitura ? campos(["Pode Ser Vendida?", "Quem Assina", "Dívida Registrada", "Data do Documento"], [120, 104, 96, 88])
                    : campos(["Situação", barra(104), barra(40), "Última Conferência"], [104, 96, 112, 88])}</dl></section>
            <div class="imCorpo">${leitura ? bloco("Quem É Dono Hoje", `<div class="imPartes">${caixa("100%", 16, 0)}</div><div class="imTitulares" data-quantidade="1">${dono}</div>`)
                : bloco("Consultas deste Imóvel", repetir(3, i => item(caixa(40, 38, 11), i))) + bloco("Dono", item(caixa(44, 44, 12), 0, ""))}</div></div>`;
    }

    async function abrir(area, tipo, identificador, { atual, api, setHeader, consultar, recarregar, toast, start }) {
        const leitura = tipo === "matricula";
        const caminho = "/" + tipo + "/" + identificador;
        const nome = leitura ? "Matrícula Explicada" : "Imóvel";
        const baseVoltar = leitura ? { label: "Consultas", href: "#consultas" } : { label: "Pessoas", href: "#pessoas" };
        area.className = "imPagina";
        setHeader(nome, { back: baseVoltar });
        let dados;

        function desenhar(d) {
            dados = d;
            const m = d.imovel || {};
            const pdf = endereco(d.pdf);
            const pessoa = leitura ? null : d.pessoa;
            const donosComFicha = leitura ? [] : (d.donos || []).filter(p => id(p.pessoa_id));
            const dono = donosComFicha.find(p => id(p.pessoa_id) === id(pessoa?.id)) || donosComFicha[0];
            const titulo = leitura ? ["Matrícula", m.matricula].filter(Boolean).join(" ") : d.titulo;
            const acaoTopo = (icone, rotulo) => iconeEstudio(icone) + "<span>" + rotulo + "</span>";
            const acoes = leitura
                ? link(acaoTopo("doc", "Ver o Documento"), pdf, "imTopoAcao", 'target="_blank" rel="noopener" aria-label="Ver o Documento"')
                    + link(acaoTopo("download", "Baixar PDF"), pdf, "principal imTopoAcao", 'download aria-label="Baixar PDF"')
                : dono ? botao(acaoTopo("pasta", "Pôr no Caso"), "caso", 0, "imTopoAcao", 'aria-label="Pôr no Caso"') : "";
            setHeader(titulo || nome, { back: ficha(pessoa?.id) ? { label: pessoa.nome, href: ficha(pessoa.id) + "/bens" } : baseVoltar, actions: acoes });
            const caso = document.querySelector('#studioActions [data-im-acao="caso"]');
            if (caso) caso.onclick = () => porNoCaso({ id: dono.pessoa_id, nome: dono.nome }, caso);
            area.innerHTML = leitura ? matricula(d) : paginaBem(d);
            const pe = area.querySelector("[data-im-preco]");
            if (pe) window.ligarLeituraMatriculaEstudio?.(d, {
                buscar: seletor => area.querySelector(seletor), ativa: () => atual() && area.contains(pe),
                pe: node => { pe.replaceChildren(...(node ? [node] : [])); pe.hidden = !node; },
                pendente: recarregar, concluida: recarregar,
            });
        }

        async function porNoCaso(pessoa, origem) {
            if (!window.EstudioAlvos) return;
            const espera = EstudioGaveta.esperar({ nome: "Pôr no Caso", titulo: "Pôr no Caso", origem });
            try {
                const [f, lista] = await Promise.all([api("/ficha/" + id(pessoa.id)), api("/lista?modo=casos&q=&page=1")]);
                if (!atual() || !EstudioGaveta.vigente(espera)) return;
                const valor = f.p?.documento;
                if (!valor) throw Error("Informe o Documento da Pessoa Dona para Pôr no Caso.");
                const caso = lista.casos?.find(c => !c.arquivado);
                const corpo = gaveta("Pôr no Caso", dados.titulo,
                    `<p>A pessoa dona, ${esc(pessoa.nome)}, será vinculada ao caso.</p>${botao("Continuar", "continuar")}`, "bens", origem);
                corpo.querySelector("button").onclick = () => caso
                    ? window.EstudioAlvos.abrir({ valor, caso, origem: "caso" })
                    : start(valor);
            } catch (e) {
                EstudioGaveta.falhar(espera, e.message, () => porNoCaso(pessoa, origem));
            }
        }

        const consultarFontes = (pessoa, fontes, campos, origem) => consultar({ pessoaId: id(pessoa), fontes, campos, origem });
        function abrirPasso(p, origem) {
            const pessoas = (p.pessoas || []).filter(id);
            const donos = dados.donos || [];
            const alvo = pessoas[0] || dados.pessoa_id;
            if (p.acao === "tarefa") {
                const ligados = (pessoas.length ? pessoas : donos.map(d => d.pessoa_id).filter(id)).map(i => {
                    const dono = donos.find(d => id(d.pessoa_id) === id(i));
                    return { tipo: "pessoa", id: id(i), titulo: dono?.nome || "Ficha da Pessoa", apoio: dono?.apoio || "" };
                });
                return window.tarefaEstudio?.({ ...p.tarefa, ligados });
            }
            if (pessoas.length < 2) return consultarFontes(alvo, p.chaves, undefined, origem);
            const corpo = gaveta("Ver Consultas", p.titulo, pessoas.map((i, j) =>
                botao(esc(donos.find(d => id(d.pessoa_id) === id(i))?.nome || "Ficha da Pessoa"), "escolher", j)).join(""), "certidoes", origem);
            corpo.onclick = e => {
                const b = e.target.closest("[data-indice]");
                if (b) consultarFontes(pessoas[Number(b.dataset.indice)], p.chaves, undefined, b);
            };
        }

        async function ligarPessoa(p, documento) {
            const r = await api(caminho + "/pessoa", { chave: p.chave, documento });
            return () => {
                Object.assign(p, r);
                desenhar(dados);
                area.querySelector(`a[href="${ficha(r.pessoa_id)}"]`)?.focus();
            };
        }

        // Com o número na matrícula, basta confirmar. Sem ele, a pessoa nasce na gaveta Adicionar Alvo.
        function identificar(p, documentoNaMatricula, origem) {
            const doc = p.empresa ? "CNPJ" : "CPF";
            if (!documentoNaMatricula) return window.EstudioAlvos.abrir({
                tipo: p.empresa ? "cnpj" : undefined, nome: p.nome, usar: "Usar na Matrícula", soPessoa: true, foco: origem,
                aoUsar: ({ documento }) => ligarPessoa(p, documento).then(pronto => { if (atual()) pronto(); },
                    e => toast(e.message, { estado: "falhou" })),
            });
            formulario({
                titulo: "Criar Ficha",
                apoio: "Matrícula " + (dados.imovel?.matricula || ""), chave: "identidade", origem, atual,
                rotulo: "",
                resumo: linha(avatar(p), p.nome, p.papel || "Citado na Matrícula", "", selo(doc + " na Matrícula")),
                salvar: () => ligarPessoa(p),
            });
        }

        area.onclick = e => {
            const b = e.target.closest("[data-im-acao]");
            if (!b || !dados) return;
            const i = Number(b.dataset.indice), c = dados.consultas?.[i];
            switch (b.dataset.imAcao) {
            case "copiar":
                if (!navigator.clipboard) return toast("Não Foi Possível Copiar", { estado: "falhou" });
                navigator.clipboard.writeText(dados.donos[i].documento).then(
                    () => toast("Documento Copiado"), () => toast("Não Foi Possível Copiar", { estado: "falhou" }));
                break;
            case "dono": identificar(dados.donos[i], !!dados.donos[i].documento, b); break;
            case "pessoa": identificar(dados.outras[i], dados.outras[i].tem_documento, b); break;
            case "garantia": {
                const g = dados.garantias[i];
                gaveta("Texto do Cartório", g.ato, `<blockquote>${esc(g.trecho)}</blockquote>`, "matricula", b);
                break;
            }
            case "passo": abrirPasso(dados.passos[i], b); break;
            case "periodo":
                area.querySelectorAll('[data-im-acao="periodo"]').forEach(el => el.setAttribute("aria-pressed", String(el === b)));
                area.querySelector("[data-im-atos]").innerHTML = atos(dados.historia[i]);
                break;
            case "consulta": consultarFontes(dados.pessoa?.id, c.fontes, c.campos, b); break;
            case "campo":
                formulario({
                    titulo: "Informar " + c.falta.rotulo, apoio: dados.titulo, rotulo: c.falta.rotulo, chave: c.icone, origem: b, atual,
                    async salvar(valor) {
                        const atualizado = await api(caminho, { campo: c.falta.campo, valor }, "PATCH");
                        return () => {
                            desenhar(atualizado);
                            area.querySelector(".imCab h2")?.focus();
                        };
                    },
                });
                break;
            }
        };

        try {
            await esqueletoEstudio.aguardar(area, api(caminho), { nome, atual, desenhar: () => esqueleto(leitura), pronto: desenhar });
        } catch {
            if (!atual()) return;
            area.innerHTML = vazioEstudio({ icone: "falha", titulo: "Não Foi Possível Carregar", frase: "Tente abrir esta página novamente.",
                botao: '<button class="odBotao principal" type="button" data-im-repetir>Tentar de Novo</button>' });
            area.querySelector("[data-im-repetir]").onclick = recarregar;
        }
    }

    // A gaveta da ficha pede aqui o dado que falta. Ele fica guardado no imóvel, como na página dele.
    function informar({ consulta, titulo, origem, gravar, pronto }) {
        formulario({ titulo: "Informar " + consulta.falta.rotulo, apoio: titulo, rotulo: consulta.falta.rotulo, chave: consulta.icone, origem,
            atual: () => true, salvar: async valor => {
                const dados = await gravar({ campo: consulta.falta.campo, valor });
                return () => pronto(dados);
            } });
    }

    return { abrir, cartoesBens, informar, editavel: campo => camposEditaveis.has(campo) };
})();
