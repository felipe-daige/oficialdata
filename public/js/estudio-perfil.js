// Carregado na primeira abertura de uma ficha.
import { fichaPessoa } from "./estudio-ficha-pessoa.js";
import { fichaRisco } from "./estudio-ficha-risco.js";
import { fichaCredito } from "./estudio-ficha-credito.js";
import { fichaContatos } from "./estudio-ficha-contatos.js";
import { completarBasico } from "./estudio-ficha-identidade.js";
import { partes } from "./estudio-ficha-partes.js";
import { buscaDaFicha } from "./estudio-ficha-busca.js";

const telas = { ...fichaPessoa, ...fichaRisco, ...fichaCredito, ...fichaContatos };
// Preserve o texto original para a cópia e para as chaves de agrupamento.
const textoFicha = (valor) => String(valor ?? "").replace(/\s*[·—]\s*/g, ", ");

function tipoTelefone(numero) {
    // Só classificar linhas brasileiras completas. Não completar números parciais.
    if (!/^(?:\+55)?[\d\s().-]+$/.test(numero)) return "";
    const nacional = numero.replace(/\D/g, "").replace(/^55(?=\d{10,11}$)/, "");
    const local = nacional.replace(/^[1-9]\d(?=\d{8,9}$)/, "");
    if (/^9\d{8}$/.test(local)) return "Celular";
    if (/^[2-5]\d{7}$/.test(local)) return "Fixo";
    return "";
}

function camposContato(tipo, no, valor) {
    if (tipo === "email") return [["E-mail", valor]];
    if (tipo === "telefone") return [["Número", valor], ["Tipo", tipoTelefone(valor)]];
    if (!no.logradouro?.trim()) return [["Endereço", textoFicha(valor)]];
    return [
        ["Logradouro", [no.logradouro, no.numero].filter(Boolean).join(", ")],
        ["Complemento", no.complemento],
        ["Bairro", no.bairro],
        ["Cidade", [no.cidade, no.uf].filter(Boolean).join("/")],
        ["CEP", String(no.cep ?? "").replace(/^(\d{5})(\d{3})$/, "$1-$2")],
    ];
}

// A pergunta que cada fonte responde. Fonte fora do mapa mostra o próprio nome.
const PERGUNTAS = {
    busca_processual_nacional: "Tem processo em outros tribunais?",
    tjsp_eproc_distribuicao_primeiro_grau: "Tem processo novo em São Paulo?",
    pesquisa_previa_bens: "Tem imóvel registrado no estado?",
    sigef_parcelas: "Tem terra registrada no Incra?",
    inpi_marcas_titular: "Tem marca registrada?",
    pgfn_devedores: "Deve à União?",
    cadin_nacional: "Tem pendência com órgãos federais?",
    protestos: "Tem protesto em cartório?",
    participacao_societaria: "É sócio de alguma empresa?",
    credito_score_pf: "Tem negativação e qual o score?",
    credito_score_pj: "Tem negativação e qual o score?",
    serasa: "Tem negativação na Serasa?",
    quod_restritivo_acoes: "Tem negativação na Quod?",
    renda_presumida: "Qual a renda estimada?",
    cadastro: "A empresa está ativa e quem são os sócios?",
    cadastro_pf: "O CPF está regular?",
    cadastro_quod: "Existe endereço ou telefone mais novo?",
    investigativa_cpf: "Quem são os parentes e os contatos?",
    cnd_federal: "A certidão federal pode sair positiva?",
    cndt: "Deve à Justiça do Trabalho?",
    mte_certidao_debitos: "Tem débito trabalhista?",
    cnd_estadual: "Está em dia com o estado?",
    cnd_municipal: "Está em dia com a prefeitura?",
    improbidade: "Tem condenação por improbidade?",
    ceis: "Está impedido de contratar com o governo?",
    cnep: "Foi punido pela Lei Anticorrupção?",
    tcu_contas_irregulares: "Teve contas julgadas irregulares?",
};
const mudaConclusao = (categoria, chave) => ["processos", "bens", "dividas"].includes(categoria)
    || /^(participacao_societaria|credito_score_(pf|pj)|serasa|quod_restritivo_acoes)$/.test(chave);
const SEM_CONSULTA = "Ainda Não Consultado";
// O próximo passo de cada assunto, quando o servidor não trouxe um: destino, título, motivo e se depende de alerta.
const SUGESTOES = {
    localizar: ["bens", "Ver se o Imóvel É Próprio", "O endereço conhecido pode ser próprio ou alugado."],
    dividas: ["bens", "Ver se Tem Bens para Pagar", "Há dívida registrada e os bens não foram consultados.", true],
    credito: ["processos", "Ver se Responde a Processo", "O score não mostra o que corre na Justiça."],
    processos: ["bens", "Ver se Tem Bens", "Há processo encontrado e os bens não foram consultados.", true],
    certidoes: ["processos", "Ver os Processos", "Uma certidão pede atenção e os processos não foram consultados.", true],
};
const AINDA_NAO = {
    identidade: "Quem é, família e profissão.", localizar: "Telefone, e-mail e endereço.", vinculos: "Família, empresas e sócios.",
    bens: "Imóveis, veículos e terras.", dividas: "União, protestos e cobranças.", credito: "Score, negativações e renda.",
    processos: "Onde é parte e em que estado.", certidoes: "As certidões e quando vencem.", integridade: "Cadastros de punição.",
};
// Compara datas prontas (dd/mm/aaaa, com ou sem hora) sem depender do fuso.
const ordemData = (texto) => {
    const [, dia, mes, ano, hora = "", minuto = ""] = String(texto ?? "").match(/(\d{2})\/(\d{2})\/(\d{4})(?:\D+(\d{2}):(\d{2}))?/) || [];
    return ano ? ano + mes + dia + hora + minuto : "";
};
const agora = (data = new Date()) => data.toLocaleString("pt-BR", { dateStyle: "short", timeStyle: "short" }).replace(",", "");

export function createProfile({
    $, all, setHeader, api, toast, esc, escapeHtml, fmt, icon, start, src, normalizeText,
    kind, label, nodeDocument, nodeDocumentLine, nodeAvatar, contactActions, copyContact, catalogSheet,
    mark, dateKey, familyEdge, identityFields, identityValue, badge, resultBadge, entries, shortDate, shortSource,
    profileTrail, fieldKey, sourceKeys, agreement, parentRoles, offerAmount, contextoPerfil, consultarPessoa: abrirConsulta, abrirResultado,
    proximoPasso,
}) {
    let observer, reload, passo;
    function leave() {
        observer?.disconnect();
        passo?.abort();
        observer = reload = passo = null;
    }
    const { barra, caixa, linha, repetir, aguardar } = esqueletoEstudio;
    // Com dois ou mais casos, o seletor diz de qual deles a ficha está aberta.
    const abas = (casos = [], caso) => {
        const botoes = [["Ficha", 0, "list"], ["Quadro", 1, "rede"], ["Histórico", 3, "clock"]].map(([t, i, glyph]) => `<button class="odAba ${i ? "" : "on"}" ${i ? "" : 'aria-current="page"'} data-view="${i}" aria-pressed="${!i}">${icon(glyph)}${t}</button>`);
        const seletor = casos.length > 1 ? `<div class="pfCaso"><label for="pfCaso">Caso</label>
            <select id="pfCaso">${casos.map(c => `<option value="${Number(c.id)}"${c === caso ? " selected" : ""}>${esc(tituloEstudio(c.nome || "Caso " + c.id))}</option>`).join("")}</select>
            <span id="pfCasoConta">${casos.indexOf(caso) + 1} de ${casos.length} casos</span></div>` : "";
        return `<nav class="odAbas" aria-label="Vistas da ficha">${botoes.join("")}</nav>${seletor}`;
    };
    const barraFicha = () => `<div class="pfBusca" id="pfNav">
        <label class="vFind">${icon("busca")}<input type="search" id="pfFind" placeholder="Buscar na ficha" aria-label="Buscar na ficha"></label>
        <button type="button" id="pfSummaryConsult" class="odBotao" aria-label="Nova Consulta" title="Nova Consulta" aria-haspopup="dialog">${icon("busca")}<span>Nova Consulta</span></button></div>`;
    const { ordem, titulo: tituloCategoria, icone: iconeCategoria, daFonte: categoriaDaFonte } = window.categoriasEstudio;
    // As categorias preservam as mesmas linhas e ações em todas as vistas.
    const linhaCategoria = (chave, dados) => window.categoriasEstudio.linha({ chave, classe: "pfSection", ...dados });
    const listaCategorias = linhas => `<article class="pfCategorias odCatLista">${linhas.join("")}</article>`;
    const celula = (tom, glyph, rotulo, valor, atributos) => {
        const tag = atributos ? "button" : "div";
        return `<${tag} class="pfCelula" data-tom="${tom}" ${atributos ? 'type="button" ' + atributos : ""}><span class="pfCelulaIcone">${icon(glyph)}</span>
            <span class="pfCelulaTexto"><small>${rotulo}</small><b>${valor}</b></span></${tag}>`;
    };
    const medidor = (feitas, total, conta) => `<div class="pfCelula pfMeter"><span class="pfCelulaTexto"><small>Consultas Feitas</small><b>${conta}</b></span>
        <progress max="${total}" value="${feitas}" aria-label="Consultas feitas"></progress></div>`;
    const cabecalho = ({ tipo = "PF", avatar, identidade, acoes, situacao, vistas }) => `<div class="pfCabecalho"><article class="vHero">
        <div class="vFlex"><span class="vAvatar odAvatar grande" data-avatar="${tipo}" aria-hidden="true">${avatar}</span>${identidade}
            <section class="pfSituacao" aria-label="Situação e consultas">${situacao}</section>${acoes}</div>
        <div class="pfAbas">${vistas}</div></article>${barraFicha()}</div>`;
    // A capa da ficha com leitura: o anel, o nome, um fato só e as ações. A altura é a mesma em toda ficha.
    const capa = ({ tipo = "PF", avatar, identidade, alerta = "", falar = "", azul, mais }) => `<div class="pfCabecalho"><article class="vHero"><div class="vFlex">
        <div class="pfAnel"><span class="vAvatar odAvatar grande" data-avatar="${tipo}" aria-hidden="true">${avatar}</span><div></div></div>${identidade}
        <div class="pfSelos">${alerta}</div>
        <div class="pfActions"><div class="pfFalar">${falar}</div><button type="button" class="odBotao" data-pf-anotar aria-haspopup="dialog" title="Anotar" aria-label="Anotar">${icon("note")}</button>${azul}${mais}</div></div></article></div>`;
    const esperaOferta = () => caixa("62%", 14, 7) + caixa("100%", "100%", 0);
    const TRIBUNAL = /\b(TJ[A-Z]{2,4}|TR[FT]\d{1,2}|STJ|STF|TSE|TST)\b/i;
    const SIGLA = /\(([A-Z][A-Z0-9-]{1,8})\)$/;
    const ORGAO_CURTO = { "Receita Federal do Brasil": "RFB", "Receita Federal": "RFB", "Ministério do Trabalho": "MTE",
        "Justiça do Trabalho": "TST", "Prefeitura de São Paulo": "São Paulo", "Cenprot Nacional": "Cenprot",
        "Banco Central do Brasil": "BCB", "Instituto Nacional de Colonização e Reforma Agrária": "INCRA" };
    function nomeDaLinha(valor, origem = "", chave = "") {
        const titulo = tituloEstudio(valor);
        const tribunal = titulo.match(TRIBUNAL)?.[1].toUpperCase() || chave.split("_").find(parte => TRIBUNAL.test(parte))?.toUpperCase();
        const orgao = { ceis: "CGU", cnep: "CGU", cndt: "TST", pgfn_devedores: "PGFN", cadin_nacional: "PGFN" }[chave]
            || tribunal || origem.match(SIGLA)?.[1] || ORGAO_CURTO[origem] || origem;
        const sistema = tribunal && titulo.match(/^[^:/]+\/\s*([^:]+):/)?.[1].trim();
        let nome = titulo;
        const prefixo = titulo.split(":")[0];
        if (titulo.includes(":") && [orgao, origem, "Banco Central"].some(o => o.toLowerCase() === prefixo.toLowerCase())) {
            nome = titulo.slice(prefixo.length + 1).trim();
        }
        if (tribunal && nome.toUpperCase().startsWith(tribunal)) {
            const prefixo = nome.match(/^[^:]+:\s*/);
            if (prefixo) nome = nome.slice(prefixo[0].length).replace(/\s+\(.+\)$/, "").replace(/\s+por CPF\/CNPJ$/i, "");
        }
        nome = nome.replace(/ \((?:Grátis|Débitos Trabalhistas|Receita\/PGFN|Caixa|TJ[A-Z]{2,4}|TR[FT]\d{1,2}|STJ|STF|TSE|TST)\)$/i, "")
            .replace(/^Certidão (?:d[aeo]s? )?(?=\p{Lu}\p{Ll})/u, "");
        if (nome.startsWith("CADIN") && origem === "Prefeitura de São Paulo") nome = "Pendências com a Prefeitura";
        return [nome || titulo, sistema ? orgao + " " + sistema : orgao];
    }
    const apoioLinha = (orgao, data) => `<small class="pfDetalhe" title="${esc([orgao, data].filter(Boolean).join(", "))}">
        ${orgao ? `<span>${esc(orgao)}${data ? "," : ""}</span>` : ""}
        ${data ? `<span class="pfDataConsulta">${esc(data)}</span>` : ""}</small>`;
    const contaFalta = (n, id = "") => `<span class="pfContagem pfContaFalta"${id ? ' id="' + id + '"' : ""}>${n}</span>`;
    const menuFicha = (resumo, faltam) => `<nav class="pfMenu" id="pfMenu" aria-label="Categorias da ficha">
        ${[["resumo", "Resumo", "list"], ...ordem.map(c => [c, tituloCategoria(c), c]), ["falta", "Falta Consultar"]]
            .map(([chave, nome, glyph]) => `<button type="button" class="odAba" data-pf-ir="${chave}"${chave === "resumo" ? ' aria-current="page"' : ""}>
                ${glyph ? iconeCategoria(glyph) : contaFalta(faltam, "pfFaltaConta")}<span>${nome}</span>${glyph ? resumo(chave) : ""}</button>`).join("")}</nav>`;
    // A lista dos nove assuntos, com a resposta de cada um, o contador e a busca sempre à vista.
    const linhaAssunto = (tag, atributos, glyph, nome, apoio, atributosApoio = "") => `<${tag} class="pfAssunto" ${atributos}>${iconeCategoria(glyph)}
        <span><b>${nome}</b><small ${atributosApoio}>${apoio}</small></span>${icon("arrow")}</${tag}>`;
    const listaFicha = ({ conta, assunto, historico, monitor = "" }) => `<nav class="pfMenu pfLista" id="pfMenu" aria-label="Assuntos da Ficha">
        <div class="pfFixo"><button type="button" class="pfConta" id="pfConta">${conta}</button>
            <div class="pfAcha"><button type="button" class="pfBuscar" data-pf-buscar aria-haspopup="dialog">${icon("busca")}<span>Buscar na Ficha</span></button>
                <button type="button" class="pfNovas" id="pfNovas" aria-haspopup="dialog" hidden></button></div></div>
        <div class="pfAssuntos">${ordem.map(assunto).join("")}</div>
        <div class="pfAssuntos pfPes">${linhaAssunto("button", 'type="button" data-pf-ir="historico"', "clock", "Histórico", historico)}
            ${linhaAssunto("a", 'href="/app/relatorios/historico?estudio=1" aria-label="Gerar Relatório"', "doc", '<span class="pfLongo">Gerar </span>Relatório', "Escolher o Modelo")}
            ${linhaAssunto("a", `href="${monitor}" aria-label="Avisar se Algo Mudar"`, "bell", 'Avisar<span class="pfLongo"> se Algo Mudar</span>', "Escolher o Que Acompanhar")}</div></nav>`;
    const conta = (titulo, apoio, feitas, total) => `<span><b>${titulo}</b><small>${apoio}</small></span>${icon("arrow")}<progress max="${Math.max(1, total)}" value="${feitas}" aria-hidden="true"></progress>`;
    const blocoResumo = (titulo, linhas, classe = "", apoio = "") => `<section class="pfCartao ${classe}">
        <header><h2>${titulo}</h2>${apoio ? `<small>${apoio}</small>` : ""}</header>${linhas}</section>`;
    // Os mesmos elementos da linha pronta dão a mesma altura no computador e no celular.
    const linhasEspera = (n, selo = true) => repetir(n, i => linha(caixa(36, 36, 8) + `<span class="pfCompactaTexto"><b>${barra([168, 132, 150, 116][i % 4])}</b><small>${barra([112, 128, 96, 120][i % 4])}</small></span>`
        + (selo ? caixa(92, 28, 8) : ""), "pfCompacta odBotao"));
    function opening(el) {
        el.innerHTML = `<div id="pfV4" class="es-ficha" data-leitura data-vista="resumo"><div class="vMain">
            ${capa({
                avatar: caixa(28, 28, "50%"),
                identidade: `<div class="pfIdentity es-identidade"><div class="pfName"><h1>${barra("10em")}</h1></div>
                    <div class="vDocument">${barra(125)}</div></div>`,
                alerta: caixa(190, "100%", 10),
                falar: caixa(46, 46, "50%") + caixa(46, 46, "50%"),
                azul: `<span class="pfCompletar" aria-hidden="true">${caixa("100%", "100%", 12)}</span>`,
                mais: `<span class="pfMaisEspera" aria-hidden="true">${caixa(46, 46, 12)}</span>`,
            })}
            <div id="profileWait" data-page="0"><div class="pfMesa">${listaFicha({
                conta: conta(barra("11em"), barra(64), 0, 1), historico: barra(112),
                assunto: (chave, i) => linhaAssunto("button", 'type="button"', chave, tituloCategoria(chave), barra([112, 96, 128, 84][i % 4])),
            })}<div class="pfQuadro"><div class="pfEsperaAssunto">${linhasEspera(6)}</div></div>
            </div></div></div></div>`;
        el.querySelector(".pfAnel > div").innerHTML = fichaPessoa.capa.anel({ categorias: ordem.map(() => ({ respostas: 0 })) });
        el.querySelectorAll("button, a").forEach(c => c.inert = true);
    }

    function topoCelular(nome, documento, opcoes) {
        setHeader(nome, opcoes);
        $("#studioHeading .studioTitle").insertAdjacentHTML("beforeend", `<small>${esc(documento)}</small>`);
    }
    function identify(el, { p, dados }) {
        const pj = identidadeEstudio.tipo(p.tipo_pessoa, p.documento) === "PJ";
        el.querySelector(".es-identidade").dataset.pronta = "";
        el.querySelector("h1").textContent = nomeEstudio(p.nome || dados.resumo?.nome || fmt(p.documento), p.documento || p.tipo_pessoa);
        el.querySelector(".vDocument").innerHTML = `<b>${pj ? "CNPJ" : "CPF"} ${esc(fmt(p.documento))}</b>` +
            (dados.resumo?.idade ? `<small>${esc(dados.resumo.idade)} anos</small>` : "");
        el.querySelector(".vAvatar").dataset.avatar = pj ? "PJ" : "PF";
        // A capa leva o nome. O topo conserva o título da tela durante a espera.
        if (matchMedia("(max-width: 860px)").matches) setHeader("Ficha", { back: { label: "Pessoas", href: "#pessoas" } });
    }

    function profileLimits() {
        for (const row of all(".pfRow")) {
            // Linha só com o link (fonte fora do ar no bloco Fora do Ar) não tem o que recolher.
            if (row.hasAttribute("data-offer") || !row.querySelector(".pfData")) continue;
            const items = [...row.querySelectorAll(".pfItem")];
            const contact = !!row.querySelector(".pfContact");
            const limit = contact ? 1 : Number(row.dataset.limit);
            let button = row.querySelector(".pfMore");
            if (items.length <= limit) {
                items.forEach((el) => (el.hidden = false));
                if (button) button.hidden = true;
                continue;
            }
            if (!button) {
                button = document.createElement("button");
                button.className = "link pfMore";
                const actions = row.querySelector(".pfRowActions");
                if (actions) actions.prepend(button);
                else row.querySelector(".pfData").insertBefore(button, row.querySelector(".pfProximo"));
            }
            button.hidden = false;
            const update = (expanded) => {
                items.forEach((el, i) => (el.hidden = i >= limit && !expanded));
                button.setAttribute("aria-expanded", String(expanded));
                const more = `Ver Mais ${items.length - limit}`;
                button.innerHTML = `${expanded ? "Mostrar Menos" : more}${icon("arrow")}`;
            };
            update(button.getAttribute("aria-expanded") === "true");
            button.onclick = () => {
                const expand = button.getAttribute("aria-expanded") !== "true";
                update(expand);
                if (!expand) row.scrollIntoView({ block: "nearest" });
            };
        }
    }
    function dataOrigem(iso) {
        if (!iso) return "Data Não Registrada";
        return dataEstudio.dia(iso);
    }
    function procedencia(d) {
        if (!d) return "";
        const campo = (rotulo, html) => `<div><dt>${rotulo}</dt><dd>${html}</dd></div>`;
        const campos = [];
        if (d.tipo === "consulta") {
            campos.push(campo("Primeira Consulta", esc(dataOrigem(d.primeira))), campo("Última Consulta", esc(dataOrigem(d.em))));
        } else if (d.tipo === "alvo") {
            campos.push(campo("Caso", d.caso ? `<a class="odLink" href="#caso/${Number(d.caso.id)}">${esc(tituloEstudio(d.caso.nome || "Abrir Caso"))}</a>` : "Caso Não Informado"));
        }
        if (d.partida) {
            const nome = d.partida.nome ? nomeEstudio(d.partida.nome, d.partida.documento) : fmt(d.partida.documento);
            campos.push(campo("Achada em", `<a class="odLink" href="#perfil/${Number(d.partida.id)}">${esc(nome)}</a>`),
                campo("Vínculo", esc(d.vinculo)));
            if (d.tipo === "origem") campos.push(campo("Fonte", esc(src(d.fonte, true))));
        } else if (d.tipo === "origem") campos.push(campo("Achada em", "Origem Não Registrada"));
        if (d.tipo !== "consulta") campos.push(campo("Data", esc(dataOrigem(d.em))));
        const outras = Number(d.outras), total = Number(d.total);
        const texto = outras ? "Mais " + outras + (outras === 1 ? " Pessoa" : " Pessoas") : total > 1 ? "Ver as " + total + " Origens" : "";
        return `<section class="pfProcedencia" data-tipo="${esc(d.tipo)}">
            <header><h2>${icon("rede")}${esc(d.titulo)}</h2>
                ${texto ? `<button class="odLink" type="button" id="pfVerOrigens">${texto}</button>` : ""}</header>
            <dl class="modoDados">${campos.join("")}</dl></section>`;
    }

    function profilePage(el, f, data, position, initialCatalog) {
        const { rede, pessoas, caso } = data,
            estado = data.estado || {},
            { p, dados: d } = f;
        // Sem leitura do servidor, cada categoria mostra só as linhas das consultas.
        const leitura = d.leitura;
        const restore = position || (profileTrail.at(-1)?.from === location.hash ? profileTrail.pop() : null);
        // O assunto aberto mora no estado do navegador: voltar sai dele antes de sair da ficha.
        let vista = restore?.vista || (leitura && history.state?.pfVista) || "resumo";
        const cruzamentos = new Map();
        const consultarPessoa = opcoes => abrirConsulta({
            pessoaId: p.id, casoId: caso, motivoCaso: caso ? data.finalidade_lgpd?.trim() : null, ...opcoes,
        });
        const nodes = new Map(rede.nos.map((n) => [n.id, n]));
        const root = nodes.get(rede.raiz) || {};
        const profileType = identidadeEstudio.tipo(p.tipo_pessoa || root.tipo_pessoa, p.documento);
        const pj = profileType === "PJ";
        const reunido = d.credito_reunido;
        const chaveBase = base => base === "boavista" && pj ? "credito_score_pj" : basesCreditoEstudio.fontes[base];
        const name =
            estado.nome_escolhido ||
            p.nome ||
            d.resumo?.nome ||
            root.rotulo ||
            (pj ? "Empresa" : "Pessoa");
        const displayName = nomeEstudio(reunido && pj ? textoFicha(name) : name, profileType);
        const path = "/perfil/" + p.id,
            marks = { ...estado.marcas };
        const docType = pj ? "CNPJ" : "CPF";
        const titleDoc = docType + " " + fmt(p.documento);
        const initials = !/^(Pessoa|Empresa)$/.test(name) && identidadeEstudio.iniciais(name, profileType);
        const avatar = initials ? esc(initials) : identidadeEstudio.icone(profileType);
        const groups = {
            home: [],
            telefone: [],
            email: [],
            family: [],
            company: [],
            others: [],
            law: [],
            asset: [],
        };
        const linksByNode = new Map();
        for (const e of rede.arestas) {
            for (const key of [e.de, e.para]) {
                if (!linksByNode.has(key)) linksByNode.set(key, []);
                linksByNode.get(key).push(e);
            }
        }
        const adjacent = (edge, key) =>
            nodes.get(edge.de === key ? edge.para : edge.de);
        for (const e of linksByNode.get(rede.raiz) || []) {
            const n = adjacent(e, rede.raiz);
            if (!n) continue;
            const k = kind(n);
            const group =
                n.estado === "bem"
                    ? "asset"
                    : n.estado === "processo"
                      ? "law"
                      : ["home", "telefone", "email"].includes(k)
                        ? k
                        : familyEdge(e)
                          ? "family"
                          : n.tipo_pessoa === "PJ" ||
                              /socio|societ|administrador/.test(e.vinculo)
                            ? "company"
                            : "others";
            groups[group].push({ e, n });
        }
        const info = (value, detail) =>
            `<span class="pfValue">${esc(value)}</span>${detail ? `<small>${esc(detail)}</small>` : ""}`;
        const hint = (text) =>
            `<span class="pfHint">${icon("link")}${esc(textoFicha(text))}</span>`;
        const imoveis = data.bens || d.bens || [];
        if (imoveis.length) {
            groups.asset = groups.asset.filter(({ n }) => !/^imovel_(matriculado|urbano|rural|uniao)$/.test(n.bem?.tipo));
        }

        const row = (glyph, title, items, limit = 3, footer = "") =>
            items.length || footer
                ? `<div class="pfRow" data-kind="${glyph}" data-limit="${limit}"><div class="pfLabel"><span class="symbol">${icon(title === "Endereços" || title === "Sede" ? "pin" : glyph)}</span>${esc(title)}</div><div class="pfData">${items.map((item) => `<div class="pfItem">${item}</div>`).join("")}${footer}</div></div>`
                : "";
        // Completar abre a gaveta só com o que falta na categoria. O espaço fica
        // reservado e o botão aparece quando o catálogo confirma as fontes.
        const faltas = new Map();
        const secao = (chave, { dados = "", atalhos = "", linhas = [], fontes = [] }) => {
            const faltam = fontes.filter(([fonte]) => !["Consulta em andamento", "Consulta indisponível"].includes(results.get(fonte)?.estado)
                && (chave === "credito" && reunido ? !completed.has(fonte) : !window.consultaRecenteEstudio(completed.get(fonte)?.consultado_em)));
            if (faltam.length) faltas.set(chave, faltam);
            const historico = historyRows(chave);
            const sem = historico.filter(h => estadoResultado(h) === "nao");
            const feitas = linhas.filter(([fonte, html]) => !html.includes("data-offer") || results.get(fonte)?.estado === "Consulta em andamento");
            const novas = linhas.filter(([fonte, html]) => html.includes("data-offer") &&
                !["Consulta indisponível", "Consulta em andamento"].includes(results.get(fonte)?.estado));
            const faltasExtras = faltam.filter(([fonte]) => !linhas.some(([key]) => fonte === key) && !completed.has(fonte));
            return linhaCategoria(chave, {
                resumo: resumoCategoria(chave),
                corpo: cabecaCategoria(chave, tituloCategoria(chave), iconeCategoria(chave), botaoCompletar(chave))
                    + htmlLinhas(feitas) + historico.filter(h => !sem.includes(h) && !feitas.some(([fonte]) => fonte === h.chave && !completed.has(fonte))).map(h => linhaResultado(h)).join("") + dados
                    + `<div class="pfSemItens">${sem.map(h => linhaResultado(h)).join("")}</div>`
                    + `<div class="pfFaltaItens">${htmlLinhas(novas)}${faltasExtras.map(([fonte, titulo, origem]) => linhaFonte({
                        chave: fonte, titulo, origem, atributos: "data-offer",
                    })).join("")}</div>` + atalhos,
            });
        };
        const respondeu = h => !["nao", "vai"].includes(estadoResultado(h));
        const cabecaCategoria = (chave, nome, simbolo, acao = "") => !leitura
            ? `<div class="pfTituloCategoria"><h2>${simbolo}${nome}</h2>${acao}</div>`
            : `<div class="pfTituloCategoria" data-leitura>${simbolo}<div><h2>${nome}</h2><p class="pfResposta"></p></div></div>`;
        const htmlLinhas = lista => lista.map(([, html]) => html).join("");
        const botaoCompletar = chave => faltas.has(chave)
            ? `<button type="button" class="pfCategoria odBotao" data-completar="${chave}" aria-label="Completar ${tituloCategoria(chave)}" aria-haspopup="dialog" disabled>${icon("plus")}Completar</button>` : "";
        const sharedWith = (n) =>
            (linksByNode.get(n.id) || [])
                .map((edge) => adjacent(edge, n.id))
                .filter((v) => v && v.id !== rede.raiz && v.tipo_pessoa);
        const brandFor = (key) => data.marcas?.[key] || f.marcas?.[key];
        function sourceMarks(keys) {
            const logos = new Map();
            for (const key of keys) {
                const brand = brandFor(key);
                if (brand?.logo?.startsWith("/images/")) logos.set(brand.logo, brand);
            }
            const stamps = [...logos.values()].map((brand) => mark(brand)).join("");
            return logos.size > 1 ? `<span class="pfMarks">${stamps}</span>` : stamps;
        }
        function origemContato(chave, data, nome) {
            const marca = brandFor(chave);
            const quando = data ? "Visto em " + shortDate(data) : "Sem Data";
            return `<div class="pfOriginLine">${mark(marca)}<span>${esc(tituloEstudio(nome))}</span>
                <span class="seenDate">${icon("calendar")}${esc(quando)}</span></div>`;
        }
        function pistaContato(k, outros) {
            if (!outros.length) return "";
            const dado = { telefone: "Número", home: "Endereço", email: "E-mail" }[k];
            // Uma linha por pessoa: cada pista abre a ficha de quem ela cita.
            const linhas = outros.map((outro) => {
                // O elo com o contato não informa parentesco. Só vale a filiação
                // que parte da ficha atual e aponta para a mesma pessoa do grafo.
                const familiar = groups.family.find(({ n, e }) =>
                    n.id === outro.id && e.de === rede.raiz && !e.hipotese && parentRoles[e.vinculo]);
                const papel = familiar && parentRoles[familiar.e.vinculo];
                const de = papel === "Mãe" ? "da Mãe, " : papel === "Pai" ? "do Pai, " : "de ";
                const pista = hint("Mesmo " + dado + " " + de + nomeEstudio(outro.rotulo, outro.documento || outro.tipo_pessoa || outro.id));
                return pessoas[outro.id] ? `<a href="#perfil/${Number(pessoas[outro.id])}">${pista}</a>` : pista;
            });
            const resto = linhas.splice(3);
            return `<div class="pfPistas">${linhas.join("")}${resto.length
                ? `<details><summary>Ver Mais ${resto.length}</summary><div class="pfPistas">${resto.join("")}</div></details>` : ""}</div>`;
        }
        let totalContatos = 0;
        const contacts = (k, title) => {
            const items = new Map();
            for (const { n, e } of groups[k].sort((a, b) => dateKey(b.e) - dateKey(a.e))) {
                const value = k === "email" ? String(label(n)).trim().toLowerCase() : fieldKey(label(n));
                const key = k === "telefone" ? value.replace(/\D/g, "").replace(/^55(?=\d{10,11}$)/, "") : value;
                // Não unir unidades, complementos ou números parciais por semelhança.
                const id = !key || /[*•]/.test(value) ? n.id : key;
                if (!items.has(id)) items.set(id, { n, e, sources: new Map(), others: new Map() });
                const item = items.get(id);
                if (marks[n.id] && !marks[item.n.id]) item.n = n;
                for (const source of sourceKeys(e)) {
                    const principal = e.fonte === "cadastro_local" ? "cadastro" : e.fonte;
                    const date = source === principal ? e.visto_em : null;
                    if (!item.sources.get(source)) item.sources.set(source, date);
                }
                for (const other of sharedWith(n)) item.others.set(other.id, other);
            }
            totalContatos += items.size;
            const values = [...items].map(([key, { n, e, sources, others }]) => {
                const iguais = { telefone: "Mesmo Telefone", home: "Mesmo Endereço", email: "Mesmo E-mail" };
                for (const outro of others.values()) {
                    const pessoa = pessoas[outro.id], doc = nodeDocument(outro);
                    const nome = nomeEstudio(outro.rotulo, doc || outro.tipo_pessoa);
                    if (pessoa === p.id || (doc && nodeDocument(root) === doc)) continue;
                    cruzamentos.set([k, key, pessoa || doc || normalizeText(nome)].join("|"), {
                        titulo: iguais[k], detalhe: nome, valor: textoFicha(label(n)), tom: "achou", selo: "Indício",
                        icone: k === "home" ? "pin" : k, pessoa, nome,
                        lados: [[displayName, textoFicha(label(n))], [nome, textoFicha(label(n))]],
                        explicacao: "O mesmo contato aparece nos dois registros. É um indício de ligação. A titularidade precisa ser confirmada.",
                    });
                }
                const campos = camposContato(k, n, label(n))
                    .filter(([, valor]) => valor != null && String(valor).trim())
                    .map(([rotulo, valor]) => `<div><dt>${rotulo}</dt><dd class="pfValue">${esc(valor)}</dd></div>`)
                    .join("");
                const origens = sources.size > 1
                    ? [...sources].map(([key, date]) => origemContato(key, date, src(key))).join("")
                    : origemContato(e.fonte || e.origem, e.visto_em, shortSource(e));
                return `<div class="pfContact" data-contact-id="${esc(n.id)}">
                    <div class="pfContactData">
                        <dl class="pfFields">${campos}</dl>
                        ${pistaContato(k, [...others.values()])}
                        <div class="pfCredits">${origens}${agreement([...sources.keys()])}</div>
                        <span class="pfState"></span>
                    </div>
                    ${contactActions(label(n))}
                </div>`;
            });
            if (k !== "home") return row(k, title, values);
            const key = "cadastro_quod";
            presets.add(key);
            const previous = completed.has(key);
            const pending = results.get(key)?.estado === "Consulta em andamento";
            const action = `<div class="pfRowActions"><button type="button" class="plain" data-check="quod" data-preset="${key}" ${previous ? "data-completed" : ""} aria-haspopup="dialog">${icon(pending ? "clock" : previous ? "doc" : "consultar")}${pending ? "Quod em Andamento" : previous ? "Ver Consulta Quod" : "Consultar Quod"}</button></div>`;
            return row(k, title, values, 1, action);
        };
        const relatedRow = (k, title, ic, footer = "") =>
            row(
                ic,
                title,
                groups[k].map(({ n, e }) => {
                    const href = pessoas[n.id]
                        ? "#perfil/" + pessoas[n.id]
                        : n.estado === "processo" && /^processo_\d+$/.test(n.id)
                          ? "/app/processos/studio#trilha/" + n.id.split("_")[1]
                          : null;
                    const parent = k === "family" && e.de === root.id && parentRoles[e.vinculo]
                        ? d.identidade?.find((v) => v.label === parentRoles[e.vinculo] && sameValue(v.valor, n.rotulo)) : null;
                    const cited = new Set(parent?.fontes?.map((source) => source.chave));
                    const keys = sourceKeys(e);
                    const covered = keys.length && keys.every((key) => cited.has(key));
                    const duplicateRole = k === "family" && n.sub && [e.rotulo, parentRoles[e.vinculo]]
                        .some((role) => role && sameValue(role, n.sub));
                    const sub = [
                        e.rotulo,
                        n.estado === "processo"
                            ? n.meta?.Tribunal
                            : covered ? null : shortSource(e),
                        e.confianca_rotulo,
                        e.ate
                            ? "Até " + e.ate
                            : e.desde
                              ? "Desde " + e.desde
                              : null,
                    ].filter(Boolean);
                    const details = [
                        n.meta?.Assunto,
                        nodeDocument(n) || (duplicateRole ? null : n.sub),
                        n.meta?.["Valor da causa"],
                        href && n.tipo_pessoa === "PJ" ? "Cadastro e Sócios" : null,
                    ]
                        .filter(Boolean)
                        .join(", ");
                    const firm =
                        k === "family" &&
                        (linksByNode.get(n.id) || [])
                            .map((edge) => adjacent(edge, n.id))
                            .find(
                                (v) =>
                                    v?.tipo_pessoa === "PJ" &&
                                    v.id !== rede.raiz,
                            );
                    const tag = href ? "a" : "div";
                    const adicionar = ["family", "company", "others"].includes(k)
                        ? window.EstudioAlvos?.botaoAchado(nodeDocument(n), n.rotulo, title + " de " + displayName) || ""
                        : "";
                    return `<${tag} class="pfRelation" ${href ? `href="${href}"` : ""}><div class="grow">${info(label(n), sub.join(", "))}${details ? `<small>${esc(details)}</small>` : ""}${firm ? hint("Vínculo com " + firm.rotulo) : ""}</div>${href ? icon("arrow") : ""}</${tag}>${adicionar}${agreement([...keys, ...cited])}${evidence(parent)}`;
                }), 3, footer,
            );
        const status = pj ? root.meta?.situacao_cadastral : d.situacao;
        const results = new Map();
        const completed = new Map();
        for (const h of d.historico || []) {
            if (!results.has(h.chave)) results.set(h.chave, h);
            // "Sem informação" com conclusão do órgão também é consulta feita.
            const concluida = h.estado === "Sem informação" && h.indicador?.label && h.indicador.estado !== "atencao";
            if ((h.estado === "Consultado" || concluida) && !completed.has(h.chave))
                completed.set(h.chave, h);
        }
        // A última tentativa prevalece, inclusive se estiver pendente ou tiver falhado.
        const respostas = [...results.values()].filter(h => h.estado === "Consultado");
        const historicoCredito = respostas.find(h => /^(credito_score_(pf|pj)|serasa)$/.test(h.chave));
        const credito = historicoCredito?.credito;
        const historicoDividas = respostas.filter(h => categoriaDaFonte(h.chave) === "dividas");
        // A dívida ativa pode vir positiva sem nenhuma inscrição detalhada.
        const dividasComRegistro = historicoDividas.filter(h => h.divida && !h.divida.nada);
        const dividasDetalhadas = dividasComRegistro.filter(h => h.divida.registros.length);
        const leituras = {
            credito: creditoEstudio.html(credito, { tamanho: "media", data: historicoCredito?.consultado_em,
                resultado: historicoCredito?.detalhes_url, fonte: historicoCredito?.chave, reunido,
                dividas: dividasDetalhadas.filter(h => h.chave === "protestos").map(h => ({ ...h.divida, fonte: h.chave })) }),
            dividas: dividasDetalhadas.map(h => dividaEstudio.html([{
                ...h.divida, centavos: Number.isFinite(h.divida.valor) ? Math.round(h.divida.valor * 100) : null,
                fonte: h.chave, nome: h.origem, logo: brandFor(h.chave)?.logo, resultado: h.detalhes_url,
            }], { tamanho: "media", separar: dividasComRegistro.length > 1 })).join(""),
        };
        const comRegistro = h => h.divida === undefined ? h.indicador?.estado === "irregular" : !!h.divida && !h.divida.nada;
        const sancoes = respostas.filter(h => h.sancao && categoriaDaFonte(h.chave) === "integridade" && comRegistro(h));
        leituras.integridade = sancaoEstudio.html(sancoes.map(h => ({ chave: h.chave, nome: h.origem, logo: brandFor(h.chave)?.logo, sancao: h.sancao })));
        const leituraPerfil = chave => leituras[chave] ? `<div data-leitura-perfil="${chave}"></div>` : "";
        const nadaConsta = h => h.divida === undefined ? (h.indicador?.estado === "nao_encontrado" || h.bloco?.nada_consta
            || /^(nada consta|sem protestos|consulta negativa|negativa)$/i.test(h.indicador?.label || h.resumo || "")) : h.divida?.nada === true;
        const seloDivida = h => {
            const total = h.divida.total || h.divida.registros?.length;
            const nomes = h.chave === "protestos" ? ["Protesto", "Protestos"] : ["Registro", "Registros"];
            return seloValor("at", total ? contar(total, ...nomes) : "Consta");
        };
        // A linha mantém a contagem total publicada mesmo quando a fonte resume a lista de registros.
        const sinalDaConsulta = h => h.divida === null ? seloValor("nao", "Sem Resposta")
            : h.sancao?.vigentes > 0 ? seloValor("at", contar(h.sancao.vigentes, "Vigente", "Vigentes"))
            : h.sancao?.total > 0 ? seloValor(h.sancao.selo?.[0] || "at", contar(h.sancao.total, "Registro", "Registros"))
            : nadaConsta(h) ? seloValor("ok", "Nada Consta") : h.divida ? seloDivida(h) : resultBadge(h);
        const situacaoRegular = /^(regular|ativa)$/i.test(status || "");
        const contar = (n, um, varios) => n + " " + (n === 1 ? um : varios);
        const semResposta = h => h.estado === "Consulta indisponível" || (h.estado === "Sem informação" && !h.indicador?.label) || h.divida === null ||
            /indetermin|sem resposta|fora do ar|indispon|não (respondeu|conclu|consultad)|falh|erro|timeout/i
                .test([h.indicador?.estado, h.indicador?.label, h.resultado_rotulo, h.resumo].join(" "));
        const seloConsulta = h => {
            if (h.estado === "Consulta em andamento") return seloValor("vai", "Consultando");
            if (semResposta(h)) return seloValor("nao", "Sem Resposta");
            const selo = sinalDaConsulta(h).replace(/Positiva com Efeitos? de Negativa/i, "Efeito de Negativa")
                .replace(/Consulta Concluída/i, "Concluída");
            return h.indicador?.estado === "informativo" && selo.includes('data-estado="nao"')
                ? seloValor("achou", tituloEstudio(h.indicador.label || h.resultado_rotulo || "Consultado").replace(/^Consulta Concluída$/i, "Concluída")) : selo;
        };
        const estadoResultado = h => seloConsulta(h).match(/data-estado="([^"]+)"/)?.[1] || "nao";
        const porCategoria = new Map(ordem.map(chave => [chave, [...results.values()].filter(h => categoriaDaFonte(h.chave) === chave)]));
        const numeroDe = h => Number(String(h.indicador?.label || h.resultado_rotulo || "").match(/^([\d.]+)\s/)?.[1]?.replaceAll(".", "")) || 0;
        const positivos = new Set(["at", "rs"]);
        const pedeAtencao = h => positivos.has(estadoResultado(h)) ||
            (categoriaDaFonte(h.chave) === "processos" && estadoResultado(h) !== "nao" && numeroDe(h) > 0);
        const resumoCategoria = chave => {
            if (leitura) return "";
            const daqui = porCategoria.get(chave) || [];
            const at = daqui.filter(pedeAtencao).length;
            if (at) return `<span class="pfContagem" data-tom="at" aria-label="${at} pedem atenção">${at}</span>`;
            const total = { localizar: totalContatos, vinculos: groups.family.length + groups.others.length + groups.company.length,
                bens: imoveis.length + groups.asset.length }[chave];
            if (total) return `<span class="pfContagem">${total}</span>`;
            if (daqui.some(h => ["ok", "achou"].includes(estadoResultado(h))))
                return `<span class="pfContagem" data-tom="ok" role="img" aria-label="Com resposta">${icon("check")}</span>`;
            return "";
        };
        function linhaFonte({ chave, titulo, origem = "", glyph = "doc", marca = brandFor(chave), h, ver = false, atributos = "" }) {
            const [nome, orgao] = nomeDaLinha(titulo, marca?.nome || origem, chave);
            const dia = String(h?.consultado_em || "").split(" ")[0];
            // Cortado, "Positiva com Efeitos de Negativa" diria o contrário. O texto inteiro fica na dica.
            const selo = h ? seloConsulta(h)
                .replace("<span ", `<span title="${esc(tituloEstudio(h.indicador?.label || h.resumo || ""))}" `)
                : seloResultado({ estado: "falta", texto: "Falta Consultar" });
            const simbolo = marca?.logo ? `<span class="odLogo">${mark(marca)}</span>` : `<span class="symbol">${icon(glyph)}</span>`;
            const busca = [tituloEstudio(titulo), origem, h?.resumo].filter(Boolean).join(" ");
            return `<div class="pfRow pfLinha" data-linha="${esc(chave)}" ${h ? `data-estado-linha="${estadoResultado(h)}" data-ordem="${numeroDe(h)}"` : ""} data-busca="${esc(busca)}" ${atributos}>
                ${ver ? `<a class="pfResult" data-fonte="${esc(chave)}" href="${escapeHtml(h.detalhes_url)}" aria-label="Ver ${esc(tituloEstudio(titulo))}"></a>` : ""}
                ${simbolo}<span class="pfLinhaTexto"><b title="${esc(tituloEstudio(titulo))}">${esc(nome)}</b>${apoioLinha(orgao, dia)}</span>
                ${selo}<div class="pfAvailability"></div>${ver ? icon("arrow") : ""}</div>`;
        }
        const linhaResultado = (h, atributos = "") => linhaFonte({ chave: h.chave, titulo: h.origem, h, ver: true, atributos });
        // O Próximo Passo das matrículas fica abaixo dos imóveis achados na linha de Bens. Sem bens
        // no quadro, fica abaixo do resultado da pesquisa no cartório.
        const pesquisaBens = completed.get("pesquisa_previa_bens");
        const lugarProximo = '<div class="pfProximo" data-proximo-bens hidden></div>';
        const proximoEmBens = pesquisaBens && (imoveis.length || groups.asset.length) ? lugarProximo : "";
        // A lista da ficha independe da vitrine. Apenas o catálogo atual libera a ação.
        const presets = new Set();
        const nomesPresets = new Map();
        function preset(key, title, glyph, source) {
            presets.add(key);
            nomesPresets.set(key, [title, source]);
            const previous = completed.get(key);
            const proximo = key === "pesquisa_previa_bens" && previous && !proximoEmBens ? lugarProximo : "";
            return linhaFonte({ chave: key, titulo: title, origem: ["cnd_federal", "cndt"].includes(key) ? "" : source, glyph, h: previous || results.get(key), ver: !!previous,
                atributos: `data-kind="${glyph}" data-preset="${key}" ${previous ? "data-completed" : "data-offer"}` }) + proximo;
        }
        function linhaLocal({ chave, uf, municipio, nome, marca }, title) {
            const lugar = nome || (municipio ? municipio + "/" + uf : uf);
            return linhaFonte({ chave, titulo: title, origem: lugar, glyph: "mapa", marca,
                atributos: `data-lugar="${esc(lugar)}" data-kind="doc" data-local="${esc(chave)}" data-uf="${esc(uf)}" data-municipio="${esc(municipio)}" data-offer` });
        }
        const familyHistory = !pj && groups.family.length > 0 && completed.has("investigativa_cpf");
        if (familyHistory) presets.add("investigativa_cpf");
        const familyAction = familyHistory
            ? `<div class="pfRowActions"><button type="button" class="plain" data-check="parentes" data-preset="investigativa_cpf" data-completed aria-haspopup="dialog">${icon("doc")}Contatos e Parentes${results.get("investigativa_cpf")?.estado === "Consulta em andamento" ? " em Andamento" : ""}</button></div>`
            : "";
        const identity = identityFields(d, root, groups.family.map(({ e }) => e), adjacent);
        const sexo = identity.find((v) => v.label === "Sexo")?.valor;
        const fontesDaFicha = new Map();
        const conflictingBirth = identity.filter((v) => v.label === "Nascimento").length > 1;
        const sameValue = (a, b) => fieldKey(a) === fieldKey(b);
        const headerName = !pj && identity.find((v) => v.label === "Nome" && sameValue(v.valor, name));
        const nameSources = [...new Map((headerName?.fontes || []).filter((source) => source.chave)
            .map((source) => [source.chave, source])).values()];
        function nameBadge() {
            const count = nameSources.length;
            if (!count) return "";
            const text = count === 1 ? "1 Fonte" : count + " Fontes";
            return `<button type="button" id="pfNameSources" class="pfPill" data-tone="gray" aria-label="${text} para o nome. Ver origens e datas" aria-haspopup="dialog">${text}</button>`;
        }
        const parents = new Set(groups.family.filter(({ e }) => e.de === root.id)
            .map(({ e }) => parentRoles[e.vinculo]).filter(Boolean));
        const present = new Set([...parents, ...identity.map((v) => v.label)]);
        if (p.nome || d.resumo?.nome) present.add("Nome");
        const complements = [
            ["cadastro_pf", "Receita Federal", ["Nome", "Nascimento", "Mãe", "Inscrição no CPF"]],
            ["cadastro_quod", "Cadastro Pessoal", ["Nome", "Nascimento"]],
            ["investigativa_cpf", "Dados e Filiação", ["Nome", "Nascimento", "Mãe", "Pai", "Profissão", "Estado civil", "Nacionalidade", "Escolaridade"]],
            ["renda_presumida", "Renda Presumida", ["Profissão", "Fonte de renda"]],
        ].flatMap(([key, title, fields]) => {
            const missing = fields.filter((label) => !present.has(label));
            if (!missing.length) return [];
            // Uma linha só: os dois primeiros campos e quantos mais. Se sobra um, ele entra pelo nome.
            const nomes = missing.map(tituloEstudio);
            return [[key, title, nomes.length > 3 ? `${nomes.slice(0, 2).join(", ")} e Mais ${nomes.length - 2}` : nomes.join(", ")]];
        });
        function evidence(field) {
            const sources = field?.fontes || [];
            if (!sources.length) return "";
            const links = sources.map((source) => {
                const date = source.consultado_em?.split(" ")[0] || "Data não informada";
                const text = tituloEstudio(source.origem) + ", " + date;
                return `<a data-fonte="${esc(source.chave)}" href="${escapeHtml(source.detalhes_url)}" title="${esc(source.consultado_em || text)}">${sourceMarks([source.chave])}<span>${esc(text)}</span>${icon("arrow")}</a>`;
            });
            return `<div class="pfEvidence">${links.join("")}</div>`;
        }
        function personalRows() {
            const counts = new Map();
            for (const field of identity) counts.set(field.label, (counts.get(field.label) || 0) + 1);
            // A filiação que já consta em Parentes não aparece de novo nesta lista.
            for (const role of parents) counts.set(role, (counts.get(role) || 0) + 1);
            const conflicts = (field) => field.label === "Nome" || counts.get(field.label) > 1;
            // O nome coincidente já está no cabeçalho, com as respectivas origens.
            const fields = identity.filter((v) => v !== headerName && (!conflictingBirth || v.label !== "Idade"))
                .sort((a, b) => Number(conflicts(b)) - Number(conflicts(a))
                    || (conflicts(a) ? a.label.localeCompare(b.label, "pt-BR") : 0));
            const values = fields.map((field) => {
                const { label, fontes } = field;
                const tags = [
                    conflicts(field) ? badge("Divergência", "orange") : "",
                    agreement(fontes.map((source) => source.chave)),
                    fontes.some((f) => f.chave === "renda_presumida") ? badge("Estimativa", "gray") : "",
                ].join("");
                return `<div class="pfFact"><div class="pfFactTitle">${esc(tituloEstudio(label))}${tags}</div>
                    ${info(identityValue(field, profileType))}
                    ${evidence(field) || "<small>Quadro, data não informada</small>"}</div>`;
            });
            return row("identidade", "Dados Pessoais", values, Math.max(4, fields.filter(conflicts).length));
        }
        const isJudicial = (key) => /^(tj|trf|trt|tse|ceat_trt|pdpj_processos_|certidao_(tj|trf|stj))/.test(key);
        // Logo oficial quando a Justiça tem uma marca só; ícone quando o botão reúne vários tribunais.
        const orgaos = "/images/orgaos/";
        const justicas = [
            ["Estadual", /^(tj|certidao_tj|pdpj_processos_tj(?!m(sp|mg|rs)))/, "court"],
            ["Federal", /^(trf|certidao_trf|pdpj_processos_trf)/, "", orgaos + "justica-federal.svg"],
            ["Trabalho", /^(ceat_trt|trt|pdpj_processos_trt)/, "", orgaos + "mini/justica-trabalho.webp"],
            ["Eleitoral", /^(tse|pdpj_processos_tse)/, "", orgaos + "tse.png"],
            ["Militar", /^pdpj_processos_tjm(sp|mg|rs)/, "escudo"],
            ["STJ", /^(certidao_stj|pdpj_processos_stj)/, "", orgaos + "mini/stj.webp"],
        ];
        const assuntos = [
            ["Cíveis", /civel/, "balanca"],
            ["Criminais", /criminal|folha_corrida/, "martelo"],
            ["Inventários", /inventario/, "rede"],
            ["Execuções Fiscais", /execucao_fiscal/, "recibo"],
            ["Execuções Patrimoniais", /execucao_patrimonial/, "home"],
            ["Falência e Insolvência", /falencia|insolvencia/, "queda"],
        ];
        const judicial = [...justicas, ...assuntos];
        const matchesCourt = (index, key) => isJudicial(key) && judicial[index][1].test(key);
        const shortcuts = (title, glyph, content) =>
            `<div class="pfRow pfChoices" data-offer data-kind="${glyph}"><div class="pfLabel"><span class="symbol">${icon(glyph)}</span>${title}</div><div class="pfLinks">${content}</div></div>`;
        const quadroJudicial = (title, itens) => `<div class="pfRow pfJudicial" data-offer data-kind="processo"><div class="pfLabel">${title}</div><div class="pfGrade">${itens.map((item) => {
            const [nome, , glyph, logo] = item;
            const marca = logo ? `<span class="odLogo"><img src="${logo}" alt="" loading="lazy"${nome === "Eleitoral" ? " data-recorte" : ""}></span>` : `<span class="symbol">${icon(glyph)}</span>`;
            return `<button type="button" disabled data-judicial="${judicial.indexOf(item)}" aria-haspopup="dialog">${marca}<span class="grow">${nome}</span>${icon("arrow")}</button>`;
        }).join("")}</div></div>`;
        const camposAusentes = complements.length
            ? shortcuts("Campos Ausentes", "identidade", `<button type="button" data-check="complemento" aria-haspopup="dialog">${icon("busca")}Complementar Dados Pessoais</button>`) : "";
        // O essencial de cada categoria é o mesmo do Quadro do caso (fontesDoAssunto).
        const essenciais = window.fontesDoAssunto.essenciais(profileType);
        const { dividas: debts, certidoes: fiscal, bens: assets, integridade: integrity,
            identidade: [cadastral], localizar: [quod, privada], vinculos: [societaria], credito: [score, renda], processos: [buscaNacional] } = essenciais;
        // Registre todos os atalhos antes de desenhar: o Histórico não repete a fonte que já tem linha.
        const linhasDe = (glyph, ...entries) => entries.map(([key, title, source]) => [key, preset(key, title, glyph, source)]);
        // Cada lugar dos endereços da ficha é uma linha de CND; a escolha livre vem depois, como Outro.
        const linhasFiscais = fiscal.flatMap(([key, title, source]) => {
            const locais = (data.locais || []).filter((l) => l.chave === key);
            const outro = locais.length ? key === "cnd_estadual" ? "Outro Estado" : "Outro Município" : source;
            return [...locais.map((local) => ["", linhaLocal(local, title)]), ...linhasDe("doc", [key, title, outro])];
        });
        // Fonte fora do ar sem resposta anterior fica só no bloco Fora do Ar, nunca repetida no Histórico.
        const indisponiveis = [...results.values()].filter(h => h.estado === "Consulta indisponível" && !completed.has(h.chave));
        const historyRows = chave => [...results.values()]
            .filter(h => categoriaDaFonte(h.chave) === chave && !indisponiveis.includes(h)
                && !(chave === "credito" && reunido && basesCreditoEstudio.base(h.chave))
                && (!presets.has(h.chave) || completed.get(h.chave) !== h));
        const consultaCredito = reunido && [...results.values()].find(h =>
            ["serasa", "quod_restritivo_acoes"].includes(h.chave) && h.estado === "Consultado");
        const acoesCredito = consultaCredito ? `<div class="creditoAcoes">
            ${consultaCredito.comprovante_url ? `<a class="odBotao" href="${esc(consultaCredito.comprovante_url)}" target="_blank" rel="noopener">Comprovante</a>` : ""}
            <a class="odBotao principal" href="${esc(consultaCredito.detalhes_url)}" data-credito-resultado="${esc(consultaCredito.chave)}">Ver Resultado</a>
        </div>` : "";
        const blocos = {
            identidade: {
                dados: pj ? row("doc", "CNPJ", [
                    status ? info(status) : "",
                    ...identity.filter((v) => v.valor && !sameValue(v.valor, name)).map((v) => info(identityValue(v, profileType), tituloEstudio(v.label))),
                ].filter(Boolean), 1) : personalRows(),
                linhas: linhasDe("doc", cadastral), atalhos: pj || leitura ? "" : camposAusentes,
                fontes: [cadastral, ...(pj ? [] : complements.filter(([chave]) => chave !== "cadastro_pf"))],
            },
            localizar: {
                dados: contacts("home", pj ? "Sede" : "Endereços") + contacts("telefone", "Telefones") + contacts("email", "E-mails"),
                fontes: essenciais.localizar,
            },
            vinculos: {
                dados: relatedRow("company", pj ? "Sócios e Empresas" : "Empresas", "empresa")
                    + relatedRow("family", "Parentes", "pessoa", familyAction) + relatedRow("others", "Vínculos", "rede"),
                linhas: [...linhasDe("empresa", societaria), ...(pj || familyHistory ? [] : linhasDe("email", privada))],
                fontes: essenciais.vinculos,
            },
            bens: { dados: (imoveis.length ? `<div class="pfRow pfImoveis"><span class="pfLabel" hidden>Imóveis</span>
                <div class="pfItem">${imovelEstudio.cartoesBens(imoveis)}</div></div>` : "")
                + relatedRow("asset", "Bens", "home", proximoEmBens), linhas: linhasDe("home", ...assets), fontes: assets },
            dividas: { dados: leituraPerfil("dividas"), linhas: linhasDe("wallet", ...debts), fontes: debts },
            credito: {
                dados: !leitura ? leituraPerfil("credito") +
                    (d.renda != null ? row("wallet", "Renda Presumida", [info(d.renda, "Estimativa")]) : "") : "",
                linhas: reunido ? linhasDe("wallet", ...(pj ? [] : [renda])) : linhasDe("wallet", score, ...(pj ? [] : [renda])),
                fontes: reunido ? reunido.bases.filter(b => !b.consultada).map(b => [chaveBase(b.chave), b.nome]) : essenciais.credito,
                atalhos: !leitura ? acoesCredito : "",
            },
            processos: {
                dados: relatedRow("law", "Processos", "processo"),
                linhas: linhasDe("processo", ["tjsp_eproc_distribuicao_primeiro_grau", "Distribuição de 1º Grau", "TJSP"]),
                atalhos: quadroJudicial("Por Justiça", justicas) + quadroJudicial("Por Assunto", assuntos),
                fontes: essenciais.processos,
            },
            certidoes: { linhas: linhasFiscais, fontes: fiscal },
            integridade: { dados: leituraPerfil("integridade"), linhas: linhasDe("doc", ...integrity), fontes: integrity },
        };
        for (const { fontes = [] } of Object.values(blocos)) for (const fonte of fontes) fontesDaFicha.set(fonte[0], fonte);
        const body = listaCategorias(ordem.map(chave => secao(chave, blocos[chave])));
        const pendentes = new Set([...faltas.values()].flatMap(itens => itens.map(([chave]) => chave))
            .filter(chave => !results.has(chave)));
        const lastCount = [...results.values()].filter(h => estadoResultado(h) !== "vai").length;
        const totalPrevisto = new Set([...results.keys(), ...pendentes]).size;
        const obito = d.obito === "Óbito registrado";
        const situacao = celula(status ? situacaoRegular ? "ok" : "at" : "falta", status ? situacaoRegular ? "check" : "alerta" : "busca",
            docType, status ? esc(tituloEstudio(status)) : "Consultar", 'data-check="cadastro" aria-haspopup="dialog"')
            + (!pj && d.obito ? celula(obito ? "at" : "ok", obito ? "alerta" : "check",
                "Óbito", esc(tituloEstudio(d.obito.replace(/^óbito | de óbito$/gi, ""))), 'data-check="obito" aria-haspopup="dialog"') : "")
            + medidor(lastCount, Math.max(1, totalPrevisto), lastCount + " de " + totalPrevisto);
        const monitor = "/app/monitoramento?estudio=1#acompanhar/" + Number(p.id);
        const originLogo = (edge) =>
            sourceMarks([edge.fonte || edge.origem, ...(edge.fontes || [])]) ||
            mark(null, edge.investigacao_id ? "rede" : "doc");
        const originRows = f.origens
            .map(
                (o) =>
                    `<div class="pfOrigin">${originLogo(o)}<div class="grow">${info(tituloEstudio(o.papel), [src(o.fonte, true), o.created_at && dataOrigem(o.created_at.slice(0, 19).replace(" ", "T") + "Z"), o.partida && "Via " + tituloEstudio(o.partida)].filter(Boolean).join(", "))}${o.lote || o.investigacao_id ? `<a class="link" data-fonte="${esc(o.fonte)}" href="${o.lote ? "/app/consulta/lote/" + Number(o.lote) : "#caso/" + Number(o.investigacao_id)}">${esc(o.nome || "Ver consulta")} ${icon("arrow")}</a>` : ""}</div></div>`,
            )
            .join("");
        const graph = [
            groups.home[0],
            groups.telefone[0],
            groups.company[0] || groups.family[0] || groups.asset[0],
        ];
        const graphLabels = [
            "Endereços",
            "Telefones",
            groups.company.length
                ? "Empresas"
                : groups.family.length
                  ? "Parentes"
                  : "Bens",
        ];
        const sharedPhone = graph[1] && sharedWith(graph[1].n)[0];
        const sharedNode = sharedPhone
            ? `<div class="stem vShared"></div><div class="vNode">${nodeAvatar(sharedPhone)}<span class="warn">Telefone em comum</span><b>${esc(label(sharedPhone))}</b>${nodeDocumentLine(sharedPhone)}<small>Indício de vínculo</small>${pessoas[sharedPhone.id] ? `<a class="link" href="#perfil/${Number(pessoas[sharedPhone.id])}">Abrir Ficha</a>` : ""}</div>`
            : "";
        const graphNodes = graph
            .map(
                (item, i) =>
                    `<div><div class="stem"></div><div class="vNode">${item && nodeAvatar(item.n) || `<span class="symbol">${icon(["pin", "telefone", "doc"][i])}</span>`}<small>${graphLabels[i]}</small><b>${item ? esc(textoFicha(label(item.n))) : "Sem informação"}</b>${item ? `${nodeDocumentLine(item.n)}<small>${esc([shortSource(item.e), item.e.visto_em].filter(Boolean).join(", "))}</small><button data-evidence="${i}">Ver Origem</button>` : ""}</div>${i === 1 ? sharedNode : ""}</div>`,
            )
            .join("");
        const back = profileTrail.at(-1)?.to === location.hash
            ? { label: "Ficha Anterior", id: "pfReturn", run: () => history.back() }
            : { label: "Pessoas", href: "#pessoas" };
        const novaConsulta = () => consultarPessoa();
        function profileHeader(index) {
            if (leitura) return topoFicha();
            setHeader("Ficha", { pageTitle: false, back,
                // A primeira aba já oferece Nova Consulta ao lado da busca.
                actions: index === 0 ? "" : `<button type="button" id="pfConsult" class="primary" aria-label="Consultar" aria-haspopup="dialog">${icon("busca")}Consultar</button>` });
            if ($("#pfConsult")) $("#pfConsult").onclick = novaConsulta;
        }
        // No celular a ficha tem um topo só: na capa, o título; no assunto, o nome, o contador e a busca.
        function topoFicha() {
            if (!celular()) return setHeader("Ficha", { pageTitle: false, back });
            if (vista === "resumo") return setHeader("Ficha", { back });
            topoCelular(nomeNoTopo, titleDoc, {
                back: { label: "Ficha", run: () => irPara("resumo") },
                actions: `<button type="button" class="odBotao" id="pfContaTopo"></button>
                    <button type="button" class="odBotao icone" id="pfLupa" aria-label="Buscar na Ficha" aria-haspopup="dialog">${icon("busca")}</button>`,
            });
            $("#pfContaTopo").onclick = () => $("#pfConta").click();
            $("#pfLupa").onclick = ({ currentTarget }) => buscaDaFicha(ctx, { origem: currentTarget, historico: itensDoTempo() });
            pintarConta();
        }
        const mobile = matchMedia("(max-width: 860px)");
        const celular = () => !!leitura && mobile.matches;
        let vistaAberta = 0, origemPrincipal = null, precoFicha = "", nomeNoTopo = displayName;
        // Antes do catálogo, o total é o previsto. `abertas` conta só o que dá para consultar agora.
        let contagem = { total: totalPrevisto, abertas: pendentes.size, pronta: false };
        const precoCategoria = new Map();
        // O caso de onde a pessoa veio; sem ele, o que o perfil resolveu; por último, o primeiro da lista.
        const casoDe = id => f.casos?.find(c => c.id === Number(id));
        const casoAberto = casoDe(restore?.caso) || casoDe(history.state?.caso) || casoDe(data.caso) || f.casos?.[0];
        // As ações da ficha anterior podem estar no topo, com os mesmos ids.
        $("#studioActions").replaceChildren();
        const identidade = `<div class="pfIdentity">
                <div class="pfName"><h1 title="${esc(displayName)}">${esc(displayName)}</h1>${leitura ? "" : nameBadge()}</div>
                <div class="vDocument">
                    <b>${esc(titleDoc)}</b>
                    <button type="button" data-copy="${esc(p.documento)}" title="Copiar sem pontuação" aria-label="Copiar ${docType}">${icon("copiar")}</button>
                    ${!conflictingBirth && d.resumo?.idade ? "<small>" + esc(d.resumo.idade) + " anos</small>" : ""}
                </div>
            </div>`;
        const azul = `<button type="button" id="pfCompletar" class="odBotao principal" data-pf-completar-ficha aria-haspopup="dialog">${icon("plus")}<span>Completar Ficha</span><span class="odBotaoPreco" hidden></span></button>`;
        const mais = acoesEstudio.montar(displayName, [
                    { id: "pfPrint", icone: "baixarFicha", titulo: "Gerar PDF da Ficha", apoio: "Arquivo para salvar ou enviar" },
                    casoAberto && { id: "pfAttach", icone: "pastaMais", titulo: "Adicionar a um Caso", apoio: "Juntar com outras pessoas" },
                    { id: "pfExtras", icone: "busca", titulo: "Explorar por Assunto", apoio: "Mais fontes para consultar" },
                    !leitura && !pj && !d.obito && { id: "pfMenuObito", icone: "doc", titulo: "Consulta de Óbito" },
                    f.procedencia && { id: "pfMenuOrigem", icone: "doc", titulo: "Procedência da Ficha" },
                    leitura && { id: "pfMenuConsulta", icone: "busca", titulo: "Nova Consulta", apoio: "Escolher o que você quer saber" },
                    leitura && { id: "pfMenuTodas", icone: "list", titulo: "Consultas Feitas", apoio: "As desta categoria, uma a uma" },
                    leitura && { id: "pfMenuQuadro", icone: "rede", titulo: "Ver no Quadro", apoio: "O desenho das ligações" },
                    // Sem o seletor de caso na capa, cada caso da pessoa tem a própria linha.
                    ...(leitura ? f.casos || [] : []).map(c => ({ href: "#caso/" + Number(c.id), icone: "folder", titulo: "Abrir Caso", apoio: tituloEstudio(c.nome || "Caso " + c.id) })),
                    leitura && { id: "pfMenuCopiar", icone: "copiar", titulo: "Copiar " + docType, apoio: titleDoc },
                    !leitura && { href: monitor, icone: "bell", titulo: "Acompanhar Mudanças", apoio: "Receber aviso se algo mudar" },
                    leitura && { id: "pfMenuSistema", icone: "menu", titulo: "Menu do Sistema", apoio: "Outras telas e sua cota" },
                ]);
        // Na ficha com leitura, o Quadro e o Histórico são telas ao lado da lista, como os assuntos.
        const tela = (nome, pagina, classe, html) => `<div class="${classe}" ${leitura ? `data-pf-tela="${nome}"` : `data-page="${pagina}"`} hidden>${html}</div>`;
        const telaQuadro = tela("quadro", 1, "pfTelaQuadro", `<div class="boardBar"><h2>Vínculos em Destaque</h2><button id="toBoard" class="primary">${icon("expandir")}Abrir Quadro Investigativo</button></div>
        <article class="vGraph"><div class="vNode center">${identidadeEstudio.avatar(profileType, "nodeAvatar")}<b>${esc(displayName)}</b><br>${esc(titleDoc)}</div><div class="stem"></div><div class="branches">${graphNodes}</div></article>`);
        const anotacoes = `<textarea id="pfNote" aria-label="Anotações da Ficha" maxlength="10000" placeholder="Escreva uma anotação…">${esc(estado.nota)}</textarea>
        <div class="line"><small id="pfSaved" role="status">Só na sua conta</small><button id="saveNote" class="primary">Salvar</button></div>`;
        const telaHistorico = tela("historico", 3, "vSheet notebook pfHistorico", `<div class="vHeading"><h2>Histórico da Ficha</h2><small id="pfNovidades"></small></div>
        <div class="odPilulas" id="pfFiltros" role="group" aria-label="Filtrar o Histórico">${[["", "Tudo"], ["consulta", "Consultas"], ["descoberta", "Descobertas"], ["anotacao", "Anotações"]]
            .map(([tipo, nome], i) => `<button type="button" class="odPilula" data-pf-filtro="${tipo}" aria-pressed="${!i}">${nome}</button>`).join("")}</div>
        <ol id="pfTempo"></ol><div id="pfMeses"></div>
        ${leitura ? `<details class="pfMaisHistorico"><summary><b>Editar as Anotações</b>${icon("arrow")}</summary>${anotacoes}</details>`
            : `<h2>Anotações da Investigação</h2><div id="pfHistory"></div><p>Registre tentativas de contato, visitas e próximos passos.</p>${anotacoes}`}
        <details id="pfSources" class="pfMaisHistorico"><summary><b>Origens por Informação</b>${icon("arrow")}</summary>${Object.values(groups).flat().map(({ n, e }) =>
            `<div class="evidence" data-proof="${esc(n.id)}">${originLogo(e)}<div class="grow proofData"><div>${esc(textoFicha(label(n)))}<small>${esc(e.fonte_rotulo || shortSource(e))}</small></div>${e.visto_em ? `<small>${esc(e.visto_em)}</small>` : ""}</div></div>`).join("")}
        <h2 id="pfOrigens" tabindex="-1">Consultas e Casos</h2>${originRows || "<p>Nenhuma origem registrada.</p>"}</details>`);
        el.innerHTML = `<div id="pfV4"${leitura ? " data-leitura" : ""}><div class="vMain">
        ${leitura ? capa({ tipo: profileType, avatar, identidade, azul, mais })
            : cabecalho({ tipo: profileType, avatar, identidade, acoes: `<div class="pfActions">${azul}${mais}</div>`, situacao, vistas: abas(f.casos, casoAberto) })}
        <div data-page="0"><div class="pfMesa">${leitura ? listaFicha({
            conta: "", historico: "", monitor,
            assunto: chave => linhaAssunto("button", `type="button" data-pf-ir="${chave}"`, chave, tituloCategoria(chave), ""),
        }) : menuFicha(resumoCategoria, pendentes.size)}
        <div class="pfQuadro" role="region" aria-label="Conteúdo da ficha" tabindex="0">
        ${rede.truncado ? '<div class="notice">Dados parciais nesta ficha.</div>' : ""}
        <div id="pfBasico"><div data-basico hidden></div></div>
        <div class="pfResumo" id="pfVisResumo"></div>
        ${body}
        <button class="odAba" id="pfFaltaCelular" type="button" data-pf-ir="falta" aria-controls="pfFaltaPainel" aria-expanded="false">${contaFalta(pendentes.size)}Falta Consultar${icon("arrow")}</button>
        <section id="pfFaltaPainel" class="pfCartao pfFalta" hidden>
            ${leitura ? `<div class="pfTituloCategoria" data-leitura>${contaFalta(pendentes.size)}<div><h2>Falta Consultar</h2><p class="pfResposta" id="pfRespostaFalta">${barra("70%")}</p></div></div><div id="pfTelaFalta"><div class="fr" aria-hidden="true">${linhasEspera(Math.min(pendentes.size, 6))}</div></div>` : "<header><h2>Falta Consultar</h2></header>"}
            ${leitura ? "" : '<div id="pfFaltas"></div><p id="pfFaltasVazio" hidden>Nenhuma consulta pendente na ficha.</p>'}
        </section>
        <section id="pfSem" class="pfCartao" hidden><header><h2>Sem Resposta do Órgão</h2>
            <button class="odBotao" data-pf-ir="resumo">Voltar ao Resumo</button></header><div></div></section>
        <section id="pfBuscaResultados" class="pfCartao" hidden><header><h2>Na Ficha</h2><small role="status"></small></header><div></div></section>
        <article class="pfOffers vSheet" data-kind="organizar" hidden>
            <div class="vHeading"><h2>Explorar por Assunto</h2><small id="pfExtraCount" role="status"></small><button class="odBotao" data-pf-ir="resumo">${leitura ? "Voltar à Ficha" : "Voltar ao Resumo"}</button></div>
            <p>Consultas disponíveis fora dos atalhos, sem histórico nesta ficha.</p>
            <label class="vFind">${icon("busca")}<input id="pfExplore" type="search" placeholder="Buscar por fonte ou órgão" aria-label="Buscar nas fontes complementares"></label>
            <div id="pfOptions"></div>
            <p id="pfExtraEmpty" hidden></p>
            <button id="allSources" class="plain">Catálogo Completo ${icon("arrow")}</button>
        </article>${leitura ? telaQuadro + telaHistorico : ""}
        </div></div></div>${leitura ? "" : telaQuadro + telaHistorico}
        </div>
        </div>`;
        for (const h of indisponiveis) {
            const section = $(`.pfSection[data-categoria="${categoriaDaFonte(h.chave)}"]`);
            section?.querySelector(".pfSemItens").insertAdjacentHTML("beforeend", linhaResultado(h, "data-offline"));
        }
        for (const leitura of all("[data-leitura-perfil]")) creditoEstudio.montar(leitura, leituras[leitura.dataset.leituraPerfil]);
        const seletorCaso = $("#pfCaso");
        if (seletorCaso) seletorCaso.onchange = () => {
            history.replaceState({ ...history.state, caso: Number(seletorCaso.value) }, "");
            $("#pfCasoConta").textContent = `${seletorCaso.selectedIndex + 1} de ${seletorCaso.length} casos`;
        };
        const note = $("#pfNote"),
            saved = $("#pfSaved"),
            save = $("#saveNote");
        let revision = data.revisao;
        // Com leitura, a busca é um painel. O campo solto mantém vazio o filtro da ficha antiga.
        const find = $("#pfFind") || document.createElement("input");
        passo?.abort();
        passo = new AbortController();
        const options = $("#pfV4 .odAcoes"), acoesDaFicha = options.parentElement;
        const nomeBotao = $("#pfNameSources");
        if (leitura) {
            $("#pfMenuQuadro").onclick = () => view(1);
            // A lista fica no fim da categoria e só aparece quando é pedida.
            $("#pfMenuTodas").onclick = () => {
                const lista = $(`#pfGrupo-${CSS.escape(vista)}-todas`);
                if (!lista) return view(3);
                lista.open = true;
                lista.parentElement.scrollIntoView({ block: "start" });
                lista.firstElementChild.focus({ preventScroll: true });
            };
            $("#pfMenuCopiar").onclick = () => $(".vDocument [data-copy]").click();
            // O clique que fecha a folha também fecharia o menu recém-aberto.
            $("#pfMenuSistema").onclick = () => setTimeout(() => $("#menu").click());
        }
        $("#pfMenuObito")?.setAttribute("data-check", "obito");
        if ($("#pfMenuOrigem")) $("#pfMenuOrigem").onclick = () => {
            options.open = false;
            const corpo = document.createElement("div");
            corpo.className = "modoEstudio";
            corpo.innerHTML = procedencia(f.procedencia);
            corpo.querySelector("#pfVerOrigens")?.addEventListener("click", () => {
                EstudioGaveta.fechar();
                view(2);
            });
            corpo.addEventListener("click", event => {
                seguirFicha(event);
                if (event.target.closest('a[href^="#"]') && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey)
                    EstudioGaveta.fechar();
            });
            EstudioGaveta.abrir({ titulo: "Procedência da Ficha", corpo, origem: $("#pfMenuOrigem") });
        };
        el.querySelector("#pfV4").addEventListener("click", (event) => {
            const acaoBem = event.target.closest('[data-im-acao="bem"]');
            if (acaoBem) {
                const { atalho } = imoveis[Number(acaoBem.dataset.indice)];
                return consultarPessoa({ fontes: [atalho.chave], campos: atalho.campos, origem: acaoBem });
            }
            const creditoResultado = event.target.closest("[data-credito-resultado]");
            if (creditoResultado) {
                event.preventDefault();
                return consultarPessoa({ familia: "credito", fonte: creditoResultado.dataset.creditoResultado, resultado: creditoResultado.href });
            }
            const leitura = event.target.closest(".creditoMedia .creditoVer[data-fonte-perfil]");
            if (leitura) {
                event.preventDefault();
                return consultarPessoa({ fonte: leitura.dataset.fontePerfil, resultado: leitura.getAttribute("href") });
            }
            const achado = event.target.closest("[data-achado]");
            if (achado) return window.EstudioAlvos.abrirAchado(achado);
            const button = event.target.closest("[data-consultar]");
            if (button) {
                const { consultar: fonte, uf, municipio } = button.dataset;
                return consultarPessoa({ fonte, uf, municipio, familia: uf ? "certidoes" : undefined });
            }
            const cruz = event.target.closest("[data-cruzamento]");
            if (cruz) return abrirCruzamento(cruz);
            // As telas de categoria já abriram o próprio link.
            if (!event.defaultPrevented) abrirResultado(event, consultarPessoa);
        });
        function view(index) {
            if (leitura) {
                irPara(["resumo", "quadro", "historico", "historico"][index]);
                if (index !== 2) return;
                $("#pfSources").open = true;
                return $("#pfSources").scrollIntoView();
            }
            // As antigas abas Origens (2) e Anotações (3) moram no Histórico.
            const origens = index === 2;
            if (origens) {
                index = 3;
                $("#pfSources").open = true;
            }
            vistaAberta = index;
            topo();
            for (const screen of all("#pfV4 [data-page]")) screen.hidden = Number(screen.dataset.page) !== index;
            for (const b of all("#pfV4 [data-view]")) {
                const on = Number(b.dataset.view) === index;
                b.classList.toggle("on", on);
                if (on) b.setAttribute("aria-current", "page");
                else b.removeAttribute("aria-current");
                b.setAttribute("aria-pressed", String(on));
            }
            $("#pfNav").hidden = index !== 0;
            marcarMenu();
            el.scrollTop = 0;
            if (origens) $("#pfSources").scrollIntoView();
            $("#pfCompletar").hidden = index !== 0;
            if (index === 0) ajustar();
        }
        for (const b of all("#pfV4 [data-view]"))
            b.onclick = () => view(Number(b.dataset.view));
        for (const b of all("[data-evidence]"))
            b.onclick = () => {
                view(2);
                const key = graph[Number(b.dataset.evidence)].n.id;
                all("[data-proof]")
                    .find((item) => item.dataset.proof === key)
                    ?.scrollIntoView({ block: "center" });
            };
        const estadoDasOfertas = () => new Map(all(".pfTopic").map(t => [
            t.querySelector("strong").textContent, { aberto: t.open, expandido: t.hasAttribute("data-expanded") },
        ]));
        const capture = () => ({
            top: el.scrollTop,
            caso: $("#pfCaso")?.value,
            draft: note.value !== (estado.nota ?? "") ? note.value : undefined,
            revision,
            basico: { nome: $("#fbNome")?.value, nasc: $("#fbNasc")?.value },
            term: find.value,
            vista, quadro: $(".pfQuadro").scrollTop, antesDaBusca,
            grupos: new Map(all("details[data-pf-grupo]").map(d => [d.dataset.pfGrupo, d.open])),
            listas: all(".pfLimite[aria-expanded=true]").map(b => b.dataset.pfLimite),
            view: Number($(".odAbas .on")?.dataset.view || 0), marcadas: [...ctx.marcadas],
            explore: $("#pfExplore").value, topics: estadoDasOfertas(),
            expanded: new Map(all(".pfMore[data-pf-mais]").map(b => [b.dataset.pfMais, b.getAttribute("aria-expanded") === "true"])),
        });
        function abrirPerfil(id) {
            if (profileTrail.length >= 20) profileTrail.shift();
            const hash = "#perfil/" + Number(id);
            profileTrail.push({ from: location.hash, to: hash, ...capture() });
            location.hash = hash;
        }
        function seguirFicha(event) {
            const link = event.target.closest('a[href^="#perfil/"]');
            if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.hash === location.hash) return;
            if (profileTrail.length >= 20) profileTrail.shift();
            profileTrail.push({ from: location.hash, to: link.hash, ...capture() });
        }
        $("#pfV4").addEventListener("click", seguirFicha);
        for (const b of all("[data-register]")) {
            b.setAttribute("aria-haspopup", "dialog");
            b.onclick = () => tentativa(b);
        }
        function tentativa(origem) {
            const contato = origem.closest(".pfContact").dataset.contactId;
            const alvo = textoFicha(label(nodes.get(contato)));
            const vinculo = caso && f.origens?.find(o => Number(o.investigacao_id) === Number(caso));
            const form = document.createElement("form");
            form.id = "pfRegister";
            form.className = "modoEstudio";
            form.innerHTML = `<fieldset><legend>Como Foi o Contato?</legend><div class="odPilulas">
                <button type="button" class="odPilula" data-choice="confirmado" aria-pressed="false">Confirmado</button>
                <button type="button" class="odPilula" data-choice="sem_resposta" aria-pressed="false">Sem Resposta</button>
                <button type="button" class="odPilula" data-choice="descartado" aria-pressed="false">Descartado</button>
            </div></fieldset>
            <label>Anotação da Ficha<textarea maxlength="10000" rows="3" placeholder="O que você verificou?"></textarea></label>
            <p role="alert"></p>`;
            const texto = form.querySelector("textarea");
            texto.value = note.value;
            form.append(estudioModos.contexto(caso ? tituloEstudio(vinculo?.nome) || "#" + caso : "Sem Caso"));
            const salvar = estudioModos.botao(caso ? "Salvar no Caso" : "Salvar na Ficha", form);
            salvar.disabled = true;
            let escolha;
            const opcoes = form.querySelectorAll("[data-choice]");
            for (const opcao of opcoes) {
                opcao.onclick = () => {
                    escolha = opcao.dataset.choice;
                    for (const outra of opcoes) outra.setAttribute("aria-pressed", String(opcao === outra));
                    salvar.disabled = false;
                };
            }
            form.onsubmit = async e => {
                e.preventDefault();
                if (!escolha || salvar.disabled) return;
                salvar.disabled = true;
                texto.readOnly = true;
                form.querySelector("fieldset").disabled = true;
                const erro = form.querySelector("[role=alert]");
                erro.textContent = "";
                const ok = await storeProfile(contato, escolha, true, false, texto.value, erro);
                if (!form.isConnected) return;
                if (ok) return EstudioGaveta.fechar();
                form.querySelector("fieldset").disabled = false;
                texto.readOnly = false;
                salvar.disabled = false;
            };
            EstudioGaveta.abrir({
                tamanho: "menor", titulo: "Registrar Tentativa", apoio: alvo,
                selo: "papel", corpo: form, pe: salvar, origem,
            });
        }
        const statuses = {
            confirmado: "Você confirmou",
            descartado: "Descartado",
            sem_resposta: "Sem resposta",
        };
        let log = estado.tentativas || [];
        let catalogoPorChave;
        // A logo oficial da fonte. Quem não traz a chave diz a fonte no endereço do resultado.
        function logoOficial(item) {
            const chave = item.fonte && /^\w+$/.test(item.fonte) ? item.fonte : item.chave || String(item.id ?? "").match(/^r:(\w+)$/)?.[1]
                || String(item.url || "").match(/[?&]fonte=(\w+)/)?.[1];
            const marca = item.logo ? { logo: item.logo, nome: item.titulo } : chave && (brandFor(chave) || catalogoPorChave?.get(chave)?.marca);
            return marca?.logo ? `<span class="odLogo">${mark(marca)}</span>` : "";
        }
        function displayMarks() {
            const last = log[0];
            for (const item of all(".pfContact")) {
                const key = item.dataset.contactId;
                const status = marks[key];
                item.dataset.status = status || "";
                const state = item.querySelector(".pfState");
                state.innerHTML = status
                    ? badge(
                          statuses[status],
                          status === "confirmado" ? "green" : "orange",
                      )
                    : "";
                if (key === last?.contato || status) {
                    const undo = document.createElement("button");
                    undo.className = "link pfUndo";
                    undo.textContent =
                        key === last?.contato ? "Desfazer" : "Limpar";
                    undo.onclick = () =>
                        storeProfile(
                            key,
                            key === last?.contato ? last.antes : null,
                            false,
                            key === last?.contato,
                        );
                    state.append(undo);
                }
            }
            desenharTempo();
            if ($("#pfHistory")) $("#pfHistory").innerHTML = log
                .map((entry) => {
                    const node = nodes.get(entry.contato);
                    const date = new Date(entry.em).toLocaleString("pt-BR", {
                        dateStyle: "short",
                        timeStyle: "short",
                    });
                    return (
                        '<div class="pfEntry">' +
                        info(
                            statuses[entry.estado] || "Marcação removida",
                            date +
                                ", " +
                                (node ? textoFicha(label(node)) : "Contato indisponível"),
                        ) +
                        "</div>"
                    );
                })
                .join("");
        }
        async function storeProfile(
            key,
            value,
            registerAttempt = false,
            undoLast = false,
            text = note.value,
            aviso,
            extra = {},
        ) {
            const old = marks[key];
            if (key) {
                if (!value) delete marks[key];
                else marks[key] = value;
                displayMarks();
            }
            const buttons = [save, ...all("[data-register], .pfUndo")];
            buttons.forEach((b) => (b.disabled = true));
            const original = note.value;
            saved.textContent = "Salvando…";
            try {
                const result = await api(
                    path,
                    {
                        nota: text,
                        marcas: marks,
                        revisao: revision,
                        tentativa: registerAttempt ? key : undefined,
                        desfazer: undoLast,
                        nome_escolhido: estado.nome_escolhido, ...extra,
                    },
                    "PUT",
                );
                revision = result.revisao;
                // Só o formulário parte do rascunho. As outras gravações não mexem nele.
                if (aviso && note.value === original) note.value = text;
                estado.nota = text;
                estado.marcas = { ...marks };
                log = result.tentativas || [];
                if (saved.isConnected) displayMarks();
                saved.textContent =
                    note.value === text ? "Salvo" : "Alterações pendentes";
                return true;
            } catch (err) {
                if (key) {
                    if (old) marks[key] = old;
                    else delete marks[key];
                    if (saved.isConnected) displayMarks();
                }
                saved.textContent = "Não salvo";
                if (aviso?.isConnected) aviso.textContent = err.message;
                else toast(err.message, { estado: "falhou" });
                return false;
            } finally {
                buttons.forEach((b) => (b.disabled = false));
            }
        }
        let filtroTempo = "", visitou = false;
        function itensDoTempo() {
            // A anotação rápida é uma linha datada no fim da anotação da ficha.
            const notas = [...String(estado.nota ?? "").matchAll(/^(\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}): (.+)$/gm)]
                .map(([, em, titulo]) => ({ tipo: "anotacao", icone: "note", titulo, em }));
            const contatos = log.map(entrada => {
                // A marca também vale para uma pessoa ligada, que não é um contato.
                const deQuem = /^(pf|pj|masc)_/.test(entrada.contato) ? "Pessoa" : "Contato", fim = deQuem === "Pessoa" ? "a" : "o";
                return {
                    tipo: "anotacao", icone: deQuem === "Pessoa" ? "pessoa" : "telefone", em: agora(new Date(entrada.em)),
                    titulo: { confirmado: `${deQuem} Confirmad${fim}`, descartado: `${deQuem} Descartad${fim}`, sem_resposta: deQuem + " sem Resposta" }[entrada.estado] || "Marcação Removida",
                    apoio: nodes.has(entrada.contato) ? textoFicha(label(nodes.get(entrada.contato))) : "",
                };
            // O toque em "Atendeu" grava a marca e a frase: no histórico fica só a frase, que diz mais.
            }).filter(c => !c.apoio || !notas.some(n => n.em === c.em && n.titulo.endsWith(c.apoio)));
            return [...notas, ...contatos, ...(leitura?.historico || [])].sort((a, b) => ordemData(b.em).localeCompare(ordemData(a.em)));
        }
        // Sem hora no item, o mesmo dia da visita não conta como novo.
        const visita = data.visita && ordemData(agora(new Date(data.visita)));
        // A anotação é de quem está lendo: não é novidade.
        const novo = ({ em, tipo }) => tipo !== "anotacao" && !!visita && ordemData(em) > visita.slice(0, ordemData(em).length);
        let gruposDoTempo = [];
        function desenharTempo() {
            const itens = itensDoTempo();
            const novos = itens.filter(novo).length;
            $("#pfNovidades").textContent = visita ? (novos ? contar(novos, "novidade", "novidades") : "Nada novo") + " desde " + agora(new Date(data.visita)).slice(0, 10) : "";
            if (leitura) {
                $("#pfNovas").hidden = visitou || !novos;
                $("#pfNovas").innerHTML = `<b>${novos}</b> ${novos === 1 ? "Novidade" : "Novidades"}`;
                $('.pfPes [data-pf-ir="historico"] small').textContent = itens.length ? contar(itens.length, "Acontecimento", "Acontecimentos") : "Nada Registrado";
            }
            const mostrar = itens.filter(i => !filtroTempo || i.tipo === filtroTempo), longo = !!leitura && mostrar.length > 12;
            $("#pfTempo").innerHTML = mostrar.slice(0, longo ? 6 : mostrar.length).map(i => `<li>${logoOficial(i) || iconeCategoria(i.icone || "doc")}
                <div><b>${i.url ? `<a class="odLink" href="${escapeHtml(i.url)}">${esc(i.titulo)}</a>` : esc(i.titulo)}${novo(i) ? '<span class="pfNovo">Novo</span>' : ""}</b>
                ${i.apoio || i.autor ? `<small>${esc([i.apoio, i.autor && "Por " + String(i.autor).replace(/^por /i, "")].filter(Boolean).join(". "))}</small>` : ""}</div>
                <small>${esc(i.em)}</small></li>`).join("") || "<li><p>Nada registrado ainda.</p></li>";
            // Histórico comprido mostra o mais novo e guarda o resto por mês.
            const meses = Map.groupBy(longo ? mostrar.slice(6) : [], i => i.em.slice(3, 10));
            gruposDoTempo = [...meses].map(([mes, lista]) => ({ id: "mes-" + mes, categoria: "calendario",
                titulo: tituloEstudio(new Date(mes.slice(3) + "-" + mes.slice(0, 2) + "-15").toLocaleDateString("pt-BR", { month: "long", year: "numeric" })),
                itens: lista.map((i, n) => ({ id: mes + n, titulo: i.titulo, apoio: [i.apoio, i.em].filter(Boolean).join(", "), url: i.url,
                    dados: [["Quando", i.em], ["O Que", i.apoio], ["Quem", i.autor]].filter(([, v]) => v) })) }));
            if (leitura) $("#pfMeses").innerHTML = partes.grupos({ pecas: { esc, icon, iconeCategoria } }, gruposDoTempo);
        }
        function marcarVisita() {
            if (!leitura || visitou) return;
            visitou = true;
            $("#pfNovas").hidden = true;
            api(path, { visita: true }, "PUT").catch(() => { visitou = false; });
        }
        displayMarks();
        // Sem uma primeira visita guardada, a ficha nunca teria novidade para contar.
        if (!data.visita) marcarVisita();
        $("#pfFiltros").onclick = ({ target }) => {
            const filtro = target.closest("[data-pf-filtro]");
            if (!filtro) return;
            filtroTempo = filtro.dataset.pfFiltro;
            for (const b of all("[data-pf-filtro]")) b.setAttribute("aria-pressed", String(b === filtro));
            desenharTempo();
        };
        // A anotação rápida é uma linha datada no fim da anotação da ficha. Devolve a nota de antes, para desfazer.
        async function anotarLinha(linhaNova, erro, marca) {
            const antes = note.value, limpa = linhaNova.trim().replace(/\s+/g, " ");
            const completa = (antes ? antes.trimEnd() + "\n" : "") + agora() + ": " + limpa;
            if (completa.length > 10000) return erro.textContent = "A anotação da ficha está cheia. Apague algo dela antes.", null;
            const ok = marca ? await storeProfile(...marca, true, false, completa, erro) : await storeProfile(null, null, false, false, completa, erro);
            return ok ? { antes } : null;
        }
        function abrirAnotacao(inicio = "", origem) {
            const form = document.createElement("form");
            form.id = "pfFormAnotar";
            form.className = "modoEstudio pfFormAnotar";
            form.innerHTML = `<textarea maxlength="1000" rows="5" aria-label="Anotação" placeholder="Escreva aqui">${esc(inicio)}</textarea><p role="alert"></p>`;
            const campo = form.firstElementChild, salvar = estudioModos.botao("Salvar", form);
            form.onsubmit = async event => {
                event.preventDefault();
                if (!campo.value.trim() || salvar.disabled) return;
                salvar.disabled = true;
                const feito = await anotarLinha(campo.value, form.lastElementChild);
                salvar.disabled = false;
                if (!feito) return;
                if (form.isConnected) EstudioGaveta.fechar();
                ctx.avisoCurto("Anotado", () => storeProfile(null, null, false, false, feito.antes, document.createElement("p")));
            };
            EstudioGaveta.abrir({ tamanho: "menor", titulo: "Anotar", apoio: displayName, selo: "papel", corpo: form, pe: salvar, origem });
            campo.focus({ preventScroll: true });
            campo.setSelectionRange(campo.value.length, campo.value.length);
        }
        note.oninput = () => (saved.textContent = "Alterações pendentes");
        save.onclick = () => storeProfile();
        all(".pfTools [data-copy], .vDocument [data-copy]").forEach(
            (b) => (b.onclick = () => copyContact(b)),
        );
        profileLimits();
        for (const section of all(".pfSection")) {
            section.querySelectorAll(".pfMore").forEach((b, i) => b.dataset.pfMais = section.dataset.categoria + "-" + i);
        }
        const attach = $("#pfAttach");
        if (attach) attach.onclick = () => {
            const selecionado = casoDe($("#pfCaso")?.value) || casoAberto;
            options.open = false;
            window.EstudioAlvos.abrir({ caso: selecionado, valor: p.documento, origem: "caso" });
        };
        // O PDF nasce no servidor, com os comprovantes anexados.
        const botaoPdf = $("#pfPrint");
        const baixarPdf = async () => {
            const botao = botaoPdf;
            options.open = false;
            if (botao.disabled) return;
            botao.disabled = true;
            toast("Gerando o PDF", { estado: "andamento" });
            try {
                const r = await fetch("/app/investigacao/estudio/ficha/" + p.id + "/pdf", { cache: "no-store" });
                if (!r.ok || !(r.headers.get("Content-Type") || "").includes("application/pdf")) throw Error();
                const a = Object.assign(document.createElement("a"), {
                    href: URL.createObjectURL(await r.blob()),
                    download: (r.headers.get("Content-Disposition") || "").match(/filename="([^"]+)"/)?.[1] || "ficha.pdf",
                });
                a.click();
                setTimeout(() => URL.revokeObjectURL(a.href), 1000);
                toast("PDF Pronto");
            } catch {
                toast("Não Foi Possível Gerar o PDF", { estado: "falhou", tentar: baixarPdf });
            } finally {
                botao.disabled = false;
            }
        };
        botaoPdf.onclick = baixarPdf;
        $("#toBoard").onclick = () => {
            if (caso) location.hash = "caso/" + caso;
            else start(p.documento);
        };
        const offers = $("#pfOptions");
        // A primeira leitura da ficha independe de orçamento, preços e ofertas.
        let stock, totalAssuntos = 6;
        const quadro = $(".pfQuadro");
        const resumo = $("#pfVisResumo");
        const categorias = $(".pfCategorias");
        const secoes = [...categorias.querySelectorAll(".pfSection")];
        const falta = $(".pfFalta");
        const sem = $("#pfSem");
        const busca = $("#pfBuscaResultados");
        const extras = $(".pfOffers");
        let antesDaBusca = restore?.antesDaBusca;
        let catalogoInteiro = [];
        const mover = new Map();
        const moverPara = (item, destino) => {
            const marca = document.createComment("");
            item.before(marca);
            mover.set(item, marca);
            destino.append(item);
        };
        const compacta = ({ titulo, detalhe = "", data = "", simbolo, selo = "", href, atributos = "" }) => {
            const tag = href ? "a" : "button";
            return `<${tag} class="pfCompacta odBotao" ${href ? `href="${esc(href)}"` : 'type="button"'} ${atributos}>
                ${simbolo}<span class="pfCompactaTexto"><b title="${esc(titulo)}">${esc(titulo)}</b>${detalhe || data ? apoioLinha(detalhe, data) : ""}</span>
                ${selo}${icon("arrow")}</${tag}>`;
        };
        const resumoConsulta = h => {
            const marca = brandFor(h.chave);
            const [nome, origem] = nomesPresets.get(h.chave) || [h.origem, ""];
            const [titulo, detalhe] = nomeDaLinha(nome, marca?.nome || (/^(?:Por|Outro) /.test(origem) ? "" : origem), h.chave);
            return compacta({ titulo, detalhe, data: h.consultado_em?.split(" ")[0],
                simbolo: mark(marca), selo: seloConsulta(h), href: h.detalhes_url, atributos: `data-fonte="${esc(h.chave)}"` });
        };
        const socio = e => !e.hipotese && /^(?:socio|ex_socio)(?:_|$)/.test(e.vinculo);
        const empresasEmComum = new Map();
        if (pj) for (const { n, e } of groups.company.filter(({ n, e }) => n.tipo_pessoa === "PF" && socio(e))) {
            for (const elo of (linksByNode.get(n.id) || []).filter(socio)) {
                const outra = adjacent(elo, n.id);
                if (outra?.tipo_pessoa !== "PJ" || outra.id === rede.raiz) continue;
                const empresa = nodeDocument(outra) || outra.id;
                if (!empresasEmComum.has(empresa)) empresasEmComum.set(empresa, { outra, socios: new Map() });
                const nome = nomeEstudio(n.rotulo, n.tipo_pessoa);
                empresasEmComum.get(empresa).socios.set(nodeDocument(n) || n.id, [
                    [displayName, [nome, e.rotulo].filter(Boolean).join(", ")],
                    [nomeEstudio(outra.rotulo, "PJ"), [nome, elo.rotulo].filter(Boolean).join(", ")],
                ]);
            }
        }
        for (const [empresa, { outra, socios }] of empresasEmComum) {
            const nome = nomeEstudio(outra.rotulo, "PJ");
            const lados = [...socios.values()];
            cruzamentos.set("socio|" + empresa, {
                titulo: contar(socios.size, "Sócio em Comum", "Sócios em Comum"), detalhe: nome, tom: "achou", selo: "Vínculo",
                icone: "vinculos", pessoa: pessoas[outra.id], nome, lados: lados.map(p => p[0]).concat(lados.map(p => p[1])),
                explicacao: "A rede registra as mesmas pessoas no quadro societário das duas empresas. Os papéis indicam os vínculos registrados em cada uma.",
            });
        }
        const cruz = d.cruzamentos || {};
        const tipos = { nome: "Nome", nascimento: "Nascimento", situacao: "Situação", endereco: "Endereço", telefone: "Telefone" };
        const nomesFontes = chaves => chaves.map(c => src(c)).join(", ");
        for (const { campo, valores, divergencia } of cruz.identidade || []) {
            const numerodeFontes = new Set(valores.flatMap(item => item.fontes)).size;
            const exibidos = valores.map(item => campo === "nome" ? nomeEstudio(item.valor, profileType) : item.valor);
            const nomes = campo === "nome" && exibidos.map(nome => normalizeText(nome).split(/\s+/));
            const soSobrenome = nomes && !pj && nomes.every(n => n.length > 1 && n.slice(0, -1).join(" ") === nomes[0].slice(0, -1).join(" "))
                && new Set(nomes.map(n => n.at(-1))).size > 1;
            cruzamentos.set(campo, {
                titulo: campo === "nome" && divergencia ? (soSobrenome ? "Sobrenome" : "Nome") + " Diferente entre Fontes"
                    : tipos[campo] + (divergencia ? " Divergente" : " Confirmado"), detalhe: exibidos.join(", "),
                tom: divergencia ? "at" : "ok", selo: divergencia ? "Diverge" : contar(numerodeFontes, "Fonte", "Fontes"), icone: "identidade",
                valor: divergencia ? "" : exibidos[0], lados: valores.map((item, i) => [nomesFontes(item.fontes), exibidos[i]]),
                explicacao: divergencia ? "As fontes registraram valores diferentes para este campo." : "As fontes registraram o mesmo valor para este campo.",
            });
        }
        for (const { tipo, chave, valor, fontes } of cruz.multi || []) cruzamentos.set(chave, {
            titulo: tipos[tipo] + " em Comum",
            detalhe: valor, valor, tom: "ok", selo: contar(fontes.length, "Fonte", "Fontes"), icone: tipo === "endereco" ? "pin" : "telefone",
            lados: fontes.map(fonte => [src(fonte), valor]),
            explicacao: "O mesmo contato aparece em mais de uma fonte. A titularidade precisa ser confirmada.",
        });
        const ordemCruz = c => c.tom === "at" ? 0 : c.selo === "Vínculo" ? 1 : c.tom === "achou" ? 2 : 3;
        const cruzLista = [...cruzamentos.values()].sort((a, b) => ordemCruz(a) - ordemCruz(b));
        const linhaCruz = c => compacta({ ...c, simbolo: iconeCategoria(c.icone), selo: seloValor(c.tom, c.selo),
            atributos: `data-cruzamento="${cruzLista.indexOf(c)}" aria-haspopup="dialog"` });
        function abrirCruzamento(origem) {
            const c = cruzLista[Number(origem.dataset.cruzamento)];
            const corpo = document.createElement("div");
            corpo.className = "modoEstudio";
            corpo.innerHTML = `${seloValor(c.tom, c.selo)}<p>${esc(c.explicacao)}</p>
                <dl class="modoDados">${c.lados.map(([lado, valor]) => `<div><dt>${esc(lado)}</dt><dd>${esc(valor)}</dd></div>`).join("")}</dl>`;
            const pe = c.pessoa ? document.createElement("a") : null;
            if (pe) {
                pe.className = "odBotao principal";
                pe.href = "#perfil/" + Number(c.pessoa);
                pe.textContent = "Abrir " + c.nome;
                pe.addEventListener("click", event => {
                    seguirFicha(event);
                    if (!event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) EstudioGaveta.fechar();
                });
            }
            EstudioGaveta.abrir({ titulo: c.titulo, apoio: c.valor || c.detalhe, selo: c.icone, corpo, pe, origem });
        }
        const limite = (id, total, conteudo, visiveis, abertos = restore?.listas || []) => {
            const expandido = abertos.includes(id);
            return `<div class="pfListaLimitada" id="pfLista-${id}" data-pf-max="${visiveis}">${conteudo}</div>
                <button type="button" class="pfLimite odBotao" data-pf-limite="${id}" aria-controls="pfLista-${id}" aria-expanded="${expandido}" data-pf-total="${total}">${expandido ? "Ver Menos" : "Ver Todos os " + total}${icon("arrow")}</button>`;
        };
        const peso = ["integridade", "dividas", "credito", "certidoes", "bens", "identidade", "processos", "localizar", "vinculos"];
        const atencao = [...results.values()].filter(pedeAtencao)
            .sort((a, b) => peso.indexOf(categoriaDaFonte(a.chave)) - peso.indexOf(categoriaDaFonte(b.chave)) || numeroDe(b) - numeroDe(a));
        const processos = atencao.filter(h => categoriaDaFonte(h.chave) === "processos");
        const soltas = processos.length > 3 ? atencao.filter(h => !processos.includes(h)) : atencao;
        const semRespostas = [...results.values()].filter(h => estadoResultado(h) === "nao");
        const resumoGrupo = (titulo, id, tom, n, glyph) => compacta({ titulo, simbolo: iconeCategoria(glyph),
            selo: seloValor(tom, contar(n, "Consulta", "Consultas")), atributos: `data-pf-ir="${id}"` });
        // A ficha vazia pergunta o objetivo e leva as fontes dele para a gaveta de Completar.
        const objetivos = [
            ["Alugar um Imóvel", "Crédito, renda e processos", "credito", [score, ...(pj ? [] : [renda]), debts[2], buscaNacional]],
            ["Comprar um Imóvel", "Dono, dívidas e certidões", "bens", [assets[2], debts[0], fiscal[0], fiscal[1], buscaNacional]],
            ["Cobrar uma Dívida", "Onde achar e o que tem", "localizar", [quod, societaria, assets[2]]],
            ["Só Conhecer", "Quem é e com quem se liga", "identidade", [pj ? cadastral : privada, societaria, ...integrity]],
        ];
        const pedeLinhas = visiveis => (soltas.length ? limite("at", soltas.length, soltas.map(resumoConsulta).join(""), visiveis) : "")
                + (processos.length > 3 ? resumoGrupo("Processos Encontrados", "processos", "at", processos.length, "processos") : "")
                + (semRespostas.length ? resumoGrupo("Sem Resposta do Órgão", "sem", "nao", semRespostas.length, "clock") : "")
                + (!atencao.length && !semRespostas.length ? '<p>Nenhum resultado pede atenção.</p>' : "");
        const pede = !results.size ? blocoResumo("O Que Você Vai Fazer?", `<div class="pfObjetivos">${objetivos.map(([titulo, apoio, glyph], i) => compacta({
            titulo, detalhe: apoio, simbolo: iconeCategoria(glyph), atributos: `data-pf-objetivo="${i}" aria-haspopup="dialog"`,
        })).join("")}</div>`, "")
            : blocoResumo("Pede Atenção", pedeLinhas(5),
                "", atencao.length ? contar(atencao.length, "resultado", "resultados") : "");
        const judicialPorUltimo = h => ["processos", "certidoes"].includes(categoriaDaFonte(h.chave));
        const outros = [...results.values()].filter(h => ["ok", "achou", "vai"].includes(estadoResultado(h)) && !pedeAtencao(h))
            .sort((a, b) => Number(judicialPorUltimo(a)) - Number(judicialPorUltimo(b)));
        const tipoContato = { telefone: "Telefone", email: "E-mail", home: "Endereço" };
        const apoioPessoal = [
            ...groups.company.concat(groups.family, groups.others).slice(0, 3).map(({ n, e }) => compacta({
                titulo: textoFicha(label(n)), detalhe: tituloEstudio(e.rotulo || n.sub), simbolo: iconeCategoria("vinculos"),
                atributos: 'data-pf-ir="vinculos"',
            })),
            ...groups.telefone.concat(groups.email, groups.home).slice(0, 5).map(({ n }) => {
                const tipo = kind(n), valor = textoFicha(label(n));
                return compacta({ titulo: tipo === "home" ? tituloEstudio(valor) : valor, detalhe: tipoContato[tipo],
                    simbolo: iconeCategoria(tipo === "home" ? "pin" : tipo), atributos: 'data-pf-ir="localizar"' });
            }),
        ];
        const cruzamentosLinhas = visiveis => limite("cruz", cruzLista.length, cruzLista.map(linhaCruz).join(""), visiveis);
        // O quadro de um assunto: cada consulta feita, com o resultado curto. Tocar abre o resultado.
        const resultadosDoQuadro = new Map();
        function quadroDe(chave) {
            if (!leitura) return [];
            const outros = chave === "bens" ? leitura.outros_bens || [] : [];
            // A contagem de marcas e de veículos diz mais do que a linha da consulta que a trouxe.
            const repetida = { marca: /^inpi_/, veiculo: /veic|placa/, credito: /valores_receber/ };
            const consultas = porCategoria.get(chave).filter(h => !outros.some(o => repetida[o.tipo]?.test(h.chave))).map(h => {
                const [nome, origem] = nomesPresets.get(h.chave) || [h.origem, ""];
                const [titulo, orgao] = nomeDaLinha(nome, brandFor(h.chave)?.nome || (/^(?:Por|Outro) /.test(origem) ? "" : origem), h.chave);
                const marca = document.createElement("template"), id = "r:" + h.chave;
                marca.innerHTML = seloConsulta(h);
                if (h.detalhes_url) resultadosDoQuadro.set(id, h.detalhes_url);
                return { id, titulo, orgao, tom: { at: "at", rs: "at", ok: "ok", achou: "in" }[estadoResultado(h)] || "nao",
                    rotulo: marca.content.textContent.trim(), abre: h.detalhes_url ? id : null, url: h.detalhes_url };
            });
            // Marcas, veículos e valores a receber entram no quadro pela tela de Bens, que abre cada lista.
            return consultas;
        }
        const ctx = {
            leitura, dados: d, pessoa: p, perfis: pessoas, pj, nome: displayName, iniciais: initials || "", rede, nos: nodes, grupos: groups,
            feminino: pj || /^f/i.test(sexo) || (/^m/i.test(sexo) ? false : null),
            estado, imoveis, faltas: [], cota: null, marcas: { ...f.marcas, ...data.marcas },
            contatos: { home: groups.home, telefone: groups.telefone, email: groups.email },
            compartilhados: sharedWith,
            // As tentativas guardadas, da mais nova para a mais antiga.
            get tentativas() { return log; },
            sinal: passo.signal,
            nomeFonte: chave => src(chave),
            redesenharContatos: () => desenharContatos(),
            imovel: (id, dados) => api("/imovel/" + id, dados, dados ? "PATCH" : undefined),
            previaLocal: (token, fachada) => api(`${path}/localizacao/${token}${fachada ? "?fachada=1" : ""}`),
            // Com o painel aberto, a bolinha cai no botão dele.
            botaoPrincipal: () => EstudioGaveta.el.querySelector("[data-pf-azul]") || $("#pfCompletar"),
            categorias: ordem.map(chave => ({ chave, titulo: tituloCategoria(chave), resposta: leitura?.respostas?.[chave],
                respostas: porCategoria.get(chave).filter(respondeu).length, falta: (faltas.get(chave) || []).filter(([fonte]) => pendentes.has(fonte)).length,
                atencao: leitura?.menu?.[chave] ? !!leitura.menu[chave].atencao : porCategoria.get(chave).some(pedeAtencao) })),
            conta: { atencao: atencao.length, sem: semRespostas.length,
                ok: outros.filter(h => estadoResultado(h) === "ok").length, ler: outros.filter(h => estadoResultado(h) === "achou").length },
            quadros: Object.fromEntries(ordem.map(chave => [chave, quadroDe(chave)])),
            // As marcas sobrevivem à atualização da ficha. O que já foi consultado sai delas.
            marcadas: new Set((restore?.marcadas || []).filter(chave => pendentes.has(chave))),
            tituloDe: chave => chave === "historico" ? "Histórico" : tituloCategoria(chave),
            nomeDoNo: n => textoFicha(label(n)),
            // A CND tentada de novo repete a região da ficha.
            consultar: (opcoes, origem) => consultarPessoa({
                ...(opcoes.fonte in semRegiao && { uf: regiao?.uf, municipio: regiao?.municipio }), ...opcoes, origem }),
            consultarVarias: (chaves, origem) => reunido && chaves.every(chave => basesCreditoEstudio.base(chave))
                ? consultarPessoa({ familia: "credito", fontes: chaves, creditoCompleto: true, origem })
                : completarCom("Completar Ficha", chaves.map(chave => fontesDaFicha.get(chave) || [chave]), "brilho", { origem }),
            // Sem o preço de todas, não há total: o botão fica sem valor e a gaveta mostra antes de confirmar.
            precoDe(chaves) {
                const fontes = chaves.map(chave => catalogoPorChave?.get(chave));
                return fontes.length && fontes.every(Boolean) ? precoDe(fontes) : "";
            },
            textoCusto: ({ tipo, valor }) => tipo === "gratis" ? "Grátis" : tipo === "cota" ? (valor || 1) + " na Cota" : valor == null ? "Ver Preço" : ctx.pecas.dinheiro(valor),
            buscarProcessos: (pedido, sinal) => api(path + "/processos", pedido, "POST", sinal),
            lerFichaLigada: id => api("/ficha/" + id),
            ofertaCredito: (ligada, opcoes) => proximoPasso?.creditoDaFicha(ligada || { ...f, p: { ...p, casoId: caso } }, {
                ...opcoes, motivo: !ligada && caso ? data.finalidade_lgpd?.trim() : null,
            }),
            logo: logoOficial,
            nomeCurto: c => nomeDaLinha(c.titulo, brandFor(c.chave)?.nome || c.orgao || "", c.chave || ""),
            completarAssunto,
            faltaNoAssunto: chave => fontesDaCategoria(chave).filter(f => !window.consultaRecenteEstudio(completed.get(f.chave)?.consultado_em)
                && results.get(f.chave)?.estado !== "Consulta em andamento")
                .map(f => ({ chave: f.chave, estado: f.estado, nome: nomeDaLinha(
                    blocos[chave].fontes?.find(([fonte]) => fonte === f.chave)?.[1] || f.nome, f.marca?.nome || "", f.chave)[0] })),
            marcar(chave, origem) {
                const entrou = !ctx.marcadas.delete(chave);
                if (entrou) ctx.marcadas.add(chave);
                for (const b of all(`#pfV4 [data-fq-marca="${CSS.escape(chave)}"]`)) b.setAttribute("aria-pressed", String(entrou));
                if (entrou) movimentoEstudio.voar(origem, ctx.botaoPrincipal());
                pintarPrincipal();
            },
            anotar: (origem, inicio) => abrirAnotacao(inicio, origem),
            async anotarContato(contato, marca, rotulo) {
                const chave = contato.chave ?? contato, no = nodes.get(chave), valor = contato.valor || (no ? textoFicha(label(no)) : "");
                const frase = [rotulo, valor].filter(Boolean).join(": ");
                if (!marca) return abrirAnotacao(frase + ". ");
                const anterior = marks[chave] || null, erro = document.createElement("p");
                const feito = await anotarLinha(frase, erro, [chave, marca]);
                // A falha de rede já avisou por conta própria.
                if (!feito) { if (erro.textContent) toast(erro.textContent, { estado: "falhou" }); }
                else {
                    contatoMudou();
                    ctx.avisoCurto(rotulo || "Anotado", async () => { if (await storeProfile(chave, anterior, false, true, feito.antes, erro)) contatoMudou(); });
                }
                return !!feito;
            },
            conferirRegistro: (fontes, origem) => conferirRegistro(fontes, origem),
            tarefa: ({ titulo, descricao, origem, voltar }) => window.tarefaEstudio({ titulo, descricao, origem, voltar, ligados: [{ tipo: "pessoa", id: p.id }] }),
            // O acompanhamento tem tela própria, com a escolha das fontes e o preço do mês.
            avisarPessoa: () => location.assign(monitor),
            avisoCurto: (texto, desfazer) => window.avisoEstudio(texto, { desfazer }),
            proximo: chave => irPara(ordem[ordem.indexOf(chave) + 1] || "resumo"),
            // A escolha muda o texto da lista e o que pede atenção: quem diz isso é o servidor.
            async escolherCampo(chave, valor) {
                const ok = await storeProfile(null, null, false, false, estado.nota ?? "", undefined, { nome_escolhido: undefined, campos_escolhidos: { [chave]: valor } });
                if (ok) await reload?.();
                return ok;
            },
            // As telas entregam o endereço. Resultado de consulta abre na gaveta; o resto segue o próprio link.
            abrirResultado(url, origem, voltar) {
                const destino = new URL(url, location.href);
                if (/^\/app\/consulta\/lote\/\d+\/?$/.test(destino.pathname))
                    return consultarPessoa({ resultado: destino.href, fonte: destino.searchParams.get("fonte") || undefined, naFonte: destino.searchParams.has("fonte"), origem, voltar });
                if (destino.origin === location.origin) location.assign(destino);
                else window.open(destino, "_blank", "noopener");
            },
            irPara,
            aoEscolher: pintarPrincipal,
            abrirPerfil,
            abrirFonte,
            abrirQuadro: () => view(1),
            async guardar(mudanca) {
                const antes = Object.fromEntries(Object.keys(mudanca).map(k => [k, estado[k]]));
                Object.assign(estado, mudanca);
                const ok = await storeProfile(null, null, false, false, estado.nota ?? "");
                if (!ok) Object.assign(estado, antes);
                else if (estado.nome_escolhido && offers.isConnected) {
                    nomeNoTopo = nomeEstudio(estado.nome_escolhido, profileType);
                    $("#pfV4 h1").textContent = nomeNoTopo;
                    if (celular()) topo();
                }
                if (ok && leitura) await reload?.();
                return ok;
            },
            async marcarContato(chave, marca, texto = estado.nota ?? "") {
                const ok = await storeProfile(chave, marca, !!marca, false, texto);
                if (ok && leitura) contatoMudou();
                return ok;
            },
            pecas: { esc, icon, iconeCategoria, compacta, selo: seloValor, marca: mark, dinheiro: valor => Number(valor).toLocaleString("pt-BR", { style: "currency", currency: "BRL" }) },
        };
        // Liga cada tela na primeira vez em que ela aparece: as que desenham precisam do tamanho real.
        const porLigar = new Set();
        const ligarTela = (chave, tela) => {
            if (!porLigar.delete(chave)) return;
            const limpar = telas[chave].ligar(tela, ctx);
            if (!limpar) return;
            soltar.set(chave, limpar);
            passo.signal.addEventListener("abort", limpar);
        };
        // A marca do contato muda a capa, o selo da linha e a ordem da lista.
        function contatoMudou() {
            pintarCapa();
            desenharContatos();
        }
        function desenharContatos() {
            const secao = $('.pfSection[data-categoria="localizar"]');
            if (!secao?.querySelector(".pfTela")) return;
            const foco = secao.querySelector(".pfTela").contains(document.activeElement) && document.activeElement.dataset;
            desenharTela("localizar");
            if (secao.checkVisibility()) ligarTela("localizar", secao.querySelector(".pfTela"));
            if (foco) [...secao.querySelectorAll("[data-fp-falar], [data-ct-abre]")].find(b => foco.fpFalar ? b.dataset.fpFalar === foco.fpFalar && b.dataset.fpTipo === foco.fpTipo : b.dataset.ctAbre === foco.ctAbre)?.focus({ preventScroll: true });
        }
        if (leitura) passo.signal.addEventListener("abort", partes.ligar($("#pfMeses"), ctx, { get grupos() { return gruposDoTempo; } }));
        function pintarCapa() {
            $(".pfAnel > div").innerHTML = telas.capa.anel(ctx);
            $(".pfSelos").innerHTML = telas.capa.alerta(ctx);
            $(".pfFalar").innerHTML = telas.capa.falar(ctx);
        }
        // Contatos e Vínculos contam o que a tela mostra. O servidor conta as consultas.
        const respostaCurta = chave => {
            if (chave === "credito") {
                const c = leitura.credito;
                const zona = telas.credito.zona(c?.zona);
                if (c?.score != null && zona) return "Score " + c.score + ", " + zona;
                if (c?.score == null && c?.negativacoes == null) return c?.bases?.some(b => b.estado === "falha") ? "Sem Resposta" : SEM_CONSULTA;
            }
            return telas.capa.totais(ctx)[chave] || leitura.menu?.[chave]?.texto || SEM_CONSULTA;
        };
        // O estado do resumo tem sinal, não só cor.
        const tomResumo = {}, comSinal = chave => (tomResumo[chave] ? icon(tomResumo[chave] === "at" ? "atencao" : "check") : "") + esc(respostaCurta(chave));
        if (leitura) {
            pintarCapa();
            for (const { chave, atencao } of ctx.categorias) {
                const botao = $(`.pfMenu [data-pf-ir="${chave}"]`), apoio = botao.querySelector("small");
                const daqui = porCategoria.get(chave);
                const tom = tomResumo[chave] = atencao ? "at" : daqui.length && daqui.every(h => estadoResultado(h) === "ok") ? "ok" : "";
                apoio.innerHTML = comSinal(chave);
                if (tom) apoio.dataset.tom = tom;
                $(`.pfSection[data-categoria="${chave}"] .pfResposta`).textContent =
                    chave === "credito" ? telas.credito.titulo(leitura.credito) : chave === "localizar" ? telas.localizar.titulo(ctx) : apoio.textContent;
                botao.toggleAttribute("data-vazia", apoio.textContent === SEM_CONSULTA);
            }
        }
        if (leitura) resumo.innerHTML = results.size ? "" : pede;
        else resumo.innerHTML = `<div>${pede}${outros.length ? blocoResumo("Outros Resultados", outros.slice(0, 8).map(resumoConsulta).join(""), "pfApoio") : ""}</div>
            <div>${cruzLista.length ? blocoResumo("Cruzamentos", cruzamentosLinhas(
                Math.min(3, cruzLista.filter(c => c.tom !== "ok").length)), "", contar(cruzLista.length, "encontrado", "encontrados")) : ""}
                ${apoioPessoal.length ? blocoResumo("Contatos e Vínculos", apoioPessoal.join(""), "pfApoio") : ""}</div>`;
        const grupo = (id, titulo, apoio, conteudo, aberto = false, acao = "") => {
            const template = document.createElement("template");
            aberto = restore?.grupos?.get(id) ?? aberto;
            template.innerHTML = `<div class="pfGrupo"><details data-pf-grupo="${id}" id="pfGrupo-${id}"${aberto ? " open" : ""}>
                <summary aria-expanded="${aberto}"><b>${titulo}</b><small>${apoio}</small>${icon("arrow")}</summary><div></div>
                </details>${acao}</div>`;
            const el = template.content.firstElementChild;
            const details = el.firstElementChild;
            details.lastElementChild.append(...conteudo);
            details.ontoggle = () => {
                details.firstElementChild.setAttribute("aria-expanded", String(details.open));
                if (details.open) ajustar();
            };
            return el;
        };
        // O passo que faz sentido depois deste assunto. Primeiro o do servidor, depois a regra da casa.
        function passoDe(chave) {
            if (chave === "credito") return null;
            const passo = leitura.passos?.find(x => x.categoria === chave && x.acao?.chave !== chave), { tipo, chave: alvo, id } = passo?.acao || {};
            if (tipo && !(tipo === "fonte" && completed.has(alvo))) return { icone: tipo === "fonte" ? "busca" : tipo === "perfil" ? "pessoa" : alvo, titulo: passo.titulo, motivo: passo.apoio,
                preco: tipo === "fonte" ? ctx.precoDe([alvo]) : "",
                fazer: origem => tipo === "fonte" ? ctx.consultar({ fonte: alvo }, origem) : tipo === "perfil" ? abrirPerfil(id) : irPara(alvo) };
            const [destino, titulo, motivo, soComAlerta] = SUGESTOES[chave] || [];
            const fontes = ctx.faltas.filter(x => x.categoria === destino).map(x => x.chave);
            const daqui = ctx.categorias.find(c => c.chave === chave);
            if (!fontes.length || porCategoria.get(destino).length || !daqui.respostas || (soComAlerta && !daqui.atencao)) return null;
            return { icone: destino, titulo, motivo, preco: precoCategoria.get(destino),
                fazer: origem => completarCom(titulo, faltas.get(destino).filter(([fonte]) => fontes.includes(fonte)), "brilho", { origem, desmarcar: true }) };
        }
        // A tela do assunto, o passo seguinte e, fechadas, as linhas das consultas feitas. O que falta fica só na gaveta.
        const passosDoAssunto = new Map(), soltar = new Map();
        function montarTela(chave, corpo) {
            const proximo = corpo.querySelector("[data-proximo-bens]");
            const justica = [...corpo.querySelectorAll(":scope > .pfJudicial")];
            const resto = [...corpo.children].slice(1).filter(filho => filho !== proximo && !justica.includes(filho));
            const total = corpo.querySelectorAll(".pfLinha").length;
            const anterior = ordem[ordem.indexOf(chave) - 1], seguinte = ordem[ordem.indexOf(chave) + 1];
            corpo.insertAdjacentHTML("beforeend", '<div class="pfTela"></div><div class="pfDepois"></div>');
            passo.signal.addEventListener("abort", partes.ligar(corpo.lastElementChild, ctx, { get sugestao() { return passosDoAssunto.get(chave); } }));
            if (proximo) corpo.append(proximo);
            // O mesmo telefone em outra ficha e o sócio em comum são pistas de ligação.
            const pistas = chave === "vinculos" ? cruzLista.filter(c => ["Vínculo", "Indício"].includes(c.selo)) : [];
            if (pistas.length) {
                const lista = document.createElement("div");
                lista.innerHTML = pistas.map(linhaCruz).join("");
                corpo.append(grupo("cruzamentos", "Cruzamentos", contar(pistas.length, "Encontrado", "Encontrados"), [lista]));
            }
            if (total) corpo.append(grupo(chave + "-todas", "Consultas Feitas", contar(total, "Consulta", "Consultas"), resto));
            else {
                const guardado = document.createElement("div");
                guardado.hidden = true;
                guardado.append(...resto);
                corpo.append(guardado);
            }
            if (justica.length) corpo.append(grupo(chave + "-justica", "Escolher por Justiça", "Ou por Assunto", justica));
            // No pé, o assunto anterior e o próximo. O primeiro não tem anterior, e o último volta à lista.
            const vizinho = (destino, rotulo) => `<button type="button" class="pfAssunto pfSegue"${rotulo === "Anterior" ? " data-volta" : ""} data-pf-ir="${destino || "resumo"}">${iconeCategoria(destino || "list")}
                <span><b>${destino ? tituloCategoria(destino) : "Todos os Assuntos"}</b><small${tomResumo[destino] ? ` data-tom="${tomResumo[destino]}"` : ""}>${destino ? comSinal(destino) : "Você viu o último"}</small></span><em>${rotulo}</em>${icon("arrow")}</button>`;
            corpo.insertAdjacentHTML("beforeend", `<div class="pfVizinhos" role="group" aria-label="Outros Assuntos">${anterior ? vizinho(anterior, "Anterior") : ""}${vizinho(seguinte, seguinte ? "Próximo" : "Voltar")}</div>`);
            desenharTela(chave);
        }
        // Desenha de novo quando o catálogo chega: só então se sabe o que falta e quanto custa.
        function desenharTela(chave) {
            const corpo = $(`.pfSection[data-categoria="${chave}"] .odCatCorpo > div`), alvo = corpo.querySelector(":scope > .pfTela"), depois = alvo.nextElementSibling;
            soltar.get(chave)?.();
            soltar.delete(chave);
            const modelo = document.createElement("template");
            modelo.innerHTML = telas[chave].html(ctx);
            // Tela que só diz "sem dados" não entra: o quadro mostra o que falta consultar.
            if (modelo.content.querySelector(".fpTela > .fpVazio:only-child, .fr > .frVazio:only-child")) modelo.innerHTML = "";
            const html = modelo.innerHTML.trim(), quadro = modelo.content.querySelector(".fqQuadro") ? "" : partes.quadro(ctx, chave);
            const falta = partes.falta(ctx, chave);
            alvo.innerHTML = html || (quadro || falta ? "" : `<p class="pfSemDados">${AINDA_NAO[chave]}</p>`);
            alvo.hidden = !alvo.firstChild;
            passosDoAssunto.set(chave, passoDe(chave));
            depois.innerHTML = quadro + falta + partes.sugestao(ctx, chave, passosDoAssunto.get(chave));
            if (html) porLigar.add(chave);
        }
        const faltasPorCategoria = new Map();
        const respostasPorCategoria = new Map();
        const tribunais = [
            ["Trabalho", /^(trt|ceat_trt|pdpj_processos_trt)/],
            ["Estadual", /^(tj|certidao_tj|pdpj_processos_tj(?!m))/],
            ["Federal", /^(trf|certidao_trf|pdpj_processos_trf)/],
            ["Militar", /^(tjm|pdpj_processos_tjm|stm)/],
            ["Tribunais Superiores", /^(certidao_)?(stj|stf|tst)|^pdpj_processos_(stj|stf|tst)/],
            ["Outras Consultas", /./],
        ];
        for (const section of secoes) {
            const chave = section.dataset.categoria;
            const corpo = section.querySelector(".odCatCorpo > div");
            const faltantes = corpo.querySelector(".pfFaltaItens");
            const falhas = corpo.querySelector(".pfSemItens");
            const retornos = [...corpo.querySelectorAll(":scope > .pfLinha")];
            const passo = corpo.querySelector(":scope > .pfProximo");
            if (passo?.previousElementSibling?.classList.contains("pfLinha")) {
                const row = passo.previousElementSibling;
                row.dataset.temProximo = "";
            }
            for (const row of retornos.filter(r => r.dataset.estadoLinha === "nao"))
                falhas.append(row, ...(row.hasAttribute("data-tem-proximo") ? [passo] : []));
            const at = retornos.filter(r => r.parentElement === corpo && (positivos.has(r.dataset.estadoLinha) ||
                chave === "processos" && Number(r.dataset.ordem) > 0));
            const normais = retornos.filter(r => r.parentElement === corpo && !at.includes(r));
            const diretas = [...at.sort((a, b) => Number(b.dataset.ordem) - Number(a.dataset.ordem)),
                ...(normais.length > 6 ? [] : normais)];
            if (diretas.length) {
                corpo.firstElementChild.insertAdjacentHTML("afterend", limite(chave, diretas.length, "", 6));
                const lista = corpo.querySelector(".pfListaLimitada");
                for (const row of diretas) lista.append(row, ...(row.hasAttribute("data-tem-proximo") ? [passo] : []));
            }
            if (normais.length > 6) {
                const porJustica = Map.groupBy(normais, r => tribunais.findIndex(([, regex]) => regex.test(r.dataset.linha)));
                for (const [i, [titulo]] of tribunais.entries()) {
                    const rows = porJustica.get(i) || [];
                    if (rows.length) falhas.before(grupo(chave + "-" + i, titulo, contar(rows.length, "Consulta", "Consultas"), rows));
                }
            }
            if (falhas.childElementCount) {
                const destino = grupo(chave + "-sem", "Sem Resposta", contar(falhas.childElementCount, "Consulta", "Consultas"), [falhas]);
                faltantes.before(destino);
                respostasPorCategoria.set(chave, falhas);
            } else falhas.remove();
            if (!leitura && faltantes.childElementCount) {
                const n = faltantes.childElementCount;
                const destino = grupo(chave + "-falta", "Falta Consultar", contar(n, "Consulta", "Consultas"), [faltantes]);
                corpo.append(destino);
                faltasPorCategoria.set(chave, faltantes);
                $("#pfFaltas").append(grupo("todas-" + chave, tituloCategoria(chave), contar(n, "Consulta", "Consultas"),
                    [], true, botaoCompletar(chave)));
            } else faltantes.remove();
            if (leitura) montarTela(chave, corpo);
            if (corpo.childElementCount === 1) corpo.insertAdjacentHTML("beforeend", '<p class="pfSemDados">Nenhum dado nesta categoria.</p>');
            section.querySelector(".odCatAbre").onclick = () => navegar(chave, true);
        }
        const texto = v => normalizeText(v).replace(/[().,/+-]/g, "").trim();
        const buscar = (valor, termos) => termos.every(termo => texto(valor).includes(termo));

        function ofertasVisiveis() {
            const q = texto($("#pfExplore").value).split(/\s+/).filter(Boolean);
            let matches = 0;
            for (const group of all(".pfTopic")) {
                let count = 0;
                for (const item of group.querySelectorAll(".pfOffer")) {
                    const match = buscar(group.querySelector("strong").textContent + " " + item.dataset.assunto + " " + item.textContent, q);
                    if (match) count++;
                    item.hidden = !match || (count > 5 && !group.hasAttribute("data-expanded"));
                }
                group.hidden = !count;
                group.querySelector("b").textContent = count;
                const more = group.querySelector(".plain");
                more.hidden = count <= 5;
                more.textContent = group.hasAttribute("data-expanded") ? "Mostrar Menos" : `Ver Mais ${count - 5}`;
                if (q.length) group.open = !!count;
                matches += count;
            }
            $("#pfExtraEmpty").hidden = matches > 0 || !extras.dataset.loaded;
            $("#pfExtraEmpty").textContent = q.length ? "Nenhuma fonte encontrada." : "Não há outras fontes disponíveis para esta ficha.";
            $("#pfExtraCount").textContent = matches ? contar(matches, "fonte", "fontes") : "";
        }

        function resultadosBusca(termos) {
            const destino = busca.lastElementChild;
            let n = 0;
            for (const section of secoes) {
                const titulo = tituloCategoria(section.dataset.categoria);
                for (const item of section.querySelectorAll(".pfLinha, .pfRow:not(.pfLinha), [data-leitura-perfil]")) {
                    if (!buscar([titulo, item.dataset.busca, item.textContent].join(" "), termos)) continue;
                    const itens = [...item.querySelectorAll(".pfItem")];
                    for (const filho of itens) filho.hidden = !buscar(titulo + " " + filho.textContent, termos);
                    if (itens.length && !itens.some(i => !i.hidden) && !item.querySelector(".pfRowActions")) continue;
                    const proximo = item.hasAttribute("data-tem-proximo") && item.nextElementSibling;
                    const mais = item.querySelector(".pfMore");
                    if (mais) mais.hidden = true;
                    moverPara(item, destino);
                    if (proximo) moverPara(proximo, destino);
                    n++;
                }
            }
            for (const c of cruzLista) if (buscar([c.titulo, c.detalhe, c.valor, ...c.lados.flat()].join(" "), termos)) {
                destino.insertAdjacentHTML("beforeend", linhaCruz(c));
                n++;
            }
            for (const item of all(".pfOffer")) {
                if (!buscar(item.textContent + " " + item.dataset.assunto, termos)) continue;
                item.hidden = false;
                moverPara(item, destino);
                n++;
            }
            busca.querySelector("h2").textContent = n ? "Na Ficha" : "Nada Encontrado";
            busca.querySelector("small").textContent = contar(n, "resultado", "resultados");
        }

        function ajustar() {
            const enquadrada = !mobile.matches && matchMedia("(min-height: 620px)").matches;
            for (const lista of quadro.querySelectorAll(".pfListaLimitada")) {
                if (!lista.getClientRects().length) continue;
                const botao = lista.nextElementSibling;
                const linhas = [...lista.children].filter(el => !el.matches(".pfProximo"));
                const aberto = botao.getAttribute("aria-expanded") === "true";
                let max = Number(lista.dataset.pfMax);
                if (enquadrada && ordem.includes(botao.dataset.pfLimite) && linhas.length) {
                    max = Math.max(1, Math.floor((quadro.clientHeight - 120) / Math.max(1, linhas[0].offsetHeight)));
                }
                linhas.forEach((r, i) => r.hidden = !aberto && i >= max);
                botao.hidden = linhas.length <= max;
            }
            for (const apoio of resumo.querySelectorAll(".pfApoio")) {
                apoio.hidden = false;
                const linhas = [...apoio.querySelectorAll(".pfCompacta")];
                linhas.forEach(r => r.hidden = false);
                if (mobile.matches || resumo.hidden) continue;
                if (!matchMedia("(min-width: 1180px)").matches || !enquadrada) continue;
                const limite = quadro.getBoundingClientRect().bottom - 2;
                for (const r of linhas.reverse()) {
                    if (apoio.getBoundingClientRect().bottom <= limite) break;
                    r.hidden = true;
                }
                apoio.hidden = linhas.every(r => r.hidden);
            }
        }

        function mostrarVista() {
            for (const [item, marca] of mover) marca.replaceWith(item);
            mover.clear();
            busca.lastElementChild.replaceChildren();
            profileLimits();
            ofertasVisiveis();
            const termos = texto(find.value).split(/\s+/).filter(Boolean);
            const procurando = !!termos.length;
            // Sem a leitura, o celular mostra todas as categorias em lista. Com ela, uma tela por vez.
            const lista = mobile.matches && !leitura, aberta = naTela();
            $("#pfV4").dataset.vista = procurando ? "busca" : aberta;
            resumo.hidden = procurando || (lista ? vista === "sem" || vista === "extras" : aberta !== "resumo");
            categorias.hidden = procurando || (lista ? vista === "extras" : !ordem.includes(aberta));
            sem.hidden = procurando || vista !== "sem";
            busca.hidden = !procurando;
            extras.hidden = procurando || vista !== "extras";
            // No celular, a lista e o assunto são telas separadas.
            $(".pfMenu").hidden = procurando || (celular() && vista !== "resumo");
            for (const outra of all("[data-pf-tela]")) outra.hidden = outra.dataset.pfTela !== aberta;
            if (aberta === "historico") marcarVisita();
            marcarMenu();
            for (const section of secoes) {
                const ativa = section.dataset.categoria === aberta;
                section.hidden = !lista && !ativa;
                categoriasEstudio.abrir(section, ativa);
                if (ativa && !categorias.hidden) ligarTela(aberta, section.querySelector(".pfTela"));
            }
            const basico = $("#pfBasico");
            // A ficha com consultas abre já num assunto no computador, e o básico continua no alto.
            // Quem já trocou de assunto acha os mesmos campos em Identidade.
            if (basico) basico.hidden = procurando || !["resumo", "identidade"].includes(vista);
            $("#pfFaltaCelular").hidden = procurando || !lista || vista === "extras";
            $("#pfFaltaCelular").setAttribute("aria-expanded", String(vista === "falta"));
            falta.hidden = procurando || vista !== "falta";
            if (procurando) resultadosBusca(termos);
            else if (vista === "falta") {
                let total = 0;
                for (const [chave, itens] of faltasPorCategoria) {
                    const detalhes = $("#pfGrupo-todas-" + chave);
                    const rows = [...itens.children].filter(r => !catalogoPorChave || catalogoPorChave.has(r.dataset.linha));
                    detalhes.parentElement.hidden = !rows.length;
                    detalhes.querySelector("small").textContent = contar(rows.length, "Consulta", "Consultas");
                    for (const row of rows) moverPara(row, detalhes.lastElementChild);
                    total += rows.length;
                }
                if (leitura) ligarTela("falta", $("#pfTelaFalta"));
                else $("#pfFaltasVazio").hidden = !!total;
            } else if (vista === "sem") for (const itens of respostasPorCategoria.values()) moverPara(itens, sem.lastElementChild);
            ajustar();
            if (leitura) topo();
        }

        // No computador a ficha nunca abre vazia: mostra o que mais pede atenção.
        function naTela() {
            if (!leitura || vista !== "resumo" || mobile.matches || !results.size) return vista;
            return telas.capa.pontos(ctx)[0]?.[0] || ctx.categorias.find(c => c.atencao)?.chave || ctx.categorias.find(c => c.respostas)?.chave || ordem[0];
        }
        function marcarMenu() {
            const atual = vista === "sem" ? "resumo" : naTela();
            for (const button of $(".pfMenu").querySelectorAll("[data-pf-ir]")) {
                if (button.dataset.pfIr === atual) button.setAttribute("aria-current", "page");
                else button.removeAttribute("aria-current");
            }
        }
        function topo() {
            profileHeader(vistaAberta);
            // As ações sobem para o topo na capa do celular e voltam para a ficha no computador.
            if (celular()) {
                if (vista === "resumo") $("#studioActions").append(options);
            } else if (options.parentElement !== acoesDaFicha) acoesDaFicha.append(options);
            pintarPrincipal();
        }
        // O botão azul tem um tamanho só. O que muda é o que ele faz: completar ou consultar as marcadas.
        function pintarPrincipal() {
            const botao = $("#pfCompletar");
            origemPrincipal = leitura && vista === "falta" ? $("#pfTelaFalta [data-fr-consultar]") : null;
            const n = ctx.marcadas.size;
            if (origemPrincipal) {
                botao.innerHTML = origemPrincipal.innerHTML;
                botao.disabled = origemPrincipal.disabled;
                botao.removeAttribute("data-completa");
                return;
            }
            const completa = leitura && fichaCompleta(), preco = n ? ctx.precoDe([...ctx.marcadas]) : precoFicha;
            botao.disabled = !n && completa;
            botao.toggleAttribute("data-completa", botao.disabled);
            botao.innerHTML = `${icon(n ? "busca" : completa ? "check" : "plus")}<span>${n ? "Consultar " + n : completa ? "Ficha Completa" : "Completar Ficha"}</span>
                <span class="odBotaoPreco"${preco && !botao.disabled ? "" : " hidden"}>${esc(preco || "")}</span>`;
        }
        // Só se sabe tudo quando nada falta, nada falhou e nada está a caminho.
        const fichaCompleta = () => contagem.pronta && !pendentes.size && !semRespostas.length && lastCount === results.size;
        function pintarConta() {
            const { total, abertas } = contagem, completa = fichaCompleta(), faltam = Math.max(abertas, total - lastCount);
            $("#pfConta").toggleAttribute("data-completa", completa);
            $("#pfConta").innerHTML = completa ? conta("Você Já Sabe Tudo", contar(lastCount, "Consulta", "Consultas"), 1, 1)
                : conta(`${lastCount} de ${total} ${total === 1 ? "Consulta Feita" : "Consultas Feitas"}`, faltam ? (faltam === 1 ? "Falta 1" : "Faltam " + faltam)
                    : semRespostas.length ? semRespostas.length + " sem Resposta" : pendentes.size ? pendentes.size + " sem Consulta Aberta" : "", lastCount, total);
            const noTopo = $("#pfContaTopo");
            if (!noTopo) return;
            noTopo.textContent = completa ? "Completa" : `${lastCount} de ${total}`;
            noTopo.toggleAttribute("data-completa", completa);
            noTopo.setAttribute("aria-label", completa ? "Todas as consultas feitas" : `${lastCount} de ${total} consultas feitas. Ver o que falta`);
        }
        function irPara(chave) {
            if (!leitura) {
                if (vistaAberta) view(0);
                return navegar(chave);
            }
            const { pfVista, pfPilha, ...resto } = history.state || {};
            if (chave === vista) return;
            if (chave === "resumo" && pfPilha) return history.back();
            // No celular, sair da lista vira uma página do histórico. Trocar de assunto fica na mesma página.
            const entra = celular() && vista === "resumo";
            history[entra ? "pushState" : "replaceState"]({ ...resto, ...(chave !== "resumo" && { pfVista: chave, ...((entra || pfPilha) && { pfPilha: true }) }) }, "");
            navegar(chave);
        }
        function navegar(chave, alternar = false) {
            const anterior = vista, lista = mobile.matches && !leitura;
            const entrouEmFalta = chave === "falta" && vista !== "falta";
            vista = lista && alternar && vista === chave ? "resumo" : chave;
            if (entrouEmFalta && !leitura) for (const d of all('#pfFaltas details')) d.open = true;
            find.value = "";
            antesDaBusca = null;
            mostrarVista();
            quadro.scrollTop = 0;
            if (!mobile.matches && ["sem", "extras"].includes(vista)) quadro.focus({ preventScroll: true });
            if (celular()) el.scrollTop = 0;
            else if (lista && vista !== "resumo") {
                const alvo = vista === "falta" ? $("#pfFaltaCelular") : quadro.querySelector(`.pfSection[data-categoria="${vista}"]`) || (vista === "extras" ? extras : sem);
                alvo.scrollIntoView({ block: "start" });
            } else if (vista === "resumo" && !alternar && anterior !== vista) el.scrollTop = 0;
            if (["falta", "extras"].includes(vista) || ordem.includes(vista)) requestCatalog();
        }
        // Voltar do navegador sai do assunto. Entre fichas, quem troca a tela é a rota.
        const enderecoDaFicha = location.hash;
        if (leitura) window.addEventListener("popstate", ({ state }) => {
            // Fechar uma gaveta também volta no histórico. No mesmo assunto, a rolagem fica onde estava.
            const destino = state?.pfVista || "resumo";
            if (location.hash === enderecoDaFicha && destino !== vista) navegar(destino);
        }, { signal: passo.signal });
        // Uma lista curta no painel: cada linha leva a um lugar.
        function abrirLista(titulo, apoio, linhas, origem) {
            const corpo = document.createElement("div");
            corpo.className = "fqPainel";
            corpo.innerHTML = `<div class="fqCaixa">${linhas.map((l, i) => `<button type="button" class="fqLinha" data-i="${i}">${l.logo || iconeCategoria(l.icone)}
                <span class="fqTexto"><b>${esc(l.titulo)}</b><small>${esc(l.apoio || "")}</small></span>${icon("arrow")}</button>`).join("")}</div>`;
            corpo.onclick = ({ target }) => {
                const b = target.closest("[data-i]");
                if (b) linhas[b.dataset.i].fazer(b);
            };
            EstudioGaveta.abrir({ tamanho: "menor", titulo, apoio, corpo, origem });
        }
        const sairPara = chave => () => { EstudioGaveta.fechar(); irPara(chave); };
        function abrirNovidades(origem) {
            const novos = itensDoTempo().filter(novo);
            abrirLista("O Que Mudou", "Desde " + agora(new Date(data.visita)).slice(0, 10), novos.map(i => ({ icone: i.icone || "doc", logo: logoOficial(i), titulo: i.titulo,
                apoio: [i.apoio, i.em].filter(Boolean).join(", "), fazer: b => i.url ? ctx.abrirResultado(i.url, b) : sairPara("historico")() })), origem);
            marcarVisita();
        }

        // A fonte sem ocorrência ou sem resposta cabe em um painel curto. A que trouxe registro abre nela mesma.
        function abrirFonte(id, origem, antes = null, categoria = origem.closest("[data-categoria]")?.dataset.categoria) {
            const url = resultadosDoQuadro.get(id), h = results.get(id.slice(2));
            const linha = Object.values(ctx.quadros).flat().find(l => l.id === id);
            const falhou = !!h && h.estado !== "Consulta em andamento" && semResposta(h);
            if (!linha || !falhou && linha.rotulo !== "Nada Consta") return ctx.abrirResultado(url, origem, antes);
            const voltar = () => abrirFonte(id, origem, antes, categoria), completa = new URL(url, location.href);
            completa.search = "";
            const comprovante = !falhou && !h.comprovante_estado && h.comprovante_url;
            const nome = tituloEstudio(linha.titulo), dia = h.consultado_em?.slice(0, 10), faltam = categoria ? ctx.faltaNoAssunto(categoria).filter(f => f.chave !== h.chave) : [];
            // A dívida da União pode estar no CADIN mesmo sem aparecer na lista de devedores.
            const noCadin = h.chave === "pgfn_devedores" && !falhou && leitura?.dividas?.itens?.some(x => x.fonte === "cadin_nacional" && !x.fora);
            const completo = { titulo: "Ver Consulta Completa", icone: "doc", apoio: "Todas as fontes pedidas junto", principal: !falhou, fazer: b => ctx.abrirResultado(completa.href, b, voltar) };
            // A mesma ordem de quem tem registro: próximos passos na lista e a consulta completa no botão de baixo.
            partes.abrirItem(ctx, { ...linha, titulo: nome, chave: h.chave, fonte: h.chave, selo: null, dados: [],
                apoio: [linha.orgao, dia && "Consultado em " + dia].filter(Boolean).join(", "),
                topo: partes.conclusao(ctx, { chave: h.chave, categoria, falhou }),
                acoes: [
                    noCadin && { titulo: "Ver Pendências Federais", icone: "atencao", apoio: "O CADIN traz débito com a União",
                        fazer: () => $('.pfSection[data-categoria="dividas"] [data-fq-abre="cadin_nacional"]')?.click() },
                    falhou && { titulo: "Tentar de Novo", icone: "renovar", principal: true, preco: ctx.precoDe([h.chave]), fazer: b => ctx.consultar({ familia: categoria, fonte: h.chave, voltar }, b) },
                    comprovante && { titulo: "Abrir Comprovante", icone: "certificate", apoio: "PDF da resposta da fonte", fazer: () => window.open(comprovante, "_blank", "noopener") },
                    faltam.length && { titulo: categoria === "processos" ? "Buscar em Outros Tribunais" : "Consultar o Que Falta", icone: "busca",
                        apoio: faltam.slice(0, 2).map(f => f.nome).join(", ") + (faltam.length > 2 ? ` e mais ${faltam.length - 2}` : ""), fazer: b => ctx.completarAssunto(categoria, b) },
                    !falhou && { titulo: "Consultar de Novo", icone: "renovar", apoio: "Ver se mudou desde " + (dia || "a última consulta"), preco: ctx.precoDe([h.chave]),
                        fazer: b => ctx.consultar({ familia: categoria, fonte: h.chave, voltar }, b) },
                    { titulo: "Criar Tarefa", icone: "tarefa", apoio: "Para lembrar de conferir de novo", fazer: b => ctx.tarefa({ titulo: "Conferir " + nome,
                        descricao: [falhou ? "Sem Resposta" : "Nada Consta", dia].filter(Boolean).join(", "), origem: b, voltar }) },
                    completo,
                ].filter(Boolean) }, origem, antes, categoria);
        }

        $("#pfV4").addEventListener("click", event => {
            const doQuadro = event.target.closest("[data-fq-abre]")?.dataset.fqAbre;
            if (resultadosDoQuadro.has(doQuadro)) return abrirFonte(doQuadro, event.target.closest("button"));
            const botao = event.target.closest("[data-pf-ir], [data-pf-limite], [data-pf-objetivo], [data-pf-atencao], [data-pf-anotar], [data-pf-falar], [data-pf-buscar], #pfNovas, #pfConta");
            if (!botao) return;
            if (botao.dataset.pfFalar) return telas.capa.aoFalar(ctx, botao.dataset.pfFalar, botao);
            if (botao.hasAttribute("data-pf-atencao")) {
                const pontos = telas.capa.pontos(ctx);
                return abrirLista("Pontos de Atenção", contar(pontos.length, "Ponto", "Pontos"), pontos.map(([chave, valor, apoio]) => ({ icone: chave, titulo: String(valor), apoio, fazer: sairPara(chave) })), botao);
            }
            if (botao.hasAttribute("data-pf-anotar")) return abrirAnotacao("", botao);
            if (botao.hasAttribute("data-pf-buscar")) return buscaDaFicha(ctx, { origem: botao, historico: itensDoTempo() });
            if (botao.id === "pfNovas") return abrirNovidades(botao);
            if (botao.id === "pfConta") return irPara(fichaCompleta() ? "historico" : "falta");
            if (botao.dataset.pfObjetivo) {
                const [titulo, , glyph, fontes] = objetivos[Number(botao.dataset.pfObjetivo)];
                return completarCom(titulo, fontes, glyph, { origem: botao, desmarcar: true });
            }
            if (botao.id === "pfFaltaCelular") navegar("falta", true);
            else if (botao.dataset.pfIr) irPara(botao.dataset.pfIr);
            else {
                const aberto = botao.getAttribute("aria-expanded") !== "true";
                botao.setAttribute("aria-expanded", String(aberto));
                botao.textContent = aberto ? "Ver Menos" : "Ver Todos os " + botao.dataset.pfTotal;
                botao.insertAdjacentHTML("beforeend", icon("arrow"));
                ajustar();
                if (!aberto) botao.scrollIntoView({ block: "nearest" });
            }
        });
        $("#pfExtras").onclick = () => { options.open = false; if (!leitura) view(0); irPara("extras"); };
        find.oninput = () => {
            if (find.value.trim()) antesDaBusca ??= { pagina: el.scrollTop, quadro: quadro.scrollTop };
            mostrarVista();
            quadro.scrollTop = find.value.trim() ? 0 : antesDaBusca?.quadro || 0;
            if (!find.value.trim() && antesDaBusca) {
                el.scrollTop = antesDaBusca.pagina;
                antesDaBusca = null;
            }
            requestCatalog();
        };
        $("#pfExplore").oninput = ofertasVisiveis;
        mobile.addEventListener("change", () => {
            mostrarVista();
            if (!leitura) view(vistaAberta);
        }, { signal: passo.signal });
        window.addEventListener("resize", ajustar, { signal: passo.signal });

        // As fechadas servem só à lista da categoria. O resto da ficha lê o que dá para pedir ou pedir acesso.
        async function lerCatalogo() {
            const itens = await api("/catalogo/" + p.id + "?fechadas=1");
            return Object.assign(itens.filter(f => !window.fontesDoAssunto.fechada(f)), { inteiro: itens });
        }
        function loadCatalog() {
            if (stock) return stock;
            observer?.disconnect();
            const actions = el.querySelectorAll(".pfAvailability");
            for (const item of actions) {
                item.setAttribute("aria-busy", "true");
                const aviso = document.createElement("span");
                aviso.className = "es-leitor";
                aviso.textContent = "Carregando Disponibilidade";
                item.replaceChildren(aviso);
            }
            stock = aguardar(offers, lerCatalogo(), {
                nome: "Catálogo",
                desenhar() {
                    for (const item of actions) item.insertAdjacentHTML("beforeend", esperaOferta());
                    return repetir(totalAssuntos, i => linha(caixa(40, 42, 11) + barra(102 + i % 4 * 20) + barra(22), "es-assunto"));
                },
                pronto(catalog) {
                    const posicao = quadro.scrollTop;
                    updatePresets(catalog);
                    mostrarVista();
                    quadro.scrollTop = posicao;
                    return catalog;
                },
            }).catch((error) => {
                stock = null;
                if (offers.isConnected) {
                    for (const row of actions) row.textContent = "Catálogo não carregado";
                    offers.innerHTML = '<small role="alert">Não foi possível carregar as fontes.</small> <button type="button" class="plain">Tentar de Novo</button>';
                    offers.querySelector("button").onclick = requestCatalog;
                }
                throw error;
            }).finally(() => {
                for (const item of actions) item.removeAttribute("aria-busy");
            });
            return stock;
        }
        function requestCatalog() {
            if (offers.isConnected) loadCatalog().catch(() => {});
        }
        function fontesDoNome() {
            const corpo = document.createElement("div");
            corpo.className = "modoEstudio";
            corpo.innerHTML = `<dl class="modoDados"><div><dt>Nome</dt><dd>${esc(displayName)}</dd></div>
                <div><dt>${docType}</dt><dd>${esc(fmt(p.documento))}</dd></div></dl>${evidence({ fontes: nameSources })}`;
            const lista = corpo.querySelector(".pfEvidence");
            lista.className = "modoLista";
            for (const link of lista.querySelectorAll("a")) {
                if (!link.querySelector(".stamp")) link.insertAdjacentHTML("afterbegin", iconeEstudio("doc"));
            }
            lista.onclick = event => abrirResultado(event, consultarPessoa, fontesDoNome);
            EstudioGaveta.abrir({
                tamanho: "menor", titulo: "Fontes do Nome", selo: "identidade",
                corpo, origem: nomeBotao,
            });
        }
        nomeBotao?.addEventListener("click", fontesDoNome);
        const cadastro = pj ? "Situação do CNPJ" : "Situação do CPF";
        const checks = {
            parentes: ["Contatos e Parentes", [["investigativa_cpf", "Contatos e Parentes"]]],
            quod: ["Endereços e Telefones", [["cadastro_quod", "Endereços e Telefones"]]],
            complemento: ["Complementar Dados Pessoais", complements],
            obito: ["Consulta de Óbito", [["obito", "Óbito por CPF"], ["obito_registro", "Registro de Óbito"]]],
            cadastro: [cadastro, [[pj ? "cadastro" : "cadastro_pf", cadastro]]],
        };
        async function conferir(key) {
            options.open = false;
            const [titulo, lista] = checks[key];
            const fontes = [...lista];
            if (key === "obito") {
                const catalog = await loadCatalog().catch(() => null);
                if (!offers.isConnected) return;
                if (completed.has("obito_parentescos"))
                    fontes.push(["obito_parentescos", "Óbito e Parentesco"]);
                if (catalog?.some(c => c.chave === "cadastro_pf") || (d.obito && completed.has("cadastro_pf")))
                    fontes.push(["cadastro_pf", "CPF na Receita"]);
            }
            consultarPessoa({
                familia: "avulsa", titulo, fontes: fontes.map(([chave]) => chave),
                rotulos: Object.fromEntries(fontes.map(([chave, ...detalhes]) => [chave, detalhes])),
            });
        }
        for (const button of el.querySelectorAll("[data-check]")) button.onclick = () => conferir(button.dataset.check);
        // A região da CND vem dos endereços da ficha, de preferência com município.
        const regiao = (data.locais || []).find((l) => l.municipio) || data.locais?.[0];
        const semRegiao = {
            cnd_estadual: !data.locais?.some((l) => l.chave === "cnd_estadual" && l.uf === regiao?.uf),
            cnd_municipal: !regiao?.municipio,
        };
        function updateCategorias(byKey) {
            for (const button of el.querySelectorAll("[data-completar]")) {
                const chave = button.dataset.completar;
                const fontes = (faltas.get(chave) || []).filter(([chave]) => byKey.has(chave));
                // Sem fonte, o botão some e o espaço fica: a ficha não pula com o catálogo.
                button.disabled = !ctx.faltaNoAssunto(chave).length;
                // O preço é o das consultas que já abrem marcadas. A do cartório e as sem região a pessoa marca.
                if (!(chave === "credito" && reunido)) precoCategoria.set(chave, precoDe(fontes.map(([chave]) => byKey.get(chave))
                    .filter(c => c.estado !== "restrita" && c.chave !== "pesquisa_previa_bens" && !semRegiao[c.chave])));
                button.onclick = () => completarAssunto(chave, button.checkVisibility() && button.getClientRects().length ? button : $("#pfCompletar"));
            }
        }
        // Situação do CPF e Óbito abrem a gaveta de Identidade inteira, só com a fonte tocada marcada.
        async function conferirRegistro(fontes, origem) {
            await loadCatalog().catch(() => null);
            if (!offers.isConnected) return;
            const fonte = fontes.find(chave => catalogoPorChave?.get(chave)?.estado === "disponivel");
            return completarAssunto("identidade", origem, null, fonte ? [[fonte]] : []);
        }
        function completarAssunto(chave, origem, voltar, marcar) {
            const faltam = marcar || (faltas.get(chave) || []).filter(([fonte]) => catalogoPorChave?.has(fonte));
            const pedido = window.fontesDoAssunto.pedido(chave, { faltam, fontes: blocos[chave].fontes || [], regiao, semRegiao });
            pedido.atalhos = atalhosDe(chave);
            if (chave === "credito" && reunido) {
                const { assunto, atalhos, fontes } = pedido;
                return consultarPessoa({ assunto, atalhos, fontes, origem, familia: "credito", creditoCompleto: true });
            }
            return consultarPessoa({ ...pedido, origem, voltar });
        }
        function atalhosDe(chave) {
            const atalhos = (blocos[chave].fontes || []).map(([fonte]) => fonte);
            if (chave === "credito" && leitura?.credito?.protestos === "falta") atalhos.push("protestos");
            return atalhos;
        }
        function fontesDaCategoria(chave) {
            // A ficha desenha antes do catálogo, e a região dela também ainda não existe.
            const fontes = catalogoInteiro.length ? window.fontesDoAssunto.listar(catalogoInteiro, chave, atalhosDe(chave), profileType, regiao?.uf) : [];
            return chave === "credito" && leitura ? fontes.filter(f => f.estado !== "restrita") : fontes;
        }
        // Só abre a gaveta: quem confere o preço e confirma é a pessoa, lá dentro.
        async function completarCom(titulo, lista, simbolo, { origem, desmarcar = false } = {}) {
            const catalogo = await loadCatalog().catch(() => null);
            if (!offers.isConnected) return;
            const liberadas = new Set((catalogo || []).filter(c => c.estado !== "restrita").map(c => c.chave));
            const fontes = lista.filter(([chave]) => liberadas.has(chave));
            if (!fontes.length) return toast(catalogo ? "Nenhuma destas fontes está disponível agora." : "Não foi possível carregar as fontes.", { estado: "falhou" });
            const chaves = fontes.map(([chave]) => chave);
            const local = chaves.some((chave) => chave in semRegiao) ? regiao : null;
            consultarPessoa({
                familia: "avulsa", titulo, simbolo, fontes: chaves, uf: local?.uf, municipio: local?.municipio, ...(origem && { origem }),
                // O cartório cobra emolumento. A CND sem endereço na ficha não tem região.
                desmarcadas: desmarcar ? chaves.filter((chave) => chave === "pesquisa_previa_bens" || semRegiao[chave]) : [],
                rotulos: Object.fromEntries(fontes.map(([chave, ...detalhes]) => [chave, detalhes])),
            });
        }
        function precoDe(fontes) {
            const { linhas, cobertas } = window.estimarCotaConsultas(fontes.map(c => ({ alvo: 0, cota: c.cota, valor: c.valor == null ? null : Math.round(c.valor * 100) })));
            const pagas = linhas.filter(l => l.preco !== 0);
            if (pagas.some(l => l.preco == null)) return "";
            const total = pagas.reduce((soma, l) => soma + l.preco, 0);
            // "A partir de" é o menor preço, não o total.
            const minimo = fontes.some(c => /^a partir/i.test(c.preco_label || ""));
            return total ? ctx.pecas.dinheiro(total / 100) + (minimo ? " ou mais" : "") : cobertas ? cobertas + " na Cota" : "";
        }
        function custoDaFonte(c) {
            if (c.valor === 0 || /^grátis/i.test(c.preco_label || "")) return { tipo: "gratis", valor: null };
            const { linhas: [{ coberta, preco }], unidades } = window.estimarCotaConsultas([{ alvo: 0, cota: c.cota, valor: c.valor == null ? null : Math.round(c.valor * 100) }]);
            return coberta && preco === 0 ? { tipo: "cota", valor: unidades } : { tipo: "preco", valor: preco == null ? null : preco / 100 };
        }
        function montarFaltas(byKey) {
            const vistas = new Set();
            ctx.restritas = [...faltas].flatMap(([categoria, itens]) => itens.flatMap(([chave, titulo, orgao]) => {
                const c = byKey.get(chave);
                if (c?.estado !== "restrita" || !c.pedir_acesso_url || !pendentes.has(chave) || vistas.has(chave)) return [];
                vistas.add(chave);
                return { chave, categoria, oferta: c, pergunta: PERGUNTAS[chave] || tituloEstudio(titulo), fonte: [titulo, orgao].filter(Boolean).join(", ") };
            }));
            ctx.faltas = [...faltas].flatMap(([categoria, itens]) => itens.flatMap(([chave, titulo, orgao]) => {
                const c = byKey.get(chave);
                if (!c || c.estado === "restrita" || !pendentes.has(chave) || vistas.has(chave)) return [];
                vistas.add(chave);
                return { chave, categoria, nome: nomeDaLinha(titulo, brandFor(chave)?.nome || orgao || "", chave)[0], pergunta: PERGUNTAS[chave] || tituloEstudio(titulo), fonte: [titulo, orgao].filter(Boolean).join(", "),
                    prioridade: mudaConclusao(categoria, chave), custo: custoDaFonte(c) };
            })).sort((a, b) => b.prioridade - a.prioridade);
            const cota = [...byKey.values()].find(c => c.cota?.eixo === "consultas" && c.cota.limite)?.cota;
            ctx.cota = cota ? { total: cota.limite, usadas: cota.usado ?? cota.limite - cota.restante } : null;
            $("#pfRespostaFalta").textContent = telas.falta.resposta(ctx);
            $("#pfTelaFalta").innerHTML = telas.falta.html(ctx);
            porLigar.add("falta");
            for (const chave of ordem) desenharTela(chave);
            pintarCapa();
        }
        function updateSummary(byKey) {
            const abertas = [...pendentes].map(key => byKey.get(key)).filter(c => c && c.estado !== "restrita");
            const total = results.size + abertas.length;
            contagem = { total, abertas: abertas.length, pronta: true };
            if (leitura) pintarConta();
            else {
                const progressBar = $(".pfMeter progress");
                progressBar.max = Math.max(1, total);
                progressBar.value = lastCount;
                $(".pfMeter b").textContent = lastCount + " de " + total;
            }
            const principais = [...presets].filter(key => !completed.has(key) && !results.has(key))
                .map(key => byKey.get(key)).filter(c => c && c.estado !== "restrita");
            const estimation = window.estimarCotaConsultas?.(principais.map(source => ({
                alvo: 0, cota: source.cota, valor: source.valor == null ? null : Math.round(source.valor * 100),
            })));
            const covered = estimation?.cobertas || 0;
            precoFicha = covered ? covered + " na Cota" : "";
            pintarPrincipal();
            for (const conta of all(".pfContaFalta")) conta.textContent = abertas.length;
        }
        function updatePresets(catalog) {
            const byKey = new Map(catalog?.map((c) => [c.chave, c]));
            catalogoPorChave = catalog ? byKey : null;
            // O histórico nasce antes do catálogo, que traz as logos.
            if (leitura) desenharTempo();
            catalogoInteiro = catalog?.inteiro || catalog || [];
            updateCategorias(byKey);
            if (catalog && leitura) montarFaltas(byKey);
            const parada = (texto, glyph = "pausa") => `<span class="pfParada">${icon(glyph)}${texto}</span>`;
            const custo = (c) => {
                if (c.cota) return offerAmount(c);
                const [, minimo, valor] = String(c.preco_label || "").match(/^(A partir de )?R\$\s?([\d.]+,\d{2})$/) || [];
                return valor ? window.seloConsumo({ tipo: "pago", a_partir: !!minimo, valor: Number(valor.replaceAll(".", "").replace(",", ".")) })
                    : `<span class="pfCusto">${esc(tituloEstudio(c.preco_label || "Preço no Pedido"))}</span>`;
            };
            for (const item of el.querySelectorAll(".pfLinha")) {
                const { linha: key, local, uf, municipio } = item.dataset;
                const c = byKey.get(key), lugar = item.querySelector(".pfAvailability");
                const pendente = !local && results.get(key)?.estado === "Consulta em andamento";
                const pausa = item.hasAttribute("data-offline") ? parada("Fora do Ar") : pendente ? parada("Em Andamento", "clock")
                    : !catalog ? parada("Catálogo Não Carregado") : !c ? parada("Fonte em Pausa") : "";
                lugar.removeAttribute("aria-busy");
                lugar.toggleAttribute("data-parada", !!pausa);
                if (pausa) {
                    lugar.innerHTML = pausa;
                    continue;
                }
                const symbol = item.querySelector(":scope > .symbol");
                if (symbol && c.marca?.logo) symbol.outerHTML = `<span class="odLogo">${mark(c.marca)}</span>`;
                item.dataset.busca += " " + tituloEstudio(c.nome);
                if (c.estado === "restrita") {
                    lugar.innerHTML = window.acessoRestrito(c);
                    continue;
                }
                const feita = !item.hasAttribute("data-offer"), acao = feita ? "Atualizar" : "Consultar";
                const nome = item.querySelector("b").title + (local ? ", " + item.dataset.lugar : "");
                const label = esc(c.preco_label || acao);
                lugar.innerHTML = custo(c) + `<button class="offerPrice odBotao${feita ? "" : " principal"}" type="button" data-consultar="${esc(key)}" ${local ? `data-uf="${esc(uf)}" data-municipio="${esc(municipio)}"` : ""} aria-haspopup="dialog" title="${label}" aria-label="${acao}, ${esc(nome)}, ${label}">${icon(feita ? "renovar" : "consultar")}${acao}</button>`;
            }
            if (catalog) updateSummary(byKey);
            for (const button of el.querySelectorAll("[data-judicial]")) {
                const index = button.dataset.judicial;
                const fontes = catalog.filter(c => matchesCourt(index, c.chave)).map(c => c.chave);
                button.disabled = !fontes.length;
                button.onclick = () => consultarPessoa({ familia: "processos", fontes, titulo: judicial[index][0] });
                if (button.disabled) {
                    button.querySelector(":scope > svg")?.remove();
                    button.insertAdjacentHTML("beforeend", seloPausada());
                }
            }
            const quod = el.querySelector('[data-check="quod"]');
            if (quod && !completed.has("cadastro_quod") && results.get("cadastro_quod")?.estado !== "Consulta em andamento") {
                const source = byKey.get("cadastro_quod");
                if (source?.estado === "restrita") {
                    quod.outerHTML = `<span class="odLinhaRestrita">${esc(source.nome)} ${window.acessoRestrito(source)}</span>`;
                } else if (source) {
                    // O selo compartilhado conserva o período, a descrição acessível e qualquer excedente.
                    if (source.cota) quod.insertAdjacentHTML("beforeend", offerAmount(source));
                } else {
                    quod.disabled = true;
                    quod.innerHTML = catalog ? "Endereços e Telefones " + seloPausada() : "Catálogo não carregado";
                }
            }
            if (!catalog) {
                $("#allSources").hidden = true;
                if (leitura) {
                    $("#pfRespostaFalta").textContent = "Não foi possível carregar as fontes.";
                    $("#pfTelaFalta").replaceChildren();
                }
                offers.innerHTML = "<small>Não foi possível carregar as fontes.</small>";
                return;
            }
            // Disponíveis pelo catálogo completo, sem atalhos em “Mais consultas”.
            const catalogOnly = new Set([
                "registradores_matricula", "registradores_certidao", "bcb_valores_receber",
                "confirmacao_veicular", "jucesp_nire_socio", "pge_sp_divida_ativa",
                "sefaz_sp_cadin", "pref_sp_cadin", "sefaz_mg_cadin", "sefaz_mg_protesto",
                "pge_sp_cndt", "car_imovel", "car_demonstrativo",
            ]);
            const linhasDaFicha = new Set(all(".pfLinha").map(el => el.dataset.linha));
            const topics = new Map();
            for (const c of catalog) {
                if (linhasDaFicha.has(c.chave) || fontesDaFicha.has(c.chave) || presets.has(c.chave) || results.has(c.chave) || catalogOnly.has(c.chave) || !window.fontesDoAssunto.daPessoa(c)) continue;
                const title = categoriaDaFonte(c.chave);
                if (!topics.has(title)) topics.set(title, []);
                topics.get(title).push(c);
            }
            totalAssuntos = topics.size;
            $(".pfOffers").dataset.loaded = "1";
            offers.innerHTML = [...topics].sort(([a], [b]) => ordem.indexOf(a) - ordem.indexOf(b)).map(([title, items]) => {
                const links = items.map((c) => c.estado === "restrita"
                    ? `<div class="pfOffer odLinhaRestrita odLinhaPedir" data-assunto="${esc(c.grupo || "")}">${mark(c.marca)}
                      <span class="grow">${info(tituloEstudio(c.nome), c.marca?.nome || c.esfera)}</span>${window.acessoRestrito(c)}</div>`
                    : `<button type="button" class="pfOffer" title="${esc(tituloEstudio(c.nome))}" data-consultar="${esc(c.chave)}" data-assunto="${esc(c.grupo || "")}" aria-haspopup="dialog">${mark(c.marca)}<span class="grow">${info(tituloEstudio(c.nome), c.marca?.nome || c.esfera)}${c.preco_label ? `<small class="offerAmount">${offerAmount(c)}</small>` : ""}</span>${icon("arrow")}</button>`
                ).join("");
                return `<details class="pfTopic"><summary>${iconeCategoria(title)}<strong>${tituloCategoria(title)}</strong><b></b>${icon("arrow")}</summary>${links}<button class="plain" type="button"></button></details>`;
            }).join("");
            for (const topic of offers.querySelectorAll(".pfTopic")) {
                const state = restore?.topics?.get(topic.querySelector("strong").textContent);
                topic.open = !!state?.aberto;
                topic.toggleAttribute("data-expanded", !!state?.expandido);
            }
            offers.onclick = (event) => {
                const button = event.target.closest(".pfTopic button.plain");
                if (!button) return;
                const topic = button.closest("details");
                if (!topic.toggleAttribute("data-expanded")) topic.querySelector("summary").focus();
                ofertasVisiveis();
            };
        }
        const needsCatalog = ".pfBusca, [data-preset], [data-completar], [data-judicial], [data-check=quod], .pfOffers";
        if (initialCatalog) {
            stock = Promise.resolve(initialCatalog);
            updatePresets(initialCatalog);
        } else if (!leitura && "IntersectionObserver" in window) {
            observer = new IntersectionObserver((rows) => {
                if (rows.some((row) => row.isIntersecting)) requestCatalog();
            }, { root: el, rootMargin: "240px" });
            for (const row of el.querySelectorAll(needsCatalog)) observer.observe(row);
        } else requestCatalog();
        for (const input of el.querySelectorAll("#pfFind, #pfExplore"))
            input.addEventListener("input", requestCatalog, { once: true });

        for (const botao of document.querySelectorAll("#pfSummaryConsult, #pfMenuConsulta")) botao.onclick = () => {
            options.open = false;
            consultarPessoa({ nova: true });
        };
        for (const botao of all("[data-pf-completar-ficha]"))
            botao.onclick = () => origemPrincipal ? origemPrincipal.click()
                : ctx.marcadas.size ? ctx.consultarVarias([...ctx.marcadas], botao) : consultarPessoa({ completar: true });
        // O mesmo Próximo Passo da gaveta, abaixo dos imóveis. Um pedido feito na gaveta muda a
        // revisão das leituras: ao fechar, a ficha relê o histórico e o passo some.
        const passoCredito = $('[data-leitura-perfil="credito"] [data-credito-passo]');
        if (reunido && passoCredito && proximoPasso) {
            const fichaCredito = { ...f, p: { ...p, casoId: caso } };
            proximoPasso.credito(fichaCredito, reunido, caso ? data.finalidade_lgpd?.trim() : null).then(card => {
                if (card && passoCredito.isConnected) passoCredito.replaceChildren(card);
            }).catch(() => {});
        }
        const lugarPasso = $("[data-proximo-bens]");
        const lotePasso = pesquisaBens?.detalhes_url?.match(/\/consulta\/lote\/(\d+)/)?.[1];
        if (lugarPasso && lotePasso && proximoPasso) {
            let revisao = api.revisao();
            const detalhe = api("/consultas/lote/" + lotePasso);
            const mostrar = async (ficha) => {
                const card = await proximoPasso.matriculas(ficha, await detalhe);
                if (!lugarPasso.isConnected) return;
                lugarPasso.replaceChildren(...[card].filter(Boolean));
                lugarPasso.hidden = !card;
            };
            mostrar(f).catch(() => {});
            window.EstudioGaveta.el.addEventListener("gaveta:fechada", () => {
                if (api.revisao() === revisao) return;
                revisao = api.revisao();
                api("/ficha/" + p.id).then(mostrar).catch(() => {});
            }, { signal: passo.signal });
        }
        $("#allSources").onclick = async (evento) => {
            options.open = false;
            const origem = evento.currentTarget;
            const sheet = document.createElement("div");
            sheet.id = "sheet";
            const mostrar = () => consultarPessoa({
                listaFontes: sheet, titulo: "Todas as Fontes", origem,
            });
            mostrar();
            sheet.innerHTML = esqueletoEstudio.naGaveta("Fontes");
            try {
                const cat = await loadCatalog();
                if (!sheet.isConnected || !origem.isConnected) return;
                const voltar = () => {
                    mostrar();
                    sheet.querySelector("#find").focus({ preventScroll: true });
                };
                catalogSheet(sheet, cat, "", f, linksByNode.get(rede.raiz) || [], null, consultarPessoa, voltar);
                EstudioGaveta.chegar();
                sheet.querySelector("#find").focus({ preventScroll: true });
            } catch (e) {
                if (sheet.isConnected && e.name !== "AbortError") sheet.textContent = e.message;
            }
        };
        if (leitura) pintarConta();
        topo();
        if (restore) {
            if (restore.draft !== undefined && (position || restore.revision === revision)) {
                note.value = restore.draft;
                saved.textContent = "Alterações pendentes";
            }
            find.value = restore.term || "";
            $("#pfExplore").value = restore.explore || "";
            all(".pfMore").forEach(b =>
                b.setAttribute("aria-expanded", String(!!restore.expanded?.get(b.dataset.pfMais))),
            );
            mostrarVista();
            if (restore.view) view(restore.view);
            el.scrollTop = restore.top;
            $(".pfQuadro").scrollTop = restore.quadro || 0;
            if (restore.focus) $(restore.focus)?.focus({ preventScroll: true });
        }
        else mostrarVista();
        // O que nenhuma fonte trouxe e ninguém digitou: a ficha pede no Resumo.
        const basico = $("[data-basico]");
        const temNascimento = identity.some(v => v.label === "Nascimento") || d.informados?.some(v => v.campo === "nascimento") ||
            leitura?.identidade?.grupos?.some(g => g.campos?.some(c => c.chave === "nascimento" && c.valor));
        const faltaBasico = [!/\p{L}/u.test(estado.nome_escolhido || p.nome || d.resumo?.nome || "") && "nome", !pj && !temNascimento && "nascimento"].filter(Boolean);
        if (basico && faltaBasico.length) completarBasico(basico, {
            id: p.id, documento: p.documento, pj, falta: faltaBasico, rascunho: restore?.basico,
            consultar: fonte => consultarPessoa({ fonte }), aoSalvar: () => reload?.(),
        });
        // Mantém a ficha utilizável enquanto as leituras chegam. Capture a posição
        // só ao substituir o conteúdo e descarte respostas de uma ficha já fechada.
        reload = async () => {
            try {
                const [fresh, info, catalog] = await Promise.all([
                    api("/ficha/" + p.id), api(path, contextoPerfil()), lerCatalogo().catch(() => null),
                ]);
                if (!offers.isConnected) return;
                const active = document.activeElement;
                const keys = ["consultar", "uf", "municipio", "check", "judicial", "completar"].filter(k => k in active.dataset);
                const focus = active.id ? "#" + CSS.escape(active.id) :
                    keys.map(k => `[data-${k}="${CSS.escape(active.dataset[k])}"]`).join("");
                const state = { ...capture(), focus };
                leave();
                profilePage(el, fresh, info, state, catalog);
            } catch (e) {
                if (offers.isConnected && e.name !== "AbortError") toast("Não foi possível atualizar a ficha. Tente novamente.", { estado: "falhou" });
            }
        };
    }
    return { opening, identify, show: profilePage, leave, refresh: () => reload?.() };
}
